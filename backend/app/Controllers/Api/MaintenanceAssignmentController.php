<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\MaintenanceModel;

/** Technicians, their workload, and who does which job. */
class MaintenanceAssignmentController extends BaseController
{
    public function index()
    {
        $f = $this->filters('branch_id', 'availability');

        return $this->ok([
            'f' => $f, 'rows' => service('maintenanceDashboard')->workload($f), 'branches' => model(BranchModel::class)->options(),
            'unassigned' => $this->jobs(model(MaintenanceModel::class)->search(['status' => 'open'])->where('maintenance_records.technician_id', null)->findAll(15)),
        ]);
    }

    private function record(int $id): void
    {
        $this->must(service('maintenance')->canView($this->must(model(MaintenanceModel::class)->find($id))));
    }

    public function plan(int $id)
    {
        $this->record($id);
        $data = $this->check([
            'technician_id'       => ['Technician', 'permit_empty|is_not_unique[users.id]'],
            'scheduled_date'      => ['Date', 'required|valid_date[Y-m-d]'],
            'start_time'          => ['Start time', 'permit_empty|valid_date[H:i]'],
            'end_time'            => ['End time', 'permit_empty|valid_date[H:i]'],
            'expected_completion' => ['Expected completion', 'permit_empty|valid_date[Y-m-d]'],
            'priority'            => ['Priority', 'permit_empty|in_list[' . implode(',', config('Aaib')->ticketPriorities) . ']'],
            'instructions'        => ['Instructions', 'permit_empty|max_length[1000]'],
            'note'                => ['Reason', 'permit_empty|max_length[500]'],
        ]);

        return $this->act(static fn () => service('maintenance')->assign($id, $data), 'Plan saved.');
    }

    public function accept(int $id)
    {
        $this->record($id);

        return $this->act(static fn () => service('maintenance')->accept($id), 'Assignment accepted.');
    }
}
