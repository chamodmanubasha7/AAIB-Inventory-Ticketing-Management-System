<?php

namespace App\Models\Concerns;

/** Limits a query that contains the table "tickets" to what the user may see. Mirrors TicketService::canView(). */
trait SeesTickets
{
    public function visible(): static
    {
        $auth  = service('auth');
        $scope = $auth->branchScope();
        if ($auth->viewedBranch() !== null) {
            $this->where('tickets.branch_id', $scope);
            $scope = null;
        }
        $sees  = $auth->can('tickets.view', 'tickets.assign');
        if ($sees && $scope === null) {
            return $this;
        }
        $this->groupStart()->where('tickets.requester_id', (int) $auth->id());
        if ($auth->can('tickets.work')) {
            $this->orWhere('tickets.technician_id', (int) $auth->id());
        }
        if ($sees) {
            $this->orWhere('tickets.branch_id', $scope);
        } elseif ($auth->can('tickets.inventory')) {
            $this->orGroupStart()->where('tickets.asset_id IS NOT NULL');
            if ($scope !== null) {
                $this->where('tickets.branch_id', $scope);
            }
            $this->groupEnd();
        }

        return $this->groupEnd();
    }
}
