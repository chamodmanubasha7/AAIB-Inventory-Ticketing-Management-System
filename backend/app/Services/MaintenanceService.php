<?php

namespace App\Services;

use App\Models\MaintenanceModel;

/**
 * Maintenance jobs from planning to the verified report.
 *
 * Requests, schedules, inspections, work orders and costs have services of their own and use
 * track() and refresh() from here, so that every step ends up in one history.
 */
class MaintenanceService extends BaseService
{
    /** "scheduled" is reached through assign(), "awaiting_approval" through submitReport() and "completed" through review(). */
    private const FLOW = [
        'requested'   => ['in_progress', 'cancelled'],
        'scheduled'   => ['in_progress', 'cancelled'],
        'in_progress' => ['pending', 'on_hold', 'cancelled'],
        'pending'     => ['in_progress', 'on_hold', 'cancelled'],
        'on_hold'     => ['in_progress', 'pending', 'cancelled'],
    ];

    private const REPORT = ['diagnosis', 'work_performed', 'labour_details', 'inspection_details', 'recommendations', 'result', 'condition_after', 'next_service_date'];

    public function canView(array $m): bool
    {
        return $this->isAssignee($m) || (service('auth')->can('maintenance.view', 'maintenance.manage') && service('auth')->inScope($m['branch_id']));
    }

    public function isAssignee(array $m): bool
    {
        return (int) $m['technician_id'] === $this->userId() && service('auth')->can('maintenance.work');
    }

    public function isManager(array $m): bool
    {
        return service('auth')->can('maintenance.manage') && service('auth')->inScope($m['branch_id']);
    }

    public function isApprover(array $m): bool
    {
        return service('auth')->can('maintenance.approve') && service('auth')->inScope($m['branch_id']);
    }

    /** May record progress, inspections, files and the report. */
    public function canWork(array $m): bool
    {
        return in_array($m['status'], ['in_progress', 'pending', 'on_hold'], true) && ($this->isAssignee($m) || $this->isManager($m));
    }

    public function canPlan(array $m): bool
    {
        return $this->isManager($m) && in_array($m['status'], ['requested', 'scheduled', 'in_progress', 'pending', 'on_hold'], true);
    }

    /** Nobody verifies a report that they sent themselves. */
    public function canReview(array $m): bool
    {
        return $m['status'] === 'awaiting_approval' && $this->isApprover($m) && (int) $m['submitted_by'] !== $this->userId();
    }

    public function canCorrect(array $m): bool
    {
        return $m['status'] === 'completed' && $this->isApprover($m);
    }

    public function canSeeCosts(array $m): bool
    {
        return $this->isAssignee($m) || (service('auth')->can('maintenance.costs') && service('auth')->inScope($m['branch_id']));
    }

    public function canAccept(array $m): bool
    {
        return $this->isAssignee($m) && in_array($m['status'], ['requested', 'scheduled'], true)
            && $this->db->table('maintenance_assignments')->where(['open_maintenance_id' => $m['id'], 'status' => 'assigned'])->countAllResults() > 0;
    }

    public function nextStatuses(array $m): array
    {
        return array_values(array_filter(self::FLOW[$m['status']] ?? [], fn ($s) => match ($s) {
            'cancelled'   => $this->isManager($m),
            'in_progress' => $m['technician_id'] && ($this->isAssignee($m) || $this->isManager($m)),
            default       => $this->isAssignee($m) || $this->isManager($m),
        }));
    }

    /**
     * Opens a job.
     *
     * @param array $data    columns of maintenance_records
     * @param array $options template_id and lines (checklist), instructions, distinct (not the same problem as an open job), system (the caller has checked the permission)
     */
    public function create(array $data, array $options = []): int
    {
        return $this->transaction(function () use ($data, $options) {
            $auth   = service('auth');
            $system = ! empty($options['system']) || ! $auth->id();
            $asset  = $this->lock('assets', (int) $data['asset_id'], 'Asset');
            $this->assertMaintainable($asset);
            if (! empty($data['ticket_id'])) {
                $ticket = $this->lock('tickets', (int) $data['ticket_id'], 'Ticket');
                if (! $system && ! service('tickets')->isAssignee($ticket) && ! service('tickets')->isManager($ticket)) {
                    $this->fail('You cannot open maintenance for this ticket.');
                }
                if ((int) $ticket['asset_id'] !== (int) $asset['id']) {
                    $this->fail('The ticket is about different equipment.');
                }
                if ($open = $this->openForTicket((int) $ticket['id'], (int) ($data['request_id'] ?? 0))) {
                    $this->fail("{$open} is already open for this ticket.");
                }
            }
            if (! $system && ! ($auth->can('maintenance.manage', 'allocations.manage') && $auth->inScope($asset['branch_id']))) {
                // A technician may open work for a ticket in their own hands, and takes it on personally.
                if (empty($data['ticket_id']) || ! $auth->can('maintenance.work')) {
                    $this->fail('You cannot open maintenance for this asset.');
                }
                $data['technician_id'] = $auth->id();
            }
            if (empty($options['distinct']) && empty($data['schedule_id']) && empty($data['request_id'])) {
                $same = $this->db->table('maintenance_records')->where(['asset_id' => $asset['id'], 'maintenance_type' => $data['maintenance_type']])->whereIn('status', config('Aaib')->maintenanceOpen)->get()->getRowArray();
                if ($same) {
                    $this->fail("{$same['maintenance_no']} is already open for this asset with the same type. Tick “This is a different problem” if both are needed.");
                }
            }
            $this->checkTechnician($data['technician_id'] ?? null);
            $this->checkDates($data, $system);

            $no     = $this->nextNumber('MNT');
            $status = empty($data['scheduled_date']) ? 'requested' : 'scheduled';
            $data   = array_filter($data, static fn ($v) => $v !== null && $v !== '');
            $id     = $this->insert('maintenance_records', $data + [
                'maintenance_no' => $no, 'branch_id' => $asset['branch_id'], 'status' => $status, 'requested_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now(),
            ]);
            $this->track(['maintenance_id' => $id], null, $status, 'Maintenance created');
            if (! empty($data['technician_id'])) {
                $this->insert('maintenance_assignments', ['maintenance_id' => $id, 'technician_id' => $data['technician_id'], 'assigned_by' => $this->userId() ?: null, 'instructions' => $options['instructions'] ?? null, 'expected_completion' => $data['expected_completion'] ?? null, 'assigned_at' => $this->now()]);
            }
            if (! empty($options['template_id']) || ! empty($options['lines'])) {
                service('inspections')->attach($id, ((int) ($options['template_id'] ?? 0)) ?: null, $options['lines'] ?? [], true);
            }
            service('assets')->history((int) $asset['id'], 'maintenance', 'Maintenance ' . strtolower(label($status)), $no, 'maintenance/' . $id);
            service('audit')->log('maintenance_created', 'maintenance', $id, "{$no}: {$asset['asset_code']}", null, $data);

            $msg      = "{$no}: {$asset['asset_code']} {$asset['name']}" . (empty($data['scheduled_date']) ? '' : ' on ' . fmt_date($data['scheduled_date']));
            $managers = service('notifier')->holders('maintenance.manage', (int) $asset['branch_id']);
            $tech     = $data['technician_id'] ?? null;
            service('notifier')->send([$tech], 'maintenance_assigned', 'Maintenance assigned to you', $msg, 'maintenance/' . $id);
            if ($data['maintenance_type'] === 'emergency') {
                service('notifier')->send(array_diff($managers, [$tech]), 'maintenance_emergency', 'Emergency maintenance', $msg . ', priority ' . ($data['priority'] ?? 'medium'), 'maintenance/' . $id);
            } elseif (! $tech) {
                service('notifier')->send($managers, 'maintenance_requested', 'Maintenance to be planned', $msg, 'maintenance/' . $id);
            }
            if (! empty($data['ticket_id'])) {
                $this->ticketNote((int) $data['ticket_id'], "Maintenance {$no} opened" . (empty($data['scheduled_date']) ? '' : ' for ' . fmt_date($data['scheduled_date'])));
            }

            return $id;
        });
    }

    public function assertMaintainable(array $asset): void
    {
        if (in_array($asset['status'], ['disposed', 'lost'], true) || ! $asset['is_active']) {
            $this->fail('This asset is ' . strtolower($asset['is_active'] ? label($asset['status']) : 'inactive') . ' and cannot be maintained.');
        }
    }

    /** Number of the open request or job of a ticket. A ticket has at most one, others may follow later. */
    public function openForTicket(int $ticketId, int $exceptRequest = 0): ?string
    {
        $job = $this->db->table('maintenance_records')->where('ticket_id', $ticketId)->whereIn('status', config('Aaib')->maintenanceOpen)->get()->getRowArray();
        if ($job) {
            return $job['maintenance_no'];
        }

        return $this->db->table('maintenance_requests')->where('ticket_id', $ticketId)->where('id !=', $exceptRequest)->whereIn('status', config('Aaib')->maintenanceRequestOpen)->get()->getRowArray()['request_no'] ?? null;
    }

    /** @param array $d scheduled_date, start_time, end_time, expected_completion; $old values may stay although they have passed */
    private function checkDates(array $d, bool $system = false, array $old = []): void
    {
        $date = $d['scheduled_date'] ?? null;
        if (! $system && $date && $date < date('Y-m-d') && $date !== ($old['scheduled_date'] ?? null)) {
            $this->fail('The scheduled date cannot be in the past.');
        }
        if (! empty($d['end_time']) && (empty($d['start_time']) || substr($d['end_time'], 0, 5) <= substr($d['start_time'], 0, 5))) {
            $this->fail('The end time must be after the start time.');
        }
        if (! empty($d['expected_completion']) && $d['expected_completion'] < ($date ?: date('Y-m-d')) && $d['expected_completion'] !== ($old['expected_completion'] ?? null)) {
            $this->fail('The expected completion cannot be before the scheduled date.');
        }
    }

    /**
     * Sets the date and the technician. Every technician keeps a line in the assignment history.
     *
     * @param array $data technician_id, scheduled_date, start_time, end_time, expected_completion, priority, instructions, note
     */
    public function assign(int $id, array $data): void
    {
        $this->transaction(function () use ($id, $data) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! $this->canPlan($m)) {
                $this->fail('This maintenance can no longer be planned.');
            }
            $tech = ((int) ($data['technician_id'] ?? 0)) ?: null;
            $note = trim((string) ($data['note'] ?? ''));
            if (! $tech && $m['technician_id']) {
                $this->fail('Choose the technician who takes over the job.');
            }
            $changed = $tech !== null && $tech !== (int) $m['technician_id'];
            $moved   = $data['scheduled_date'] !== $m['scheduled_date'];
            if ($changed) {
                $this->checkTechnician($tech);
            }
            $this->checkDates($data, false, $m);
            if ($note === '' && (($changed && $m['technician_id']) || ($moved && $m['scheduled_date']))) {
                $this->fail('Give a reason when you change the date or the technician.');
            }
            $new = array_intersect_key($data, array_flip(['scheduled_date', 'start_time', 'end_time', 'expected_completion'])) + ['technician_id' => $tech, 'status' => $m['status'] === 'requested' ? 'scheduled' : $m['status'], 'updated_at' => $this->now()];
            if (! empty($data['priority'])) {
                $new['priority'] = $data['priority'];
            }
            if ($moved) {
                $new += ['reminded_at' => null, 'overdue_notified_at' => null];
            } elseif (($data['expected_completion'] ?? null) !== $m['expected_completion']) {
                $new['overdue_notified_at'] = null;
            }
            $this->update('maintenance_records', $id, $new);

            $open = $this->db->table('maintenance_assignments')->where('open_maintenance_id', $id)->get()->getRowArray();
            if ($changed) {
                if ($open) {
                    $this->update('maintenance_assignments', (int) $open['id'], ['status' => 'reassigned', 'ended_at' => $this->now()]);
                }
                $this->insert('maintenance_assignments', ['maintenance_id' => $id, 'technician_id' => $tech, 'assigned_by' => $this->userId(), 'instructions' => $data['instructions'] ?? null, 'expected_completion' => $data['expected_completion'] ?? null, 'assigned_at' => $this->now()]);
            } elseif ($open) {
                $this->update('maintenance_assignments', (int) $open['id'], ['expected_completion' => $data['expected_completion'] ?? null] + (empty($data['instructions']) ? [] : ['instructions' => $data['instructions']]));
            }
            $name  = $tech ? $this->db->table('users')->select('full_name')->where('id', $tech)->get()->getRow()->full_name : '';
            $parts = array_filter([$moved ? ($m['scheduled_date'] ? 'Moved from ' . fmt_date($m['scheduled_date']) . ' to ' : 'Planned for ') . fmt_date($data['scheduled_date']) : '', $changed ? ($m['technician_id'] ? 'Reassigned to ' : 'Assigned to ') . $name : '', $note]);
            $this->track(['maintenance_id' => $id], $m['status'], $new['status'], implode('. ', $parts) ?: 'Plan updated', $m['status'] === $new['status'] ? 'plan' : 'status', $moved || $changed ? array_intersect_key($m, array_flip(['scheduled_date', 'start_time', 'end_time', 'expected_completion', 'technician_id'])) : null);
            service('audit')->log('maintenance_planned', 'maintenance', $id, $m['maintenance_no'], $m, $new);

            $when = $data['scheduled_date'] ? ' is planned for ' . fmt_date($data['scheduled_date']) : ' has no date yet';
            if ($changed) {
                service('notifier')->send([$tech], 'maintenance_assigned', 'Maintenance assigned to you', $m['maintenance_no'] . $when . '.', 'maintenance/' . $id);
                service('notifier')->send([$m['technician_id']], 'maintenance_reassigned', 'Maintenance reassigned', "{$m['maintenance_no']} was given to {$name}. {$note}", 'maintenance');
            }
            if ($moved && $m['scheduled_date']) {
                service('notifier')->send(array_diff([$tech, $m['requested_by']], $changed ? [$tech] : []), 'maintenance_rescheduled', 'Maintenance date changed', "{$m['maintenance_no']}{$when}. {$note}", 'maintenance/' . $id);
            }
            if ($m['ticket_id'] && $moved) {
                $this->ticketNote((int) $m['ticket_id'], $m['maintenance_no'] . $when);
            }
            $this->refresh($id);
        });
    }

    public function accept(int $id): void
    {
        $this->transaction(function () use ($id) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! $this->canAccept($m)) {
                $this->fail('There is nothing to accept.');
            }
            $this->db->table('maintenance_assignments')->where('open_maintenance_id', $id)->update(['status' => 'accepted', 'accepted_at' => $this->now()]);
            $this->track(['maintenance_id' => $id], $m['status'], $m['status'], 'Assignment accepted', 'plan');
            service('audit')->log('maintenance_accepted', 'maintenance', $id, $m['maintenance_no']);
        });
    }

    public function changeStatus(int $id, string $status, string $note): void
    {
        $this->transaction(function () use ($id, $status, $note) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! in_array($status, $this->nextStatuses($m), true)) {
                $this->fail($status === 'in_progress' && ! $m['technician_id'] ? 'Assign a technician before the work starts.' : 'You cannot change this maintenance from ' . label($m['status']) . ' to ' . label($status) . '.');
            }
            if (in_array($status, ['pending', 'on_hold', 'cancelled'], true)) {
                $note = $this->requireText($note, 'Give a reason for this change.');
            }
            $asset = $this->lock('assets', (int) $m['asset_id'], 'Asset');
            $data  = ['status' => $status, 'updated_at' => $this->now()];
            $first = $status === 'in_progress' && ! $m['started_at'];
            if ($first) {
                $this->assertMaintainable($asset);
                if (service('assets')->hasOpenTransfer((int) $asset['id'])) {
                    $this->fail('This asset is being transferred. Start the work after it has arrived.');
                }
                if ($this->db->table('maintenance_work_orders')->where(['maintenance_id' => $id, 'status' => 'created', 'approved_at' => null])->countAllResults()) {
                    $this->fail('The work order must be approved before the work starts.');
                }
                $data += ['started_at' => $this->now(), 'condition_before' => $asset['asset_condition']];
                $this->db->table('maintenance_assignments')->where(['open_maintenance_id' => $id, 'accepted_at' => null])->update(['status' => 'accepted', 'accepted_at' => $this->now()]);
            }
            $this->update('maintenance_records', $id, $data);
            $this->track(['maintenance_id' => $id], $m['status'], $status, $note);

            if ($status === 'in_progress' && $asset['status'] !== 'under_maintenance') {
                service('assets')->apply($asset, ['status' => 'under_maintenance'], 'maintenance', "{$m['maintenance_no']} started", 'asset_updated', $m['maintenance_no'], 'maintenance/' . $id);
            } elseif ($status === 'cancelled') {
                $this->db->table('maintenance_assignments')->where('open_maintenance_id', $id)->update(['status' => 'cancelled', 'ended_at' => $this->now()]);
                if ($m['started_at']) {
                    service('assets')->apply($asset, ['status' => service('assets')->restingStatus($asset, $asset['asset_condition'])], 'maintenance', "{$m['maintenance_no']} cancelled: {$note}", 'asset_updated', $m['maintenance_no'], 'maintenance/' . $id);
                } else {
                    service('assets')->history((int) $asset['id'], 'maintenance', "Maintenance cancelled: {$note}", $m['maintenance_no'], 'maintenance/' . $id);
                }
                if ($m['schedule_id']) {
                    service('maintenanceSchedules')->advance((int) $m['schedule_id'], $m['occurrence_date'] ?? $m['scheduled_date']);
                }
            }
            if ($m['ticket_id']) {
                $this->ticketNote((int) $m['ticket_id'], "Maintenance {$m['maintenance_no']}: " . ($first ? 'work started' : strtolower(label($status))) . ($note !== '' ? ". {$note}" : ''));
                if ($first) {
                    $this->startTicket((int) $m['ticket_id']);
                }
            }
            service('audit')->log('maintenance_status_changed', 'maintenance', $id, $m['maintenance_no'], ['status' => $m['status']], ['status' => $status, 'note' => $note]);
            service('notifier')->send([$m['requested_by'], $m['technician_id']], 'maintenance_status', 'Maintenance ' . strtolower(label($status)), $m['maintenance_no'] . ($note ? ": {$note}" : ''), 'maintenance/' . $id);
            $this->refresh($id);
        });
    }

    /** Moves an assigned ticket to "in progress" when its workflow lets the current user do that. */
    private function startTicket(int $ticketId): void
    {
        $t = $this->db->table('tickets')->where('id', $ticketId)->get()->getRowArray();
        if (in_array($t['status'], ['assigned', 'reopened'], true) && in_array('in_progress', service('tickets')->nextStatuses($t), true)) {
            service('tickets')->changeStatus($ticketId, 'in_progress', 'Maintenance started');
        }
    }

    /** Adds a line to the history of the ticket. The ticket itself is only closed by its own workflow. */
    public function ticketNote(int $ticketId, string $text): void
    {
        $status = $this->db->table('tickets')->select('status')->where('id', $ticketId)->get()->getRow()->status;
        $this->insert('ticket_history', ['ticket_id' => $ticketId, 'user_id' => $this->userId() ?: null, 'event' => 'maintenance', 'from_status' => $status, 'to_status' => $status, 'note' => mb_substr($text, 0, 500), 'created_at' => $this->now()]);
    }

    public function addNote(int $id, string $note, ?array $files): void
    {
        $this->transaction(function () use ($id, $note, $files) {
            $m     = $this->workable($id);
            $count = service('uploads')->attach($files, 'maintenance', 'maintenance_attachments', ['maintenance_id' => $id]);
            if (trim($note) === '' && $count === 0) {
                $this->fail('Write a note or choose a file.');
            }
            $this->track(['maintenance_id' => $id], $m['status'], $m['status'], trim($note) ?: "{$count} file(s) added", 'note');
            service('audit')->log('maintenance_updated', 'maintenance', $id, "{$m['maintenance_no']}: progress recorded");
        });
    }

    /** The technician reports the work. The asset stays under maintenance until somebody verifies the report. */
    public function submitReport(int $id, array $data, ?array $files = null): void
    {
        $this->transaction(function () use ($id, $data, $files) {
            $m = $this->workable($id);
            if ($m['status'] !== 'in_progress') {
                $this->fail('Resume the work before you send the report.');
            }
            $open = $this->db->table('maintenance_inspections')->where(['maintenance_id' => $id, 'completed_at' => null])->countAllResults();
            if ($open) {
                $this->fail("Finish the checklist first: {$open} inspection(s) are still open.");
            }
            if ($data['result'] === 'not_repairable' && ! in_array($data['condition_after'], ['damaged', 'unserviceable'], true)) {
                $this->fail('An asset that cannot be repaired is damaged or unserviceable.');
            }
            if (! empty($data['next_service_date']) && $data['next_service_date'] <= date('Y-m-d')) {
                $this->fail('The next maintenance date must be in the future.');
            }
            $new = array_intersect_key($data, array_flip(self::REPORT)) + ['status' => 'awaiting_approval', 'submitted_by' => $this->userId(), 'submitted_at' => $this->now(), 'verification_note' => null, 'updated_at' => $this->now()];
            $this->update('maintenance_records', $id, $new);
            service('uploads')->attach($files, 'maintenance', 'maintenance_attachments', ['maintenance_id' => $id]);
            $this->track(['maintenance_id' => $id], 'in_progress', 'awaiting_approval', 'Completion report sent');
            if ($m['ticket_id']) {
                $this->ticketNote((int) $m['ticket_id'], "Maintenance {$m['maintenance_no']}: work done, the report waits for verification");
            }
            service('audit')->log('maintenance_report_submitted', 'maintenance', $id, $m['maintenance_no'], $m, $new);
            service('notifier')->send(service('notifier')->holders('maintenance.approve', (int) $m['branch_id']), 'maintenance_report', 'Completion report awaiting approval', "{$m['maintenance_no']}: " . label($data['result']), 'maintenance/' . $id);
            $this->refresh($id);
        });
    }

    /** Verifies the report. Only now the job is completed and the asset changes. */
    public function review(int $id, bool $approve, string $note): void
    {
        $this->transaction(function () use ($id, $approve, $note) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! $this->canReview($m)) {
                $this->fail($m['status'] === 'awaiting_approval' && (int) $m['submitted_by'] === $this->userId() ? 'Somebody else has to verify a report that you sent.' : 'There is no report for you to verify.');
            }
            if (! $approve) {
                $note = $this->requireText($note, 'Say what has to be corrected.');
                $this->update('maintenance_records', $id, ['status' => 'in_progress', 'verification_note' => mb_substr($note, 0, 500), 'updated_at' => $this->now()]);
                $this->track(['maintenance_id' => $id], 'awaiting_approval', 'in_progress', "Report returned: {$note}", 'status', array_intersect_key($m, array_flip([...self::REPORT, 'submitted_at'])));
                service('audit')->log('maintenance_report_returned', 'maintenance', $id, $m['maintenance_no'], null, ['note' => $note]);
                service('notifier')->send([$m['technician_id'], $m['submitted_by']], 'maintenance_report_returned', 'Report returned for correction', "{$m['maintenance_no']}: {$note}", 'maintenance/' . $id);
                $this->refresh($id);

                return;
            }
            $asset = $this->lock('assets', (int) $m['asset_id'], 'Asset');
            $new   = ['status' => 'completed', 'completed_at' => $m['submitted_at'], 'verified_by' => $this->userId(), 'verified_at' => $this->now(), 'verification_note' => $note === '' ? null : mb_substr($note, 0, 500), 'updated_at' => $this->now()];
            $this->update('maintenance_records', $id, $new);
            $next = $m['next_service_date'];
            if ($m['schedule_id']) {
                $next = service('maintenanceSchedules')->advance((int) $m['schedule_id'], $m['occurrence_date'] ?? $m['scheduled_date']) ?? $next;
            }
            $this->db->table('maintenance_assignments')->where('open_maintenance_id', $id)->update(['status' => 'completed', 'ended_at' => $this->now()]);
            $this->db->table('maintenance_expenses')->where(['maintenance_id' => $id, 'status' => 'draft'])->update(['status' => 'approved', 'updated_at' => $this->now()]);
            $this->track(['maintenance_id' => $id], 'awaiting_approval', 'completed', 'Report approved: ' . label($m['result']) . ($note === '' ? '' : ". {$note}"));
            service('assets')->apply($asset, [
                'status' => service('assets')->restingStatus($asset, $m['condition_after']), 'asset_condition' => $m['condition_after'], 'next_service_date' => $next,
            ], 'maintenance', "{$m['maintenance_no']} completed (" . strtolower(label($m['result'])) . ')', 'asset_updated', $m['maintenance_no'], 'maintenance/' . $id);
            if ($m['ticket_id']) {
                $this->ticketNote((int) $m['ticket_id'], "Maintenance {$m['maintenance_no']} completed and verified: " . label($m['result']));
                $this->insert('ticket_comments', ['ticket_id' => $m['ticket_id'], 'user_id' => $this->userId(), 'body' => "Maintenance {$m['maintenance_no']} completed: " . label($m['result']) . '. ' . $m['work_performed'], 'is_internal' => 0, 'created_at' => $this->now()]);
                $tech = $this->db->table('tickets')->select('technician_id')->where('id', $m['ticket_id'])->get()->getRow()->technician_id;
                service('notifier')->send(array_diff([$tech], [$m['technician_id']]), 'maintenance_status', 'Maintenance of your ticket completed', $m['maintenance_no'] . ': ' . label($m['result']), 'tickets/' . $m['ticket_id']);
            }
            service('audit')->log('maintenance_completed', 'maintenance', $id, $m['maintenance_no'], $m, $new);
            $msg = "{$m['maintenance_no']}: {$asset['asset_code']}, " . label($m['result']);
            service('notifier')->send([$m['technician_id'], $m['submitted_by']], 'maintenance_report_approved', 'Completion report approved', $msg, 'maintenance/' . $id);
            service('notifier')->send(array_diff(array_merge([$m['requested_by']], service('notifier')->holders('maintenance.manage', (int) $m['branch_id'])), [$m['technician_id'], $m['submitted_by']]), 'maintenance_completed', 'Maintenance completed', $msg, 'maintenance/' . $id);
            $this->refresh($id);
        });
    }

    /** Corrects the texts of a verified report. The earlier version stays in the history. */
    public function correct(int $id, array $data, string $reason): void
    {
        $reason = $this->requireText($reason, 'Give a reason for the correction.');
        $this->transaction(function () use ($id, $data, $reason) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! $this->canCorrect($m)) {
                $this->fail('You cannot correct this report.');
            }
            $data = array_intersect_key($data, array_flip(['diagnosis', 'work_performed', 'labour_details', 'inspection_details', 'recommendations']));
            // Browsers send line breaks as CR LF
            $data = array_map(static fn ($v) => $v === null ? null : str_replace("\r\n", "\n", $v), $data);
            $old  = array_filter($data, static fn ($v, $k) => str_replace("\r\n", "\n", (string) $m[$k]) !== (string) $v, ARRAY_FILTER_USE_BOTH);
            if (! $old) {
                $this->fail('Nothing was changed.');
            }
            $this->update('maintenance_records', $id, $old + ['updated_at' => $this->now()]);
            $before = array_intersect_key($m, $old);
            $this->track(['maintenance_id' => $id], 'completed', 'completed', "Report corrected: {$reason}", 'correction', $before);
            service('audit')->log('maintenance_report_corrected', 'maintenance', $id, "{$m['maintenance_no']}: {$reason}", $before, $old);
            service('notifier')->send([$m['technician_id']], 'maintenance_status', 'Maintenance report corrected', "{$m['maintenance_no']}: {$reason}", 'maintenance/' . $id);
        });
    }

    /** Reminds once about each planned job inside the reminder period and once about each overdue job. */
    public function sendReminders(): int
    {
        $until = date('Y-m-d', strtotime('+' . (int) service('settings')->get('maintenance_reminder_days') . ' days'));
        $jobs  = fn () => $this->db->table('maintenance_records')->select('maintenance_records.*, a.asset_code, a.name asset_name')->join('assets a', 'a.id = maintenance_records.asset_id');
        $soon  = $jobs()->where('maintenance_records.status', 'scheduled')->where('maintenance_records.reminded_at', null)->where('maintenance_records.scheduled_date >=', date('Y-m-d'))->where('maintenance_records.scheduled_date <=', $until)->get()->getResultArray();
        $late  = $jobs()->where(MaintenanceModel::late(), null, false)->where('maintenance_records.overdue_notified_at', null)->get()->getResultArray();
        foreach ($soon as $m) {
            $this->transaction(function () use ($m) {
                $users = $m['technician_id'] ? [$m['technician_id']] : service('notifier')->holders('maintenance.manage', (int) $m['branch_id']);
                service('notifier')->send($users, 'maintenance_upcoming', 'Upcoming maintenance', "{$m['maintenance_no']}: {$m['asset_code']} {$m['asset_name']} on " . fmt_date($m['scheduled_date']), 'maintenance/' . $m['id'], true);
                $this->update('maintenance_records', (int) $m['id'], ['reminded_at' => $this->now()]);
            });
        }
        foreach ($late as $m) {
            $this->transaction(function () use ($m) {
                $due = $m['started_at'] ? $m['expected_completion'] : $m['scheduled_date'];
                service('notifier')->send(array_merge([$m['technician_id']], service('notifier')->holders('maintenance.manage', (int) $m['branch_id'])), 'maintenance_overdue', 'Overdue maintenance',
                    "{$m['maintenance_no']}: {$m['asset_code']} {$m['asset_name']} was " . ($m['started_at'] ? 'expected to be finished by ' : 'planned for ') . fmt_date($due), 'maintenance/' . $m['id'], true);
                $this->update('maintenance_records', (int) $m['id'], ['overdue_notified_at' => $this->now()]);
            });
        }

        return count($soon) + count($late);
    }

    /** Locks a job on which the current user may record work. */
    public function workable(int $id): array
    {
        $m = $this->lock('maintenance_records', $id, 'Maintenance');
        if (! $this->canWork($m)) {
            $this->fail('This maintenance is not open for you to work on.');
        }

        return $m;
    }

    public function checkTechnician(int|string|null $id): void
    {
        if ($id && ! in_array((int) $id, array_map('intval', service('notifier')->holders('maintenance.work')), true)) {
            $this->fail('Choose an active technician.');
        }
    }

    /** Adds a line to the history. $ref names its owner: maintenance_id, request_id or schedule_id. */
    public function track(array $ref, ?string $from, ?string $to, string $note, string $event = 'status', ?array $details = null): void
    {
        $this->insert('maintenance_history', $ref + ['user_id' => $this->userId() ?: null, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'note' => $note === '' ? null : mb_substr($note, 0, 1000), 'details' => $details ? json_encode($details) : null, 'created_at' => $this->now()]);
    }

    /** Brings the work order and the request in line with the job. */
    public function refresh(int $id): void
    {
        $m     = $this->db->table('maintenance_records')->where('id', $id)->get()->getRowArray();
        $order = $this->db->table('maintenance_work_orders')->where('maintenance_id', $id)->get()->getRowArray();
        if ($order) {
            $status = match (true) {
                in_array($m['status'], ['completed', 'cancelled'], true)              => $m['status'],
                in_array($m['status'], ['in_progress', 'awaiting_approval'], true)    => 'in_progress',
                in_array($m['status'], ['pending', 'on_hold'], true)                  => 'on_hold',
                ! $order['approved_at']                                               => 'created',
                default                                                               => $m['technician_id'] ? 'assigned' : 'approved',
            };
            if ($status !== $order['status']) {
                $this->update('maintenance_work_orders', (int) $order['id'], ['status' => $status, 'updated_at' => $this->now()]);
                $this->track(['maintenance_id' => $id], $m['status'], $m['status'], "{$order['work_order_no']}: " . strtolower(label($status)), 'work_order');
            }
        }
        if ($m['request_id']) {
            $status  = ['requested' => 'approved', 'scheduled' => 'scheduled', 'completed' => 'completed', 'cancelled' => 'cancelled'][$m['status']] ?? 'in_progress';
            $request = $this->db->table('maintenance_requests')->where('id', $m['request_id'])->get()->getRowArray();
            if ($request['status'] !== $status) {
                $this->update('maintenance_requests', (int) $request['id'], ['status' => $status, 'updated_at' => $this->now()]);
                $this->track(['request_id' => $request['id']], $request['status'], $status, $status === 'scheduled' ? 'Planned for ' . fmt_date($m['scheduled_date']) : '');
                // The requester of the job already hears about the other steps; the link must be one they can open.
                service('notifier')->send([$request['requester_id']], 'maintenance_request_progress', 'Your maintenance request: ' . strtolower(label($status)), $request['request_no'], 'maintenance/requests/' . $request['id']);
            }
        }
    }
}
