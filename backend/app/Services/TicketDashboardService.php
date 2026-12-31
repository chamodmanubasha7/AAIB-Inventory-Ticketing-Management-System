<?php

namespace App\Services;

use App\Models\TicketModel;
use CodeIgniter\Database\BaseBuilder;

/** Live figures of the ticket dashboard. Every number is limited to the tickets the user may open. */
class TicketDashboardService extends BaseService
{
    private function open(): string
    {
        return "tickets.status IN ('" . implode("','", config('Aaib')->ticketOpen) . "')";
    }

    private function late(): string
    {
        return "{$this->open()} AND tickets.due_at < " . $this->db->escape($this->now());
    }

    public function counts(): array
    {
        $sql = 'COUNT(*) total, COALESCE(SUM(tickets.created_at >= ' . $this->db->escape(TicketModel::newSince()) . "),0) new, COALESCE(SUM(tickets.priority = 'critical' AND {$this->open()}),0) critical, COALESCE(SUM({$this->late()}),0) overdue, COALESCE(SUM({$this->open()} AND tickets.technician_id IS NULL),0) unassigned";
        foreach (config('Aaib')->ticketStatuses as $s) {
            $sql .= ", COALESCE(SUM(tickets.status = '{$s}'),0) {$s}";
        }

        return array_map('intval', model(TicketModel::class)->visible()->select($sql, false)->first());
    }

    public function byStatus(array $counts): array
    {
        $list = config('Aaib')->ticketStatuses;

        return ['labels' => array_map('label', $list), 'series' => ['Tickets' => array_map(static fn ($s) => $counts[$s], $list)]];
    }

    public function byPriority(): array
    {
        $rows = array_column(model(TicketModel::class)->visible()->select("tickets.priority, COALESCE(SUM({$this->open()}),0) open, COUNT(*) total", false)->groupBy('tickets.priority')->findAll(), null, 'priority');
        $list = array_reverse(config('Aaib')->ticketPriorities);

        return ['labels' => array_map('label', $list), 'series' => ['All tickets' => array_map(static fn ($p) => (int) ($rows[$p]['total'] ?? 0), $list), 'Open' => array_map(static fn ($p) => (int) ($rows[$p]['open'] ?? 0), $list)]];
    }

    public function byCategory(): array
    {
        return $this->grouped('ticket_categories', 'category_id');
    }

    public function byBranch(): array
    {
        return $this->grouped('branches', 'branch_id');
    }

    private function grouped(string $table, string $column): array
    {
        $rows = model(TicketModel::class)->visible()->select("g.name label, COUNT(*) total, COALESCE(SUM({$this->open()}),0) open", false)->join("{$table} g", "g.id = tickets.{$column}")->groupBy('g.id, g.name')->orderBy('total', 'DESC')->findAll();
        if (count($rows) > 10) {
            $rest   = array_splice($rows, 9);
            $rows[] = ['label' => 'All others', 'total' => array_sum(array_column($rest, 'total')), 'open' => array_sum(array_column($rest, 'open'))];
        }

        return ['labels' => array_column($rows, 'label'), 'series' => ['All tickets' => array_map('intval', array_column($rows, 'total')), 'Open' => array_map('intval', array_column($rows, 'open'))]];
    }

    /** Tickets created and resolved in each month of the period. */
    public function monthly(string $from, string $to): array
    {
        $count = static fn (string $column): array => array_column(model(TicketModel::class)->visible()->select("DATE_FORMAT(tickets.{$column},'%Y-%m') m, COUNT(*) n", false)
            ->where("tickets.{$column} >=", $from . ' 00:00:00')->where("tickets.{$column} <=", $to . ' 23:59:59')->groupBy('m')->findAll(), 'n', 'm');
        $created = $count('created_at');
        $solved  = $count('resolved_at');
        $labels  = $in = $out = [];
        for ($t = strtotime(substr($from, 0, 7) . '-01'); date('Y-m', $t) <= substr($to, 0, 7); $t = strtotime('+1 month', $t)) {
            $labels[] = date('M Y', $t);
            $in[]     = (int) ($created[date('Y-m', $t)] ?? 0);
            $out[]    = (int) ($solved[date('Y-m', $t)] ?? 0);
        }

        return ['labels' => $labels, 'series' => ['Created' => $in, 'Resolved' => $out]];
    }

    /** Average hours from creation to resolution, by the month of the resolution. */
    public function resolutionTrend(string $from, string $to): array
    {
        $rows   = array_column(model(TicketModel::class)->visible()->select("DATE_FORMAT(tickets.resolved_at,'%Y-%m') m, AVG(TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.resolved_at)) / 60 h", false)->where('tickets.resolved_at >=', $from . ' 00:00:00')->where('tickets.resolved_at <=', $to . ' 23:59:59')->groupBy('m')->findAll(), 'h', 'm');
        $labels = $hours = [];
        for ($t = strtotime(substr($from, 0, 7) . '-01'); date('Y-m', $t) <= substr($to, 0, 7); $t = strtotime('+1 month', $t)) {
            $labels[] = date('M Y', $t);
            // Without a resolved ticket there is no average, which is not the same as zero hours.
            $hours[]  = isset($rows[date('Y-m', $t)]) ? round((float) $rows[date('Y-m', $t)], 1) : null;
        }

        return ['labels' => $labels, 'series' => ['Hours' => $hours]];
    }

    public function averageHours(): ?float
    {
        $h = model(TicketModel::class)->visible()->select('AVG(TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.resolved_at)) / 60 h', false)->where('tickets.resolved_at IS NOT NULL')->first()['h'];

        return $h === null ? null : round((float) $h, 1);
    }

    /** Work of every technician, the busiest first. Tickets the user may not see are not counted. */
    public function workload(): array
    {
        $ids = service('notifier')->holders('tickets.work');
        if (! $ids) {
            return [];
        }
        $month = $this->db->escape(date('Y-m-d H:i:s', strtotime('-30 days')));
        $rows  = array_column(model(TicketModel::class)->visible()->whereIn('tickets.technician_id', $ids)->select("tickets.technician_id, COALESCE(SUM({$this->open()}),0) open, COALESCE(SUM(tickets.status='assigned'),0) waiting, COALESCE(SUM(tickets.status='in_progress'),0) in_progress, COALESCE(SUM(tickets.status='pending'),0) pending,
            COALESCE(SUM(tickets.priority='critical' AND {$this->open()}),0) critical, COALESCE(SUM({$this->late()}),0) overdue, COALESCE(SUM(tickets.resolved_at >= {$month}),0) resolved", false)->groupBy('tickets.technician_id')->findAll(), null, 'technician_id');
        $jobs  = array_column($this->jobs($ids)->get()->getResultArray(), 'n', 'technician_id');
        $out   = [];
        foreach ($this->db->table('users u')->select('u.id, u.employee_no, u.full_name, u.profile_image, u.job_position, b.name branch_name')->join('branches b', 'b.id = u.branch_id')->whereIn('u.id', $ids)->orderBy('u.full_name')->get()->getResultArray() as $u) {
            $w = $rows[$u['id']] ?? [];
            foreach (['open', 'waiting', 'in_progress', 'pending', 'critical', 'overdue', 'resolved'] as $k) {
                $u[$k] = (int) ($w[$k] ?? 0);
            }
            $out[] = $u + ['jobs' => (int) ($jobs[$u['id']] ?? 0)];
        }
        usort($out, static fn ($a, $b) => $b['open'] <=> $a['open']);

        return $out;
    }

    private function jobs(array $ids): BaseBuilder
    {
        $b     = $this->db->table('maintenance_records')->select('technician_id, COUNT(*) n', false)->whereIn('technician_id', $ids)->whereIn('status', config('Aaib')->maintenanceOpen);
        $scope = service('auth')->branchScope();

        return ($scope === null ? $b : $b->where('branch_id', $scope))->groupBy('technician_id');
    }

    public function workloadChart(array $workload): array
    {
        $top = array_slice($workload, 0, 10);

        return ['labels' => array_column($top, 'full_name'), 'series' => ['Open' => array_column($top, 'open'), 'Overdue' => array_column($top, 'overdue')]];
    }

    public function list(array $filters, int $limit = 6): array
    {
        return model(TicketModel::class)->search($filters)->findAll($limit);
    }
}
