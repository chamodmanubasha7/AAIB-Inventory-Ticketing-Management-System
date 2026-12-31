<?php

namespace App\Services;

class AssetService extends BaseService
{
    public function create(array $data): int
    {
        return $this->transaction(function () use ($data) {
            $this->checkReferences($data);
            $category           = $this->db->table('categories')->where('id', $data['category_id'])->get()->getRowArray() ?? $this->fail('Choose a valid category.');
            $data['asset_code'] = $this->nextNumber(service('settings')->get('org_short_name') . '-' . $category['code'], false);
            $data += ['status' => 'available', 'created_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()];
            if (in_array($data['asset_condition'], ['damaged', 'unserviceable'], true)) {
                $data['status'] = 'damaged';
            }
            $id = $this->insert('assets', $data);
            $this->history($id, 'created', "Asset {$data['asset_code']} registered");
            service('audit')->log('asset_created', 'assets', $id, $data['asset_code'] . ' ' . $data['name'], null, $data);
            service('notifier')->send(service('notifier')->localHolders('assets.view', (int) $data['branch_id']), 'asset_registered', 'New asset for your branch', "{$data['asset_code']} {$data['name']} was registered.", 'assets/' . $id);

            return $id;
        });
    }

    /** The branch is deliberately ignored here: it only changes through a transfer. */
    public function edit(int $id, array $data): void
    {
        unset($data['branch_id'], $data['status'], $data['asset_code']);
        $this->transaction(function () use ($id, $data) {
            $asset = $this->lock('assets', $id, 'Asset');
            if ($asset['status'] === 'disposed') {
                $this->fail('A disposed asset can no longer be edited.');
            }
            $this->checkReferences($data + ['branch_id' => $asset['branch_id']]);
            $changed = array_filter($data, static fn ($v, $k) => (string) $asset[$k] !== (string) $v, ARRAY_FILTER_USE_BOTH);
            if (! $changed) {
                return;
            }
            $this->update('assets', $id, $data + ['updated_at' => $this->now()]);
            $this->history($id, 'updated', 'Updated: ' . implode(', ', array_map(static fn ($k) => label(str_replace('_id', '', $k)), array_keys($changed))));
            service('audit')->log('asset_updated', 'assets', $id, $asset['asset_code'], $asset, $data);
            $this->tellCondition($asset, $data['asset_condition'] ?? null);
        });
    }

    private function checkReferences(array $data): void
    {
        if (! empty($data['location_id'])) {
            $loc = $this->db->table('locations')->where(['id' => $data['location_id'], 'branch_id' => $data['branch_id']])->countAllResults();
            if (! $loc) {
                $this->fail('The chosen location does not belong to the branch of this asset.');
            }
        }
    }

    public function setStatus(int $id, string $status, string $condition, string $note): void
    {
        $note = $this->requireText($note, 'Give a reason for the change.');
        if (! in_array($status, config('Aaib')->manualAssetStatuses, true) || ! in_array($condition, config('Aaib')->assetConditions, true)) {
            $this->fail('Choose a valid status and condition.');
        }
        $this->transaction(function () use ($id, $status, $condition, $note) {
            $asset = $this->lock('assets', $id, 'Asset');
            if ($asset['status'] === 'disposed') {
                $this->fail('A disposed asset cannot change status.');
            }
            $this->assertNoOpenWork($id, 'change its status');
            $this->assertUsable($status, $condition);
            $this->apply($asset, ['status' => $status, 'asset_condition' => $condition], 'status', $note);
        });
    }

    public function dispose(int $id, string $reason): void
    {
        $reason = $this->requireText($reason, 'Give a reason for the disposal.');
        $this->transaction(function () use ($id, $reason) {
            $asset = $this->lock('assets', $id, 'Asset');
            if ($asset['status'] === 'disposed') {
                $this->fail('This asset is already disposed.');
            }
            $this->assertNoOpenWork($id, 'dispose of it');
            $this->apply($asset, ['status' => 'disposed', 'disposed_at' => date('Y-m-d'), 'disposal_reason' => $reason], 'disposed', $reason, 'asset_disposed');
            service('maintenanceSchedules')->endForAsset($id);
        });
    }

    public function setActive(int $id, bool $active): void
    {
        $this->transaction(function () use ($id, $active) {
            $asset = $this->lock('assets', $id, 'Asset');
            if (! $active) {
                $this->assertNoOpenWork($id, 'deactivate it');
            }
            $this->apply($asset, ['is_active' => (int) $active], $active ? 'activated' : 'deactivated', $active ? 'Asset activated' : 'Asset deactivated');
        });
    }

    /** Writes the new state together with its history line and audit entry. */
    public function apply(array $asset, array $changes, string $event, string $description, string $auditAction = 'asset_updated', ?string $refNo = null, ?string $refLink = null): void
    {
        $this->update('assets', (int) $asset['id'], $changes + ['updated_at' => $this->now()]);
        if (isset($changes['status']) && $changes['status'] !== $asset['status']) {
            $description = label($asset['status']) . ' → ' . label($changes['status']) . ': ' . $description;
        }
        if (isset($changes['asset_condition']) && $changes['asset_condition'] !== $asset['asset_condition']) {
            $description .= ' (condition ' . label($asset['asset_condition']) . ' → ' . label($changes['asset_condition']) . ')';
        }
        $this->history((int) $asset['id'], $event, $description, $refNo, $refLink);
        service('audit')->log($auditAction, 'assets', (int) $asset['id'], $asset['asset_code'], $asset, $changes);
        $this->tellCondition($asset, $changes['asset_condition'] ?? null);
    }

    /** Whoever manages the asset or holds it learns about a new condition. */
    private function tellCondition(array $asset, ?string $condition): void
    {
        if ($condition === null || $condition === $asset['asset_condition']) {
            return;
        }
        $text = "{$asset['asset_code']} {$asset['name']}: " . label($asset['asset_condition']) . ' → ' . label($condition) . '.';
        service('notifier')->send(array_merge(service('notifier')->holders('assets.manage', (int) $asset['branch_id']), service('notifier')->localHolders('assets.view', (int) $asset['branch_id'])), 'asset_condition', 'Condition of an asset changed', $text, 'assets/' . $asset['id']);
        if ($holder = $this->activeAllocation((int) $asset['id'])) {
            service('notifier')->send([$holder['user_id']], 'asset_condition', 'Condition of your equipment changed', $text, 'allocations/' . $holder['id']);
        }
    }

    /** Adds a line to the timeline of an asset. Lines are never changed or deleted. */
    public function history(int $assetId, string $event, string $description, ?string $refNo = null, ?string $refLink = null): void
    {
        $this->insert('asset_history', [
            'asset_id' => $assetId, 'event' => $event, 'description' => mb_substr($description, 0, 500),
            'reference_no' => $refNo, 'reference_link' => $refLink,
            'user_id' => $this->userId() ?: null, 'created_at' => $this->now(),
        ]);
    }

    public function assertUsable(string $status, string $condition): void
    {
        if ($status === 'available' && in_array($condition, ['damaged', 'unserviceable'], true)) {
            $this->fail('A damaged or unserviceable asset cannot be marked as available.');
        }
    }

    /** May this asset be handed to somebody right now? */
    public function assertAllocatable(array $asset): void
    {
        if (! $asset['is_active'] || $asset['status'] !== 'available') {
            $this->fail("{$asset['asset_code']} is not available.");
        }
        if ($this->hasOpenTransfer((int) $asset['id'])) {
            $this->fail("{$asset['asset_code']} is being transferred to another branch.");
        }
    }

    public function assertNoOpenWork(int $id, string $purpose): void
    {
        if ($this->activeAllocation($id)) {
            $this->fail("This asset is allocated to an employee. Complete its return before you {$purpose}.");
        }
        if ($this->hasStartedMaintenance($id)) {
            $this->fail("This asset is under maintenance. Finish the maintenance before you {$purpose}.");
        }
        if ($this->hasOpenTransfer($id)) {
            $this->fail("This asset has an open transfer. Complete or cancel it before you {$purpose}.");
        }
    }

    public function activeAllocation(int $id): ?array
    {
        return $this->db->table('asset_allocations')->where(['asset_id' => $id, 'status' => 'active'])->get()->getRowArray();
    }

    public function hasOpenTransfer(int $id): bool
    {
        return $this->db->table('asset_transfers')->where('asset_id', $id)->whereIn('status', config('Aaib')->transferOpen)->countAllResults() > 0;
    }

    public function hasStartedMaintenance(int $id): bool
    {
        return $this->db->table('maintenance_records')->where('asset_id', $id)->where('started_at IS NOT NULL')
            ->whereIn('status', config('Aaib')->maintenanceStarted)->countAllResults() > 0;
    }

    /** Status an asset falls back to once no maintenance is running. */
    public function restingStatus(array $asset, string $condition): string
    {
        if ($this->hasStartedMaintenance((int) $asset['id'])) {
            return 'under_maintenance';
        }
        if ($this->activeAllocation((int) $asset['id'])) {
            return 'allocated';
        }

        return in_array($condition, ['damaged', 'unserviceable'], true) ? 'damaged' : 'available';
    }

    /** Reminds the asset managers once per expiry date. Called by the scheduler. */
    public function sendWarrantyReminders(): int
    {
        $until = date('Y-m-d', strtotime('+' . (int) service('settings')->get('warranty_reminder_days') . ' days'));
        $rows  = $this->db->table('assets')->where(['is_active' => 1, 'status !=' => 'disposed'])->where('warranty_expiry >=', date('Y-m-d'))->where('warranty_expiry <=', $until)
            ->where('(warranty_notified_for IS NULL OR warranty_notified_for <> warranty_expiry)', null, false)->orderBy('warranty_expiry')->get()->getResultArray();
        foreach ($rows as $a) {
            $this->transaction(function () use ($a) {
                service('notifier')->send(service('notifier')->holders('assets.manage', (int) $a['branch_id']), 'warranty_expiring', 'Warranty expires soon',
                    "The warranty of {$a['asset_code']} {$a['name']} ends on " . fmt_date($a['warranty_expiry']) . '.', 'assets/' . $a['id'], true);
                $this->update('assets', (int) $a['id'], ['warranty_notified_for' => $a['warranty_expiry']]);
            });
        }

        return count($rows);
    }
}
