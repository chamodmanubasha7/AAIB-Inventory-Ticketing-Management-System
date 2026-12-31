<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BranchModel;
use App\Models\DepartmentModel;
use App\Models\StockItemModel;
use App\Models\TransferModel;

class TransferController extends BaseController
{
    public function index()
    {
        $f = $this->filters('view', 'status', 'branch_id', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => model(BranchModel::class)->options()] + $this->paged(model(TransferModel::class)->search($f)));
    }

    public function create()
    {
        return $this->ok(['assets' => model(AssetModel::class)->choices([], ['available', 'damaged']), 'branches' => model(BranchModel::class)->options(), 'departments' => model(DepartmentModel::class)->options(), 'asset' => (int) $this->request->getGet('asset'), 'items' => model(StockItemModel::class)->choices(), 'item' => (int) $this->request->getGet('item')]);
    }

    public function store()
    {
        $stock = $this->post('kind') === 'stock';
        $data  = $this->check([
            'asset_id'         => ['Asset', $stock ? 'permit_empty' : 'required|is_not_unique[assets.id]'],
            'stock_item_id'    => ['Item', $stock ? 'required|is_not_unique[stock_items.id]' : 'permit_empty'],
            'quantity'         => ['Quantity', $stock ? 'required|is_natural_no_zero|less_than[1000000]' : 'permit_empty'],
            'from_branch_id'   => ['Sending branch', $stock ? 'required|is_not_unique[branches.id]' : 'permit_empty'],
            'to_branch_id'     => ['Receiving branch', 'required|is_not_unique[branches.id]'],
            'to_department_id' => ['Receiving department', 'permit_empty|is_not_unique[departments.id]'],
            'reason'           => ['Reason', 'required|max_length[500]'],
        ]);

        $data = ($stock ? ['asset_id' => null] : ['stock_item_id' => null, 'quantity' => 1]) + $data;

        return $this->act(static fn () => service('transfers')->create($data), 'Transfer requested.', static fn ($id) => 'transfers/' . $id);
    }

    private function find(int $id): array
    {
        return $this->must(model(TransferModel::class)->search([])->where('asset_transfers.id', $id)->first());
    }

    public function show(int $id)
    {
        return $this->ok(['t' => $this->find($id)]);
    }

    public function review(int $id)
    {
        $this->find($id);

        return $this->act(static fn () => service('transfers')->review($id), 'Review recorded. The transfer now waits for approval.');
    }

    public function dispatch(int $id)
    {
        $this->find($id);

        return $this->act(fn () => service('transfers')->dispatch($id, mb_substr($this->post('note'), 0, 500)), 'Dispatch recorded. The receiving branch can now confirm the arrival.');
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
        $this->find($id);

        return $this->act(fn () => service('transfers')->decide($id, $approve, $this->post('note')), $approve ? 'Transfer approved. It can now be dispatched.' : 'Transfer rejected.');
    }

    public function receive(int $id)
    {
        $this->find($id);

        return $this->act(fn () => service('transfers')->receive($id, mb_substr($this->post('note'), 0, 500)), 'Arrival confirmed. The receiving branch now holds it.');
    }

    public function cancel(int $id)
    {
        $this->find($id);

        return $this->act(static fn () => service('transfers')->cancel($id), 'Transfer cancelled.');
    }
}
