<?php

namespace App\Models;

class TicketAssignmentModel extends BaseModel
{
    protected $table         = 'ticket_assignments';
    protected $allowedFields = ['note']; // written through TicketService
    protected $useTimestamps = false;

    public function forTicket(int $id): array
    {
        return $this->select('ticket_assignments.*, t.full_name technician_name, u.full_name assigner_name')->join('users t', 't.id = technician_id')->join('users u', 'u.id = assigned_by')
            ->where('ticket_id', $id)->orderBy('ticket_assignments.id', 'DESC')->findAll();
    }
}
