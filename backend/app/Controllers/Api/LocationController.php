<?php

namespace App\Controllers\Api;

use App\Models\BaseModel;
use App\Models\BranchModel;
use App\Models\LocationModel;

class LocationController extends MasterController
{
    protected string $route    = 'locations';
    protected string $title    = 'Locations';
    protected string $singular = 'Location';
    protected string $intro    = 'Rooms, floors or stores inside a branch where assets are kept.';

    protected function model(): BaseModel
    {
        return model(LocationModel::class);
    }

    protected function columns(): array
    {
        return ['branch_name' => ['Branch', 'branch'], 'name' => ['Name', 'name'], 'description' => ['Description', null]];
    }

    protected function fields(?array $row): array
    {
        $fields = [
            'name'        => ['text', 'Name', 'required|max_length[120]', ['required' => true, 'placeholder' => 'e.g. Second floor, Store room']],
            'description' => ['textarea', 'Description', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
        ];
        // Moving a location to another branch would silently move its assets, so the branch is fixed.
        if (! $row) {
            $fields = ['branch_id' => ['select', 'Branch', 'required|is_not_unique[branches.id]', ['required' => true, 'options' => model(BranchModel::class)->options()]]] + $fields;
        }

        return $fields;
    }
}
