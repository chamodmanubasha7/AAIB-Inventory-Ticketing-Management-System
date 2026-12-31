<?php

namespace App\Models;

class BranchModel extends BaseModel
{
    protected $table         = 'branches';
    protected $allowedFields = ['code', 'name', 'address', 'phone', 'email', 'is_active'];

    protected array $sortable = ['code' => 'code', 'name' => 'name'];

    protected string $defaultSort = 'branches.name ASC';

    public function search(array $f): static
    {
        return $this->matching($f['q'] ?? '', ['code', 'name', 'address'])->exact($f, ['active' => 'branches.is_active'])->sorted($f);
    }
}
