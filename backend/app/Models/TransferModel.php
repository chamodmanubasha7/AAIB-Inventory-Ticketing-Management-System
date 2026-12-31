<?php

namespace App\Models;

class TransferModel extends BaseModel
{
    protected $table         = 'asset_transfers';
    protected $allowedFields = ['decision_note']; // written through TransferService

    protected array $sortable = ['no' => 'asset_transfers.id', 'asset' => 'asset_name', 'date' => 'asset_transfers.created_at'];

    protected string $defaultSort = 'asset_transfers.id DESC';

    /** A branch sees what leaves it and what arrives. */
    public function search(array $f): static
    {
        $this->select('asset_transfers.*, COALESCE(a.asset_code, si.item_code) asset_code, COALESCE(a.name, si.name) asset_name, si.unit, v.full_name reviewer_name, g.full_name dispatcher_name, bf.name from_name, bt.name to_name, d.name department_name, u.full_name requester_name, p.full_name approver_name, r.full_name receiver_name', false)
            ->join('assets a', 'a.id = asset_transfers.asset_id', 'left')->join('stock_items si', 'si.id = asset_transfers.stock_item_id', 'left')
            ->join('users v', 'v.id = asset_transfers.reviewed_by', 'left')->join('users g', 'g.id = asset_transfers.dispatched_by', 'left')->join('branches bf', 'bf.id = asset_transfers.from_branch_id')->join('branches bt', 'bt.id = asset_transfers.to_branch_id')
            ->join('departments d', 'd.id = asset_transfers.to_department_id', 'left')->join('users u', 'u.id = asset_transfers.requested_by')
            ->join('users p', 'p.id = asset_transfers.approved_by', 'left')->join('users r', 'r.id = asset_transfers.received_by', 'left');
        if (in_array($f['view'] ?? '', ['current', 'history'], true)) {
            $f['view'] === 'current' ? $this->whereIn('asset_transfers.status', config('Aaib')->transferOpen) : $this->whereNotIn('asset_transfers.status', config('Aaib')->transferOpen);
        }
        $branch = service('auth')->branchScope();
        foreach (array_filter([$branch, $f['branch_id'] ?? ''], static fn ($b) => $b !== null && $b !== '') as $b) {
            $this->groupStart()->where('from_branch_id', $b)->orWhere('to_branch_id', $b)->groupEnd();
        }

        return $this->matching($f['q'] ?? '', ['asset_transfers.transfer_no', 'a.asset_code', 'a.name', 'si.item_code', 'si.name'])->state($f['status'] ?? '', 'asset_transfers.status', config('Aaib')->transferOpen)->period($f, 'asset_transfers.created_at')->sorted($f);
    }
}
