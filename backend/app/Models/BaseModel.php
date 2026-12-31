<?php

namespace App\Models;

use CodeIgniter\Model;

/** Common search helpers. search() prepares a list query; callers then paginate() or findAll(). */
abstract class BaseModel extends Model
{
    protected $returnType    = 'array';
    protected $useTimestamps = true;

    /** Sort key in the URL => column. Only these can be used for sorting. */
    protected array $sortable = [];

    protected string $defaultSort = 'id DESC';

    protected function matching(string $term, array $columns): static
    {
        if ($term !== '') {
            $this->groupStart();
            foreach ($columns as $c) {
                $this->orLike($c, $term);
            }
            $this->groupEnd();
        }

        return $this;
    }

    /** Adds "column = value" for every filter that is filled. */
    protected function exact(array $filters, array $map): static
    {
        foreach ($map as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $this->where($column, $filters[$key]);
            }
        }

        return $this;
    }

    /** Status filter that also understands "open", a group of statuses. */
    protected function state(string $value, string $column, array $open): static
    {
        return match ($value) {
            ''      => $this,
            'open'  => $this->whereIn($column, $open),
            default => $this->where($column, $value),
        };
    }

    protected function period(array $filters, string $column): static
    {
        if (is_date($filters['from'] ?? '')) {
            $this->where($column . ' >=', $filters['from'] . ' 00:00:00');
        }
        if (is_date($filters['to'] ?? '')) {
            $this->where($column . ' <=', $filters['to'] . ' 23:59:59');
        }

        return $this;
    }

    /** Limits rows to the user's own branch unless they may see all of them. */
    protected function scoped(string $column): static
    {
        $branch = service('auth')->branchScope();

        return $branch === null ? $this : $this->where($column, $branch);
    }

    protected function sorted(array $filters): static
    {
        $column = $this->sortable[$filters['sort'] ?? ''] ?? null;

        return $column
            ? $this->orderBy($column, ($filters['dir'] ?? '') === 'desc' ? 'DESC' : 'ASC')
            : $this->orderBy($this->defaultSort);
    }

    /** id => label list for select boxes. Keeps the current value even when it was deactivated. */
    public function options(string $label = 'name', int|string|null $current = null): array
    {
        $b = $this->builder()->select("id, {$label} AS label", false);
        if (in_array('is_active', $this->allowedFields, true)) {
            $b->groupStart()->where('is_active', 1)->orWhere('id', $current ?: 0)->groupEnd();
        }

        return array_column($b->orderBy('label')->get()->getResultArray(), 'label', 'id');
    }
}
