<?php

namespace App\Models;

class TicketAttachmentModel extends BaseModel
{
    protected $table         = 'ticket_attachments';
    protected $allowedFields = ['id']; // written through UploadService
    protected $useTimestamps = false;

    /** Files of internal notes are left out unless the user may read internal notes. */
    public function forTicket(int $id, bool $withInternal): array
    {
        $this->select('ticket_attachments.*, u.full_name')->join('ticket_comments c', 'c.id = ticket_attachments.comment_id', 'left')->join('users u', 'u.id = ticket_attachments.uploaded_by', 'left')->where('ticket_attachments.ticket_id', $id);
        if (! $withInternal) {
            $this->where('COALESCE(c.is_internal, 0) = 0', null, false);
        }

        return $this->orderBy('ticket_attachments.id')->findAll();
    }
}
