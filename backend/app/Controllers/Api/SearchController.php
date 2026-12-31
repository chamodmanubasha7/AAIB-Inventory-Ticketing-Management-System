<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BaseModel;
use App\Models\BranchModel;
use App\Models\DepartmentModel;
use App\Models\EquipmentRequestModel;
use App\Models\MaintenanceModel;
use App\Models\MaintenanceRequestModel;
use App\Models\StockItemModel;
use App\Models\SupplierModel;
use App\Models\TicketModel;
use App\Models\TransferModel;
use App\Models\UserModel;
use App\Models\WorkOrderModel;

/** Search box of the top bar. Every group applies the access rules of its own list. */
class SearchController extends BaseController
{
    private const FIRST = 6;
    private const MORE  = 50;

    /**
     * What the signed-in user may search:
     * key => [heading, query, start of the address, number, name, status, list that takes the same search]
     */
    private function sources(array $f): array
    {
        $scope = service('auth')->branchScope();
        $out   = [];
        if (can('assets.view')) {
            $out['assets'] = ['Assets', model(AssetModel::class)->search($f), 'assets/', 'asset_code', 'name', 'status', 'assets'];
        } elseif (can('assets.catalogue')) {
            $out['assets'] = ['Available equipment', model(AssetModel::class)->catalogue($f), 'requests/create?asset=', 'asset_code', 'name', 'asset_condition', 'catalogue'];
        }
        $out['tickets'] = ['Tickets', model(TicketModel::class)->search($f), 'tickets/', 'ticket_no', 'subject', 'status', 'tickets'];
        if (can('maintenance.view', 'maintenance.manage', 'maintenance.work')) {
            $out['maintenance'] = ['Maintenance', model(MaintenanceModel::class)->search($f), 'maintenance/', 'maintenance_no', 'asset_name', 'status', 'maintenance'];
            $out['work-orders'] = ['Work orders', model(WorkOrderModel::class)->search($f), 'maintenance/work-orders/', 'work_order_no', 'asset_name', 'status', 'maintenance/work-orders'];
        }
        if (can('maintenance.request', 'maintenance.view')) {
            $out['maintenance-requests'] = ['Maintenance requests', model(MaintenanceRequestModel::class)->search($f), 'maintenance/requests/', 'request_no', 'asset_name', 'status', 'maintenance/requests'];
        }
        $out['requests'] = ['Equipment requests', model(EquipmentRequestModel::class)->search($f), 'requests/', 'request_no', 'user_name', 'status', 'requests'];
        if (can('transfers.view')) {
            $out['transfers'] = ['Branch transfers', model(TransferModel::class)->search($f), 'transfers/', 'transfer_no', 'asset_name', 'status', 'transfers'];
        }
        if (can('stock.view')) {
            $out['stock'] = ['Stock items', model(StockItemModel::class)->search($f), 'stock/items/', 'item_code', 'name', null, 'stock'];
        }
        if (can('users.view')) {
            $out['employees'] = ['Employees', model(UserModel::class)->search($f), 'users/', 'employee_no', 'full_name', 'status', 'users'];
        }
        if (can('branches.manage', 'users.view', 'assets.view')) {
            $branches = model(BranchModel::class)->search($f);
            $out['branches'] = ['Branches', $scope === null ? $branches : $branches->where('branches.id', $scope), can('branches.manage') ? 'branches/edit/' : (can('assets.view') ? 'assets?branch_id=' : 'users?branch_id='), 'code', 'name', null, can('branches.manage') ? 'branches' : null];
        }
        if (can('departments.manage', 'users.view')) {
            $out['departments'] = ['Departments', model(DepartmentModel::class)->search($f), can('departments.manage') ? 'departments/edit/' : 'users?department_id=', 'code', 'name', null, can('departments.manage') ? 'departments' : null];
        }
        if (can('suppliers.manage', 'assets.view')) {
            $out['suppliers'] = ['Suppliers', model(SupplierModel::class)->search($f), 'suppliers/', 'phone', 'name', null, can('suppliers.manage') ? 'suppliers' : null];
        }

        return $out;
    }

    public function index()
    {
        $f       = $this->filters('type');
        $sources = $this->sources(['q' => $f['q']]);
        $types   = array_map(static fn ($s) => $s[0], $sources);
        $f['type'] = isset($types[$f['type']]) ? $f['type'] : '';
        $groups  = [];
        if (mb_strlen($f['q']) >= 2) {
            foreach ($f['type'] === '' ? $sources : [$f['type'] => $sources[$f['type']]] as $key => $source) {
                if ($g = $this->find($source, $f['type'] === '' ? self::FIRST : self::MORE)) {
                    $groups[$key] = $g;
                }
            }
        }

        return $this->ok(['f' => $f, 'types' => $types, 'groups' => $groups]);
    }

    /** One row more than shown is read to know whether there are others. */
    private function find(array $source, int $limit): ?array
    {
        [$heading, $query, $path, $code, $name, $status, $list] = $source;
        /** @var BaseModel $query */
        $rows = $query->findAll($limit + 1);

        return $rows ? [
            'heading' => $heading, 'list' => $list, 'more' => count($rows) > $limit,
            'rows'    => array_map(static fn ($r) => ['url' => $path . $r['id'], 'code' => $r[$code], 'name' => $r[$name], 'status' => $status ? $r[$status] : null], array_slice($rows, 0, $limit)),
        ] : null;
    }
}
