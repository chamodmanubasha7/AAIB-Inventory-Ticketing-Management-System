<?php

namespace App\Controllers\Api;

use App\Services\EmailNotificationService;
use App\Services\SchedulerService;

/** E-mail, templates and automatic jobs. Account and password of the mail server stay in the .env file. */
class NotificationSettingsController extends BaseController
{
    public function index()
    {
        $view = $this->filters('view')['view'];
        $db   = db_connect();
        $seen = service('scheduler')->lastSeen();
        $data = ['view' => $view, 'problem' => service('mailer')->problem(), 'counts' => service('mailer')->counts(), 'late' => service('scheduler')->isLate($seen), 'seen' => $seen, 's' => $this->values()];
        if ($view === 'templates') {
            $data['changed'] = array_column($db->table('notification_templates t')->select('t.slug, t.updated_at, u.full_name')->join('users u', 'u.id = t.updated_by', 'left')->get()->getResultArray(), null, 'slug');
        } elseif ($view === 'log') {
            $data['rows'] = $db->table('notification_logs l')->select('l.*, u.full_name')->join('users u', 'u.id = l.user_id', 'left')->orderBy('l.id', 'DESC')->limit(100)->get()->getResultArray();
        } elseif ($view === 'jobs') {
            $data += ['last' => service('scheduler')->lastRuns(), 'rows' => $db->table('scheduled_notification_logs')->orderBy('id', 'DESC')->limit(100)->get()->getResultArray()];
        }

        return $this->ok($data);
    }

    /** Settings of this page, which other users do not receive */
    private function values(): array
    {
        $keys = ['email_enabled', ...array_column(SchedulerService::JOBS, 1), 'notification_retention_days', 'backup_keep_days'];

        return array_combine($keys, array_map('setting', $keys));
    }

    public function save()
    {
        $rules = [
            'notification_retention_days' => ['Keep notifications', 'required|is_natural_no_zero|greater_than_equal_to[30]|less_than_equal_to[3650]'],
            'backup_keep_days'            => ['Keep automatic backups', 'required|is_natural_no_zero|less_than_equal_to[365]'],
        ];
        foreach (SchedulerService::JOBS as [$name, $setting]) {
            $rules[$setting] = [$name, 'required|in_list[' . implode(',', array_keys(SchedulerService::INTERVALS)) . ']'];
        }
        $data                  = $this->check($rules);
        $data['email_enabled'] = $this->post('email_enabled') === '1' ? '1' : '0';
        service('settings')->save(array_map('strval', $data));
        $problem = $data['email_enabled'] === '1' ? service('mailer')->problem() : null;

        return $this->ok($problem ? ['level' => 'warning'] : null, $problem ? "Settings saved, but no e-mail can be sent yet. {$problem}" : 'Settings saved.');
    }

    /** Sends a test message to the signed-in administrator only. */
    public function test()
    {
        if (! service('throttler')->check(md5('mailtest' . service('auth')->id()), 5, 300)) {
            $this->fail('Too many tests. Wait a few minutes and try again.', 429);
        }
        if ($problem = service('mailer')->problem()) {
            $this->fail($problem);
        }
        $ok = service('mailer')->sendTemplate('general', service('auth')->user(), ['title' => 'Test message', 'message' => 'E-mail works. This message was sent from the notification settings.', 'link' => site_url('notification-settings')]);

        if (! $ok) {
            $this->fail('The test message could not be sent. The delivery log shows the reason.');
        }

        return $this->ok(null, 'The mail server accepted the test message. Check your inbox.');
    }

    public function retry()
    {
        return $this->act(static fn () => service('mailer')->retryFailed(), 'Failed messages are waiting to be sent again.');
    }

    public function runJobs()
    {
        $result = service('scheduler')->run(true, 'manual');
        if ($result === null) {
            return $this->ok(['level' => 'warning'], 'The jobs are running at this moment. Look again in a minute.');
        }
        $failed = array_filter($result, static fn ($r) => str_starts_with($r, 'failed'));

        return $this->ok($failed ? ['level' => 'error'] : null, $failed ? 'Some jobs failed. See the history below.' : 'All jobs have run.');
    }

    public function template(string $slug)
    {
        $this->must(isset(EmailNotificationService::TEMPLATES[$slug]));
        $me = service('auth')->user();
        [, $html] = service('mailer')->render($slug, ['name' => $me['full_name'], 'title' => 'Example title', 'message' => 'TKT-2026-00012: Example text of a notification.', 'reference' => 'TKT-2026-00012', 'link' => site_url('dashboard')]);

        return $this->ok(['slug' => $slug, 'name' => EmailNotificationService::TEMPLATES[$slug][0], 't' => service('mailer')->template($slug), 'preview' => $html]);
    }

    public function saveTemplate(string $slug)
    {
        $this->must(isset(EmailNotificationService::TEMPLATES[$slug]));
        $d = $this->check(['subject' => ['Subject', 'required|max_length[200]'], 'body' => ['Text', 'required|max_length[5000]']]);

        return $this->act(static fn () => service('mailer')->saveTemplate($slug, $d['subject'], $d['body']), 'Template saved.', 'notification-settings/templates/' . $slug);
    }

    public function resetTemplate(string $slug)
    {
        $this->must(isset(EmailNotificationService::TEMPLATES[$slug]));
        service('mailer')->resetTemplate($slug);

        return $this->ok(null, 'The original text is used again.');
    }
}
