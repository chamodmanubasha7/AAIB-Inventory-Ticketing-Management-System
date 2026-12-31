<?php

use Tests\Support\MaintenanceTestCase;

/** Phase 05: requests, planning, technicians, recurring schedules, calendar and reminders. */
final class MaintenancePlanningTest extends MaintenanceTestCase
{
    private function request(int $asset, array $data = []): array
    {
        return $data + ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'high', 'problem_description' => 'Paper jam ' . bin2hex(random_bytes(4))];
    }

    /** Equipment in the hands of the staff member */
    private function held(): int
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);

        return $asset;
    }

    private function schedule(int $asset, array $data = []): int
    {
        $this->ok('admin', 'maintenance/schedules', $data + ['asset_id' => $asset, 'title' => 'Service', 'maintenance_type' => 'preventive', 'priority' => 'medium', 'recurrence' => 'monthly', 'start_date' => date('Y-m-d', strtotime('+3 days')), 'technician_id' => $this->tech()]);

        return $this->id('maintenance_schedules', ['asset_id' => $asset]);
    }

    public function testRequestToApprovedJob(): void
    {
        $asset = $this->held();
        $this->refused('staff', 'maintenance/requests', $this->request($asset, ['problem_description' => '']));
        $this->refused('staff', 'maintenance/requests', $this->request($asset, ['requested_date' => '2020-01-01']), 'past');
        $this->refused('staff', 'maintenance/requests', $this->request($this->makeAsset('HO')), 'your own branch');
        $form = $this->request($asset);
        $this->ok('staff', 'maintenance/requests', $form);
        $r = $this->id('maintenance_requests', ['asset_id' => $asset]);
        $this->assertMatchesRegularExpression('/^MRQ-\d{4}-\d{5}$/', $this->row('maintenance_requests', $r)['request_no']);
        $this->assertNotified('branch_manager', 'maintenance_requested');
        $this->refused('staff', 'maintenance/requests', $form + ['distinct' => '1'], 'already reported');
        $this->refused('staff', 'maintenance/requests', $this->request($asset), 'different problem');
        $this->ok('staff', 'maintenance/requests', $this->request($asset, ['distinct' => '1']));

        $this->ok('staff', "PUT maintenance/requests/{$r}", ['priority' => 'medium'] + $form);
        $this->ok('staff', "maintenance/requests/{$r}/comments", ['comment' => 'Second floor']);
        $this->assertStatusCode(403, 'staff', 'POST', "maintenance/requests/{$r}/approve");
        $this->ok('branch_manager', "maintenance/requests/{$r}/start-review");
        $this->refused('staff', "PUT maintenance/requests/{$r}", $form, 'no longer');
        $this->ok('branch_manager', "maintenance/requests/{$r}/approve", ['note' => 'Please hurry']);
        $this->refused('admin', "maintenance/requests/{$r}/approve");
        $jobs = db_connect()->table('maintenance_records')->where('request_id', $r)->get()->getResultArray();
        $this->assertCount(1, $jobs);
        $this->assertSame(['requested', 'medium'], [$jobs[0]['status'], $jobs[0]['priority']]);
        $this->assertNotified('staff', 'maintenance_request_approved');

        $m     = $jobs[0]['id'];
        $state = fn () => $this->row('maintenance_requests', $r)['status'];
        $this->ok('admin', "PUT maintenance/{$m}", ['technician_id' => $this->tech(), 'scheduled_date' => date('Y-m-d')]);
        $this->assertSame('scheduled', $state());
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->assertSame('in_progress', $state());
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->ok('admin', "maintenance/{$m}/complete");
        $this->assertSame('completed', $state());
        $this->assertSame('allocated', $this->row('assets', $asset)['status']);
        $this->assertStringContainsString('Second floor', $this->text('staff', "maintenance/requests/{$r}"));
        $this->assertStatusCode(403, 'staff', 'GET', "maintenance/{$m}");
    }

    public function testRejectCancelAndForeignRequests(): void
    {
        $asset = $this->held();
        $this->ok('staff', 'maintenance/requests', $this->request($asset));
        $r = $this->id('maintenance_requests', ['asset_id' => $asset]);
        $this->refused('admin', "maintenance/requests/{$r}/reject", ['note' => ''], 'reason');
        $this->ok('admin', "maintenance/requests/{$r}/reject", ['note' => 'Not our equipment']);
        $this->assertNotified('staff', 'maintenance_request_rejected');
        $this->assertSame(0, $this->counted('maintenance_records', ['request_id' => $r]));
        $this->assertStringContainsString('Not our equipment', $this->text('staff', "maintenance/requests/{$r}"));

        $this->ok('staff', 'maintenance/requests', $this->request($asset));
        $r = $this->id('maintenance_requests', ['asset_id' => $asset]);
        $this->assertStatusCode(404, 'technician', 'GET', "maintenance/requests/{$r}");
        $this->ok('staff', "maintenance/requests/{$r}/cancel");
        $this->refused('staff', "maintenance/requests/{$r}/cancel", []);

        $far = $this->makeAsset('HO');
        $this->ok('admin', 'maintenance/requests', $this->request($far));
        $r = $this->id('maintenance_requests', ['asset_id' => $far]);
        $this->assertStatusCode(404, 'branch_manager', 'GET', "maintenance/requests/{$r}");
        $this->assertStatusCode(404, 'branch_manager', 'POST', "maintenance/requests/{$r}/approve");
        $this->refused('branch_manager', 'maintenance/requests', $this->request($far));
    }

    public function testRequestFiles(): void
    {
        $asset = $this->held();
        $this->go('staff', 'GET', 'dashboard/summary');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);
        $r   = service('maintenanceRequests')->submit($this->request($asset), [$this->upload('jam.png', $png)]);
        $f   = $this->id('maintenance_attachments', ['request_id' => $r]);
        foreach (['staff' => 200, 'branch_manager' => 200, 'admin' => 200, 'technician' => 404] as $role => $code) {
            $this->assertStatusCode($code, $role, 'GET', "files/maintenance/{$f}");
        }
    }

    public function testDuplicateJobsNeedAConfirmation(): void
    {
        $asset = $this->makeAsset('HO');
        $form  = ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Noise'];
        $this->ok('admin', 'maintenance', $form);
        $this->refused('admin', 'maintenance', $form, 'different problem');
        $this->ok('admin', 'maintenance', ['problem_description' => 'Broken hinge', 'distinct' => '1'] + $form);
        $this->ok('admin', 'maintenance', ['maintenance_type' => 'inspection'] + $form);
        $this->assertSame(3, $this->counted('maintenance_records', ['asset_id' => $asset]));
    }

    public function testAssignReassignAndReschedule(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('admin', 'maintenance', ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Noise']);
        $m    = $this->id('maintenance_records', ['asset_id' => $asset]);
        $day  = static fn (int $n) => date('Y-m-d', strtotime("+{$n} days"));
        $plan = ['technician_id' => $this->tech(), 'scheduled_date' => $day(2), 'start_time' => '09:00', 'end_time' => '11:00', 'expected_completion' => $day(3), 'instructions' => 'Bring tools'];
        $this->refused('admin', "PUT maintenance/{$m}", ['technician_id' => $this->user('staff')['id']] + $plan, 'technician');
        $this->refused('admin', "PUT maintenance/{$m}", ['end_time' => '08:00'] + $plan, 'after the start');
        $this->refused('admin', "PUT maintenance/{$m}", ['scheduled_date' => '2020-01-01'] + $plan, 'past');
        $this->refused('admin', "PUT maintenance/{$m}", ['expected_completion' => $day(1)] + $plan, 'before');
        $this->assertStatusCode(403, 'branch_manager', 'PUT', "maintenance/{$m}", $plan);
        $this->ok('admin', "PUT maintenance/{$m}", $plan);
        $this->assertNotified('technician', 'maintenance_assigned');
        $this->ok('technician', "maintenance/{$m}/accept");
        $this->refused('technician', "maintenance/{$m}/accept", []);

        $this->refused('admin', "PUT maintenance/{$m}", ['scheduled_date' => $day(5), 'expected_completion' => $day(6)] + $plan, 'reason');
        $this->ok('admin', "PUT maintenance/{$m}", ['scheduled_date' => $day(5), 'expected_completion' => $day(6), 'note' => 'Office closed'] + $plan);
        $this->assertNotified('technician', 'maintenance_rescheduled');
        $second = $this->secondTech();
        $this->ok('admin', "PUT maintenance/{$m}", ['technician_id' => $second, 'scheduled_date' => $day(5), 'expected_completion' => $day(6), 'note' => 'On leave'] + $plan);
        $this->assertNotified('technician', 'maintenance_reassigned');
        $this->assertStatusCode(404, 'technician', 'GET', "maintenance/{$m}");
        $lines = db_connect()->table('maintenance_assignments')->where('maintenance_id', $m)->orderBy('id')->get()->getResultArray();
        $this->assertSame([['reassigned', $this->tech()], ['assigned', (string) $second]], array_map(static fn ($l) => [$l['status'], (string) $l['technician_id']], $lines));
        $this->assertNotNull($lines[0]['ended_at']);
        $this->assertStringContainsString('Office closed', $this->text('admin', "maintenance/{$m}"));
        $this->assertStringContainsString('Second Technician', $this->text('admin', 'maintenance/assignments?availability=available'));
    }

    public function testDatesOfASchedule(): void
    {
        $svc = service('maintenanceSchedules');
        $s   = static fn (string $r, string $start, ?string $end = null, ?int $days = null) => ['recurrence' => $r, 'start_date' => $start, 'end_date' => $end, 'interval_days' => $days];
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], $svc->dates($s('monthly', '2027-01-31'), '2027-01-01', '2027-05-01'), 'The end of the month does not drift');
        $this->assertSame(['2028-02-29', '2029-02-28', '2032-02-29'], array_values(array_diff($svc->dates($s('yearly', '2028-02-29'), '2028-01-01', '2032-12-31'), ['2030-02-28', '2031-02-28'])));
        $this->assertSame(['2027-01-15', '2027-04-15', '2027-07-15'], $svc->dates($s('quarterly', '2026-10-15'), '2027-01-01', '2027-08-01'));
        $this->assertSame(['2026-12-30', '2027-06-30'], $svc->dates($s('half_yearly', '2026-06-30'), '2026-12-01', '2027-07-01'));
        $this->assertSame(['2027-01-04', '2027-01-11'], $svc->dates($s('weekly', '2026-12-28', '2027-01-12'), '2027-01-01', '2027-02-01'));
        $this->assertSame(3, count($svc->dates($s('daily', '2027-03-01'), '2027-03-27', '2027-03-29')));
        $this->assertSame(['2027-01-11', '2027-01-21'], $svc->dates($s('custom', '2027-01-01', null, 10), '2027-01-02', '2027-01-21'));
        $this->assertSame(['2027-01-01'], $svc->dates($s('once', '2027-01-01'), '2026-01-01', '2028-01-01'));
        $this->assertNull($svc->next($s('once', '2027-01-01'), '2027-01-01'));
        $this->assertSame('2050-05-31', $svc->next($s('monthly', '2020-01-31'), '2050-05-01'));
    }

    public function testRecurringScheduleCreatesEachDateOnce(): void
    {
        $asset = $this->makeAsset('HO');
        $form  = ['asset_id' => $asset, 'title' => 'Oil', 'maintenance_type' => 'preventive', 'priority' => 'low', 'recurrence' => 'custom', 'start_date' => date('Y-m-d')];
        $this->refused('admin', 'maintenance/schedules', $form, 'how many days');
        $this->refused('admin', 'maintenance/schedules', ['recurrence' => 'weekly', 'end_date' => '2020-01-01'] + $form, 'end date');
        $this->refused('admin', 'maintenance/schedules', ['recurrence' => 'once', 'start_date' => '2020-01-01'] + $form, 'no date in the future');
        $s = $this->schedule($asset, ['recurrence' => 'custom', 'interval_days' => 90, 'template_id' => $this->id('maintenance_checklist_templates', [])]);
        $this->refused('admin', 'maintenance/schedules', ['title' => 'Service', 'recurrence' => 'weekly'] + $form, 'same title');
        $this->ok('admin', 'maintenance/schedules/generate');
        $this->ok('admin', 'maintenance/schedules/generate');
        $jobs = db_connect()->table('maintenance_records')->where('schedule_id', $s)->get()->getResultArray();
        $this->assertCount(1, $jobs, 'One open job per schedule');
        $due = date('Y-m-d', strtotime('+3 days'));
        $this->assertSame([$due, $due, 'scheduled'], [$jobs[0]['occurrence_date'], $jobs[0]['scheduled_date'], $jobs[0]['status']]);
        $m = (int) $jobs[0]['id'];
        $this->assertSame(1, $this->counted('maintenance_inspections', ['maintenance_id' => $m]));
        $this->assertSame(0, $this->counted('tickets', ['asset_id' => $asset]), 'A schedule creates no ticket');

        $this->ok('admin', "PUT maintenance/{$m}", ['technician_id' => $this->tech(), 'scheduled_date' => date('Y-m-d'), 'note' => 'Earlier']);
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->inspect($m);
        $this->ok('technician', "maintenance/{$m}/report", $this->report(['result' => 'serviced', 'condition_after' => 'excellent']));
        $this->ok('admin', "maintenance/{$m}/complete");
        $next = date('Y-m-d', strtotime('+93 days'));
        $this->assertSame($next, $this->row('maintenance_schedules', $s)['next_due_date'], 'Doing it early does not move the rhythm');
        $this->assertSame($next, $this->row('assets', $asset)['next_service_date']);
        $this->ok('admin', 'maintenance/schedules/generate');
        $this->assertSame(1, $this->counted('maintenance_records', ['schedule_id' => $s]));
        $this->assertStringContainsString('Service', $this->text('admin', 'maintenance/calendar?month=' . substr($next, 0, 7)));
    }

    public function testMissedDatesAreNotedAndTheLastDateEndsTheSchedule(): void
    {
        $asset = $this->makeAsset('HO');
        $s     = $this->schedule($asset, ['recurrence' => 'weekly', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+7 days'))]);
        $this->ok('admin', 'maintenance/schedules/generate');
        $m   = $this->id('maintenance_records', ['schedule_id' => $s]);
        $db  = db_connect();
        $old = date('Y-m-d', strtotime('-21 days'));
        $db->table('maintenance_schedules')->where('id', $s)->update(['start_date' => $old]);
        $db->table('maintenance_records')->where('id', $m)->update(['occurrence_date' => $old, 'scheduled_date' => $old]);
        $this->ok('admin', "maintenance/{$m}/status", ['status' => 'cancelled', 'note' => 'Nobody was there']);
        $this->assertSame(date('Y-m-d'), $this->row('maintenance_schedules', $s)['next_due_date']);
        $this->assertStringContainsString('2 date(s) were missed', $this->text('admin', "maintenance/schedules/{$s}"));
        for ($i = 0; $i < 2; $i++) {
            $this->ok('admin', 'maintenance/schedules/generate');
            $this->ok('admin', 'maintenance/' . $this->id('maintenance_records', ['schedule_id' => $s]) . '/status', ['status' => 'cancelled', 'note' => 'Holiday']);
        }
        $this->assertSame(['completed', null], [$this->row('maintenance_schedules', $s)['status'], $this->row('maintenance_schedules', $s)['next_due_date']]);
        $this->ok('admin', 'maintenance/schedules/generate');
        $this->assertSame(3, $this->counted('maintenance_records', ['schedule_id' => $s]));
    }

    public function testPauseCancelAndDisposedAssets(): void
    {
        $asset = $this->makeAsset('HO');
        $s     = $this->schedule($asset);
        $this->ok('admin', "maintenance/schedules/{$s}/status", ['status' => 'paused']);
        $this->ok('admin', 'maintenance/schedules/generate');
        $this->assertSame(0, $this->counted('maintenance_records', ['schedule_id' => $s]));
        $this->ok('admin', "maintenance/schedules/{$s}/status", ['status' => 'active']);
        $this->refused('admin', "maintenance/schedules/{$s}/status", ['status' => 'cancelled', 'note' => ''], 'reason');
        $this->ok('admin', "assets/{$asset}/dispose", ['reason' => 'Beyond repair', 'method' => 'scrapped', 'disposed_on' => date('Y-m-d')]);
        $this->assertSame('cancelled', $this->row('maintenance_schedules', $s)['status']);
        $this->ok('admin', 'maintenance/schedules/generate');
        $this->assertSame(0, $this->counted('maintenance_records', ['schedule_id' => $s]));
        $this->refused('admin', 'maintenance', ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'x'], 'cannot be maintained');
        $this->refused('admin', "maintenance/schedules/{$s}/status", ['status' => 'active']);
        $this->go('admin', 'GET', "maintenance/history?asset_id={$asset}")->assertOK();
    }

    public function testRemindersAreSentOnce(): void
    {
        $soon = $this->job($this->makeAsset('TB1'), ['scheduled_date' => date('Y-m-d', strtotime('+2 days'))]);
        $late = $this->job($this->makeAsset('TB1'));
        db_connect()->table('maintenance_records')->where('id', $late)->update(['scheduled_date' => date('Y-m-d', strtotime('-2 days'))]);
        $count = fn (string $type, int $id) => $this->counted('notifications', ['user_id' => $this->tech(), 'type' => $type, 'link' => "maintenance/{$id}"]);
        for ($i = 0; $i < 2; $i++) {
            \Config\Services::resetSingle('auth');
            $_SESSION = [];
            service('maintenance')->sendReminders();
        }
        $this->assertSame([1, 1], [$count('maintenance_upcoming', $soon), $count('maintenance_overdue', $late)]);
        $no = $this->row('maintenance_records', $late)['maintenance_no'];
        $this->assertStringContainsString($no, $this->text('technician', 'maintenance?view=overdue'));
        $this->assertStringNotContainsString($no, $this->text('technician', 'maintenance?view=upcoming'));
    }

    public function testSearchAndFilters(): void
    {
        $asset = $this->makeAsset('TB1');
        $m     = $this->job($asset, ['maintenance_type' => 'emergency', 'priority' => 'critical', 'scheduled_date' => date('Y-m-d', strtotime('+400 days'))]);
        $this->ok('admin', "maintenance/{$m}/work-order", ['instructions' => 'Look']);
        $no    = $this->row('maintenance_records', $m)['maintenance_no'];
        $order = $this->row('maintenance_work_orders', $this->id('maintenance_work_orders', ['maintenance_id' => $m]))['work_order_no'];
        $other = $this->row('maintenance_records', $this->job($this->makeAsset('HO'), ['maintenance_type' => 'inspection']))['maintenance_no'];
        foreach ([['q' => $no], ['q' => $order], ['q' => $this->row('assets', $asset)['asset_code']], ['type' => 'emergency'], ['priority' => 'critical'], ['branch_id' => $this->branch('TB1')]] as $f) {
            $html = $this->text('admin', 'maintenance?' . http_build_query($f + ['sort' => 'date', 'dir' => 'desc']));
            $this->assertStringContainsString($no, $html, json_encode($f));
            $this->assertStringNotContainsString($other, $html, json_encode($f));
        }
        $this->assertStringContainsString($no, $this->text('admin', 'search?q=' . $no));
        $this->go('admin', 'GET', 'maintenance?sort=' . urlencode("id; DROP") . "&q=%27%22%25_&category_id=abc&from=xx")->assertOK();
        $this->assertStringContainsString($no, $this->text('admin', 'maintenance/work-orders?q=' . $order));
    }

    public function testDashboardCountsRealRecords(): void
    {
        $this->assertSame($this->counted('maintenance_records'), (int) $this->data('admin', 'dashboard/maintenance')['n']['total']);
        $this->assertNotNull($this->answer('data.cost'));
        $this->assertNull($this->data('inventory_officer', 'dashboard/maintenance')['cost'], 'Without the permission no cost is sent');
        $this->assertStringNotContainsString('Cost', json_encode(array_column($this->answer('data.charts'), 'title')));
    }
}
