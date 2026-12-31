<?php

use Tests\Support\AppTestCase;

/** Scenarios 14-17: tickets. Maintenance has tests of its own. */
final class SupportTest extends AppTestCase
{
    private function assigned(array $data = []): int
    {
        $id = $this->makeTicket($data);
        $this->ok('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']]);

        return $id;
    }

    public function testCreateAndEditTicket(): void
    {
        $id = $this->makeTicket(['priority' => 'critical']);
        $t  = $this->row('tickets', $id);
        $this->assertMatchesRegularExpression('/^TKT-\d{4}-\d{5}$/', $t['ticket_no']);
        $this->assertSame('submitted', $t['status']);
        $this->assertNotified('admin', 'ticket_critical');
        $this->assertAudited('ticket_created', $id);

        $data = ['subject' => 'Changed subject', 'description' => 'More detail', 'category_id' => $t['category_id'], 'priority' => 'low'];
        $this->ok('staff', "PUT tickets/{$id}", $data);
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'under_review']);
        $this->refused('staff', "PUT tickets/{$id}", $data, 'no longer');
        $this->refused('staff', 'tickets', ['subject' => 'abc', 'description' => '', 'category_id' => 1, 'priority' => 'urgent']);
        $this->assertStatusCode(404, 'technician', 'GET', "tickets/{$id}");
    }

    public function testDueDateFollowsThePriority(): void
    {
        db_connect()->table('ticket_sla_policies')->where('priority', 'high')->update(['resolution_hours' => 8]);
        $t = $this->row('tickets', $this->makeTicket(['priority' => 'high']));
        $this->assertSame(8 * 3600, strtotime($t['due_at']) - strtotime($t['created_at']));
    }

    public function testAssignAndReassign(): void
    {
        $id = $this->makeTicket();
        $this->assertStatusCode(403, 'staff', 'POST', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']]);
        $this->refused('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('staff')['id']], 'technician');
        $this->ok('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']]);
        $this->assertSame('assigned', $this->row('tickets', $id)['status']);
        $this->assertNotified('technician', 'ticket_assigned');

        $second                 = $this->user('technician');
        $second['employee_no'] = 'T-106';
        $second['email']       = bin2hex(random_bytes(4)) . '@aaib.test';
        unset($second['id']);
        db_connect()->table('users')->insert($second);
        $this->ok('admin', "tickets/{$id}/assign", ['technician_id' => db_connect()->insertID()]);
        $this->assertSame(2, db_connect()->table('ticket_assignments')->where('ticket_id', $id)->countAllResults());
        $this->assertSame(1, db_connect()->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null])->countAllResults());
        $this->assertNotified('technician', 'ticket_reassigned');
        $this->assertStatusCode(404, 'technician', 'GET', "tickets/{$id}");
    }

    public function testFullTicketWorkflow(): void
    {
        $id = $this->assigned();
        $this->refused('technician', "tickets/{$id}/status", ['status' => 'closed']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->refused('technician', "tickets/{$id}/status", ['status' => 'pending', 'note' => ''], 'reason');
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'pending', 'note' => 'Waiting for a part']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$id}/comments", ['body' => 'SECRET internal note', 'is_internal' => '1']);
        $this->ok('technician', "tickets/{$id}/comments", ['body' => 'Public answer']);
        $html = (string) $this->go('staff', 'GET', "tickets/{$id}")->response()->getBody();
        $this->assertStringContainsString('Public answer', $html);
        $this->assertStringNotContainsString('SECRET', $html);

        $this->refused('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => ' '], 'solved');
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'Replaced the cable']);
        $this->assertNotified('staff', 'ticket_resolved');
        $this->refused('admin', "tickets/{$id}/feedback", ['rating' => 5]);
        $this->ok('staff', "tickets/{$id}/feedback", ['rating' => 5, 'feedback' => 'Quick']);
        $this->refused('staff', "tickets/{$id}/feedback", ['rating' => 1]);
        $this->ok('staff', "tickets/{$id}/status", ['status' => 'closed']);
        $this->refused('staff', "tickets/{$id}/comments", ['body' => 'Late']);

        $this->refused('staff', "tickets/{$id}/status", ['status' => 'reopened', 'note' => ''], 'reason');
        $this->ok('staff', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Same problem']);
        $this->assertNotified('technician', 'ticket_reopened');
        $this->assertNull($this->row('tickets', $id)['closed_at']);
        $history = array_column(db_connect()->table('ticket_history')->where(['ticket_id' => $id, 'event' => 'status'])->orderBy('id')->get()->getResultArray(), 'to_status');
        $this->assertSame(['submitted', 'assigned', 'in_progress', 'pending', 'in_progress', 'resolved', 'closed', 'reopened'], $history);
        $this->assertAudited('ticket_status_changed', $id);
    }

    public function testReopeningPeriodAndRejection(): void
    {
        $id = $this->makeTicket();
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'rejected', 'note' => 'Duplicate']);
        db_connect()->table('tickets')->where('id', $id)->update(['updated_at' => date('Y-m-d H:i:s', strtotime('-30 days'))]);
        $this->refused('staff', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Please']);
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Checked again']);
    }

    public function testNotificationsArePersonal(): void
    {
        $this->makeTicket();
        $n = $this->id('notifications', ['user_id' => $this->user('admin')['id']]);
        $this->assertStatusCode(404, 'staff', 'GET', "notifications/{$n}");
        $this->go('admin', 'GET', "notifications/{$n}")->assertOK();
        $this->ok('admin', "PATCH notifications/{$n}/read");
        $this->assertNotNull($this->row('notifications', $n)['read_at']);
        $this->ok('admin', 'notifications/read-all');
        $this->assertSame(0, db_connect()->table('notifications')->where(['user_id' => $this->user('admin')['id'], 'read_at' => null])->countAllResults());
    }
}
