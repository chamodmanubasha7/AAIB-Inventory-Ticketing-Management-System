<?php

use App\Exceptions\BusinessException;
use Tests\Support\AppTestCase;

/** Phase 04: creation, assignment, conversation, files, feedback and who may do what. */
final class TicketTest extends AppTestCase
{
    private function assign(int $id, array $data = [], string $by = 'admin'): void
    {
        $this->ok($by, "tickets/{$id}/assign", $data + ['technician_id' => $this->user('technician')['id']]);
    }

    private function solved(array $data = []): int
    {
        $id = $this->makeTicket($data);
        $this->assign($id);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'Replaced the part']);

        return $id;
    }

    private function rows(string $table, array $where): int
    {
        return db_connect()->table($table)->where($where)->countAllResults();
    }

    public function testProtectedFieldsAreIgnoredOnCreation(): void
    {
        $admin = $this->user('admin')['id'];
        $id    = $this->makeTicket(['requester_id' => $admin, 'technician_id' => $this->user('technician')['id'], 'status' => 'closed', 'due_at' => '2020-01-01 00:00:00', 'branch_id' => $this->branch('HO'), 'ticket_no' => 'X', 'resolution' => 'done']);
        $t     = $this->row('tickets', $id);
        $staff = $this->user('staff');
        $this->assertSame([(string) $staff['id'], (string) $staff['branch_id'], 'submitted', null, null, null], [(string) $t['requester_id'], (string) $t['branch_id'], $t['status'], $t['technician_id'], $t['due_at'], $t['resolution']]);
        $this->assertNotSame($t['ticket_no'], $this->row('tickets', $this->makeTicket())['ticket_no']);
        $this->assertSame(10, $this->rows('ticket_categories', ['is_active' => 1]));
        $this->refused('staff', 'tickets', ['subject' => 'No such category', 'description' => 'x', 'category_id' => 9999, 'priority' => 'low']);
    }

    public function testTicketAboutEquipmentLeavesTheAssetUnchanged(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $before = $this->row('assets', $asset);
        $first  = $this->makeTicket(['asset_id' => $asset]);
        $second = $this->makeTicket(['asset_id' => $asset]);
        $this->assertSame($before, $this->row('assets', $asset));
        $this->assertStringContainsString($this->row('tickets', $first)['ticket_no'], $this->text('admin', "tickets/{$second}"), 'Earlier tickets of the equipment are shown');
        $this->assertStringContainsString($this->row('tickets', $first)['ticket_no'], $this->text('inventory_officer', "assets/{$asset}/history"));

        $this->refused('staff', 'tickets', ['subject' => 'Other branch', 'description' => 'x', 'category_id' => 1, 'priority' => 'low', 'asset_id' => $this->makeAsset('HO')], 'own branch');

        // The inventory officer sees tickets about equipment, but neither others nor internal notes.
        $this->assign($first);
        $this->ok('technician', "tickets/{$first}/comments", ['body' => 'SECRET-NOTE', 'is_internal' => '1']);
        $this->assertStringNotContainsString('SECRET-NOTE', $this->text('inventory_officer', "tickets/{$first}"));
        $this->assertStatusCode(404, 'inventory_officer', 'GET', 'tickets/' . $this->makeTicket());
        $this->refused('inventory_officer', "tickets/{$first}/comments", ['body' => 'I may only read']);
    }

    public function testAssignmentDetails(): void
    {
        $id  = $this->makeTicket();
        $due = date('Y-m-d\TH:i', strtotime('+2 days'));
        $this->refused('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id'], 'due_at' => '2020-01-01T10:00'], 'future');
        $this->assign($id, ['note' => 'CONFIDENTIAL instructions', 'due_at' => $due]);
        $this->assertSame(strtotime($due), strtotime($this->row('tickets', $id)['due_at']));
        $this->assertNotNull($this->row('tickets', $id)['first_response_at']);
        $this->assertStringContainsString('CONFIDENTIAL', $this->text('technician', "tickets/{$id}"));
        $this->assertStringNotContainsString('CONFIDENTIAL', $this->text('staff', "tickets/{$id}"));
        $this->refused('admin', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']], 'already assigned');

        $this->ok('technician', "tickets/{$id}/accept");
        $this->refused('technician', "tickets/{$id}/accept", []);
        $this->assertNotified('admin', 'ticket_accepted');
        $row = db_connect()->table('ticket_assignments')->where('ticket_id', $id)->get()->getRowArray();
        $this->assertSame('accepted', $row['status']);
        $this->assertNotNull($row['accepted_at']);
        $this->assertSame('assigned', $this->row('tickets', $id)['status']);
        $this->assertStringContainsString('Ticket assigned to you', $this->text('technician', 'notifications'));
    }

    public function testReopeningKeepsTheEarlierAssignment(): void
    {
        $id = $this->solved();
        $this->assertSame(1, $this->rows('ticket_assignments', ['ticket_id' => $id, 'status' => 'completed']));
        $this->ok('staff', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Again']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->assertSame(1, $this->rows('ticket_assignments', ['ticket_id' => $id, 'status' => 'completed']));
        $this->assertSame(1, $this->rows('ticket_assignments', ['ticket_id' => $id, 'status' => 'accepted', 'ended_at' => null]));
    }

    public function testBranchManagerWorksOnlyInTheOwnBranch(): void
    {
        $own = $this->makeTicket();
        $this->assign($own, [], 'branch_manager');
        $other = $this->makeTicket();
        db_connect()->table('tickets')->where('id', $other)->update(['branch_id' => $this->branch('HO')]);
        $this->assertStatusCode(404, 'branch_manager', 'GET', "tickets/{$other}");
        foreach (['assign' => ['technician_id' => $this->user('technician')['id']], 'plan' => ['priority' => 'low', 'reason' => 'x'], 'status' => ['status' => 'under_review'], 'comments' => ['body' => 'x'], 'files' => [], 'feedback' => ['rating' => 5]] as $path => $data) {
            $this->assertStatusCode(404, 'branch_manager', 'POST', "tickets/{$other}/{$path}", $data);
        }
        $this->assertSame('submitted', $this->row('tickets', $other)['status']);
        $this->assertStringNotContainsString($this->row('tickets', $other)['ticket_no'], $this->text('branch_manager', 'tickets') . $this->text('branch_manager', 'ticket-history') . $this->text('branch_manager', 'dashboard/tickets'));
    }

    public function testRolesCannotActForOthers(): void
    {
        $id = $this->makeTicket();
        $this->assertStatusCode(403, 'staff', 'POST', "tickets/{$id}/plan", ['priority' => 'critical', 'reason' => 'x']);
        $this->assertStatusCode(403, 'technician', 'POST', "tickets/{$id}/assign", ['technician_id' => $this->user('technician')['id']]);
        $this->assertStatusCode(404, 'technician', 'POST', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->refused('staff', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'x']);
        $this->refused('auditor', "tickets/{$id}/status", ['status' => 'under_review']);
        $this->refused('auditor', "tickets/{$id}/comments", ['body' => 'Auditors only read']);
        $this->assertStatusCode(200, 'auditor', 'GET', "tickets/{$id}");
        $this->assertSame('submitted', $this->row('tickets', $id)['status']);
        $this->assertStatusCode(404, 'admin', 'GET', 'tickets/999999');
    }

    public function testPriorityAndDueDateNeedAReason(): void
    {
        $id = $this->makeTicket(['priority' => 'low']);
        $this->refused('admin', "tickets/{$id}/plan", ['priority' => 'high', 'due_at' => '', 'reason' => ' '], 'reason');
        $this->refused('admin', "tickets/{$id}/plan", ['priority' => 'low', 'due_at' => '', 'reason' => 'x'], 'Nothing');
        $this->refused('admin', "tickets/{$id}/plan", ['priority' => 'huge', 'due_at' => '', 'reason' => 'x']);
        $due = date('Y-m-d\TH:i', strtotime('+3 days'));
        $this->ok('admin', "tickets/{$id}/plan", ['priority' => 'critical', 'due_at' => $due, 'reason' => 'The whole office is affected']);
        $t = $this->row('tickets', $id);
        $this->assertSame(['critical', strtotime($due)], [$t['priority'], strtotime($t['due_at'])]);
        $note = db_connect()->table('ticket_history')->where(['ticket_id' => $id, 'event' => 'priority'])->get()->getRow()->note;
        $this->assertStringContainsString('Low → Critical', $note);
        $this->assertStringContainsString('whole office', $note);
        $this->assertNotified('staff', 'ticket_priority');
        $this->assertAudited('ticket_priority_changed', $id);
        $this->ok('admin', "tickets/{$id}/plan", ['priority' => 'critical', 'due_at' => '', 'reason' => 'No fixed date']);
        $this->assertNull($this->row('tickets', $id)['due_at']);
    }

    public function testConversation(): void
    {
        $id = $this->makeTicket();
        $this->assign($id);
        $this->ok('staff', "tickets/{$id}/comments", ['body' => 'First question', 'is_internal' => '1']);
        $question = $this->id('ticket_comments', ['ticket_id' => $id]);
        $this->assertSame('0', (string) $this->row('ticket_comments', $question)['is_internal'], 'Employees cannot write internal notes');
        $this->ok('technician', "tickets/{$id}/comments", ['body' => 'The answer', 'parent_id' => $question]);
        $answer = $this->id('ticket_comments', ['ticket_id' => $id]);
        $this->ok('staff', "tickets/{$id}/comments", ['body' => 'Thanks', 'parent_id' => $answer]);
        $this->assertSame((string) $question, (string) $this->row('ticket_comments', $this->id('ticket_comments', ['ticket_id' => $id]))['parent_id'], 'One level of replies');

        $this->ok('technician', "tickets/{$id}/comments", ['body' => 'Hidden topic', 'is_internal' => '1']);
        $hidden = $this->id('ticket_comments', ['ticket_id' => $id]);
        $this->ok('admin', "tickets/{$id}/comments", ['body' => 'Hidden reply', 'parent_id' => $hidden]);
        $this->assertSame('1', (string) $this->row('ticket_comments', $this->id('ticket_comments', ['ticket_id' => $id]))['is_internal']);
        $this->refused('staff', "tickets/{$id}/comments", ['body' => 'Guess', 'parent_id' => $hidden], 'does not exist');
        $this->refused('staff', "tickets/{$id}/comments", ['body' => 'Other ticket', 'parent_id' => 999999]);
        $this->assertStringNotContainsString('Hidden', $this->text('staff', "tickets/{$id}") . $this->text('staff', 'notifications'));
        $this->assertStringContainsString('Hidden reply', $this->text('technician', "tickets/{$id}"));
        $this->assertStringContainsString('Hidden topic', $this->text('auditor', "tickets/{$id}"));
    }

    public function testWaitingForInformationTellsTheRequesterOnce(): void
    {
        $id = $this->makeTicket();
        $this->assign($id);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $before = $this->notifications('staff', 'ticket_status', $id);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'pending', 'waiting_for' => 'information', 'note' => 'Which room?']);
        $this->assertSame('information', $this->row('tickets', $id)['waiting_for']);
        $this->assertSame([1, $before], [$this->notifications('staff', 'ticket_information', $id), $this->notifications('staff', 'ticket_status', $id)]);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->assertNull($this->row('tickets', $id)['waiting_for']);
    }

    public function testFilesFollowTheAccessOfTheTicket(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        $this->go('staff', 'GET', 'tickets/form');
        $data = ['subject' => 'With a picture', 'description' => 'See file', 'category_id' => 1, 'priority' => 'low'];
        $id   = service('tickets')->create($data, [$this->upload('screen.png', $png)]);
        $file = $this->id('ticket_attachments', ['ticket_id' => $id]);
        $this->assertStatusCode(200, 'staff', 'GET', "files/ticket/{$file}");
        $this->assertStatusCode(404, 'technician', 'GET', "files/ticket/{$file}");
        $this->assertStatusCode(404, 'inventory_officer', 'GET', "files/ticket/{$file}");
        $this->assertStatusCode(401, null, 'GET', "files/ticket/{$file}");

        // A wrong file cancels the whole ticket.
        $this->go('staff', 'GET', 'tickets/form');
        $tickets = $this->rows('tickets', []);
        foreach (['shell.php' => '<?php echo 1;', 'fake.png' => '<?php echo 1;'] as $name => $content) {
            try {
                service('tickets')->create($data, [$this->upload($name, $content)]);
                $this->fail("{$name} was accepted");
            } catch (BusinessException) {
            }
        }
        $this->assertSame($tickets, $this->rows('tickets', []));

        $this->assign($id);
        $this->go('technician', 'GET', "tickets/{$id}");
        service('tickets')->comment($id, 'Internal picture', true, [$this->upload('internal.png', $png)]);
        $secret = $this->id('ticket_attachments', ['ticket_id' => $id]);
        service('tickets')->addFiles($id, [$this->upload('repair.png', $png)]);
        $this->assertStatusCode(200, 'technician', 'GET', "files/ticket/{$secret}");
        $this->assertStatusCode(404, 'staff', 'GET', "files/ticket/{$secret}");
        $html = $this->text('staff', "tickets/{$id}");
        $this->assertStringNotContainsString('internal.png', $html);
        $this->assertStringContainsString('repair.png', $html);
        foreach (db_connect()->table('ticket_attachments')->where('ticket_id', $id)->get()->getResultArray() as $f) {
            service('uploads')->remove('tickets', $f['stored_name']);
        }
    }

    public function testFeedbackCanBeCorrectedOnlyByTheSupportStaff(): void
    {
        $id = $this->solved();
        $this->refused('staff', "tickets/{$id}/feedback", ['rating' => 6], '1 to 5');
        $this->refused('staff', "tickets/{$id}/feedback", ['rating' => 0]);
        $this->ok('staff', "tickets/{$id}/feedback", ['rating' => 1, 'feedback' => 'Pressed the wrong star']);
        $f = $this->id('ticket_feedback', ['ticket_id' => $id]);
        $this->assertStatusCode(403, 'staff', 'POST', "ticket-feedback/{$f}/withdraw", ['reason' => 'x']);
        $this->refused('admin', "ticket-feedback/{$f}/withdraw", ['reason' => '']);
        $this->ok('admin', "ticket-feedback/{$f}/withdraw", ['reason' => 'Entered by mistake']);
        $this->refused('admin', "ticket-feedback/{$f}/withdraw", ['reason' => 'Twice']);
        $this->ok('staff', "tickets/{$id}/feedback", ['rating' => 5]);
        $this->assertSame(2, $this->rows('ticket_feedback', ['ticket_id' => $id]));
        $this->assertStringContainsString('Entered by mistake', $this->text('admin', 'ticket-feedback?state=withdrawn'));

        // Reopening withdraws the feedback; the next solution is rated anew.
        $this->ok('staff', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Again']);
        $this->assertSame(0, $this->rows('ticket_feedback', ['active_ticket_id' => $id]));
        $this->refused('staff', "tickets/{$id}/feedback", ['rating' => 5]);
    }

    public function testEveryKindOfNotification(): void
    {
        $id = $this->solved();
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'reopened', 'note' => 'Check']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'Done']);
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'closed']);
        foreach (['staff' => ['ticket_status', 'ticket_resolved', 'ticket_reopened', 'ticket_closed'], 'technician' => ['ticket_assigned', 'ticket_reopened', 'ticket_closed'], 'admin' => ['ticket_created'], 'branch_manager' => ['ticket_created']] as $role => $types) {
            foreach ($types as $type) {
                $this->assertGreaterThan(0, $this->notifications($role, $type, $id), "{$type} for {$role}");
            }
        }
        $this->assertSame(1, $this->notifications('admin', 'ticket_created', $id), 'No duplicates');
        $this->assertSame(1, $this->notifications('staff', 'ticket_closed', $id));
    }
}
