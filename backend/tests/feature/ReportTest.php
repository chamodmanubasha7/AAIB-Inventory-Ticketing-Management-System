<?php

use Tests\Support\AppTestCase;

/** Scenarios 21-24: reports, PDF, Excel, audit log; plus settings. */
final class ReportTest extends AppTestCase
{
    private function keys(): array
    {
        $this->go('super_admin', 'GET', 'reports');

        return array_merge(...array_map('array_keys', array_values(service('reports')->available())));
    }

    public function testAllReportsWithAllFilters(): void
    {
        $this->makeAsset('HO');
        $this->makeStockItem(5);
        $this->makeTicket();
        $keys = $this->keys();
        $this->assertCount(68, $keys);
        foreach ($keys as $key) {
            $this->go('super_admin', 'GET', "reports/{$key}")->assertOK();
            $q = http_build_query(['from' => '2020-01-01', 'to' => date('Y-m-d'), 'branch_id' => $this->branch('HO'), 'category_id' => 1, 'q' => "x' OR 1=1", 'status' => 'available', 'priority' => 'high', 'technician_id' => $this->user('technician')['id'], 'asset_id' => $this->id('assets', []), 'type' => 'corrective']);
            $this->go('super_admin', 'GET', "reports/{$key}?{$q}")->assertOK();
            $this->go('super_admin', 'GET', "reports/{$key}/print")->assertOK();
            $this->go('branch_manager', 'GET', 'reports')->assertOK();
        }
    }

    public function testFiguresMatchTheDatabase(): void
    {
        $this->makeAsset('TB1');
        $this->go('super_admin', 'GET', 'reports');
        [$rows, $total] = service('reports')->run(service('reports')->get('available-assets'), [], 100);
        $this->assertSame(db_connect()->table('assets')->where(['status' => 'available', 'is_active' => 1])->countAllResults(), $total);
        $this->assertCount($total, $rows);

        $this->go('branch_manager', 'GET', 'reports');
        [, $own] = service('reports')->run(service('reports')->get('available-assets'), ['branch_id' => (string) $this->branch('HO')], 100);
        $this->assertSame(0, $own, 'A branch manager never sees another branch');
    }

    public function testPdfExport(): void
    {
        $this->makeAsset('HO');
        $r = $this->go('admin', 'GET', 'reports/total-inventory/pdf')->response();
        $this->assertStringStartsWith('%PDF-', (string) $r->getBody());
        $this->assertStringContainsString('attachment', $r->getHeaderLine('Content-Disposition'));
    }

    public function testExcelExportIsReadableAndHasNoFormulas(): void
    {
        $this->makeAsset('HO', ['name' => '=HYPERLINK("http://evil.test","x")', 'purchase_cost' => '1234.50']);
        $body = (string) $this->go('admin', 'GET', 'reports/total-inventory/excel')->response()->getBody();
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $body);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
        unlink($file);
        $found = false;
        foreach ($sheet->getRowIterator(6) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $this->assertNotSame('f', $cell->getDataType());
                $found = $found || $cell->getValue() === '=HYPERLINK("http://evil.test","x")';
            }
        }
        $this->assertTrue($found);
    }

    public function testSensitiveReportsAreProtected(): void
    {
        $this->assertStatusCode(404, 'staff', 'GET', 'reports');
        $this->assertStatusCode(404, 'branch_manager', 'GET', 'reports/user-activity');
        $this->assertStatusCode(404, 'inventory_officer', 'GET', 'reports/ticket-summary/pdf');
        $this->assertStatusCode(200, 'auditor', 'GET', 'reports/user-activity');
        foreach (['maintenance-cost', 'maintenance-cost-asset', 'maintenance-cost-month'] as $key) {
            $this->assertStatusCode(404, 'inventory_officer', 'GET', "reports/{$key}/excel");
            $this->assertStatusCode(200, 'branch_manager', 'GET', "reports/{$key}");
        }
        $this->ok('admin', 'maintenance', ['asset_id' => $this->makeAsset('TB1'), 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Noise']);
        foreach (['maintenance-history', 'branch-maintenance', 'spare-parts-usage', 'all-maintenance'] as $key) {
            $this->assertStringNotContainsString('ost (LKR)', $this->text('inventory_officer', "reports/{$key}"));
        }
        $this->assertStringContainsString('ost (LKR)', $this->text('branch_manager', 'reports/branch-maintenance'));
    }

    public function testAuditLogKeepsChangesWithoutSecrets(): void
    {
        $this->ok('admin', 'departments', ['code' => 'LEG', 'name' => 'Legal']);
        $id = $this->id('departments', ['code' => 'LEG']);
        $this->ok('admin', "PUT departments/{$id}", ['code' => 'LEG', 'name' => 'Legal Affairs']);
        $log = db_connect()->table('audit_logs')->where(['module' => 'departments', 'action' => 'updated', 'record_id' => $id])->get()->getRowArray();
        $this->assertSame(['name' => 'Legal'], json_decode($log['old_values'], true));
        $this->assertSame(['name' => 'Legal Affairs'], json_decode($log['new_values'], true));
        $this->assertNotEmpty($log['ip_address']);
        $this->assertSame(0, db_connect()->table('audit_logs')->like('new_values', 'password_hash')->countAllResults());
        $this->go('auditor', 'GET', 'audit-logs?q=Legal')->assertSee('Legal Affairs');
    }

    public function testSettings(): void
    {
        $data = ['org_name' => 'Agriculture and Agrarian Insurance Board', 'org_short_name' => 'AAIB', 'system_name' => 'AAIB System', 'items_per_page' => '20', 'stock_approval' => 'all', 'stock_default_minimum' => '3', 'maintenance_reminder_days' => '10', 'warranty_reminder_days' => '45', 'stock_alerts_enabled' => '1'];
        $this->refused('super_admin', 'PUT settings', ['items_per_page' => '0'] + $data);
        $this->ok('super_admin', 'PUT settings', $data);
        $this->assertSame('all', db_connect()->table('system_settings')->where('setting_key', 'stock_approval')->get()->getRow()->setting_value);

        $this->makeStockItem();
        $item = $this->id('stock_items', []);
        $this->ok('inventory_officer', 'stock/in', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 5, 'reason' => 'First']);
        $this->assertSame(0, $this->quantity($item), 'The approval setting applies at once');
    }

    public function testDashboardUsesRealFigures(): void
    {
        $count = db_connect()->table('users')->countAllResults();
        $this->assertSame($count, (int) $this->data('admin', 'dashboard/summary')['org']['users']);
    }
}
