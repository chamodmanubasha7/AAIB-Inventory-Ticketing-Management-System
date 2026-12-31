<?php

namespace App\Models;

class PurchaseModel extends BaseModel
{
    protected $table         = 'purchases';
    protected $allowedFields = ['notes']; // written through StockService

    protected array $sortable = ['no' => 'purchases.id', 'supplier' => 's.name', 'date' => 'purchases.order_date'];

    protected string $defaultSort = 'purchases.id DESC';

    public function search(array $f): static
    {
        return $this->select('purchases.*, s.name supplier_name, b.name branch_name, u.full_name user_name, (SELECT SUM(pi.quantity * pi.unit_cost) FROM purchase_items pi WHERE pi.purchase_id = purchases.id) total', false)
            ->join('suppliers s', 's.id = purchases.supplier_id')->join('branches b', 'b.id = purchases.branch_id')->join('users u', 'u.id = purchases.created_by')
            ->scoped('purchases.branch_id')->matching($f['q'] ?? '', ['purchases.purchase_no', 'purchases.reference_no', 's.name'])
            ->exact($f, ['status' => 'purchases.status', 'branch_id' => 'purchases.branch_id', 'supplier_id' => 'purchases.supplier_id'])->period($f, 'purchases.order_date')->sorted($f);
    }

    public function lines(int $id): array
    {
        return $this->db->table('purchase_items pi')->select('pi.*, i.name, i.item_code, i.unit')->join('stock_items i', 'i.id = pi.stock_item_id')->where('purchase_id', $id)->orderBy('i.name')->get()->getResultArray();
    }

    public function deliveries(int $id): array
    {
        return $this->db->table('deliveries d')->select('d.*, u.full_name, (SELECT SUM(quantity) FROM stock_transactions t WHERE t.delivery_id = d.id) units', false)->join('users u', 'u.id = d.received_by')->where('purchase_id', $id)->orderBy('d.id')->get()->getResultArray();
    }
}
