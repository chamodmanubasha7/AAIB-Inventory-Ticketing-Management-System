<?php

namespace App\Controllers\Api;

use App\Models\AllocationModel;
use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\DepartmentModel;
use App\Models\ReturnModel;
use App\Models\StockItemModel;
use App\Models\UserModel;

class AllocationController extends BaseController
{
    public function index()
    {
        $f = $this->filters('view', 'status', 'branch_id', 'mine', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => model(BranchModel::class)->options()] + $this->paged(model(AllocationModel::class)->search($f)));
    }

    public function create()
    {
        return $this->ok(['assets' => model(AssetModel::class)->choices([], ['available']), 'users' => model(UserModel::class)->choices(), 'asset' => (int) $this->request->getGet('asset'), 'departments' => model(DepartmentModel::class)->options(),
            'items' => can('stock.manage') ? model(StockItemModel::class)->choices() : [], 'branches' => model(BranchModel::class)->options()]);
    }

    public function store()
    {
        $stock = $this->post('kind') === 'stock';
        $data  = $this->check([
            'request_id'      => ['Request', 'permit_empty|is_not_unique[equipment_requests.id]'],
            'asset_id'        => ['Asset', $stock ? 'permit_empty' : 'required|is_not_unique[assets.id]'],
            'stock_item_id'   => ['Item', $stock && $this->post('request_id') === '' ? 'required|is_not_unique[stock_items.id]' : 'permit_empty'],
            'quantity'        => ['Quantity', $stock ? 'required|is_natural_no_zero|less_than[1000000]' : 'permit_empty'],
            'branch_id'       => ['Branch', $stock && $this->post('request_id') === '' ? 'required|is_not_unique[branches.id]' : 'permit_empty'],
            'department_id'   => ['Department', 'permit_empty|is_not_unique[departments.id]'],
            'user_id'         => ['Employee', $this->post('request_id') === '' ? 'required|is_not_unique[users.id]' : 'permit_empty'],
            'expected_return' => ['Expected return', 'permit_empty|valid_date[Y-m-d]'],
            'notes'           => ['Notes', 'permit_empty|max_length[500]'],
        ]);

        $data = ($stock ? ['asset_id' => null, 'expected_return' => null] : ['stock_item_id' => null, 'quantity' => 1]) + $data;

        return $this->act(static function () use ($data) {
            if ($data['expected_return'] && $data['expected_return'] < date('Y-m-d')) {
                throw new \App\Exceptions\BusinessException('The expected return cannot be in the past.');
            }

            return service('allocations')->issue($data);
        }, 'Equipment issued.', static fn ($id) => 'allocations/' . $id);
    }

    public function show(int $id)
    {
        $a = $this->must(model(AllocationModel::class)->detailed()->where('asset_allocations.id', $id)->first());
        $this->must((int) $a['user_id'] === service('auth')->id() || (can('allocations.view', 'allocations.manage') && service('auth')->inScope($a['branch_id'])));

        return $this->ok(['a' => $a, 'returns' => model(ReturnModel::class)->detailed()->where('allocation_id', $id)->orderBy('asset_returns.id', 'DESC')->findAll()]);
    }
}
