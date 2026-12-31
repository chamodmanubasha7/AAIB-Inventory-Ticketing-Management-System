<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\DepartmentModel;
use App\Models\EquipmentRequestModel;
use App\Models\StockItemModel;

class EquipmentRequestController extends BaseController
{
    public function index()
    {
        $f = $this->filters('status', 'branch_id', 'mine', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => model(BranchModel::class)->options()] + $this->paged(model(EquipmentRequestModel::class)->search($f)));
    }

    public function create()
    {
        return $this->ok([
            'assets' => array_column(array_map(static fn ($a) => ['id' => $a['id'], 'label' => "{$a['asset_code']} – {$a['name']} ({$a['category_name']})"], model(AssetModel::class)->catalogue([])->findAll()), 'label', 'id'),
            'categories' => model(CategoryModel::class)->optionsFor('asset'), 'asset' => (int) $this->request->getGet('asset'), 'item' => (int) $this->request->getGet('item'),
            'items' => array_map(static fn ($i) => "{$i['name']} ({$i['quantity']} {$i['unit']} available)", array_column(model(StockItemModel::class)->availableAt((int) service('auth')->user()['branch_id']), null, 'id')),
        ]);
    }

    public function store()
    {
        $data = $this->check([
            'asset_id'        => ['Equipment', 'permit_empty|is_not_unique[assets.id]'],
            'category_id'     => ['Category', 'permit_empty|is_not_unique[categories.id]'],
            'stock_item_id'   => ['Item', $this->post('kind') === 'stock' ? 'required|is_not_unique[stock_items.id]' : 'permit_empty'],
            'quantity'        => ['Quantity', $this->post('kind') === 'stock' ? 'required|is_natural_no_zero|less_than[1000000]' : 'permit_empty'],
            'purpose'         => ['Reason', 'required|max_length[500]'],
            'needed_from'     => ['Needed from', 'required|valid_date[Y-m-d]'],
            'expected_return' => ['Expected return', 'permit_empty|valid_date[Y-m-d]'],
        ]);

        if ($this->post('kind') === 'stock') {
            $data = ['asset_id' => null, 'category_id' => null, 'expected_return' => null] + $data;
        } else {
            $data = ['stock_item_id' => null, 'quantity' => 1] + $data;
        }

        return $this->act(static function () use ($data) {
            if ($data['needed_from'] < date('Y-m-d') || ($data['expected_return'] && $data['expected_return'] < $data['needed_from'])) {
                throw new \App\Exceptions\BusinessException('The dates must not be in the past, and the return must follow the start.');
            }

            return service('allocations')->request($data);
        }, 'Your request was submitted.', static fn ($id) => 'requests/' . $id);
    }

    private function find(int $id): array
    {
        $r = $this->must(model(EquipmentRequestModel::class)->detailed()->where('equipment_requests.id', $id)->first());
        $this->must((int) $r['user_id'] === service('auth')->id() || (can('requests.view', 'requests.approve') && service('auth')->inScope($r['branch_id'])));

        return $r;
    }

    public function show(int $id)
    {
        $r       = $this->find($id);
        $issuing = $r['status'] === 'approved' && can('allocations.manage');
        $level   = $r['stock_item_id'] && can('requests.approve', 'allocations.manage') ? array_column(model(StockItemModel::class)->levels((int) $r['stock_item_id']), 'quantity', 'branch_id')[$r['branch_id']] ?? 0 : null;

        return $this->ok(['r' => $r, 'level' => $level, 'issueStock' => $issuing && $r['stock_item_id'] && can('stock.manage'), 'departments' => $issuing ? model(DepartmentModel::class)->options() : [], 'assets' => $issuing && ! $r['stock_item_id'] ? model(AssetModel::class)->choices(['category_id' => $r['category_id'], 'branch_id' => $r['branch_id']], ['available']) : null]);
    }

    public function startReview(int $id)
    {
        return $this->act(static fn () => service('allocations')->startReview($id), 'The request is now under review.');
    }

    public function approve(int $id)
    {
        return $this->decide($id, true);
    }

    public function reject(int $id)
    {
        return $this->decide($id, false);
    }

    private function decide(int $id, bool $approve)
    {
                return $this->act(fn () => service('allocations')->review($id, $approve, $this->post('note')), $approve ? 'Request approved.' : 'Request rejected.');
    }

    public function cancel(int $id)
    {
        return $this->act(static fn () => service('allocations')->cancel($id), 'Request cancelled.');
    }
}
