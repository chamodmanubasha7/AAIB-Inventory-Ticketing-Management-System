<?php

namespace App\Models;

use App\Models\Concerns\SeesTickets;

/** Feedback of requesters. Written through TicketService; withdrawn feedback stays in the table. */
class TicketFeedbackModel extends BaseModel
{
    use SeesTickets;

    protected $table         = 'ticket_feedback';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    protected array $sortable = ['rating' => 'ticket_feedback.rating', 'date' => 'ticket_feedback.created_at'];

    protected string $defaultSort = 'ticket_feedback.id DESC';

    public function search(array $f): static
    {
        $this->select('ticket_feedback.*, tickets.ticket_no, tickets.subject, tickets.branch_id, u.full_name requester_name, t.full_name technician_name, w.full_name withdrawer_name')
            ->join('tickets', 'tickets.id = ticket_feedback.ticket_id')->join('users u', 'u.id = ticket_feedback.user_id')->join('users t', 't.id = ticket_feedback.technician_id', 'left')->join('users w', 'w.id = ticket_feedback.withdrawn_by', 'left')
            ->visible()->matching($f['q'] ?? '', ['tickets.ticket_no', 'tickets.subject', 'u.full_name', 't.full_name', 'ticket_feedback.comment'])
            ->exact($f, ['technician_id' => 'ticket_feedback.technician_id', 'branch_id' => 'tickets.branch_id', 'rating' => 'ticket_feedback.rating'])->period($f, 'ticket_feedback.created_at');
        ($f['state'] ?? '') === 'withdrawn' ? $this->where('ticket_feedback.withdrawn_at IS NOT NULL') : $this->where('ticket_feedback.withdrawn_at', null);

        return $this->sorted($f);
    }
}
