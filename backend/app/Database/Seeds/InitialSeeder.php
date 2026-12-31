<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Reference data every installation needs. Safe to run again: existing rows are
 * kept, and roles that already exist keep the permissions set by administrators.
 */
class InitialSeeder extends Seeder
{
    /** slug => [module, description] */
    public const PERMISSIONS = [
        'scope.all_branches'   => ['General', 'See and work with records of every branch'],
        'users.view'           => ['Users', 'View employees'],
        'users.manage'         => ['Users', 'Create, edit, activate and deactivate employees'],
        'users.manage_admins'  => ['Users', 'Manage administrator accounts and privileged roles'],
        'roles.manage'         => ['Users', 'Manage roles and permissions'],
        'branches.manage'      => ['Organisation', 'Manage branches and locations'],
        'departments.manage'   => ['Organisation', 'Manage departments'],
        'assets.catalogue'     => ['Assets', 'Browse available equipment in own branch'],
        'assets.view'          => ['Assets', 'View full asset records'],
        'assets.manage'        => ['Assets', 'Add, edit and deactivate assets'],
        'assets.dispose'       => ['Assets', 'Dispose assets'],
        'categories.manage'    => ['Assets', 'Manage categories'],
        'suppliers.manage'     => ['Assets', 'Manage suppliers'],
        'stock.view'           => ['Stock', 'View stock and stock transactions'],
        'stock.manage'         => ['Stock', 'Record stock movements, purchases and deliveries'],
        'stock.approve'        => ['Stock', 'Approve or reject pending stock transactions'],
        'requests.create'      => ['Allocation', 'Request equipment and request returns'],
        'requests.view'        => ['Allocation', 'View equipment requests of others'],
        'requests.approve'     => ['Allocation', 'Approve or reject equipment requests'],
        'allocations.view'     => ['Allocation', 'View allocations and returns'],
        'allocations.manage'   => ['Allocation', 'Issue equipment and inspect returns'],
        'transfers.view'       => ['Allocation', 'View asset transfers'],
        'transfers.manage'     => ['Allocation', 'Request and receive asset transfers'],
        'transfers.approve'    => ['Allocation', 'Approve or reject asset transfers'],
        'transfers.branch'     => ['Allocation', 'Review outgoing and confirm incoming transfers of the own branch'],
        'tickets.create'       => ['Tickets', 'Create support tickets'],
        'tickets.view'         => ['Tickets', 'View tickets of others'],
        'tickets.assign'       => ['Tickets', 'Review, prioritise, assign and close tickets'],
        'tickets.work'         => ['Tickets', 'Work on assigned tickets'],
        'tickets.inventory'    => ['Tickets', 'View tickets that are linked to equipment'],
        'tickets.policies'     => ['Tickets', 'Configure response targets and the ticket workflow'],
        'tickets.categories'   => ['Tickets', 'Manage ticket categories'],
        'maintenance.view'     => ['Maintenance', 'View maintenance records'],
        'maintenance.manage'   => ['Maintenance', 'Request, schedule and assign maintenance'],
        'maintenance.work'     => ['Maintenance', 'Carry out assigned maintenance'],
        'maintenance.request'  => ['Maintenance', 'Submit maintenance requests'],
        'maintenance.approve'  => ['Maintenance', 'Review requests, approve work orders and verify completed work'],
        'maintenance.parts'    => ['Maintenance', 'Record spare parts for any maintenance job'],
        'maintenance.costs'    => ['Maintenance', 'View maintenance costs'],
        'maintenance.settings' => ['Maintenance', 'Manage checklist templates and maintenance settings'],
        'reports.inventory'    => ['Reports', 'Inventory reports'],
        'reports.stock'        => ['Reports', 'Stock reports'],
        'reports.allocations'  => ['Reports', 'Allocation and return reports'],
        'reports.tickets'      => ['Reports', 'Ticket and technician reports'],
        'reports.maintenance'  => ['Reports', 'Maintenance reports'],
        'reports.users'        => ['Reports', 'User activity report'],
        'audit.view'           => ['System', 'View audit logs'],
        'settings.manage'      => ['System', 'Change system settings'],
        'announcements.send'   => ['System', 'Send announcements to employees'],
    ];

    /** slug => [name, description, privileged, permissions] */
    public const ROLES = [
        'super_admin' => ['Super Admin', 'Full application access', 1, '*'],
        'admin'       => ['Admin', 'Runs day-to-day administration', 1, [
            'scope.all_branches', 'users.view', 'users.manage', 'branches.manage', 'departments.manage',
            'assets.catalogue', 'assets.view', 'assets.manage', 'assets.dispose', 'categories.manage', 'suppliers.manage',
            'stock.view', 'stock.manage', 'stock.approve', 'requests.create', 'requests.view', 'requests.approve',
            'allocations.view', 'allocations.manage', 'transfers.view', 'transfers.manage', 'transfers.approve',
            'tickets.create', 'tickets.view', 'tickets.assign', 'tickets.categories', 'tickets.policies', 'maintenance.view', 'maintenance.manage',
            'maintenance.request', 'maintenance.approve', 'maintenance.parts', 'maintenance.costs', 'maintenance.settings',
            'reports.inventory', 'reports.stock', 'reports.allocations', 'reports.tickets', 'reports.maintenance', 'reports.users', 'audit.view', 'announcements.send',
        ]],
        'inventory_officer' => ['Inventory Officer', 'Manages assets, stock and allocations', 0, [
            'scope.all_branches', 'assets.catalogue', 'assets.view', 'assets.manage', 'categories.manage', 'suppliers.manage',
            'stock.view', 'stock.manage', 'requests.create', 'requests.view', 'requests.approve', 'allocations.view', 'allocations.manage',
            'transfers.view', 'transfers.manage', 'tickets.create', 'tickets.inventory', 'maintenance.view', 'maintenance.request', 'maintenance.parts',
            'reports.inventory', 'reports.stock', 'reports.allocations', 'reports.maintenance',
        ]],
        'branch_manager' => ['Branch Manager', 'Oversees one branch', 0, [
            'users.view', 'assets.catalogue', 'assets.view', 'stock.view', 'requests.create', 'requests.view', 'requests.approve',
            'allocations.view', 'transfers.view', 'transfers.branch', 'tickets.create', 'tickets.view', 'tickets.assign', 'maintenance.view', 'maintenance.request', 'maintenance.approve', 'maintenance.costs',
            'reports.inventory', 'reports.stock', 'reports.allocations', 'reports.tickets', 'reports.maintenance',
        ]],
        'staff'      => ['Staff', 'Requests equipment and support', 0, ['assets.catalogue', 'requests.create', 'tickets.create', 'maintenance.request']],
        'technician' => ['Technician', 'Handles assigned tickets and maintenance', 0, [
            'assets.catalogue', 'requests.create', 'tickets.create', 'tickets.work', 'maintenance.work', 'maintenance.request',
        ]],
        'auditor' => ['Auditor', 'Read-only oversight', 0, [
            'scope.all_branches', 'assets.catalogue', 'assets.view', 'stock.view', 'requests.view', 'allocations.view', 'transfers.view',
            'tickets.view', 'maintenance.view', 'maintenance.costs', 'reports.inventory', 'reports.stock', 'reports.allocations', 'reports.tickets',
            'reports.maintenance', 'reports.users', 'audit.view',
        ]],
    ];

    public function run()
    {
        $now = date('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as $slug => [$module, $name]) {
            $this->firstOrCreate('permissions', ['slug' => $slug], ['module' => $module, 'name' => $name]);
        }
        $permIds = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'slug');

        foreach (self::ROLES as $slug => [$name, $description, $privileged, $perms]) {
            [$roleId, $isNew] = $this->firstOrCreate('roles', ['slug' => $slug], [
                'name' => $name, 'description' => $description, 'is_system' => 1, 'is_privileged' => $privileged,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            // Super Admin always receives newly introduced permissions.
            if ($isNew || $slug === 'super_admin') {
                foreach ($perms === '*' ? array_keys(self::PERMISSIONS) : $perms as $perm) {
                    $this->db->table('role_permissions')->ignore(true)->insert(['role_id' => $roleId, 'permission_id' => $permIds[$perm]]);
                }
            }
        }

        $stamps = ['created_at' => $now, 'updated_at' => $now];
        $this->firstOrCreate('branches', ['code' => 'HO'], ['name' => 'Head Office'] + $stamps);

        foreach ([['ADM', 'Administration'], ['IT', 'Information Technology'], ['FIN', 'Finance']] as [$code, $name]) {
            $this->firstOrCreate('departments', ['code' => $code], ['name' => $name] + $stamps);
        }

        foreach ([
            ['COM', 'Computer Equipment', 'asset'], ['OFF', 'Office Equipment', 'asset'], ['NET', 'Networking Equipment', 'both'], ['PRN', 'Printers and Scanners', 'asset'],
            ['FUR', 'Furniture', 'asset'], ['ELE', 'Electrical Equipment', 'both'], ['SUP', 'Office Supplies', 'consumable'],
            ['STA', 'Stationery', 'consumable'], ['VEH', 'Vehicles', 'asset'], ['OTH', 'Other Organizational Equipment', 'both'],
        ] as [$code, $name, $kind]) {
            $this->firstOrCreate('categories', ['code' => $code], ['name' => $name, 'kind' => $kind] + $stamps);
        }

        foreach (['IT Support', 'Computer Hardware Issues', 'Software Issues', 'Network and Internet Issues', 'Printer and Scanner Issues', 'Electrical Problems',
            'Office Equipment Issues', 'Building Maintenance', 'Vehicle Maintenance', 'Other Technical Issues'] as $name) {
            $this->firstOrCreate('ticket_categories', ['name' => $name], $stamps);
        }

        $this->exampleChecklists();

        foreach (\App\Services\SettingsService::DEFAULTS as $key => $value) {
            $this->db->table('system_settings')->ignore(true)->insert(['setting_key' => $key, 'setting_value' => $value, 'updated_at' => $now]);
        }
    }

    /** Editable starting points for inspections; existing templates are left alone. */
    public function exampleChecklists(): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (config('Aaib')->exampleChecklists as $name => [$code, $questions]) {
            $category    = $this->db->table('categories')->where('code', $code)->get()->getRow()->id ?? null;
            [$id, $isNew] = $this->firstOrCreate('maintenance_checklist_templates', ['name' => $name], ['category_id' => $category, 'instructions' => 'Example only. Adapt it to the rules of your organisation.', 'is_example' => 1, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($isNew ? $questions : [] as $i => $question) {
                $this->db->table('maintenance_checklist_items')->insert(['template_id' => $id, 'position' => $i + 1, 'question' => $question]);
            }
        }
    }

    /** @return array{0:int,1:bool} id and whether the row was created */
    private function firstOrCreate(string $table, array $key, array $values): array
    {
        $row = $this->db->table($table)->where($key)->get()->getRowArray();
        if ($row) {
            return [(int) $row['id'], false];
        }
        $this->db->table($table)->insert($key + $values);

        return [(int) $this->db->insertID(), true];
    }
}
