<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\DepartmentModel;
use App\Models\MaintenanceAssignmentModel;
use App\Models\MaintenanceChecklistModel;
use App\Models\MaintenanceExpenseModel;
use App\Models\MaintenanceHistoryModel;
use App\Models\MaintenanceInspectionModel;
use App\Models\MaintenanceModel;
use App\Models\MaintenanceRequestModel;
use App\Models\SparePartUsageModel;
use App\Models\TicketCategoryModel;
use App\Models\TicketModel;
use App\Models\UserModel;
use App\Models\WorkOrderModel;

/** Dashboard, list and page of maintenance jobs, and the maintenance settings. */
class MaintenanceController extends BaseController
{
    public const TITLES = ['' => 'Maintenance records', 'upcoming' => 'Upcoming maintenance', 'overdue' => 'Overdue maintenance', 'reports' => 'Completion reports', 'mine' => 'My maintenance jobs'];

    public function dashboard()
    {
        $f         = $this->filters('from', 'to', 'branch_id');
        $f['from'] = is_date($f['from']) ? $f['from'] : date('Y-m-01', strtotime('first day of -11 months'));
        $f['to']   = is_date($f['to']) && $f['to'] >= $f['from'] ? $f['to'] : date('Y-m-d');
        if (service('auth')->branchScope() !== null) {
            $f['branch_id'] = '';
        }
        $branches = can('maintenance.view', 'maintenance.manage') && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [];
        $scope    = $f['branch_id'] !== '' ? ($branches[$f['branch_id']] ?? '–') : scope_name();
        $d       = service('maintenanceDashboard');
        $n       = $d->counts($f);
        $oversee = can('maintenance.view', 'maintenance.manage');
        $costs   = can('maintenance.costs');
        $charts  = [chart('Status', 'hbar', $d->byStatus($n)), chart('Type', 'hbar', $d->byType($n)), chart('Jobs by month', 'line', $d->monthly($f)), chart('Preventive and corrective work', 'bar', $d->monthly($f, true))];
        if ($oversee) {
            if (service('auth')->branchScope() === null) {
                $charts[] = chart('Branches', 'hbar', $d->byBranch($f));
            }
            $charts[] = chart('Technicians', 'hbar', $d->byTechnician($f));
            $charts[] = chart('Assets with the most maintenance', 'hbar', $d->byAsset($f));
        }
        $charts[] = chart('Most used spare parts', 'hbar', $d->partsUsed($f), 'No spare parts were used in this period.');
        if ($costs) {
            $charts[] = chart('Cost by month', 'line', $d->costTrend($f));
        }
        $b = ['branch_id' => $f['branch_id']];

        return $this->ok([
            'f' => $f + ['scope_name' => $scope], 'n' => $n, 'charts' => $charts, 'oversee' => $oversee, 'cost' => $costs ? $d->totalCost($f) : null, 'branches' => $branches,
            'lists' => array_map($this->jobs(...), ['upcoming' => $d->list(['view' => 'upcoming', 'sort' => 'date'] + $b), 'overdue' => $d->list(['view' => 'overdue', 'sort' => 'date'] + $b), 'critical' => $d->critical($b)] + (can('maintenance.work') ? ['mine' => $d->list(['view' => 'mine', 'status' => 'open'])] : []) + ($oversee ? ['assigned' => $d->list(['status' => 'in_progress'] + $b)] : [])),
            'recent' => $d->recent($b), 'attention' => can('assets.view') ? $d->attention($b) : null,
        ]);
    }

    public function index()
    {
        $f = $this->filters('view', 'status', 'type', 'priority', 'branch_id', 'department_id', 'category_id', 'technician_id', 'asset_id', 'overdue', 'from', 'to');

        return $this->ok(['f' => $f, 'technicians' => model(UserModel::class)->withPermission('maintenance.work')] + $this->choices() + $this->jobPage(model(MaintenanceModel::class)->search($f)));
    }

    /** Finished work of the assets, by asset and completion date. */
    public function history()
    {
        $f     = $this->filters('type', 'branch_id', 'category_id', 'technician_id', 'asset_id', 'from', 'to');
        $asset = null;
        if (ctype_digit($f['asset_id'])) {
            $asset = $this->must(model(AssetModel::class)->detailed()->where('assets.id', (int) $f['asset_id'])->first());
            $this->must(can('maintenance.view', 'maintenance.manage') && service('auth')->inScope($asset['branch_id']));
        }

        return $this->ok(['f' => $f, 'asset' => $asset, 'technicians' => model(UserModel::class)->withPermission('maintenance.work')] + $this->choices()
            + $this->jobPage(model(MaintenanceModel::class)->search(['status' => 'completed', 'date_column' => 'maintenance_records.completed_at'] + $f + ['sort' => ''])));
    }

    private function jobPage(MaintenanceModel $query): array
    {
        $page = $this->paged($query);

        return ['rows' => $this->jobs($page['rows'])] + $page;
    }

    private function choices(): array
    {
        return ['branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [], 'departments' => model(DepartmentModel::class)->options(), 'categories' => model(CategoryModel::class)->options()];
    }

    private function record(int $id): array
    {
        $m = $this->must(model(MaintenanceModel::class)->detailed()->where('maintenance_records.id', $id)->first());
        $this->must(service('maintenance')->canView($m));

        return $m;
    }

    public function show(int $id)
    {
        $m     = $this->record($id);
        $svc   = service('maintenance');
        $costs = $svc->canSeeCosts($m);
        $spend = service('maintenanceCosts');
        $parts = $spend->canUseParts($m);
        $used  = model(SparePartUsageModel::class)->forMaintenance($id);
        if (! $costs && ! can('stock.manage')) {
            $used = $this->without($used, 'unit_cost');
        }
        $request = $m['request_id'] ? model(MaintenanceRequestModel::class)->find($m['request_id']) : null;
        $ticket  = $m['ticket_id'] ? model(TicketModel::class)->find($m['ticket_id']) : null;
        $order   = $m['work_order_id'] ? model(WorkOrderModel::class)->find($m['work_order_id']) : null;

        return $this->ok([
            'm' => ['is_late' => MaintenanceModel::isLate($m)] + ($costs ? $m : $this->without([$m], 'total_cost')[0]), 'costs' => $costs, 'next' => $svc->nextStatuses($m), 'parts' => $used,
            'expenses' => $costs ? array_map(static fn ($e) => $e + ['editable' => $spend->canEditExpense($e, $m)], model(MaintenanceExpenseModel::class)->forMaintenance($id)) : [],
            'allow' => ['work' => $svc->canWork($m), 'accept' => $svc->canAccept($m), 'plan' => $svc->canPlan($m), 'review' => $svc->canReview($m), 'correct' => $svc->canCorrect($m), 'expense' => $spend->canAddExpense($m), 'order' => ! $order && service('workOrders')->canCreate($m),
                'request' => $request && service('maintenanceRequests')->canView($request), 'ticket' => $ticket && service('tickets')->canView($ticket)],
            'inspections' => model(MaintenanceInspectionModel::class)->search([])->where('maintenance_inspections.maintenance_id', $id)->findAll(), 'assignments' => model(MaintenanceAssignmentModel::class)->forMaintenance($id), 'history' => model(MaintenanceHistoryModel::class)->of('maintenance_id', $id),
            'files' => model(MaintenanceModel::class)->files($id, false), 'order' => $order,
            'workload' => $svc->canPlan($m) ? service('maintenanceDashboard')->workload() : [], 'canUseParts' => $parts, 'stock' => $parts ? model(SparePartUsageModel::class)->available((int) $m['branch_id']) : [],
            'templates' => service('inspections')->canAttach($m) ? model(MaintenanceChecklistModel::class)->options() : null,
        ]);
    }

    public function create()
    {
        $ticket = null;
        if ($ticketId = (int) $this->request->getGet('ticket')) {
            $ticket = $this->must(model(TicketModel::class)->detailed()->where('tickets.id', $ticketId)->first());
            $this->must($ticket['asset_id'] && (service('tickets')->isAssignee($ticket) || service('tickets')->isManager($ticket)));
        }
        $this->must($ticket || can('maintenance.manage'));
        $date = (string) $this->request->getGet('date');

        return $this->ok(['ticket' => $ticket, 'assets' => $ticket ? [] : model(AssetModel::class)->choices(), 'asset' => (int) $this->request->getGet('asset'), 'date' => is_date($date) ? $date : null,
            'technicians' => can('maintenance.manage') ? model(UserModel::class)->withPermission('maintenance.work') : [], 'templates' => model(MaintenanceChecklistModel::class)->options()]);
    }

    public function store()
    {
        $data = $this->check([
            'asset_id'            => ['Asset', 'required|is_not_unique[assets.id]'],
            'ticket_id'           => ['Ticket', 'permit_empty|is_not_unique[tickets.id]'],
            'maintenance_type'    => ['Type', 'required|in_list[' . implode(',', config('Aaib')->maintenanceTypes) . ']'],
            'priority'            => ['Priority', 'required|in_list[' . implode(',', config('Aaib')->ticketPriorities) . ']'],
            'problem_description' => ['Description', 'required|max_length[5000]'],
            'technician_id'       => ['Technician', 'permit_empty|is_not_unique[users.id]'],
            'scheduled_date'      => ['Scheduled date', 'permit_empty|valid_date[Y-m-d]'],
            'start_time'          => ['Start time', 'permit_empty|valid_date[H:i]'],
            'end_time'            => ['End time', 'permit_empty|valid_date[H:i]'],
            'expected_completion' => ['Expected completion', 'permit_empty|valid_date[Y-m-d]'],
            'template_id'         => ['Checklist', 'permit_empty|is_not_unique[maintenance_checklist_templates.id]'],
            'instructions'        => ['Instructions', 'permit_empty|max_length[1000]'],
        ]);
        $options = ['template_id' => $data['template_id'], 'instructions' => $data['instructions'], 'lines' => $this->lines('checklist'), 'distinct' => $this->post('distinct') === '1'];
        unset($data['template_id'], $data['instructions']);

        return $this->act(fn () => service('maintenance')->create($data, $options), 'Maintenance created.', static fn ($id) => 'maintenance/' . $id);
    }

    public function status(int $id)
    {
        $this->record($id);

        return $this->act(fn () => service('maintenance')->changeStatus($id, $this->post('status'), mb_substr($this->post('note'), 0, 500)), 'Maintenance status updated.');
    }

    public function note(int $id)
    {
        $this->record($id);

        return $this->act(fn () => service('maintenance')->addNote($id, mb_substr($this->post('note'), 0, 1000), $this->uploads('files')), 'Progress recorded.');
    }

    public function settings()
    {
        return $this->ok(['s' => array_combine($keys = ['currency', 'maintenance_reminder_days', 'maintenance_job_limit', 'maintenance_follow_up', 'maintenance_follow_up_category'], array_map('setting', $keys)), 'categories' => model(TicketCategoryModel::class)->options()]);
    }

    public function saveSettings()
    {
        $data = $this->check([
            'currency'                       => ['Currency', 'required|alpha|exact_length[3]'],
            'maintenance_reminder_days'      => ['Reminder period', 'required|is_natural_no_zero|less_than_equal_to[90]'],
            'maintenance_job_limit'          => ['Open jobs', 'required|is_natural_no_zero|less_than_equal_to[100]'],
            'maintenance_follow_up'          => ['Failed inspections', 'required|in_list[manual,request,ticket]'],
            'maintenance_follow_up_category' => ['Ticket category', 'permit_empty|is_not_unique[ticket_categories.id]'],
        ]);
        $data['currency'] = strtoupper($data['currency']);

        return $this->act(static function () use ($data) {
            if ($data['maintenance_follow_up'] === 'ticket' && ! $data['maintenance_follow_up_category']) {
                throw new \App\Exceptions\BusinessException('Choose the category for the tickets.');
            }
            service('settings')->save(array_map('strval', $data));
        }, 'Maintenance settings saved.');
    }
}
