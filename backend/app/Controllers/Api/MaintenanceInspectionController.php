<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\MaintenanceInspectionModel;
use App\Models\MaintenanceModel;
use App\Models\TicketCategoryModel;

class MaintenanceInspectionController extends BaseController
{
    public function index()
    {
        $f = $this->filters('outcome', 'branch_id', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => can('maintenance.view') && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []] + $this->paged(model(MaintenanceInspectionModel::class)->search($f)));
    }

    private function inspection(int $id): array
    {
        return $this->must(model(MaintenanceInspectionModel::class)->search([])->where('maintenance_inspections.id', $id)->first());
    }

    public function show(int $id)
    {
        $i = $this->inspection($id);
        $m = model(MaintenanceModel::class)->find($i['maintenance_id']);

        return $this->ok(['i' => $i, 'm' => $m, 'lines' => model(MaintenanceInspectionModel::class)->results($id), 'edit' => service('inspections')->canRecord($i, $m), 'follow' => service('inspections')->canFollowUp($i, $m), 'categories' => model(TicketCategoryModel::class)->options()]);
    }

    /** Adds a checklist to a job. */
    public function attach(int $maintenanceId)
    {
        $this->must(service('maintenance')->canView($this->must(model(MaintenanceModel::class)->find($maintenanceId))));

        return $this->act(fn () => service('inspections')->attach($maintenanceId, (int) $this->post('template_id') ?: null, $this->lines('checklist')), 'Checklist added.');
    }

    public function record(int $id)
    {
        $this->inspection($id);
        $outcomes = (array) $this->body('outcome');
        $notes    = (array) $this->body('notes');
        $answers  = [];
        foreach ($outcomes + $notes as $line => $_) {
            $answers[(int) $line] = [is_string($outcomes[$line] ?? null) ? $outcomes[$line] : null, is_string($notes[$line] ?? null) ? $notes[$line] : null];
        }
        $finish = $this->post('finish') === '1';

        return $this->act(fn () => service('inspections')->record($id, $answers, $this->post('general'), $finish), $finish ? 'Inspection completed.' : 'Answers saved.');
    }

    public function followUp(int $id)
    {
        $this->inspection($id);
        if ($this->post('kind') === 'ticket') {
            return $this->act(fn () => service('inspections')->followUpTicket($id, (int) $this->post('category_id')), 'Ticket created.', static fn ($t) => 'tickets/' . $t);
        }

        return $this->act(static fn () => service('inspections')->followUpRequest($id), 'Maintenance request created.', static fn ($r) => 'maintenance/requests/' . $r);
    }
}
