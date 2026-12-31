<?php

namespace App\Services;

/**
 * The only place that changes stock quantities. A quantity changes exactly when a
 * transaction is posted, under a row lock, so previous/updated figures always chain.
 */
class StockService extends BaseService
{
    public function createItem(array $data): int
    {
        return $this->transaction(function () use ($data) {
            $data['item_code'] = $this->nextNumber('ITM', false);
            $id                = $this->insert('stock_items', $data + ['created_at' => $this->now(), 'updated_at' => $this->now()]);
            service('audit')->log('stock_item_created', 'stock', $id, $data['item_code'] . ' ' . $data['name'], null, $data);

            return $id;
        });
    }

    public function updateItem(int $id, array $data): void
    {
        $this->transaction(function () use ($id, $data) {
            $old = $this->lock('stock_items', $id, 'Stock item');
            if (empty($data['is_active']) && $old['is_active']) {
                $left = (int) $this->db->table('stock_levels')->selectSum('quantity')->where('stock_item_id', $id)->get()->getRow()->quantity;
                if ($left > 0) {
                    $this->fail("This item still has {$left} in stock, so it cannot be deactivated.");
                }
                if ($this->db->table('asset_transfers')->where('stock_item_id', $id)->whereIn('status', config('Aaib')->transferOpen)->countAllResults()) {
                    $this->fail('This item has an open branch transfer, so it cannot be deactivated.');
                }
            }
            $this->update('stock_items', $id, $data + ['updated_at' => $this->now()]);
            service('audit')->log('stock_item_updated', 'stock', $id, $old['item_code'], $old, $data);
        });
    }

    public function setMinimum(int $itemId, int $branchId, int $minimum): void
    {
        $this->transaction(function () use ($itemId, $branchId, $minimum) {
            $level = $this->lockLevel($itemId, $branchId);
            $this->update('stock_levels', (int) $level['id'], ['min_quantity' => $minimum] + ((int) $level['quantity'] > $minimum ? ['low_notified_at' => null] : []));
            service('audit')->log('stock_minimum_changed', 'stock', $itemId, 'Minimum stock changed', ['min_quantity' => $level['min_quantity']], ['min_quantity' => $minimum]);
        });
    }

    /**
     * Records a movement. It is posted at once, or waits for approval when the
     * approval setting covers it and the user cannot approve.
     *
     * @param array $extra unit_cost, supplier_id, delivery_id, transfer_id, issued_to, department_id, reference_no, invoice_no, movement_date
     * @return array the stored transaction
     */
    public function record(string $type, int $itemId, int $branchId, int $quantity, string $reason, array $extra = [], bool $forcePost = false): array
    {
        if (! in_array($type, config('Aaib')->stockTypes, true)) {
            $this->fail('Choose a valid transaction type.');
        }
        if ($quantity < 1) {
            $this->fail('The quantity must be at least 1.');
        }
        $reason = $this->requireText($reason, 'Every stock transaction needs a reason.');
        if (! service('auth')->inScope($branchId) && ! $forcePost) {
            $this->fail('You cannot change the stock of another branch.');
        }
        if ($type === 'issue' && ! $this->db->table('users')->where(['id' => $extra['issued_to'] ?? 0, 'status' => 'active'])->countAllResults()) {
            $this->fail('Choose the active employee who receives the items.');
        }
        if (in_array($type, ['receive', 'issue'], true)) {
            $extra['movement_date'] = ($extra['movement_date'] ?? null) ?: date('Y-m-d');
            if (! is_date($extra['movement_date']) || $extra['movement_date'] > date('Y-m-d')) {
                $this->fail('The date cannot be in the future.');
            }
        }

        return $this->transaction(function () use ($type, $itemId, $branchId, $quantity, $reason, $extra, $forcePost) {
            $item = $this->db->table('stock_items')->where('id', $itemId)->get()->getRowArray() ?? $this->fail('Stock item was not found.');
            if (! $item['is_active']) {
                $this->fail("{$item['name']} is inactive.");
            }
            $level = $this->lockLevel($itemId, $branchId);
            $this->assertEnough($type, $level, $quantity, $item);

            $id = $this->insert('stock_transactions', array_intersect_key($extra, array_flip(['unit_cost', 'supplier_id', 'delivery_id', 'transfer_id', 'issued_to', 'department_id', 'reference_no', 'invoice_no', 'movement_date'])) + [
                'transaction_no' => $this->nextNumber('STK'), 'stock_item_id' => $itemId, 'branch_id' => $branchId, 'type' => $type,
                'quantity' => $quantity, 'reason' => $reason, 'status' => 'pending', 'created_by' => $this->userId(), 'transaction_date' => $this->now(),
            ]);
            if ($forcePost || ! $this->needsApproval($type)) {
                $this->post($id);
            } else {
                $txn = $this->find($id);
                service('audit')->log('stock_submitted', 'stock', $id, "{$txn['transaction_no']} waits for approval", null, $txn);
                service('notifier')->send(service('notifier')->holders('stock.approve', $branchId), 'stock_approval', 'Stock transaction awaiting approval',
                    "{$txn['transaction_no']}: " . label($type) . " {$quantity} × {$item['name']}", 'stock/transactions/' . $id);
            }

            return $this->find($id);
        });
    }

    public function needsApproval(string $type): bool
    {
        if (service('auth')->can('stock.approve')) {
            return false;
        }
        $policy = service('settings')->get('stock_approval');

        return $policy === 'all' || ($policy === 'adjustments' && str_starts_with($type, 'adjust'));
    }

    public function review(int $id, bool $approve, string $note): void
    {
        if (! $approve) {
            $note = $this->requireText($note, 'Give a reason for the rejection.');
        }
        $this->transaction(function () use ($id, $approve, $note) {
            $txn = $this->lock('stock_transactions', $id, 'Transaction');
            if ($txn['status'] !== 'pending') {
                $this->fail('This transaction has already been reviewed.');
            }
            if (! service('auth')->inScope($txn['branch_id'])) {
                $this->fail('This transaction belongs to another branch.');
            }
            if ((int) $txn['created_by'] === $this->userId()) {
                $this->fail('You cannot review your own transaction.');
            }
            $this->update('stock_transactions', $id, ['reviewed_by' => $this->userId(), 'reviewed_at' => $this->now(), 'review_note' => $note ?: null]);
            if ($approve) {
                $this->post($id);
            } else {
                $this->update('stock_transactions', $id, ['status' => 'rejected']);
                service('audit')->log('stock_rejected', 'stock', $id, $txn['transaction_no'], ['status' => 'pending'], ['status' => 'rejected', 'review_note' => $note]);
            }
            service('notifier')->send([$txn['created_by']], 'stock_approval', 'Stock transaction ' . ($approve ? 'approved' : 'rejected'), $txn['transaction_no'] . ($note ? ': ' . $note : ''), 'stock/transactions/' . $id);
        });
    }

    private function post(int $id): void
    {
        $txn   = $this->find($id);
        $item  = $this->db->table('stock_items')->where('id', $txn['stock_item_id'])->get()->getRowArray();
        $level = $this->lockLevel((int) $txn['stock_item_id'], (int) $txn['branch_id']);
        $this->assertEnough($txn['type'], $level, (int) $txn['quantity'], $item);

        $before = (int) $level['quantity'];
        $after  = $before + ($this->isInbound($txn['type']) ? 1 : -1) * (int) $txn['quantity'];
        $this->update('stock_levels', (int) $level['id'], ['quantity' => $after, 'updated_at' => $this->now()]);
        $this->update('stock_transactions', $id, ['status' => 'approved', 'previous_quantity' => $before, 'updated_quantity' => $after, 'transaction_date' => $this->now()]);
        service('audit')->log('stock_' . $txn['type'], 'stock', $id, "{$txn['transaction_no']} {$item['name']}", ['quantity' => $before], ['quantity' => $after, 'reason' => $txn['reason']]);

        $min = (int) $level['min_quantity'];
        if ($after > $min) {
            $this->update('stock_levels', (int) $level['id'], ['low_notified_at' => null]);
        } elseif ($after < $before && $before > $min) {
            $this->warnLow((int) $level['id']);
        }
    }

    /** Tells the people in charge once that an item reached its minimum. Returns whether it did. */
    private function warnLow(int $levelId): bool
    {
        if (service('settings')->get('stock_alerts_enabled') !== '1') {
            return false;
        }
        $this->db->query('UPDATE stock_levels SET low_notified_at = ? WHERE id = ? AND low_notified_at IS NULL', [$this->now(), $levelId]);
        if (! $this->db->affectedRows()) {
            return false;
        }
        $l = $this->db->table('stock_levels l')->select('l.quantity, l.min_quantity, l.branch_id, l.stock_item_id, i.name, i.unit, b.name branch')->join('stock_items i', 'i.id = l.stock_item_id')->join('branches b', 'b.id = l.branch_id')->where('l.id', $levelId)->get()->getRowArray();
        $text = "{$l['name']} at {$l['branch']} is down to {$l['quantity']} {$l['unit']} (minimum {$l['min_quantity']}).";
        service('notifier')->send(array_merge(service('notifier')->holders('stock.manage', (int) $l['branch_id']), service('notifier')->localHolders('stock.view', (int) $l['branch_id'])), 'low_stock', 'Low stock warning', $text, 'stock/items/' . $l['stock_item_id'], true);

        return true;
    }

    /** Finds items that reached their minimum in another way, e.g. because the minimum was raised. Never warns twice. */
    public function sendLowStockWarnings(): int
    {
        // An item that recovered may be announced again the next time.
        $this->db->query('UPDATE stock_levels SET low_notified_at = NULL WHERE low_notified_at IS NOT NULL AND quantity > min_quantity');
        $ids   = array_column($this->db->table('stock_levels l')->select('l.id')->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1')->where('l.quantity <= l.min_quantity', null, false)->where('l.min_quantity >', 0)->where('l.low_notified_at', null)->orderBy('l.id')->get()->getResultArray(), 'id');
        $count = 0;
        foreach ($ids as $id) {
            $count += (int) $this->transaction(fn () => $this->warnLow((int) $id));
        }

        return $count;
    }

    public function isInbound(string $type): bool
    {
        return in_array($type, ['receive', 'adjust_in', 'transfer_in'], true);
    }

    private function assertEnough(string $type, array $level, int $quantity, array $item): void
    {
        if (! $this->isInbound($type) && $quantity > (int) $level['quantity']) {
            $this->fail("Only {$level['quantity']} {$item['unit']} of {$item['name']} in stock at this branch; {$quantity} cannot be taken out.");
        }
    }

    /** Stock of an item in a branch, locked until the transaction ends. Creates the row when it is missing. */
    public function lockLevel(int $itemId, int $branchId): array
    {
        // Insert only when needed, and with an exclusive lock on a duplicate: two transactions that
        // both hold a shared lock and then want to write would block each other (deadlock).
        if (! $this->db->table('stock_levels')->where(['stock_item_id' => $itemId, 'branch_id' => $branchId])->countAllResults()) {
            $this->db->query('INSERT IGNORE INTO stock_levels (stock_item_id, branch_id, quantity, min_quantity, updated_at) VALUES (?, ?, 0, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                [$itemId, $branchId, (int) service('settings')->get('stock_default_minimum'), $this->now()]);
        }

        return $this->db->query('SELECT * FROM stock_levels WHERE stock_item_id = ? AND branch_id = ? FOR UPDATE', [$itemId, $branchId])->getRowArray()
            ?? $this->fail('Choose a valid item and branch.');
    }

    private function find(int $id): array
    {
        return $this->db->table('stock_transactions')->where('id', $id)->get()->getRowArray();
    }

    /** @param array<int,array{quantity:int,unit_cost:float}> $lines keyed by stock item id */
    public function createPurchase(array $data, array $lines): int
    {
        if (! $lines) {
            $this->fail('Add at least one item to the purchase.');
        }
        if (! service('auth')->inScope($data['branch_id'])) {
            $this->fail('You cannot order for another branch.');
        }

        return $this->transaction(function () use ($data, $lines) {
            $data['purchase_no'] = $this->nextNumber('PUR');
            $id                  = $this->insert('purchases', $data + ['created_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()]);
            foreach ($lines as $itemId => $line) {
                $this->insert('purchase_items', ['purchase_id' => $id, 'stock_item_id' => $itemId] + $line);
            }
            service('audit')->log('purchase_created', 'stock', $id, $data['purchase_no'], null, $data + ['lines' => count($lines)]);

            return $id;
        });
    }

    /** @param array<int,int> $quantities received quantity keyed by purchase_items.id */
    public function receiveDelivery(int $purchaseId, array $data, array $quantities): int
    {
        $quantities = array_filter(array_map('intval', $quantities), static fn ($q) => $q !== 0);
        if (! $quantities) {
            $this->fail('Enter the received quantity of at least one item.');
        }

        return $this->transaction(function () use ($purchaseId, $data, $quantities) {
            $purchase = $this->lock('purchases', $purchaseId, 'Purchase');
            if (! service('auth')->inScope($purchase['branch_id'])) {
                $this->fail('This purchase belongs to another branch.');
            }
            if (! in_array($purchase['status'], ['ordered', 'partially_received'], true)) {
                $this->fail('This purchase can no longer receive deliveries.');
            }
            $data['delivery_no'] = $this->nextNumber('DEL');
            $deliveryId          = $this->insert('deliveries', $data + ['purchase_id' => $purchaseId, 'received_by' => $this->userId(), 'created_at' => $this->now()]);

            $lines = $this->db->table('purchase_items')->where('purchase_id', $purchaseId)->orderBy('stock_item_id')->get()->getResultArray();
            // Lock all levels first and in a fixed order, so that parallel transactions cannot block each other.
            foreach ($lines as $line) {
                $this->lockLevel((int) $line['stock_item_id'], (int) $purchase['branch_id']);
            }
            $open  = 0;
            foreach ($lines as $line) {
                $qty  = $quantities[$line['id']] ?? 0;
                $left = $line['quantity'] - $line['received_quantity'];
                if ($qty < 0 || $qty > $left) {
                    $this->fail("The received quantity must be between 0 and the {$left} still outstanding.");
                }
                $open += $left - $qty;
                if ($qty === 0) {
                    continue;
                }
                $this->update('purchase_items', (int) $line['id'], ['received_quantity' => $line['received_quantity'] + $qty]);
                $this->record('receive', (int) $line['stock_item_id'], (int) $purchase['branch_id'], $qty, "Delivery {$data['delivery_no']} for purchase {$purchase['purchase_no']}", [
                    'unit_cost' => $line['unit_cost'], 'supplier_id' => $purchase['supplier_id'], 'delivery_id' => $deliveryId, 'reference_no' => $data['delivery_note_no'] ?? null, 'invoice_no' => $data['invoice_no'] ?? null, 'movement_date' => $data['delivered_on'],
                ], true);
            }
            $status = $open > 0 ? 'partially_received' : 'received';
            $this->update('purchases', $purchaseId, ['status' => $status, 'updated_at' => $this->now()]);
            service('audit')->log('delivery_received', 'stock', $purchaseId, "{$data['delivery_no']} for {$purchase['purchase_no']}", ['status' => $purchase['status']], ['status' => $status]);

            return $deliveryId;
        });
    }

    public function cancelPurchase(int $id): void
    {
        $this->transaction(function () use ($id) {
            $purchase = $this->lock('purchases', $id, 'Purchase');
            if ($purchase['status'] !== 'ordered' || ! service('auth')->inScope($purchase['branch_id'])) {
                $this->fail('Only a purchase without deliveries can be cancelled.');
            }
            $this->update('purchases', $id, ['status' => 'cancelled', 'updated_at' => $this->now()]);
            service('audit')->log('purchase_cancelled', 'stock', $id, $purchase['purchase_no'], ['status' => 'ordered'], ['status' => 'cancelled']);
        });
    }
}
