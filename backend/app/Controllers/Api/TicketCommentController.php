<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Concerns\FindsTicket;

class TicketCommentController extends BaseController
{
    use FindsTicket;

    public function store(int $id)
    {
        $this->ticket($id);
        $this->check(['body' => ['Comment', 'required|max_length[5000]']]);

        return $this->act(fn () => service('tickets')->comment($id, $this->post('body'), $this->post('is_internal') === '1', $this->uploads('files'), (int) $this->post('parent_id')), 'Comment added.');
    }
}
