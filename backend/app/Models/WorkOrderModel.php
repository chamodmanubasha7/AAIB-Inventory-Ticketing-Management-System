<?php

namespace App\Models;

class WorkOrderModel extends BaseModel
{
    protected $table         = 'maintenance_work_orders';
    protected $allowedFields = ['instructions']; // written through WorkOrderService

    protected array $sortable = ['no' => 'maintenance_work_orders.id', 'asset' => 'a.asset_code', 'date' => 'maintenance_records.scheduled_date', 'status' => 'maintenance_work_orders.status'];

    protected string $defaultSort = 'maintenance_work_orders.id DESC';

    public function search(array $f): static
    {
        $this->select('maintenance_work_orders.*, maintenance_records.maintenance_no, maintenance_records.maintenance_type, maintenance_records.priority, maintenance_records.problem_description, maintenance_records.branch_id, maintenance_records.technician_id, maintenance_records.status maintenance_status, maintenance_records.scheduled_date, maintenance_records.start_time, maintenance_records.end_time, maintenance_records.expected_completion, maintenance_records.started_at, maintenance_records.completed_at, maintenance_records.asset_id,
                a.asset_code, a.name asset_name, a.serial_number, l.name location_name, b.name branch_name, t.full_name technician_name, ap.full_name approver_name, cu.full_name creator_name')
            ->join('maintenance_records', 'maintenance_records.id = maintenance_work_orders.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('locations l', 'l.id = a.location_id', 'left')->join('branches b', 'b.id = maintenance_records.branch_id')
            ->join('users t', 't.id = maintenance_records.technician_id', 'left')->join('users ap', 'ap.id = maintenance_work_orders.approved_by', 'left')->join('users cu', 'cu.id = maintenance_work_orders.created_by');
        MaintenanceModel::limit($this);

        return $this->matching($f['q'] ?? '', ['maintenance_work_orders.work_order_no', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name', 't.full_name'])
            ->exact($f, ['status' => 'maintenance_work_orders.status', 'type' => 'maintenance_records.maintenance_type', 'branch_id' => 'maintenance_records.branch_id', 'technician_id' => 'maintenance_records.technician_id'])
            ->period($f, 'maintenance_work_orders.created_at')->sorted($f);
    }
}
