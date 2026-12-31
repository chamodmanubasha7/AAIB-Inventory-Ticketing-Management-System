<?php

namespace App\Services;

/** Spare parts drawn from stock and other expenses of maintenance jobs. */
class MaintenanceCostService extends BaseService
{
    /** The assigned technician, planners and the people responsible for parts, while the work is running. */
    public function canUseParts(array $m): bool
    {
        return in_array($m['status'], ['in_progress', 'pending', 'on_hold'], true)
            && (service('maintenance')->isAssignee($m) || service('maintenance')->isManager($m) || (service('auth')->can('maintenance.parts') && service('auth')->inScope($m['branch_id'])));
    }

    /** Expenses are drafts until the report is verified; after that only an approver may add a late invoice. */
    public function canAddExpense(array $m): bool
    {
        $svc = service('maintenance');

        return $svc->canSeeCosts($m) && ($svc->canWork($m) || (in_array($m['status'], ['awaiting_approval', 'completed'], true) && $svc->isApprover($m)));
    }

    public function canEditExpense(array $e, array $m): bool
    {
        return $e['status'] === 'draft' && $this->canAddExpense($m) && ((int) $e['recorded_by'] === $this->userId() || service('maintenance')->isManager($m) || service('maintenance')->isApprover($m));
    }

    /** Price of the last delivery, as a suggestion for the part. */
    public function lastPrice(int $itemId): ?string
    {
        return $this->db->table('stock_transactions')->select('unit_cost')->where(['stock_item_id' => $itemId, 'type' => 'receive', 'status' => 'approved'])->where('unit_cost IS NOT NULL')->orderBy('id', 'DESC')->limit(1)->get()->getRow()->unit_cost ?? null;
    }

    /**
     * Uses a part. Stock, stock transaction and usage are saved together or not at all.
     * The key of the form makes sure that sending it twice takes the part only once.
     */
    public function usePart(int $id, int $itemId, int $quantity, ?string $unitCost, string $usedOn, ?string $description, string $key): void
    {
        $this->transaction(function () use ($id, $itemId, $quantity, $unitCost, $usedOn, $description, $key) {
            $m = $this->lock('maintenance_records', $id, 'Maintenance');
            if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
                $this->fail('Open the page again and repeat the entry.');
            }
            if ($this->db->table('spare_part_usages')->where('request_key', $key)->countAllResults()) {
                return; // the same form again: already recorded
            }
            if (! $this->canUseParts($m)) {
                $this->fail('Parts can be recorded while the work is in progress.');
            }
            if ($quantity < 1 || ($unitCost !== null && $unitCost < 0)) {
                $this->fail('Enter a quantity of at least 1 and a valid cost.');
            }
            if ($usedOn > date('Y-m-d') || ($m['started_at'] && $usedOn < substr($m['started_at'], 0, 10))) {
                $this->fail('The usage date must lie between the start of the work and today.');
            }
            $unitCost ??= $this->lastPrice($itemId) ?? $this->fail('No purchase price is known for this item. Enter the unit cost, or 0.');
            $txn  = service('stock')->record('issue', $itemId, (int) $m['branch_id'], $quantity, "Spare part for {$m['maintenance_no']}", ['reference_no' => $m['maintenance_no'], 'unit_cost' => $unitCost, 'issued_to' => $m['technician_id'] ?: $this->userId(), 'movement_date' => $usedOn], true);
            $name = $this->db->table('stock_items')->select('name')->where('id', $itemId)->get()->getRow()->name;
            $this->insert('spare_part_usages', [
                'maintenance_id' => $id, 'stock_item_id' => $itemId, 'stock_transaction_id' => $txn['id'], 'part_name' => mb_substr($name, 0, 150), 'description' => $description, 'quantity' => $quantity,
                'unit_cost' => $unitCost, 'used_on' => $usedOn, 'request_key' => $key, 'recorded_by' => $this->userId(), 'created_at' => $this->now(),
            ]);
            service('maintenance')->track(['maintenance_id' => $id], $m['status'], $m['status'], "{$quantity} × {$name} taken from stock ({$txn['transaction_no']})", 'part');
            service('audit')->log('maintenance_part_added', 'maintenance', $id, "{$m['maintenance_no']}: {$quantity} × {$name}", null, ['stock_item_id' => $itemId, 'quantity' => $quantity, 'unit_cost' => $unitCost]);
        });
    }

    /** Puts an unused part back into stock. The entry stays visible as returned. */
    public function returnPart(int $usageId, string $reason): void
    {
        $reason = $this->requireText($reason, 'Say why the part goes back.');
        $this->transaction(function () use ($usageId, $reason) {
            $p = $this->lock('spare_part_usages', $usageId, 'Part');
            $m = $this->lock('maintenance_records', (int) $p['maintenance_id'], 'Maintenance');
            if (! $this->canUseParts($m) || $p['voided_at'] || ! $p['stock_transaction_id']) {
                $this->fail('This part can no longer be returned.');
            }
            $txn = service('stock')->record('adjust_in', (int) $p['stock_item_id'], (int) $m['branch_id'], (int) $p['quantity'], "Unused part of {$m['maintenance_no']}: {$reason}", ['reference_no' => $m['maintenance_no']], true);
            $this->update('spare_part_usages', $usageId, ['voided_at' => $this->now(), 'voided_by' => $this->userId(), 'void_reason' => mb_substr($reason, 0, 255), 'return_transaction_id' => $txn['id']]);
            service('maintenance')->track(['maintenance_id' => $m['id']], $m['status'], $m['status'], "{$p['quantity']} × {$p['part_name']} returned to stock: {$reason}", 'part');
            service('audit')->log('maintenance_part_returned', 'maintenance', (int) $m['id'], "{$m['maintenance_no']}: {$p['quantity']} × {$p['part_name']}");
        });
    }

    /** @param array $data category, description, quantity, unit_cost, expense_date */
    public function saveExpense(int $maintenanceId, ?int $id, array $data, ?array $files): void
    {
        $this->transaction(function () use ($maintenanceId, $id, $data, $files) {
            $m = $this->lock('maintenance_records', $maintenanceId, 'Maintenance');
            if ($data['expense_date'] > date('Y-m-d')) {
                $this->fail('The date cannot be in the future.');
            }
            $data['quantity'] ??= 1;
            if ($id) {
                $old = $this->lock('maintenance_expenses', $id, 'Expense');
                if ((int) $old['maintenance_id'] !== $maintenanceId || ! $this->canEditExpense($old, $m)) {
                    $this->fail('This expense can no longer be changed.');
                }
                $this->update('maintenance_expenses', $id, $data + ['updated_at' => $this->now()]);
                service('audit')->log('maintenance_expense_updated', 'maintenance', $maintenanceId, "{$m['maintenance_no']}: {$data['description']}", array_intersect_key($old, $data), $data);
            } else {
                if (! $this->canAddExpense($m)) {
                    $this->fail('You cannot record expenses for this maintenance now.');
                }
                $id = $this->insert('maintenance_expenses', $data + ['maintenance_id' => $maintenanceId, 'status' => $m['status'] === 'completed' ? 'approved' : 'draft', 'recorded_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()]);
                // The amount is left out: more people read the history than may see costs.
                service('maintenance')->track(['maintenance_id' => $maintenanceId], $m['status'], $m['status'], 'Expense recorded: ' . config('Aaib')->expenseCategories[$data['category']], 'expense');
                service('audit')->log('maintenance_expense_added', 'maintenance', $maintenanceId, "{$m['maintenance_no']}: {$data['description']}", null, $data);
            }
            service('uploads')->attach($files, 'maintenance', 'maintenance_attachments', ['maintenance_id' => $maintenanceId, 'expense_id' => $id]);
        });
    }

    public function voidExpense(int $id, string $reason): void
    {
        $reason = $this->requireText($reason, 'Give a reason.');
        $this->transaction(function () use ($id, $reason) {
            $e = $this->lock('maintenance_expenses', $id, 'Expense');
            $m = $this->lock('maintenance_records', (int) $e['maintenance_id'], 'Maintenance');
            if (! $this->canEditExpense($e, $m)) {
                $this->fail('This expense can no longer be changed.');
            }
            $this->update('maintenance_expenses', $id, ['status' => 'void', 'void_reason' => mb_substr($reason, 0, 255), 'updated_at' => $this->now()]);
            service('audit')->log('maintenance_expense_voided', 'maintenance', (int) $m['id'], "{$m['maintenance_no']}: {$e['description']}", ['status' => 'draft'], ['status' => 'void', 'reason' => $reason]);
        });
    }
}
