<?php

namespace App\Models;

class StockItemModel extends BaseModel
{
    protected $table         = 'stock_items';
    protected $allowedFields = ['name', 'is_active']; // written through StockService

    protected array $sortable = ['code' => 'stock_items.item_code', 'name' => 'stock_items.name', 'category' => 'c.name', 'quantity' => 'quantity'];

    protected string $defaultSort = 'stock_items.name ASC';

    /** One line per item, or per item and branch when a branch is chosen. */
    public function search(array $f): static
    {
        $branch = service('auth')->branchScope() ?? (ctype_digit($f['branch_id'] ?? '') ? (int) $f['branch_id'] : null);
        $on     = 'l.stock_item_id = stock_items.id' . ($branch === null ? '' : ' AND l.branch_id = ' . (int) $branch);
        $this->select('stock_items.*, c.name category_name, COALESCE(SUM(l.quantity), 0) quantity, COALESCE(SUM(l.min_quantity), 0) min_quantity, COALESCE(SUM(l.quantity <= l.min_quantity), 0) low_count', false)
            ->join('categories c', 'c.id = stock_items.category_id')->join('stock_levels l', $on, 'left')->groupBy('stock_items.id, c.name')
            ->matching($f['q'] ?? '', ['stock_items.item_code', 'stock_items.name'])->exact($f, ['category_id' => 'stock_items.category_id']);
        $this->where('stock_items.is_active', ($f['active'] ?? '') === '0' ? 0 : 1);
        match ($f['level'] ?? '') {
            'low'       => $this->having('low_count >', 0),
            'out'       => $this->having('quantity', 0),
            'available' => $this->having('quantity >', 0),
            default     => null,
        };

        return $this->sorted($f);
    }

    public function levels(int $itemId): array
    {
        $b      = $this->db->table('stock_levels l')->select('l.*, b.name branch_name')->join('branches b', 'b.id = l.branch_id')->where('stock_item_id', $itemId);
        $branch = service('auth')->branchScope();
        if ($branch !== null) {
            $b->where('l.branch_id', $branch);
        }

        return $b->orderBy('b.name')->get()->getResultArray();
    }

    /** Items an employee of a branch can request because some are in stock there. */
    public function availableAt(int $branchId, string $term = '', string $categoryId = ''): array
    {
        $this->select('stock_items.id, stock_items.item_code, stock_items.name, stock_items.unit, stock_items.description, c.name category_name, l.quantity')->join('categories c', 'c.id = stock_items.category_id')
            ->join('stock_levels l', 'l.stock_item_id = stock_items.id')->where(['l.branch_id' => $branchId, 'l.quantity >' => 0, 'stock_items.is_active' => 1])
            ->matching($term, ['stock_items.item_code', 'stock_items.name'])->exact(['c' => $categoryId], ['c' => 'stock_items.category_id']);

        return $this->orderBy('stock_items.name')->findAll(200);
    }

    /** One line per item and branch at or below the minimum, as a paged list. */
    public function lowLevels(array $f): static
    {
        $this->select('stock_items.id, stock_items.item_code, stock_items.name, stock_items.unit, c.name category_name, b.name branch_name, l.branch_id, l.quantity, l.min_quantity, s.name supplier_name, CAST(l.min_quantity AS SIGNED) - l.quantity shortage', false)
            ->join('stock_levels l', 'l.stock_item_id = stock_items.id')->join('branches b', 'b.id = l.branch_id')->join('categories c', 'c.id = stock_items.category_id')->join('suppliers s', 's.id = stock_items.supplier_id', 'left')
            ->where('stock_items.is_active', 1)->where('l.quantity <= l.min_quantity', null, false)->scoped('l.branch_id')
            ->matching($f['q'] ?? '', ['stock_items.item_code', 'stock_items.name'])->exact($f, ['category_id' => 'stock_items.category_id', 'branch_id' => 'l.branch_id']);

        return $this->orderBy('shortage', 'DESC')->orderBy('stock_items.name');
    }

    /** Item and branch pairs at or below their minimum. */
    public function low(int $limit = 10): array
    {
        $b = $this->db->table('stock_levels l')->select('l.*, i.name, i.item_code, i.unit, b.name branch_name')->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1')
            ->join('branches b', 'b.id = l.branch_id')->where('l.quantity <= l.min_quantity', null, false);
        $branch = service('auth')->branchScope();
        if ($branch !== null) {
            $b->where('l.branch_id', $branch);
        }

        return $b->orderBy('l.quantity - CAST(l.min_quantity AS SIGNED)', '', false)->limit($limit)->get()->getResultArray();
    }

    public function choices(): array
    {
        return array_column($this->builder()->select("id, CONCAT(item_code, ' – ', name, ' (', unit, ')') label", false)->where('is_active', 1)->orderBy('name')->get()->getResultArray(), 'label', 'id');
    }
}
