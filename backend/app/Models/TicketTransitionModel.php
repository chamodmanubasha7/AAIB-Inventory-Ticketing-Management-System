<?php

namespace App\Models;

/** Steps of the ticket workflow. Written through TicketWorkflowService. */
class TicketTransitionModel extends BaseModel
{
    protected $table         = 'ticket_status_transitions';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    /** In the order of the statuses, not of the alphabet. */
    public function ordered(): array
    {
        $rank = array_flip(config('Aaib')->ticketStatuses);
        $rows = $this->findAll();
        usort($rows, static fn ($a, $b) => [$rank[$a['from_status']], $rank[$a['to_status']]] <=> [$rank[$b['from_status']], $rank[$b['to_status']]]);

        return $rows;
    }
}
