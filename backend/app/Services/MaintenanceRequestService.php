<?php

namespace App\Services;

/** Requests of employees and their review. An approved request opens exactly one job. */
class MaintenanceRequestService extends BaseService
{
    private const UNDECIDED = ['submitted', 'under_review'];

    public function canView(array $r): bool
    {
        return $this->isRequester($r) || (service('auth')->can('maintenance.view', 'maintenance.manage', 'maintenance.approve') && service('auth')->inScope($r['branch_id']));
    }

    public function isRequester(array $r): bool
    {
        return (int) $r['requester_id'] === $this->userId();
    }

    public function canEdit(array $r): bool
    {
        return $this->isRequester($r) && $r['status'] === 'submitted' && service('auth')->can('maintenance.request');
    }

    public function canCancel(array $r): bool
    {
        return $this->isRequester($r) && in_array($r['status'], self::UNDECIDED, true) && service('auth')->can('maintenance.request');
    }

    /** People who may open jobs directly may also decide about their own request. */
    public function canReview(array $r): bool
    {
        $auth = service('auth');

        return in_array($r['status'], self::UNDECIDED, true) && $auth->can('maintenance.approve') && $auth->inScope($r['branch_id']) && (! $this->isRequester($r) || $auth->can('maintenance.manage'));
    }

    public function canComment(array $r): bool
    {
        $auth = service('auth');

        return in_array($r['status'], config('Aaib')->maintenanceRequestOpen, true) && (($this->isRequester($r) && $auth->can('maintenance.request')) || ($auth->can('maintenance.approve', 'maintenance.manage') && $auth->inScope($r['branch_id'])));
    }

    /** @param bool $distinct the requester confirms that this is another problem than the open request */
    public function submit(array $data, ?array $files = null, bool $distinct = false): int
    {
        return $this->transaction(function () use ($data, $files, $distinct) {
            $me    = service('auth')->user();
            $asset = $this->checkAsset((int) $data['asset_id']);
            $this->checkTicket($data['ticket_id'] ?? null, $asset);
            $this->checkDate($data['requested_date'] ?? null);
            $this->checkDuplicate($data, $distinct);
            $no   = $this->nextNumber('MRQ');
            $data = array_intersect_key($data, array_flip(['asset_id', 'ticket_id', 'inspection_id', 'maintenance_type', 'priority', 'problem_description', 'requested_date'])) + [
                'request_no' => $no, 'branch_id' => $asset['branch_id'], 'department_id' => $me['department_id'], 'requester_id' => $me['id'], 'status' => 'submitted', 'created_at' => $this->now(), 'updated_at' => $this->now(),
            ];
            $id = $this->insert('maintenance_requests', $data);
            service('uploads')->attach($files, 'maintenance', 'maintenance_attachments', ['request_id' => $id]);
            service('maintenance')->track(['request_id' => $id], null, 'submitted', 'Request submitted');
            service('assets')->history((int) $asset['id'], 'maintenance', 'Maintenance requested', $no, 'maintenance/requests/' . $id);
            if (! empty($data['ticket_id'])) {
                service('maintenance')->ticketNote((int) $data['ticket_id'], "Maintenance request {$no} submitted");
            }
            service('audit')->log('maintenance_request_created', 'maintenance', $id, "{$no}: {$asset['asset_code']}", null, $data);
            $urgent = $data['maintenance_type'] === 'emergency';
            service('notifier')->send(service('notifier')->holders('maintenance.approve', (int) $asset['branch_id']), $urgent ? 'maintenance_emergency' : 'maintenance_requested', $urgent ? 'Emergency maintenance request' : 'New maintenance request', "{$no}: {$asset['asset_code']} {$asset['name']}, priority {$data['priority']}", 'maintenance/requests/' . $id);

            return $id;
        });
    }

    public function edit(int $id, array $data, bool $distinct = false): void
    {
        $this->transaction(function () use ($id, $data, $distinct) {
            $r = $this->lock('maintenance_requests', $id, 'Request');
            if (! $this->canEdit($r)) {
                $this->fail('This request can no longer be edited.');
            }
            $data = array_intersect_key($data, array_flip(['maintenance_type', 'priority', 'problem_description', 'requested_date']));
            if ($data['requested_date'] !== $r['requested_date']) {
                $this->checkDate($data['requested_date']);
            }
            $this->checkDuplicate($data + ['asset_id' => $r['asset_id']], $distinct || $data['maintenance_type'] === $r['maintenance_type'], $id);
            $this->update('maintenance_requests', $id, $data + ['updated_at' => $this->now()]);
            service('maintenance')->track(['request_id' => $id], $r['status'], $r['status'], 'Request edited', 'note', array_intersect_key($r, $data));
            service('audit')->log('maintenance_request_updated', 'maintenance', $id, $r['request_no'], $r, $data);
        });
    }

    private function checkDate(?string $date): void
    {
        if ($date && $date < date('Y-m-d')) {
            $this->fail('The requested date cannot be in the past.');
        }
    }

    /** Equipment in the own hands or in a branch the person may see, like for tickets. */
    private function checkAsset(int $assetId): array
    {
        $asset = $this->lock('assets', $assetId, 'Asset');
        $held  = service('assets')->activeAllocation($assetId);
        $auth  = service('auth');
        $job   = $auth->can('maintenance.work') && $this->db->table('maintenance_records')->where(['asset_id' => $assetId, 'technician_id' => $auth->id()])->countAllResults();
        if (! $job && (int) ($held['user_id'] ?? 0) !== $auth->id() && ! $auth->inScope($asset['branch_id'])) {
            $this->fail('Choose equipment of your own branch.');
        }
        service('maintenance')->assertMaintainable($asset);

        return $asset;
    }

    private function checkTicket(int|string|null $ticketId, array $asset): void
    {
        if (! $ticketId) {
            return;
        }
        $t = $this->lock('tickets', (int) $ticketId, 'Ticket');
        if (! service('tickets')->canView($t) || (int) $t['asset_id'] !== (int) $asset['id']) {
            $this->fail('Choose a ticket about this equipment.');
        }
        if ($open = service('maintenance')->openForTicket((int) $t['id'])) {
            $this->fail("{$open} is already open for this ticket.");
        }
    }

    /** The asset is locked, so two requests cannot pass this check at the same time. */
    private function checkDuplicate(array $data, bool $distinct, int $except = 0): void
    {
        $words = static fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $s)));
        $open  = $this->db->table('maintenance_requests')->where('asset_id', $data['asset_id'])->where('id !=', $except)->whereIn('status', config('Aaib')->maintenanceRequestOpen)->get()->getResultArray();
        foreach ($open as $r) {
            if ($words($r['problem_description']) === $words($data['problem_description'])) {
                $this->fail("The same problem was already reported in {$r['request_no']}.");
            }
            if (! $distinct && $r['maintenance_type'] === $data['maintenance_type']) {
                $this->fail("{$r['request_no']} is already open for this equipment. Tick “This is a different problem” if you mean something else.");
            }
        }
    }

    public function startReview(int $id): void
    {
        $this->decide($id, 'under_review', '');
    }

    /** @return int|null id of the job when the request was approved */
    public function decide(int $id, string $decision, string $note): ?int
    {
        return $this->transaction(function () use ($id, $decision, $note) {
            $r = $this->lock('maintenance_requests', $id, 'Request');
            if (! $this->canReview($r) || ! in_array($decision, ['under_review', 'approved', 'rejected'], true) || $decision === $r['status']) {
                $this->fail('You cannot decide about this request.');
            }
            if ($decision === 'rejected') {
                $note = $this->requireText($note, 'Give a reason for the rejection.');
            }
            $new = ['status' => $decision, 'reviewed_by' => $this->userId(), 'reviewed_at' => $this->now(), 'review_note' => $note === '' ? null : mb_substr($note, 0, 500), 'updated_at' => $this->now()];
            $this->update('maintenance_requests', $id, $new);
            service('maintenance')->track(['request_id' => $id], $r['status'], $decision, $note);
            service('audit')->log('maintenance_request_' . $decision, 'maintenance', $id, $r['request_no'], ['status' => $r['status']], $new);
            if ($decision === 'under_review') {
                return null;
            }
            service('notifier')->send([$r['requester_id']], 'maintenance_request_' . $decision, 'Maintenance request ' . $decision, $r['request_no'] . ($note === '' ? '' : ": {$note}"), 'maintenance/requests/' . $id);
            if ($decision === 'rejected') {
                if ($r['ticket_id']) {
                    service('maintenance')->ticketNote((int) $r['ticket_id'], "Maintenance request {$r['request_no']} rejected: {$note}");
                }

                return null;
            }

            return service('maintenance')->create([
                'asset_id' => $r['asset_id'], 'ticket_id' => $r['ticket_id'], 'request_id' => $id, 'maintenance_type' => $r['maintenance_type'], 'priority' => $r['priority'], 'problem_description' => $r['problem_description'], 'requested_by' => $this->userId(),
            ], ['system' => true]);
        });
    }

    public function cancel(int $id, string $reason): void
    {
        $this->transaction(function () use ($id, $reason) {
            $r = $this->lock('maintenance_requests', $id, 'Request');
            if (! $this->canCancel($r)) {
                $this->fail('This request can no longer be cancelled.');
            }
            $this->update('maintenance_requests', $id, ['status' => 'cancelled', 'updated_at' => $this->now()]);
            service('maintenance')->track(['request_id' => $id], $r['status'], 'cancelled', $reason);
            if ($r['ticket_id']) {
                service('maintenance')->ticketNote((int) $r['ticket_id'], "Maintenance request {$r['request_no']} cancelled");
            }
            service('audit')->log('maintenance_request_cancelled', 'maintenance', $id, $r['request_no'], ['status' => $r['status']], ['status' => 'cancelled', 'reason' => $reason]);
        });
    }

    public function comment(int $id, string $text, ?array $files): void
    {
        $this->transaction(function () use ($id, $text, $files) {
            $r = $this->lock('maintenance_requests', $id, 'Request');
            if (! $this->canComment($r)) {
                $this->fail('You cannot add to this request.');
            }
            $count = service('uploads')->attach($files, 'maintenance', 'maintenance_attachments', ['request_id' => $id]);
            if (trim($text) === '' && ! $count) {
                $this->fail('Write a comment or choose a file.');
            }
            service('maintenance')->track(['request_id' => $id], $r['status'], $r['status'], trim($text) ?: "{$count} file(s) added", 'comment');
            service('audit')->log('maintenance_request_comment', 'maintenance', $id, $r['request_no']);
            $to = $this->isRequester($r) ? ($r['reviewed_by'] ? [$r['reviewed_by']] : service('notifier')->holders('maintenance.approve', (int) $r['branch_id'])) : [$r['requester_id']];
            service('notifier')->send($to, 'maintenance_comment', 'Comment on a maintenance request', "{$r['request_no']}: " . mb_strimwidth(trim($text) ?: 'files added', 0, 200, '…'), 'maintenance/requests/' . $id);
        });
    }
}
