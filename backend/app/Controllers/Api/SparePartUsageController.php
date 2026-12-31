<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\MaintenanceModel;
use App\Models\SparePartUsageModel;

class SparePartUsageController extends BaseController
{
    public function index()
    {
        $f = $this->filters('state', 'branch_id', 'from', 'to');

        $list = $this->paged(model(SparePartUsageModel::class)->search($f));
        if (! can('maintenance.costs', 'stock.manage')) {
            $list['rows'] = $this->without($list['rows'], 'unit_cost');
        }

        return $this->ok(['f' => $f, 'branches' => can('maintenance.view') && service('auth')->branchScope() === null ? model(BranchModel::class)->options() : []] + $list);
    }

    private function job(int $id): void
    {
        $this->must(service('maintenance')->canView($this->must(model(MaintenanceModel::class)->find($id))));
    }

    public function store(int $id)
    {
        $this->job($id);
        $data = $this->check([
            'stock_item_id' => ['Part', 'required|is_not_unique[stock_items.id]'],
            'quantity'      => ['Quantity', 'required|is_natural_no_zero|less_than[100000]'],
            'unit_cost'     => ['Unit cost', 'permit_empty|decimal|greater_than_equal_to[0]|less_than[1000000000]'],
            'used_on'       => ['Used on', 'required|valid_date[Y-m-d]'],
            'description'   => ['Purpose', 'permit_empty|max_length[255]'],
            'request_key'   => ['Form', 'required|alpha_numeric|exact_length[32]'],
        ]);

        return $this->act(static fn () => service('maintenanceCosts')->usePart($id, (int) $data['stock_item_id'], (int) $data['quantity'], $data['unit_cost'], $data['used_on'], $data['description'], $data['request_key']), 'Part recorded and taken from stock.');
    }

    public function giveBack(int $usageId)
    {
        $this->job((int) $this->must(model(SparePartUsageModel::class)->find($usageId))['maintenance_id']);

        return $this->act(fn () => service('maintenanceCosts')->returnPart($usageId, $this->post('reason')), 'Part returned to stock.');
    }
}
