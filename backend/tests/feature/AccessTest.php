<?php

use Tests\Support\AppTestCase;

/** Scenarios 4-5: route protection and roles. The Pages* tests open every page for every role. */
final class AccessTest extends AppTestCase
{
    public function testGuestsGetNothing(): void
    {
        foreach (['dashboard/summary', 'auth/me', 'users', 'assets', 'stock', 'tickets', 'reports', 'settings', 'audit-logs', 'files/asset/1'] as $path) {
            $this->assertStatusCode(401, null, 'GET', $path);
            $this->assertSame([false, null, 'signed_out'], [$this->answer('success'), $this->answer('data'), $this->answer('code')], $path);
        }
    }

    public function testForbiddenPages(): void
    {
        $denied = [
            'staff'             => ['users', 'roles', 'branches', 'assets', 'assets/form', 'asset-history', 'assets/export/excel', 'dashboard/inventory', 'suppliers/1', 'stock', 'stock/in/form', 'stock/low', 'transfers', 'maintenance', 'audit-logs', 'settings', 'categories', 'allocations/form', 'ticket-history', 'ticket-workload', 'ticket-feedback', 'ticket-policies', 'ticket-categories', 'dashboard/maintenance', 'maintenance/calendar', 'maintenance/work-orders', 'maintenance/expenses', 'maintenance/parts', 'maintenance/history'],
            'technician'        => ['users', 'assets', 'stock', 'settings', 'audit-logs', 'maintenance/schedules', 'maintenance/assignments', 'maintenance/expenses', 'maintenance/checklists', 'maintenance/settings', 'ticket-workload', 'ticket-feedback', 'ticket-policies'],
            'branch_manager'    => ['users/form', 'assets/form', 'stock/in/form', 'settings', 'audit-logs', 'roles', 'maintenance/form', 'maintenance/schedules/form', 'maintenance/checklists', 'maintenance/settings', 'ticket-policies', 'ticket-categories'],
            'inventory_officer' => ['maintenance/form', 'maintenance/expenses', 'maintenance/schedules/form', 'maintenance/settings', 'users', 'roles', 'settings', 'audit-logs', 'ticket-workload', 'ticket-feedback', 'ticket-policies'],
            'auditor'           => ['maintenance/form', 'maintenance/requests/form', 'maintenance/schedules/form', 'maintenance/checklists', 'maintenance/settings', 'users/form', 'assets/form', 'stock/in/form', 'stock/adjustment/form', 'settings', 'roles', 'equipment-requests/form', 'tickets/form', 'allocations/form', 'ticket-policies', 'ticket-categories'],
            'admin'             => ['roles', 'settings'],
        ];
        foreach ($denied as $role => $paths) {
            foreach ($paths as $path) {
                // maintenance/form is reached by technicians only for a ticket, hence 403 or 404
                $this->assertStatusCode(403, $role, 'GET', $path);
            }
        }
    }

    public function testAuditorCannotChangeAnything(): void
    {
        $asset = $this->makeAsset('HO');
        foreach (['assets', "PUT assets/{$asset}", "DELETE assets/{$asset}", "PATCH assets/{$asset}/active", "assets/{$asset}/status", "assets/{$asset}/dispose", 'stock/in', 'stock/adjustment', 'allocations', 'transfers', 'transfers/1/review', 'transfers/1/dispatch', 'equipment-requests/1/start-review', 'returns/1/inspect', 'tickets', 'tickets/1/assign', 'tickets/1/plan', 'tickets/1/accept', 'ticket-feedback/1/withdraw', 'PUT ticket-policies/targets', 'PUT ticket-policies/rules', 'PUT ticket-policies/workflow', 'ticket-policies/steps', 'maintenance', 'maintenance/1/status', 'PUT maintenance/1', 'maintenance/1/complete', 'maintenance/1/return-report', 'maintenance/1/correct', 'maintenance/1/parts', 'maintenance/1/expenses', 'maintenance/1/work-order', 'maintenance/requests', 'maintenance/requests/1/approve', 'maintenance/requests/1/reject', 'maintenance/requests/1/comments', 'maintenance/schedules', 'maintenance/schedules/generate', 'maintenance/work-orders/1/approve', 'PUT maintenance/inspections/1', 'maintenance/checklists', 'PUT maintenance/settings', 'users', 'PUT settings', 'branches', 'categories'] as $path) {
            [$method, $path] = str_contains($path, ' ') ? explode(' ', $path) : ['POST', $path];
            $this->assertStatusCode(403, 'auditor', $method, $path, ['reason' => 'x']);
        }
        $this->assertSame('available', $this->row('assets', $asset)['status']);
    }

    public function testRecordsOfOtherBranchesAreHidden(): void
    {
        $asset = $this->makeAsset('HO');
        $this->assertStatusCode(404, 'branch_manager', 'GET', 'assets/' . $asset);
        $this->assertStringNotContainsString($this->row('assets', $asset)['asset_code'], (string) $this->go('branch_manager', 'GET', 'assets')->response()->getBody());
    }

    public function testRoleAssignmentAndEscalation(): void
    {
        $role = fn (string $slug) => (string) $this->id('roles', ['slug' => $slug]);
        $data = ['employee_no' => 'N-100', 'full_name' => 'New Person', 'email' => 'new.person@aaib.test', 'phone' => '+94 11 2 384 000', 'branch_id' => (string) $this->branch('HO'), 'department_id' => '', 'job_position' => '', 'password' => 'Temporary-2026'];
        $this->ok('admin', 'users', $data + ['role_id' => $role('staff')]);
        $id = $this->id('users', ['employee_no' => 'N-100']);
        $this->assertSame('1', (string) $this->row('users', $id)['must_change_password']);

        unset($data['password']);
        $this->ok('admin', "PUT users/{$id}", ['role_id' => $role('technician')] + $data);
        $this->assertSame($role('technician'), (string) $this->row('users', $id)['role_id']);
        $this->assertAudited('role_changed', $id);

        // An Admin may neither create nor touch administrators.
        $this->assertStatusCode(404, 'admin', 'PUT', "users/{$id}", ['role_id' => $role('super_admin')] + $data);
        $this->assertSame($role('technician'), (string) $this->row('users', $id)['role_id']);
        $this->assertStatusCode(404, 'admin', 'POST', "users/{$this->user('super_admin')['id']}/password", ['new_password' => 'Taken-Over-2026']);
        $this->refused('super_admin', 'PATCH users/' . $this->user('super_admin')['id'] . '/status', ['status' => 'inactive'], 'your own account');
        $this->refused('admin', 'users', ['email' => 'staff@aaib.test', 'employee_no' => 'N-101', 'password' => 'Temporary-2026', 'role_id' => $role('staff')] + $data, 'already in use');
    }

    public function testPermissionsComeFromTheDatabase(): void
    {
        $this->ok('super_admin', 'roles', ['name' => 'Store Helper', 'description' => '', 'permissions' => [$this->id('permissions', ['slug' => 'stock.view'])]]);
        $roleId = $this->id('roles', ['name' => 'Store Helper']);
        $db     = db_connect();
        $old    = $this->user('staff')['role_id'];
        $db->table('users')->where('id', $this->user('staff')['id'])->update(['role_id' => $roleId]);
        $this->assertStatusCode(200, 'staff', 'GET', 'stock');
        $this->assertStatusCode(403, 'staff', 'GET', 'stock/in/form');
        $db->table('role_permissions')->where('role_id', $roleId)->delete();
        $this->assertStatusCode(403, 'staff', 'GET', 'stock');
        $db->table('users')->where('id', $this->user('staff')['id'])->update(['role_id' => $old]);
        $this->refused('super_admin', 'PUT roles/' . $this->id('roles', ['slug' => 'super_admin']), ['name' => 'Super Admin', 'permissions' => []]);
    }

    public function testReferenceDataCrud(): void
    {
        $this->ok('admin', 'suppliers', ['name' => 'Supplier One', 'email' => 'one@supplier.test']);
        $id = $this->id('suppliers', ['name' => 'Supplier One']);
        $this->ok('admin', "PUT suppliers/{$id}", ['name' => 'Supplier 1', 'email' => 'one@supplier.test']);
        $this->ok('admin', "PATCH suppliers/{$id}/status", ['status' => 'inactive']);
        $this->assertSame('0', (string) $this->row('suppliers', $id)['is_active']);
        $this->ok('admin', "DELETE suppliers/{$id}");
        $this->assertSame(0, db_connect()->table('suppliers')->where('id', $id)->countAllResults());
        $this->refused('admin', 'DELETE branches/' . $this->branch('HO'), [], 'in use');
        $this->refused('admin', 'suppliers', ['name' => '', 'email' => 'not-an-address'], 'required');
    }

    /** The API sends text unchanged as JSON; the browser must never take it for a page. The frontend escapes it (see frontend/assets/js/ui.js). */
    public function testTextIsNeverSentAsAPage(): void
    {
        $id   = $this->makeTicket(['subject' => '<script>alert(1)</script> broken']);
        $r  = $this->go('admin', 'GET', 'tickets/' . $id)->response();
        $this->assertStringContainsString('application/json', $r->getHeaderLine('Content-Type'));
        $this->assertSame('<script>alert(1)</script> broken', $this->answer('data.t.subject'));
    }

    /** A folder in public/ hides the route of the same name on a real web server. */
    public function testNoPublicFolderShadowsARoute(): void
    {
        $folders  = array_map('basename', glob(FCPATH . '*', GLOB_ONLYDIR));
        $segments = [];
        foreach (['GET', 'POST'] as $verb) {
            foreach (array_keys(service('routes')->loadRoutes()->getRoutes($verb)) as $route) {
                $segments[] = explode('/', $route)[0];
            }
        }
        $this->assertContains('api', $segments);
        $this->assertSame([], array_values(array_intersect($folders, $segments)));
    }
}
