<?php

namespace App\Models;

/** Read-only timeline of assets. AssetService::history() is the only writer. */
class AssetHistoryModel extends BaseModel
{
    protected $table         = 'asset_history';
    protected $allowedFields = ['id'];
    protected $useTimestamps = false;

    protected string $defaultSort = 'asset_history.id DESC';

    /** Filter value => stored events */
    public const ACTIVITIES = [
        'created' => ['created'], 'updated' => ['updated', 'file'], 'allocation' => ['allocated'], 'return' => ['return', 'returned'], 'transfer' => ['transfer'],
        'maintenance' => ['maintenance'], 'ticket' => ['ticket'], 'status_change' => ['status', 'activated', 'deactivated'], 'disposal' => ['disposed'],
    ];

    public function detailed(): static
    {
        return $this->select('asset_history.*, a.asset_code, a.name asset_name, u.full_name')->join('assets a', 'a.id = asset_history.asset_id')->join('users u', 'u.id = asset_history.user_id', 'left');
    }

    public function search(array $f): static
    {
        $this->detailed()->scoped('a.branch_id')->matching($f['q'] ?? '', ['a.asset_code', 'a.name', 'a.serial_number', 'asset_history.description', 'asset_history.reference_no'])
            ->exact($f, ['asset_id' => 'asset_history.asset_id', 'branch_id' => 'a.branch_id'])->period($f, 'asset_history.created_at');
        if (isset(self::ACTIVITIES[$f['activity'] ?? ''])) {
            $this->whereIn('asset_history.event', self::ACTIVITIES[$f['activity']]);
        }

        return $this->sorted($f);
    }
}
