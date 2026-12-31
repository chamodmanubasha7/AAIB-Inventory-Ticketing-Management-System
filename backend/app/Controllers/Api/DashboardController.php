<?php

namespace App\Controllers\Api;

use App\Models\AllocationModel;
use App\Models\AssetHistoryModel;
use App\Models\AuditLogModel;
use App\Models\MaintenanceRequestModel;
use App\Models\NotificationModel;
use App\Models\ReturnModel;
use App\Models\TicketHistoryModel;
use App\Services\DashboardService;

/** Builds the dashboard from blocks; the permissions of the role decide which blocks appear. */
class DashboardController extends BaseController
{
    public function index()
    {
        $f         = $this->period();
        $d         = new DashboardService();
        $data      = ['f' => $f, 'charts' => [], 'unread' => service('notifier')->summary()];
        $oversight = can('assets.view') || can('tickets.view');
        $data['oversight'] = $oversight;

        if (can('users.view')) {
            $data['org'] = $d->organisation();
        }
        if (can('assets.view')) {
            $assets = $d->assets();
            $data += ['assets' => $assets, 'attention' => $d->attention(! can('assets.manage')), 'warranties' => can('assets.manage') ? service('inventory')->warranties() : null];
            $data['charts'][] = chart('Assets by status', 'doughnut', $d->assetStatusChart($assets), 'No assets registered yet.');
        }
        if (can('tickets.view')) {
            $t     = service('ticketDashboard');
            $data += ['tickets' => $t->counts(), 'hours' => $t->averageHours(), 'criticalTickets' => $t->list(['priority' => 'critical', 'status' => 'open'], 5), 'recentTickets' => $t->list([], 5)];
            $data['charts'][] = chart('Tickets created and resolved', 'line', $t->monthly($f['from'], $f['to']), 'No tickets in this period.');
            $data['charts'][] = chart('Open tickets by category', 'hbar', $d->openByCategoryChart(), 'No open tickets.');
        }
        if (can('stock.view')) {
            $data += ['stock' => service('inventory')->stockCards(), 'low' => $d->lowStock()];
            $data['charts'][] = chart('Units received and issued', 'line', service('inventory')->movements($f['from'], $f['to']), 'No stock movements in this period.');
            $data['transactions'] = $d->recentTransactions();
        }
        if (can('assets.view') && service('auth')->branchScope() === null) {
            $data['charts'][] = chart('Assets by branch', 'hbar', service('inventory')->byBranch(), 'No assets registered yet.');
        }
        if (can('requests.view')) {
            $data += ['pendingRequests' => $d->pendingRequests(), 'pendingReturns' => $d->pendingReturns(), 'openRequests' => $d->openRequests()];
        }
        if (can('allocations.view')) {
            $data['allocations'] = model(AllocationModel::class)->search([])->findAll(5);
        }
        if (can('maintenance.view')) {
            $m     = service('maintenanceDashboard');
            $n     = $m->counts([]);
            $span  = ['from' => $f['from'], 'to' => $f['to']];
            $data += ['maintenance' => $n, 'upcoming' => $this->jobs($d->upcomingMaintenance()), 'cost' => can('maintenance.costs') ? $m->totalCost($span) : null];
            $data['charts'][] = chart('Maintenance by type', 'doughnut', $m->byType($n), 'No maintenance yet.');
            if (can('maintenance.costs')) {
                $data['charts'][] = chart('Maintenance cost by month', 'line', $m->costTrend($span), 'No cost in this period.');
            }
        }
        if (can('tickets.work', 'maintenance.work') && ! can('users.manage')) {
            $data += ['tech' => $d->technician(), 'techTickets' => $d->recentTickets(['view' => 'assigned', 'status' => 'open']), 'techJobs' => $this->jobs($d->upcomingMaintenance(true))];
        }
        if (can('audit.view')) {
            $data['activity'] = model(AuditLogModel::class)->search([])->findAll(8);
        }
        // People who only check, such as auditors, see what happened instead of what is to be done.
        if (can('audit.view') && ! can('users.manage')) {
            $data += [
                'assetHistory' => model(AssetHistoryModel::class)->search([])->findAll(6), 'returns' => model(ReturnModel::class)->search([])->findAll(5),
                'ticketHistory' => can('tickets.view') ? model(TicketHistoryModel::class)->search([])->findAll(6) : null, 'maintenanceHistory' => can('maintenance.view') ? service('maintenanceDashboard')->recent([]) : null,
            ];
        }
        if (! $oversight) {
            $data += [
                'mine' => $d->mine(), 'myRequests' => $d->myRequests(), 'myTickets' => $d->recentTickets(['view' => 'mine']), 'myActivity' => $d->myActivity(),
                'myAssets' => model(AllocationModel::class)->search(['mine' => '1', 'status' => 'active'])->findAll(6), 'notes' => model(NotificationModel::class)->latest(6),
                'myMaintenance' => can('maintenance.request') ? model(MaintenanceRequestModel::class)->search(['view' => 'mine'])->findAll(5) : null,
            ];
        }

        return $this->ok($data);
    }
}
