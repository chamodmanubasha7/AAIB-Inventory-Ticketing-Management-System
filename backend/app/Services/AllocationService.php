<?php

namespace App\Services;

/**
 * Equipment request -> review -> approval -> issue -> return request -> inspection.
 * A request or allocation concerns either one tracked asset or a quantity of a stock item.
 */
class AllocationService extends BaseService
{
    public function request(array $data): int
    {
        return $this->transaction(function () use ($data) {
            $me   = service('auth')->user();
            $open = $this->db->table('equipment_requests')->where('user_id', $me['id'])->whereIn('status', config('Aaib')->requestOpen);
            if (! empty($data['stock_item_id'])) {
                $item = $this->db->table('stock_items')->where(['id' => $data['stock_item_id'], 'is_active' => 1])->get()->getRowArray() ?? $this->fail('Choose an active stock item.');
                if ((int) ($data['quantity'] ?? 0) < 1) {
                    $this->fail('Enter the quantity you need.');
                }
                $data['asset_id']    = null;
                $data['category_id'] = $item['category_id'];
                $open->where('stock_item_id', $item['id']);
            } elseif (! empty($data['asset_id'])) {
                $asset = $this->lock('assets', (int) $data['asset_id'], 'Asset');
                service('assets')->assertAllocatable($asset);
                if ((int) $asset['branch_id'] !== (int) $me['branch_id']) {
                    $this->fail('You can only request equipment that is kept in your own branch.');
                }
                $data['category_id'] = $asset['category_id'];
                $open->where('asset_id', $asset['id']);
            } elseif (empty($data['category_id'])) {
                $this->fail('Choose the equipment, or at least a category.');
            } else {
                $open = null;
            }
            if ($open && $open->countAllResults()) {
                $this->fail('You already have an open request for this equipment.');
            }
            if (empty($data['stock_item_id'])) {
                $data['quantity'] = 1; // a tracked asset is always a single unit
            }
            $data['request_no'] = $this->nextNumber('REQ');
            $id = $this->insert('equipment_requests', $data + [
                'user_id' => $me['id'], 'branch_id' => $me['branch_id'], 'status' => 'submitted', 'created_at' => $this->now(), 'updated_at' => $this->now(),
            ]);
            service('audit')->log('request_created', 'requests', $id, $data['request_no'], null, $data);
            service('notifier')->send(service('notifier')->holders('requests.approve', (int) $me['branch_id']), 'request_submitted', 'New equipment request',
                "{$me['full_name']} submitted {$data['request_no']}.", 'requests/' . $id);

            return $id;
        });
    }

    /** Tells the employee that somebody is looking at the request. */
    public function startReview(int $id): void
    {
        $this->transaction(function () use ($id) {
            $r = $this->reviewable($id, ['submitted']);
            $this->update('equipment_requests', $id, ['status' => 'under_review', 'reviewed_by' => $this->userId(), 'updated_at' => $this->now()]);
            service('audit')->log('request_under_review', 'requests', $id, $r['request_no'], ['status' => $r['status']], ['status' => 'under_review']);
        });
    }

    public function review(int $id, bool $approve, string $note): void
    {
        if (! $approve) {
            $note = $this->requireText($note, 'Give a reason for the rejection.');
        }
        $this->transaction(function () use ($id, $approve, $note) {
            $r      = $this->reviewable($id, ['submitted', 'under_review']);
            $status = $approve ? 'approved' : 'rejected';
            $this->update('equipment_requests', $id, ['status' => $status, 'reviewed_by' => $this->userId(), 'reviewed_at' => $this->now(), 'review_note' => $note ?: null, 'updated_at' => $this->now()]);
            service('audit')->log('request_' . $status, 'requests', $id, $r['request_no'], ['status' => $r['status']], ['status' => $status, 'note' => $note]);
            service('notifier')->send([$r['user_id']], 'request_' . $status, 'Equipment request ' . $status, $r['request_no'] . ($note ? ': ' . $note : " was {$status}."), 'requests/' . $id);
            if ($approve) {
                service('notifier')->send(array_diff(service('notifier')->holders('allocations.manage', (int) $r['branch_id']), [$r['user_id']]), 'request_approved', 'Equipment ready to be issued', "{$r['request_no']} was approved and waits for issue.", 'requests/' . $id);
            }
        });
    }

    private function reviewable(int $id, array $statuses): array
    {
        $r = $this->lock('equipment_requests', $id, 'Request');
        $this->assertScope($r['branch_id']);
        if (! in_array($r['status'], $statuses, true)) {
            $this->fail('This request is ' . strtolower(label($r['status'])) . ', so this step is no longer possible.');
        }
        if ((int) $r['user_id'] === $this->userId()) {
            $this->fail('You cannot decide on your own request.');
        }

        return $r;
    }

    public function cancel(int $id): void
    {
        $this->transaction(function () use ($id) {
            $r = $this->lock('equipment_requests', $id, 'Request');
            if ((int) $r['user_id'] !== $this->userId() || ! in_array($r['status'], config('Aaib')->requestOpen, true)) {
                $this->fail('Only your own open requests can be cancelled.');
            }
            $this->update('equipment_requests', $id, ['status' => 'cancelled', 'updated_at' => $this->now()]);
            service('audit')->log('request_cancelled', 'requests', $id, $r['request_no'], ['status' => $r['status']], ['status' => 'cancelled']);
        });
    }

    /**
     * Hands over an asset or a quantity of stock, directly or for an approved request.
     * An employee always signs for it, also when it is meant for a department.
     *
     * @param array $d asset_id or stock_item_id + quantity (+ branch_id without a request), user_id, department_id, request_id, expected_return, notes
     */
    public function issue(array $d): int
    {
        return $this->transaction(function () use ($d) {
            $request = null;
            $userId  = (int) ($d['user_id'] ?? 0);
            if (! empty($d['request_id'])) {
                $request = $this->lock('equipment_requests', (int) $d['request_id'], 'Request');
                if ($request['status'] !== 'approved') {
                    $this->fail('Equipment can only be issued for an approved request.');
                }
                $this->assertScope($request['branch_id']);
                $userId = (int) $request['user_id'];
            }
            $user = $this->db->table('users')->where(['id' => $userId, 'status' => 'active'])->get()->getRowArray() ?? $this->fail('Choose an active employee who receives the equipment.');
            $no   = $this->nextNumber('ALC');
            $row  = [
                'allocation_no' => $no, 'user_id' => $userId, 'department_id' => ($d['department_id'] ?? null) ?: null, 'request_id' => $request['id'] ?? null,
                'issued_by' => $this->userId(), 'issued_at' => $this->now(), 'notes' => ($d['notes'] ?? null) ?: null,
            ];
            [$id, $what] = ! empty($d['stock_item_id']) || ! empty($request['stock_item_id'])
                ? $this->issueStock($row, $d, $request, $user)
                : $this->issueAsset($row, $d, $request, $user);

            if ($request) {
                $this->update('equipment_requests', (int) $request['id'], ['status' => 'issued', 'updated_at' => $this->now()]);
            }
            service('audit')->log('equipment_allocated', 'allocations', $id, "{$no}: {$what} to {$user['full_name']}", null, array_filter(array_intersect_key($d, array_flip(['asset_id', 'stock_item_id', 'quantity', 'department_id', 'request_id']))) + ['user_id' => $userId]);
            service('notifier')->send([$userId], 'equipment_allocated', 'Equipment allocated to you', "{$what} was issued to you ({$no}).", 'allocations/' . $id);

            return $id;
        });
    }

    /** @return array{0:int,1:string} */
    private function issueAsset(array $row, array $d, ?array $request, array $user): array
    {
        $asset = $this->lock('assets', (int) ($d['asset_id'] ?? 0), 'Asset');
        service('assets')->assertAllocatable($asset);
        $this->assertScope($asset['branch_id']);
        if ($request && (int) $asset['category_id'] !== (int) $request['category_id']) {
            $this->fail('The asset does not belong to the requested category.');
        }
        if ((int) $user['branch_id'] !== (int) $asset['branch_id']) {
            $this->fail('The asset is kept in another branch than the employee. Transfer it first.');
        }
        $id = $this->insert('asset_allocations', $row + [
            'asset_id' => $asset['id'], 'branch_id' => $asset['branch_id'], 'expected_return' => ($d['expected_return'] ?? null) ?: null, 'condition_out' => $asset['asset_condition'],
        ]);
        $for = $row['department_id'] ? ' for ' . $this->db->table('departments')->where('id', $row['department_id'])->get()->getRow()->name : '';
        service('assets')->apply($asset, ['status' => 'allocated'], 'allocated', "{$row['allocation_no']} issued to {$user['full_name']}{$for}", 'asset_updated', $row['allocation_no'], 'allocations/' . $id);

        return [$id, "{$asset['asset_code']} {$asset['name']}"];
    }

    /** @return array{0:int,1:string} */
    private function issueStock(array $row, array $d, ?array $request, array $user): array
    {
        if (! service('auth')->can('stock.manage')) {
            $this->fail('You are not allowed to issue stock.');
        }
        if ($request && ! $request['stock_item_id']) {
            $this->fail('This request is for an individually tracked asset.');
        }
        $itemId   = (int) ($request['stock_item_id'] ?? $d['stock_item_id']);
        $branchId = (int) ($request['branch_id'] ?? $d['branch_id'] ?? 0);
        $quantity = (int) ($d['quantity'] ?? 0);
        if ($request && $quantity > (int) $request['quantity']) {
            $this->fail("Only {$request['quantity']} were approved.");
        }
        if (! $request && service('stock')->needsApproval('issue')) {
            $this->fail('Stock issues need an approval here. Use “Stock out”, or issue for an approved request.');
        }
        if ((int) $user['branch_id'] !== $branchId) {
            $this->fail('The employee belongs to another branch than the stock.');
        }
        $this->assertScope($branchId);
        $txn = service('stock')->record('issue', $itemId, $branchId, $quantity, 'Issued with allocation ' . $row['allocation_no'], [
            'issued_to' => $user['id'], 'department_id' => $row['department_id'], 'reference_no' => $row['allocation_no'],
        ], true);
        $id   = $this->insert('asset_allocations', $row + ['stock_item_id' => $itemId, 'quantity' => $quantity, 'stock_transaction_id' => $txn['id'], 'branch_id' => $branchId, 'status' => 'issued']);
        $item = $this->db->table('stock_items')->where('id', $itemId)->get()->getRowArray();

        return [$id, "{$quantity} {$item['unit']} of {$item['name']}"];
    }

    public function requestReturn(int $allocationId, string $reason, ?string $returnDate = null): int
    {
        $reason     = $this->requireText($reason, 'Give a reason for the return.');
        $returnDate = $returnDate ?: date('Y-m-d');

        return $this->transaction(function () use ($allocationId, $reason, $returnDate) {
            $a = $this->lock('asset_allocations', $allocationId, 'Allocation');
            if ((int) $a['user_id'] !== $this->userId()) {
                if (! service('auth')->can('allocations.manage')) {
                    $this->fail('This equipment is not allocated to you.');
                }
                $this->assertScope($a['branch_id']);
            }
            if ($a['status'] === 'issued') {
                $this->fail('Consumable stock is not returned. Record leftovers as an adjustment.');
            }
            if ($a['status'] !== 'active') {
                $this->fail('This equipment has already been returned.');
            }
            if (! is_date($returnDate) || $returnDate < substr($a['issued_at'], 0, 10) || $returnDate > date('Y-m-d')) {
                $this->fail('The return date must lie between the day of issue and today.');
            }
            if ($this->db->table('asset_returns')->where('allocation_id', $allocationId)->whereIn('status', config('Aaib')->returnOpen)->countAllResults()) {
                $this->fail('A return of this equipment is already waiting for inspection.');
            }
            $no = $this->nextNumber('RET');
            $id = $this->insert('asset_returns', [
                'return_no' => $no, 'allocation_id' => $allocationId, 'requested_by' => $this->userId(), 'reason' => $reason, 'return_date' => $returnDate, 'created_at' => $this->now(), 'updated_at' => $this->now(),
            ]);
            service('assets')->history((int) $a['asset_id'], 'return', "Return requested: {$reason}", $no, 'returns/' . $id);
            service('audit')->log('return_requested', 'returns', $id, $no . ' for ' . $a['allocation_no']);
            service('notifier')->send(service('notifier')->holders('allocations.manage', (int) $a['branch_id']), 'return_requested', 'Equipment return to inspect', "{$no} for {$a['allocation_no']} waits for inspection.", 'returns/' . $id);

            return $id;
        });
    }

    /**
     * Officer's decision on a return: approve, reject or inspect (= look at it again).
     * Only an approval ends the allocation and gives the asset its inspected condition.
     *
     * @param array $d condition, status, notes, damage, maintenance
     */
    public function inspect(int $returnId, string $decision, array $d): void
    {
        $notes  = trim((string) ($d['notes'] ?? ''));
        $damage = trim((string) ($d['damage'] ?? ''));
        if (! in_array($decision, ['approve', 'reject', 'inspect'], true)) {
            $this->fail('Choose a valid decision.');
        }
        if ($decision !== 'approve') {
            $notes = $this->requireText($notes, $decision === 'reject' ? 'Give a reason for the rejection.' : 'Describe what has to be inspected.');
        }
        $this->transaction(function () use ($returnId, $decision, $d, $notes, $damage) {
            $r = $this->lock('asset_returns', $returnId, 'Return');
            $a = $this->lock('asset_allocations', (int) $r['allocation_id'], 'Allocation');
            $this->assertScope($a['branch_id']);
            if (! in_array($r['status'], config('Aaib')->returnOpen, true)) {
                $this->fail('This return has already been inspected.');
            }
            if ($a['status'] !== 'active') {
                $this->fail('This allocation is no longer active.');
            }
            $done = ['inspected_by' => $this->userId(), 'inspected_at' => $this->now(), 'inspection_notes' => $notes ?: null, 'damage_description' => $damage ?: null, 'updated_at' => $this->now()];
            $link = 'returns/' . $returnId;
            if ($decision !== 'approve') {
                $status = $decision === 'reject' ? 'rejected' : 'further_inspection';
                $this->update('asset_returns', $returnId, $done + ['status' => $status]);
                service('assets')->history((int) $a['asset_id'], 'return', label($status) . ": {$notes}", $r['return_no'], $link);
                service('audit')->log('return_' . $status, 'returns', $returnId, $r['return_no'], ['status' => $r['status']], ['status' => $status, 'notes' => $notes]);
                service('notifier')->send([$a['user_id'], $r['requested_by']], 'return_status', $decision === 'reject' ? 'Equipment return rejected' : 'Equipment return needs further inspection', "{$r['return_no']}: {$notes}", $link);

                return;
            }
            $condition = (string) ($d['condition'] ?? '');
            $status    = (string) ($d['status'] ?? '');
            if (! in_array($condition, config('Aaib')->assetConditions, true) || ! in_array($status, ['available', 'damaged', 'lost'], true)) {
                $this->fail('Record the condition and the resulting status.');
            }
            service('assets')->assertUsable($status, $condition);
            if ($damage === '' && ($status === 'damaged' || in_array($condition, ['damaged', 'unserviceable'], true))) {
                $this->fail('Describe the damage.');
            }
            $asset = $this->lock('assets', (int) $a['asset_id'], 'Asset');
            $this->update('asset_allocations', (int) $a['id'], ['status' => 'returned', 'returned_at' => $this->now()]);
            if ($status !== 'lost' && service('assets')->hasStartedMaintenance((int) $asset['id'])) {
                $status = 'under_maintenance';
            }
            $this->update('asset_returns', $returnId, $done + ['status' => 'approved', 'condition_in' => $condition, 'resulting_status' => $status]);
            service('assets')->apply($asset, ['status' => $status, 'asset_condition' => $condition], 'returned', "{$r['return_no']} returned" . ($damage ? ": {$damage}" : ''), 'asset_updated', $r['return_no'], $link);
            service('audit')->log('equipment_returned', 'returns', $returnId, $r['return_no'], ['status' => $r['status']], ['status' => 'approved', 'condition_in' => $condition, 'resulting_status' => $status, 'damage' => $damage]);
            service('notifier')->send([$a['user_id'], $r['requested_by']], 'return_status', 'Equipment return completed', "{$r['return_no']}: {$asset['asset_code']} was received in {$condition} condition.", $link);
            if (! empty($d['maintenance']) && $status === 'damaged') {
                service('maintenance')->create(['asset_id' => $asset['id'], 'maintenance_type' => 'corrective', 'problem_description' => "Found during return {$r['return_no']}: {$damage}"], ['distinct' => true]);
            }
        });
    }

    private function assertScope(int|string $branchId): void
    {
        if (! service('auth')->inScope($branchId)) {
            $this->fail('This record belongs to another branch.');
        }
    }
}
