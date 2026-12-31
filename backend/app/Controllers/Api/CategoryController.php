<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BaseModel;
use App\Models\CategoryModel;

class CategoryController extends MasterController
{
    protected string $route    = 'categories';
    protected string $title    = 'Categories';
    protected string $singular = 'Category';
    protected string $intro    = 'Asset categories are tracked one by one; consumables are counted by quantity.';

    protected function model(): BaseModel
    {
        return model(CategoryModel::class);
    }

    protected function columns(): array
    {
        return ['code' => ['Code', 'code'], 'name' => ['Name', 'name'], 'kind' => ['Used for', 'kind'], 'description' => ['Description', null], 'asset_count' => ['Assets', 'assets'], 'created_at' => ['Created', 'created']];
    }

    protected function extraFilters(): array
    {
        return ['kind' => ['Any use', ['asset' => 'Tracked assets', 'consumable' => 'Consumable stock', 'both' => 'Both']]];
    }

    public function show(int $id)
    {
        $c = $this->must(model(CategoryModel::class)->search([])->where('categories.id', $id)->first());

        return $this->ok(['c' => $c, 'counts' => service('inventory')->assetCounts(['category_id' => $id]), 'assets' => can('assets.view') ? model(AssetModel::class)->search(['category_id' => (string) $id])->findAll(10) : []]);
    }

    protected function fields(?array $row): array
    {
        return [
            'code'        => ['text', 'Code', 'required|alpha_numeric|max_length[10]|is_unique[categories.code,id,{id}]', ['required' => true, 'maxlength' => 10, 'hint' => 'Prefix of new asset IDs, e.g. COM. Existing IDs do not change.']],
            'name'        => ['text', 'Name', 'required|max_length[120]|is_unique[categories.name,id,{id}]', ['required' => true]],
            'kind'        => ['select', 'Used for', 'required|in_list[asset,consumable,both]', ['required' => true, 'empty' => false, 'options' => ['asset' => 'Tracked assets', 'consumable' => 'Consumable stock', 'both' => 'Both']]],
            'description' => ['textarea', 'Description', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
        ];
    }
}
