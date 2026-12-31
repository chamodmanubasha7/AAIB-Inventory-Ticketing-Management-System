<?php

namespace App\Models;

class TicketCommentModel extends BaseModel
{
    protected $table         = 'ticket_comments';
    protected $allowedFields = ['body']; // written through TicketService
    protected $useTimestamps = false;

    public function forTicket(int $id, bool $withInternal): array
    {
        $this->select('ticket_comments.*, u.full_name, r.name role_name')->join('users u', 'u.id = user_id')->join('roles r', 'r.id = u.role_id')->where('ticket_id', $id);
        if (! $withInternal) {
            $this->where('is_internal', 0);
        }

        return $this->orderBy('ticket_comments.id')->findAll();
    }
}
