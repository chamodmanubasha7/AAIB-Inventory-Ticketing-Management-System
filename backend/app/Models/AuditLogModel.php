<?php

namespace App\Models;

class AuditLogModel extends BaseModel
{
    protected $table         = 'audit_logs';
    protected $allowedFields = []; // append-only, written through AuditService
    protected $useTimestamps = false;

    protected array $sortable = ['date' => 'audit_logs.id', 'user' => 'u.full_name'];

    protected string $defaultSort = 'audit_logs.id DESC';

    public function search(array $f): static
    {
        return $this->select('audit_logs.*, u.full_name, u.employee_no')->join('users u', 'u.id = audit_logs.user_id', 'left')->scoped('u.branch_id')
            ->matching($f['q'] ?? '', ['audit_logs.description', 'audit_logs.action', 'u.full_name', 'audit_logs.ip_address'])
            ->exact($f, ['module' => 'audit_logs.module', 'action' => 'audit_logs.action', 'record_type' => 'audit_logs.record_type', 'user_id' => 'audit_logs.user_id', 'record_id' => 'audit_logs.record_id'])->period($f, 'audit_logs.created_at')->sorted($f);
    }

    /** People who appear in the log, including those who left */
    public function actors(): array
    {
        $b = $this->db->table('users')->select("id, CONCAT(full_name, ' (', employee_no, ')') label", false)->where('EXISTS (SELECT 1 FROM audit_logs l WHERE l.user_id = users.id)', null, false);
        if (service('auth')->branchScope() !== null) {
            $b->where('branch_id', service('auth')->branchScope());
        }

        return array_column($b->orderBy('full_name')->get()->getResultArray(), 'label', 'id');
    }

    public function valuesOf(string $column): array
    {
        $rows = array_column($this->builder()->distinct()->select($column)->where($column . ' IS NOT NULL')->orderBy($column)->get()->getResultArray(), $column);

        return array_combine($rows, array_map('label', $rows));
    }
}
