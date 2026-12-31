<?php

namespace App\Models;

class ReturnModel extends BaseModel
{
    protected $table         = 'asset_returns';
    protected $allowedFields = ['inspection_notes']; // written through AllocationService

    protected array $sortable = ['no' => 'asset_returns.id', 'user' => 'u.full_name', 'asset' => 'a.asset_code', 'date' => 'asset_returns.return_date'];

    protected string $defaultSort = 'asset_returns.id DESC';

    public function detailed(): static
    {
        return $this->select('asset_returns.*, al.allocation_no, al.user_id, al.branch_id, al.issued_at, al.condition_out, al.asset_id, a.asset_code, a.name asset_name, u.full_name user_name, b.name branch_name, i.full_name inspector_name')
            ->join('asset_allocations al', 'al.id = asset_returns.allocation_id')->join('assets a', 'a.id = al.asset_id')->join('users u', 'u.id = al.user_id')
            ->join('branches b', 'b.id = al.branch_id')->join('users i', 'i.id = asset_returns.inspected_by', 'left');
    }

    public function search(array $f): static
    {
        $this->detailed();
        if (! service('auth')->can('allocations.view', 'allocations.manage') || ($f['mine'] ?? '') === '1') {
            $this->where('al.user_id', service('auth')->id());
        } else {
            $this->scoped('al.branch_id');
        }

        return $this->matching($f['q'] ?? '', ['asset_returns.return_no', 'al.allocation_no', 'a.asset_code', 'a.name', 'u.full_name'])
            ->state($f['status'] ?? '', 'asset_returns.status', config('Aaib')->returnOpen)->exact($f, ['branch_id' => 'al.branch_id'])->period($f, 'asset_returns.created_at')->sorted($f);
    }
}
