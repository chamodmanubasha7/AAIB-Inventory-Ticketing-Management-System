<?php

namespace App\Services;

/**
 * Moves an asset, or a quantity of a stock item, between branches:
 * requested -> under review -> approved -> dispatched -> received.
 * Stock leaves the source branch at dispatch and reaches the destination only at receipt.
 */
class TransferService extends BaseService
{
    /** @param array $data asset_id, or stock_item_id + quantity + from_branch_id; to_branch_id, to_department_id, reason */
    public function create(array $data): int
    {
        return $this->transaction(function () use ($data) {
            $to = $this->db->table('branches')->where(['id' => $data['to_branch_id'], 'is_active' => 1])->get()->getRowArray() ?? $this->fail('Choose an active receiving branch.');
            if (! empty($data['stock_item_id'])) {
                $from = (int) ($data['from_branch_id'] ?? 0);
                $this->assertScope($from);
                $item  = $this->db->table('stock_items')->where(['id' => $data['stock_item_id'], 'is_active' => 1])->get()->getRowArray() ?? $this->fail('Choose an active stock item.');
                $level = service('stock')->lockLevel((int) $item['id'], $from); // the lock also stops a second request at the same moment
                if ((int) ($data['quantity'] ?? 0) < 1) {
                    $this->fail('Enter the quantity to transfer.');
                }
                if ((int) $data['quantity'] > (int) $level['quantity']) {
                    $this->fail("Only {$level['quantity']} {$item['unit']} of {$item['name']} in stock at the sending branch.");
                }
                $open = $this->db->table('asset_transfers')->where(['stock_item_id' => $item['id'], 'from_branch_id' => $from, 'to_branch_id' => $to['id']])->whereIn('status', config('Aaib')->transferOpen)->countAllResults();
                if ($open) {
                    $this->fail('There already is an open transfer of this item to that branch.');
                }
                $data = ['asset_id' => null] + $data;
                $what = "{$data['quantity']} {$item['unit']} of {$item['name']}";
            } else {
                $asset = $this->lock('assets', (int) ($data['asset_id'] ?? 0), 'Asset');
                $from  = (int) $asset['branch_id'];
                $this->assertScope($from);
                if ($from !== (int) $to['id']) {
                    $this->assertMovable($asset);
                    if (service('assets')->hasOpenTransfer((int) $asset['id'])) {
                        $this->fail('This asset already has an open transfer.');
                    }
                }
                $data = ['stock_item_id' => null, 'quantity' => 1] + $data;
                $what = $asset['asset_code'];
            }
            if ($from === (int) $to['id']) {
                $this->fail('It is already in that branch.');
            }
            $data['from_branch_id'] = $from;
            $no = $this->nextNumber('TRF');
            $id = $this->insert('asset_transfers', $data + [
                'transfer_no' => $no, 'status' => 'requested', 'requested_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now(),
            ]);
            if (isset($asset)) {
                service('assets')->history((int) $asset['id'], 'transfer', "Transfer to {$to['name']} requested: {$data['reason']}", $no, 'transfers/' . $id);
            }
            service('audit')->log('transfer_requested', 'transfers', $id, "{$no}: {$what}", null, $data);
            $source = $this->holders($from, 'transfers.approve', 'transfers.manage', 'transfers.branch');
            service('notifier')->send($source, 'transfer', 'Branch transfer requested', "{$no}: {$what} to {$to['name']} waits for review.", 'transfers/' . $id);
            service('notifier')->send(array_diff($this->staffOf((int) $to['id']), $source), 'transfer', 'Transfer to your branch requested', "{$no}: {$what} for {$to['name']}. You are told when it is on its way.", 'transfers/' . $id);

            return $id;
        });
    }

    /** Step 1, source branch: the item is there and can be spared. */
    public function review(int $id): void
    {
        $this->transaction(function () use ($id) {
            $t = $this->open($id, ['requested'], 'from_branch_id');
            $this->assertStillPossible($t);
            $this->move($t, 'under_review', ['reviewed_by' => $this->userId(), 'reviewed_at' => $this->now()]);
            service('notifier')->send(service('notifier')->holders('transfers.approve', (int) $t['from_branch_id']), 'transfer', 'Branch transfer to approve', "{$t['transfer_no']} was reviewed and waits for approval.", 'transfers/' . $id);
        });
    }

    /** Step 2, authorised officer. */
    public function decide(int $id, bool $approve, string $note): void
    {
        if (! $approve) {
            $note = $this->requireText($note, 'Give a reason for the rejection.');
        }
        $this->transaction(function () use ($id, $approve, $note) {
            $t = $this->open($id, $approve ? ['under_review'] : ['requested', 'under_review'], 'from_branch_id');
            if ($approve) {
                $this->assertStillPossible($t);
            }
            $this->move($t, $approve ? 'approved' : 'rejected', ['approved_by' => $this->userId(), 'approved_at' => $this->now(), 'decision_note' => $note ?: null], $note);
        });
    }

    /** Step 3, source branch: the item leaves. */
    public function dispatch(int $id, string $note): void
    {
        $this->transaction(function () use ($id, $note) {
            $t = $this->open($id, ['approved'], 'from_branch_id');
            $this->assertStillPossible($t);
            $this->move($t, 'dispatched', ['dispatched_by' => $this->userId(), 'dispatched_at' => $this->now(), 'dispatch_note' => $note ?: null], $note);
            if ($t['stock_item_id']) {
                $this->book('transfer_out', $t, (int) $t['from_branch_id'], 'Sent to ' . $this->branchName($t['to_branch_id']));
            }
            service('notifier')->send($this->holders((int) $t['to_branch_id'], 'transfers.manage', 'transfers.branch'), 'transfer', 'Transfer on its way to your branch', "{$t['transfer_no']} was dispatched. Confirm it when it arrives.", 'transfers/' . $id);
        });
    }

    /** Step 4, destination branch: only now the location or quantity changes there. */
    public function receive(int $id, string $note = ''): void
    {
        $this->transaction(function () use ($id, $note) {
            $t = $this->open($id, ['dispatched'], 'to_branch_id');
            $this->move($t, 'received', ['received_by' => $this->userId(), 'received_at' => $this->now(), 'receipt_note' => $note ?: null], $note, false);
            if ($t['stock_item_id']) {
                $this->book('transfer_in', $t, (int) $t['to_branch_id'], 'Received from ' . $this->branchName($t['from_branch_id']));

                return;
            }
            $asset = $this->lock('assets', (int) $t['asset_id'], 'Asset');
            service('assets')->apply($asset, ['branch_id' => $t['to_branch_id'], 'department_id' => $t['to_department_id'], 'location_id' => null], 'transfer',
                "Received at {$this->branchName($t['to_branch_id'])}" . ($note ? ": {$note}" : ''), 'asset_transferred', $t['transfer_no'], 'transfers/' . $id);
        });
    }

    public function cancel(int $id): void
    {
        $this->transaction(function () use ($id) {
            $t = $this->open($id, ['requested', 'under_review', 'approved']);
            if ((int) $t['requested_by'] !== $this->userId()) {
                $this->fail('Only the person who requested the transfer can cancel it.');
            }
            $this->move($t, 'cancelled', []);
        });
    }

    /** Locks a transfer and checks its step and, when given, the branch that has to act. */
    private function open(int $id, array $statuses, ?string $branchColumn = null): array
    {
        $t = $this->lock('asset_transfers', $id, 'Transfer');
        if (! in_array($t['status'], $statuses, true)) {
            $this->fail('This transfer is ' . strtolower(label($t['status'])) . ', so this step is not possible now.');
        }
        if ($branchColumn) {
            $this->assertScope($t[$branchColumn]);
        }

        return $t;
    }

    private function move(array $t, string $status, array $data, string $note = '', bool $history = true): void
    {
        $this->update('asset_transfers', (int) $t['id'], $data + ['status' => $status, 'updated_at' => $this->now()]);
        if ($t['asset_id'] && $history) {
            service('assets')->history((int) $t['asset_id'], 'transfer', 'Transfer ' . strtolower(label($status)) . ($note ? ": {$note}" : ''), $t['transfer_no'], 'transfers/' . $t['id']);
        }
        service('audit')->log('transfer_' . $status, 'transfers', (int) $t['id'], $t['transfer_no'], ['status' => $t['status']], ['status' => $status] + array_filter(['note' => $note]));
        // The next step has a message of its own: the review for the approvers, the dispatch for the receiving branch.
        $also = match ($status) {
            'under_review' => [],
            'dispatched'   => $this->staffOf((int) $t['from_branch_id']),
            default        => array_merge($this->staffOf((int) $t['from_branch_id']), $this->staffOf((int) $t['to_branch_id'])),
        };
        service('notifier')->send([$t['requested_by'], ...$also], 'transfer', 'Branch transfer ' . strtolower(label($status)), $t['transfer_no'] . ($note ? ": {$note}" : ''), 'transfers/' . $t['id']);
    }

    private function book(string $type, array $t, int $branchId, string $reason): void
    {
        service('stock')->record($type, (int) $t['stock_item_id'], $branchId, (int) $t['quantity'], $reason, ['reference_no' => $t['transfer_no'], 'transfer_id' => $t['id']], true);
    }

    private function assertStillPossible(array $t): void
    {
        if ($t['asset_id']) {
            $this->assertMovable($this->lock('assets', (int) $t['asset_id'], 'Asset'));

            return;
        }
        $level = service('stock')->lockLevel((int) $t['stock_item_id'], (int) $t['from_branch_id']);
        if ((int) $t['quantity'] > (int) $level['quantity']) {
            $this->fail("Only {$level['quantity']} are left in stock at the sending branch.");
        }
    }

    private function assertMovable(array $asset): void
    {
        if (! $asset['is_active'] || ! in_array($asset['status'], ['available', 'damaged'], true)) {
            $this->fail("{$asset['asset_code']} is " . strtolower(label($asset['status'])) . ' and cannot be transferred.');
        }
    }

    private function assertScope(int|string $branchId): void
    {
        if (! service('auth')->inScope($branchId)) {
            $this->fail('This step belongs to another branch.');
        }
    }

    /** Everybody who can act for a branch with one of these permissions */
    private function holders(int $branchId, string ...$permissions): array
    {
        return array_unique(array_merge(...array_map(static fn ($p) => service('notifier')->holders($p, $branchId), $permissions)));
    }

    /** People who follow the transfers of just this branch, such as its manager */
    private function staffOf(int $branchId): array
    {
        return service('notifier')->localHolders('transfers.view', $branchId);
    }

    private function branchName(int|string $id): string
    {
        return $this->db->table('branches')->select('name')->where('id', $id)->get()->getRow()->name;
    }
}
