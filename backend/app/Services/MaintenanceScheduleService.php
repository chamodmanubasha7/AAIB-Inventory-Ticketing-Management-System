<?php

namespace App\Services;

/**
 * Recurring maintenance. All dates of a schedule are counted from its start date, so a job
 * that is done late or early never moves the rhythm.
 */
class MaintenanceScheduleService extends BaseService
{
    private const MONTHS = ['monthly' => 1, 'quarterly' => 3, 'half_yearly' => 6, 'yearly' => 12];
    private const DAYS   = ['daily' => 1, 'weekly' => 7];

    /** Date number $n of a schedule, 0 being the start date. The 31st becomes the last day of shorter months. */
    private function date(array $s, int $n): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $s['start_date']));
        if ($step = self::MONTHS[$s['recurrence']] ?? 0) {
            $month = $m - 1 + $n * $step;
            $y += intdiv($month, 12);
            $m = $month % 12 + 1;

            return sprintf('%04d-%02d-%02d', $y, $m, min($d, (int) date('t', mktime(12, 0, 0, $m, 1, $y))));
        }

        return date('Y-m-d', mktime(12, 0, 0, $m, $d + $n * $this->days($s), $y));
    }

    private function days(array $s): int
    {
        return self::DAYS[$s['recurrence']] ?? max(1, (int) $s['interval_days']);
    }

    /** Dates of a schedule in a period, both ends included. */
    public function dates(array $s, string $from, string $to, int $limit = 400): array
    {
        $to = $s['end_date'] ? min($to, $s['end_date']) : $to;
        if ($s['recurrence'] === 'once') {
            return $s['start_date'] >= $from && $s['start_date'] <= $to ? [$s['start_date']] : [];
        }
        $n = 0;
        if ($from > $s['start_date']) {
            $gap = (int) round((strtotime($from . ' 12:00') - strtotime($s['start_date'] . ' 12:00')) / 86400);
            $n   = max(0, isset(self::MONTHS[$s['recurrence']]) ? intdiv($gap, 31 * self::MONTHS[$s['recurrence']]) - 1 : intdiv($gap, $this->days($s)) - 1);
        }
        $out = [];
        for (; count($out) < $limit && ($d = $this->date($s, $n)) <= $to; $n++) {
            if ($d >= $from) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /** First date after the given day, or NULL when the schedule has ended. */
    public function next(array $s, string $after): ?string
    {
        return $this->dates($s, date('Y-m-d', strtotime($after . ' 12:00 +1 day')), '9999-12-31', 1)[0] ?? null;
    }

    public function save(?int $id, array $data): int
    {
        return $this->transaction(function () use ($id, $data) {
            $asset = $this->lock('assets', (int) $data['asset_id'], 'Asset');
            if (! service('auth')->inScope($asset['branch_id'])) {
                $this->fail('Choose an asset in use in your branch.');
            }
            service('maintenance')->assertMaintainable($asset);
            service('maintenance')->checkTechnician($data['technician_id'] ?? null);
            if ($data['recurrence'] === 'custom' && empty($data['interval_days'])) {
                $this->fail('Enter after how many days the work is repeated.');
            }
            $data['interval_days'] = $data['recurrence'] === 'custom' ? $data['interval_days'] : null;
            if ($data['end_date'] && $data['end_date'] < $data['start_date']) {
                $this->fail('The end date cannot be before the start date.');
            }
            if ($data['end_time'] && (! $data['start_time'] || substr($data['end_time'], 0, 5) <= substr($data['start_time'], 0, 5))) {
                $this->fail('The end time must be after the start time.');
            }
            $twin = $this->db->table('maintenance_schedules')->where(['asset_id' => $asset['id'], 'title' => $data['title']])->whereIn('status', ['active', 'paused'])->where('id !=', $id ?? 0)->get()->getRowArray();
            if ($twin) {
                $this->fail("{$twin['schedule_no']} has the same title for this asset. Change that schedule instead.");
            }
            $old = null;
            if ($id) {
                $old = $this->lock('maintenance_schedules', $id, 'Schedule');
                $this->assertScope($old);
                if (! in_array($old['status'], ['active', 'paused'], true)) {
                    $this->fail('This schedule has ended. Create a new one.');
                }
                if ((int) $old['asset_id'] !== (int) $asset['id'] && $this->db->table('maintenance_records')->where('schedule_id', $id)->countAllResults()) {
                    $this->fail('Jobs were already created for the asset of this schedule. Create a new schedule for the other asset.');
                }
            }
            $done                  = $id ? $this->db->table('maintenance_records')->selectMax('occurrence_date', 'd')->where('schedule_id', $id)->get()->getRow()->d : null;
            $data['next_due_date'] = $this->next($data, max(date('Y-m-d', strtotime('-1 day')), (string) $done));
            if (! $data['next_due_date'] && ! $this->hasOpenJob((int) $id)) {
                $this->fail('This schedule has no date in the future.');
            }
            if ($id) {
                $this->update('maintenance_schedules', $id, $data + ['updated_at' => $this->now()]);
                $changes = array_filter(array_diff_key($data, ['next_due_date' => 1]), static fn ($v, $k) => (string) $v !== (str_ends_with($k, '_time') ? substr((string) $old[$k], 0, 5) : (string) $old[$k]), ARRAY_FILTER_USE_BOTH);
                if ($changes) {
                    $names = implode(', ', array_map(static fn ($k) => strtolower(label(str_replace('_id', '', $k))), array_keys($changes)));
                    service('maintenance')->track(['schedule_id' => $id], $old['status'], $old['status'], "Changed: {$names}", 'plan', array_intersect_key($old, $changes));
                }
                service('audit')->log('schedule_updated', 'maintenance', $id, $data['title'], $old, $data);
            } else {
                $id = $this->insert('maintenance_schedules', $data + ['schedule_no' => $this->nextNumber('MSC'), 'status' => 'active', 'created_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()]);
                service('maintenance')->track(['schedule_id' => $id], null, 'active', 'Schedule created');
                service('audit')->log('schedule_created', 'maintenance', $id, $data['title'], null, $data);
            }
            $moved = ! $old || $old['next_due_date'] !== $data['next_due_date'] || (int) $old['technician_id'] !== (int) $data['technician_id'];
            if ($moved) {
                service('notifier')->send([$data['technician_id']], 'maintenance_schedule', $old ? 'Maintenance schedule changed' : 'New maintenance schedule', "{$data['title']}: {$asset['asset_code']}" . ($data['next_due_date'] ? ', next on ' . fmt_date($data['next_due_date']) : ''), 'maintenance');
            }

            return $id;
        });
    }

    private function hasOpenJob(int $id): bool
    {
        return $id && $this->db->table('maintenance_records')->where('schedule_id', $id)->whereIn('status', config('Aaib')->maintenanceOpen)->countAllResults() > 0;
    }

    public function assertScope(array $schedule): void
    {
        if (! service('auth')->inScope($this->db->table('assets')->select('branch_id')->where('id', $schedule['asset_id'])->get()->getRow()->branch_id)) {
            $this->fail('This schedule belongs to another branch.');
        }
    }

    public function setStatus(int $id, string $status, string $reason): void
    {
        $this->transaction(function () use ($id, $status, $reason) {
            $s = $this->lock('maintenance_schedules', $id, 'Schedule');
            $this->assertScope($s);
            if (! in_array($status, ['active' => ['paused', 'cancelled'], 'paused' => ['active', 'cancelled']][$s['status']] ?? [], true)) {
                $this->fail('This schedule cannot be changed that way.');
            }
            $new = ['status' => $status, 'updated_at' => $this->now()];
            if ($status === 'cancelled') {
                $reason               = $this->requireText($reason, 'Give a reason for the cancellation.');
                $new['next_due_date'] = null;
            } elseif ($status === 'active') {
                service('maintenance')->assertMaintainable($this->lock('assets', (int) $s['asset_id'], 'Asset'));
                $new['next_due_date'] = $this->next($s, $this->after($id, null)) ?? $this->fail('This schedule has no date in the future. Edit its dates first.');
            }
            $this->update('maintenance_schedules', $id, $new);
            service('maintenance')->track(['schedule_id' => $id], $s['status'], $status, $reason);
            service('audit')->log('schedule_' . ($status === 'active' ? 'activated' : $status), 'maintenance', $id, $s['title'], ['status' => $s['status']], ['status' => $status, 'reason' => $reason]);
            service('notifier')->send([$s['technician_id']], 'maintenance_schedule', 'Maintenance schedule ' . ($status === 'active' ? 'resumed' : $status), $s['title'] . ($reason ? ": {$reason}" : ''), 'maintenance');
        });
    }

    /** Disposed assets need no more maintenance. */
    public function endForAsset(int $assetId): void
    {
        foreach ($this->db->table('maintenance_schedules')->where('asset_id', $assetId)->whereIn('status', ['active', 'paused'])->get()->getResultArray() as $s) {
            $this->update('maintenance_schedules', (int) $s['id'], ['status' => 'cancelled', 'next_due_date' => null, 'updated_at' => $this->now()]);
            service('maintenance')->track(['schedule_id' => $s['id']], $s['status'], 'cancelled', 'The asset was disposed');
        }
    }

    /** No date before today and none that already had a job. */
    private function after(int $id, ?string $occurrence): string
    {
        $last = $this->db->table('maintenance_records')->selectMax('occurrence_date', 'd')->where('schedule_id', $id)->get()->getRow()->d;

        return max(date('Y-m-d', strtotime('-1 day')), (string) $last, (string) $occurrence);
    }

    /** Moves on after a job was completed or cancelled. Dates missed in the meantime are skipped and noted. */
    public function advance(int $id, ?string $occurrence): ?string
    {
        $s = $this->lock('maintenance_schedules', $id, 'Schedule');
        if (! in_array($s['status'], ['active', 'paused'], true)) {
            return null;
        }
        $next = $this->next($s, $this->after($id, $occurrence));
        $this->update('maintenance_schedules', $id, ['next_due_date' => $next, 'status' => $next ? $s['status'] : 'completed', 'updated_at' => $this->now()]);
        $missed = $occurrence ? $this->dates($s, date('Y-m-d', strtotime($occurrence . ' 12:00 +1 day')), date('Y-m-d', strtotime('-1 day'))) : [];
        if ($missed) {
            service('maintenance')->track(['schedule_id' => $id], $s['status'], $s['status'], count($missed) . ' date(s) were missed and skipped: ' . implode(', ', array_map('fmt_date', array_slice($missed, 0, 12))) . (count($missed) > 12 ? ' …' : ''), 'plan');
        }
        service('maintenance')->track(['schedule_id' => $id], $s['status'], $next ? $s['status'] : 'completed', $next ? 'Next date: ' . fmt_date($next) : 'No date is left', $next ? 'plan' : 'status');

        return $next;
    }

    /** Opens a job for every schedule that falls due within the reminder period; one open job per schedule. */
    public function generateDue(?int $branchId = null): int
    {
        $until = date('Y-m-d', strtotime('+' . (int) service('settings')->get('maintenance_reminder_days') . ' days'));
        $b     = $this->db->table('maintenance_schedules s')->select('s.id')->join('assets a', "a.id = s.asset_id AND a.is_active = 1 AND a.status NOT IN ('disposed','lost')")->where('s.status', 'active')->where('s.next_due_date <=', $until);
        if ($branchId !== null) {
            $b->where('a.branch_id', $branchId);
        }
        $count = 0;
        foreach (array_column($b->get()->getResultArray(), 'id') as $id) {
            $count += $this->transaction(function () use ($id, $until) {
                // Read again under lock: another run may have been faster.
                $s = $this->lock('maintenance_schedules', (int) $id, 'Schedule');
                if ($s['status'] !== 'active' || ! $s['next_due_date'] || $s['next_due_date'] > $until || $this->hasOpenJob((int) $id)) {
                    return 0;
                }
                if ($this->db->table('maintenance_records')->where(['schedule_id' => $id, 'occurrence_date' => $s['next_due_date']])->countAllResults()) {
                    $this->advance((int) $id, $s['next_due_date']);

                    return 0;
                }
                service('maintenance')->create([
                    'asset_id' => $s['asset_id'], 'schedule_id' => $id, 'occurrence_date' => $s['next_due_date'], 'maintenance_type' => $s['maintenance_type'], 'priority' => $s['priority'], 'technician_id' => $s['technician_id'],
                    'scheduled_date' => $s['next_due_date'], 'start_time' => $s['start_time'], 'end_time' => $s['end_time'], 'problem_description' => $s['title'] . ($s['description'] ? "\n" . $s['description'] : ''), 'requested_by' => $this->userId() ?: $s['created_by'],
                ], ['system' => true, 'template_id' => $s['template_id'], 'instructions' => $s['instructions']]);
                service('maintenance')->track(['schedule_id' => $id], 'active', 'active', 'Job created for ' . fmt_date($s['next_due_date']), 'plan');

                return 1;
            });
        }

        return $count;
    }
}
