<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Concerns\FindsTicket;
use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\DepartmentModel;
use App\Models\MaintenanceModel;
use App\Models\MaintenanceRequestModel;
use App\Models\TicketAssignmentModel;
use App\Models\TicketAttachmentModel;
use App\Models\TicketCategoryModel;
use App\Models\TicketCommentModel;
use App\Models\TicketHistoryModel;
use App\Models\TicketModel;
use App\Models\TicketSlaModel;
use App\Models\UserModel;

/** Tickets themselves. Assignments, comments, files, feedback and rules have their own controllers. */
class TicketController extends BaseController
{
    use FindsTicket;

    public function dashboard()
    {
        $f       = $this->period();
        $d       = service('ticketDashboard');
        $counts  = $d->counts();
        $oversee = can('tickets.view', 'tickets.assign');
        $data    = ['f' => $f, 'n' => $counts, 'recent' => $d->list([]), 'updated' => $d->list(['sort' => 'updated', 'dir' => 'desc']), 'oversee' => $oversee];
        if ($oversee || can('tickets.inventory')) {
            $data['charts'] = [
                chart('Tickets by status', 'bar', $d->byStatus($counts), 'No tickets yet.'), chart('Tickets by priority', 'bar', $d->byPriority(), 'No tickets yet.'),
                chart('Tickets by category', 'hbar', $d->byCategory(), 'No tickets yet.'),
                service('auth')->branchScope() === null ? chart('Tickets by branch', 'hbar', $d->byBranch(), 'No tickets yet.') : null,
            ];
            $data['monthly']  = [chart('Tickets created and resolved each month', 'line', $d->monthly($f['from'], $f['to']), 'No tickets in this period.'), chart('Average time to resolve (hours)', 'line', $d->resolutionTrend($f['from'], $f['to']), 'No ticket was resolved in this period.', 'calculated')];
            $data['critical'] = $d->list(['priority' => 'critical', 'status' => 'open']);
            $data['overdue']  = $d->list(['view' => 'overdue', 'sort' => 'due', 'dir' => 'asc']);
        }
        if ($oversee) {
            $data['unassigned'] = $d->list(['view' => 'unassigned']);
            $data['workload']   = chart('Technician workload', 'hbar', $d->workloadChart($d->workload()), 'No technician has an open ticket.');
        }
        if (can('tickets.work')) {
            $data['assigned'] = $d->list(['view' => 'assigned', 'status' => 'open']);
        }

        return $this->ok($data);
    }

    public function index()
    {
        $f       = $this->filters('status', 'priority', 'category_id', 'branch_id', 'department_id', 'technician_id', 'asset_id', 'view', 'from', 'to', 'due_from', 'due_to');
        $oversee = can('tickets.view', 'tickets.assign');

        return $this->ok([
            'f' => $f, 'oversee' => $oversee, 'categories' => model(TicketCategoryModel::class)->options(), 'departments' => model(DepartmentModel::class)->options(),
            'branches' => ($oversee || can('tickets.inventory')) && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [],
            'technicians' => $oversee ? model(UserModel::class)->withPermission('tickets.work') : [],
        ] + $this->paged(model(TicketModel::class)->search($f)));
    }

    public function show(int $id)
    {
        $t         = $this->ticket($id);
        $svc       = service('tickets');
        $internal  = $svc->seesInternal($t);
        $canAssign = $svc->canAssign($t);

        return $this->ok([
            't' => $t, 'internal' => $internal, 'busy' => (bool) service('maintenance')->openForTicket($id), // one open request or job per ticket
            'allow' => ['comment' => $svc->canComment($t), 'accept' => $svc->canAccept($t), 'edit' => $svc->canEdit($t), 'isAssignee' => $svc->isAssignee($t), 'isManager' => $svc->isManager($t), 'giveFeedback' => $svc->canGiveFeedback($t)],
            'sla' => ['response' => service('sla')->state($t['response_due_at'], $t['first_response_at']), 'resolution' => service('sla')->state($t['resolution_due_at'], $t['resolved_at'])], 'next' => $svc->nextStatuses($t),
            'comments' => model(TicketCommentModel::class)->forTicket($id, $internal), 'attachments' => model(TicketAttachmentModel::class)->forTicket($id, $internal),
            'history' => model(TicketHistoryModel::class)->forTicket($id), 'assignments' => $internal ? model(TicketAssignmentModel::class)->forTicket($id) : [],
            'canAssign' => $canAssign, 'technicians' => $canAssign ? service('ticketDashboard')->workload() : [],
            'requests' => $this->readable(model(MaintenanceRequestModel::class)->detailed()->where('maintenance_requests.ticket_id', $id)->findAll(), 'maintenanceRequests', ['id', 'request_no', 'maintenance_id', 'maintenance_type', 'requested_date', 'status']),
            'maintenance' => $this->readable(model(MaintenanceModel::class)->detailed()->where('maintenance_records.ticket_id', $id)->findAll(), 'maintenance', ['id', 'maintenance_no', 'maintenance_type', 'technician_name', 'scheduled_date', 'completed_at', 'result', 'status']),
            'earlier' => $t['asset_id'] ? model(TicketModel::class)->ofAsset((int) $t['asset_id'], $id) : [],
        ]);
    }

    /** Only what the ticket shows of the linked maintenance, and whether the user may open it. */
    private function readable(array $rows, string $service, array $keys): array
    {
        return array_map(static fn ($r) => array_intersect_key($r, array_flip($keys)) + ['readable' => service($service)->canView($r)], $rows);
    }

    /** History of all visible tickets. */
    public function history()
    {
        $f = $this->filters('event', 'status', 'branch_id', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []] + $this->paged(model(TicketHistoryModel::class)->search($f)));
    }

    public function create()
    {
        return $this->form(null);
    }

    public function edit(int $id)
    {
        $t = $this->ticket($id);
        $this->must(service('tickets')->canEdit($t));

        return $this->form($t);
    }

    private function form(?array $t)
    {
        return $this->ok([
            't' => $t, 'categories' => model(TicketCategoryModel::class)->options('name', $t['category_id'] ?? null), 'assets' => model(AssetModel::class)->forTicket($t['asset_id'] ?? null),
            'asset' => (int) $this->request->getGet('asset'), 'policies' => model(TicketSlaModel::class)->byPriority(), 'ownPriority' => ! $t || service('tickets')->isRequester($t),
        ]);
    }

    private function input(bool $withPriority): array
    {
        return $this->check([
            'subject'     => ['Subject', 'required|min_length[5]|max_length[200]'],
            'description' => ['Problem description', 'required|max_length[5000]'],
            'category_id' => ['Category', 'required|is_not_unique[ticket_categories.id]'],
            'asset_id'    => ['Related equipment', 'permit_empty|is_not_unique[assets.id]'],
        ] + ($withPriority ? ['priority' => ['Priority', 'required|in_list[' . implode(',', config('Aaib')->ticketPriorities) . ']']] : []));
    }

    public function store()
    {
        $data = $this->input(true);

        return $this->act(fn () => service('tickets')->create($data, $this->uploads('files')), 'Your ticket was submitted. You will be notified about the progress.', static fn ($id) => 'tickets/' . $id);
    }

    public function update(int $id)
    {
        $data = $this->input(service('tickets')->isRequester($this->ticket($id)));

        return $this->act(static fn () => service('tickets')->edit($id, $data), 'Ticket saved.', 'tickets/' . $id);
    }

    public function status(int $id)
    {
        $this->ticket($id);

        return $this->act(fn () => service('tickets')->changeStatus($id, $this->post('status'), mb_substr($this->post('note'), 0, 5000), $this->post('waiting_for')), 'Ticket status updated.');
    }

    /** Priority and due date */
    public function plan(int $id)
    {
        $this->ticket($id);

        return $this->act(fn () => service('tickets')->plan($id, $this->post('priority'), $this->post('due_at'), mb_substr($this->post('reason'), 0, 400)), 'Ticket plan updated.');
    }
}
