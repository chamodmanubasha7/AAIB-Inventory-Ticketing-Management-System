<?php

namespace App\Models;

class EquipmentRequestModel extends BaseModel
{
    protected $table         = 'equipment_requests';
    protected $allowedFields = ['review_note']; // written through AllocationService

    protected array $sortable = ['no' => 'equipment_requests.id', 'user' => 'u.full_name', 'needed' => 'equipment_requests.needed_from'];

    protected string $defaultSort = 'equipment_requests.id DESC';

    public function detailed(): static
    {
        return $this->select('equipment_requests.*, u.full_name user_name, u.employee_no, b.name branch_name, c.name category_name, COALESCE(a.asset_code, si.item_code) asset_code, COALESCE(a.name, si.name) asset_name, si.unit, r.full_name reviewer_name, al.id allocation_id, al.allocation_no', false)
            ->join('users u', 'u.id = equipment_requests.user_id')->join('branches b', 'b.id = equipment_requests.branch_id')->join('categories c', 'c.id = equipment_requests.category_id')
            ->join('assets a', 'a.id = equipment_requests.asset_id', 'left')->join('stock_items si', 'si.id = equipment_requests.stock_item_id', 'left')->join('users r', 'r.id = equipment_requests.reviewed_by', 'left')->join('asset_allocations al', 'al.request_id = equipment_requests.id', 'left');
    }

    /** Own requests, or those of the visible branches for people who may view them. */
    public function search(array $f): static
    {
        $this->detailed();
        if (! service('auth')->can('requests.view', 'requests.approve') || ($f['mine'] ?? '') === '1') {
            $this->where('equipment_requests.user_id', service('auth')->id());
        } else {
            $this->scoped('equipment_requests.branch_id');
        }

        return $this->matching($f['q'] ?? '', ['equipment_requests.request_no', 'u.full_name', 'a.name', 'a.asset_code', 'si.name', 'si.item_code', 'c.name'])
            ->state($f['status'] ?? '', 'equipment_requests.status', config('Aaib')->requestUndecided)->exact($f, ['branch_id' => 'equipment_requests.branch_id'])->period($f, 'equipment_requests.created_at')->sorted($f);
    }
}
