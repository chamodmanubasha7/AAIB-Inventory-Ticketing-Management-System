<?php

namespace App\Models;

class LocationModel extends BaseModel
{
    protected $table         = 'locations';
    protected $allowedFields = ['branch_id', 'name', 'description', 'is_active'];

    protected array $sortable = ['name' => 'locations.name', 'branch' => 'b.name'];

    protected string $defaultSort = 'b.name ASC, locations.name ASC';

    public function search(array $f): static
    {
        return $this->select('locations.*, b.name branch_name')->join('branches b', 'b.id = locations.branch_id')
            ->matching($f['q'] ?? '', ['locations.name', 'b.name'])->exact($f, ['active' => 'locations.is_active'])->sorted($f);
    }

    /** "Branch – Location" labels, or plain names for one branch. */
    public function grouped(?int $branchId = null, int|string|null $current = null): array
    {
        $b = $this->builder()->select('locations.id, locations.name, b.name branch')->join('branches b', 'b.id = locations.branch_id')
            ->groupStart()->where('locations.is_active', 1)->orWhere('locations.id', $current ?: 0)->groupEnd();
        if ($branchId) {
            $b->where('branch_id', $branchId);
        }
        $out = [];
        foreach ($b->orderBy('b.name, locations.name')->get()->getResultArray() as $r) {
            $out[$r['id']] = $branchId ? $r['name'] : $r['branch'] . ' – ' . $r['name'];
        }

        return $out;
    }
}
