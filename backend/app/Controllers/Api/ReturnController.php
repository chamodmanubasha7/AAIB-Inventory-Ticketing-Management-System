<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\ReturnModel;

class ReturnController extends BaseController
{
    public function index()
    {
        $f = $this->filters('status', 'branch_id', 'mine', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => model(BranchModel::class)->options()] + $this->paged(model(ReturnModel::class)->search($f)));
    }

    public function show(int $id)
    {
        $r = $this->must(model(ReturnModel::class)->detailed()->where('asset_returns.id', $id)->first());
        $this->must((int) $r['user_id'] === service('auth')->id() || (can('allocations.view', 'allocations.manage') && service('auth')->inScope($r['branch_id'])));

        return $this->ok(['r' => $r]);
    }

    public function store()
    {
        $id = (int) $this->check(['allocation_id' => ['Allocation', 'required|is_natural_no_zero']])['allocation_id'];

        return $this->act(fn () => service('allocations')->requestReturn($id, $this->post('reason'), $this->post('return_date')), 'Return submitted for inspection.', static fn ($r) => 'returns/' . $r);
    }

    public function inspect(int $id)
    {
        $decision = $this->post('decision');

        return $this->act(fn () => service('allocations')->inspect($id, $decision, [
            'condition' => $this->post('condition_in'), 'status' => $this->post('resulting_status'), 'notes' => mb_substr($this->post('notes'), 0, 500),
            'damage' => mb_substr($this->post('damage_description'), 0, 1000), 'maintenance' => $this->post('maintenance') === '1',
        ]),
            ['approve' => 'Return approved and asset status updated.', 'reject' => 'Return rejected.', 'inspect' => 'Further inspection requested.'][$decision] ?? '');
    }
}
