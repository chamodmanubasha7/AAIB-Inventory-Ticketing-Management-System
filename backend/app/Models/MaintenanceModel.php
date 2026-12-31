<?php

namespace App\Models;

class MaintenanceModel extends BaseModel
{
    /** Stock parts plus all other expenses of a job */
    public const COST = '(COALESCE((SELECT SUM(sp.quantity * sp.unit_cost) FROM spare_part_usages sp WHERE sp.maintenance_id = maintenance_records.id AND sp.voided_at IS NULL), 0)
        + COALESCE((SELECT SUM(ex.total) FROM maintenance_expenses ex WHERE ex.maintenance_id = maintenance_records.id AND ex.status <> \'void\'), 0))';

    /** Every single amount with its date and category; the source of all cost figures */
    public const COST_LINES = "(SELECT maintenance_id, used_on cost_date, 'spare_parts' category, quantity * unit_cost amount FROM spare_part_usages WHERE voided_at IS NULL
        UNION ALL SELECT maintenance_id, expense_date, category, total FROM maintenance_expenses WHERE status <> 'void')";

    protected $table         = 'maintenance_records';
    protected $allowedFields = ['inspection_details']; // written through MaintenanceService

    protected array $sortable = ['no' => 'maintenance_records.id', 'asset' => 'a.asset_code', 'date' => 'maintenance_records.scheduled_date', 'priority' => 'maintenance_records.priority', 'status' => 'maintenance_records.status', 'completed' => 'maintenance_records.completed_at', 'type' => 'maintenance_records.maintenance_type'];

    protected string $defaultSort = 'maintenance_records.id DESC';

    /** Not started by the planned date, or not finished by the expected one. */
    public static function late(): string
    {
        $today = "'" . date('Y-m-d') . "'";

        return "((maintenance_records.status IN ('requested','scheduled') AND maintenance_records.scheduled_date < {$today}) OR (maintenance_records.status IN ('in_progress','pending','on_hold') AND maintenance_records.expected_completion < {$today}))";
    }

    public static function isLate(array $m): bool
    {
        $today = date('Y-m-d');

        return match (true) {
            in_array($m['status'], ['requested', 'scheduled'], true)              => $m['scheduled_date'] && $m['scheduled_date'] < $today,
            in_array($m['status'], ['in_progress', 'pending', 'on_hold'], true)   => $m['expected_completion'] && $m['expected_completion'] < $today,
            default                                                               => false,
        };
    }

    public function detailed(): static
    {
        return $this->select('maintenance_records.*, a.asset_code, a.name asset_name, a.status asset_status, a.asset_condition, c.name category_name, b.name branch_name, d.name department_name, t.full_name technician_name, u.full_name requester_name, tk.ticket_no, s.title schedule_title, rq.request_no, rqu.full_name request_by, w.work_order_no, w.id work_order_id, w.status work_order_status, sb.full_name submitter_name, vb.full_name verifier_name, ' . self::COST . ' total_cost', false)
            ->join('assets a', 'a.id = maintenance_records.asset_id')->join('categories c', 'c.id = a.category_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('departments d', 'd.id = a.department_id', 'left')->join('users t', 't.id = maintenance_records.technician_id', 'left')
            ->join('users u', 'u.id = maintenance_records.requested_by')->join('tickets tk', 'tk.id = maintenance_records.ticket_id', 'left')->join('maintenance_schedules s', 's.id = maintenance_records.schedule_id', 'left')
            ->join('maintenance_requests rq', 'rq.id = maintenance_records.request_id', 'left')->join('users rqu', 'rqu.id = rq.requester_id', 'left')->join('maintenance_work_orders w', 'w.maintenance_id = maintenance_records.id', 'left')
            ->join('users sb', 'sb.id = maintenance_records.submitted_by', 'left')->join('users vb', 'vb.id = maintenance_records.verified_by', 'left');
    }

    /** Mirrors MaintenanceService::canView(). */
    public function visible(): static
    {
        self::limit($this);

        return $this;
    }

    /** The same rule for queries of other tables that join maintenance_records. */
    public static function limit(\CodeIgniter\Model|\CodeIgniter\Database\BaseBuilder $q): void
    {
        $auth = service('auth');
        if ($auth->viewedBranch() !== null) {
            $q->where('maintenance_records.branch_id', $auth->viewedBranch());
        }
        if (! $auth->can('maintenance.view', 'maintenance.manage')) {
            $q->where('maintenance_records.technician_id', $auth->can('maintenance.work') ? $auth->id() : 0);
        } elseif ($auth->branchScope() !== null && $auth->viewedBranch() === null) {
            $q->groupStart()->where('maintenance_records.branch_id', $auth->branchScope());
            if ($auth->can('maintenance.work')) {
                $q->orWhere('maintenance_records.technician_id', $auth->id());
            }
            $q->groupEnd();
        }
    }

    public function search(array $f): static
    {
        $this->detailed()->visible();
        match ($f['view'] ?? '') {
            'upcoming' => $this->whereIn('maintenance_records.status', ['requested', 'scheduled'])->where('maintenance_records.scheduled_date >=', date('Y-m-d')),
            'overdue'  => $this->where(self::late(), null, false),
            'reports'  => $this->whereIn('maintenance_records.status', ['awaiting_approval', 'completed'])->where('maintenance_records.submitted_at IS NOT NULL', null, false),
            'mine'     => $this->where('maintenance_records.technician_id', service('auth')->id()),
            default    => null,
        };
        if (($f['overdue'] ?? '') === '1') {
            $this->where(self::late(), null, false);
        }

        return $this->matching($f['q'] ?? '', ['maintenance_records.maintenance_no', 'w.work_order_no', 'a.asset_code', 'a.name', 'tk.ticket_no', 't.full_name', 'b.name', 'd.name'])
            ->state($f['status'] ?? '', 'maintenance_records.status', config('Aaib')->maintenanceOpen)
            ->exact($f, ['type' => 'maintenance_records.maintenance_type', 'priority' => 'maintenance_records.priority', 'branch_id' => 'maintenance_records.branch_id', 'department_id' => 'a.department_id', 'category_id' => 'a.category_id', 'technician_id' => 'maintenance_records.technician_id', 'asset_id' => 'maintenance_records.asset_id'])
            ->period($f, $f['date_column'] ?? 'maintenance_records.created_at')->sorted($f);
    }

    public function files(int $id, bool $costs): array
    {
        $b = $this->db->table('maintenance_attachments f')->select('f.*, u.full_name')->join('users u', 'u.id = f.uploaded_by', 'left')->where('f.maintenance_id', $id);
        if (! $costs) {
            $b->where('f.expense_id', null);
        }

        return $b->orderBy('f.id')->get()->getResultArray();
    }
}
