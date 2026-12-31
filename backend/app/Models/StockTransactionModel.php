<?php

namespace App\Models;

class StockTransactionModel extends BaseModel
{
    protected $table         = 'stock_transactions';
    protected $allowedFields = ['reason']; // written through StockService
    protected $useTimestamps = false;

    protected array $sortable = ['no' => 'stock_transactions.id', 'item' => 'i.name', 'quantity' => 'stock_transactions.quantity', 'date' => 'stock_transactions.transaction_date'];

    protected string $defaultSort = 'stock_transactions.id DESC';

    public function detailed(): static
    {
        return $this->select('stock_transactions.*, i.name item_name, i.item_code, i.unit, b.name branch_name, u.full_name user_name, r.full_name reviewer_name, t.full_name issued_name, d.name department_name, s.name supplier_name, dl.delivery_no, dl.purchase_id, tr.transfer_no')
            ->join('stock_items i', 'i.id = stock_transactions.stock_item_id')->join('branches b', 'b.id = stock_transactions.branch_id')->join('users u', 'u.id = stock_transactions.created_by')
            ->join('users r', 'r.id = stock_transactions.reviewed_by', 'left')->join('users t', 't.id = stock_transactions.issued_to', 'left')->join('departments d', 'd.id = stock_transactions.department_id', 'left')
            ->join('suppliers s', 's.id = stock_transactions.supplier_id', 'left')->join('deliveries dl', 'dl.id = stock_transactions.delivery_id', 'left')->join('asset_transfers tr', 'tr.id = stock_transactions.transfer_id', 'left');
    }

    public function search(array $f): static
    {
        return $this->detailed()->scoped('stock_transactions.branch_id')
            ->matching($f['q'] ?? '', ['stock_transactions.transaction_no', 'stock_transactions.reference_no', 'stock_transactions.invoice_no', 'stock_transactions.reason', 'i.name', 'i.item_code'])
            ->exact($f, ['type' => 'stock_transactions.type', 'status' => 'stock_transactions.status', 'branch_id' => 'stock_transactions.branch_id', 'item_id' => 'stock_transactions.stock_item_id', 'supplier_id' => 'stock_transactions.supplier_id'])
            ->period($f, 'stock_transactions.transaction_date')->sorted($f);
    }
}
