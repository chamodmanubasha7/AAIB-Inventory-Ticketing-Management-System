<?php

use Tests\Support\AppTestCase;

/** Phase 04: targets, calendar, workflow settings, dashboard, search and reports. */
final class TicketPolicyTest extends AppTestCase
{
    private const RULES = ['sla_calendar' => 'always', 'sla_start' => '', 'sla_end' => '', 'sla_holidays' => '', 'ticket_reminder_hours' => '4', 'ticket_reopen_days' => '14', 'ticket_feedback_scale' => '5'];

    private function assign(int $id): void
    {
        $this->ok('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']]);
    }

    private function targets(array $hours): array
    {
        $data = [];
        foreach (config('Aaib')->ticketPriorities as $p) {
            $data += ["description_{$p}" => 'Meaning of ' . $p, "response_{$p}" => $hours[$p][0] ?? '', "resolution_{$p}" => $hours[$p][1] ?? ''];
        }

        return $data;
    }

    private function change(int $id, array $data): void
    {
        db_connect()->table('tickets')->where('id', $id)->update($data);
    }

    private function step(string $from, string $to): int
    {
        return $this->id('ticket_status_transitions', ['from_status' => $from, 'to_status' => $to]);
    }

    /** Posts the whole form, as the page does. */
    private function steps(array $changes = []): array
    {
        $out = [];
        foreach (db_connect()->table('ticket_status_transitions')->get()->getResultArray() as $s) {
            $row = array_intersect_key($s, array_flip(['by_manager', 'by_technician', 'by_requester', 'note_required', 'is_active']));
            $out[$s['id']] = array_filter(($changes[$s['id']] ?? []) + $row, static fn ($v) => (string) $v === '1');
        }

        return ['step' => $out];
    }

    public function testWithoutTargetsNothingIsLate(): void
    {
        $id = $this->makeTicket(['priority' => 'critical']);
        $this->change($id, ['created_at' => date('Y-m-d H:i:s', strtotime('-1 year'))]);
        $this->assertSame([null, null], [$this->row('tickets', $id)['due_at'], $this->row('tickets', $id)['response_due_at']]);
        $this->assertStringNotContainsString($this->row('tickets', $id)['ticket_no'], $this->text('admin', 'tickets?view=overdue'));
        $this->assertSame(0, service('sla')->sendReminders());
    }

    public function testTargetsCanBeConfigured(): void
    {
        $this->refused('admin', 'PUT ticket-policies/targets', $this->targets(['high' => ['9', '8']]), 'longer');
        $this->refused('admin', 'PUT ticket-policies/targets', $this->targets(['high' => ['-1', '8']]));
        $this->refused('admin', 'PUT ticket-policies/targets', $this->targets(['high' => ['abc', '8']]));
        $this->ok('admin', 'PUT ticket-policies/targets', $this->targets(['high' => ['1.5', '8'], 'low' => ['', '100']]));
        $this->assertAudited('sla_policy_updated', $this->id('ticket_sla_policies', ['priority' => 'high']));

        $id = $this->makeTicket(['priority' => 'high']);
        $t  = $this->row('tickets', $id);
        $this->assertSame([5400, 28800], [strtotime($t['response_due_at']) - strtotime($t['created_at']), strtotime($t['due_at']) - strtotime($t['created_at'])]);
        $this->ok('admin', "tickets/{$id}/plan", ['priority' => 'low', 'due_at' => date('Y-m-d\TH:i', strtotime($t['due_at'])), 'reason' => 'Less urgent']);
        $t = $this->row('tickets', $id);
        $this->assertSame(360000, strtotime($t['resolution_due_at']) - strtotime($t['created_at']));
        $this->assertNull($t['response_due_at']);
        $this->assertSame($t['resolution_due_at'], $t['due_at'], 'The due date follows the target');
        $this->ok('admin', 'PUT ticket-policies/targets', $this->targets([]));
        $this->assertSame($t['due_at'], $this->row('tickets', $id)['due_at'], 'Existing tickets keep their targets');
    }

    public function testWorkingCalendar(): void
    {
        $this->refused('admin', 'PUT ticket-policies/rules', ['sla_calendar' => 'working', 'sla_start' => '17:00', 'sla_end' => '08:30', 'sla_days' => ['1']] + self::RULES, 'later');
        $this->refused('admin', 'PUT ticket-policies/rules', ['sla_calendar' => 'working', 'sla_start' => '08:30', 'sla_end' => '16:30'] + self::RULES, 'working day');
        $this->refused('admin', 'PUT ticket-policies/rules', ['sla_holidays' => '31.12.2026'] + self::RULES, 'not a date');
        $this->ok('admin', 'PUT ticket-policies/rules', ['sla_calendar' => 'working', 'sla_start' => '08:30', 'sla_end' => '16:30', 'sla_days' => ['1', '2', '3', '4', '5'], 'sla_holidays' => "2027-01-04\n2027-01-04"] + self::RULES);
        $add = static fn (string $from, float $hours) => date('Y-m-d H:i', service('sla')->add(strtotime($from), $hours));
        $this->go('admin', 'GET', 'ticket-policies');
        $this->assertSame('2026-12-30 12:00', $add('2026-12-30 10:00', 2));
        $this->assertSame('2026-12-31 09:30', $add('2026-12-30 15:30', 2), 'Continues on the next working day');
        $this->assertSame('2026-12-30 09:30', $add('2026-12-30 05:00', 1), 'Starts with the working day');
        $this->assertSame('2027-01-05 09:30', $add('2027-01-01 15:30', 2), 'Weekend and holiday do not count');
        $this->assertSame('2027-01-01 16:30', $add('2027-01-01 08:30', 8));
        $this->ok('admin', 'PUT ticket-policies/rules', self::RULES);
    }

    public function testRemindersAreSentOnce(): void
    {
        $late = $this->makeTicket();
        $soon = $this->makeTicket();
        $this->assign($late);
        $this->assign($soon);
        $wait = $this->makeTicket();
        $this->change($late, ['due_at' => date('Y-m-d H:i:s', time() - 3600)]);
        $this->change($soon, ['due_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $this->change($wait, ['response_due_at' => date('Y-m-d H:i:s', time() - 60)]);
        $this->assertSame(3, service('sla')->sendReminders());
        $this->assertSame(0, service('sla')->sendReminders());
        foreach ([['technician', 'ticket_overdue', $late], ['admin', 'ticket_overdue', $late], ['technician', 'ticket_due_soon', $soon], ['admin', 'ticket_response_late', $wait]] as [$role, $type, $id]) {
            $this->assertSame(1, $this->notifications($role, $type, $id), "{$type} for {$role}");
        }
        $this->change($late, ['due_at' => date('Y-m-d H:i:s', time() - 1800)]);
        $this->assertSame(1, service('sla')->sendReminders(), 'A new date is reported again');
        foreach ([$late, $soon, $wait] as $id) {
            $this->change($id, ['due_at' => null, 'response_due_at' => null]);
        }
    }

    public function testWorkflowIsConfigurable(): void
    {
        $id   = $this->makeTicket();
        $step = $this->step('submitted', 'under_review');
        $this->ok('admin', 'PUT ticket-policies/workflow', $this->steps([$step => ['is_active' => 0]]));
        $this->refused('admin', "tickets/{$id}/status", ['status' => 'under_review'], 'cannot change');
        $this->ok('admin', 'PUT ticket-policies/workflow', $this->steps([$step => ['is_active' => 1, 'note_required' => 1]]));
        $this->refused('admin', "tickets/{$id}/status", ['status' => 'under_review'], 'reason');
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'under_review', 'note' => 'Because']);
        $this->refused('admin', 'PUT ticket-policies/workflow', $this->steps([$step => ['by_manager' => 0]]), 'Choose who');
        $this->ok('admin', 'PUT ticket-policies/workflow', $this->steps([$this->step('resolved', 'reopened') => ['note_required' => 0]]));
        $this->assertSame('1', (string) $this->row('ticket_status_transitions', $this->step('resolved', 'reopened'))['note_required'], 'Reopening always needs a reason');

        foreach ([['submitted', 'closed'], ['submitted', 'assigned'], ['closed', 'in_progress'], ['x', 'pending'], ['pending', 'pending'], ['in_progress', 'reopened']] as [$from, $to]) {
            $this->refused('admin', 'ticket-policies/steps', ['from_status' => $from, 'to_status' => $to, 'who' => 'by_manager'], 'not possible');
        }
        $this->refused('admin', 'ticket-policies/steps', ['from_status' => 'submitted', 'to_status' => 'rejected', 'who' => 'by_manager'], 'already');
        $this->ok('admin', 'ticket-policies/steps', ['from_status' => 'submitted', 'to_status' => 'pending', 'who' => 'by_manager']);
        $this->ok('admin', 'tickets/' . $this->makeTicket() . '/status', ['status' => 'pending', 'note' => 'Now allowed']);
        $this->assertAudited('workflow_updated', $this->step('submitted', 'pending'));
    }

    public function testRatingScaleIsConfigurable(): void
    {
        $this->ok('admin', 'PUT ticket-policies/rules', ['ticket_feedback_scale' => '10'] + self::RULES);
        $id = $this->makeTicket();
        $this->assign($id);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'Done']);
        $this->ok('staff', "tickets/{$id}/feedback", ['rating' => 9]);
        $this->assertSame('10', (string) $this->row('ticket_feedback', $this->id('ticket_feedback', ['ticket_id' => $id]))['scale']);
        $this->ok('admin', 'PUT ticket-policies/rules', self::RULES);
        [$rows] = $this->report('technician-work');
        $this->assertEqualsWithDelta(4.5, (float) array_column($rows, null, 'employee_no')[$this->user('technician')['employee_no']]['rating'], 0.01, 'Nine of ten is the same as 4.5 of five');
    }

    /** @return array{0:array,1:int} */
    private function report(string $key, array $f = [], string $role = 'super_admin'): array
    {
        $this->go($role, 'GET', 'reports');

        return service('reports')->run(service('reports')->get($key), $f, 200);
    }

    public function testDashboardSearchAndReportsAgree(): void
    {
        $db   = db_connect();
        $tag  = 'Needle' . bin2hex(random_bytes(3));
        $tech = $this->user('technician');
        $a    = $this->makeTicket(['subject' => $tag . ' one', 'priority' => 'critical']);
        $b    = $this->makeTicket(['subject' => $tag . ' two', 'priority' => 'low', 'category_id' => $this->id('ticket_categories', ['name' => 'Vehicle Maintenance'])]);
        $c    = $this->makeTicket(['subject' => $tag . ' three']);
        $d    = $this->makeTicket(['subject' => $tag . ' four']);
        $this->assign($a);
        $this->change($a, ['due_at' => date('Y-m-d H:i:s', time() - 7200)]);
        foreach ([$c, $d] as $id) {
            $this->change($id, ['response_due_at' => date('Y-m-d H:i:s', time() + 3600), 'resolution_due_at' => date('Y-m-d H:i:s', $id === $c ? time() + 3600 : time() - 3600)]);
            $this->assign($id);
            $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
            $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'Done']);
        }
        $this->ok('staff', "tickets/{$c}/status", ['status' => 'closed']);
        $this->ok('staff', "tickets/{$d}/status", ['status' => 'reopened', 'note' => 'Again']);
        $this->ok('technician', "tickets/{$d}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$d}/status", ['status' => 'pending', 'note' => 'Part ordered', 'waiting_for' => 'parts']);

        // Dashboard
        $shown = $this->data('admin', 'dashboard/tickets')['n'];
        $n    = service('ticketDashboard')->counts();
        $this->assertSame($db->table('tickets')->countAllResults(), $n['total']);
        foreach (config('Aaib')->ticketStatuses as $s) {
            $this->assertSame($db->table('tickets')->where('status', $s)->countAllResults(), $n[$s], $s);
        }
        $this->assertGreaterThan(0, $n['overdue']);
        $this->assertEquals($n, $shown, 'The dashboard shows these figures');
        $this->text('staff', 'dashboard/tickets');
        $this->assertSame($db->table('tickets')->where('requester_id', $this->user('staff')['id'])->countAllResults(), service('ticketDashboard')->counts()['total']);

        // Search and filters
        $no   = fn (int $id) => $this->row('tickets', $id)['ticket_no'];
        $find = function (array $q, array $expected) use ($tag, $no, $a, $b, $c, $d) {
            $html = $this->text('admin', 'tickets?' . http_build_query($q + ['q' => $tag]));
            $this->assertSame(array_map($no, $expected), array_values(array_filter(array_map($no, [$a, $b, $c, $d]), static fn ($x) => str_contains($html, $x))), json_encode($q));
        };
        $find([], [$a, $b, $c, $d]);
        $find(['status' => 'open'], [$a, $b, $d]);
        $find(['status' => 'closed'], [$c]);
        $find(['priority' => 'critical'], [$a]);
        $find(['category_id' => $this->id('ticket_categories', ['name' => 'Vehicle Maintenance'])], [$b]);
        $find(['technician_id' => $tech['id']], [$a, $c, $d]);
        $find(['view' => 'unassigned'], [$b]);
        $find(['view' => 'overdue'], [$a]);
        $find(['branch_id' => $this->branch('HO')], []);
        $find(['due_from' => date('Y-m-d', time() - 7200), 'due_to' => date('Y-m-d', time() - 7200)], [$a]);
        $find(['from' => date('Y-m-d', strtotime('+1 day'))], []);
        $find(['q' => $no($b)], [$b]);
        $this->assertStringContainsString($no($a), $this->text('admin', 'tickets?q=' . $this->user('staff')['employee_no']));
        $this->assertStringNotContainsString($no($a), $this->text('admin', 'tickets?q=' . rawurlencode("x' OR 1=1 -- ")));

        // Reports
        $total = $db->table('tickets')->countAllResults();
        $this->assertSame($total, $this->report('total-tickets')[1]);
        foreach (['closed-tickets' => $c, 'overdue-tickets' => $a, 'critical-tickets' => $a, 'pending-tickets' => $d, 'reopened-tickets' => $d, 'open-tickets' => $b, 'new-tickets' => $b] as $key => $id) {
            $this->assertContains($no($id), array_column($this->report($key, ['q' => $tag])[0], 'ticket_no'), $key);
        }
        $this->assertSame([], $this->report('resolved-tickets', ['q' => $tag])[0]);
        $this->assertSame([$no($a)], array_column($this->report('total-tickets', ['q' => $tag, 'priority' => 'critical', 'technician_id' => (string) $tech['id']])[0], 'ticket_no'));
        foreach (['branch-tickets', 'department-tickets', 'ticket-summary', 'priority-tickets'] as $key) {
            $this->assertSame($total, array_sum(array_column($this->report($key)[0], 'total')), $key);
        }
        $this->assertSame($db->table('ticket_assignments')->countAllResults(), $this->report('ticket-assignments')[1]);
        $sla = array_column($this->report('sla-performance')[0], null, 'name')['medium'];
        $this->assertSame([2, 2, 0], [(int) $sla['response_total'], (int) $sla['response_met'], (int) $sla['response_missed']]);
        $this->assertSame([1, 1], [(int) $sla['total'], (int) $sla['met']], 'The reopened ticket has no target any more');
        $this->assertContains($no($c), array_column($this->report('resolution-time')[0], 'ticket_no'));
        $this->assertSame($n['total'], $this->report('total-tickets', [], 'branch_manager')[1]);
        $this->assertSame(0, $this->report('total-tickets', ['branch_id' => (string) $this->branch('HO')], 'branch_manager')[1]);
        $this->assertStringStartsWith('%PDF-', $this->text('admin', 'reports/sla-performance/pdf'));
        $this->assertStringStartsWith('PK', $this->text('admin', 'reports/overdue-tickets/excel'));

        // Workload
        $row = array_column(service('ticketDashboard')->workload(), null, 'id')[$tech['id']] ?? null;
        $this->assertSame($db->table('tickets')->where('technician_id', $tech['id'])->whereIn('status', config('Aaib')->ticketOpen)->countAllResults(), $row['open'] ?? -1);
        $this->assertStringContainsString($tech['full_name'], $this->text('admin', 'ticket-workload'));
    }
}
