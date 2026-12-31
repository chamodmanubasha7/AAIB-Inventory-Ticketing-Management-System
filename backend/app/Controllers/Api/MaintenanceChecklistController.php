<?php

namespace App\Controllers\Api;

use App\Models\CategoryModel;
use App\Models\MaintenanceChecklistModel;

/** Checklist templates */
class MaintenanceChecklistController extends BaseController
{
    public function index()
    {
        $f = $this->filters('category_id', 'active');

        return $this->ok(['f' => $f, 'categories' => model(CategoryModel::class)->options()] + $this->paged(model(MaintenanceChecklistModel::class)->search($f)));
    }

    private function template(int $id): array
    {
        return $this->must(model(MaintenanceChecklistModel::class)->find($id));
    }

    public function create()
    {
        return $this->ok(['t' => null, 'items' => [], 'categories' => model(CategoryModel::class)->options()]);
    }

    public function edit(int $id)
    {
        $t = $this->template($id);

        return $this->ok(['t' => $t, 'items' => model(MaintenanceChecklistModel::class)->items($id), 'categories' => model(CategoryModel::class)->options('name', $t['category_id'])]);
    }

    public function store()
    {
        return $this->save(null);
    }

    public function update(int $id)
    {
        $this->template($id);

        return $this->save($id);
    }

    private function save(?int $id)
    {
        $data = $this->check(['name' => ['Name', 'required|max_length[150]'], 'category_id' => ['Asset category', 'permit_empty|is_not_unique[categories.id]'], 'instructions' => ['Instructions', 'permit_empty|max_length[1000]']]);

        return $this->act(fn () => service('inspections')->saveTemplate($id, $data, $this->lines('questions')), 'Checklist saved.', $id ? 'maintenance/checklists' : static fn () => 'maintenance/checklists');
    }

    public function status(int $id)
    {
        $active = (bool) $this->template($id)['is_active'];
        $on     = $this->wanted($active);
        if ($on !== $active) {
            service('inspections')->toggleTemplate($id);
        }

        return $this->ok(null, $on ? 'Checklist activated.' : 'Checklist deactivated. Earlier inspections keep their questions.');
    }
}
