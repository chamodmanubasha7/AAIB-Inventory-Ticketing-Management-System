<?php

namespace App\Controllers\Api;

use App\Models\BaseModel;
use App\Models\BranchModel;

class BranchController extends MasterController
{
    protected string $route    = 'branches';
    protected string $title    = 'Branches';
    protected string $singular = 'Branch';
    protected string $intro    = 'Offices that hold assets, stock and employees.';

    protected function model(): BaseModel
    {
        return model(BranchModel::class);
    }

    protected function columns(): array
    {
        return ['code' => ['Code', 'code'], 'name' => ['Name', 'name'], 'phone' => ['Phone', null], 'address' => ['Address', null]];
    }

    protected function fields(?array $row): array
    {
        return [
            'code'    => ['text', 'Code', 'required|alpha_numeric|max_length[10]|is_unique[branches.code,id,{id}]', ['required' => true, 'maxlength' => 10]],
            'name'    => ['text', 'Name', 'required|max_length[120]|is_unique[branches.name,id,{id}]', ['required' => true]],
            'phone'   => ['text', 'Phone', 'permit_empty|max_length[30]|regex_match[/^[0-9+()\- ]+$/]', []],
            'email'   => ['email', 'E-mail', 'permit_empty|valid_email|max_length[150]', []],
            'address' => ['textarea', 'Address', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
        ];
    }
}
