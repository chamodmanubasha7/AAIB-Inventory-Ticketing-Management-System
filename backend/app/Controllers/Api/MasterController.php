<?php

namespace App\Controllers\Api;

use App\Models\BaseModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * List, create, edit, activate and delete for simple reference tables.
 * Subclasses only describe their fields; routes protect them with a permission.
 */
abstract class MasterController extends BaseController
{
    protected string $route;
    protected string $title;
    protected string $singular;
    protected string $intro = '';

    abstract protected function model(): BaseModel;

    /** @return array<string,array> name => [type, label, rules, field() options]; {id} in rules is the record being edited */
    abstract protected function fields(?array $row): array;

    /** @return array<string,array{0:string,1:?string}> column => [heading, sort key] */
    abstract protected function columns(): array;

    /** @return array<string,array{0:string,1:array}> further select filters of the list */
    protected function extraFilters(): array
    {
        return [];
    }

    private function meta(): array
    {
        return ['route' => $this->route, 'title' => $this->title, 'singular' => $this->singular, 'intro' => $this->intro];
    }

    public function index()
    {
        $f = $this->filters('active', ...array_keys($this->extraFilters()));

        return $this->ok($this->meta() + ['f' => $f, 'columns' => $this->columns(), 'extraFilters' => $this->extraFilters()] + $this->paged($this->model()->search($f)));
    }

    public function show(int $id)
    {
        return $this->ok($this->must($this->model()->find($id)));
    }

    public function create()
    {
        return $this->ok($this->meta() + ['row' => null, 'fields' => $this->inputs(null)]);
    }

    public function edit(int $id)
    {
        $row = $this->must($this->model()->find($id));

        return $this->ok($this->meta() + ['row' => $row, 'fields' => $this->inputs($row)]);
    }

    public function store()
    {
        $data = $this->input(null);

        return $this->act(function () use ($data) {
            $id = (int) $this->model()->insert($data + ['is_active' => 1]);
            service('audit')->log('created', $this->route, $id, $data['name'], null, $data);

            return $id;
        }, "{$this->singular} added.", fn () => $this->route);
    }

    public function update(int $id)
    {
        $row  = $this->must($this->model()->find($id));
        $data = $this->input($row);

        return $this->act(function () use ($id, $row, $data) {
            $this->model()->update($id, $data);
            service('audit')->log('updated', $this->route, $id, $data['name'], $row, $data);
        }, "{$this->singular} saved.", $this->route);
    }

    public function status(int $id)
    {
        $row = $this->must($this->model()->find($id));
        $on  = (int) $this->wanted((bool) $row['is_active']);
        $this->model()->update($id, ['is_active' => $on]);
        service('audit')->log($on ? 'activated' : 'deactivated', $this->route, $id, $row['name'], ['is_active' => $row['is_active']], ['is_active' => $on]);

        return $this->ok(null, "{$this->singular} " . ($on ? 'activated.' : 'deactivated.'));
    }

    /** Only unused records can be deleted; the foreign keys protect everything with history. */
    public function delete(int $id)
    {
        $row = $this->must($this->model()->find($id));
        try {
            $this->model()->delete($id);
        } catch (DatabaseException) {
            $this->fail("“{$row['name']}” is in use and cannot be deleted. Deactivate it instead.");
        }
        service('audit')->log('deleted', $this->route, $id, $row['name'], $row);

        return $this->ok(null, "{$this->singular} deleted.");
    }

    /** The fields for the form: what to show, without the validation rules. */
    private function inputs(?array $row): array
    {
        $out = [];
        foreach ($this->fields($row) as $name => [$type, $label, , $options]) {
            $out[] = ['name' => $name, 'type' => $type, 'label' => $label, 'options' => $options];
        }

        return $out;
    }

    private function input(?array $row): array
    {
        $rules = [];
        foreach ($this->fields($row) as $name => [, $label, $rule]) {
            $rules[$name] = [$label, str_replace('{id}', (string) ($row['id'] ?? 0), $rule)];
        }

        return $this->check($rules);
    }
}
