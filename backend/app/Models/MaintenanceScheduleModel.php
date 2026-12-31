<?php

namespace App\Models;

class MaintenanceScheduleModel extends BaseModel
{
    protected $table         = 'maintenance_schedules';
    protected $allowedFields = ['title']; // written through MaintenanceScheduleService

    protected array $sortable = ['title' => 'maintenance_schedules.title', 'asset' => 'a.asset_code', 'due' => 'maintenance_schedules.next_due_date'];

    protected string $defaultSort = 'maintenance_schedules.status ASC, maintenance_schedules.next_due_date ASC';

    public function search(array $f): static
    {
        return $this->select('maintenance_schedules.*, a.asset_code, a.name asset_name, a.branch_id, b.name branch_name, t.full_name technician_name, ct.name template_name, u.full_name creator_name')
            ->join('assets a', 'a.id = maintenance_schedules.asset_id')->join('branches b', 'b.id = a.branch_id')->join('users t', 't.id = maintenance_schedules.technician_id', 'left')
            ->join('maintenance_checklist_templates ct', 'ct.id = maintenance_schedules.template_id', 'left')->join('users u', 'u.id = maintenance_schedules.created_by')
            ->scoped('a.branch_id')->matching($f['q'] ?? '', ['maintenance_schedules.schedule_no', 'maintenance_schedules.title', 'a.asset_code', 'a.name', 't.full_name'])
            ->exact($f, ['status' => 'maintenance_schedules.status', 'type' => 'maintenance_schedules.maintenance_type', 'branch_id' => 'a.branch_id', 'technician_id' => 'maintenance_schedules.technician_id', 'asset_id' => 'maintenance_schedules.asset_id'])->sorted($f);
    }
}
