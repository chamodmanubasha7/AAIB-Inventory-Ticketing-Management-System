<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\MaintenanceChecklistModel;
use App\Models\MaintenanceHistoryModel;
use App\Models\MaintenanceModel;
use App\Models\MaintenanceScheduleModel;
use App\Models\UserModel;

class MaintenanceScheduleController extends BaseController
{
    public function index()
    {
        $f = $this->filters('status', 'type', 'branch_id', 'technician_id');

        return $this->ok(['f' => $f, 'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [], 'technicians' => model(UserModel::class)->withPermission('maintenance.work')] + $this->paged(model(MaintenanceScheduleModel::class)->search($f)));
    }

    /** Month view of planned jobs and of the coming dates of schedules. */
    public function calendar()
    {
        $f     = $this->filters('month', 'type', 'branch_id', 'technician_id', 'asset_id');
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $f['month']) ? $f['month'] : date('Y-m');
        $first = $month . '-01';
        $last  = date('Y-m-t', strtotime($first));
        $days  = $seen = [];
        foreach (model(MaintenanceModel::class)->search(array_diff_key($f, ['sort' => 1, 'dir' => 1]) + ['sort' => 'date'])->where('maintenance_records.scheduled_date >=', $first)->where('maintenance_records.scheduled_date <=', $last)->where('maintenance_records.status !=', 'cancelled')->orderBy('maintenance_records.start_time')->findAll(1000) as $m) {
            $days[$m['scheduled_date']][] = ['job' => $this->jobs([$m])[0]];
        }
        if (can('maintenance.view', 'maintenance.manage')) {
            $schedules = model(MaintenanceScheduleModel::class)->search(array_diff_key($f, ['sort' => 1, 'dir' => 1]) + ['status' => 'active'])->where('maintenance_schedules.next_due_date <=', $last)->findAll(1000);
            foreach ($schedules ? db_connect()->table('maintenance_records')->select('schedule_id, occurrence_date')->whereIn('schedule_id', array_column($schedules, 'id'))->where('occurrence_date >=', $first)->where('occurrence_date <=', $last)->get()->getResultArray() : [] as $o) {
                $seen[$o['schedule_id'] . $o['occurrence_date']] = true;
            }
            foreach ($schedules as $s) {
                foreach (service('maintenanceSchedules')->dates($s, max($first, $s['next_due_date']), $last) as $d) {
                    if (! isset($seen[$s['id'] . $d])) {
                        $days[$d][] = ['schedule' => $s];
                    }
                }
            }
        }
        $months = [];
        for ($i = -12; $i <= 12; $i++) {
            $t                      = strtotime("first day of {$i} months");
            $months[date('Y-m', $t)] = date('F Y', $t);
        }
        $months += [$month => date('F Y', strtotime($first))];
        ksort($months);

        return $this->ok(['f' => ['month' => $month] + $f, 'first' => $first, 'days' => $days, 'months' => $months, 'assets' => can('assets.view') ? model(AssetModel::class)->choices() : [], 'branches' => can('maintenance.view') && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [], 'technicians' => can('maintenance.view') ? model(UserModel::class)->withPermission('maintenance.work') : []]);
    }

    private function schedule(int $id): array
    {
        return $this->must(model(MaintenanceScheduleModel::class)->search([])->where('maintenance_schedules.id', $id)->first());
    }

    public function show(int $id)
    {
        $s    = $this->schedule($id);
        $from = max(date('Y-m-d'), (string) $s['next_due_date']);

        return $this->ok(['s' => $s, 'dates' => $s['status'] === 'active' && $s['next_due_date'] ? service('maintenanceSchedules')->dates($s, $from, '9999-12-31', 6) : [], 'history' => model(MaintenanceHistoryModel::class)->of('schedule_id', $id),
            'jobs' => $this->jobs(model(MaintenanceModel::class)->detailed()->where('maintenance_records.schedule_id', $id)->orderBy('maintenance_records.id', 'DESC')->findAll(50))]);
    }

    public function create()
    {
        return $this->form(null);
    }

    public function edit(int $id)
    {
        $s = $this->schedule($id);
        $this->must(in_array($s['status'], ['active', 'paused'], true));

        return $this->form($s);
    }

    private function form(?array $s)
    {
        return $this->ok(['s' => $s, 'assets' => model(AssetModel::class)->choices([], [], $s['asset_id'] ?? null), 'technicians' => model(UserModel::class)->withPermission('maintenance.work'), 'templates' => model(MaintenanceChecklistModel::class)->options('name', $s['template_id'] ?? null), 'asset' => (int) $this->request->getGet('asset')]);
    }

    public function store()
    {
        return $this->save(null);
    }

    public function update(int $id)
    {
        $this->schedule($id);

        return $this->save($id);
    }

    private function save(?int $id)
    {
        $data = $this->check([
            'asset_id'         => ['Asset', 'required|is_not_unique[assets.id]'],
            'title'            => ['Title', 'required|max_length[150]'],
            'description'      => ['Description', 'permit_empty|max_length[5000]'],
            'maintenance_type' => ['Type', 'required|in_list[preventive,inspection]'],
            'priority'         => ['Priority', 'required|in_list[' . implode(',', config('Aaib')->ticketPriorities) . ']'],
            'recurrence'       => ['Repeats', 'required|in_list[' . implode(',', array_keys(config('Aaib')->recurrences)) . ']'],
            'interval_days'    => ['Number of days', 'permit_empty|is_natural_no_zero|less_than_equal_to[3650]'],
            'start_date'       => ['First date', 'required|valid_date[Y-m-d]'],
            'end_date'         => ['Last date', 'permit_empty|valid_date[Y-m-d]'],
            'start_time'       => ['Start time', 'permit_empty|valid_date[H:i]'],
            'end_time'         => ['End time', 'permit_empty|valid_date[H:i]'],
            'technician_id'    => ['Technician', 'permit_empty|is_not_unique[users.id]'],
            'template_id'      => ['Checklist', 'permit_empty|is_not_unique[maintenance_checklist_templates.id]'],
            'instructions'     => ['Instructions', 'permit_empty|max_length[1000]'],
        ]);

        return $this->act(static fn () => service('maintenanceSchedules')->save($id, $data), 'Schedule saved.', $id ? 'maintenance/schedules/' . $id : static fn ($id) => 'maintenance/schedules/' . $id);
    }

    public function status(int $id)
    {
        $this->schedule($id);
        $status = $this->post('status');

        return $this->act(fn () => service('maintenanceSchedules')->setStatus($id, $status, mb_substr($this->post('note'), 0, 500)), ['active' => 'Schedule resumed.', 'paused' => 'Schedule paused.'][$status] ?? 'Schedule cancelled.');
    }

    public function generate()
    {
        return $this->act(static fn () => service('maintenanceSchedules')->generateDue(service('auth')->branchScope()),
            static fn ($n) => 'Schedules checked. ' . ($n ? "{$n} maintenance job(s) created." : 'Nothing is due within the reminder period.'));
    }
}
