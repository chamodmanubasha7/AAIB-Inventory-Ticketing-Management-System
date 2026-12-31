<?php

namespace App\Models;

class TicketCategoryModel extends BaseModel
{
    protected $table         = 'ticket_categories';
    protected $allowedFields = ['name', 'description', 'is_active'];

    protected array $sortable = ['name' => 'name'];

    protected string $defaultSort = 'ticket_categories.name ASC';

    public function search(array $f): static
    {
        return $this->matching($f['q'] ?? '', ['name'])->exact($f, ['active' => 'ticket_categories.is_active'])->sorted($f);
    }
}
