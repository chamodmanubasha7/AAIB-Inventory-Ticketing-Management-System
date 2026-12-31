<?php

namespace App\Models;

/** Response and resolution targets, one row for each priority. Written through SlaService. */
class TicketSlaModel extends BaseModel
{
    protected $table         = 'ticket_sla_policies';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    /** @return array<string,array> priority => policy */
    public function byPriority(): array
    {
        return array_column($this->orderBy('priority')->findAll(), null, 'priority');
    }
}
