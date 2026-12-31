<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Concerns\FindsTicket;

/** Adds files to a ticket. Downloads go through FileController, which checks the access. */
class TicketAttachmentController extends BaseController
{
    use FindsTicket;

    public function store(int $id)
    {
        $this->ticket($id);

        return $this->act(fn () => service('tickets')->addFiles($id, $this->uploads('files')), 'Files added.');
    }
}
