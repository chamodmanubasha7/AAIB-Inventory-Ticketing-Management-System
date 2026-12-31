<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 07. Branch managers review transfers that leave their branch and confirm those that arrive.
 * The index answers "was this ticket reopened?" without reading the history of every ticket.
 */
class IntegrateBranches extends Migration
{
    private const PERMISSION = ['slug' => 'transfers.branch', 'name' => 'Review outgoing and confirm incoming transfers of the own branch', 'module' => 'Allocation'];

    public function up()
    {
        $this->db->query('ALTER TABLE ticket_history ADD KEY idx_th_status (event, to_status, ticket_id, created_at)');

        // New installations get the permission from InitialSeeder.
        if ($this->db->table('permissions')->countAllResults()) {
            $this->db->table('permissions')->ignore(true)->insert(self::PERMISSION);
            $this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'transfers.branch' WHERE r.slug IN ('super_admin','branch_manager')");
        }
    }

    public function down()
    {
        $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'transfers.branch'");
        $this->db->table('permissions')->where('slug', 'transfers.branch')->delete();
        $this->db->query('ALTER TABLE ticket_history DROP KEY idx_th_status');
    }
}
