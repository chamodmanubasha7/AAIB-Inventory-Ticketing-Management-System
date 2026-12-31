<?php

namespace Tests\Support;

use App\Database\Seeds\DemoSeeder;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use Config\Services;

/**
 * Runs requests against a real MySQL test database. The schema is rebuilt once per class;
 * tests create their own records, so real commits and rollbacks are exercised.
 * AAIB_TEST_DB chooses another database, which allows suites to run side by side.
 */
abstract class AppTestCase extends CIUnitTestCase
{
    use FeatureTestTrait;

    private static string $builtFor = '';
    private TestResponse $last;

    protected function setUp(): void
    {
        parent::setUp();
        $db   = config('Database');
        $name = getenv('AAIB_TEST_DB') ?: $db->tests['database'];
        if (str_starts_with($name, 'aaib_test')) {
            if (self::$builtFor === '') {
                (new \mysqli($db->tests['hostname'], $db->tests['username'], $db->tests['password'], '', (int) $db->tests['port']))
                    ->query('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $name) . '` CHARACTER SET utf8mb4');
            }
            $db->tests['database'] = $name;
        }
        // Copies of test data never mix with real backups.
        Services::injectMock('backup', new \App\Services\BackupService(sys_get_temp_dir() . '/aaib-backups-' . config('Database')->tests['database']));
        // CSRF has a test of its own; the others post without a token.
        $filters                    = config('Filters');
        unset($filters->globals['before']['csrf']);

        if (self::$builtFor !== static::class) {
            $runner = service('migrations');
            $runner->regress(0);
            $runner->latest();
            Database::seeder()->setSilent(true)->call(DemoSeeder::class);
            self::$builtFor = static::class;
        }
    }

    protected function user(string $role): array
    {
        return db_connect()->table('users')->where('email', DemoSeeder::ACCOUNTS[$role][2])->get()->getRowArray();
    }

    protected function branch(string $code): int
    {
        return (int) db_connect()->table('branches')->where('code', $code)->get()->getRow()->id;
    }

    protected function id(string $table, array $where): int
    {
        return (int) db_connect()->table($table)->where($where)->orderBy('id', 'DESC')->get()->getRow()->id;
    }

    protected function row(string $table, int $id): array
    {
        return db_connect()->table($table)->where('id', $id)->get()->getRowArray();
    }

    private function sessionOf(array $user): array
    {
        return ['user_id' => (int) $user['id'], 'auth_mark' => hash('sha256', 'aaib|' . $user['password_hash'])];
    }

    /** Sends a request as the test user of a role; NULL means signed out. The path is the one below /api. */
    protected function go(?string $role, string $method, string $path, array $data = []): TestResponse
    {
        foreach (['auth', 'settings', 'reports', 'renderer', 'validation', 'negotiator', 'analytics', 'notifier', 'pager'] as $s) {
            Services::resetSingle($s);
        }
        \CodeIgniter\Config\Factories::reset('models');
        $_GET = $_POST = $_REQUEST = [];
        array_walk_recursive($data, static function (&$v) { $v = (string) $v; }); // forms send text

        $this->withBodyFormat(in_array($method, ['PUT', 'PATCH', 'DELETE'], true) ? 'json' : '');

        return $this->last = $this->withSession($role ? $this->sessionOf($this->user($role)) : [])->call($method, 'api/' . $path, $data);
    }

    protected function last(): TestResponse
    {
        return $this->last;
    }

    /** The JSON answer of the last request, or one part of it: answer('data.id') */
    protected function answer(string $key = ''): mixed
    {
        $json = json_decode((string) $this->last->response()->getBody(), true);

        return $key === '' ? $json : dot_array_search($key, $json ?? []);
    }

    /** Sends a change and expects it to succeed. The method is POST unless the path starts with another one: 'PUT assets/5' */
    protected function ok(string $role, string $path, array $data = []): TestResponse
    {
        $r = $this->send($role, $path, $data);
        $this->assertContains($r->response()->getStatusCode(), [200, 201], "{$path} failed: " . $r->response()->getBody());
        $this->assertTrue($this->answer('success'));
        $this->assertNotEmpty($this->answer('message'), "{$path} gave no message");

        return $r;
    }

    /** Sends a change and expects a business rule (409) or the validation (422) to refuse it. */
    protected function refused(string $role, string $path, array $data = [], string $message = ''): void
    {
        $r = $this->send($role, $path, $data);
        $this->assertContains($r->response()->getStatusCode(), [409, 422], "{$path} should have been refused: " . $r->response()->getBody());
        $this->assertFalse($this->answer('success'));
        $this->assertNotEmpty($this->answer('message'));
        if ($message !== '') {
            $this->assertStringContainsString($message, json_encode($this->answer(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    private function send(string $role, string $path, array $data): TestResponse
    {
        [$method, $path] = str_contains($path, ' ') ? explode(' ', $path, 2) : ['POST', $path];

        return $this->go($role, $method, $path, $data);
    }

    protected function assertStatusCode(int $code, ?string $role, string $method, string $path, array $data = []): void
    {
        try {
            $actual = $this->go($role, $method, $path, $data)->response()->getStatusCode();
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            $actual = 404;
        }
        $this->assertSame($code, $actual, "{$method} {$path} as " . ($role ?? 'guest'));
    }

    protected function makeAsset(string $branch = 'TB1', array $data = []): int
    {
        $name = 'Asset ' . bin2hex(random_bytes(5));
        $this->ok('inventory_officer', 'assets', $data + [
            'name' => $name, 'category_id' => $this->id('categories', ['code' => 'COM']), 'branch_id' => $this->branch($branch), 'asset_condition' => 'good', 'serial_number' => bin2hex(random_bytes(6)),
        ]);

        return $this->id('assets', ['name' => $data['name'] ?? $name]);
    }

    protected function makeStockItem(int $quantity = 0, string $branch = 'HO', int $minimum = 5): int
    {
        $name = 'Item ' . bin2hex(random_bytes(5));
        $this->ok('inventory_officer', 'stock/items', ['name' => $name, 'category_id' => $this->id('categories', ['code' => 'STA']), 'unit' => 'pcs']);
        $id = $this->id('stock_items', ['name' => $name]);
        if ($quantity) {
            $this->ok('inventory_officer', 'stock/in', ['stock_item_id' => $id, 'branch_id' => $this->branch($branch), 'quantity' => $quantity, 'reason' => 'Opening stock']);
            $this->ok('inventory_officer', "PUT stock/items/{$id}/minimum", ['branch_id' => $this->branch($branch), 'min_quantity' => $minimum]);
        }

        return $id;
    }

    protected function quantity(int $item, string $branch = 'HO'): int
    {
        return (int) (db_connect()->table('stock_levels')->where(['stock_item_id' => $item, 'branch_id' => $this->branch($branch)])->get()->getRow()->quantity ?? 0);
    }

    protected function makeTicket(array $data = []): int
    {
        $subject = 'Problem ' . bin2hex(random_bytes(5));
        $this->ok('staff', 'tickets', $data + ['subject' => $subject, 'description' => 'It does not start.', 'category_id' => $this->id('ticket_categories', ['name' => 'IT Support']), 'priority' => 'medium']);

        return $this->id('tickets', ['subject' => $data['subject'] ?? $subject]);
    }

    protected function upload(string $name, string $content): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'aaib');
        file_put_contents($tmp, $content);

        // PHP only accepts real HTTP uploads; the test replaces just that check.
        return new class ($tmp, $name, 'image/png', strlen($content), UPLOAD_ERR_OK) extends UploadedFile {
            public function isValid(): bool
            {
                return $this->getError() === UPLOAD_ERR_OK;
            }

            public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
            {
                return rename($this->getTempName(), $targetPath . '/' . $name);
            }
        };
    }

    protected function assertNotified(string $role, string $type): void
    {
        $this->assertGreaterThan(0, db_connect()->table('notifications')->where(['user_id' => $this->user($role)['id'], 'type' => $type])->countAllResults(), "{$role} was not notified about {$type}");
    }

    protected function notifications(string $role, string $type, int $ticket = 0): int
    {
        return db_connect()->table('notifications')->where(['user_id' => $this->user($role)['id'], 'type' => $type] + ($ticket ? ['link' => 'tickets/' . $ticket] : []))->countAllResults();
    }

    /** Data of a page, as the browser receives it */
    protected function data(string $role, string $path): array
    {
        $this->go($role, 'GET', $path)->assertStatus(200);
        $this->assertTrue($this->answer('success'));

        return $this->answer('data');
    }

    /** The same as readable text, to look for names and numbers */
    protected function text(string $role, string $path): string
    {
        $r = $this->go($role, 'GET', $path)->response();

        return str_contains($r->getHeaderLine('Content-Type'), 'json') ? json_encode(json_decode((string) $r->getBody(), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $r->getBody();
    }

    protected function assertAudited(string $action, int $recordId): void
    {
        $this->assertGreaterThan(0, db_connect()->table('audit_logs')->where(['action' => $action, 'record_id' => $recordId])->countAllResults(), "No audit entry {$action} for {$recordId}");
    }
}
