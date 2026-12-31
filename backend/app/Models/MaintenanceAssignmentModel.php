<?php

namespace App\Models;

/** Who worked on a job and when. Lines are ended, never replaced. */
class MaintenanceAssignmentModel extends BaseModel
{
    protected $table         = 'maintenance_assignments';
    protected $allowedFields = ['instructions']; // written through MaintenanceService
    protected $useTimestamps = false;

    public function forMaintenance(int $id): array
    {
        return $this->select('maintenance_assignments.*, t.full_name technician_name, u.full_name assigner_name')->join('users t', 't.id = maintenance_assignments.technician_id')->join('users u', 'u.id = maintenance_assignments.assigned_by', 'left')
            ->where('maintenance_id', $id)->orderBy('maintenance_assignments.id', 'DESC')->findAll();
    }
}
