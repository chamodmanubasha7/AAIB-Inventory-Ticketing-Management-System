<?php

use Tests\Support\MaintenanceTestCase;

/** Endpoints that no other test calls successfully: each one is used once by somebody who may use it. */
final class EndpointTest extends MaintenanceTestCase
{
    private function png(): \CodeIgniter\HTTP\Files\UploadedFile
    {
        $im = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($im);

        return $this->upload('photo.png', (string) ob_get_clean());
    }

    /** Create, read, form, change, switch off and on, delete. The answers are compared with the database. */
    public function testReferenceDataFromCreationToDeletion(): void
    {
        $cases = [
            'branches'          => [['code' => 'EP1', 'name' => 'Endpoint branch', 'phone' => '011 2345678'], ['code' => 'EP1', 'name' => 'Endpoint branch 2']],
            'locations'         => [['branch_id' => $this->branch('HO'), 'name' => 'Endpoint room'], ['name' => 'Endpoint room 2']],
            'departments'       => [['code' => 'EPD', 'name' => 'Endpoint department'], ['code' => 'EPD', 'name' => 'Endpoint department 2']],
            'categories'        => [['code' => 'EPC', 'name' => 'Endpoint category', 'kind' => 'both'], ['code' => 'EPC', 'name' => 'Endpoint category 2', 'kind' => 'asset']],
            'suppliers'         => [['name' => 'Endpoint supplier'], ['name' => 'Endpoint supplier 2', 'email' => 'info@supplier.test']],
            'ticket-categories' => [['name' => 'Endpoint topic'], ['name' => 'Endpoint topic 2', 'description' => 'Changed']],
        ];
        foreach ($cases as $path => [$new, $changed]) {
            $table = str_replace('-', '_', $path);
            $this->ok('admin', $path, $new);
            $this->assertSame(201, $this->last()->response()->getStatusCode());
            $id = $this->answer('data.id');
            $this->assertStringContainsString($new['name'], $this->text('admin', "{$path}/{$id}"));
            $this->assertSame($new['name'], $this->data('admin', "{$path}/{$id}/form")['row']['name']);
            $this->ok('admin', "PUT {$path}/{$id}", $changed);
            foreach ($changed as $column => $value) {
                $this->assertSame($value, $this->row($table, $id)[$column], "{$path}: {$column}");
            }
            $this->ok('admin', "PATCH {$path}/{$id}/status", ['status' => 'inactive']);
            $this->assertSame(0, (int) $this->row($table, $id)['is_active']);
            $this->ok('admin', "PATCH {$path}/{$id}/status", ['status' => 'active']);
            $this->ok('admin', "DELETE {$path}/{$id}");
            $this->assertSame(0, $this->counted($table, ['id' => $id]));
            $this->assertStatusCode(404, 'admin', 'GET', "{$path}/{$id}");
        }
    }

    public function testRolesFromCreationToDeletion(): void
    {
        $permission = $this->id('permissions', ['slug' => 'assets.view']);
        $this->ok('super_admin', 'roles', ['name' => 'Endpoint role', 'permissions' => [$permission]]);
        $id = $this->id('roles', ['name' => 'Endpoint role']);
        $this->assertSame([$permission], array_map('intval', $this->data('super_admin', "roles/{$id}")['granted']));
        $second = $this->id('permissions', ['slug' => 'stock.view']);
        $this->ok('super_admin', "PUT roles/{$id}", ['name' => 'Endpoint role 2', 'permissions' => [$permission, $second]]);
        $this->assertSame(2, $this->counted('role_permissions', ['role_id' => $id]));
        $this->refused('super_admin', 'DELETE roles/' . $this->id('roles', ['slug' => 'staff']), [], 'cannot be deleted');
        $this->ok('super_admin', "DELETE roles/{$id}");
        $this->assertSame(0, $this->counted('roles', ['id' => $id]));
    }

    public function testAccountsAndProfile(): void
    {
        $id = $this->secondTech();
        $this->ok('admin', "users/{$id}/password", ['new_password' => 'Temporary-2026']);
        $this->assertTrue(password_verify('Temporary-2026', $this->row('users', $id)['password_hash']));
        $this->ok('admin', "DELETE users/{$id}");
        $this->assertSame('inactive', $this->row('users', $id)['status'], 'Employees are never erased');
        $this->refused('super_admin', 'DELETE users/' . $this->user('super_admin')['id'], [], 'your own account');

        $this->ok('staff', 'PUT profile', ['phone' => '077 1234567']);
        $this->assertSame('077 1234567', $this->user('staff')['phone']);
        $this->refused('staff', 'PUT profile', ['phone' => 'abc']);
    }

    public function testPicturesAndFilesOfAssets(): void
    {
        $asset = $this->makeAsset('HO');
        service('uploads')->attach([$this->png()], 'assets', 'asset_files', ['asset_id' => $asset]);
        $file = $this->id('asset_files', ['asset_id' => $asset]);
        $r    = $this->go('admin', 'GET', "files/asset/{$file}")->response();
        $this->assertSame([200, 'image/png'], [$r->getStatusCode(), $r->getHeaderLine('Content-Type')]);
        $this->assertStatusCode(404, 'staff', 'GET', "files/asset/{$file}");
        $this->ok('inventory_officer', "DELETE assets/{$asset}/files/{$file}");
        $this->assertStatusCode(404, 'admin', 'GET', "files/asset/{$file}");

        $avatar = service('uploads')->store($this->png(), 'avatars', false)['stored_name'];
        db_connect()->table('users')->where('id', $this->user('staff')['id'])->update(['profile_image' => $avatar]);
        $this->assertStatusCode(200, 'staff', 'GET', 'files/avatar/' . $this->user('staff')['id']);
        $this->assertStatusCode(404, 'staff', 'GET', 'files/avatar/' . $this->user('admin')['id']);

        $this->assertStatusCode(404, null, 'GET', 'files/logo');
        $logo = service('uploads')->store($this->png(), 'branding', false)['stored_name'];
        service('settings')->save(['logo_file' => $logo]);
        $this->assertStatusCode(200, null, 'GET', 'files/logo');
        service('settings')->save(['logo_file' => '']);
        service('uploads')->remove('branding', $logo);
        service('uploads')->remove('avatars', $avatar);
    }

    public function testAssetsAndStockItemsOutOfUse(): void
    {
        $asset = $this->makeAsset('HO');
        $this->ok('admin', "DELETE assets/{$asset}");
        $this->assertSame(0, (int) $this->row('assets', $asset)['is_active'], 'Assets are never erased');
        $this->ok('admin', "PATCH assets/{$asset}/active", ['status' => 'active']);
        $this->assertSame(1, (int) $this->row('assets', $asset)['is_active']);

        $item = $this->makeStockItem();
        $row  = $this->row('stock_items', $item);
        $this->ok('inventory_officer', "PUT stock/items/{$item}", ['name' => $row['name'] . ' B', 'category_id' => $row['category_id'], 'unit' => 'box', 'is_active' => '1']);
        $this->assertSame([$row['name'] . ' B', 'box'], [$this->row('stock_items', $item)['name'], $this->row('stock_items', $item)['unit']]);

        $this->ok('admin', 'suppliers', ['name' => 'Endpoint paper']);
        $this->ok('inventory_officer', 'purchases', ['supplier_id' => $this->answer('data.id'), 'branch_id' => $this->branch('HO'), 'order_date' => date('Y-m-d'), 'item' => [$item], 'qty' => ['4'], 'cost' => ['']]);
        $purchase = $this->answer('data.id');
        $this->ok('inventory_officer', "purchases/{$purchase}/cancel");
        $this->assertSame(['cancelled', 0], [$this->row('purchases', $purchase)['status'], $this->quantity($item)]);
    }

    public function testMaintenancePapers(): void
    {
        $asset = $this->makeAsset('TB1');
        $m     = $this->started($asset);
        $this->ok('technician', "maintenance/{$m}/notes", ['note' => 'Ordered a fan']);
        $this->assertStringContainsString('Ordered a fan', $this->text('admin', "maintenance/{$m}"));

        $job = $this->job($this->makeAsset('TB1'));
        $this->ok('admin', "maintenance/{$job}/work-order", ['instructions' => 'First text']);
        $order = $this->answer('data.id');
        $this->ok('admin', "PUT maintenance/work-orders/{$order}", ['instructions' => 'Second text', 'required_parts' => 'One fan']);
        $this->assertSame('Second text', $this->row('maintenance_work_orders', $order)['instructions']);

        $plan = ['asset_id' => $asset, 'title' => 'Endpoint service', 'maintenance_type' => 'preventive', 'priority' => 'low', 'recurrence' => 'monthly', 'start_date' => date('Y-m-d', strtotime('+3 days'))];
        $this->ok('admin', 'maintenance/schedules', $plan);
        $schedule = $this->answer('data.id');
        $this->ok('admin', "PUT maintenance/schedules/{$schedule}", ['priority' => 'high', 'recurrence' => 'weekly'] + $plan);
        $this->assertSame(['high', 'weekly'], [$this->row('maintenance_schedules', $schedule)['priority'], $this->row('maintenance_schedules', $schedule)['recurrence']]);

        $held = $this->makeAsset('TB1');
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $held, 'user_id' => $this->user('staff')['id']]);
        $this->ok('staff', 'maintenance/requests', ['asset_id' => $held, 'maintenance_type' => 'corrective', 'priority' => 'low', 'problem_description' => 'Noisy fan']);
        $this->assertStringContainsString('Noisy fan', $this->text('staff', 'maintenance/requests/' . $this->answer('data.id') . '/form'));
    }

    public function testAutomaticJobsAndTestMessage(): void
    {
        $this->ok('super_admin', 'notification-settings/run');
        $this->refused('super_admin', 'notification-settings/test'); // no mail server in the tests
    }
}
