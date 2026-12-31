<?php

namespace App\Models;

class CategoryModel extends BaseModel
{
    protected $table         = 'categories';
    protected $allowedFields = ['code', 'name', 'kind', 'description', 'is_active'];

    protected array $sortable = ['code' => 'code', 'name' => 'name', 'kind' => 'kind', 'assets' => 'asset_count', 'created' => 'categories.created_at'];

    protected string $defaultSort = 'categories.name ASC';

    public function search(array $f): static
    {
        return $this->select('categories.*, (SELECT COUNT(*) FROM assets a WHERE a.category_id = categories.id) asset_count, (SELECT COUNT(*) FROM stock_items i WHERE i.category_id = categories.id) item_count', false)
            ->matching($f['q'] ?? '', ['code', 'name', 'description'])->exact($f, ['active' => 'categories.is_active', 'kind' => 'categories.kind'])->sorted($f);
    }

    /** Categories usable for "asset" or "consumable" records. */
    public function optionsFor(string $kind, int|string|null $current = null): array
    {
        $rows = $this->builder()->select('id, name')->groupStart()->groupStart()->where('is_active', 1)->whereIn('kind', [$kind, 'both'])->groupEnd()
            ->orWhere('id', $current ?: 0)->groupEnd()->orderBy('name')->get()->getResultArray();

        return array_column($rows, 'name', 'id');
    }
}
