<?php

namespace App\Services;

use App\Models\MaintenanceModel;
use App\Models\MaintenanceRequestModel;
use CodeIgniter\Database\BaseBuilder;

/** Live figures of the maintenance dashboard, limited to the jobs the user may open. */
class MaintenanceDashboardService extends BaseService
{
    private function jobs(array $f): BaseBuilder
    {
        $b = $this->db->table('maintenance_records');
        MaintenanceModel::limit($b);

        return $this->period($b, $f, 'maintenance_records.created_at');
    }

    private function period(BaseBuilder $b, array $f, string $column): BaseBuilder
    {
        if (($f['branch_id'] ?? '') !== '') {
            $b->where('maintenance_records.branch_id', $f['branch_id']);
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $k => [$op, $time]) {
            if (is_date($f[$k] ?? '')) {
                $b->where("{$column} {$op}", $f[$k] . $time);
            }
        }

        return $b;
    }

    public function counts(array $f): array
    {
        $today = date('Y-m-d');
        $sql   = 'COUNT(*) total, COALESCE(SUM(' . MaintenanceModel::late() . "),0) overdue, COALESCE(SUM(maintenance_records.status IN ('requested','scheduled') AND maintenance_records.scheduled_date >= '{$today}'),0) upcoming";
        foreach (config('Aaib')->maintenanceStatuses as $s) {
            $sql .= ", COALESCE(SUM(maintenance_records.status = '{$s}'),0) {$s}";
        }
        foreach (config('Aaib')->maintenanceTypes as $t) {
            $sql .= ", COALESCE(SUM(maintenance_records.maintenance_type = '{$t}'),0) type_{$t}";
        }
        $n = array_map('intval', $this->jobs($f)->select($sql, false)->get()->getRowArray());

        $r = model(MaintenanceRequestModel::class)->visible()->select("COALESCE(SUM(maintenance_requests.status = 'submitted'),0) new_requests, COALESCE(SUM(maintenance_requests.status = 'under_review'),0) reviewing", false);
        if (($f['branch_id'] ?? '') !== '') {
            $r->where('maintenance_requests.branch_id', $f['branch_id']);
        }
        $n += array_map('intval', $r->first());

        // Assets now out of use because of a job, and assets with an inspection that is due or has found a problem
        $n['assets_out'] = (int) $this->jobs(array_diff_key($f, ['from' => 1, 'to' => 1]))->select('COUNT(DISTINCT maintenance_records.asset_id) n', false)->whereIn('maintenance_records.status', config('Aaib')->maintenanceStarted)->get()->getRow()->n;
        $n['to_inspect'] = (int) $this->jobs(array_diff_key($f, ['from' => 1, 'to' => 1]))->select('COUNT(DISTINCT maintenance_records.asset_id) n', false)->where('maintenance_records.maintenance_type', 'inspection')->whereIn('maintenance_records.status', config('Aaib')->maintenanceOpen)->get()->getRow()->n;

        return $n;
    }

    public function byStatus(array $n): array
    {
        $list = config('Aaib')->maintenanceStatuses;

        return ['labels' => array_map('label', $list), 'series' => ['Jobs' => array_map(static fn ($s) => $n[$s], $list)]];
    }

    public function byType(array $n): array
    {
        $list = config('Aaib')->maintenanceTypes;

        return ['labels' => array_map('label', $list), 'series' => ['Jobs' => array_map(static fn ($t) => $n['type_' . $t], $list)]];
    }

    /** Jobs opened and completed per month; $split compares planned with unplanned work instead. */
    public function monthly(array $f, bool $split = false): array
    {
        $count = function (string $column, array $types = []) use ($f): array {
            $b = $this->db->table('maintenance_records')->select("DATE_FORMAT(maintenance_records.{$column},'%Y-%m') m, COUNT(*) n", false);
            MaintenanceModel::limit($b);
            if ($types) {
                $b->whereIn('maintenance_records.maintenance_type', $types);
            }

            return array_column($this->period($b, $f, "maintenance_records.{$column}")->groupBy('m')->get()->getResultArray(), 'n', 'm');
        };
        $series = $split
            ? ['Preventive' => $count('created_at', ['preventive', 'inspection']), 'Corrective' => $count('created_at', ['corrective', 'emergency'])]
            : ['Opened' => $count('created_at'), 'Completed' => $count('completed_at')];

        return $this->months($f, $series);
    }

    /** @param array<string,array<string,int|float>> $series name => month => value */
    private function months(array $f, array $series): array
    {
        $labels = [];
        $out    = array_fill_keys(array_keys($series), []);
        for ($t = strtotime(substr($f['from'], 0, 7) . '-01'); date('Y-m', $t) <= substr($f['to'], 0, 7); $t = strtotime('+1 month', $t)) {
            $labels[] = date('M Y', $t);
            foreach ($series as $name => $values) {
                $out[$name][] = $values[date('Y-m', $t)] ?? 0;
            }
        }

        return ['labels' => $labels, 'series' => array_map(static fn ($v) => array_map(static fn ($x) => is_string($x) ? $x + 0 : $x, $v), $out)];
    }

    private function costs(array $f): BaseBuilder
    {
        $b = $this->db->table('maintenance_records')->join(MaintenanceModel::COST_LINES . ' x', 'x.maintenance_id = maintenance_records.id', '', false);
        MaintenanceModel::limit($b);

        return $this->period($b, $f, 'x.cost_date');
    }

    public function totalCost(array $f): float
    {
        return (float) $this->costs($f)->select('COALESCE(SUM(x.amount),0) n', false)->get()->getRow()->n;
    }

    public function costTrend(array $f): array
    {
        $rows = array_column($this->costs($f)->select("DATE_FORMAT(x.cost_date,'%Y-%m') m, SUM(x.amount) n", false)->groupBy('m')->get()->getResultArray(), 'n', 'm');

        return $this->months($f, ['Cost (' . setting('currency') . ')' => array_map('floatval', $rows)]);
    }

    /** Units of each spare part used in the period; returned parts are left out. */
    public function partsUsed(array $f): array
    {
        $b = $this->db->table('maintenance_records')->join('spare_part_usages p', 'p.maintenance_id = maintenance_records.id AND p.voided_at IS NULL');
        MaintenanceModel::limit($b);
        $rows = $this->period($b, $f, 'p.used_on')->select('p.part_name label, SUM(p.quantity) n', false)->groupBy('p.part_name')->orderBy('n', 'DESC')->limit(10)->get()->getResultArray();

        return ['labels' => array_map(static fn ($l) => mb_strimwidth($l, 0, 34, '…'), array_column($rows, 'label')), 'series' => ['Units' => array_map('intval', array_column($rows, 'n'))]];
    }

    public function byBranch(array $f): array
    {
        return $this->grouped($this->jobs($f)->join('branches g', 'g.id = maintenance_records.branch_id'), 'g.name', 'g.id');
    }

    public function byTechnician(array $f): array
    {
        return $this->grouped($this->jobs($f)->join('users g', 'g.id = maintenance_records.technician_id'), 'g.full_name', 'g.id');
    }

    /** Assets with the most jobs */
    public function byAsset(array $f): array
    {
        return $this->grouped($this->jobs($f)->join('assets g', 'g.id = maintenance_records.asset_id'), "CONCAT(g.asset_code, ' ', g.name)", 'g.id');
    }

    private function grouped(BaseBuilder $b, string $label, string $key): array
    {
        $rows = $b->select("{$label} label, COUNT(*) total, COALESCE(SUM(maintenance_records.status = 'completed'),0) done", false)->groupBy("{$key}, label")->orderBy('total', 'DESC')->limit(10)->get()->getResultArray();

        return ['labels' => array_map(static fn ($l) => mb_strimwidth($l, 0, 34, '…'), array_column($rows, 'label')), 'series' => ['All jobs' => array_map('intval', array_column($rows, 'total')), 'Completed' => array_map('intval', array_column($rows, 'done'))]];
    }

    public function list(array $f, int $limit = 6): array
    {
        return model(MaintenanceModel::class)->search($f)->findAll($limit);
    }

    /** Open emergencies and critical jobs, the oldest first */
    public function critical(array $f): array
    {
        return model(MaintenanceModel::class)->detailed()->visible()->whereIn('maintenance_records.status', config('Aaib')->maintenanceOpen)->groupStart()->where('maintenance_records.maintenance_type', 'emergency')->orWhere('maintenance_records.priority', 'critical')->groupEnd()
            ->where(($f['branch_id'] ?? '') === '' ? '1 = 1' : 'maintenance_records.branch_id = ' . (int) $f['branch_id'], null, false)->orderBy('maintenance_records.id')->findAll(6);
    }

    public function recent(array $f): array
    {
        $b = $this->db->table('maintenance_history h')->select('h.*, maintenance_records.maintenance_no, u.full_name')->join('maintenance_records', 'maintenance_records.id = h.maintenance_id')->join('users u', 'u.id = h.user_id', 'left');
        MaintenanceModel::limit($b);

        return $this->period($b, ['branch_id' => $f['branch_id'] ?? ''], 'h.created_at')->orderBy('h.id', 'DESC')->limit(8)->get()->getResultArray();
    }

    /** Damaged assets without an open job, and assets whose last inspection found something that nobody took up yet */
    public function attention(array $f, int $limit = 6): array
    {
        $b = $this->db->table('assets a')->select("a.id, a.asset_code, a.name, a.status, a.asset_condition, a.next_service_date")->where('a.is_active', 1)->whereNotIn('a.status', ['disposed', 'lost'])
            ->where("NOT EXISTS (SELECT 1 FROM maintenance_records m WHERE m.asset_id = a.id AND m.status NOT IN ('completed','cancelled'))", null, false)
            ->groupStart()->whereIn('a.asset_condition', ['damaged', 'unserviceable'])->orWhere('a.next_service_date <', date('Y-m-d'))->groupEnd();
        $branch = service('auth')->branchScope() ?? ($f['branch_id'] ?? '');
        if ($branch !== '') {
            $b->where('a.branch_id', $branch);
        }

        return $b->orderBy('a.updated_at', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /** Technicians with their open work; the least busy first, because that is who can take a job. */
    public function workload(array $f = []): array
    {
        $ids = service('notifier')->holders('maintenance.work');
        if (! $ids) {
            return [];
        }
        $month = $this->db->escape(date('Y-m-d', strtotime('-30 days')));
        $open  = "maintenance_records.status IN ('requested','scheduled','in_progress','pending','on_hold')";
        $rows  = array_column($this->db->table('maintenance_records')->select("technician_id, COALESCE(SUM({$open}),0) open, COALESCE(SUM(status IN ('requested','scheduled')),0) waiting, COALESCE(SUM(status = 'in_progress'),0) in_progress, COALESCE(SUM(status IN ('pending','on_hold')),0) paused, COALESCE(SUM(status = 'awaiting_approval'),0) reports,
            COALESCE(SUM(" . MaintenanceModel::late() . "),0) overdue, COALESCE(SUM(status = 'completed' AND completed_at >= {$month}),0) completed, MIN(IF(status = 'scheduled' AND scheduled_date >= CURDATE(), scheduled_date, NULL)) next_date", false)->whereIn('technician_id', $ids)->groupBy('technician_id')->get()->getResultArray(), null, 'technician_id');
        $b = $this->db->table('users u')->select('u.id, u.employee_no, u.full_name, u.phone, u.email, u.job_position, b.name branch_name, d.name department_name')->join('branches b', 'b.id = u.branch_id')->join('departments d', 'd.id = u.department_id', 'left')->whereIn('u.id', $ids);
        if (($f['branch_id'] ?? '') !== '') {
            $b->where('u.branch_id', $f['branch_id']);
        }
        if (($f['q'] ?? '') !== '') {
            $b->groupStart()->like('u.full_name', $f['q'])->orLike('u.employee_no', $f['q'])->groupEnd();
        }
        $limit = max(1, (int) setting('maintenance_job_limit'));
        $out   = [];
        foreach ($b->orderBy('u.full_name')->get()->getResultArray() as $u) {
            $w = $rows[$u['id']] ?? [];
            foreach (['open', 'waiting', 'in_progress', 'paused', 'reports', 'overdue', 'completed'] as $k) {
                $u[$k] = (int) ($w[$k] ?? 0);
            }
            $u['next_date']    = $w['next_date'] ?? null;
            $u['availability'] = $u['open'] >= $limit ? 'fully_booked' : ($u['in_progress'] ? 'working' : 'available');
            if (($f['availability'] ?? '') === '' || $f['availability'] === $u['availability']) {
                $out[] = $u;
            }
        }
        usort($out, static fn ($a, $b) => $a['open'] <=> $b['open']);

        return $out;
    }
}
