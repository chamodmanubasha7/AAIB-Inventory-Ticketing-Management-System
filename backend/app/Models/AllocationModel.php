<?php

namespace App\Models;

class AllocationModel extends BaseModel
{
    protected $table         = 'asset_allocations';
    protected $allowedFields = ['notes']; // written through AllocationService
    protected $useTimestamps = false;

    protected array $sortable = ['no' => 'asset_allocations.id', 'user' => 'u.full_name', 'asset' => 'asset_name', 'issued' => 'asset_allocations.issued_at', 'due' => 'asset_allocations.expected_return'];

    protected string $defaultSort = 'asset_allocations.id DESC';

    public function detailed(): static
    {
        return $this->select('asset_allocations.*, COALESCE(a.asset_code, si.item_code) asset_code, COALESCE(a.name, si.name) asset_name, a.status asset_status, si.unit, t.transaction_no, u.full_name user_name, u.employee_no, b.name branch_name, i.full_name issuer_name, r.request_no, COALESCE(ad.name, d.name) department_name, ad.name for_department', false)
            ->join('assets a', 'a.id = asset_allocations.asset_id', 'left')->join('stock_items si', 'si.id = asset_allocations.stock_item_id', 'left')
            ->join('stock_transactions t', 't.id = asset_allocations.stock_transaction_id', 'left')->join('departments ad', 'ad.id = asset_allocations.department_id', 'left')->join('users u', 'u.id = asset_allocations.user_id')->join('branches b', 'b.id = asset_allocations.branch_id')
            ->join('users i', 'i.id = asset_allocations.issued_by')->join('equipment_requests r', 'r.id = asset_allocations.request_id', 'left')->join('departments d', 'd.id = u.department_id', 'left');
    }

    public function search(array $f): static
    {
        $this->detailed();
        if (! service('auth')->can('allocations.view', 'allocations.manage') || ($f['mine'] ?? '') === '1') {
            $this->where('asset_allocations.user_id', service('auth')->id());
        } else {
            $this->scoped('asset_allocations.branch_id');
        }
        // Current = still in somebody's hands; history = returned equipment and issued consumables
        if (in_array($f['view'] ?? '', ['current', 'history'], true)) {
            $this->where('asset_allocations.status ' . ($f['view'] === 'current' ? '=' : '!='), 'active');
        }
        $status = $f['status'] ?? '';
        if ($status === 'overdue') {
            $this->where('asset_allocations.status', 'active')->where('asset_allocations.expected_return <', date('Y-m-d'));
        } elseif ($status !== '') {
            $this->where('asset_allocations.status', $status);
        }

        return $this->matching($f['q'] ?? '', ['asset_allocations.allocation_no', 'a.asset_code', 'a.name', 'si.item_code', 'si.name', 'u.full_name', 'u.employee_no', 'ad.name'])
            ->exact($f, ['branch_id' => 'asset_allocations.branch_id', 'user_id' => 'asset_allocations.user_id'])->period($f, 'asset_allocations.issued_at')->sorted($f);
    }
}
