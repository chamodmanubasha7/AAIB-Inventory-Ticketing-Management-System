<?php

namespace App\Services;

use App\Models\TicketTransitionModel;

/** The configurable part of the ticket workflow: which step exists, who may take it, and whether it needs a reason. */
class TicketWorkflowService extends BaseService
{
    /** These steps always need a text, whatever is configured. */
    public const NOTE_ALWAYS = ['rejected', 'reopened', 'resolved'];

    private ?array $steps = null;

    /** Active steps that start at a status: to_status => row */
    public function from(string $status): array
    {
        if ($this->steps === null) {
            $this->steps = [];
            foreach (model(TicketTransitionModel::class)->ordered() as $s) {
                if ($s['is_active']) {
                    $this->steps[$s['from_status']][$s['to_status']] = $s;
                }
            }
        }

        return $this->steps[$status] ?? [];
    }

    public function needsNote(string $from, string $to): bool
    {
        return in_array($to, self::NOTE_ALWAYS, true) || ! empty($this->from($from)[$to]['note_required']);
    }

    /**
     * Steps that can be configured at all. "Assigned" is reached by assigning a technician,
     * only solved tickets are closed, and finished tickets can only be reopened.
     */
    public function isPossible(string $from, string $to): bool
    {
        $all = config('Aaib')->ticketStatuses;

        return $from !== $to && in_array($from, $all, true) && in_array($to, $all, true) && match (true) {
            in_array($to, ['submitted', 'assigned'], true) => false,
            $to === 'reopened'                             => in_array($from, ['resolved', 'closed', 'rejected'], true),
            $from === 'resolved'                           => $to === 'closed',
            in_array($from, ['closed', 'rejected'], true)  => false,
            default                                        => $to !== 'closed',
        };
    }

    /** @param array<int|string,mixed> $rows id => [column => "1"] */
    public function save(array $rows): void
    {
        $this->transaction(function () use ($rows) {
            foreach (model(TicketTransitionModel::class)->ordered() as $s) {
                $in  = is_array($rows[$s['id']] ?? null) ? $rows[$s['id']] : [];
                $new = [];
                foreach (['by_manager', 'by_technician', 'by_requester', 'note_required', 'is_active'] as $c) {
                    $new[$c] = ($in[$c] ?? '') === '1' ? 1 : 0;
                }
                if ($new['is_active'] && ! $new['by_manager'] && ! $new['by_technician'] && ! $new['by_requester']) {
                    $this->fail('Choose who may change a ticket from ' . label($s['from_status']) . ' to ' . label($s['to_status']) . ', or switch the step off.');
                }
                $new['note_required'] = in_array($s['to_status'], self::NOTE_ALWAYS, true) ? 1 : $new['note_required'];
                $old = array_map('intval', array_intersect_key($s, $new));
                if (array_diff_assoc($new, $old)) {
                    $this->update('ticket_status_transitions', (int) $s['id'], $new + ['updated_by' => $this->userId(), 'updated_at' => $this->now()]);
                    service('audit')->log('workflow_updated', 'tickets', (int) $s['id'], label($s['from_status']) . ' to ' . label($s['to_status']), $old, $new);
                }
            }
        });
        $this->steps = null;
    }

    public function add(string $from, string $to, string $who): void
    {
        if (! in_array($who, ['by_manager', 'by_technician', 'by_requester'], true) || ! $this->isPossible($from, $to)) {
            $this->fail('This step is not possible. A ticket is closed only after it was resolved, finished tickets can only be reopened, and “Assigned” is set by assigning a technician.');
        }
        $this->transaction(function () use ($from, $to, $who) {
            if ($this->db->table('ticket_status_transitions')->where(['from_status' => $from, 'to_status' => $to])->countAllResults()) {
                $this->fail('This step is already in the list. Switch it on there.');
            }
            $row = ['from_status' => $from, 'to_status' => $to, $who => 1, 'note_required' => (int) in_array($to, self::NOTE_ALWAYS, true)];
            $id  = $this->insert('ticket_status_transitions', $row + ['updated_by' => $this->userId(), 'updated_at' => $this->now()]);
            service('audit')->log('workflow_updated', 'tickets', $id, label($from) . ' to ' . label($to) . ' added', null, $row);
        });
        $this->steps = null;
    }
}
