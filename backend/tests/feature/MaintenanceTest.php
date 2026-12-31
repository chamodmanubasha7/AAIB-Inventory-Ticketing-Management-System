<?php

use Tests\Support\MaintenanceTestCase;

/** Phase 05: work orders, inspections, parts, costs, reports of the technician and their verification. */
final class MaintenanceTest extends MaintenanceTestCase
{
    public function testFromTicketToVerifiedCompletion(): void
    {
        $asset  = $this->makeAsset('TB1');
        $part   = $this->makeStockItem(10, 'TB1');
        $ticket = $this->makeTicket();
        db_connect()->table('tickets')->where('id', $ticket)->update(['asset_id' => $asset]);
        $this->ok('admin', "tickets/{$ticket}/assign", ['technician_id' => $this->tech()]);
        $this->go('technician', 'GET', "maintenance/form?ticket={$ticket}")->assertOK();
        $data = ['ticket_id' => $ticket, 'asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'high', 'problem_description' => 'No display', 'checklist' => "Clean fan\n\nTest display"];
        $this->ok('technician', 'maintenance', $data);
        $m = $this->id('maintenance_records', ['ticket_id' => $ticket]);
        $this->assertSame($this->tech(), (string) $this->row('maintenance_records', $m)['technician_id']);
        $this->refused('technician', 'maintenance', $data + ['distinct' => '1'], 'already open for this ticket');
        $this->refused('staff', 'maintenance/requests', ['ticket_id' => $ticket, 'asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Again no display']);

        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->assertSame('under_maintenance', $this->row('assets', $asset)['status']);
        $this->assertSame('in_progress', $this->row('tickets', $ticket)['status']);
        $this->refused('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']], 'not available');
        $this->ok('technician', "maintenance/{$m}/parts", $this->part($part));
        $this->ok('technician', "maintenance/{$m}/expenses", $this->expense());
        $this->ok('technician', "maintenance/{$m}/expenses", $this->expense(['category' => 'transport', 'unit_cost' => '99.50']));

        $this->refused('technician', "maintenance/{$m}/report", $this->report(), 'checklist');
        $this->inspect($m);
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->assertSame('awaiting_approval', $this->row('maintenance_records', $m)['status']);
        $this->assertSame('under_maintenance', $this->row('assets', $asset)['status'], 'Nothing changes before the verification');
        $this->assertNotified('admin', 'maintenance_report');
        $this->assertStatusCode(403, 'technician', 'POST', "maintenance/{$m}/complete");
        $this->refused('technician', "maintenance/{$m}/notes", ['note' => 'Too late']);

        $this->ok('branch_manager', "maintenance/{$m}/complete");
        $job = $this->row('maintenance_records', $m);
        $this->assertSame(['completed', (string) $this->user('branch_manager')['id']], [$job['status'], (string) $job['verified_by']]);
        $this->assertSame(['available', 'good'], [$this->row('assets', $asset)['status'], $this->row('assets', $asset)['asset_condition']]);
        $this->assertStringContainsString('899.50', $this->text('admin', "maintenance/{$m}"));
        $this->assertSame('in_progress', $this->row('tickets', $ticket)['status'], 'The ticket is closed by its own workflow');
        $this->assertGreaterThan(3, $this->counted('ticket_history', ['ticket_id' => $ticket, 'event' => 'maintenance']));
        $this->assertStringContainsString($job['maintenance_no'], $this->text('staff', "tickets/{$ticket}"));
        $this->assertNotified('technician', 'maintenance_report_approved');
        $this->assertSame(0, $this->counted('maintenance_expenses', ['maintenance_id' => $m, 'status' => 'draft']));
        $this->assertAudited('maintenance_completed', $m);
        $this->assertStringContainsString($job['maintenance_no'], $this->text('admin', "maintenance/history?asset_id={$asset}"));
    }

    public function testReturnedReportAndCorrection(): void
    {
        $m = $this->started($this->makeAsset('TB1'));
        $this->refused('technician', "maintenance/{$m}/report", $this->report(['work_performed' => '']));
        $this->refused('technician', "maintenance/{$m}/report", $this->report(['result' => 'not_repairable']), 'damaged or unserviceable');
        $this->refused('technician', "maintenance/{$m}/report", $this->report(['next_service_date' => date('Y-m-d')]), 'future');
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->refused('admin', "maintenance/{$m}/return-report", ['note' => ''], 'corrected');
        $this->ok('admin', "maintenance/{$m}/return-report", ['note' => 'Name the serial number']);
        $this->assertSame('in_progress', $this->row('maintenance_records', $m)['status']);
        $this->assertNotified('technician', 'maintenance_report_returned');
        $this->assertStringContainsString('Name the serial number', $this->text('technician', "maintenance/{$m}"));
        $this->ok('technician', "maintenance/{$m}/report", $this->report(['work_performed' => 'Replaced power supply SN-1']));
        $this->ok('admin', "maintenance/{$m}/complete", ['note' => 'Good']);
        $this->refused('admin', "maintenance/{$m}/complete");

        $this->refused('admin', "maintenance/{$m}/correct", ['work_performed' => 'Replaced power supply SN-2', 'reason' => ''], 'reason');
        $this->ok('admin', "maintenance/{$m}/correct", ['work_performed' => 'Replaced power supply SN-2', 'reason' => 'Typing error']);
        $this->assertStatusCode(403, 'technician', 'POST', "maintenance/{$m}/correct", ['work_performed' => 'x', 'reason' => 'y']);
        $html = $this->text('admin', "maintenance/{$m}");
        $this->assertStringContainsString('SN-2', $html);
        $this->assertStringContainsString('SN-1', $html, 'The earlier version stays visible');
    }

    public function testNobodyVerifiesTheirOwnReport(): void
    {
        $asset = $this->makeAsset('HO');
        $m     = $this->started($asset);
        $this->ok('admin', "maintenance/{$m}/report", $this->report());
        $this->refused('admin', "maintenance/{$m}/complete", [], 'Somebody else');
        $this->ok('super_admin', "maintenance/{$m}/complete");
        $this->assertSame('available', $this->row('assets', $asset)['status']);
    }

    public function testUnrepairableAssetDoesNotBecomeAvailable(): void
    {
        $asset = $this->makeAsset('HO');
        $this->ok('admin', 'maintenance', ['asset_id' => $asset, 'maintenance_type' => 'emergency', 'priority' => 'critical', 'problem_description' => 'Smoke']);
        $this->assertNotified('super_admin', 'maintenance_emergency');
        $m = $this->id('maintenance_records', ['asset_id' => $asset]);
        $this->refused('admin', "maintenance/{$m}/status", ['status' => 'in_progress'], 'technician');
        $this->ok('admin', "PUT maintenance/{$m}", ['technician_id' => $this->tech(), 'scheduled_date' => date('Y-m-d')]);
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->ok('technician', "maintenance/{$m}/report", $this->report(['result' => 'not_repairable', 'condition_after' => 'unserviceable']));
        $this->ok('admin', "maintenance/{$m}/complete");
        $this->assertSame('damaged', $this->row('assets', $asset)['status']);
    }

    public function testAllocatedAssetReturnsToItsHolder(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $m = $this->started($asset, ['maintenance_type' => 'inspection']);
        $this->refused('admin', "maintenance/{$m}/status", ['status' => 'cancelled', 'note' => ''], 'reason');
        $this->ok('admin', "maintenance/{$m}/status", ['status' => 'cancelled', 'note' => 'Not needed']);
        $this->assertSame('allocated', $this->row('assets', $asset)['status']);
        $this->assertSame('cancelled', db_connect()->table('maintenance_assignments')->where('maintenance_id', $m)->get()->getRow()->status);
    }

    public function testPartsComeFromStockOnce(): void
    {
        $m    = $this->started($this->makeAsset('TB1'));
        $item = $this->makeStockItem(10, 'TB1');
        $form = $this->part($item);
        $this->ok('technician', "maintenance/{$m}/parts", $form);
        $this->ok('technician', "maintenance/{$m}/parts", $form); // the button pressed twice
        $this->assertSame(8, $this->quantity($item, 'TB1'));
        $this->assertSame(1, $this->counted('spare_part_usages', ['maintenance_id' => $m]));
        $this->assertSame(1, $this->counted('stock_transactions', ['stock_item_id' => $item, 'type' => 'issue']));

        $this->refused('technician', "maintenance/{$m}/parts", $this->part($item, ['quantity' => 9]), 'Only 8');
        $this->refused('technician', "maintenance/{$m}/parts", $this->part($item, ['quantity' => -1]));
        $this->refused('technician', "maintenance/{$m}/parts", $this->part($item, ['used_on' => date('Y-m-d', strtotime('+1 day'))]));
        $this->refused('technician', "maintenance/{$m}/parts", $this->part($item, ['request_key' => '']));
        $this->assertSame([8, 1], [$this->quantity($item, 'TB1'), $this->counted('spare_part_usages', ['maintenance_id' => $m])], 'A refused part leaves no trace');

        $this->ok('inventory_officer', "maintenance/{$m}/parts", $this->part($item, ['quantity' => 3]));
        $usage = $this->id('spare_part_usages', ['maintenance_id' => $m]);
        $this->refused('technician', "maintenance/parts/{$usage}/return", ['reason' => ''], 'why');
        $this->ok('technician', "maintenance/parts/{$usage}/return", ['reason' => 'Not needed']);
        $this->refused('technician', "maintenance/parts/{$usage}/return", ['reason' => 'Not needed'], 'no longer');
        $this->assertSame(8, $this->quantity($item, 'TB1'));
        $this->assertSame('300.00', db_connect()->query('SELECT SUM(x.amount) n FROM ' . \App\Models\MaintenanceModel::COST_LINES . ' x WHERE x.maintenance_id = ' . $m)->getRow()->n);
        $this->assertContains($usage, array_column($this->data('admin', 'maintenance/parts?state=returned')['rows'], 'id'));

        $before = $this->job($this->makeAsset('TB1'));
        $this->refused('technician', "maintenance/{$before}/parts", $this->part($item), 'in progress');
    }

    public function testExpensesAndWhoSeesThem(): void
    {
        $m = $this->started($this->makeAsset('TB1'));
        $this->refused('technician', "maintenance/{$m}/expenses", $this->expense(['unit_cost' => '-5']));
        $this->refused('technician', "maintenance/{$m}/expenses", $this->expense(['expense_date' => date('Y-m-d', strtotime('+1 day'))]), 'future');
        $this->ok('technician', "maintenance/{$m}/expenses", $this->expense(['quantity' => '2.5', 'unit_cost' => '1000', 'description' => 'Secret price list']));
        $e = $this->id('maintenance_expenses', ['maintenance_id' => $m]);
        $this->assertSame(['2500.00', 'draft'], [$this->row('maintenance_expenses', $e)['total'], $this->row('maintenance_expenses', $e)['status']]);
        $this->ok('technician', "PUT maintenance/expenses/{$e}", $this->expense(['quantity' => '3', 'unit_cost' => '1000', 'description' => 'Secret price list']));
        $this->assertSame('3000.00', $this->row('maintenance_expenses', $e)['total']);
        $this->assertAudited('maintenance_expense_updated', $m);

        $html = $this->text('inventory_officer', "maintenance/{$m}");
        $this->assertStringNotContainsString('Secret price list', $html);
        $this->assertStringNotContainsString('3000', $html . $this->text('inventory_officer', 'maintenance'));
        $this->assertStatusCode(404, 'inventory_officer', 'GET', 'reports/maintenance-cost');
        $this->assertStatusCode(403, 'inventory_officer', 'GET', "maintenance/expenses/{$e}/form");
        $this->assertStringContainsString('3000', $this->text('branch_manager', 'maintenance'));

        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->refused('technician', "PUT maintenance/expenses/{$e}", $this->expense(), 'no longer');
        $this->ok('admin', "maintenance/{$m}/complete");
        $this->refused('admin', "PUT maintenance/expenses/{$e}", $this->expense(), 'no longer');
        $this->ok('admin', "maintenance/{$m}/expenses", $this->expense(['category' => 'external_service', 'description' => 'Late invoice']));
        $this->assertSame('approved', $this->row('maintenance_expenses', $this->id('maintenance_expenses', ['maintenance_id' => $m]))['status']);
        $this->assertStringContainsString('3500', $this->text('admin', 'reports/maintenance-cost?q=' . $this->row('maintenance_records', $m)['maintenance_no']));

        $other = $this->started($this->makeAsset('TB1'));
        $this->ok('technician', "maintenance/{$other}/expenses", $this->expense(['unit_cost' => '77']));
        $wrong = $this->id('maintenance_expenses', ['maintenance_id' => $other]);
        $this->refused('technician', "maintenance/expenses/{$wrong}/void", ['reason' => '']);
        $this->ok('technician', "maintenance/expenses/{$wrong}/void", ['reason' => 'Entered twice']);
        $this->assertSame('void', $this->row('maintenance_expenses', $wrong)['status']);
    }

    public function testWorkOrder(): void
    {
        $m = $this->job($this->makeAsset('TB1'));
        $this->refused('admin', "maintenance/{$m}/work-order", ['instructions' => '']);
        $this->ok('admin', "maintenance/{$m}/work-order", ['instructions' => 'Open the case', 'required_parts' => 'One fan']);
        $this->refused('admin', "maintenance/{$m}/work-order", ['instructions' => 'Again'], 'already has');
        $o = $this->id('maintenance_work_orders', ['maintenance_id' => $m]);
        $this->assertMatchesRegularExpression('/^WO-\d{4}-\d{5}$/', $this->row('maintenance_work_orders', $o)['work_order_no']);
        $this->refused('technician', "maintenance/{$m}/status", ['status' => 'in_progress'], 'approved');
        $this->assertStatusCode(403, 'technician', 'POST', "maintenance/work-orders/{$o}/approve");
        $this->ok('branch_manager', "maintenance/work-orders/{$o}/approve");
        $state = fn () => $this->row('maintenance_work_orders', $o)['status'];
        $this->assertSame('assigned', $state());
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->assertSame('in_progress', $state());
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'on_hold', 'note' => 'Waiting for the fan']);
        $this->assertSame('on_hold', $state());
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->ok('admin', "maintenance/{$m}/complete");
        $this->assertSame('completed', $state());
        $this->refused('admin', "PUT maintenance/work-orders/{$o}", ['instructions' => 'Too late']);
        $print = $this->text('technician', "maintenance/work-orders/{$o}/print");
        $this->assertStringContainsString('Open the case', $print);
        $this->assertGreaterThan(5, $this->counted('maintenance_history', ['maintenance_id' => $m, 'event' => 'work_order']));
    }

    public function testInspectionAndFollowUp(): void
    {
        $asset    = $this->makeAsset('TB1');
        $template = $this->id('maintenance_checklist_templates', []);
        $m        = $this->job($asset, ['maintenance_type' => 'inspection', 'template_id' => $template]);
        $i        = $this->id('maintenance_inspections', ['maintenance_id' => $m]);
        $lines    = array_column(db_connect()->table('maintenance_inspection_results')->where('inspection_id', $i)->orderBy('position')->get()->getResultArray(), 'id');
        $this->assertCount($this->counted('maintenance_checklist_items', ['template_id' => $template]), $lines);
        $this->refused('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => 'pass']]);
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);

        $this->ok('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => 'fail', $lines[1] => 'bogus']]);
        $this->assertNull($this->row('maintenance_inspection_results', $lines[1])['outcome']);
        $all = array_fill_keys($lines, 'not_applicable');
        $this->refused('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => 'pass'], 'finish' => '1'], 'no result');
        $this->refused('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => 'fail'] + $all, 'finish' => '1'], 'Describe');
        $this->refused('technician', "maintenance/inspections/{$i}/follow-up", ['kind' => 'request']);
        $this->ok('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => 'fail'] + $all, 'notes' => [$lines[0] => 'Cracked'], 'finish' => '1']);
        $this->assertSame('fail', $this->row('maintenance_inspections', $i)['outcome']);
        $this->assertNotified('admin', 'maintenance_inspection_failed');
        $this->refused('technician', "PUT maintenance/inspections/{$i}", ['outcome' => $all, 'finish' => '1'], 'completed');
        $this->assertSame(0, $this->counted('maintenance_requests', ['inspection_id' => $i]), 'Only people decide about a follow-up by default');

        $this->ok('technician', "maintenance/inspections/{$i}/follow-up", ['kind' => 'request']);
        $this->refused('technician', "maintenance/inspections/{$i}/follow-up", ['kind' => 'request'], 'already');
        $r = db_connect()->table('maintenance_requests')->where('inspection_id', $i)->get()->getRowArray();
        $this->assertSame(['corrective', 'high'], [$r['maintenance_type'], $r['priority']]);
        $this->assertStringContainsString('Cracked', $r['problem_description']);

        // Configured rule: a failed inspection opens a ticket
        $rules = ['currency' => 'LKR', 'maintenance_reminder_days' => 7, 'maintenance_job_limit' => 5, 'maintenance_follow_up' => 'ticket'];
        $this->refused('admin', 'PUT maintenance/settings', $rules, 'category');
        $this->ok('admin', 'PUT maintenance/settings', $rules + ['maintenance_follow_up_category' => $this->id('ticket_categories', ['name' => 'IT Support'])]);
        $second = $this->started($this->makeAsset('TB1'), ['checklist' => 'Screen']);
        $n      = $this->inspect($second, 'fail');
        $t      = $this->row('tickets', (int) $this->row('maintenance_inspections', $n)['follow_up_ticket_id']);
        $this->assertStringContainsString('Broken part', $t['description']);
        $this->ok('admin', 'PUT maintenance/settings', ['maintenance_follow_up' => 'manual'] + $rules);
    }

    public function testChecklistTemplates(): void
    {
        $this->refused('admin', 'maintenance/checklists', ['name' => 'Generator', 'questions' => "\n "], 'question');
        $this->ok('admin', 'maintenance/checklists', ['name' => 'Generator', 'questions' => "Oil level | Use the dipstick\nFuel"]);
        $id = $this->id('maintenance_checklist_templates', ['name' => 'Generator']);
        $this->refused('admin', 'maintenance/checklists', ['name' => 'Generator', 'questions' => 'Other'], 'already');
        $m = $this->job($this->makeAsset('HO'), ['template_id' => $id]);
        $this->ok('admin', "PUT maintenance/checklists/{$id}", ['name' => 'Generator', 'questions' => 'Only fuel']);
        $this->assertSame(2, $this->counted('maintenance_inspection_results', ['inspection_id' => $this->id('maintenance_inspections', ['maintenance_id' => $m])]), 'Existing inspections keep their questions');
        $this->ok('admin', "PATCH maintenance/checklists/{$id}/status", ['status' => 'inactive']);
        $this->refused('admin', "maintenance/{$m}/inspections", ['template_id' => $id], 'no longer');
        $this->assertStatusCode(403, 'branch_manager', 'POST', 'maintenance/checklists', ['name' => 'x', 'questions' => 'y']);
    }

    public function testAttachmentsAreProtected(): void
    {
        $m   = $this->started($this->makeAsset('HO'));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);
        $db  = db_connect();
        $this->go('technician', 'GET', 'dashboard/summary');
        service('maintenance')->addNote($m, '', [$this->upload('before.png', $png)]);
        service('maintenanceCosts')->saveExpense($m, null, $this->expense(), [$this->upload('invoice.png', $png)]);
        [$photo, $invoice] = array_column($db->table('maintenance_attachments')->where('maintenance_id', $m)->orderBy('id')->get()->getResultArray(), 'id');
        foreach (['technician' => [200, 200], 'admin' => [200, 200], 'inventory_officer' => [200, 404], 'branch_manager' => [404, 404], 'staff' => [404, 404]] as $role => [$a, $b]) {
            $this->assertStatusCode($a, $role, 'GET', "files/maintenance/{$photo}");
            $this->assertStatusCode($b, $role, 'GET', "files/maintenance/{$invoice}");
        }
        $this->assertStatusCode(401, null, 'GET', "files/maintenance/{$photo}");
        $this->go('technician', 'GET', 'dashboard/summary');
        $before = $this->counted('maintenance_attachments');
        try {
            service('maintenance')->addNote($m, 'Script', [$this->upload('evil.png', '<?php echo 1;')]);
            $this->fail('A script was accepted as a picture');
        } catch (\App\Exceptions\BusinessException) {
            $this->assertSame($before, $this->counted('maintenance_attachments'));
        }
    }

    public function testOtherBranchesAndOtherTechnicians(): void
    {
        $m    = $this->started($this->makeAsset('HO'));
        $o    = $this->job($this->makeAsset('HO'), ['technician_id' => $this->secondTech()]);
        $item = $this->makeStockItem(5, 'HO');
        $this->assertStatusCode(404, 'branch_manager', 'GET', "maintenance/{$m}");
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->assertStatusCode(404, 'branch_manager', 'POST', "maintenance/{$m}/complete");
        $this->assertStringNotContainsString($this->row('maintenance_records', $m)['maintenance_no'], $this->text('branch_manager', 'maintenance') . $this->text('branch_manager', 'maintenance/calendar') . $this->text('branch_manager', 'reports/all-maintenance'));
        foreach (["maintenance/{$o}"] as $path) {
            $this->assertStatusCode(404, 'technician', 'GET', $path);
        }
        foreach (["{$o}/status" => ['status' => 'in_progress'], "{$o}/notes" => ['note' => 'x'], "{$o}/report" => $this->report(), "{$o}/parts" => $this->part($item), "{$o}/expenses" => $this->expense(), "{$o}/accept" => []] as $path => $data) {
            $this->assertStatusCode(404, 'technician', 'POST', "maintenance/{$path}", $data);
        }
        $this->assertSame(5, $this->quantity($item));
        $this->assertStringNotContainsString($this->row('maintenance_records', $o)['maintenance_no'], $this->text('technician', 'maintenance'));
    }

    public function testReportsAsPdfAndExcelWithDates(): void
    {
        $m = $this->started($this->makeAsset('TB1'));
        $this->ok('technician', "maintenance/{$m}/report", $this->report());
        $this->ok('admin', "maintenance/{$m}/complete");
        $no = $this->row('maintenance_records', $m)['maintenance_no'];
        $this->assertStringContainsString($no, $this->text('admin', 'reports/completed-maintenance?from=' . date('Y-m-d') . '&to=' . date('Y-m-d')));
        $this->assertStringNotContainsString($no, $this->text('admin', 'reports/completed-maintenance?from=2020-01-01&to=2020-12-31'));
        foreach (['completed-maintenance', 'maintenance-cost', 'maintenance-performance', 'spare-parts-usage'] as $key) {
            $this->assertStringStartsWith('%PDF-', $this->text('admin', "reports/{$key}/pdf"));
            $this->assertStringStartsWith('PK', $this->text('admin', "reports/{$key}/excel"));
        }
    }

    public function testJobLinksOnlyToRecordsTheUserMayOpen(): void
    {
        $asset  = $this->makeAsset('TB1');
        $ticket = $this->makeTicket(); // not assigned to the technician
        $this->ok('admin', 'maintenance/requests', ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Makes a noise', 'requested_date' => date('Y-m-d')]);
        $request = $this->id('maintenance_requests', ['asset_id' => $asset]);
        $this->ok('admin', "maintenance/requests/{$request}/approve", ['note' => 'Agreed']);
        $m = $this->id('maintenance_records', ['asset_id' => $asset]);

        db_connect()->table('maintenance_records')->where('id', $m)->update(['ticket_id' => $ticket, 'technician_id' => $this->tech()]);

        // The technician does the job, but may not open the request behind it
        foreach (['admin', 'technician'] as $role) {
            $allow = $this->data($role, "maintenance/{$m}")['allow'];
            foreach (['request' => "maintenance/requests/{$request}", 'ticket' => "tickets/{$ticket}"] as $key => $path) {
                $this->assertStatusCode($allow[$key] ? 200 : 404, $role, 'GET', $path);
            }
            $this->assertSame([$role === 'admin', $role === 'admin'], [$allow['request'], $allow['ticket']]);
        }
        $this->assertFalse($this->data('admin', 'maintenance/' . $this->job($this->makeAsset('TB1')))['allow']['request']);
    }
}
