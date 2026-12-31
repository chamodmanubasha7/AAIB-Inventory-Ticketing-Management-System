<?php

use Tests\Support\AppTestCase;

/** Dashboards, analytics, search, exports and the audit log across all modules. */
final class DashboardTest extends AppTestCase
{
    /** A figure in the data of a dashboard: 'assets.total' */
    private function figure(string $role, string $path, string $key): string
    {
        $v = dot_array_search($key, $this->data($role, $path));
        $this->assertNotNull($v, "{$key} is missing");

        return (string) $v;
    }

    /** One table of the analytics page */
    private function table(string $path, string $heading): array
    {
        return array_column($this->data('admin', $path)['tables'], null, 0)[$heading];
    }

    private function rowsIn(string $table, array $where = []): string
    {
        return (string) db_connect()->table($table)->where($where)->countAllResults();
    }

    private function job(int $asset): int
    {
        $this->ok('admin', 'maintenance', ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Noise']);

        return $this->id('maintenance_records', ['asset_id' => $asset]);
    }

    public function testCountsMatchTheDatabase(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->makeAsset('HO');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $this->makeStockItem(3);
        $this->makeTicket(['priority' => 'critical']);
        $this->job($this->makeAsset('HO'));
        foreach ([
            'org.users' => $this->rowsIn('users'), 'org.branches' => $this->rowsIn('branches', ['is_active' => 1]), 'org.departments' => $this->rowsIn('departments', ['is_active' => 1]),
            'assets.total' => $this->rowsIn('assets', ['is_active' => 1, 'status !=' => 'disposed']), 'assets.available' => $this->rowsIn('assets', ['is_active' => 1, 'status' => 'available']), 'assets.allocated' => $this->rowsIn('assets', ['is_active' => 1, 'status' => 'allocated']),
            'stock.items' => $this->rowsIn('stock_items', ['is_active' => 1]), 'stock.low' => $this->rowsIn('stock_levels', ['quantity <= min_quantity' => null, 'min_quantity >' => 0]),
            'tickets.critical' => $this->rowsIn('tickets', ['priority' => 'critical', 'status' => 'submitted']), 'tickets.unassigned' => $this->rowsIn('tickets', ['technician_id' => null, 'status' => 'submitted']),
        ] as $key => $n) {
            $this->assertSame($n, $this->figure('super_admin', 'dashboard/summary', $key), $key);
        }
        foreach (['doughnut', 'line', 'hbar'] as $type) {
            $this->assertContains($type, array_column($this->data('super_admin', 'dashboard/summary')['charts'], 'type'));
        }
    }

    public function testBranchFilterAndBranchRestriction(): void
    {
        $this->makeAsset('TB1');
        $this->makeAsset('HO');
        $tb1 = $this->branch('TB1');
        $own = $this->rowsIn('assets', ['is_active' => 1, 'status !=' => 'disposed', 'branch_id' => $tb1]);
        $this->assertSame($own, $this->figure('admin', "dashboard/summary?branch_id={$tb1}", 'assets.total'));
        $this->assertSame($own, $this->figure('branch_manager', 'dashboard/summary', 'assets.total'));
        // Asking for another branch changes nothing for a branch manager
        $this->assertSame($own, $this->figure('branch_manager', 'dashboard/summary?branch_id=' . $this->branch('HO'), 'assets.total'));
        $this->assertSame($this->rowsIn('assets', ['is_active' => 1, 'status' => 'available', 'branch_id' => $tb1]), $this->figure('branch_manager', 'dashboard/inventory?branch_id=' . $this->branch('HO'), 'assets.available'));
        $this->assertSame($this->rowsIn('assets', ['is_active' => 1, 'status !=' => 'disposed']), $this->figure('admin', 'dashboard/summary', 'assets.total'), 'The filter lasts for one page only');
    }

    public function testEveryRoleSeesItsOwnDashboard(): void
    {
        $asset = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        // Which parts of the data each role receives, and which it must not
        foreach ([
            'super_admin' => [['org', 'activity', 'upcoming', 'cost', 'assets', 'tickets'], ['tech', 'mine']], 'admin' => [['org', 'openRequests'], ['mine']],
            'inventory_officer' => [['low', 'warranties', 'allocations', 'stock'], ['org', 'mine', 'activity', 'cost']],
            'branch_manager' => [['assets', 'maintenance'], ['mine', 'activity']], 'staff' => [['myAssets', 'myTickets', 'myMaintenance', 'myActivity', 'mine'], ['assets', 'org', 'low', 'activity', 'tickets', 'cost', 'charts.0']],
            'technician' => [['tech', 'techTickets', 'techJobs'], ['org', 'cost']], 'auditor' => [['transactions', 'ticketHistory', 'maintenanceHistory', 'returns'], ['tech', 'mine']],
        ] as $role => [$has, $hasNot]) {
            $data = $this->data($role, 'dashboard/summary');
            foreach ($has as $part) {
                $this->assertArrayHasKey($part, $data, "{$role}: {$part}");
            }
            foreach ($hasNot as $part) {
                $this->assertNull(dot_array_search($part, $data), "{$role} must not get: {$part}");
            }
            $this->assertSame(in_array($role, ['super_admin', 'admin', 'inventory_officer', 'auditor'], true), in_array('Assets by branch', array_column($data['charts'], 'title'), true), "{$role}: comparison of the branches");
        }
        $name = $this->row('assets', $asset)['name'];
        $this->assertStringContainsString($name, $this->text('staff', 'dashboard/summary'));
    }

    public function testAnalyticsCountsRepeatedProblemsAndMarksEstimates(): void
    {
        $asset = $this->makeAsset('HO');
        $code  = $this->row('assets', $asset)['asset_code'];
        foreach ([1, 2] as $i) {
            $job = $this->job($asset);
            $this->ok('admin', "maintenance/{$job}/status", ['status' => 'cancelled', 'note' => 'Test']);
        }
        $this->assertSame([], array_filter(service('analytics')->repeatedRepairs(['from' => date('Y-m-01'), 'to' => date('Y-m-d')]), static fn ($r) => (int) $r['id'] === $asset), 'Cancelled jobs are no repairs');
        db_connect()->table('maintenance_records')->where('asset_id', $asset)->update(['status' => 'completed']);
        $this->assertStringContainsString($code, json_encode($this->table('analytics?view=maintenance', 'Repeated repairs')));
        $this->assertStringContainsString($code, json_encode($this->table('analytics', 'Assets with repeated damage')));

        $item = $this->makeStockItem(90);
        foreach ([40, 5] as $days) {
            $this->ok('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => 30, 'reason' => 'Use', 'issued_to' => $this->user('staff')['id']]);
            db_connect()->table('stock_transactions')->where('id', $this->id('stock_transactions', []))->update(['transaction_date' => date('Y-m-d 10:00:00', strtotime("-{$days} days"))]);
        }
        $f   = ['from' => date('Y-m-d', strtotime('-60 days')), 'to' => date('Y-m-d')];
        $row = array_values(array_filter(service('analytics')->stockForecast($f), static fn ($r) => (int) $r['id'] === $item))[0];
        $this->assertSame(30, $row['stock']);
        $this->assertEqualsWithDelta(30 / (60 / (61 / 30.4375)), $row['months'], 0.01);
        $this->assertSame('estimate', $this->table('analytics', 'How long the stock lasts')[1], 'An estimate is marked as one');

        $this->assertStatusCode(403, 'staff', 'GET', 'analytics');
        $this->assertStatusCode(200, 'inventory_officer', 'GET', 'analytics?view=tickets');
        $this->assertStringNotContainsString('Ticket volume', $this->text('inventory_officer', 'analytics?view=tickets'));
        $this->assertStringNotContainsString($code, $this->text('branch_manager', 'analytics?view=maintenance'), 'Assets of another branch stay hidden');
    }

    public function testSearchFindsRecordsOfAllModulesWithinTheRights(): void
    {
        $asset  = $this->makeAsset('HO', ['name' => 'Zebra printer']);
        $ticket = $this->makeTicket(['subject' => 'Zebra is stuck']);
        $job    = $this->row('maintenance_records', $this->job($asset));
        $this->ok('admin', "maintenance/{$job['id']}/work-order", ['instructions' => 'Look']);
        $order = db_connect()->table('maintenance_work_orders')->orderBy('id', 'DESC')->get()->getRowArray();
        $html  = $this->text('admin', 'search?q=Zebra');
        foreach (["assets/{$asset}", "tickets/{$ticket}", "maintenance/{$job['id']}", "maintenance/work-orders/{$order['id']}"] as $path) {
            $this->assertStringContainsString('"' . $path . '"', $html);
        }
        foreach ([$this->row('assets', $asset)['asset_code'], $this->row('tickets', $ticket)['ticket_no'], $job['maintenance_no'], $order['work_order_no']] as $no) {
            $this->assertStringContainsString($no, $this->text('admin', 'search?q=' . $no));
        }
        $this->assertStringContainsString('Test Staff', $this->text('admin', 'search?q=Test+Staff'));
        $this->assertStringContainsString('"branches/edit/', $this->text('super_admin', 'search?q=Head+Office'));

        $this->assertStringNotContainsString("\"assets/{$asset}\"", $this->text('branch_manager', 'search?q=Zebra'));
        $staff = $this->text('staff', 'search?q=Zebra');
        $this->assertStringContainsString("\"tickets/{$ticket}\"", $staff);
        $this->assertStringNotContainsString("\"assets/{$asset}\"", $staff);
        $this->assertStringNotContainsString('maintenance/' . $job['id'] . '"', $staff);
        $this->assertStringNotContainsString('Employees', $this->text('staff', 'search?q=Test'));
        $this->assertStringNotContainsString("\"tickets/{$ticket}\"", $this->text('technician', 'search?q=Zebra'), 'Not assigned to this technician');
        $this->assertSame([], (array) $this->data('admin', 'search?q=Z')['groups'], 'One letter finds nothing');
    }

    public function testReportTotalsSortingAndFilters(): void
    {
        $dep = $this->id('departments', []);
        $this->makeAsset('HO', ['purchase_cost' => '100.50', 'department_id' => $dep, 'name' => 'AAA first']);
        $this->makeAsset('HO', ['purchase_cost' => '200', 'department_id' => $dep, 'name' => 'ZZZ last']);
        $this->makeAsset('TB1', ['purchase_cost' => '999']);
        $this->go('super_admin', 'GET', 'reports');
        $s = service('reports');
        [$rows, $total, $sums] = $s->run($s->get('total-inventory'), ['department_id' => (string) $dep, 'sort' => 'name', 'dir' => 'desc'], 1);
        $this->assertSame(2, $total);
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('ZZZ', implode(' ', $rows[0]));
        $this->assertSame(300.5, $sums['purchase_cost'], 'The total covers all rows, not only this page');
        [$same] = $s->run($s->get('total-inventory'), ['department_id' => (string) $dep, 'sort' => 'name; DROP TABLE x'], 5);
        $this->assertCount(2, $same);
        $print = $this->data('admin', "reports/total-inventory/print?department_id={$dep}");
        $this->assertEquals(300.5, $print['sums']['purchase_cost']);
        $this->assertStringContainsString('Department', $print['criteria']);

        $this->go('super_admin', 'GET', 'reports');
        [$none] = service('reports')->run(service('reports')->get('total-inventory'), ['from' => '2001-01-01', 'to' => '2001-12-31'], 5);
        $this->assertSame([], $none);
    }

    public function testExportsAreLoggedAndRestricted(): void
    {
        $this->makeAsset('TB1', ['name' => '=1+1 cable', 'purchase_cost' => '50']);
        $this->makeAsset('HO', ['name' => 'Only head office']);
        $csv = (string) $this->go('branch_manager', 'GET', 'reports/total-inventory/csv?branch_id=' . $this->branch('HO'))->response()->getBody();
        $this->assertStringNotContainsString('Only head office', $csv);
        $csv = (string) $this->go('branch_manager', 'GET', 'reports/total-inventory/csv')->response()->getBody();
        $this->assertStringContainsString("'=1+1 cable", $csv);
        $log = db_connect()->table('report_export_logs')->orderBy('id', 'DESC')->get()->getRowArray();
        $this->assertSame(['total-inventory', 'csv', (string) $this->user('branch_manager')['id']], [$log['report_key'], $log['format'], (string) $log['user_id']]);
        $this->assertSame((int) $log['row_count'], substr_count(trim($csv), "\n"));
        $this->assertSame('1', $this->rowsIn('audit_logs', ['action' => 'report_exported', 'user_id' => $log['user_id'], 'id' => $this->id('audit_logs', ['action' => 'report_exported'])]));
        foreach (['ticket-summary', 'system-audit', 'login-activity'] as $key) {
            $this->assertStatusCode(404, 'inventory_officer', 'GET', "reports/{$key}/csv");
        }
        $this->assertStatusCode(404, 'admin', 'GET', 'reports/total-inventory/exe');
        foreach (['ticket-summary', 'maintenance-history'] as $key) {
            $this->assertStringStartsWith('%PDF-', (string) $this->go('admin', 'GET', "reports/{$key}/pdf")->response()->getBody());
            $this->assertStringStartsWith('PK', (string) $this->go('admin', 'GET', "reports/{$key}/excel")->response()->getBody());
        }
    }

    public function testLargeExport(): void
    {
        $db    = db_connect();
        $asset = $this->makeAsset('HO');
        $row   = ['asset_id' => $asset, 'user_id' => $this->user('admin')['id'], 'event' => 'updated', 'description' => 'Bulk line', 'created_at' => date('Y-m-d H:i:s')];
        for ($i = 0; $i < 15; $i++) {
            $db->table('asset_history')->insertBatch(array_fill(0, 2000, $row));
        }
        $start = microtime(true);
        $csv   = (string) $this->go('admin', 'GET', 'reports/asset-transactions/csv')->response()->getBody();
        $this->assertGreaterThan(30000, substr_count($csv, "\n"));
        $r = $this->go('admin', 'GET', 'reports/asset-transactions/excel')->response();
        $this->assertStringStartsWith('PK', (string) $r->getBody());
        // The longest PDF; it once needed more memory than PHP allows
        $pdf = (string) $this->go('admin', 'GET', 'reports/asset-transactions/pdf')->response()->getBody();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -20));
        $this->assertSame([1000, 500, 20000], [service('export')->limit('pdf', 6), service('export')->limit('pdf', 12), service('export')->limit('excel', 12)]);
        $this->assertLessThan(60, microtime(true) - $start);
        $this->assertGreaterThan(30000, $this->data('admin', 'reports/asset-transactions')['total']);
        $db->table('asset_history')->where('description', 'Bulk line')->delete();
    }

    public function testAuditLogNamesTheRecordAndCannotBeChanged(): void
    {
        $asset = $this->makeAsset('TB1');
        $log   = db_connect()->table('audit_logs')->where(['action' => 'asset_created', 'record_id' => $asset])->get()->getRowArray();
        $this->assertSame(['asset', (string) $this->user('inventory_officer')['id'], 'assets'], [$log['record_type'], (string) $log['user_id'], $log['module']]);
        $this->assertContains(["asset", $asset], array_map(static fn ($r) => [$r['record_type'], (int) $r['record_id']], $this->data('auditor', "audit-logs?record_type=asset&record_id={$asset}")['rows']));
        $this->assertStatusCode(403, 'staff', 'GET', 'audit-logs');
        $this->assertStatusCode(403, 'branch_manager', 'GET', 'audit-logs');
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $this->assertStatusCode(404, 'super_admin', $method, 'audit-logs/' . $log['id']);
        }
        // A refused page is recorded, but not on every click
        $n = fn () => (int) $this->rowsIn('audit_logs', ['action' => 'access_denied', 'user_id' => $this->user('staff')['id']]);
        $this->assertGreaterThan(0, $n());
        $before = $n();
        $this->go('staff', 'GET', 'audit-logs');
        $this->assertSame($before, $n());
        $this->assertStringContainsString('access_denied', $this->text('auditor', 'reports/access-activity'));
    }

    public function testAuditLogLinksOnlyToPagesTheRoleMayOpen(): void
    {
        foreach (['user' => 'users', 'branch' => 'branches', 'supplier' => 'suppliers'] as $type => $module) {
            db_connect()->table('audit_logs')->insert(['action' => 'link_check', 'module' => $module, 'record_type' => $type, 'record_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $pages = fn (string $role) => array_column($this->data($role, 'audit-logs?action=link_check')['rows'], 'page', 'record_type');
        $this->assertEquals(['user' => 'users/1', 'branch' => 'branches/edit/1', 'supplier' => 'suppliers/1'], $pages('super_admin'));
        $this->assertEquals(['user' => null, 'branch' => null, 'supplier' => 'suppliers/1'], $pages('auditor'));
        $this->assertStatusCode(403, 'auditor', 'GET', 'users/1');
        $this->assertStatusCode(403, 'auditor', 'GET', 'branches/1/form');
    }
}
