<?php

namespace App\Services;

use App\Models\MaintenanceModel;
use App\Models\TicketModel;
use CodeIgniter\Database\BaseBuilder;

/**
 * Patterns in the records of a period. Every figure is counted live and limited to the branches the
 * user may see. The analytics page marks what is measured, what is calculated and what is an estimate.
 */
class AnalyticsService extends BaseService
{
    private const DAMAGED = ['damaged', 'unserviceable'];

    private function scoped(BaseBuilder $b, string $column): BaseBuilder
    {
        $scope = service('auth')->branchScope();

        return $scope === null ? $b : $b->where($column, $scope);
    }

    private function during(BaseBuilder $b, string $column, array $f): BaseBuilder
    {
        return $b->where($column . ' >=', $f['from'] . ' 00:00:00')->where($column . ' <=', $f['to'] . ' 23:59:59');
    }

    /** @return array{labels:array,series:array} */
    private function bars(array $rows, string $series, bool $decimal = false): array
    {
        return ['labels' => array_map(static fn ($l) => mb_strimwidth((string) $l, 0, 34, '…'), array_column($rows, 'label')), 'series' => [$series => array_map(static fn ($n) => $decimal ? round((float) $n, 1) : (int) $n, array_column($rows, 'n'))]];
    }

    // Inventory

    public function mostAllocated(array $f): array
    {
        $rows = $this->during($this->scoped($this->db->table('asset_allocations al')->join('assets a', 'a.id = al.asset_id'), 'al.branch_id'), 'al.issued_at', $f)
            ->select("CONCAT(a.asset_code, ' ', a.name) label, COUNT(*) n", false)->groupBy('a.id')->orderBy('n', 'DESC')->limit(10)->get()->getResultArray();

        return $this->bars($rows, 'Allocations');
    }

    /** Share of usable assets that are in somebody's hands now */
    public function utilisation(): array
    {
        $rows = $this->scoped($this->db->table('assets a')->join('categories c', 'c.id = a.category_id'), 'a.branch_id')->where('a.is_active', 1)->whereIn('a.status', ['available', 'allocated'])
            ->select("c.name label, SUM(a.status = 'allocated') / COUNT(*) * 100 n", false)->groupBy('c.id, c.name')->orderBy('n', 'DESC')->limit(10)->get()->getResultArray();

        return $this->bars($rows, 'In use (%)', true);
    }

    /** @return array{in_use:?float,usable:int,allocated:int} */
    public function utilisationTotal(): array
    {
        $r = $this->scoped($this->db->table('assets a'), 'a.branch_id')->where('a.is_active', 1)->whereIn('a.status', ['available', 'allocated'])->select("COUNT(*) usable, COALESCE(SUM(a.status = 'allocated'), 0) allocated", false)->get()->getRowArray();

        return ['usable' => (int) $r['usable'], 'allocated' => (int) $r['allocated'], 'in_use' => $r['usable'] ? round($r['allocated'] / $r['usable'] * 100, 1) : null];
    }

    /** Assets that came back damaged or needed a repair at least twice in the period */
    public function repeatedDamage(array $f): array
    {
        $from  = $this->db->escape($f['from'] . ' 00:00:00');
        $to    = $this->db->escape($f['to'] . ' 23:59:59');
        $count = "(SELECT COUNT(*) FROM asset_returns r JOIN asset_allocations al ON al.id = r.allocation_id WHERE al.asset_id = a.id AND r.status = 'approved' AND r.condition_in IN ('" . implode("','", self::DAMAGED) . "') AND r.created_at BETWEEN {$from} AND {$to})";
        $jobs  = "(SELECT COUNT(*) FROM maintenance_records m WHERE m.asset_id = a.id AND m.maintenance_type IN ('corrective','emergency') AND m.status <> 'cancelled' AND m.created_at BETWEEN {$from} AND {$to})";

        return $this->scoped($this->db->table('assets a'), 'a.branch_id')->select("a.id, a.asset_code, a.name, a.status, {$count} returned, {$jobs} repairs", false)
            ->having('returned + repairs >= 2', null, false)->orderBy('returned + repairs', 'DESC', false)->limit(10)->get()->getResultArray();
    }

    /** Warranties by the month they end, for the next twelve months */
    public function warrantiesByMonth(): array
    {
        $rows   = array_column($this->scoped($this->db->table('assets a'), 'a.branch_id')->where('a.is_active', 1)->where('a.status !=', 'disposed')->where('a.warranty_expiry >=', date('Y-m-d'))->where('a.warranty_expiry <', date('Y-m-01', strtotime('first day of +12 months')))
            ->select("DATE_FORMAT(a.warranty_expiry, '%Y-%m') m, COUNT(*) n", false)->groupBy('m')->get()->getResultArray(), 'n', 'm');
        $labels = $n = [];
        for ($i = 0; $i < 12; $i++) {
            $t        = strtotime("first day of +{$i} months");
            $labels[] = date('M Y', $t);
            $n[]      = (int) ($rows[date('Y-m', $t)] ?? 0);
        }

        return ['labels' => $labels, 'series' => ['Warranties' => $n]];
    }

    private function issued(array $f): BaseBuilder
    {
        return $this->during($this->scoped($this->db->table('stock_transactions t')->join('stock_items i', 'i.id = t.stock_item_id'), 't.branch_id')->where(['t.type' => 'issue', 't.status' => 'approved']), 't.transaction_date', $f);
    }

    public function topConsumed(array $f): array
    {
        return $this->bars($this->issued($f)->select('i.name label, SUM(t.quantity) n', false)->groupBy('i.id, i.name')->orderBy('n', 'DESC')->limit(10)->get()->getResultArray(), 'Units issued');
    }

    /**
     * How long the stock lasts if it is used as fast as in the period: quantity / (units issued / months).
     * Only items issued in at least two different months, because one month says nothing about a habit.
     */
    public function stockForecast(array $f): array
    {
        $months = max(1, (strtotime($f['to']) - strtotime($f['from'])) / DAY + 1) / 30.4375;
        $rows   = $this->issued($f)->select("i.id, i.name, i.unit, SUM(t.quantity) used, COUNT(DISTINCT DATE_FORMAT(t.transaction_date, '%Y-%m')) seen", false)->groupBy('i.id, i.name, i.unit')->having('seen >=', 2)->get()->getResultArray();
        if (! $rows) {
            return [];
        }
        $stock = array_column($this->scoped($this->db->table('stock_levels'), 'branch_id')->whereIn('stock_item_id', array_column($rows, 'id'))->select('stock_item_id, SUM(quantity) n', false)->groupBy('stock_item_id')->get()->getResultArray(), 'n', 'stock_item_id');
        foreach ($rows as &$r) {
            $r['stock']     = (int) ($stock[$r['id']] ?? 0);
            $r['per_month'] = $r['used'] / $months;
            $r['months']    = $r['stock'] / $r['per_month'];
        }
        unset($r);
        usort($rows, static fn ($a, $b) => $a['months'] <=> $b['months']);

        return array_slice($rows, 0, 10);
    }

    // Tickets

    private function tickets(array $f): TicketModel
    {
        return model(TicketModel::class, false)->visible()->where('tickets.created_at >=', $f['from'] . ' 00:00:00')->where('tickets.created_at <=', $f['to'] . ' 23:59:59');
    }

    public function ticketsBy(string $what, array $f): array
    {
        [$table, $column] = ['category' => ['ticket_categories', 'category_id'], 'branch' => ['branches', 'branch_id']][$what];

        return $this->bars($this->tickets($f)->join("{$table} g", "g.id = tickets.{$column}")->select('g.name label, COUNT(*) n', false)->groupBy('g.id, g.name')->orderBy('n', 'DESC')->findAll(10), 'Tickets');
    }

    public function reportedAssets(array $f): array
    {
        return $this->bars($this->tickets($f)->join('assets a', 'a.id = tickets.asset_id')->select("CONCAT(a.asset_code, ' ', a.name) label, COUNT(*) n", false)->groupBy('a.id')->orderBy('n', 'DESC')->findAll(10), 'Tickets');
    }

    /** The same asset reported in the same category more than once */
    public function repeatedIssues(array $f): array
    {
        return $this->tickets($f)->join('assets a', 'a.id = tickets.asset_id')->join('ticket_categories c', 'c.id = tickets.category_id')->where('tickets.status !=', 'rejected')
            ->select('a.id, a.asset_code, a.name, c.name category, tickets.category_id, COUNT(*) n, MAX(tickets.created_at) last_at', false)->groupBy('a.id, c.id')->having('n >=', 2)->orderBy('n', 'DESC')->findAll(10);
    }

    /** @return array{total:int,resolved:int,hours:?float,rate:?float} */
    public function ticketTotals(array $f): array
    {
        $r = $this->tickets($f)->select("COUNT(*) total, COALESCE(SUM(tickets.resolved_at IS NOT NULL), 0) resolved, AVG(TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.resolved_at)) / 60 hours", false)->first();

        return ['total' => (int) $r['total'], 'resolved' => (int) $r['resolved'], 'hours' => $r['hours'] === null ? null : round((float) $r['hours'], 1), 'rate' => $r['total'] ? round($r['resolved'] / $r['total'] * 100, 1) : null];
    }

    // Maintenance

    private function jobs(array $f, string $column = 'created_at'): BaseBuilder
    {
        $b = $this->db->table('maintenance_records');
        MaintenanceModel::limit($b);

        return $this->during($b, 'maintenance_records.' . $column, $f);
    }

    public function repairedAssets(array $f): array
    {
        return $this->bars($this->jobs($f)->join('assets a', 'a.id = maintenance_records.asset_id')->whereIn('maintenance_records.maintenance_type', ['corrective', 'emergency'])->where('maintenance_records.status !=', 'cancelled')
            ->select("CONCAT(a.asset_code, ' ', a.name) label, COUNT(*) n", false)->groupBy('a.id')->orderBy('n', 'DESC')->limit(10)->get()->getResultArray(), 'Repairs');
    }

    /** Planned work that was due in the period: how much of it is done? @return array{due:int,done:int,rate:?float} */
    public function preventiveCompletion(array $f): array
    {
        $r = $this->jobs($f, 'scheduled_date')->whereIn('maintenance_records.maintenance_type', ['preventive', 'inspection'])->where('maintenance_records.status !=', 'cancelled')
            ->select("COUNT(*) due, COALESCE(SUM(maintenance_records.status = 'completed'), 0) done", false)->get()->getRowArray();

        return ['due' => (int) $r['due'], 'done' => (int) $r['done'], 'rate' => $r['due'] ? round($r['done'] / $r['due'] * 100, 1) : null];
    }

    /** Assets repaired at least twice, with the average number of days between the repairs */
    public function repeatedRepairs(array $f): array
    {
        return $this->jobs($f)->join('assets a', 'a.id = maintenance_records.asset_id')->whereIn('maintenance_records.maintenance_type', ['corrective', 'emergency'])->where('maintenance_records.status !=', 'cancelled')
            ->select('a.id, a.asset_code, a.name, COUNT(*) n, MAX(maintenance_records.created_at) last_at, DATEDIFF(MAX(maintenance_records.created_at), MIN(maintenance_records.created_at)) / (COUNT(*) - 1) gap', false)
            ->groupBy('a.id')->having('n >=', 2)->orderBy('n', 'DESC')->limit(10)->get()->getResultArray();
    }

    public function repairs(array $f): int
    {
        return $this->jobs($f)->whereIn('maintenance_records.maintenance_type', ['corrective', 'emergency'])->where('maintenance_records.status !=', 'cancelled')->countAllResults();
    }
}
