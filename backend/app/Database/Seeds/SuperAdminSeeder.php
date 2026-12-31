<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Creates the first Super Admin. Asks for the details, so that no password is stored in a file.
 * Does nothing when a Super Admin already exists.
 */
class SuperAdminSeeder extends Seeder
{
    public function run()
    {
        $exists = $this->db->table('users u')->join('roles r', 'r.id = u.role_id')->where('r.slug', 'super_admin')->countAllResults();
        if ($exists) {
            CLI::write('A Super Admin already exists. Nothing was changed.', 'yellow');

            return;
        }
        $this->call(InitialSeeder::class);
        service('commands')->run('aaib:create-admin', []);
    }
}
