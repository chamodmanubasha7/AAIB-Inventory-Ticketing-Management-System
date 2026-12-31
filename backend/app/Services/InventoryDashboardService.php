<?php

namespace App\Services;

use App\Models\AllocationModel;
use App\Models\StockTransactionModel;
use CodeIgniter\Database\BaseBuilder;

/**
 * Figures of the inventory and stock dashboards, counted live and limited to the
 * branches the user may see. The period applies to movements, not to current states.
 */
class InventoryDashboardService extends BaseService
{
    private function scoped(BaseBuilder $b, string $column): BaseBuilder
    {
        $scope = service('auth')->branchScope();

        return $scope === null ? $b : $b->where($column, $scope);
    }

    private function inUse(): BaseBuilder
    {
        return $this->scoped($this->db->table('assets a'), 'a.branch_id')->where('a.is_active', 1)->where('a.status !=', 'disposed');
    }

    /** @param array<string,int> $where e.g. supplier_id; empty for everything */
    public function assetCounts(array $where = []): array
    {
        $b = $this->scoped($this->db->table('assets'), 'branch_id');
        foreach ($where as $column => $value) {
            $b->where($column, $value);
        }
        $live = 'is_active = 1 AND status';

        return array_map('intval', $b->select("COUNT(*) registered, COALESCE(SUM({$live}='available'),0) available, COALESCE(SUM({$live}='allocated'),0) allocated, COALESCE(SUM({$live}='under_maintenance'),0) under_maintenance,
            COALESCE(SUM({$live}='damaged'),0) damaged, COALESCE(SUM({$live}='lost'),0) lost, COALESCE(SUM(status='disposed'),0) disposed, COALESCE(SUM(is_active=0),0) inactive", false)->get()->getRowArray());
    }

    public function stockCards(): array
    {
        $level = $this->scoped($this->db->table('stock_levels l')->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1'), 'l.branch_id')
            ->select('COALESCE(SUM(l.quantity),0) units, COALESCE(SUM(l.quantity <= l.min_quantity),0) low, COALESCE(SUM(l.quantity = 0),0) `out`', false)->get()->getRowArray();
        $month = $this->scoped($this->db->table('stock_transactions'), 'branch_id')->where('status', 'approved')->where('transaction_date >=', date('Y-m-01 00:00:00'))
            ->select("COALESCE(SUM(IF(type='receive', quantity, 0)),0) received, COALESCE(SUM(IF(type='issue', quantity, 0)),0) issued", false)->get()->getRowArray();

        return array_map('intval', $level + $month + [
            'items'   => $this->db->table('stock_items')->where('is_active', 1)->countAllResults(),
            'waiting' => $this->scoped($this->db->table('stock_transactions'), 'branch_id')->where('status', 'pending')->countAllResults(),
        ]);
    }

    public function byCategory(): array
    {
        return $this->grouped($this->inUse()->join('categories g', 'g.id = a.category_id'), 'g.name');
    }

    public function byBranch(): array
    {
        return $this->grouped($this->inUse()->join('branches g', 'g.id = a.branch_id'), 'g.name');
    }

    public function byDepartment(): array
    {
        return $this->grouped($this->inUse()->join('departments g', 'g.id = a.department_id', 'left'), "COALESCE(g.name, 'No department')");
    }

    public function damagedByCategory(): array
    {
        return $this->grouped($this->inUse()->join('categories g', 'g.id = a.category_id')->groupStart()->where('a.status', 'damaged')->orWhereIn('a.asset_condition', ['damaged', 'unserviceable'])->groupEnd(), 'g.name');
    }

    private function grouped(BaseBuilder $b, string $label): array
    {
        $rows = $b->select("{$label} label, COUNT(*) n", false)->groupBy('g.id, g.name')->orderBy('n', 'DESC')->get()->getResultArray();
        // Many bars are unreadable: the smallest ones become "Other"
        if (count($rows) > 10) {
            $rest = array_splice($rows, 9);
            $rows[] = ['label' => 'All others', 'n' => array_sum(array_column($rest, 'n'))];
        }

        return ['labels' => array_column($rows, 'label'), 'series' => ['Assets' => array_map('intval', array_column($rows, 'n'))]];
    }

    public function byCondition(): array
    {
        $found = array_column($this->inUse()->select('a.asset_condition c, COUNT(*) n', false)->groupBy('a.asset_condition')->get()->getResultArray(), 'n', 'c');
        $list  = config('Aaib')->assetConditions;

        return ['labels' => array_map('label', $list), 'series' => ['Assets' => array_map(static fn ($c) => (int) ($found[$c] ?? 0), $list)]];
    }

    public function availableAndAllocated(): array
    {
        $rows = $this->inUse()->whereIn('a.status', ['available', 'allocated'])->join('categories g', 'g.id = a.category_id')
            ->select("g.name label, SUM(a.status='available') available, SUM(a.status='allocated') allocated", false)->groupBy('g.id, g.name')->orderBy('COUNT(*)', 'DESC', false)->limit(8)->get()->getResultArray();

        return ['labels' => array_column($rows, 'label'), 'series' => ['Available' => array_map('intval', array_column($rows, 'available')), 'Allocated' => array_map('intval', array_column($rows, 'allocated'))]];
    }

    /** Units received and issued per month of the period (at most 24 months). */
    public function movements(string $from, string $to): array
    {
        $rows = $this->scoped($this->db->table('stock_transactions'), 'branch_id')->where('status', 'approved')->whereIn('type', ['receive', 'issue'])
            ->where('transaction_date >=', $from . ' 00:00:00')->where('transaction_date <=', $to . ' 23:59:59')
            ->select("DATE_FORMAT(transaction_date,'%Y-%m') m, SUM(IF(type='receive', quantity, 0)) received, SUM(IF(type='issue', quantity, 0)) issued", false)->groupBy('m')->get()->getResultArray();
        $rows   = array_column($rows, null, 'm');
        $labels = $in = $out = [];
        for ($t = strtotime(substr($from, 0, 7) . '-01'); date('Y-m', $t) <= substr($to, 0, 7); $t = strtotime('+1 month', $t)) {
            $m        = date('Y-m', $t);
            $labels[] = date('M Y', $t);
            $in[]     = (int) ($rows[$m]['received'] ?? 0);
            $out[]    = (int) ($rows[$m]['issued'] ?? 0);
        }

        return ['labels' => $labels, 'series' => ['Received' => $in, 'Issued' => $out]];
    }

    /** @param array $low rows of StockItemModel::low() */
    public function lowStockChart(array $low): array
    {
        $scope = service('auth')->branchScope();

        return ['labels' => array_map(static fn ($l) => mb_strimwidth($l['name'], 0, 26, '…') . ($scope === null ? ", {$l['branch_name']}" : ''), $low),
            'series' => ['In stock' => array_map('intval', array_column($low, 'quantity')), 'Minimum' => array_map('intval', array_column($low, 'min_quantity'))]];
    }

    public function warranties(int $days = 90): array
    {
        return $this->inUse()->select('a.id, a.asset_code, a.name, a.warranty_expiry, b.name branch_name')->join('branches b', 'b.id = a.branch_id')
            ->where('a.warranty_expiry >=', date('Y-m-d'))->where('a.warranty_expiry <=', date('Y-m-d', strtotime("+{$days} days")))->orderBy('a.warranty_expiry')->limit(6)->get()->getResultArray();
    }

    public function transactions(string $from, string $to): array
    {
        return model(StockTransactionModel::class)->search(['from' => $from, 'to' => $to])->findAll(6);
    }

    public function allocations(string $from, string $to): array
    {
        return model(AllocationModel::class)->search(['from' => $from, 'to' => $to])->findAll(6);
    }
}
