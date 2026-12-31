<?php

namespace App\Models;

class RoleModel extends BaseModel
{
    protected $table         = 'roles';
    protected $allowedFields = ['slug', 'name', 'description', 'is_system', 'is_privileged'];

    public function overview(): array
    {
        return $this->select('roles.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = roles.id) user_count, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = roles.id) permission_count', false)
            ->orderBy('is_system DESC, id')->findAll();
    }

    public function permissionIds(int $roleId): array
    {
        return array_map('intval', array_column($this->db->table('role_permissions')->where('role_id', $roleId)->get()->getResultArray(), 'permission_id'));
    }

    public function setPermissions(int $roleId, array $permissionIds): void
    {
        $this->db->table('role_permissions')->where('role_id', $roleId)->delete();
        foreach ($permissionIds as $pid) {
            $this->db->table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid]);
        }
    }

    /** Roles the current user may give to somebody. */
    public function assignable(): array
    {
        $b = $this->builder()->select('id, name')->orderBy('id');
        if (! service('auth')->can('users.manage_admins')) {
            $b->where('is_privileged', 0);
        }

        return array_column($b->get()->getResultArray(), 'name', 'id');
    }
}
