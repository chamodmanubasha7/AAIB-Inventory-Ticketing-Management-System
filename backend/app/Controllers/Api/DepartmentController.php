<?php

namespace App\Controllers\Api;

use App\Models\BaseModel;
use App\Models\DepartmentModel;

class DepartmentController extends MasterController
{
    protected string $route    = 'departments';
    protected string $title    = 'Departments';
    protected string $singular = 'Department';
    protected string $intro    = 'Departments are shared by all branches.';

    protected function model(): BaseModel
    {
        return model(DepartmentModel::class);
    }

    protected function columns(): array
    {
        return ['code' => ['Code', 'code'], 'name' => ['Name', 'name'], 'description' => ['Description', null]];
    }

    protected function fields(?array $row): array
    {
        return [
            'code'        => ['text', 'Code', 'required|alpha_numeric|max_length[10]|is_unique[departments.code,id,{id}]', ['required' => true, 'maxlength' => 10]],
            'name'        => ['text', 'Name', 'required|max_length[120]|is_unique[departments.name,id,{id}]', ['required' => true]],
            'description' => ['textarea', 'Description', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
        ];
    }
}
