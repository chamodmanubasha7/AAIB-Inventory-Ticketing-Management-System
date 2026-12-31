<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Concerns\FindsTicket;

class TicketAssignmentController extends BaseController
{
    use FindsTicket;

    public function workload()
    {
        $d    = service('ticketDashboard');
        $rows = $d->workload();

        return $this->ok(['rows' => $rows, 'chart' => chart('Open and overdue tickets', 'hbar', $d->workloadChart($rows), 'No technician has an open ticket.'), 'unassigned' => $d->list(['view' => 'unassigned'], 10)]);
    }

    public function assign(int $id)
    {
        $this->ticket($id);

        return $this->act(fn () => service('tickets')->assign($id, (int) $this->post('technician_id'), $this->post('note'), $this->post('due_at')), 'Ticket assigned.');
    }

    public function accept(int $id)
    {
        $this->ticket($id);

        return $this->act(static fn () => service('tickets')->accept($id), 'Assignment accepted.');
    }
}
