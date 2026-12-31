<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Concerns\FindsTicket;
use App\Models\BranchModel;
use App\Models\TicketFeedbackModel;
use App\Models\UserModel;

class TicketFeedbackController extends BaseController
{
    use FindsTicket;

    public function index()
    {
        $f = $this->filters('technician_id', 'branch_id', 'rating', 'state', 'from', 'to');

        $list         = $this->paged(model(TicketFeedbackModel::class)->search($f));
        $list['rows'] = array_map(static fn ($x) => $x + ['withdrawable' => ! $x['withdrawn_at'] && service('tickets')->isManager($x + ['technician_id' => null]) && (int) $x['technician_id'] !== service('auth')->id()], $list['rows']);

        return $this->ok(['f' => $f, 'technicians' => model(UserModel::class)->withPermission('tickets.work'), 'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []]
            + $list);
    }

    public function store(int $id)
    {
        $this->ticket($id);

        return $this->act(fn () => service('tickets')->feedback($id, (int) $this->post('rating'), $this->post('feedback')), 'Thank you for your feedback.');
    }

    public function withdraw(int $feedbackId)
    {
        $feedback = $this->must(model(TicketFeedbackModel::class)->find($feedbackId));
        $this->ticket((int) $feedback['ticket_id']);

        return $this->act(fn () => service('tickets')->withdrawFeedback($feedbackId, $this->post('reason')), 'Feedback withdrawn. The requester can give it again.');
    }
}
