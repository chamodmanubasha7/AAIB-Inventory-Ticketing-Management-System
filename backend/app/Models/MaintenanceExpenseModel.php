<?php

namespace App\Models;

class MaintenanceExpenseModel extends BaseModel
{
    protected $table         = 'maintenance_expenses';
    protected $allowedFields = ['description']; // written through MaintenanceCostService

    protected array $sortable = ['date' => 'maintenance_expenses.expense_date', 'total' => 'maintenance_expenses.total'];

    protected string $defaultSort = 'maintenance_expenses.id DESC';

    private function detailed(): static
    {
        return $this->select('maintenance_expenses.*, maintenance_records.maintenance_no, a.asset_code, a.name asset_name, b.name branch_name, u.full_name, (SELECT MAX(f.id) FROM maintenance_attachments f WHERE f.expense_id = maintenance_expenses.id) file_id', false)
            ->join('maintenance_records', 'maintenance_records.id = maintenance_expenses.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('users u', 'u.id = maintenance_expenses.recorded_by');
    }

    public function search(array $f): static
    {
        $this->detailed()->scoped('maintenance_records.branch_id');

        return $this->matching($f['q'] ?? '', ['maintenance_expenses.description', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name', 'u.full_name'])
            ->exact($f, ['category' => 'maintenance_expenses.category', 'status' => 'maintenance_expenses.status', 'branch_id' => 'maintenance_records.branch_id'])->period($f, 'maintenance_expenses.expense_date')->sorted($f);
    }

    public function forMaintenance(int $id): array
    {
        return $this->detailed()->where('maintenance_expenses.maintenance_id', $id)->orderBy('maintenance_expenses.id')->findAll();
    }

    /** Amounts by category for the filters of the list, stock parts included: category => total. */
    public function totals(array $f): array
    {
        $b = $this->db->table('maintenance_records m')->select('x.category, SUM(x.amount) n', false)->join(MaintenanceModel::COST_LINES . ' x', 'x.maintenance_id = m.id', '', false)->groupBy('x.category');
        $branch = service('auth')->branchScope() ?? ($f['branch_id'] ?? '');
        if ($branch !== '') {
            $b->where('m.branch_id', $branch);
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if (is_date($f[$k] ?? '')) {
                $b->where("x.cost_date {$op}", $f[$k]);
            }
        }

        return array_map('floatval', array_column($b->get()->getResultArray(), 'n', 'category'));
    }
}
