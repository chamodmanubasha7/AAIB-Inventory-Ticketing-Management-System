<?php

use App\Services\EmailNotificationService;
use App\Services\SchedulerService;
use CodeIgniter\Email\Email;
use Config\Services;
use Tests\Support\AppTestCase;

/** Notifications, e-mail delivery and automatic jobs. No test talks to a real mail server. */
final class NotificationTest extends AppTestCase
{
    /** Stands for the mail server: keeps what was sent, or refuses it. */
    private function mailServer(bool $works = true): object
    {
        $c            = config('Email');
        $c->protocol  = 'smtp';
        $c->SMTPHost  = 'mail.test';
        $c->SMTPUser  = 'robot';
        $c->SMTPPass  = 'mail-secret';
        $c->fromEmail = 'noreply@aaib.test';
        $server       = new class () {
            public bool $works = true;
            public array $sent = [];
        };
        $server->works = $works;
        Services::injectMock('mailer', new class ($server) extends EmailNotificationService {
            public function __construct(private object $server)
            {
                parent::__construct();
            }

            protected function transport(): Email
            {
                return new class ($this->server) extends Email {
                    public function __construct(private object $server)
                    {
                        parent::__construct();
                    }

                    public function send($autoClear = true)
                    {
                        if ($this->server->works) {
                            $this->server->sent[] = ['to' => $this->recipients, 'body' => $this->body, 'text' => $this->altMessage];
                        }

                        return $this->server->works;
                    }

                    public function printDebugger($include = [])
                    {
                        return 'Refused for robot with mail-secret';
                    }
                };
            }
        });
        $this->setting('email_enabled', '1');

        return $server;
    }

    private function setting(string $key, string $value): void
    {
        db_connect()->table('system_settings')->replace(['setting_key' => $key, 'setting_value' => $value]);
        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        $this->setting('email_enabled', '0');
        db_connect()->table('notifications')->update(['email_status' => 'none'], ['email_status' => 'queued']);
        Services::resetSingle('mailer');
        parent::tearDown();
    }

    private function unread(string $role): int
    {
        return $this->data($role, 'notifications/latest')['unread'];
    }

    public function testCreateReadUnreadArchive(): void
    {
        $before = $this->unread('admin');
        $ticket = $this->makeTicket();
        $this->assertSame($before + 1, $this->unread('admin'));
        $id = $this->id('notifications', ['user_id' => $this->user('admin')['id'], 'link' => "tickets/{$ticket}"]);
        $this->assertSame('tickets', $this->row('notifications', $id)['category']);

        // The answer holds the new counter
        $this->ok('admin', "PATCH notifications/{$id}/read");
        $this->assertSame($before, $this->answer('data.unread'));
        $this->ok('admin', "PATCH notifications/{$id}/unread");
        $this->assertSame($before + 1, $this->unread('admin'));

        // Reading changes nothing by itself (GET); the page then marks it as read
        $this->assertSame("tickets/{$ticket}", $this->data('admin', "notifications/{$id}")['n']['link']);
        $this->assertSame($before + 1, $this->unread('admin'));

        foreach (['read', 'unread', 'archive'] as $action) {
            $this->assertStatusCode(404, 'staff', 'PATCH', "notifications/{$id}/{$action}");
        }
        $this->ok('admin', "PATCH notifications/{$id}/archive");
        $this->assertNotContains($id, array_column($this->data('admin', 'notifications')['rows'], 'id'));
        $this->assertContains($id, array_column($this->data('admin', 'notifications?view=archived')['rows'], 'id'));
        $this->ok('admin', "PATCH notifications/{$id}/restore");

        $this->makeTicket();
        $others = $this->unread('branch_manager');
        $this->ok('admin', 'notifications/read-all');
        $this->assertSame(0, $this->unread('admin'));
        $this->assertSame($others, $this->unread('branch_manager'), 'Only the own notifications are marked');
    }

    public function testAnnouncements(): void
    {
        $role = $this->id('roles', ['slug' => 'staff']);
        $this->assertStatusCode(403, 'staff', 'GET', 'announcements');
        $this->assertStatusCode(403, 'staff', 'POST', 'announcements', ['title' => 'x', 'message' => 'y']);
        $this->refused('admin', 'announcements', ['title' => '', 'message' => 'y']);
        $this->ok('admin', 'announcements', ['title' => 'Office closed', 'message' => 'On <b>Friday</b>', 'role_id' => $role, 'branch_id' => '']);
        $this->assertSame(1, $this->notifications('staff', 'announcement'));
        $this->assertSame(0, $this->notifications('technician', 'announcement'));
        $id = $this->id('notifications', ['type' => 'announcement']);
        $this->assertSame('On <b>Friday</b>', $this->data('staff', "notifications/{$id}")['n']['message'], 'Sent as text; the browser escapes it');
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'announcement_sent')->countAllResults());
    }

    public function testAccountEventsAreNotified(): void
    {
        $email = 'new.person@aaib.test';
        $this->ok('admin', 'users', ['employee_no' => 'N-100', 'full_name' => 'New Person', 'email' => $email, 'role_id' => $this->id('roles', ['slug' => 'staff']), 'branch_id' => $this->branch('HO'), 'password' => 'Temporary#2026', 'password_confirm' => 'Temporary#2026']);
        $id = $this->id('users', ['email' => $email]);
        $n  = db_connect()->table('notifications')->where(['user_id' => $id, 'type' => 'account_created'])->get()->getRowArray();
        $this->assertNotNull($n);
        $this->assertStringNotContainsString('Temporary#2026', implode(' ', $n));
        $this->assertSame(0, db_connect()->table('audit_logs')->like('new_values', 'Temporary#2026')->countAllResults(), 'No password in the audit log');
    }

    public function testWithoutMailServerTheApplicationKeepsWorking(): void
    {
        config('Email')->fromEmail = '';
        $form = ['email_enabled' => '1', 'notification_retention_days' => '365', 'backup_keep_days' => '14'];
        foreach (SchedulerService::JOBS as [, $setting]) {
            $form[$setting] = '60';
        }
        $this->go('super_admin', 'PUT', 'notification-settings', $form);
        $this->assertStringContainsString('no e-mail can be sent yet', $this->answer('message'));
        $this->assertSame('warning', $this->answer('data.level'));

        $ticket = $this->makeTicket();
        $this->assertSame('none', $this->row('notifications', $this->id('notifications', ['link' => "tickets/{$ticket}"]))['email_status']);
        $this->assertStringContainsString('email.fromEmail', service('scheduler')->run(true)['emails']);
        $this->refused('super_admin', 'notification-settings/test', [], 'email.fromEmail');
        $this->assertStatusCode(403, 'admin', 'GET', 'notification-settings');
        $this->refused('super_admin', 'PUT notification-settings', ['schedule_emails' => '7'] + $form);
    }

    public function testEmailIsSentOnceAndCarriesTheRecord(): void
    {
        $server = $this->mailServer();
        $ticket = $this->makeTicket();
        $no     = $this->row('tickets', $ticket)['ticket_no'];
        [$sent, $failed] = service('mailer')->deliverQueued();
        $this->assertGreaterThan(0, $sent);
        $this->assertSame(0, $failed);
        $this->assertSame([0, 0], service('mailer')->deliverQueued(), 'Nothing is sent twice');
        $mine = array_values(array_filter($server->sent, fn ($m) => in_array($this->user('admin')['email'], (array) $m['to'], true)));
        $this->assertCount(1, $mine);
        $this->assertStringContainsString($no, $mine[0]['body']);
        $this->assertStringContainsString(esc(setting('org_name')), $mine[0]['body']);
        $this->assertStringContainsString('tickets/' . $ticket, $mine[0]['text']);
        $this->assertSame($sent, db_connect()->table('notification_logs')->where('status', 'sent')->countAllResults());
    }

    public function testRefusedEmailIsTriedAgainAndThenGivenUp(): void
    {
        $server = $this->mailServer(false);
        $ticket = $this->makeTicket();
        $id     = $this->id('notifications', ['user_id' => $this->user('admin')['id'], 'link' => "tickets/{$ticket}"]);
        service('mailer')->deliverQueued();
        $n = $this->row('notifications', $id);
        $this->assertSame(['queued', '1'], [$n['email_status'], (string) $n['email_attempts']]);
        $this->assertGreaterThan(date('Y-m-d H:i:s', time() + 240), $n['email_next_at']);
        service('mailer')->deliverQueued();
        $this->assertSame('1', (string) $this->row('notifications', $id)['email_attempts'], 'It waits before the next attempt');

        $log = db_connect()->table('notification_logs')->where('notification_id', $id)->get()->getRowArray();
        $this->assertSame('failed', $log['status']);
        $this->assertStringNotContainsString('mail-secret', $log['error']);
        $this->assertStringNotContainsString('robot', $log['error']);
        $this->assertSame(1, $this->notifications('super_admin', 'system_alert'), 'The administrator is told once a day');

        for ($i = 0; $i < 4; $i++) {
            db_connect()->table('notifications')->update(['email_next_at' => null], ['id' => $id]);
            service('mailer')->deliverQueued();
        }
        $this->assertSame('failed', $this->row('notifications', $id)['email_status']);
        $this->assertSame(1, $this->notifications('super_admin', 'system_alert'));

        $server->works = true;
        $this->ok('super_admin', 'notification-settings/retry');
        service('mailer')->deliverQueued();
        $this->assertSame('sent', $this->row('notifications', $id)['email_status']);
    }

    public function testPreferencesStopEmailButNotTheNotification(): void
    {
        $this->mailServer();
        $this->ok('admin', 'PUT notifications/preferences', ['email_inventory' => '1']);
        $ticket = $this->makeTicket();
        $this->assertSame('none', $this->row('notifications', $this->id('notifications', ['user_id' => $this->user('admin')['id'], 'link' => "tickets/{$ticket}"]))['email_status']);
        $this->assertSame('queued', $this->row('notifications', $this->id('notifications', ['user_id' => $this->user('branch_manager')['id'], 'link' => "tickets/{$ticket}"]))['email_status']);
        $this->ok('admin', 'PUT notifications/preferences', ['email_tickets' => '1', 'email_inventory' => '1', 'email_maintenance' => '1', 'email_account' => '1', 'email_system' => '1']);
    }

    public function testInternalNotesStayOutOfEmails(): void
    {
        $server = $this->mailServer();
        $ticket = $this->makeTicket();
        $this->ok('admin', "tickets/{$ticket}/assign", ['technician_id' => $this->user('technician')['id']]);
        $this->ok('admin', "tickets/{$ticket}/comments", ['body' => 'Secret supplier dispute', 'is_internal' => '1']);
        $this->assertSame(1, db_connect()->table('notifications')->where(['type' => 'ticket_note', 'user_id' => $this->user('technician')['id']])->countAllResults());
        $this->assertSame(0, db_connect()->table('notifications')->where(['type' => 'ticket_note', 'user_id' => $this->user('staff')['id']])->countAllResults());
        service('mailer')->deliverQueued();
        $this->assertNotEmpty($server->sent);
        $this->assertStringNotContainsString('Secret supplier dispute', json_encode($server->sent));
    }

    public function testTemplates(): void
    {
        $server = $this->mailServer();
        $this->assertStatusCode(403, 'admin', 'PUT', 'notification-settings/templates/general', ['subject' => 'x', 'body' => 'y']);
        $this->refused('super_admin', 'PUT notification-settings/templates/ticket_created', ['subject' => 'x', 'body' => 'Hello {password}'], 'Unknown placeholder');
        $this->ok('super_admin', 'PUT notification-settings/templates/ticket_created', ['subject' => 'News {reference}', 'body' => '<script>x</script> Good day {name}']);
        $this->makeTicket();
        service('mailer')->deliverQueued();
        $this->assertStringContainsString('Good day Test', $server->sent[0]['body']);
        $this->assertStringNotContainsString('<script>', $server->sent[0]['body']);
        $this->ok('super_admin', 'notification-settings/templates/ticket_created/reset');
        $this->assertFalse(service('mailer')->template('ticket_created')['changed']);
    }

    public function testScheduledJobsNeverRepeatThemselves(): void
    {
        $item = $this->makeStockItem(20);
        $this->go('inventory_officer', 'GET', 'dashboard/summary');
        db_connect()->table('stock_levels')->update(['min_quantity' => 25], ['stock_item_id' => $item]);
        $asset = $this->makeAsset('HO', ['warranty_expiry' => date('Y-m-d', strtotime('+10 days'))]);
        $count = fn () => [db_connect()->table('notifications')->where(['type' => 'low_stock', 'link' => "stock/items/{$item}"])->countAllResults(), db_connect()->table('notifications')->where(['type' => 'warranty_expiring', 'link' => "assets/{$asset}"])->countAllResults()];
        $this->assertSame([0, 0], $count());
        $this->go(null, 'GET', 'health');
        service('scheduler')->run(true);
        $first = $count();
        $this->assertGreaterThan(0, $first[0]);
        $this->assertGreaterThan(0, $first[1]);
        service('scheduler')->run(true);
        service('scheduler')->run(true);
        $this->assertSame($first, $count(), 'Running again sends nothing twice');

        // Refilled and used up again: that is news
        $this->ok('inventory_officer', 'stock/in', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 30, 'reason' => 'Delivery']);
        $this->ok('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 40, 'reason' => 'Issue', 'issued_to' => $this->user('staff')['id']]);
        $this->assertSame(2 * $first[0], $count()[0]);

        $this->assertSame(1, db_connect()->table('scheduled_notification_logs')->where(['job' => 'cleanup', 'status' => 'completed'])->countAllResults(), 'Runs without a result share one line');
        $this->assertContains('low_stock', array_column($this->data('super_admin', 'notification-settings?view=jobs')['rows'], 'job'));
    }

    public function testScheduleFollowsTheIntervalsAndRunsOnlyOnceAtATime(): void
    {
        service('scheduler')->run(true);
        $this->assertSame([], service('scheduler')->run(), 'Nothing is due right after a run');
        db_connect()->table('scheduled_notification_logs')->where('job', 'tickets')->update(['finished_at' => date('Y-m-d H:i:s', time() - 3601)]);
        $this->assertSame(['tickets'], array_keys(service('scheduler')->run()));

        $other = \Config\Database::connect(null, false);
        $other->query('SELECT GET_LOCK(?, 0)', ['aaib_schedule_' . db_connect()->getDatabase()]);
        $this->assertNull(service('scheduler')->run(true));
        $other->query('SELECT RELEASE_LOCK(?)', ['aaib_schedule_' . db_connect()->getDatabase()]);
        $other->close();
        $this->assertIsArray(service('scheduler')->run(true));
    }

    public function testAFailedJobIsRecordedAndTheOthersContinue(): void
    {
        $broken = new class () extends SchedulerService {
            protected function perform(string $job): array
            {
                return $job === 'tickets' ? throw new \RuntimeException('Disk full') : parent::perform($job);
            }
        };
        $r = $broken->run(true);
        $this->assertSame('failed: Disk full', $r['tickets']);
        $this->assertCount(count(SchedulerService::JOBS), $r);
        $this->assertSame('failed', service('scheduler')->lastRuns()['tickets']['status']);
        $this->assertSame(1, db_connect()->table('notifications')->where(['type' => 'system_alert', 'user_id' => $this->user('super_admin')['id']])->like('title', 'job failed')->countAllResults());
    }

    public function testRetentionKeepsUnreadNotifications(): void
    {
        $row = ['user_id' => $this->user('staff')['id'], 'type' => 'announcement', 'category' => 'system', 'title' => 'Old', 'message' => 'x', 'created_at' => date('Y-m-d H:i:s', strtotime('-3 years'))];
        db_connect()->table('notifications')->insert($row);
        db_connect()->table('notifications')->insert($row + ['read_at' => date('Y-m-d H:i:s')]);
        $this->assertSame(1, service('notifier')->cleanUp());
        $this->assertSame(1, db_connect()->table('notifications')->where('title', 'Old')->countAllResults());
    }
}
