<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Models\PermissionModel;
use App\Models\RoleModel;

class RoleController extends BaseController
{
    public function index()
    {
        return $this->ok(['roles' => model(RoleModel::class)->overview()]);
    }

    public function create()
    {
        return $this->ok(['role' => null, 'granted' => [], 'modules' => model(PermissionModel::class)->byModule()]);
    }

    public function edit(int $id)
    {
        $role = $this->must(model(RoleModel::class)->find($id));

        return $this->ok(['role' => $role, 'granted' => model(RoleModel::class)->permissionIds($id), 'modules' => model(PermissionModel::class)->byModule()]);
    }

    public function show(int $id)
    {
        return $this->ok(['role' => $this->must(model(RoleModel::class)->find($id)), 'granted' => model(RoleModel::class)->permissionIds($id)]);
    }

    public function store()
    {
        return $this->save(null);
    }

    public function update(int $id)
    {
        return $this->save($this->must(model(RoleModel::class)->find($id)));
    }

    private function save(?array $role)
    {
        $id   = (int) ($role['id'] ?? 0);
        $data = $this->check([
            'name'        => ['Name', "required|max_length[80]|is_unique[roles.name,id,{$id}]"],
            'description' => ['Description', 'permit_empty|max_length[255]'],
        ]);
        $data['is_privileged'] = $this->post('is_privileged') === '1' ? 1 : 0;
        $posted                = array_map('intval', (array) $this->body('permissions'));

        return $this->act(function () use ($role, $id, $data, $posted) {
            if ($role && $role['slug'] === 'super_admin') {
                throw new BusinessException('The Super Admin role always keeps every permission and cannot be changed.');
            }
            $all   = array_column(model(PermissionModel::class)->findAll(), 'slug', 'id');
            $ids   = array_values(array_intersect(array_keys($all), $posted));
            // A role that can manage administrators or roles is privileged by nature.
            if (array_intersect(array_map(static fn ($p) => $all[$p], $ids), ['users.manage_admins', 'roles.manage'])) {
                $data['is_privileged'] = 1;
            }
            $db = db_connect();
            $db->transStart();
            $model = model(RoleModel::class);
            $old   = $role ? $model->permissionIds($id) : [];
            if ($role) {
                $model->update($id, $data);
            } else {
                $id = (int) $model->insert($data + ['slug' => 'custom_' . bin2hex(random_bytes(5))]);
            }
            $model->setPermissions($id, $ids);
            $names = static fn (array $list) => implode(', ', array_map(static fn ($p) => $all[$p] ?? $p, $list));
            service('audit')->log($role ? 'role_updated' : 'role_created', 'roles', $id, $data['name'], ['name' => $role['name'] ?? '', 'permissions' => $names($old)], ['name' => $data['name'], 'permissions' => $names($ids)]);
            $db->transComplete();
        
            return $id;
        }, 'Role saved.', $role ? 'roles' : static fn () => 'roles');
    }

    public function delete(int $id)
    {
        $role = $this->must(model(RoleModel::class)->find($id));

        return $this->act(function () use ($role, $id) {
            if ($role['is_system'] || db_connect()->table('users')->where('role_id', $id)->countAllResults()) {
                throw new BusinessException('Built-in roles and roles in use cannot be deleted.');
            }
            model(RoleModel::class)->delete($id);
            service('audit')->log('role_deleted', 'roles', $id, $role['name'], $role);
        }, 'Role deleted.', 'roles');
    }
}
