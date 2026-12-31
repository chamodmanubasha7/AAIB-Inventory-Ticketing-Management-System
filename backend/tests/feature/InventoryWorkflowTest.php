<?php

use Tests\Support\AppTestCase;

/** Phase 03: quantity stock in requests, allocations and transfers, history, warranty, exports, concurrency. */
final class InventoryWorkflowTest extends AppTestCase
{
    private function transfer(int $id): array
    {
        return $this->row('asset_transfers', $id);
    }

    public function testStockRequestIsIssuedOnlyAfterApproval(): void
    {
        $item  = $this->makeStockItem(20, 'TB1', 5);
        $today = date('Y-m-d');
        $form  = ['kind' => 'stock', 'stock_item_id' => $item, 'quantity' => 8, 'purpose' => 'Paper for the counter', 'needed_from' => $today];
        $this->refused('staff', 'equipment-requests', ['quantity' => '0'] + $form);
        $this->refused('staff', 'equipment-requests', ['stock_item_id' => ''] + $form);
        $this->ok('staff', 'equipment-requests', $form);
        $req = $this->id('equipment_requests', ['stock_item_id' => $item]);
        $this->assertSame('submitted', $this->row('equipment_requests', $req)['status']);
        $this->refused('staff', 'equipment-requests', $form, 'already have');
        $this->assertSame(20, $this->quantity($item, 'TB1'), 'A request changes no stock');

        $this->assertStatusCode(403, 'staff', 'POST', "equipment-requests/{$req}/start-review");
        $this->ok('branch_manager', "equipment-requests/{$req}/start-review");
        $this->assertSame('under_review', $this->row('equipment_requests', $req)['status']);
        $this->refused('branch_manager', "equipment-requests/{$req}/start-review", [], 'no longer possible');
        $this->refused('inventory_officer', 'allocations', ['kind' => 'stock', 'request_id' => $req, 'quantity' => 8], 'approved request');
        $this->ok('branch_manager', "equipment-requests/{$req}/approve", ['note' => 'Fine']);
        $this->assertSame(20, $this->quantity($item, 'TB1'), 'An approval changes no stock');

        $this->assertTrue($this->data('inventory_officer', "equipment-requests/{$req}")['issueStock']);
        $this->refused('inventory_officer', 'allocations', ['kind' => 'stock', 'request_id' => $req, 'quantity' => 9], 'Only 8');
        $this->ok('inventory_officer', 'allocations', ['kind' => 'stock', 'request_id' => $req, 'quantity' => 8]);
        $this->assertSame(12, $this->quantity($item, 'TB1'));
        $this->assertSame('issued', $this->row('equipment_requests', $req)['status']);
        $a = $this->row('asset_allocations', $this->id('asset_allocations', ['request_id' => $req]));
        $t = $this->row('stock_transactions', (int) $a['stock_transaction_id']);
        $this->assertSame(['issued', '8', (string) $this->user('staff')['id']], [$a['status'], (string) $a['quantity'], (string) $a['user_id']]);
        $this->assertSame([$a['allocation_no'], '20', '12', (string) $this->user('staff')['id']], [$t['reference_no'], (string) $t['previous_quantity'], (string) $t['updated_quantity'], (string) $t['issued_to']]);
        $this->go('staff', 'GET', "allocations/{$a['id']}")->assertOK();
        $this->refused('staff', "returns", ['allocation_id' => $a['id'], 'reason' => 'Left over'], 'not returned');
        $this->refused('inventory_officer', 'allocations', ['kind' => 'stock', 'request_id' => $req, 'quantity' => 1], 'approved request');
    }

    public function testCancelAndBranchRulesOfRequests(): void
    {
        $item = $this->makeStockItem(5, 'TB1');
        $this->ok('staff', 'equipment-requests', ['kind' => 'stock', 'stock_item_id' => $item, 'quantity' => 2, 'purpose' => 'Cancel me', 'needed_from' => date('Y-m-d')]);
        $req = $this->id('equipment_requests', ['stock_item_id' => $item]);
        $this->refused('branch_manager', "equipment-requests/{$req}/cancel", [], 'own open requests');
        $this->ok('staff', "equipment-requests/{$req}/cancel");
        $this->refused('branch_manager', "equipment-requests/{$req}/approve", [], 'cancelled');
        $this->refused('staff', "equipment-requests/{$req}/cancel", [], 'own open requests');

        // A manager of another branch cannot decide.
        $this->ok('technician', 'equipment-requests', ['category_id' => $this->id('categories', ['code' => 'FUR']), 'purpose' => 'Head office only', 'needed_from' => date('Y-m-d')]);
        $other = $this->id('equipment_requests', ['purpose' => 'Head office only']);
        $this->assertStatusCode(404, 'branch_manager', 'GET', "equipment-requests/{$other}");
        $this->refused('branch_manager', "equipment-requests/{$other}/approve", [], 'another branch');
    }

    public function testDirectAllocations(): void
    {
        $asset = $this->makeAsset('TB1');
        $staff = $this->user('staff')['id'];
        $it    = $this->id('departments', ['code' => 'IT']);
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $staff, 'department_id' => $it, 'expected_return' => date('Y-m-d', strtotime('+30 days'))]);
        $a = $this->row('asset_allocations', $this->id('asset_allocations', ['asset_id' => $asset]));
        $this->assertSame([(string) $it, (string) $staff, 'active'], [(string) $a['department_id'], (string) $a['user_id'], $a['status']]);
        $this->go('inventory_officer', 'GET', 'allocations?q=Information')->assertSee($a['allocation_no']);
        $this->refused('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $staff], 'not available');
        $this->expectDuplicate(fn () => db_connect()->table('asset_allocations')->insert(['allocation_no' => 'X-1', 'asset_id' => $asset, 'user_id' => $staff, 'branch_id' => $a['branch_id'], 'issued_by' => $staff, 'issued_at' => date('Y-m-d H:i:s'), 'condition_out' => 'good']));

        $item = $this->makeStockItem(3, 'TB1');
        $form = ['kind' => 'stock', 'stock_item_id' => $item, 'branch_id' => $this->branch('TB1'), 'user_id' => $staff];
        $this->refused('inventory_officer', 'allocations', $form + ['quantity' => 4], 'Only 3');
        $this->refused('inventory_officer', 'allocations', ['user_id' => ''] + $form + ['quantity' => 1]);
        $this->refused('inventory_officer', 'allocations', ['user_id' => $this->user('auditor')['id']] + $form + ['quantity' => 1], 'another branch');
        $this->assertSame(0, db_connect()->table('asset_allocations')->where('stock_item_id', $item)->countAllResults(), 'Refused issues leave no trace');
        $this->ok('inventory_officer', 'allocations', $form + ['quantity' => 3]);
        $this->assertSame(0, $this->quantity($item, 'TB1'));
        $this->assertStatusCode(403, 'branch_manager', 'POST', 'allocations', $form + ['quantity' => 1]);
    }

    private function expectDuplicate(callable $insert): void
    {
        try {
            $insert();
            $this->fail('The database should refuse this');
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            $this->assertStringContainsString('Duplicate', $e->getMessage());
        }
    }

    public function testAssetNumbersAreUnique(): void
    {
        $a = $this->row('assets', $this->makeAsset('HO'));
        $b = $this->row('assets', $this->makeAsset('HO'));
        $this->assertNotSame($a['asset_code'], $b['asset_code']);
        unset($a['id']);
        $this->expectDuplicate(fn () => db_connect()->table('assets')->insert(['serial_number' => 'other'] + $a));
    }

    public function testReturnWithFurtherInspection(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $alc = $this->id('asset_allocations', ['asset_id' => $asset]);
        $this->refused('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Done', 'return_date' => date('Y-m-d', strtotime('+1 day'))], 'return date');
        $this->ok('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Done', 'return_date' => date('Y-m-d')]);
        $ret = $this->id('asset_returns', ['allocation_id' => $alc]);
        $this->refused('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Again'], 'already waiting');
        $this->assertStatusCode(403, 'branch_manager', 'POST', "returns/{$ret}/inspect", ['decision' => 'approve']);

        $this->refused('inventory_officer', "returns/{$ret}/inspect", ['decision' => 'inspect', 'notes' => ''], 'Describe');
        $this->ok('inventory_officer', "returns/{$ret}/inspect", ['decision' => 'inspect', 'notes' => 'Test the battery']);
        $this->assertSame(['further_inspection', 'active', 'allocated'], [$this->row('asset_returns', $ret)['status'], $this->row('asset_allocations', $alc)['status'], $this->row('assets', $asset)['status']]);
        $this->refused('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Again'], 'already waiting');

        $damaged = ['decision' => 'approve', 'condition_in' => 'unserviceable', 'resulting_status' => 'damaged'];
        $this->refused('inventory_officer', "returns/{$ret}/inspect", ['resulting_status' => 'available', 'damage_description' => 'x'] + $damaged, 'cannot be marked as available');
        $this->refused('inventory_officer', "returns/{$ret}/inspect", $damaged, 'Describe the damage');
        $this->ok('inventory_officer', "returns/{$ret}/inspect", $damaged + ['damage_description' => 'Battery swollen']);
        $this->assertSame(['approved', 'Battery swollen'], [$this->row('asset_returns', $ret)['status'], $this->row('asset_returns', $ret)['damage_description']]);
        $this->assertSame(['damaged', 'unserviceable'], [$this->row('assets', $asset)['status'], $this->row('assets', $asset)['asset_condition']]);
        $this->refused('inventory_officer', "returns/{$ret}/inspect", $damaged + ['damage_description' => 'x'], 'already been inspected');
        $this->refused('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Again'], 'already been returned');
    }

    public function testRejectedReturnKeepsTheAllocation(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $alc = $this->id('asset_allocations', ['asset_id' => $asset]);
        $this->ok('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Done']);
        $this->ok('inventory_officer', 'returns/' . $this->id('asset_returns', ['allocation_id' => $alc]) . '/inspect', ['decision' => 'reject', 'notes' => 'Charger missing']);
        $this->assertSame(['active', 'allocated'], [$this->row('asset_allocations', $alc)['status'], $this->row('assets', $asset)['status']]);
        $this->ok('staff', "returns", ['allocation_id' => $alc, 'reason' => 'With charger']);
    }

    public function testStockTransferMovesQuantitiesStepByStep(): void
    {
        $item = $this->makeStockItem(10, 'HO', 2);
        $form = ['kind' => 'stock', 'stock_item_id' => $item, 'quantity' => 6, 'from_branch_id' => $this->branch('HO'), 'to_branch_id' => $this->branch('TB1'), 'reason' => 'Branch is short'];
        $this->refused('inventory_officer', 'transfers', ['quantity' => 11] + $form, 'Only 10');
        $this->refused('inventory_officer', 'transfers', ['to_branch_id' => $this->branch('HO')] + $form, 'already in');
        $this->ok('inventory_officer', 'transfers', $form);
        $id = $this->id('asset_transfers', ['stock_item_id' => $item]);
        $this->refused('inventory_officer', 'transfers', $form, 'open transfer');
        $this->assertNotified('admin', 'transfer');

        $stock = fn () => [$this->quantity($item), $this->quantity($item, 'TB1')];
        $this->ok('inventory_officer', "transfers/{$id}/review");
        $this->ok('admin', "transfers/{$id}/approve");
        $this->assertSame([10, 0], $stock(), 'Nothing moves before the dispatch');
        $this->ok('inventory_officer', "transfers/{$id}/dispatch", ['note' => 'Courier 12']);
        $this->assertSame([4, 0], $stock(), 'On the way: gone from the source, not yet at the destination');
        $this->refused('inventory_officer', "transfers/{$id}/dispatch", [], 'not possible now');
        $this->refused('inventory_officer', "transfers/{$id}/cancel", [], 'not possible now');
        $this->go('branch_manager', 'GET', "transfers/{$id}")->assertSee('Courier 12');
        $this->ok('admin', "transfers/{$id}/receive");
        $this->assertSame([4, 6], $stock());
        $this->refused('admin', "transfers/{$id}/receive", [], 'not possible now');
        $this->assertSame([4, 6], $stock(), 'A second confirmation adds nothing');

        $t = $this->transfer($id);
        $this->assertSame('received', $t['status']);
        foreach (['reviewed_by', 'approved_by', 'dispatched_by', 'received_by'] as $who) {
            $this->assertNotEmpty($t[$who], $who);
        }
        $rows = db_connect()->table('stock_transactions')->where('transfer_id', $id)->orderBy('id')->get()->getResultArray();
        $this->assertSame(['transfer_out', 'transfer_in'], array_column($rows, 'type'));
        $this->assertSame([$t['transfer_no'], $t['transfer_no']], array_column($rows, 'reference_no'));
    }

    public function testTransferCanBeRejectedOrFailWhenStockIsGone(): void
    {
        $item = $this->makeStockItem(5, 'HO', 1);
        $form = ['kind' => 'stock', 'stock_item_id' => $item, 'quantity' => 5, 'from_branch_id' => $this->branch('HO'), 'to_branch_id' => $this->branch('TB1'), 'reason' => 'x'];
        $this->ok('inventory_officer', 'transfers', $form);
        $id = $this->id('asset_transfers', ['stock_item_id' => $item]);
        $this->refused('admin', "transfers/{$id}/reject", ['note' => ''], 'reason');
        $this->ok('admin', "transfers/{$id}/reject", ['note' => 'Needed here']);
        $this->ok('inventory_officer', 'transfers', $form);
        $id = $this->id('asset_transfers', ['stock_item_id' => $item]);
        $this->ok('inventory_officer', "transfers/{$id}/review");
        $this->ok('admin', "transfers/{$id}/approve");
        $this->ok('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 1, 'reason' => 'Urgent', 'issued_to' => $this->user('admin')['id']]);
        $this->refused('inventory_officer', "transfers/{$id}/dispatch", [], 'Only 4');
        $this->assertSame('approved', $this->transfer($id)['status']);
        $this->ok('inventory_officer', "transfers/{$id}/cancel");
    }

    public function testReceiptDetailsAndReferenceSearch(): void
    {
        $item = $this->makeStockItem();
        $base = ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 7, 'reason' => 'Bought'];
        $this->refused('inventory_officer', 'stock/in', $base + ['movement_date' => date('Y-m-d', strtotime('+2 days'))], 'future');
        $this->ok('inventory_officer', 'stock/in', $base + ['invoice_no' => 'INV-7781', 'reference_no' => 'PO-55', 'movement_date' => date('Y-m-d', strtotime('-2 days'))]);
        $t = $this->row('stock_transactions', $this->id('stock_transactions', ['stock_item_id' => $item]));
        $this->assertSame(['INV-7781', date('Y-m-d', strtotime('-2 days'))], [$t['invoice_no'], $t['movement_date']]);
        $this->go('inventory_officer', 'GET', 'stock/history?q=PO-55')->assertSee($t['transaction_no']);
        $this->go('inventory_officer', 'GET', 'stock/history?q=INV-7781')->assertSee($t['transaction_no']);
        $this->go('inventory_officer', 'GET', 'stock/history?type=issue&item_id=' . $item)->assertDontSee($t['transaction_no']);
        $this->refused('inventory_officer', 'stock/out', $base, 'required');
        $this->assertSame(7, $this->quantity($item));
    }

    public function testLowStockPage(): void
    {
        $low = $this->row('stock_items', $this->makeStockItem(2, 'TB1', 5));
        $ok  = $this->row('stock_items', $this->makeStockItem(50, 'TB1', 5));
        $ho  = $this->row('stock_items', $this->makeStockItem(1, 'HO', 5));
        $r   = $this->go('branch_manager', 'GET', 'stock/low');
        $r->assertSee($low['name']);
        $r->assertDontSee($ok['name']);
        $r->assertDontSee($ho['name']);
    }

    public function testAssetFiltersSearchAndExport(): void
    {
        $this->ok('admin', 'suppliers', ['name' => 'Filter Traders', 'description' => 'Laptops']);
        $supplier = $this->id('suppliers', ['name' => 'Filter Traders']);
        $soon     = date('Y-m-d', strtotime('+20 days'));
        $one      = $this->makeAsset('HO', ['name' => 'Filter One', 'manufacturer' => 'Zenfold', 'supplier_id' => $supplier, 'invoice_no' => 'BILL-9', 'purchase_date' => '2026-03-01', 'warranty_expiry' => $soon]);
        $this->makeAsset('TB1', ['name' => 'Filter Two', 'purchase_date' => '2025-03-01', 'warranty_expiry' => '2025-12-31']);
        $list = fn (string $q, string $role = 'admin') => (string) $this->go($role, 'GET', 'assets?' . $q)->response()->getBody();
        foreach (['q=Zenfold', 'q=Filter+Traders', 'q=BILL-9', 'supplier_id=' . $supplier, 'warranty=30', 'purchased_from=2026-01-01&purchased_to=2026-12-31'] as $q) {
            $this->assertStringContainsString('Filter One', $list($q), $q);
            $this->assertStringNotContainsString('Filter Two', $list($q), $q);
        }
        $this->assertStringContainsString('Filter Two', $list('warranty=expired'));
        $this->assertStringNotContainsString('Filter One', $list('q=Filter', 'branch_manager'));
        $this->go('admin', 'GET', 'suppliers/' . $supplier)->assertSee('Filter One');
        $this->go('branch_manager', 'GET', 'suppliers/' . $supplier)->assertDontSee('Filter One');

        $this->assertStringStartsWith('%PDF-', (string) $this->go('admin', 'GET', 'assets/export/pdf')->response()->getBody());
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, (string) $this->go('branch_manager', 'GET', 'assets/export/excel?q=Filter')->response()->getBody());
        $cells = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->toArray());
        unlink($file);
        $this->assertStringContainsString('Filter Two', $cells);
        $this->assertStringNotContainsString('Filter One', $cells, 'An export never contains another branch');
        $this->assertStatusCode(404, 'branch_manager', 'GET', "assets/{$one}/history");
    }

    public function testCategoryCountAndProtection(): void
    {
        $this->ok('admin', 'categories', ['code' => 'CAT9', 'name' => 'Counted', 'kind' => 'asset', 'description' => 'For the test']);
        $id = $this->id('categories', ['code' => 'CAT9']);
        $this->makeAsset('HO', ['category_id' => $id]);
        $this->assertSame([$id, 1], [$this->data('admin', 'categories?q=Counted')['rows'][0]['id'], (int) $this->answer('data.rows.0.asset_count')]);
        $this->refused('admin', "DELETE categories/{$id}", [], 'in use');
        $this->ok('admin', "PATCH categories/{$id}/status", ['status' => 'inactive']);
        $this->assertSame('0', (string) $this->row('categories', $id)['is_active']);
        $this->assertGreaterThan(0, $this->id('categories', ['name' => 'Printers and Scanners']));
    }

    public function testAssetHistoryIsCompleteWithReferences(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', "assets/{$asset}/status", ['status' => 'available', 'asset_condition' => 'fair', 'note' => 'Scratches']);
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $alc = $this->row('asset_allocations', $this->id('asset_allocations', ['asset_id' => $asset]));
        $this->ok('staff', "returns", ['allocation_id' => $alc['id'], 'reason' => 'Done']);
        $ret = $this->row('asset_returns', $this->id('asset_returns', ['allocation_id' => $alc['id']]));
        $this->ok('inventory_officer', "returns/{$ret['id']}/inspect", ['decision' => 'approve', 'condition_in' => 'good', 'resulting_status' => 'available']);
        $this->ok('admin', "assets/{$asset}/dispose", ['reason' => 'Sold']);

        $rows = db_connect()->table('asset_history')->where('asset_id', $asset)->orderBy('id')->get()->getResultArray();
        $this->assertSame(['created', 'status', 'allocated', 'return', 'returned', 'disposed'], array_column($rows, 'event'));
        $this->assertStringContainsString('condition Good → Fair', $rows[1]['description']);
        $this->assertSame([$alc['allocation_no'], $ret['return_no']], [$rows[2]['reference_no'], $rows[4]['reference_no']]);
        $page = $this->go('auditor', 'GET', "assets/{$asset}/history");
        $page->assertSee($alc['allocation_no']);
        $page->assertSee('Sold');
        $this->go('auditor', 'GET', "asset-history?activity=disposal&q={$this->row('assets', $asset)['asset_code']}")->assertSee('Sold');
    }

    public function testWarrantyReminderIsSentOnce(): void
    {
        $asset = $this->makeAsset('HO', ['warranty_expiry' => date('Y-m-d', strtotime('+10 days'))]);
        $this->makeAsset('HO', ['warranty_expiry' => date('Y-m-d', strtotime('+200 days'))]);
        $count = fn () => db_connect()->table('notifications')->where(['type' => 'warranty_expiring', 'link' => 'assets/' . $asset, 'user_id' => $this->user('inventory_officer')['id']])->countAllResults();
        $this->assertGreaterThanOrEqual(1, service('assets')->sendWarrantyReminders());
        $this->assertSame(0, service('assets')->sendWarrantyReminders(), 'The second run sends nothing');
        $this->assertSame(1, $count());
        db_connect()->table('assets')->where('id', $asset)->update(['warranty_expiry' => date('Y-m-d', strtotime('+12 days'))]);
        service('assets')->sendWarrantyReminders();
        $this->assertSame(2, $count(), 'A new expiry date is a new event');
    }

    public function testDashboardCountsRealRecords(): void
    {
        $this->makeAsset('TB1');
        $db    = db_connect();
        $all   = $db->table('assets')->countAllResults();
        $own   = $db->table('assets')->where('branch_id', $this->branch('TB1'))->countAllResults();
        $this->assertGreaterThan($own, $all + 1);
        $this->assertSame($all, (int) $this->data('admin', 'dashboard/inventory')['assets']['registered']);
        $this->assertSame($own, (int) $this->data('branch_manager', 'dashboard/inventory')['assets']['registered']);
        $this->go('admin', 'GET', 'dashboard/inventory?from=bad&to=2099-01-01')->assertOK();
    }

    /** Four processes want 4 of 10 pieces at the same moment: exactly two may succeed. */
    /** @return list<string> the answers of processes that start at the same moment */
    private function atOnce(int $processes, string $service, string $method, array $arguments): array
    {
        $start = microtime(true) + 2.5;
        $run   = [];
        for ($i = 0; $i < $processes; $i++) {
            $p     = proc_open([PHP_BINARY, 'tests/_support/concurrent_worker.php', (string) $this->user('admin')['id'], (string) $start, $service, $method, json_encode($arguments)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOTPATH);
            $run[] = [$p, $pipes];
        }
        $out = [];
        foreach ($run as [$p, $pipes]) {
            $out[] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
            proc_close($p);
        }
        sort($out);

        return $out;
    }

    public function testConcurrentIssuesNeverOverdraw(): void
    {
        $item = $this->makeStockItem(10, 'HO', 0);
        $out  = $this->atOnce(4, 'stock', 'record', ['issue', $item, $this->branch('HO'), 4, 'At the same time', ['issued_to' => $this->user('admin')['id']]]);
        $this->assertCount(2, array_keys($out, 'done', true), implode(' | ', $out));
        $this->assertCount(2, array_filter($out, static fn ($o) => str_starts_with($o, 'refused: Only 2')), implode(' | ', $out));
        $this->assertSame(2, $this->quantity($item));
        $rows = db_connect()->table('stock_transactions')->where(['stock_item_id' => $item, 'type' => 'issue'])->orderBy('id')->get()->getResultArray();
        $this->assertSame([['10', '6'], ['6', '2']], array_map(static fn ($t) => [(string) $t['previous_quantity'], (string) $t['updated_quantity']], $rows), 'Every movement continues from the one before');
    }

    /** Found in Phase 07: with the default isolation level each process missed the transfer of the others. */
    public function testConcurrentTransfersOfOneAssetOpenOnlyOne(): void
    {
        $asset = $this->makeAsset('HO');
        $out   = $this->atOnce(5, 'transfers', 'create', [['asset_id' => $asset, 'to_branch_id' => $this->branch('TB1'), 'to_department_id' => null, 'reason' => 'At the same time']]);
        $this->assertSame('done', $out[0]);
        $this->assertCount(4, array_filter($out, static fn ($o) => str_contains($o, 'already has an open transfer')), implode(' | ', $out));
        $this->assertSame(1, db_connect()->table('asset_transfers')->where('asset_id', $asset)->countAllResults());
    }
}
