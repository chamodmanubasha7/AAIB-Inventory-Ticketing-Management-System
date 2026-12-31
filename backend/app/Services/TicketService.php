<?php

namespace App\Services;

class TicketService extends BaseService
{
    public function canView(array $t): bool
    {
        $auth = service('auth');

        return $this->isRequester($t) || $this->isAssignee($t) || $this->isManager($t)
            || ($auth->can('tickets.view') && $auth->inScope($t['branch_id'])) || ($t['asset_id'] && $auth->can('tickets.inventory') && $auth->inScope($t['branch_id']));
    }

    public function isRequester(array $t): bool
    {
        return (int) $t['requester_id'] === $this->userId();
    }

    public function isAssignee(array $t): bool
    {
        return (int) $t['technician_id'] === $this->userId() && service('auth')->can('tickets.work');
    }

    public function isManager(array $t): bool
    {
        return service('auth')->can('tickets.assign') && service('auth')->inScope($t['branch_id']);
    }

    public function canEdit(array $t): bool
    {
        return ($this->isRequester($t) && $t['status'] === 'submitted') || ($this->isManager($t) && in_array($t['status'], config('Aaib')->ticketOpen, true));
    }

    public function canAssign(array $t): bool
    {
        return $this->isManager($t) && in_array($t['status'], config('Aaib')->ticketOpen, true);
    }

    /** Statuses the current user may set now. Views and changeStatus() both rely on this. */
    public function nextStatuses(array $t): array
    {
        $roles = array_filter(['by_manager' => $this->isManager($t), 'by_technician' => $this->isAssignee($t), 'by_requester' => $this->isRequester($t)]);
        $out   = [];
        foreach (service('ticketWorkflow')->from($t['status']) as $to => $step) {
            $may = array_filter(array_intersect_key($step, $roles));
            // Requesters can reopen only for some time; others are not limited.
            if ($to === 'reopened' && array_keys($may) === ['by_requester'] && ! $this->withinReopenPeriod($t)) {
                $may = [];
            }
            $fits = match ($to) {
                'in_progress'  => (bool) $t['technician_id'],
                'under_review' => ! ($t['status'] === 'pending' && $t['technician_id']),
                default        => true,
            };
            if ($may && $fits) {
                $out[] = $to;
            }
        }

        return $out;
    }

    private function withinReopenPeriod(array $t): bool
    {
        $days = (int) service('settings')->get('ticket_reopen_days');
        $end  = $t['closed_at'] ?? $t['resolved_at'] ?? $t['updated_at'];

        return $days === 0 || ! $end || strtotime($end) >= strtotime("-{$days} days");
    }

    /** The requester is always the signed-in user, and every ticket starts as "submitted". */
    public function create(array $data, ?array $files = null): int
    {
        return $this->transaction(function () use ($data, $files) {
            $me = service('auth')->user();
            $this->checkCategory((int) $data['category_id'], null);
            $this->checkAsset($data['asset_id'] ?? null, null);
            $now  = time();
            $due  = service('sla')->due($data['priority'], 'resolution', $now);
            $data = array_intersect_key($data, array_flip(['subject', 'description', 'category_id', 'priority', 'asset_id'])) + [
                'ticket_no' => $this->nextNumber('TKT'), 'requester_id' => $me['id'], 'branch_id' => $me['branch_id'], 'department_id' => $me['department_id'], 'status' => 'submitted',
                'response_due_at' => service('sla')->due($data['priority'], 'response', $now), 'resolution_due_at' => $due, 'due_at' => $due,
                'created_at' => date('Y-m-d H:i:s', $now), 'updated_at' => date('Y-m-d H:i:s', $now),
            ];
            $id = $this->insert('tickets', $data);
            $this->history($id, null, 'submitted', 'Ticket created');
            $this->noteOnAsset($data['asset_id'] ?? null, 'Problem reported: ' . $data['subject'], $data['ticket_no'], $id);
            service('uploads')->attach($files, 'tickets', 'ticket_attachments', ['ticket_id' => $id]);
            service('audit')->log('ticket_created', 'tickets', $id, $data['ticket_no'] . ' ' . $data['subject'], null, $data);
            service('notifier')->send(service('notifier')->holders('tickets.assign', (int) $me['branch_id']), $data['priority'] === 'critical' ? 'ticket_critical' : 'ticket_created', 'New ' . $data['priority'] . ' priority ticket', "{$data['ticket_no']}: {$data['subject']}", 'tickets/' . $id);

            return $id;
        });
    }

    /** Only adds a line to the history of the asset. Its status changes through maintenance or asset management. */
    private function noteOnAsset(int|string|null $assetId, string $text, string $no, int $id): void
    {
        if ($assetId) {
            service('assets')->history((int) $assetId, 'ticket', $text, $no, 'tickets/' . $id);
        }
    }

    public function edit(int $id, array $data): void
    {
        $this->transaction(function () use ($id, $data) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canEdit($t)) {
                $this->fail('This ticket can no longer be edited.');
            }
            $this->checkCategory((int) $data['category_id'], $t);
            $this->checkAsset($data['asset_id'] ?? null, $t);
            $data = array_intersect_key($data, array_flip(['subject', 'description', 'category_id', 'priority', 'asset_id']));
            if (($data['priority'] ?? $t['priority']) !== $t['priority']) {
                // Everybody else changes it through plan(), which asks for the reason.
                if (! $this->isRequester($t)) {
                    $this->fail('Change the priority on the ticket page, where you can give the reason.');
                }
                $data += $this->targets($t, $data['priority']);
                $this->history($id, $t['status'], $t['status'], 'Priority: ' . label($t['priority']) . ' → ' . label($data['priority']) . ' (corrected by the requester)', 'priority');
            }
            if (($data['asset_id'] ?? null) && (int) $data['asset_id'] !== (int) $t['asset_id']) {
                $this->noteOnAsset($data['asset_id'], 'Problem reported: ' . $data['subject'], $t['ticket_no'], $id);
            }
            $this->update('tickets', $id, $data + ['updated_at' => $this->now()]);
            service('audit')->log('ticket_updated', 'tickets', $id, $t['ticket_no'], $t, $data);
        });
    }

    /** Targets after a change of priority. A due date that somebody set by hand stays. */
    private function targets(array $t, string $priority): array
    {
        $from    = $this->db->table('ticket_history')->selectMax('created_at', 'at')->where(['ticket_id' => $t['id'], 'event' => 'status', 'to_status' => 'reopened'])->get()->getRow()->at ?? $t['created_at'];
        $resolve = service('sla')->due($priority, 'resolution', strtotime($from));

        return ['resolution_due_at' => $resolve] + ($t['first_response_at'] ? [] : ['response_due_at' => service('sla')->due($priority, 'response', strtotime($t['created_at']))])
            + ($t['due_at'] === $t['resolution_due_at'] ? ['due_at' => $resolve] : []);
    }

    /** Changes the priority or the due date, always with a reason. $due: "Y-m-d\TH:i", or empty to follow the target. */
    public function plan(int $id, string $priority, string $due, string $reason): void
    {
        $reason = $this->requireText($reason, 'Give a reason for this change.');
        $this->transaction(function () use ($id, $priority, $due, $reason) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canAssign($t)) {
                $this->fail('You cannot change the priority or due date of this ticket.');
            }
            if (! in_array($priority, config('Aaib')->ticketPriorities, true)) {
                $this->fail('Choose a priority.');
            }
            $data = $priority === $t['priority'] ? [] : ['priority' => $priority] + $this->targets($t, $priority);
            $was  = $t['due_at'] ? date('Y-m-d\TH:i', strtotime($t['due_at'])) : '';
            if ($due !== $was) {
                $data['due_at'] = $due === '' ? ($data['resolution_due_at'] ?? $t['resolution_due_at']) : $this->dueDate($due);
            }
            if (! $data) {
                $this->fail('Nothing was changed.');
            }
            $this->update('tickets', $id, $data + ['updated_at' => $this->now()]);
            if (isset($data['priority'])) {
                $this->history($id, $t['status'], $t['status'], 'Priority: ' . label($t['priority']) . ' → ' . label($priority) . ". {$reason}", 'priority');
            }
            if (array_key_exists('due_at', $data) && $data['due_at'] !== $t['due_at']) {
                $this->db->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null])->update(['due_at' => $data['due_at']]);
                $this->history($id, $t['status'], $t['status'], 'Due date: ' . fmt_datetime($t['due_at']) . ' → ' . fmt_datetime($data['due_at']) . (isset($data['priority']) ? '' : ". {$reason}"), 'due_date');
            }
            service('audit')->log(isset($data['priority']) ? 'ticket_priority_changed' : 'ticket_due_date_changed', 'tickets', $id, $t['ticket_no'], $t, $data + ['reason' => $reason]);
            [$type, $title, $text] = isset($data['priority']) ? ['ticket_priority', 'Ticket priority changed', 'is now ' . label($priority)] : ['ticket_due_date', 'Ticket due date changed', 'is due on ' . fmt_datetime($data['due_at'])];
            service('notifier')->send([$t['requester_id'], $t['technician_id']], $type, $title, "{$t['ticket_no']} {$text}. {$reason}", 'tickets/' . $id);
        });
    }

    private function dueDate(string $text): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d\TH:i', $text);
        if (! $d || $d->format('Y-m-d\TH:i') !== $text) {
            $this->fail('Enter the due date with a time.');
        }
        if ($d->getTimestamp() <= time()) {
            $this->fail('The due date must be in the future.');
        }

        return $d->format('Y-m-d H:i:s');
    }

    private function checkCategory(int $categoryId, ?array $ticket): void
    {
        if ($ticket && (int) $ticket['category_id'] === $categoryId) {
            return;
        }
        if (! $this->db->table('ticket_categories')->where(['id' => $categoryId, 'is_active' => 1])->countAllResults()) {
            $this->fail('Choose an active category.');
        }
    }

    /** People may only link equipment they are allowed to see, or that they maintain. */
    private function checkAsset(int|string|null $assetId, ?array $ticket): void
    {
        if (! $assetId || ($ticket && (int) $ticket['asset_id'] === (int) $assetId)) {
            return;
        }
        $asset = $this->db->table('assets')->where('id', $assetId)->get()->getRowArray();
        $mine  = $asset && ($a = service('assets')->activeAllocation((int) $assetId)) && (int) $a['user_id'] === $this->userId();
        $job   = $asset && service('auth')->can('maintenance.work') && $this->db->table('maintenance_records')->where(['asset_id' => $assetId, 'technician_id' => $this->userId()])->countAllResults();
        if (! $asset || (! $mine && ! $job && ! service('auth')->inScope($asset['branch_id']))) {
            $this->fail('Choose equipment of your own branch.');
        }
    }

    /** The first step or visible answer by the support staff counts as first response. */
    private function responded(array $t): array
    {
        return $t['first_response_at'] || $this->isRequester($t) ? [] : ['first_response_at' => $this->now()];
    }

    /** @param string $due "Y-m-d\TH:i"; empty keeps the current due date */
    public function assign(int $id, int $technicianId, ?string $instructions, string $due = ''): void
    {
        $this->transaction(function () use ($id, $technicianId, $instructions, $due) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canAssign($t)) {
                $this->fail('This ticket cannot be assigned now.');
            }
            $current = $this->db->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null])->get()->getRowArray();
            if ($current && (int) $current['technician_id'] === $technicianId) {
                $this->fail('The ticket is already assigned to this technician.');
            }
            if (! in_array($technicianId, array_map('intval', service('notifier')->holders('tickets.work')), true)) {
                $this->fail('Choose an active technician.');
            }
            $was      = $t['due_at'] ? date('Y-m-d\TH:i', strtotime($t['due_at'])) : '';
            $dueAt    = $due === '' || $due === $was ? $t['due_at'] : $this->dueDate($due);
            $name     = $this->db->table('users')->select('full_name')->where('id', $technicianId)->get()->getRow()->full_name;
            $reassign = $t['technician_id'] && (int) $t['technician_id'] !== $technicianId;
            $this->db->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null])->update(['ended_at' => $this->now(), 'status' => 'reassigned']);
            $this->insert('ticket_assignments', ['ticket_id' => $id, 'technician_id' => $technicianId, 'assigned_by' => $this->userId(), 'note' => $instructions ? mb_substr($instructions, 0, 500) : null, 'due_at' => $dueAt, 'assigned_at' => $this->now()]);
            $this->update('tickets', $id, ['technician_id' => $technicianId, 'status' => 'assigned', 'waiting_for' => null, 'due_at' => $dueAt, 'updated_at' => $this->now()] + $this->responded($t));
            // The instructions may be confidential; the requester can read this history.
            $this->history($id, $t['status'], 'assigned', ($reassign ? 'Reassigned to ' : 'Assigned to ') . $name);
            if ($dueAt !== $t['due_at']) {
                $this->history($id, 'assigned', 'assigned', 'Due date: ' . fmt_datetime($t['due_at']) . ' → ' . fmt_datetime($dueAt), 'due_date');
            }
            service('audit')->log($reassign ? 'ticket_reassigned' : 'ticket_assigned', 'tickets', $id, "{$t['ticket_no']} to {$name}", ['technician_id' => $t['technician_id'], 'status' => $t['status'], 'due_at' => $t['due_at']], ['technician_id' => $technicianId, 'status' => 'assigned', 'due_at' => $dueAt]);

            $notify = service('notifier');
            $notify->send([$technicianId], $reassign ? 'ticket_reassigned' : 'ticket_assigned', 'Ticket assigned to you', "{$t['ticket_no']}: {$t['subject']}", 'tickets/' . $id, true);
            $notify->send([$t['requester_id']], 'ticket_status', 'Your ticket was assigned', "{$t['ticket_no']} is now with {$name}.", 'tickets/' . $id);
            if ($reassign) {
                $notify->send([$t['technician_id']], 'ticket_reassigned', 'Ticket reassigned', "{$t['ticket_no']} was handed over to {$name}.");
            }
        });
    }

    public function canAccept(array $t): bool
    {
        return $this->isAssignee($t) && $this->db->table('ticket_assignments')->where(['ticket_id' => $t['id'], 'technician_id' => $this->userId(), 'status' => 'assigned', 'ended_at' => null])->countAllResults() > 0;
    }

    /** The technician confirms the task without starting it yet. */
    public function accept(int $id): void
    {
        $this->transaction(function () use ($id) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canAccept($t)) {
                $this->fail('There is no new assignment for you to accept.');
            }
            $row = $this->db->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null])->get()->getRowArray();
            $this->update('ticket_assignments', (int) $row['id'], ['status' => 'accepted', 'accepted_at' => $this->now()]);
            $this->update('tickets', $id, ['updated_at' => $this->now()] + $this->responded($t));
            $this->history($id, $t['status'], $t['status'], 'Assignment accepted', 'assignment');
            service('audit')->log('ticket_accepted', 'tickets', $id, $t['ticket_no']);
            service('notifier')->send([$row['assigned_by']], 'ticket_accepted', 'Assignment accepted', "{$t['ticket_no']}: {$t['subject']}", 'tickets/' . $id);
        });
    }

    public function changeStatus(int $id, string $status, string $note = '', string $waitingFor = ''): void
    {
        $this->transaction(function () use ($id, $status, $note, $waitingFor) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! in_array($status, $this->nextStatuses($t), true)) {
                $this->fail('You cannot change this ticket from ' . label($t['status']) . ' to ' . label($status) . '.');
            }
            if ($status === 'resolved') {
                $note = $this->requireText($note, 'Describe how the problem was solved.');
            } elseif (service('ticketWorkflow')->needsNote($t['status'], $status)) {
                $note = $this->requireText($note, 'Give a reason for this change.');
            }
            $waiting = config('Aaib')->ticketWaiting;
            $data    = ['status' => $status, 'waiting_for' => $status === 'pending' ? (isset($waiting[$waitingFor]) ? $waitingFor : 'other') : null, 'updated_at' => $this->now()];
            $current = $this->db->table('ticket_assignments')->where(['ticket_id' => $id, 'ended_at' => null]);
            if ($status === 'resolved') {
                $data += ['resolution' => $note, 'resolved_at' => $this->now()];
                $current->update(['status' => 'completed', 'ended_at' => $this->now()]);
                $this->noteOnAsset($t['asset_id'], 'Problem resolved: ' . $note, $t['ticket_no'], $id);
            } elseif ($status === 'closed') {
                $data['closed_at'] = $this->now();
            } elseif ($status === 'rejected') {
                $current->update(['status' => 'cancelled', 'ended_at' => $this->now()]);
            } elseif ($status === 'reopened') {
                // The time to solve it starts again; the earlier result stays in the history.
                $due   = service('sla')->due($t['priority'], 'resolution', time());
                $data += ['resolved_at' => null, 'closed_at' => null, 'resolution_due_at' => $due, 'due_at' => $due];
                $this->db->table('ticket_feedback')->where(['ticket_id' => $id, 'withdrawn_at' => null])->update(['withdrawn_at' => $this->now(), 'withdrawn_by' => $this->userId(), 'withdraw_reason' => 'The ticket was reopened']);
            } elseif ($status === 'in_progress') {
                $this->startAssignment($t);
            }
            $this->update('tickets', $id, $data + $this->responded($t));
            $this->history($id, $t['status'], $status, $status === 'pending' ? 'Waiting for: ' . $waiting[$data['waiting_for']] . ($note === '' ? '' : ". {$note}") : $note);
            service('audit')->log('ticket_status_changed', 'tickets', $id, $t['ticket_no'], ['status' => $t['status']], ['status' => $status, 'note' => $note]);
            $this->notifyStatus($t, $status, $note, $data['waiting_for']);
        });
    }

    /** After a reopening the earlier assignment stays as it was, and the technician gets a new one. */
    private function startAssignment(array $t): void
    {
        $row = $this->db->table('ticket_assignments')->where(['ticket_id' => $t['id'], 'ended_at' => null])->get()->getRowArray();
        if (! $row) {
            $this->insert('ticket_assignments', ['ticket_id' => $t['id'], 'technician_id' => $t['technician_id'], 'assigned_by' => $this->userId(), 'note' => 'Work continued after the ticket was reopened', 'due_at' => $t['due_at'], 'status' => 'accepted', 'assigned_at' => $this->now(), 'accepted_at' => $this->now()]);
        } elseif (! $row['accepted_at']) {
            $this->update('ticket_assignments', (int) $row['id'], ['status' => 'accepted', 'accepted_at' => $this->now()]);
        }
    }

    private function notifyStatus(array $t, string $status, string $note, ?string $waitingFor): void
    {
        $text  = "{$t['ticket_no']}: {$t['subject']}" . ($note === '' ? '' : " – {$note}");
        $users = [$t['requester_id'], $t['technician_id']];
        if ($waitingFor === 'information') {
            service('notifier')->send([$t['requester_id']], 'ticket_information', 'Information needed for your ticket', $text, 'tickets/' . $t['id']);
            $users = [$t['technician_id']];
        } elseif ($status === 'reopened') {
            $users = array_merge($users, service('notifier')->holders('tickets.assign', (int) $t['branch_id']));
        }
        $type = ['resolved' => 'ticket_resolved', 'reopened' => 'ticket_reopened', 'closed' => 'ticket_closed'][$status] ?? 'ticket_status';
        service('notifier')->send($users, $type, 'Ticket ' . strtolower(label($status)), $text, 'tickets/' . $t['id']);
    }

    /** @param int $replyTo comment that is answered, 0 for a new topic */
    public function comment(int $id, string $body, bool $internal, ?array $files = null, int $replyTo = 0): void
    {
        $body = $this->requireText($body, 'Write a comment first.');
        $this->transaction(function () use ($id, $body, $internal, $files, $replyTo) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canComment($t)) {
                $this->fail('You cannot comment on this ticket.');
            }
            $parent = $replyTo ? $this->db->table('ticket_comments')->where(['id' => $replyTo, 'ticket_id' => $id])->get()->getRowArray() : null;
            if ($replyTo && (! $parent || ($parent['is_internal'] && ! $this->seesInternal($t)))) {
                $this->fail('The comment you answer does not exist.');
            }
            // An answer to an internal note is always internal.
            $internal  = $this->seesInternal($t) && ($internal || ! empty($parent['is_internal']));
            $commentId = $this->insert('ticket_comments', ['ticket_id' => $id, 'parent_id' => $parent ? ($parent['parent_id'] ?? $parent['id']) : null, 'user_id' => $this->userId(), 'body' => $body, 'is_internal' => (int) $internal, 'created_at' => $this->now()]);
            service('uploads')->attach($files, 'tickets', 'ticket_attachments', ['ticket_id' => $id, 'comment_id' => $commentId]);
            $this->touch($t, $internal ? [] : $this->responded($t));
            service('audit')->log($internal ? 'ticket_note_added' : 'ticket_comment_added', 'tickets', $id, $t['ticket_no']);
            // Without a technician the people who assign tickets take care of the conversation.
            $support = $t['technician_id'] ? [$t['technician_id']] : service('notifier')->holders('tickets.assign', (int) $t['branch_id']);
            $users   = [...$support, $parent['user_id'] ?? null, ...($internal ? [] : [$t['requester_id']])];
            service('notifier')->send($users, $internal ? 'ticket_note' : 'ticket_comment', ($internal ? 'New internal note on ' : 'New comment on ') . $t['ticket_no'], mb_strimwidth($body, 0, 200, '…'), 'tickets/' . $id);
        });
    }

    /** Adds files to a ticket after it was created, e.g. pictures of the repair. */
    public function addFiles(int $id, array $files): void
    {
        $this->transaction(function () use ($id, $files) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canComment($t)) {
                $this->fail('You cannot add files to this ticket.');
            }
            if (! $count = service('uploads')->attach($files, 'tickets', 'ticket_attachments', ['ticket_id' => $id])) {
                $this->fail('Choose a file first.');
            }
            $this->touch($t);
            service('audit')->log('ticket_files_added', 'tickets', $id, "{$t['ticket_no']}: {$count} file(s)");
        });
    }

    /** The time of the last change of a rejected ticket limits the reopening, so it stays. */
    private function touch(array $t, array $data = []): void
    {
        $this->update('tickets', (int) $t['id'], $data + ['updated_at' => $t['status'] === 'rejected' ? $t['updated_at'] : $this->now()]);
    }

    public function canComment(array $t): bool
    {
        return $t['status'] !== 'closed' && ($this->isRequester($t) || $this->isAssignee($t) || $this->isManager($t));
    }

    public function seesInternal(array $t): bool
    {
        return $this->isAssignee($t) || $this->isManager($t) || (service('auth')->can('tickets.view') && service('auth')->inScope($t['branch_id']) && ! $this->isRequester($t));
    }

    public function feedback(int $id, int $rating, string $text): void
    {
        $this->transaction(function () use ($id, $rating, $text) {
            $t = $this->lock('tickets', $id, 'Ticket');
            if (! $this->canGiveFeedback($t)) {
                $this->fail('Feedback can be given once, by the requester, after the ticket is resolved.');
            }
            $scale = (int) service('settings')->get('ticket_feedback_scale');
            if ($rating < 1 || $rating > $scale) {
                $this->fail("Choose a rating from 1 to {$scale}.");
            }
            $this->insert('ticket_feedback', ['ticket_id' => $id, 'user_id' => $this->userId(), 'technician_id' => $t['technician_id'], 'rating' => $rating, 'scale' => $scale, 'comment' => $text === '' ? null : mb_substr($text, 0, 500), 'created_at' => $this->now()]);
            $this->history($id, $t['status'], $t['status'], "Feedback given: {$rating} of {$scale}", 'feedback');
            service('audit')->log('ticket_feedback', 'tickets', $id, $t['ticket_no'], null, ['rating' => $rating, 'scale' => $scale]);
            service('notifier')->send([$t['technician_id']], 'ticket_feedback', 'Feedback received', "{$t['ticket_no']} was rated {$rating} of {$scale}.", 'tickets/' . $id);
        });
    }

    public function canGiveFeedback(array $t): bool
    {
        return $this->isRequester($t) && in_array($t['status'], ['resolved', 'closed'], true) && ! $this->db->table('ticket_feedback')->where('active_ticket_id', $t['id'])->countAllResults();
    }

    /** Correction of a mistake: the old feedback stays on record, and the requester can give it again. */
    public function withdrawFeedback(int $feedbackId, string $reason): void
    {
        $reason = $this->requireText($reason, 'Give a reason.');
        $this->transaction(function () use ($feedbackId, $reason) {
            $f = $this->lock('ticket_feedback', $feedbackId, 'Feedback');
            $t = $this->lock('tickets', (int) $f['ticket_id'], 'Ticket');
            if (! $this->isManager($t) || $f['withdrawn_at'] || (int) $f['technician_id'] === $this->userId()) {
                $this->fail('You cannot withdraw this feedback.');
            }
            $this->update('ticket_feedback', $feedbackId, ['withdrawn_at' => $this->now(), 'withdrawn_by' => $this->userId(), 'withdraw_reason' => mb_substr($reason, 0, 255)]);
            $this->history((int) $t['id'], $t['status'], $t['status'], "Feedback withdrawn: {$reason}", 'feedback');
            service('audit')->log('ticket_feedback_withdrawn', 'tickets', (int) $t['id'], $t['ticket_no'], ['rating' => $f['rating']], ['reason' => $reason]);
            service('notifier')->send([$f['user_id']], 'ticket_feedback', 'Please give your feedback again', "{$t['ticket_no']}: {$reason}", 'tickets/' . $t['id']);
        });
    }

    private function history(int $id, ?string $from, string $to, ?string $note, string $event = 'status'): void
    {
        $this->insert('ticket_history', ['ticket_id' => $id, 'user_id' => $this->userId() ?: null, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'note' => $note ? mb_substr($note, 0, 500) : null, 'created_at' => $this->now()]);
    }
}
