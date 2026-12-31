<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\MaintenanceHistoryModel;
use App\Models\MaintenanceModel;
use App\Models\UserModel;
use App\Models\WorkOrderModel;

class WorkOrderController extends BaseController
{
    public function index()
    {
        $f = $this->filters('status', 'type', 'branch_id', 'technician_id', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => can('maintenance.view') && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [], 'technicians' => can('maintenance.view') ? model(UserModel::class)->withPermission('maintenance.work') : []] + $this->paged(model(WorkOrderModel::class)->search($f)));
    }

    /** @return array{0:array,1:array} order and job */
    private function order(int $id): array
    {
        $o = $this->must(model(WorkOrderModel::class)->search([])->where('maintenance_work_orders.id', $id)->first());

        return [$o, model(MaintenanceModel::class)->find($o['maintenance_id'])];
    }

    public function show(int $id)
    {
        [$o, $m] = $this->order($id);

        $svc     = service('workOrders');

        return $this->ok(['o' => $o, 'm' => $m, 'allow' => ['edit' => $svc->canEdit($o, $m), 'approve' => $svc->canApprove($o, $m)], 'files' => model(MaintenanceModel::class)->files((int) $m['id'], false), 'history' => array_values(array_filter(model(MaintenanceHistoryModel::class)->of('maintenance_id', (int) $m['id']), static fn ($h) => $h['event'] === 'work_order'))]);
    }

    public function printed(int $id)
    {
        [$o, $m] = $this->order($id);
        service('audit')->log('work_order_printed', 'maintenance', $id, $o['work_order_no']);

        return $this->ok(['o' => $o, 'm' => $m]);
    }

    private function input(): array
    {
        return $this->check(['instructions' => ['Instructions', 'required|max_length[5000]'], 'required_parts' => ['Required parts', 'permit_empty|max_length[2000]']]);
    }

    public function store(int $maintenanceId)
    {
        $this->must(service('maintenance')->canView($this->must(model(MaintenanceModel::class)->find($maintenanceId))));
        $data = $this->input();

        return $this->act(static fn () => service('workOrders')->create($maintenanceId, $data), 'Work order written. It must be approved before the work starts.', static fn ($id) => 'maintenance/work-orders/' . $id);
    }

    public function update(int $id)
    {
        $this->order($id);
        $data = $this->input();

        return $this->act(static fn () => service('workOrders')->edit($id, $data), 'Work order saved.');
    }

    public function approve(int $id)
    {
        $this->order($id);

        return $this->act(static fn () => service('workOrders')->approve($id), 'Work order approved.');
    }
}
