<?php

namespace App\Services;

/** Checklist templates and the inspections made with them. An inspection keeps its own copy of the questions. */
class InspectionService extends BaseService
{
    /** @param string[] $lines "question" or "question | how to check it" */
    public function saveTemplate(?int $id, array $data, array $lines): int
    {
        if (! $lines) {
            $this->fail('Enter at least one question.');
        }
        $items = array_map(static function (string $line): array {
            [$question, $how] = array_map('trim', explode('|', $line, 2)) + [1 => ''];

            return ['question' => mb_substr($question, 0, 255), 'instructions' => $how === '' ? null : mb_substr($how, 0, 500)];
        }, $lines);

        return $this->transaction(function () use ($id, $data, $items) {
            if ($this->db->table('maintenance_checklist_templates')->where('name', $data['name'])->where('id !=', $id ?? 0)->countAllResults()) {
                $this->fail('There is already a checklist with this name.');
            }
            $old = null;
            if ($id) {
                $old          = $this->lock('maintenance_checklist_templates', $id, 'Checklist');
                $old['items'] = $this->db->table('maintenance_checklist_items')->select('question, instructions')->where('template_id', $id)->orderBy('position')->get()->getResultArray();
                $this->update('maintenance_checklist_templates', $id, $data + ['updated_at' => $this->now()]);
                $this->db->table('maintenance_checklist_items')->where('template_id', $id)->delete();
            } else {
                $id = $this->insert('maintenance_checklist_templates', $data + ['created_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()]);
            }
            foreach ($items as $i => $item) {
                $this->insert('maintenance_checklist_items', ['template_id' => $id, 'position' => $i + 1] + $item);
            }
            $text = static fn (array $list) => implode('; ', array_column($list, 'question'));
            service('audit')->log($old ? 'checklist_updated' : 'checklist_created', 'maintenance', $id, $data['name'], $old ? ['items' => $text($old['items'])] + $old : null, $data + ['items' => $text($items)]);

            return $id;
        });
    }

    public function toggleTemplate(int $id): bool
    {
        $t  = $this->db->table('maintenance_checklist_templates')->where('id', $id)->get()->getRowArray();
        $on = ! $t['is_active'];
        $this->update('maintenance_checklist_templates', $id, ['is_active' => (int) $on, 'updated_at' => $this->now()]);
        service('audit')->log($on ? 'checklist_activated' : 'checklist_deactivated', 'maintenance', $id, $t['name']);

        return $on;
    }

    /** A checklist can be added until the report is sent. */
    public function canAttach(array $m): bool
    {
        return in_array($m['status'], ['requested', 'scheduled', 'in_progress', 'pending', 'on_hold'], true) && (service('maintenance')->isManager($m) || service('maintenance')->isAssignee($m));
    }

    /** Gives a job a checklist: copies the questions of a template and adds own lines. */
    public function attach(int $maintenanceId, ?int $templateId, array $lines = [], bool $system = false): int
    {
        return $this->transaction(function () use ($maintenanceId, $templateId, $lines, $system) {
            $m = $this->lock('maintenance_records', $maintenanceId, 'Maintenance');
            if (! $system && ! $this->canAttach($m)) {
                $this->fail('You cannot add a checklist to this maintenance.');
            }
            $t     = $templateId ? $this->db->table('maintenance_checklist_templates')->where('id', $templateId)->get()->getRowArray() ?? $this->fail('Choose a checklist.') : null;
            if ($t && ! $t['is_active'] && ! $system) {
                $this->fail('This checklist is no longer in use.');
            }
            $items = $t ? $this->db->table('maintenance_checklist_items')->select('question, instructions')->where('template_id', $templateId)->orderBy('position')->get()->getResultArray() : [];
            foreach ($lines as $line) {
                $items[] = ['question' => mb_substr($line, 0, 255), 'instructions' => null];
            }
            if (! $items) {
                $this->fail('Choose a checklist or enter questions.');
            }
            if ($t && $this->db->table('maintenance_inspections')->where(['maintenance_id' => $maintenanceId, 'template_id' => $templateId, 'completed_at' => null])->countAllResults()) {
                $this->fail('This checklist is already open for this job.');
            }
            $id = $this->insert('maintenance_inspections', ['inspection_no' => $this->nextNumber('INS'), 'maintenance_id' => $maintenanceId, 'template_id' => $templateId, 'title' => $t['name'] ?? 'Checklist', 'instructions' => $t['instructions'] ?? null, 'created_by' => $this->userId() ?: null, 'created_at' => $this->now(), 'updated_at' => $this->now()]);
            foreach ($items as $i => $item) {
                $this->insert('maintenance_inspection_results', ['inspection_id' => $id, 'position' => $i + 1] + $item);
            }
            if (! $system) {
                service('maintenance')->track(['maintenance_id' => $maintenanceId], $m['status'], $m['status'], 'Checklist added: ' . ($t['name'] ?? 'own questions'), 'inspection');
            }

            return $id;
        });
    }

    public function canRecord(array $inspection, array $m): bool
    {
        return ! $inspection['completed_at'] && service('maintenance')->canWork($m);
    }

    /**
     * Saves the answers. With $finish the inspection is closed and its answers stay as they are.
     *
     * @param array $answers result id => [outcome, note]
     */
    public function record(int $id, array $answers, string $notes, bool $finish): array
    {
        return $this->transaction(function () use ($id, $answers, $notes, $finish) {
            $i = $this->lock('maintenance_inspections', $id, 'Inspection');
            if ($i['completed_at']) {
                $this->fail('This inspection is completed and can no longer be changed.');
            }
            $m     = service('maintenance')->workable((int) $i['maintenance_id']);
            $lines = $this->db->table('maintenance_inspection_results')->where('inspection_id', $id)->orderBy('position')->get()->getResultArray();
            $found = [];
            foreach ($lines as $l) {
                [$outcome, $note] = ($answers[$l['id']] ?? []) + [null, null];
                $outcome = in_array($outcome, config('Aaib')->inspectionOutcomes, true) ? $outcome : null;
                $note    = trim((string) $note) === '' ? null : mb_substr(trim((string) $note), 0, 500);
                if ($finish && ! $outcome) {
                    $this->fail("“{$l['question']}” has no result yet.");
                }
                if ($finish && in_array($outcome, ['fail', 'requires_attention'], true) && ! $note) {
                    $this->fail("Describe what is wrong: “{$l['question']}”.");
                }
                if ($outcome !== $l['outcome'] || $note !== $l['note']) {
                    $this->update('maintenance_inspection_results', (int) $l['id'], ['outcome' => $outcome, 'note' => $note, 'recorded_by' => $this->userId(), 'recorded_at' => $this->now()]);
                }
                $found[$outcome ?? ''] = true;
            }
            $worst = isset($found['fail']) ? 'fail' : (isset($found['requires_attention']) ? 'requires_attention' : 'pass');
            $this->update('maintenance_inspections', $id, ['notes' => trim($notes) === '' ? null : mb_substr(trim($notes), 0, 5000), 'updated_at' => $this->now()] + ($finish ? ['outcome' => $worst, 'inspector_id' => $this->userId(), 'completed_at' => $this->now()] : []));
            if (! $finish) {
                return ['outcome' => null];
            }
            service('maintenance')->track(['maintenance_id' => $m['id']], $m['status'], $m['status'], "{$i['inspection_no']}: " . label($worst), 'inspection');
            service('assets')->history((int) $m['asset_id'], 'maintenance', 'Inspection completed: ' . label($worst), $i['inspection_no'], 'maintenance/inspections/' . $id);
            service('audit')->log('inspection_completed', 'maintenance', $id, "{$i['inspection_no']}: " . label($worst));
            if ($worst === 'fail') {
                service('notifier')->send(service('notifier')->holders('maintenance.manage', (int) $m['branch_id']), 'maintenance_inspection_failed', 'Inspection failed', "{$i['inspection_no']} for {$m['maintenance_no']}", 'maintenance/inspections/' . $id);
                // Only when the administrators chose this in the maintenance settings
                $rule = service('settings')->get('maintenance_follow_up');
                if ($rule === 'request') {
                    $this->followUpRequest($id);
                } elseif ($rule === 'ticket' && ($category = (int) service('settings')->get('maintenance_follow_up_category'))) {
                    $this->followUpTicket($id, $category);
                }
            }

            return ['outcome' => $worst];
        });
    }

    /** One follow-up per inspection, by the people who work on the job or plan it. */
    public function canFollowUp(array $i, array $m): bool
    {
        return in_array($i['outcome'], ['fail', 'requires_attention'], true) && ! $i['follow_up_ticket_id'] && (service('maintenance')->isAssignee($m) || service('maintenance')->isManager($m))
            && ! $this->db->table('maintenance_requests')->where('inspection_id', $i['id'])->countAllResults();
    }

    /** @return array{0:array,1:array,2:string} inspection, job and the problems that were found */
    private function findings(int $id): array
    {
        $i = $this->lock('maintenance_inspections', $id, 'Inspection');
        $m = $this->db->table('maintenance_records')->where('id', $i['maintenance_id'])->get()->getRowArray();
        if (! $this->canFollowUp($i, $m)) {
            $this->fail('This inspection needs no follow-up, or it already has one.');
        }
        $text = "Found during inspection {$i['inspection_no']}:";
        foreach ($this->db->table('maintenance_inspection_results')->where('inspection_id', $id)->whereIn('outcome', ['fail', 'requires_attention'])->orderBy('position')->get()->getResultArray() as $l) {
            $text .= "\n- {$l['question']}: " . label($l['outcome']) . ($l['note'] ? ", {$l['note']}" : '');
        }

        return [$i, $m, $text];
    }

    public function followUpRequest(int $id): int
    {
        return $this->transaction(function () use ($id) {
            [$i, $m, $text] = $this->findings($id);

            return service('maintenanceRequests')->submit(['asset_id' => $m['asset_id'], 'inspection_id' => $id, 'maintenance_type' => 'corrective', 'priority' => $i['outcome'] === 'fail' ? 'high' : 'medium', 'problem_description' => $text, 'requested_date' => null], null, true);
        });
    }

    public function followUpTicket(int $id, int $categoryId): int
    {
        return $this->transaction(function () use ($id, $categoryId) {
            [$i, $m, $text] = $this->findings($id);
            $asset  = $this->db->table('assets')->where('id', $m['asset_id'])->get()->getRowArray();
            $ticket = service('tickets')->create(['subject' => mb_substr("Repair needed: {$asset['asset_code']} {$asset['name']}", 0, 200), 'description' => $text, 'category_id' => $categoryId, 'priority' => $i['outcome'] === 'fail' ? 'high' : 'medium', 'asset_id' => $asset['id']]);
            $this->update('maintenance_inspections', $id, ['follow_up_ticket_id' => $ticket]);

            return $ticket;
        });
    }
}
