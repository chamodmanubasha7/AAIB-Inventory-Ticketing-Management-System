<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * One test account per role, for development and training only.
 * All accounts use the password shown in docs/INSTALLATION.md.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Aaib@Test2026';

    public const ACCOUNTS = [
        'super_admin' => ['T-001', 'Test Super Admin', 'superadmin@aaib.test', 'HO', 'System Administrator'],
        'admin' => ['T-002', 'Test Admin', 'admin@aaib.test', 'HO', 'Administrative Officer'],
        'inventory_officer' => ['T-003', 'Test Inventory Officer', 'inventory@aaib.test', 'HO', 'Inventory Officer'],
        'branch_manager' => ['T-004', 'Test Branch Manager', 'manager@aaib.test', 'TB1', 'Branch Manager'],
        'staff' => ['T-005', 'Test Employee', 'staff@aaib.test', 'TB1', 'Management Assistant'],
        'technician' => ['T-006', 'Test Technician', 'technician@aaib.test', 'HO', 'IT Technician'],
        'auditor' => ['T-007', 'Test Auditor', 'auditor@aaib.test', 'HO', 'Internal Auditor'],
    ];

    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new \RuntimeException('Test accounts must not be created in production. Use "php spark aaib:create-admin".');
        }
        $this->call(InitialSeeder::class);

        $now   = date('Y-m-d H:i:s');
        $stamp = ['created_at' => $now, 'updated_at' => $now];
        if (! $this->db->table('branches')->where('code', 'TB1')->countAllResults()) {
            $this->db->table('branches')->insert(['code' => 'TB1', 'name' => 'Test Branch'] + $stamp);
        }
        $branches = array_column($this->db->table('branches')->get()->getResultArray(), 'id', 'code');
        $roles    = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'slug');
        $dept     = array_column($this->db->table('departments')->get()->getResultArray(), 'id', 'code');
        $hash     = password_hash(self::PASSWORD, PASSWORD_DEFAULT);

        foreach (self::ACCOUNTS as $role => [$no, $name, $email, $branch, $job]) {
            if ($this->db->table('users')->where('email', $email)->countAllResults()) {
                continue;
            }
            $this->db->table('users')->insert([
                'employee_no' => $no, 'full_name' => $name, 'email' => $email, 'password_hash' => $hash, 'role_id' => $roles[$role],
                'branch_id' => $branches[$branch], 'department_id' => $dept[$role === 'technician' ? 'IT' : 'ADM'], 'job_position' => $job, 'status' => 'active',
            ] + $stamp);
        }
    }
}
