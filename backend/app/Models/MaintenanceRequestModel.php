<?php

namespace App\Models;

class MaintenanceRequestModel extends BaseModel
{
    protected $table         = 'maintenance_requests';
    protected $allowedFields = ['review_note']; // written through MaintenanceRequestService

    protected array $sortable = ['no' => 'maintenance_requests.id', 'asset' => 'a.asset_code', 'priority' => 'maintenance_requests.priority', 'status' => 'maintenance_requests.status', 'date' => 'maintenance_requests.requested_date'];

    protected string $defaultSort = 'maintenance_requests.id DESC';

    public function detailed(): static
    {
        return $this->select('maintenance_requests.*, a.asset_code, a.name asset_name, a.status asset_status, b.name branch_name, d.name department_name, u.full_name requester_name, u.employee_no requester_no, rv.full_name reviewer_name, tk.ticket_no, i.inspection_no, m.id maintenance_id, m.maintenance_no, m.status maintenance_status, m.scheduled_date, m.started_at, m.completed_at, t.full_name technician_name')
            ->join('assets a', 'a.id = maintenance_requests.asset_id')->join('branches b', 'b.id = maintenance_requests.branch_id')->join('departments d', 'd.id = maintenance_requests.department_id', 'left')
            ->join('users u', 'u.id = maintenance_requests.requester_id')->join('users rv', 'rv.id = maintenance_requests.reviewed_by', 'left')->join('tickets tk', 'tk.id = maintenance_requests.ticket_id', 'left')
            ->join('maintenance_inspections i', 'i.id = maintenance_requests.inspection_id', 'left')->join('maintenance_records m', 'm.request_id = maintenance_requests.id', 'left')->join('users t', 't.id = m.technician_id', 'left');
    }

    /** Mirrors MaintenanceRequestService::canView(). */
    public function visible(): static
    {
        $auth = service('auth');
        if (! $auth->can('maintenance.view', 'maintenance.manage', 'maintenance.approve')) {
            return $this->where('maintenance_requests.requester_id', $auth->id());
        }

        if ($auth->viewedBranch() !== null) {
            return $this->where('maintenance_requests.branch_id', $auth->viewedBranch());
        }

        return $auth->branchScope() === null ? $this : $this->groupStart()->where('maintenance_requests.branch_id', $auth->branchScope())->orWhere('maintenance_requests.requester_id', $auth->id())->groupEnd();
    }

    public function search(array $f): static
    {
        $this->detailed()->visible();
        match ($f['view'] ?? '') {
            'mine'    => $this->where('maintenance_requests.requester_id', service('auth')->id()),
            'pending' => $this->whereIn('maintenance_requests.status', ['submitted', 'under_review']),
            default   => null,
        };

        return $this->matching($f['q'] ?? '', ['maintenance_requests.request_no', 'maintenance_requests.problem_description', 'm.maintenance_no', 'a.asset_code', 'a.name', 'tk.ticket_no', 'u.full_name'])
            ->state($f['status'] ?? '', 'maintenance_requests.status', config('Aaib')->maintenanceRequestOpen)
            ->exact($f, ['type' => 'maintenance_requests.maintenance_type', 'priority' => 'maintenance_requests.priority', 'branch_id' => 'maintenance_requests.branch_id', 'department_id' => 'maintenance_requests.department_id'])
            ->period($f, 'maintenance_requests.created_at')->sorted($f);
    }

    public function files(int $id): array
    {
        return $this->db->table('maintenance_attachments')->where('request_id', $id)->orderBy('id')->get()->getResultArray();
    }
}
