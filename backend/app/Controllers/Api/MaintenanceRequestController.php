<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\MaintenanceHistoryModel;
use App\Models\MaintenanceRequestModel;
use App\Models\TicketModel;

class MaintenanceRequestController extends BaseController
{
    public function index()
    {
        $f       = $this->filters('view', 'status', 'type', 'priority', 'branch_id', 'from', 'to');
        $oversee = can('maintenance.view', 'maintenance.manage', 'maintenance.approve');

        return $this->ok(['f' => $f, 'oversee' => $oversee, 'branches' => $oversee && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []] + $this->paged(model(MaintenanceRequestModel::class)->search($f)));
    }

    private function record(int $id): array
    {
        $r = $this->must(model(MaintenanceRequestModel::class)->detailed()->where('maintenance_requests.id', $id)->first());
        $this->must(service('maintenanceRequests')->canView($r));

        return $r;
    }

    public function show(int $id)
    {
        $r = $this->record($id);

        $svc = service('maintenanceRequests');

        return $this->ok(['r' => $r, 'allow' => ['edit' => $svc->canEdit($r), 'cancel' => $svc->canCancel($r), 'comment' => $svc->canComment($r), 'review' => $svc->canReview($r)], 'history' => model(MaintenanceHistoryModel::class)->of('request_id', $id), 'files' => model(MaintenanceRequestModel::class)->files($id)]);
    }

    public function create()
    {
        $ticket = null;
        if ($ticketId = (int) $this->request->getGet('ticket')) {
            $ticket = $this->must(model(TicketModel::class)->detailed()->where('tickets.id', $ticketId)->first());
            $this->must($ticket['asset_id'] && service('tickets')->canView($ticket));
        }

        return $this->ok(['r' => null, 'ticket' => $ticket, 'assets' => model(AssetModel::class)->forTicket(), 'asset' => (int) $this->request->getGet('asset')]);
    }

    public function edit(int $id)
    {
        $r = $this->record($id);
        $this->must(service('maintenanceRequests')->canEdit($r));

        return $this->ok(['r' => $r, 'ticket' => null, 'assets' => [], 'asset' => 0]);
    }

    private function input(bool $new): array
    {
        return $this->check(($new ? ['asset_id' => ['Equipment', 'required|is_not_unique[assets.id]'], 'ticket_id' => ['Ticket', 'permit_empty|is_not_unique[tickets.id]']] : []) + [
            'maintenance_type'    => ['Type', 'required|in_list[' . implode(',', config('Aaib')->maintenanceTypes) . ']'],
            'priority'            => ['Priority', 'required|in_list[' . implode(',', config('Aaib')->ticketPriorities) . ']'],
            'problem_description' => ['Problem', 'required|min_length[5]|max_length[5000]'],
            'requested_date'      => ['Requested date', 'permit_empty|valid_date[Y-m-d]'],
        ]);
    }

    public function store()
    {
        $data = $this->input(true);

        return $this->act(fn () => service('maintenanceRequests')->submit($data, $this->uploads('files'), $this->post('distinct') === '1'), 'Request submitted. You will be notified about the decision.', static fn ($id) => 'maintenance/requests/' . $id);
    }

    public function update(int $id)
    {
        $this->record($id);
        $data = $this->input(false);

        return $this->act(fn () => service('maintenanceRequests')->edit($id, $data, $this->post('distinct') === '1'), 'Request saved.', 'maintenance/requests/' . $id);
    }

    public function startReview(int $id)
    {
        $this->record($id);

        return $this->act(static fn () => service('maintenanceRequests')->startReview($id), 'Review started.');
    }

    public function approve(int $id)
    {
        return $this->decide($id, true);
    }

    public function reject(int $id)
    {
        return $this->decide($id, false);
    }

    private function decide(int $id, bool $approve)
    {
        $this->record($id);
        $note    = mb_substr($this->post('note'), 0, 500);

        return $this->act(static fn () => service('maintenanceRequests')->decide($id, $approve ? 'approved' : 'rejected', $note), $approve ? 'Request approved. Plan the date and the technician next.' : 'Request rejected.',
            static fn ($job) => $job && can('maintenance.manage') ? 'maintenance/' . $job : 'maintenance/requests/' . $id);
    }

    public function cancel(int $id)
    {
        $this->record($id);

        return $this->act(fn () => service('maintenanceRequests')->cancel($id, mb_substr($this->post('note'), 0, 500)), 'Request cancelled.');
    }

    public function comment(int $id)
    {
        $this->record($id);

        return $this->act(fn () => service('maintenanceRequests')->comment($id, mb_substr($this->post('comment'), 0, 1000), $this->uploads('files')), 'Comment added.');
    }
}
