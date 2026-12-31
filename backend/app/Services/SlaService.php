<?php

namespace App\Services;

use App\Models\TicketSlaModel;

/**
 * Response and resolution targets of tickets. Nothing is assumed: without a target a ticket
 * has no due date and is never shown as late.
 */
class SlaService extends BaseService
{
    /** Moment at which a target ends, or NULL when the priority has none. $kind: response, resolution */
    public function due(string $priority, string $kind, int $from): ?string
    {
        $hours = $this->db->table('ticket_sla_policies')->where('priority', $priority)->get()->getRowArray()[$kind . '_hours'] ?? null;

        return $hours === null ? null : date('Y-m-d H:i:s', $this->add($from, (float) $hours));
    }

    /** Adds hours, counting only working time when the calendar says so. */
    public function add(int $from, float $hours): int
    {
        $left = (int) round($hours * 3600);
        $set  = service('settings');
        if ($set->get('sla_calendar') !== 'working') {
            return $from + $left;
        }
        $days     = explode(',', $set->get('sla_days'));
        $holidays = preg_split('/\s+/', $set->get('sla_holidays'), -1, PREG_SPLIT_NO_EMPTY);
        $t        = $from;
        for ($i = 0; $i < 10000; $i++) {
            $day = date('Y-m-d', $t);
            if (in_array(date('N', $t), $days, true) && ! in_array($day, $holidays, true)) {
                $t   = max($t, strtotime("{$day} " . $set->get('sla_start')));
                $end = strtotime("{$day} " . $set->get('sla_end'));
                if ($t < $end) {
                    if ($left <= $end - $t) {
                        return $t + $left;
                    }
                    $left -= $end - $t;
                }
            }
            $t = strtotime("{$day} +1 day");
        }

        return $t;
    }

    /** none, running, met or missed */
    public function state(?string $due, ?string $done): string
    {
        return match (true) {
            ! $due        => 'none',
            $done !== null => $done <= $due ? 'met' : 'missed',
            default       => $this->now() > $due ? 'missed' : 'running',
        };
    }

    /** @param array<string,array{description:string,response_hours:?string,resolution_hours:?string}> $policies */
    public function savePolicies(array $policies): void
    {
        $this->transaction(function () use ($policies) {
            $old = model(TicketSlaModel::class)->byPriority();
            foreach ($policies as $priority => $p) {
                foreach (['response_hours' => 'response', 'resolution_hours' => 'resolution'] as $key => $name) {
                    if ($p[$key] !== null && (! is_numeric($p[$key]) || $p[$key] < 0.1 || $p[$key] > 8760)) {
                        $this->fail(label($priority) . ": the {$name} target must be between 0.1 and 8760 hours, or empty.");
                    }
                }
                if ($p['response_hours'] !== null && $p['resolution_hours'] !== null && (float) $p['response_hours'] > (float) $p['resolution_hours']) {
                    $this->fail(label($priority) . ': the response target cannot be longer than the resolution target.');
                }
                $new = ['description' => $p['description'], 'response_hours' => $p['response_hours'] === null ? null : sprintf('%.1f', $p['response_hours']), 'resolution_hours' => $p['resolution_hours'] === null ? null : sprintf('%.1f', $p['resolution_hours'])];
                $was = array_intersect_key($old[$priority], $new);
                if ($new !== $was) {
                    $this->update('ticket_sla_policies', (int) $old[$priority]['id'], $new + ['updated_by' => $this->userId(), 'updated_at' => $this->now()]);
                    service('audit')->log('sla_policy_updated', 'tickets', (int) $old[$priority]['id'], 'Targets for ' . $priority . ' priority', $was, $new);
                }
            }
        });
    }

    /** Checks and saves the calendar and the general ticket rules. */
    public function saveRules(array $rules): void
    {
        $holidays = preg_split('/\s+/', (string) $rules['sla_holidays'], -1, PREG_SPLIT_NO_EMPTY);
        foreach ($holidays as $h) {
            if (! is_date($h)) {
                $this->fail("“{$h}” is not a date. Write holidays as 2026-12-25, one on each line.");
            }
        }
        sort($holidays);
        $rules['sla_holidays'] = implode("\n", array_unique($holidays));
        if ($rules['sla_calendar'] === 'working') {
            if ($rules['sla_days'] === '') {
                $this->fail('Choose at least one working day.');
            }
            if ($rules['sla_start'] === '' || $rules['sla_end'] === '' || $rules['sla_start'] >= $rules['sla_end']) {
                $this->fail('Enter the working hours. The end must be later than the start.');
            }
        }
        service('settings')->save($rules);
    }

    /**
     * Warnings about due dates and missed targets. Each date is reported once, so this can run
     * as often as wanted; a changed date is reported again.
     */
    public function sendReminders(): int
    {
        $now   = $this->now();
        $soon  = date('Y-m-d H:i:s', time() + 3600 * (int) service('settings')->get('ticket_reminder_hours'));
        $rows  = $this->db->table('tickets')->whereIn('status', config('Aaib')->ticketOpen)
            ->groupStart()->where('due_at <=', $soon)->orGroupStart()->where('response_due_at <', $now)->where('first_response_at', null)->groupEnd()->groupEnd()
            ->orderBy('id')->get()->getResultArray();
        $count = 0;
        foreach ($rows as $t) {
            $managers = service('notifier')->holders('tickets.assign', (int) $t['branch_id']);
            $text     = "{$t['ticket_no']}: {$t['subject']}";
            if ($t['due_at'] && $t['due_at'] < $now) {
                $count += $this->once($t, 'overdue_notified_for', $t['due_at'], [...$managers, $t['technician_id']], 'ticket_overdue', 'Ticket overdue', "{$text} was due on " . fmt_datetime($t['due_at']) . '.');
            } elseif ($t['due_at'] && $t['due_at'] <= $soon) {
                $count += $this->once($t, 'due_notified_for', $t['due_at'], $t['technician_id'] ? [$t['technician_id']] : $managers, 'ticket_due_soon', 'Ticket due soon', "{$text} is due on " . fmt_datetime($t['due_at']) . '.');
            }
            if (! $t['first_response_at'] && $t['response_due_at'] && $t['response_due_at'] < $now) {
                $count += $this->once($t, 'response_notified_for', $t['response_due_at'], $managers, 'ticket_response_late', 'First response is late', "{$text} should have been answered by " . fmt_datetime($t['response_due_at']) . '.');
            }
        }

        return $count;
    }

    /** The conditional update makes sure that two jobs running together do not both send. */
    private function once(array $t, string $column, string $date, array $users, string $type, string $title, string $message): int
    {
        return $this->transaction(function () use ($t, $column, $date, $users, $type, $title, $message) {
            $this->db->query("UPDATE tickets SET {$column} = ? WHERE id = ? AND ({$column} IS NULL OR {$column} <> ?)", [$date, $t['id'], $date]);
            if (! $this->db->affectedRows()) {
                return 0;
            }
            service('notifier')->send($users, $type, $title, $message, 'tickets/' . $t['id'], true);

            return 1;
        });
    }
}
