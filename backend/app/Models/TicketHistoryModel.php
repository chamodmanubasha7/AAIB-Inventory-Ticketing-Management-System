<?php

namespace App\Models;

use App\Models\Concerns\SeesTickets;

/** Read-only. TicketService is the only writer, and entries are never changed. */
class TicketHistoryModel extends BaseModel
{
    use SeesTickets;

    protected $table         = 'ticket_history';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    protected string $defaultSort = 'ticket_history.id DESC';

    public const EVENTS = ['status' => 'Status', 'assignment' => 'Assignment', 'priority' => 'Priority', 'due_date' => 'Due date', 'feedback' => 'Feedback', 'maintenance' => 'Maintenance'];

    public function forTicket(int $id): array
    {
        return $this->select('ticket_history.*, u.full_name')->join('users u', 'u.id = ticket_history.user_id', 'left')->where('ticket_id', $id)->orderBy('ticket_history.id', 'DESC')->findAll();
    }

    public function search(array $f): static
    {
        return $this->select('ticket_history.*, u.full_name, tickets.ticket_no, tickets.subject')->join('tickets', 'tickets.id = ticket_history.ticket_id')->join('users u', 'u.id = ticket_history.user_id', 'left')
            ->visible()->matching($f['q'] ?? '', ['tickets.ticket_no', 'tickets.subject', 'ticket_history.note', 'u.full_name'])
            ->exact($f, ['event' => 'ticket_history.event', 'status' => 'ticket_history.to_status', 'branch_id' => 'tickets.branch_id'])->period($f, 'ticket_history.created_at')->sorted($f);
    }
}
