<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\MaintenanceExpenseModel;
use App\Models\MaintenanceModel;

class MaintenanceExpenseController extends BaseController
{
    public function index()
    {
        $f = $this->filters('category', 'status', 'branch_id', 'from', 'to');

        return $this->ok(['f' => $f, 'totals' => model(MaintenanceExpenseModel::class)->totals($f), 'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []] + $this->paged(model(MaintenanceExpenseModel::class)->search($f)));
    }

    private function job(int $id): array
    {
        $m = $this->must(model(MaintenanceModel::class)->find($id));
        $this->must(service('maintenance')->canSeeCosts($m));

        return $m;
    }

    private function input(): array
    {
        return $this->check([
            'category'     => ['Category', 'required|in_list[' . implode(',', array_keys(config('Aaib')->expenseCategories)) . ']'],
            'description'  => ['Description', 'required|max_length[255]'],
            'quantity'     => ['Quantity', 'permit_empty|decimal|greater_than[0]|less_than[1000000]'],
            'unit_cost'    => ['Unit cost', 'required|decimal|greater_than_equal_to[0]|less_than[1000000000]'],
            'expense_date' => ['Date', 'required|valid_date[Y-m-d]'],
        ]);
    }

    public function store(int $id)
    {
        $this->job($id);
        $data = $this->input();

        return $this->act(fn () => service('maintenanceCosts')->saveExpense($id, null, $data, $this->uploads('files')), 'Expense recorded.');
    }

    public function edit(int $id)
    {
        $e = $this->must(model(MaintenanceExpenseModel::class)->find($id));
        $m = $this->job((int) $e['maintenance_id']);
        $this->must(service('maintenanceCosts')->canEditExpense($e, $m));

        return $this->ok(['e' => $e, 'm' => $m]);
    }

    public function update(int $id)
    {
        $e = $this->must(model(MaintenanceExpenseModel::class)->find($id));
        $this->job((int) $e['maintenance_id']);
        $data = $this->input();

        return $this->act(fn () => service('maintenanceCosts')->saveExpense((int) $e['maintenance_id'], $id, $data, $this->uploads('files')), 'Expense saved.', 'maintenance/' . $e['maintenance_id']);
    }

    public function void(int $id)
    {
        $e = $this->must(model(MaintenanceExpenseModel::class)->find($id));
        $this->job((int) $e['maintenance_id']);

        return $this->act(fn () => service('maintenanceCosts')->voidExpense($id, $this->post('reason')), 'Expense cancelled.', 'maintenance/' . $e['maintenance_id']);
    }
}
