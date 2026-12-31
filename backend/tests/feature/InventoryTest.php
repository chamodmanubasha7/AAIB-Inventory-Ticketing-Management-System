<?php

use Tests\Support\AppTestCase;

/** Scenarios 6-13, 20, 25: assets, stock, allocation, return, transfer, uploads. */
final class InventoryTest extends AppTestCase
{
    public function testAddAndEditAsset(): void
    {
        $id = $this->makeAsset('HO', ['name' => 'Laptop A', 'serial_number' => 'SN-1', 'purchase_cost' => '250000.50', 'purchase_date' => '2026-01-10']);
        $a  = $this->row('assets', $id);
        $this->assertMatchesRegularExpression('/^AAIB-COM-\d{5}$/', $a['asset_code']);
        $this->assertSame('250000.50', $a['purchase_cost']);

        $this->ok('inventory_officer', "PUT assets/{$id}", ['name' => 'Laptop B', 'category_id' => $a['category_id'], 'serial_number' => 'SN-1', 'branch_id' => $this->branch('TB1')]);
        $this->assertSame('Laptop B', $this->row('assets', $id)['name']);
        $this->assertSame($a['branch_id'], $this->row('assets', $id)['branch_id'], 'Only a transfer changes the branch');
        $this->assertAudited('asset_created', $id);
        $this->assertAudited('asset_updated', $id);
    }

    public function testInvalidAssets(): void
    {
        $this->makeAsset('HO', ['serial_number' => 'DUP-1']);
        $base = ['name' => 'X', 'category_id' => $this->id('categories', ['code' => 'COM']), 'branch_id' => $this->branch('HO'), 'asset_condition' => 'good'];
        $this->refused('inventory_officer', 'assets', ['serial_number' => 'DUP-1'] + $base, 'already in use');
        $this->refused('inventory_officer', 'assets', ['purchase_cost' => '-5'] + $base);
        $this->refused('inventory_officer', 'assets', ['purchase_date' => '2026-02-31'] + $base);
        $this->refused('inventory_officer', 'assets', ['category_id' => '9999'] + $base);
        $this->refused('inventory_officer', 'assets', ['warranty_start' => '2026-05-01', 'warranty_expiry' => '2026-04-01'] + $base, 'warranty');
    }

    public function testStatusAndDisposal(): void
    {
        $id = $this->makeAsset('HO');
        $this->refused('inventory_officer', "assets/{$id}/status", ['status' => 'available', 'asset_condition' => 'damaged', 'note' => 'x'], 'damaged');
        $this->refused('inventory_officer', "assets/{$id}/status", ['status' => 'allocated', 'asset_condition' => 'good', 'note' => 'x']);
        $this->refused('inventory_officer', "assets/{$id}/status", ['status' => 'damaged', 'asset_condition' => 'damaged', 'note' => ''], 'reason');
        $this->ok('inventory_officer', "assets/{$id}/status", ['status' => 'damaged', 'asset_condition' => 'damaged', 'note' => 'Dropped']);
        $this->assertStatusCode(403, 'inventory_officer', 'POST', "assets/{$id}/dispose", ['reason' => 'Old']);
        $this->ok('admin', "assets/{$id}/dispose", ['reason' => 'Beyond repair']);
        $this->assertSame('disposed', $this->row('assets', $id)['status']);
        $this->refused('admin', "assets/{$id}/status", ['status' => 'available', 'asset_condition' => 'good', 'note' => 'Back'], 'disposed');
        $this->assertAudited('asset_disposed', $id);
    }

    public function testReceiveAndIssueStock(): void
    {
        $item = $this->makeStockItem(10);
        $this->ok('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 4, 'reason' => 'Office use', 'issued_to' => $this->user('staff')['id']]);
        $this->assertSame(6, $this->quantity($item));
        $t = $this->row('stock_transactions', $this->id('stock_transactions', ['stock_item_id' => $item, 'type' => 'issue']));
        $this->assertSame(['10', '6', 'approved'], [(string) $t['previous_quantity'], (string) $t['updated_quantity'], $t['status']]);
        $this->assertAudited('stock_issue', (int) $t['id']);
    }

    public function testStockNeverBecomesNegative(): void
    {
        $item = $this->makeStockItem(3);
        $this->refused('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 4, 'reason' => 'Too many', 'issued_to' => $this->user('staff')['id']], 'Only 3');
        foreach (['0', '-2', '1.5', 'abc'] as $bad) {
            $this->refused('inventory_officer', 'stock/in', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => $bad, 'reason' => 'x']);
        }
        $this->refused('inventory_officer', 'stock/in', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 1, 'reason' => '  '], 'required');
        $this->assertSame(3, $this->quantity($item));

        // Even a direct write is refused by the database.
        $this->expectException(\CodeIgniter\Database\Exceptions\DatabaseException::class);
        db_connect()->table('stock_levels')->where('stock_item_id', $item)->update(['quantity' => -1]);
    }

    public function testAdjustmentNeedsApproval(): void
    {
        $item = $this->makeStockItem(10);
        $data = ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 8, 'direction' => 'adjust_out', 'reason' => 'Stock count'];
        $this->ok('inventory_officer', 'stock/adjustment', $data);
        $first = $this->id('stock_transactions', ['stock_item_id' => $item]);
        $this->ok('inventory_officer', 'stock/adjustment', $data);
        $second = $this->id('stock_transactions', ['stock_item_id' => $item]);
        $this->assertSame(10, $this->quantity($item), 'Nothing changes before the approval');
        $this->assertNotified('admin', 'stock_approval');
        $this->assertStatusCode(403, 'inventory_officer', 'POST', "stock/history/{$first}/approve");

        $this->ok('admin', "stock/history/{$first}/approve");
        $this->assertSame(2, $this->quantity($item));
        $this->refused('admin', "stock/history/{$first}/approve", [], 'already');
        $this->refused('admin', "stock/history/{$second}/approve", [], 'Only 2');
        $this->ok('admin', "stock/history/{$second}/reject", ['note' => 'Entered twice']);
        $this->assertSame(2, $this->quantity($item));
    }

    public function testLowStockNotification(): void
    {
        $item = $this->makeStockItem(10, 'HO', 5);
        $this->ok('admin', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 6, 'reason' => 'Training', 'issued_to' => $this->user('staff')['id']]);
        $this->assertSame(1, db_connect()->table('notifications')->where(['type' => 'low_stock', 'link' => 'stock/items/' . $item, 'user_id' => $this->user('inventory_officer')['id']])->countAllResults());
    }

    public function testPurchaseAndPartialDeliveries(): void
    {
        $a = $this->makeStockItem();
        $b = $this->makeStockItem();
        $this->ok('admin', 'suppliers', ['name' => 'Paper House']);
        $this->ok('inventory_officer', 'purchases', ['supplier_id' => $this->id('suppliers', ['name' => 'Paper House']), 'branch_id' => $this->branch('HO'), 'order_date' => date('Y-m-d'), 'item' => [$a, $b], 'qty' => ['10', '5'], 'cost' => ['100', '']]);
        $p     = $this->id('purchases', []);
        $lines = array_column(db_connect()->table('purchase_items')->where('purchase_id', $p)->get()->getResultArray(), 'id', 'stock_item_id');
        $this->refused('inventory_officer', "purchases/{$p}/deliveries", ['delivered_on' => date('Y-m-d'), 'received' => [$lines[$a] => '11']], 'outstanding');
        $this->assertSame(0, $this->quantity($a), 'A refused delivery leaves no trace');
        $this->ok('inventory_officer', "purchases/{$p}/deliveries", ['delivered_on' => date('Y-m-d'), 'received' => [$lines[$a] => '10', $lines[$b] => '2']]);
        $this->assertSame([10, 2, 'partially_received'], [$this->quantity($a), $this->quantity($b), $this->row('purchases', $p)['status']]);
        $this->go('inventory_officer', 'GET', "purchases/{$p}")->assertOK();
        $this->ok('inventory_officer', "purchases/{$p}/deliveries", ['delivered_on' => date('Y-m-d'), 'received' => [$lines[$b] => '3']]);
        $this->assertSame('received', $this->row('purchases', $p)['status']);
        $this->refused('inventory_officer', "purchases/{$p}/cancel", []);
    }

    public function testRequestApprovalIssueAndReturn(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('staff', 'equipment-requests', ['asset_id' => $asset, 'purpose' => 'Field work', 'needed_from' => date('Y-m-d')]);
        $req = $this->id('equipment_requests', ['asset_id' => $asset]);
        $this->refused('staff', 'equipment-requests', ['asset_id' => $asset, 'purpose' => 'Again', 'needed_from' => date('Y-m-d')], 'already have');
        $this->assertStatusCode(403, 'staff', 'POST', "equipment-requests/{$req}/approve");
        $this->refused('inventory_officer', 'allocations', ['request_id' => $req, 'asset_id' => $asset], 'approved request');
        $this->ok('branch_manager', "equipment-requests/{$req}/approve");
        $this->assertNotified('staff', 'request_approved');
        $this->assertNotified('branch_manager', 'request_submitted');

        $this->go('inventory_officer', 'GET', "equipment-requests/{$req}")->assertOK();
        $this->ok('inventory_officer', 'allocations', ['request_id' => $req, 'asset_id' => $asset]);
        $alc = $this->id('asset_allocations', ['asset_id' => $asset]);
        $this->assertSame('allocated', $this->row('assets', $asset)['status']);
        $this->assertSame((string) $this->user('staff')['id'], (string) $this->row('asset_allocations', $alc)['user_id']);
        $this->refused('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('branch_manager')['id']], 'not available');
        $this->refused('admin', "assets/{$asset}/dispose", ['reason' => 'x'], 'allocated');

        $this->refused('technician', "returns", ['allocation_id' => $alc, 'reason' => 'Not mine'], 'not allocated to you');
        $this->ok('staff', "returns", ['allocation_id' => $alc, 'reason' => 'Finished']);
        $ret = $this->id('asset_returns', ['allocation_id' => $alc]);
        $this->go('staff', 'GET', "returns/{$ret}")->assertOK();
        $this->go('staff', 'GET', "allocations/{$alc}")->assertOK();
        $this->refused('inventory_officer', "returns/{$ret}/inspect", ['decision' => 'approve', 'condition_in' => 'damaged', 'resulting_status' => 'available']);
        $this->assertSame('active', $this->row('asset_allocations', $alc)['status'], 'A refused inspection changes nothing');
        $this->ok('inventory_officer', "returns/{$ret}/inspect", ['decision' => 'approve', 'condition_in' => 'damaged', 'resulting_status' => 'damaged', 'damage_description' => 'Cracked screen', 'maintenance' => '1']);
        $this->assertSame(['returned', 'damaged', 'damaged'], [$this->row('asset_allocations', $alc)['status'], $this->row('assets', $asset)['status'], $this->row('assets', $asset)['asset_condition']]);
        $this->assertSame(1, db_connect()->table('maintenance_records')->where('asset_id', $asset)->countAllResults());
        $this->assertNotified('staff', 'return_status');
        $this->assertAudited('equipment_allocated', $alc);
        $this->assertAudited('equipment_returned', $ret);
    }

    public function testRejectedRequest(): void
    {
        $this->ok('staff', 'equipment-requests', ['category_id' => $this->id('categories', ['code' => 'FUR']), 'purpose' => 'Chair', 'needed_from' => date('Y-m-d')]);
        $req = $this->id('equipment_requests', ['purpose' => 'Chair']);
        $this->refused('branch_manager', "equipment-requests/{$req}/reject", ['note' => ''], 'reason');
        $this->ok('branch_manager', "equipment-requests/{$req}/reject", ['note' => 'No budget']);
        $this->assertNotified('staff', 'request_rejected');

        $this->ok('branch_manager', 'equipment-requests', ['category_id' => $this->id('categories', ['code' => 'FUR']), 'purpose' => 'Own desk', 'needed_from' => date('Y-m-d')]);
        $this->refused('branch_manager', 'equipment-requests/' . $this->id('equipment_requests', ['purpose' => 'Own desk']) . '/approve', [], 'own request');
    }

    public function testBranchTransfer(): void
    {
        $asset = $this->makeAsset('HO');
        $this->refused('inventory_officer', 'transfers', ['asset_id' => $asset, 'to_branch_id' => $this->branch('HO'), 'reason' => 'x'], 'already in');
        $this->ok('inventory_officer', 'transfers', ['asset_id' => $asset, 'to_branch_id' => $this->branch('TB1'), 'reason' => 'Needed there']);
        $t = $this->id('asset_transfers', ['asset_id' => $asset]);
        $this->refused('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('auditor')['id']], 'transferred');
        $this->refused('inventory_officer', "transfers/{$t}/receive", [], 'not possible now');
        $this->refused('admin', "transfers/{$t}/approve", [], 'not possible now');
        $this->ok('inventory_officer', "transfers/{$t}/review");
        $this->assertStatusCode(403, 'inventory_officer', 'POST', "transfers/{$t}/approve");
        $this->ok('admin', "transfers/{$t}/approve");
        $this->assertSame($this->branch('HO'), (int) $this->row('assets', $asset)['branch_id']);
        $this->go('branch_manager', 'GET', "transfers/{$t}")->assertOK();
        $this->refused('inventory_officer', "transfers/{$t}/receive", [], 'not possible now');
        $this->ok('inventory_officer', "transfers/{$t}/dispatch", ['note' => 'Van 3']);
        $this->assertSame($this->branch('HO'), (int) $this->row('assets', $asset)['branch_id'], 'On the way it still belongs to the sending branch');
        $this->ok('inventory_officer', "transfers/{$t}/receive", ['note' => 'Arrived well']);
        $this->assertSame($this->branch('TB1'), (int) $this->row('assets', $asset)['branch_id']);
        $this->assertAudited('asset_transferred', $asset);
    }

    public function testSecureUploads(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(2000, 500));
        $png = ob_get_clean();
        $ok  = service('uploads')->store($this->upload('../../photo.png', $png), 'test');
        $this->assertSame('photo.png', $ok['original_name']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}\.png$/', $ok['stored_name']);
        $path = service('uploads')->path('test', $ok['stored_name']);
        $this->assertSame(1600, getimagesize($path)[0]);
        $this->assertStringNotContainsString(realpath(FCPATH), realpath($path), 'Uploads stay outside the web root');
        service('uploads')->remove('test', $ok['stored_name']);

        foreach ([['shell.php', '<?php echo 1;'], ['shell.png', '<?php echo 1;'], ['page.html', '<script></script>'], ['photo.pdf', $png], ['shell.php.jpg', '<?php echo 1;'], ['big.txt', str_repeat('a', 10 * 1024 * 1024 + 1)]] as [$name, $content]) {
            try {
                service('uploads')->store($this->upload($name, $content), 'test');
                $this->fail("{$name} should have been refused");
            } catch (\App\Exceptions\BusinessException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
