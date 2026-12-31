<?php

use Tests\Support\MaintenanceTestCase;

/** Phase 07: the five complete workflows, each from the first request to the last record, through the real pages. */
final class IntegrationTest extends MaintenanceTestCase
{
    /** A manager of the head office; the test data only has one for the branch TB1. */
    private function headOfficeManager(): int
    {
        $u                = $this->user('branch_manager');
        $u['employee_no'] = 'T-' . random_int(200, 99999);
        $u['email']       = bin2hex(random_bytes(4)) . '@aaib.test';
        $u['branch_id']   = $this->branch('HO');
        unset($u['id']);
        db_connect()->table('users')->insert($u);

        return (int) db_connect()->insertID();
    }

    private function told(int $user, string $link): array
    {
        return array_column(db_connect()->table('notifications')->where(['user_id' => $user, 'link' => $link])->orderBy('id')->get()->getResultArray(), 'title');
    }

    /** Workflows A and B: request, approval, issue, return, inspection */
    public function testEquipmentFromRequestToReturn(): void
    {
        $asset = $this->makeAsset('TB1');
        $code  = $this->row('assets', $asset)['asset_code'];
        $staff = (int) $this->user('staff')['id'];
        \Config\Services::resetSingle('response');
        $this->go(null, 'POST', 'auth/login', ['email' => 'staff@aaib.test', 'password' => \App\Database\Seeds\DemoSeeder::PASSWORD]);
        $this->assertSame($staff, $_SESSION['user_id'] ?? null);
        $this->assertStringContainsString($code, $this->text('staff', 'catalogue?q=' . $code) . $this->text('staff', 'equipment-requests/form'));

        $this->ok('staff', 'equipment-requests', ['asset_id' => $asset, 'purpose' => 'Field inspections', 'needed_from' => date('Y-m-d')]);
        $req = $this->id('equipment_requests', ['asset_id' => $asset]);
        $this->assertNotEmpty($this->told((int) $this->user('inventory_officer')['id'], "requests/{$req}"), 'The inventory officer hears of the request');
        $this->ok('inventory_officer', "equipment-requests/{$req}/start-review");
        $this->ok('inventory_officer', "equipment-requests/{$req}/approve", ['note' => 'Agreed']);
        $this->assertSame('available', $this->row('assets', $asset)['status'], 'An approval alone changes nothing');
        $this->ok('inventory_officer', 'allocations', ['request_id' => $req, 'asset_id' => $asset]);
        $alc = $this->id('asset_allocations', ['asset_id' => $asset]);
        $this->assertSame(['allocated', 'issued'], [$this->row('assets', $asset)['status'], $this->row('equipment_requests', $req)['status']]);
        $this->assertSame((string) $staff, (string) $this->row('asset_allocations', $alc)['user_id']);
        $this->assertNotEmpty($this->told($staff, "allocations/{$alc}") ?: $this->told($staff, "requests/{$req}"));
        $this->assertStringContainsString($this->row('asset_allocations', $alc)['allocation_no'], $this->text('staff', 'allocations'));

        $this->ok('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Work is finished']);
        $ret = $this->id('asset_returns', ['allocation_id' => $alc]);
        $this->assertSame('allocated', $this->row('assets', $asset)['status'], 'Still with the employee until the inspection');
        $this->assertNotEmpty($this->told((int) $this->user('inventory_officer')['id'], "returns/{$ret}"));
        $this->ok('inventory_officer', "returns/{$ret}/inspect", ['decision' => 'approve', 'condition_in' => 'good', 'resulting_status' => 'available']);
        $a = $this->row('asset_allocations', $alc);
        $this->assertSame(['returned', 'available'], [$a['status'], $this->row('assets', $asset)['status']]);
        $this->assertNotNull($a['returned_at']);
        $this->assertNotEmpty($this->told($staff, "returns/{$ret}"));
        $events = array_column(db_connect()->table('asset_history')->where('asset_id', $asset)->orderBy('id')->get()->getResultArray(), 'event');
        $this->assertGreaterThanOrEqual(3, count($events), 'Registered, issued and returned: ' . implode(', ', $events));
        $page = $this->text('inventory_officer', "asset-history?q={$code}");
        $this->assertStringContainsString($a['allocation_no'], $page);
        foreach ([['equipment_allocated', $alc], ['equipment_returned', $ret]] as [$action, $id]) {
            $this->assertAudited($action, $id);
        }
        // Free again for the next person
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('branch_manager')['id']]);
    }

    /** Workflow C */
    public function testTicketFromRequestToClosing(): void
    {
        $id = $this->makeTicket();
        $no = $this->row('tickets', $id)['ticket_no'];
        $this->assertMatchesRegularExpression('/^TKT-\d{4}-\d{5}$/', $no);
        $this->assertSame(1, $this->counted('tickets', ['ticket_no' => $no]));
        $this->assertNotEmpty($this->told((int) $this->user('admin')['id'], "tickets/{$id}"));
        $this->ok('admin', "tickets/{$id}/status", ['status' => 'under_review']);
        $this->ok('admin', "tickets/{$id}/assign", ['technician_id' => $this->tech()]);
        $this->assertNotEmpty($this->told((int) $this->tech(), "tickets/{$id}"));
        $this->ok('technician', "tickets/{$id}/accept");
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$id}/comments", ['body' => 'I am looking at it']);
        $this->ok('technician', "tickets/{$id}/status", ['status' => 'resolved', 'note' => 'New cable']);
        $this->assertSame('resolved', $this->row('tickets', $id)['status'], 'Resolved is not closed');
        $page = $this->text('staff', "tickets/{$id}");
        $this->assertStringContainsString('New cable', $page);
        $this->ok('staff', "tickets/{$id}/feedback", ['rating' => 4, 'feedback' => 'Works again']);
        $this->ok('staff', "tickets/{$id}/status", ['status' => 'closed']);
        $t = $this->row('tickets', $id);
        $this->assertSame('closed', $t['status']);
        $this->assertNotNull($t['closed_at']);
        $steps = array_column(db_connect()->table('ticket_history')->where(['ticket_id' => $id, 'event' => 'status'])->orderBy('id')->get()->getResultArray(), 'to_status');
        $this->assertSame(['submitted', 'under_review', 'assigned', 'in_progress', 'resolved', 'closed'], $steps);
        $this->assertStringContainsString($no, $this->text('admin', 'reports/closed-tickets?q=' . $no));
    }

    /** Workflow D, linked to a ticket */
    public function testMaintenanceFromRequestToVerification(): void
    {
        $asset  = $this->makeAsset('TB1');
        $part   = $this->makeStockItem(10, 'TB1');
        $ticket = $this->makeTicket();
        db_connect()->table('tickets')->where('id', $ticket)->update(['asset_id' => $asset]);
        $this->ok('admin', "tickets/{$ticket}/assign", ['technician_id' => $this->tech()]);
        $this->ok('technician', "tickets/{$ticket}/status", ['status' => 'in_progress']);

        $this->ok('staff', 'maintenance/requests', ['ticket_id' => $ticket, 'asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'high', 'problem_description' => 'Does not start']);
        $r = $this->id('maintenance_requests', ['asset_id' => $asset]);
        $this->ok('branch_manager', "maintenance/requests/{$r}/start-review");
        $this->ok('branch_manager', "maintenance/requests/{$r}/approve", ['note' => 'Urgent']);
        $m = $this->id('maintenance_records', ['request_id' => $r]);
        $this->assertSame((string) $ticket, (string) $this->row('maintenance_records', $m)['ticket_id']);
        $this->ok('admin', "PUT maintenance/{$m}", ['technician_id' => $this->tech(), 'scheduled_date' => date('Y-m-d')]);
        $this->assertNotEmpty($this->told((int) $this->tech(), "maintenance/{$m}"));
        $this->ok('admin', "maintenance/{$m}/work-order", ['problem_summary' => 'Does not start', 'instructions' => 'Check the power supply first', 'estimated_hours' => '2', 'due_date' => date('Y-m-d')]);
        $w = $this->id('maintenance_work_orders', ['maintenance_id' => $m]);
        $this->assertStringContainsString($this->row('maintenance_work_orders', $w)['work_order_no'], $this->text('technician', "maintenance/work-orders/{$w}"));

        $this->refused('technician', "maintenance/{$m}/status", ['status' => 'in_progress'], 'must be approved');
        $this->ok('branch_manager', "maintenance/work-orders/{$w}/approve");
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->assertSame('under_maintenance', $this->row('assets', $asset)['status']);
        $this->ok('technician', "maintenance/{$m}/parts", $this->part($part, ['quantity' => 3]));
        $this->assertSame(7, $this->quantity($part, 'TB1'), 'Parts leave the stock');
        $this->refused('technician', "maintenance/{$m}/parts", $this->part($part, ['quantity' => 8]), 'Only 7');
        $this->ok('technician', "maintenance/{$m}/expenses", $this->expense());
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->assertSame('under_maintenance', $this->row('assets', $asset)['status'], 'Not available before the verification');
        $this->ok('branch_manager', "maintenance/{$m}/complete");

        $this->assertSame(['available', 'good'], [$this->row('assets', $asset)['status'], $this->row('assets', $asset)['asset_condition']]);
        $this->assertSame(['completed', 'completed'], [$this->row('maintenance_records', $m)['status'], $this->row('maintenance_requests', $r)['status']]);
        $this->assertSame(1, $this->counted('stock_transactions', ['stock_item_id' => $part, 'type' => 'maintenance_usage']) ?: $this->counted('spare_part_usages', ['maintenance_id' => $m]));
        $this->assertStringContainsString('950.00', $this->text('admin', "maintenance/{$m}"), 'Three parts of 150 and labour of 500');
        $this->assertGreaterThan(0, $this->counted('ticket_history', ['ticket_id' => $ticket, 'event' => 'maintenance']));
        $this->assertGreaterThan(3, $this->counted('maintenance_history', ['maintenance_id' => $m]));
        $this->assertStringContainsString($this->row('maintenance_records', $m)['maintenance_no'], $this->text('staff', "tickets/{$ticket}"));
        $this->assertStringContainsString($this->row('maintenance_records', $m)['maintenance_no'], $this->text('inventory_officer', "assets/{$asset}"));
    }

    /** Workflow E: the source branch reviews, the destination confirms, both hear of every step */
    public function testTransferBetweenTwoBranches(): void
    {
        $sender   = $this->headOfficeManager();
        $receiver = (int) $this->user('branch_manager')['id'];
        $asset    = $this->makeAsset('HO');
        $this->ok('inventory_officer', 'transfers', ['asset_id' => $asset, 'to_branch_id' => $this->branch('TB1'), 'reason' => 'New counter']);
        $t    = $this->id('asset_transfers', ['asset_id' => $asset]);
        $link = "transfers/{$t}";
        $this->assertSame(['Branch transfer requested'], $this->told($sender, $link));
        $this->assertSame(['Transfer to your branch requested'], $this->told($receiver, $link));

        // The receiving manager cannot act for the sending branch.
        $this->refused('branch_manager', "transfers/{$t}/review", [], 'another branch');
        $this->assertSame([$this->branch('HO'), $this->branch('TB1')], [(int) $this->data('branch_manager', $link)['t']['from_branch_id'], (int) $this->answer('data.t.to_branch_id')]);
        $this->assertStatusCode(403, 'branch_manager', 'POST', "transfers/{$t}/approve");
        $this->assertStatusCode(403, 'branch_manager', 'POST', "transfers/{$t}/dispatch");
        $this->assertStatusCode(403, 'staff', 'POST', "transfers/{$t}/receive");
        $this->ok('inventory_officer', "transfers/{$t}/review");
        $this->ok('admin', "transfers/{$t}/approve");
        $this->refused('branch_manager', "transfers/{$t}/receive", [], 'not possible now');
        $this->ok('inventory_officer', "transfers/{$t}/dispatch", ['note' => 'Van 2']);
        $this->assertSame((string) $this->branch('HO'), (string) $this->row('assets', $asset)['branch_id'], 'The location changes at the receipt');

        $this->assertSame('dispatched', $this->data('branch_manager', $link)['t']['status']);
        $this->ok('branch_manager', "transfers/{$t}/receive", ['note' => 'Complete']);
        $this->assertSame((string) $this->branch('TB1'), (string) $this->row('assets', $asset)['branch_id']);
        $this->assertSame((string) $receiver, (string) $this->row('asset_transfers', $t)['received_by']);
        $this->assertSame(['Branch transfer requested', 'Branch transfer approved', 'Branch transfer dispatched', 'Branch transfer received'], $this->told($sender, $link));
        $this->assertSame(['Transfer to your branch requested', 'Branch transfer approved', 'Transfer on its way to your branch'], $this->told($receiver, $link), 'Nobody is told about their own step');
        $this->assertGreaterThan(3, $this->counted('asset_history', ['asset_id' => $asset]));

        // The other direction: now the manager of TB1 reviews and cannot confirm the arrival elsewhere.
        $this->ok('inventory_officer', 'transfers', ['asset_id' => $asset, 'to_branch_id' => $this->branch('HO'), 'reason' => 'Back again']);
        $t = $this->id('asset_transfers', ['asset_id' => $asset]);
        $this->ok('branch_manager', "transfers/{$t}/review");
        $this->ok('admin', "transfers/{$t}/approve");
        $this->ok('inventory_officer', "transfers/{$t}/dispatch");
        $this->refused('branch_manager', "transfers/{$t}/receive", [], 'another branch');
        $this->ok('inventory_officer', "transfers/{$t}/receive");
        $this->assertSame((string) $this->branch('HO'), (string) $this->row('assets', $asset)['branch_id']);
    }
}
