<?php

namespace App\Models;

class SparePartUsageModel extends BaseModel
{
    protected $table         = 'spare_part_usages';
    protected $allowedFields = ['description']; // written through MaintenanceCostService
    protected $useTimestamps = false;

    protected array $sortable = ['date' => 'spare_part_usages.used_on', 'part' => 'spare_part_usages.part_name', 'quantity' => 'spare_part_usages.quantity'];

    protected string $defaultSort = 'spare_part_usages.id DESC';

    private function detailed(): static
    {
        return $this->select('spare_part_usages.*, maintenance_records.maintenance_no, a.asset_code, a.name asset_name, b.name branch_name, i.item_code, i.unit, t.transaction_no, r.transaction_no return_no, u.full_name')
            ->join('maintenance_records', 'maintenance_records.id = spare_part_usages.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')
            ->join('stock_items i', 'i.id = spare_part_usages.stock_item_id', 'left')->join('stock_transactions t', 't.id = spare_part_usages.stock_transaction_id', 'left')->join('stock_transactions r', 'r.id = spare_part_usages.return_transaction_id', 'left')->join('users u', 'u.id = spare_part_usages.recorded_by');
    }

    public function search(array $f): static
    {
        $this->detailed();
        MaintenanceModel::limit($this);
        match ($f['state'] ?? '') {
            'used'     => $this->where('spare_part_usages.voided_at', null),
            'returned' => $this->where('spare_part_usages.voided_at IS NOT NULL', null, false),
            default    => null,
        };

        return $this->matching($f['q'] ?? '', ['spare_part_usages.part_name', 'i.item_code', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name', 't.transaction_no', 'u.full_name'])
            ->exact($f, ['branch_id' => 'maintenance_records.branch_id'])->period($f, 'spare_part_usages.used_on')->sorted($f);
    }

    public function forMaintenance(int $id): array
    {
        return $this->detailed()->where('spare_part_usages.maintenance_id', $id)->orderBy('spare_part_usages.id')->findAll();
    }

    /** Stock items with the quantity at the branch: id => text. Empty ones are left out. */
    public function available(int $branchId): array
    {
        return array_column($this->db->table('stock_levels l')->select("i.id, CONCAT(i.item_code, ' – ', i.name, ' (', l.quantity, ' ', i.unit, ')') label", false)->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1')
            ->where('l.branch_id', $branchId)->where('l.quantity >', 0)->orderBy('i.name')->get()->getResultArray(), 'label', 'id');
    }
}
