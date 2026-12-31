<?php

namespace App\Controllers\Api;

use App\Models\BaseModel;
use App\Models\TicketCategoryModel;

class TicketCategoryController extends MasterController
{
    protected string $route    = 'ticket-categories';
    protected string $title    = 'Ticket categories';
    protected string $singular = 'Ticket category';
    protected string $intro    = 'Employees choose one of these when they create a ticket.';

    protected function model(): BaseModel
    {
        return model(TicketCategoryModel::class);
    }

    protected function columns(): array
    {
        return ['name' => ['Name', 'name'], 'description' => ['Description', null]];
    }

    protected function fields(?array $row): array
    {
        return [
            'name'        => ['text', 'Name', 'required|max_length[120]|is_unique[ticket_categories.name,id,{id}]', ['required' => true]],
            'description' => ['textarea', 'Description', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
        ];
    }
}
