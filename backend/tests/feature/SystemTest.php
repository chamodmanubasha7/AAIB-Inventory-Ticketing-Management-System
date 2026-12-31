<?php

use App\Database\Seeds\DemoSeeder;
use App\Services\BackupService;
use Tests\Support\AppTestCase;

/** Phase 07: backups, health check, reverse proxy, invalid forms, unique references. */
final class SystemTest extends AppTestCase
{
    public function testPaginationShowsEveryRecordOnce(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->makeAsset('TB1', ['name' => 'Paged ' . $i]);
        }
        $this->ok('super_admin', 'PUT settings', $this->settings(['items_per_page' => 5]));
        $seen = [];
        for ($p = 1; $p <= 3; $p++) {
            $seen[] = array_column($this->data('admin', "assets?q=Paged&page={$p}")['rows'], 'id');
        }
        $this->assertSame([5, 5, 2], array_map('count', $seen));
        $this->assertCount(12, array_unique(array_merge(...$seen)));
        $this->ok('super_admin', 'PUT settings', $this->settings(['items_per_page' => 15]));
    }

    private function settings(array $change): array
    {
        $now = [];
        foreach (array_keys(\App\Services\SettingsService::DEFAULTS) as $k) {
            $now[$k] = service('settings')->get($k);
        }

        return $change + $now;
    }

    public function testInvalidFormsAreRefused(): void
    {
        $user = ['employee_no' => 'E-1', 'full_name' => 'New Person', 'email' => 'new@aaib.test', 'role_id' => $this->id('roles', ['slug' => 'staff']), 'branch_id' => $this->branch('HO'), 'department_id' => $this->id('departments', ['code' => 'IT']), 'password' => 'Good-Pass-2026', 'password_confirm' => 'Good-Pass-2026'];
        foreach ([['email' => 'not-an-address'], ['email' => ''], ['email' => 'staff@aaib.test'], ['employee_no' => 'T-005'], ['full_name' => ''], ['role_id' => 999999], ['branch_id' => 999999]] as $wrong) {
            $this->refused('admin', 'users', $wrong + $user);
        }
        $this->ok('admin', 'users', $user);

        $asset = ['name' => 'Printer', 'category_id' => $this->id('categories', ['code' => 'COM']), 'branch_id' => $this->branch('HO'), 'asset_condition' => 'good', 'serial_number' => 'SN-DOUBLE'];
        $this->ok('inventory_officer', 'assets', $asset);
        foreach ([[], ['serial_number' => 'a', 'purchase_date' => '2026-02-31'], ['serial_number' => 'b', 'asset_condition' => 'magic'], ['serial_number' => 'c', 'purchase_cost' => '-5'], ['serial_number' => 'd', 'category_id' => 999999], ['serial_number' => 'e', 'name' => '']] as $wrong) {
            $this->refused('inventory_officer', 'assets', $wrong + $asset);
        }
        $item = $this->makeStockItem(5);
        foreach ([-1, 0, 'abc', 6, 1.5] as $n) {
            $this->refused('inventory_officer', 'stock/out', ['stock_item_id' => $item, 'branch_id' => $this->branch('HO'), 'quantity' => $n, 'reason' => 'x', 'issued_to' => $this->user('staff')['id']]);
        }
        $this->assertSame(5, $this->quantity($item));
        foreach (['tickets/999999', 'assets/999999', 'maintenance/999999', 'users/999999', 'transfers/999999', 'reports/no-such-report', 'no/such/page'] as $path) {
            $this->assertStatusCode(404, 'super_admin', 'GET', $path);
        }
    }

    public function testReferencesAreUniqueInTheDatabase(): void
    {
        $unique = ['users' => ['employee_no', 'email'], 'assets' => ['asset_code', 'serial_number'], 'tickets' => ['ticket_no'], 'maintenance_records' => ['maintenance_no'], 'maintenance_requests' => ['request_no'],
            'maintenance_work_orders' => ['work_order_no'], 'asset_transfers' => ['transfer_no'], 'asset_allocations' => ['allocation_no'], 'asset_returns' => ['return_no'], 'equipment_requests' => ['request_no'], 'stock_items' => ['item_code'], 'stock_transactions' => ['transaction_no']];
        foreach ($unique as $table => $columns) {
            foreach ($columns as $c) {
                $this->assertGreaterThan(0, db_connect()->query("SELECT COUNT(*) n FROM information_schema.statistics s WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND non_unique = 0 AND (SELECT COUNT(*) FROM information_schema.statistics x WHERE x.table_schema = s.table_schema AND x.table_name = s.table_name AND x.index_name = s.index_name) = 1", [$table, $c])->getRow()->n, "{$table}.{$c}");
            }
        }
    }

    public function testOneAccountIsProtectedAgainstManyAddresses(): void
    {
        $account = md5('login-accountmanager@aaib.test');
        for ($i = 0; $i < 30; $i++) {
            service('throttler')->check($account, 30, HOUR);
        }
        $this->go(null, 'POST', 'auth/login', ['email' => 'Manager@aaib.test', 'password' => DemoSeeder::PASSWORD]);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertStringContainsString('Too many attempts', $this->answer('message'));
        service('throttler')->remove($account);
        $this->go(null, 'POST', 'auth/login', ['email' => 'manager@aaib.test', 'password' => DemoSeeder::PASSWORD]);
        $this->assertArrayHasKey('user_id', $_SESSION);
    }

    public function testForwardedAddressCountsOnlyBehindTheProxy(): void
    {
        $ask = static function (string $remote): array {
            $server = service('superglobals');
            $server->setServer('REMOTE_ADDR', $remote);
            $server->setServer('HTTP_X_FORWARDED_FOR', '203.0.113.9');
            $r = new \CodeIgniter\HTTP\IncomingRequest(new \Config\App(), new \CodeIgniter\HTTP\SiteURI(new \Config\App()), null, new \CodeIgniter\HTTP\UserAgent());
            $r->setHeader('X-Forwarded-For', '203.0.113.9')->setHeader('X-Forwarded-Proto', 'https');

            return [$r->getIPAddress(), $r->isSecure()];
        };
        $trust = static function (string|false $v): void {
            unset($_ENV['AAIB_TRUSTED_PROXY'], $_SERVER['AAIB_TRUSTED_PROXY']);
            service('superglobals')->unsetServer('AAIB_TRUSTED_PROXY');
            putenv('AAIB_TRUSTED_PROXY' . ($v === false ? '' : '=' . $v));
        };
        $set = getenv('AAIB_TRUSTED_PROXY');
        $trust(false);
        $this->assertSame(['172.30.7.2', false], $ask('172.30.7.2'), 'Without setting nobody is believed');
        $trust('172.30.7.0/24');
        try {
            $this->assertSame(['203.0.113.9', true], $ask('172.30.7.2'));
            $this->assertSame(['198.51.100.7', false], $ask('198.51.100.7'), 'A visitor cannot invent an address');
        } finally {
            $trust($set);
        }
    }

    public function testHealthCheckTellsNothingElse(): void
    {
        $r = $this->go(null, 'GET', 'health')->response();
        $this->assertSame([200, '{"success":true,"message":"","data":{"status":"ok"}}'], [$r->getStatusCode(), preg_replace('/\s/', '', (string) $r->getBody())]);
    }

    public function testBackupIsCompleteAndCanBeRestored(): void
    {
        $this->makeAsset('HO', ['name' => 'Saved before']);
        $b = service('backup')->create();
        $this->assertGreaterThanOrEqual(55, $b['tables']);
        $this->assertSame(basename($b['file']), basename(service('backup')->find()));
        $result = service('backup')->test($b['file']);
        $this->assertSame([], array_filter($result, static fn ($r) => ! $r[2]), 'The restored copy is identical');
        $this->assertCount($b['tables'], $result);

        // A later change shows up as a difference, and the active database keeps it.
        $this->makeAsset('HO', ['name' => 'Added afterwards']);
        $this->assertFalse(service('backup')->test($b['file'])['assets'][2]);
        $this->assertSame(1, db_connect()->table('assets')->where('name', 'Added afterwards')->countAllResults());
        $left = db_connect()->query('SELECT COUNT(*) n FROM information_schema.schemata WHERE schema_name = ?', [BackupService::CHECK_DATABASE])->getRow()->n;
        $this->assertSame('0', (string) $left, 'The check database is removed');

        // A real restore brings the earlier state back and keeps a copy of the present one.
        sleep(1);
        $safety = service('backup')->restore($b['file']);
        $this->assertSame([1, 0], [db_connect()->table('assets')->where('name', 'Saved before')->countAllResults(), db_connect()->table('assets')->where('name', 'Added afterwards')->countAllResults()]);
        $this->assertStringContainsString('Added afterwards', file_get_contents($safety));
    }

    public function testDamagedBackupsAreRecognised(): void
    {
        $file = service('backup')->create()['file'];
        $text = file_get_contents($file);
        file_put_contents($file, substr($text, 0, (int) (strlen($text) / 2)));
        try {
            service('backup')->verify($file);
            $this->fail('Half a file was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not complete', $e->getMessage());
        }
        foreach (['../../.env', '/etc/passwd', 'aaib-1.sql'] as $name) {
            try {
                service('backup')->find($name);
                $this->fail("{$name} was accepted");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('no such backup', $e->getMessage());
            }
        }
    }

    public function testOnlyOldAutomaticBackupsAreRemoved(): void
    {
        $s = service('backup');
        array_map(static fn ($n) => unlink($s->directory() . $n), $s->all());
        $day  = static fn (int $ago) => date('Ymd-His', time() - $ago * DAY);
        $auto = array_map(static fn ($d) => "aaib-auto-{$day($d)}.sql", [90, 60, 40, 20, 3, 2]);
        $own  = "aaib-{$day(400)}.sql";
        foreach ([...$auto, $own, str_replace('.sql', '-uploads.tar.gz', $auto[0])] as $n) {
            touch($s->directory() . $n);
        }
        $this->assertSame(3, $s->cleanUp());
        $this->assertSame([$own, ...array_slice($auto, 3)], $s->all());
        $this->assertFileDoesNotExist($s->directory() . str_replace('.sql', '-uploads.tar.gz', $auto[0]));
        $this->assertSame(0, $s->cleanUp());
        array_map(static fn ($n) => unlink($s->directory() . $n), $s->all());
        foreach ([200, 190, 180] as $d) {
            touch($s->directory() . "aaib-auto-{$day($d)}.sql");
        }
        $this->assertSame(0, $s->cleanUp(), 'The three newest stay, however old they are');
    }
}
