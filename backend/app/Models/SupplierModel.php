<?php

namespace App\Models;

class SupplierModel extends BaseModel
{
    protected $table         = 'suppliers';
    protected $allowedFields = ['name', 'contact_person', 'phone', 'email', 'address', 'registration_no', 'description', 'is_active'];

    protected array $sortable = ['name' => 'name'];

    protected string $defaultSort = 'suppliers.name ASC';

    public function search(array $f): static
    {
        return $this->matching($f['q'] ?? '', ['name', 'contact_person', 'phone', 'email', 'registration_no'])->exact($f, ['active' => 'suppliers.is_active'])->sorted($f);
    }
}
