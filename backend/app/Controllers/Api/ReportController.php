<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\DepartmentModel;
use App\Models\TicketCategoryModel;
use App\Models\UserModel;
use App\Services\ExportService;

class ReportController extends BaseController
{
    public function index()
    {
        $groups = [];
        foreach ($this->must(service('reports')->available()) as $name => $reports) {
            $groups[] = ['name' => $name, 'reports' => array_map(static fn ($key, $r) => ['key' => $key, 'title' => $r['title'], 'about' => $r['about']], array_keys($reports), $reports)];
        }

        return $this->ok(['groups' => $groups]);
    }

    private function input(): array
    {
        return $this->filters('from', 'to', 'branch_id', 'category_id', 'status', 'priority', 'technician_id', 'asset_id', 'type', 'department_id', 'employee_id');
    }

    public function show(string $key)
    {
        $report = $this->must(service('reports')->get($key));
        $f      = $this->input();
        $per    = max(5, min(100, (int) setting('items_per_page')));
        $page   = max(1, (int) $this->request->getGet('page'));

        [$rows, $total, $sums] = service('reports')->run($report, $f, $per, ($page - 1) * $per);

        return $this->ok($this->forPage([
            'report' => $report, 'f' => $f, 'rows' => $rows, 'total' => $total, 'sums' => $sums, 'pager' => ['page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'perPage' => $per, 'total' => $total],
            'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [],
            'technicians' => isset($report['technician']) ? model(UserModel::class)->withPermission($report['technicians'] ?? 'tickets.work') : [],
            'departments' => isset($report['department']) ? model(DepartmentModel::class)->options() : [],
            'employees' => isset($report['employee']) ? model(UserModel::class)->everybody() : [],
            'assets' => isset($report['asset']) ? model(AssetModel::class)->choices() : [],
            'categories' => isset($report['ticketCategory']) ? model(TicketCategoryModel::class)->options() : model(CategoryModel::class)->options(),
        ]));
    }

    /** The columns as a list, and nothing about how the figures are read from the database. */
    private function forPage(array $data): array
    {
        $r      = $data['report'];
        $public = array_intersect_key($r, array_flip(['key', 'title', 'about', 'dateLabel', 'statusLabel', 'statusNames', 'statuses', 'types', 'employeeLabel']));
        foreach (['date', 'periodInQuery', 'branch', 'branchInQuery', 'category', 'status', 'priority', 'type', 'search'] as $part) {
            $public['has'][$part] = isset($r[$part]);
        }
        $public['columns'] = array_map(static fn ($k, $c) => ['key' => $k, 'heading' => $c[0], 'format' => $c[1]], array_keys($r['columns']), $r['columns']);

        return ['report' => $public] + $data;
    }

    public function export(string $key, string $type)
    {
        $report = $this->must(service('reports')->get($key));
        $f      = $this->input();

        $text   = $this->criteria($report, $f);
        $name   = $key . '-' . date('Ymd-His');
        if ($type === 'csv') {
            $rows = service('reports')->cursor($report, $f, ExportService::LIMITS['csv']);
            service('export')->record($key, $report['title'], $type, $text, $rows->getNumRows());

            return service('export')->csv($report['columns'], $rows, $name);
        }
        [$rows, $total, $sums] = service('reports')->run($report, $f, service('export')->limit($type, count($report['columns'])));
        service('export')->record($key, $report['title'], $type, $text, count($rows));
        $data = ['report' => $report, 'rows' => $rows, 'total' => $total, 'sums' => $sums, 'criteria' => $text, 'truncated' => $total > count($rows)];

        return match ($type) {
            'print' => $this->ok($this->forPage($data)),
            'pdf'   => service('export')->pdf($data, $name),
            'excel' => service('export')->excel($data, $name),
        };
    }

    /** Human-readable list of the filters in use, printed on every export. */
    private function criteria(array $report, array $f): string
    {
        $out = [];
        if (is_date($f['from']) || is_date($f['to'])) {
            $out[] = ($report['dateLabel'] ?? 'Date') . ' ' . (is_date($f['from']) ? 'from ' . fmt_date($f['from']) : '') . (is_date($f['to']) ? ' to ' . fmt_date($f['to']) : '');
        }
        $scope  = service('auth')->branchScope();
        $branch = $scope ?? (int) $f['branch_id'];
        if ($branch) {
            $out[] = 'Branch: ' . (model(BranchModel::class)->find($branch)['name'] ?? '–');
        }
        if ($f['category_id'] !== '' && isset($report['category'])) {
            $model = isset($report['ticketCategory']) ? model(TicketCategoryModel::class) : model(CategoryModel::class);
            $out[] = 'Category: ' . ($model->find((int) $f['category_id'])['name'] ?? '–');
        }
        if ($f['status'] !== '' && isset($report['status'])) {
            $out[] = ($report['statusLabel'] ?? 'Status') . ': ' . ($report['statusNames'][$f['status']] ?? label($f['status']));
        }
        if ($f['priority'] !== '' && isset($report['priority'])) {
            $out[] = 'Priority: ' . label($f['priority']);
        }
        if ($f['technician_id'] !== '' && isset($report['technician'])) {
            $out[] = 'Technician: ' . (model(UserModel::class)->find((int) $f['technician_id'])['full_name'] ?? '–');
        }
        if ($f['department_id'] !== '' && isset($report['department'])) {
            $out[] = 'Department: ' . (model(DepartmentModel::class)->find((int) $f['department_id'])['name'] ?? '–');
        }
        if ($f['employee_id'] !== '' && isset($report['employee'])) {
            $out[] = ($report['employeeLabel'] ?? 'Employee') . ': ' . (model(UserModel::class)->everybody()[$f['employee_id']] ?? '–');
        }
        if ($f['asset_id'] !== '' && isset($report['asset'])) {
            $out[] = 'Asset: ' . (model(AssetModel::class)->find((int) $f['asset_id'])['asset_code'] ?? '–');
        }
        if ($f['type'] !== '' && isset($report['type'])) {
            $out[] = 'Type: ' . label($f['type']);
        }
        if ($f['q'] !== '' && isset($report['search'])) {
            $out[] = 'Search: ' . $f['q'];
        }

        if (isset($report['columns'][$f['sort']])) {
            $out[] = 'Sorted by ' . $report['columns'][$f['sort']][0] . ($f['dir'] === 'desc' ? ', descending' : '');
        }

        return $out ? implode(' · ', $out) : 'No filters';
    }
}
