<?php

namespace App\Models;

class UserModel extends BaseModel
{
    protected $table         = 'users';
    protected $allowedFields = ['employee_no', 'full_name', 'email', 'phone', 'password_hash', 'role_id', 'branch_id', 'department_id', 'job_position', 'status', 'profile_image', 'must_change_password'];

    protected array $sortable = ['no' => 'users.employee_no', 'name' => 'users.full_name', 'branch' => 'b.name', 'role' => 'r.name', 'login' => 'users.last_login_at', 'created' => 'users.created_at'];

    protected string $defaultSort = 'users.full_name ASC';

    /** The password hash is never part of the result. */
    public function detailed(): static
    {
        return $this->select('users.id, users.employee_no, users.full_name, users.email, users.phone, users.role_id, users.branch_id, users.department_id, users.job_position, users.status, users.profile_image, users.last_login_at, users.created_at, users.updated_at, r.name role_name, r.slug role_slug, r.is_privileged, b.name branch_name, d.name department_name')
            ->join('roles r', 'r.id = users.role_id')->join('branches b', 'b.id = users.branch_id')->join('departments d', 'd.id = users.department_id', 'left');
    }

    public function search(array $f): static
    {
        return $this->detailed()->scoped('users.branch_id')
            ->matching($f['q'] ?? '', ['users.employee_no', 'users.full_name', 'users.email', 'users.phone', 'users.job_position'])
            ->exact($f, ['branch_id' => 'users.branch_id', 'department_id' => 'users.department_id', 'role_id' => 'users.role_id', 'status' => 'users.status'])
            ->sorted($f);
    }

    /** Active employees the current user may choose, labelled "Name (No.)". */
    public function choices(?int $branchId = null): array
    {
        $branchId ??= service('auth')->branchScope();
        $b = $this->builder()->select('users.id, full_name, employee_no, b.name branch')->join('branches b', 'b.id = users.branch_id')->where('users.status', 'active');
        if ($branchId !== null) {
            $b->where('users.branch_id', $branchId);
        }
        $out = [];
        foreach ($b->orderBy('full_name')->get()->getResultArray() as $u) {
            $out[$u['id']] = "{$u['full_name']} ({$u['employee_no']}) – {$u['branch']}";
        }

        return $out;
    }

    /** Everybody the current user may see, including former employees, because reports look back. */
    public function everybody(): array
    {
        $this->builder()->resetQuery();

        return array_column($this->select("users.id, CONCAT(users.full_name, ' (', users.employee_no, ')') label", false)->scoped('users.branch_id')->orderBy('users.full_name')->findAll(), 'label', 'id');
    }

    /** Active users holding a permission such as tickets.work. */
    public function withPermission(string $permission): array
    {
        $ids = service('notifier')->holders($permission);

        return $ids ? array_column($this->builder()->select("id, CONCAT(full_name, ' (', employee_no, ')') label", false)->whereIn('id', $ids)->orderBy('full_name')->get()->getResultArray(), 'label', 'id') : [];
    }
}
