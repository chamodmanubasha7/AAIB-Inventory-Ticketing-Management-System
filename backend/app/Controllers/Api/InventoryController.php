<?php

namespace App\Controllers\Api;

use App\Models\StockItemModel;
use App\Services\DashboardService;

/** Inventory dashboard: each block appears only for people who may open the records behind it. */
class InventoryController extends BaseController
{
    public function index()
    {
        $f = $this->period();

        $d    = service('inventory');
        $data = ['f' => $f];
        if (can('assets.view')) {
            $data += ['assets' => $d->assetCounts(), 'charts' => [
                chart('Assets by category', 'hbar', $d->byCategory(), 'No assets registered yet.'),
                service('auth')->branchScope() === null ? chart('Assets by branch', 'hbar', $d->byBranch(), 'No assets registered yet.') : null,
                chart('Assets by department', 'hbar', $d->byDepartment(), 'No assets registered yet.'),
                chart('Asset condition', 'bar', $d->byCondition(), 'No assets registered yet.'),
                chart('Damaged assets by category', 'hbar', $d->damagedByCategory(), 'No damaged assets.'),
                chart('Available and allocated assets', 'hbar', $d->availableAndAllocated(), 'No available or allocated assets.'),
            ], 'warranties' => $d->warranties()];
        }
        if (can('stock.view')) {
            $low = model(StockItemModel::class)->low(8);
            $data += ['stock' => $d->stockCards(), 'low' => $low, 'movements' => chart('Monthly stock movements', 'line', $d->movements($f['from'], $f['to']), 'No stock movements in this period.'),
                'lowChart' => $low ? chart('Low stock: quantity and minimum', 'hbar', $d->lowStockChart($low), 'The items in the table are out of stock and have no minimum.') : null, 'transactions' => $d->transactions($f['from'], $f['to'])];
        }
        if (can('requests.view')) {
            $data['pendingRequests'] = (new DashboardService())->pendingRequests();
        }
        if (can('allocations.view')) {
            $data['allocations'] = $d->allocations($f['from'], $f['to']);
        }

        return $this->ok($data);
    }
}
