<?php

namespace App\Models;

class AssetModel extends BaseModel
{
    protected $table         = 'assets';
    protected $allowedFields = ['name']; // written through AssetService

    protected array $sortable = ['code' => 'assets.asset_code', 'name' => 'assets.name', 'category' => 'c.name', 'branch' => 'b.name', 'status' => 'assets.status', 'cost' => 'assets.purchase_cost', 'purchased' => 'assets.purchase_date', 'warranty' => 'assets.warranty_expiry', 'created' => 'assets.id'];

    protected string $defaultSort = 'assets.id DESC';

    public function detailed(): static
    {
        return $this->select('assets.*, c.name category_name, b.name branch_name, d.name department_name, l.name location_name, s.name supplier_name, cu.full_name creator_name, al.id allocation_id, al.user_id holder_id, u.full_name holder_name')
            ->join('categories c', 'c.id = assets.category_id')->join('branches b', 'b.id = assets.branch_id')
            ->join('departments d', 'd.id = assets.department_id', 'left')->join('locations l', 'l.id = assets.location_id', 'left')->join('suppliers s', 's.id = assets.supplier_id', 'left')
            ->join('asset_allocations al', 'al.active_asset_id = assets.id', 'left')->join('users u', 'u.id = al.user_id', 'left')->join('users cu', 'cu.id = assets.created_by', 'left');
    }

    public function search(array $f): static
    {
        $this->detailed()->scoped('assets.branch_id')
            ->matching($f['q'] ?? '', ['assets.asset_code', 'assets.name', 'assets.serial_number', 'assets.model', 'assets.manufacturer', 'assets.invoice_no', 'c.name', 's.name', 'b.name', 'd.name', 'u.full_name'])
            ->exact($f, ['category_id' => 'assets.category_id', 'branch_id' => 'assets.branch_id', 'department_id' => 'assets.department_id', 'status' => 'assets.status', 'condition' => 'assets.asset_condition', 'supplier_id' => 'assets.supplier_id']);
        $this->where('assets.is_active', ($f['active'] ?? '') === '0' ? 0 : 1);
        foreach (['purchased_from' => 'purchase_date >=', 'purchased_to' => 'purchase_date <='] as $key => $column) {
            if (is_date($f[$key] ?? '')) {
                $this->where('assets.' . $column, $f[$key]);
            }
        }
        $warranty = $f['warranty'] ?? '';
        if ($warranty === 'expired') {
            $this->where('assets.warranty_expiry <', date('Y-m-d'));
        } elseif ($warranty === 'none') {
            $this->where('assets.warranty_expiry', null);
        } elseif (in_array($warranty, ['30', '60', '90'], true)) {
            $this->where('assets.warranty_expiry >=', date('Y-m-d'))->where('assets.warranty_expiry <=', date('Y-m-d', strtotime("+{$warranty} days")));
        }

        return $this->sorted($f);
    }

    /** What an ordinary employee sees: free equipment of the own branch. */
    public function catalogue(array $f): static
    {
        $this->select('assets.id, assets.asset_code, assets.name, assets.description, assets.model, assets.manufacturer, assets.asset_condition, c.name category_name, l.name location_name')
            ->join('categories c', 'c.id = assets.category_id')->join('locations l', 'l.id = assets.location_id', 'left')
            ->where(['assets.branch_id' => service('auth')->user()['branch_id'], 'assets.status' => 'available', 'assets.is_active' => 1])
            ->where("NOT EXISTS (SELECT 1 FROM asset_transfers t WHERE t.asset_id = assets.id AND t.status IN ('" . implode("','", config('Aaib')->transferOpen) . "'))", null, false)
            ->matching($f['q'] ?? '', ['assets.asset_code', 'assets.name', 'assets.model', 'assets.manufacturer'])->exact($f, ['category_id' => 'assets.category_id']);

        return $this->orderBy('assets.name');
    }

    /** id => "code – name" of assets in scope, optionally narrowed. */
    public function choices(array $where = [], array $statuses = [], int|string|null $current = null): array
    {
        $b      = $this->builder()->select("assets.id, CONCAT(asset_code, ' – ', name) label", false);
        $branch = service('auth')->branchScope();
        $b->groupStart()->groupStart()->where($where + ['is_active' => 1]);
        if ($branch !== null) {
            $b->where('branch_id', $branch);
        }
        $statuses ? $b->whereIn('status', $statuses) : $b->whereNotIn('status', ['disposed', 'lost']);
        $b->groupEnd()->orWhere('assets.id', $current ?: 0)->groupEnd();

        return array_column($b->orderBy('asset_code')->get()->getResultArray(), 'label', 'id');
    }

    /** Equipment an employee can name in a ticket: own allocations first, plus their branch when permitted. */
    public function forTicket(int|string|null $current = null): array
    {
        if (service('auth')->can('assets.view')) {
            return $this->choices([], [], $current);
        }
        $rows = $this->builder()->select("assets.id, CONCAT(asset_code, ' – ', name) label", false)->join('asset_allocations al', 'al.active_asset_id = assets.id', 'left')
            ->where('al.user_id', service('auth')->id())->orWhere('assets.id', $current ?: 0)->orderBy('asset_code')->get()->getResultArray();

        return array_column($rows, 'label', 'id');
    }

    /** Latest lines of the timeline; the history page shows all of them. */
    public function history(int $id, int $limit = 8): array
    {
        return model(AssetHistoryModel::class)->detailed()->where('asset_history.asset_id', $id)->orderBy('asset_history.id', 'DESC')->findAll($limit);
    }

    public function files(int $id): array
    {
        return $this->db->table('asset_files')->where('asset_id', $id)->orderBy('id')->get()->getResultArray();
    }
}
