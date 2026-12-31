<?php

namespace App\Controllers\Api\Concerns;

use App\Models\TicketModel;

/** Loads a ticket, or answers 404 when it does not exist or the user may not see it. */
trait FindsTicket
{
    protected function ticket(int $id): array
    {
        $t = $this->must(model(TicketModel::class)->detailed()->where('tickets.id', $id)->first());
        $this->must(service('tickets')->canView($t));

        return $t;
    }
}
