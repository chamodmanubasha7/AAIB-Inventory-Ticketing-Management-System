<?php

namespace App\Models;

class MaintenanceInspectionModel extends BaseModel
{
    protected $table         = 'maintenance_inspections';
    protected $allowedFields = ['notes']; // written through InspectionService

    protected array $sortable = ['no' => 'maintenance_inspections.id', 'asset' => 'a.asset_code', 'date' => 'maintenance_inspections.completed_at'];

    protected string $defaultSort = 'maintenance_inspections.id DESC';

    public function search(array $f): static
    {
        $this->select("maintenance_inspections.*, maintenance_records.maintenance_no, maintenance_records.asset_id, maintenance_records.scheduled_date, maintenance_records.status maintenance_status, a.asset_code, a.name asset_name, b.name branch_name, u.full_name inspector_name, t.full_name technician_name, rq.id follow_up_request_id, rq.request_no, tk.ticket_no,
                (SELECT COUNT(*) FROM maintenance_inspection_results r WHERE r.inspection_id = maintenance_inspections.id) questions, (SELECT COUNT(r.outcome) FROM maintenance_inspection_results r WHERE r.inspection_id = maintenance_inspections.id) answered", false)
            ->join('maintenance_records', 'maintenance_records.id = maintenance_inspections.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')
            ->join('users u', 'u.id = maintenance_inspections.inspector_id', 'left')->join('users t', 't.id = maintenance_records.technician_id', 'left')->join('maintenance_requests rq', 'rq.inspection_id = maintenance_inspections.id', 'left')->join('tickets tk', 'tk.id = maintenance_inspections.follow_up_ticket_id', 'left');
        MaintenanceModel::limit($this);
        if (($f['outcome'] ?? '') === 'open') {
            $this->where('maintenance_inspections.completed_at', null);
            $f['outcome'] = '';
        }

        return $this->matching($f['q'] ?? '', ['maintenance_inspections.inspection_no', 'maintenance_inspections.title', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name', 'u.full_name'])
            ->exact($f, ['outcome' => 'maintenance_inspections.outcome', 'branch_id' => 'maintenance_records.branch_id'])->period($f, 'maintenance_inspections.completed_at')->sorted($f);
    }

    public function results(int $id): array
    {
        return $this->db->table('maintenance_inspection_results r')->select('r.*, u.full_name')->join('users u', 'u.id = r.recorded_by', 'left')->where('inspection_id', $id)->orderBy('position')->get()->getResultArray();
    }
}
