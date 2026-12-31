<?php

namespace App\Models;

class DepartmentModel extends BaseModel
{
    protected $table         = 'departments';
    protected $allowedFields = ['code', 'name', 'description', 'is_active'];

    protected array $sortable = ['code' => 'code', 'name' => 'name'];

    protected string $defaultSort = 'departments.name ASC';

    public function search(array $f): static
    {
        return $this->matching($f['q'] ?? '', ['code', 'name'])->exact($f, ['active' => 'departments.is_active'])->sorted($f);
    }
}
