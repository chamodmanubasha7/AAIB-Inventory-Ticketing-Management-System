<?php

namespace App\Models;

/** Read-only history of requests, schedules and jobs. MaintenanceService::track() is the only writer. */
class MaintenanceHistoryModel extends BaseModel
{
    protected $table         = 'maintenance_history';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    /** @param string $owner maintenance_id, request_id or schedule_id */
    public function of(string $owner, int $id): array
    {
        return $this->select('maintenance_history.*, u.full_name')->join('users u', 'u.id = maintenance_history.user_id', 'left')->where('maintenance_history.' . $owner, $id)->orderBy('maintenance_history.id', 'DESC')->findAll(300);
    }
}
