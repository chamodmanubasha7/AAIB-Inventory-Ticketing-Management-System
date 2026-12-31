<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\DepartmentModel;
use App\Models\StockItemModel;
use App\Models\StockTransactionModel;
use App\Models\SupplierModel;
use App\Models\UserModel;

class StockController extends BaseController
{
    public function index()
    {
        $f = $this->filters('category_id', 'branch_id', 'level', 'active');

        return $this->ok(['f' => $f, 'cards' => service('inventory')->stockCards(), 'categories' => model(CategoryModel::class)->optionsFor('consumable'), 'branches' => model(BranchModel::class)->options()] + $this->paged(model(StockItemModel::class)->search($f)));
    }

    /** Items at or below their minimum, one line per branch. */
    public function low()
    {
        $f = $this->filters('category_id', 'branch_id');

        return $this->ok(['f' => $f, 'categories' => model(CategoryModel::class)->optionsFor('consumable'), 'branches' => model(BranchModel::class)->options()] + $this->paged(model(StockItemModel::class)->lowLevels($f)));
    }

    public function show(int $id)
    {
        $item = $this->must(model(StockItemModel::class)->select('stock_items.*, c.name category_name, s.name supplier_name')->join('categories c', 'c.id = category_id')->join('suppliers s', 's.id = supplier_id', 'left')->where('stock_items.id', $id)->first());

        return $this->ok(['item' => $item, 'levels' => model(StockItemModel::class)->levels($id), 'transactions' => model(StockTransactionModel::class)->search(['item_id' => (string) $id])->findAll(20)]);
    }

    public function create()
    {
        return $this->ok(['item' => null, 'categories' => model(CategoryModel::class)->optionsFor('consumable'), 'suppliers' => model(SupplierModel::class)->options()]);
    }

    public function edit(int $id)
    {
        $item = $this->must(model(StockItemModel::class)->find($id));

        return $this->ok(['item' => $item, 'categories' => model(CategoryModel::class)->optionsFor('consumable', $item['category_id']), 'suppliers' => model(SupplierModel::class)->options('name', $item['supplier_id'])]);
    }

    private function input(int $id): array
    {
        return $this->check([
            'name'        => ['Item name', "required|max_length[150]|is_unique[stock_items.name,id,{$id}]"],
            'category_id' => ['Category', 'required|is_not_unique[categories.id]'],
            'unit'        => ['Unit', 'required|max_length[20]'],
            'supplier_id' => ['Preferred supplier', 'permit_empty|is_not_unique[suppliers.id]'],
            'description' => ['Description', 'permit_empty|max_length[500]'],
        ]);
    }

    public function store()
    {
        $data = $this->input(0);

        return $this->act(static fn () => service('stock')->createItem($data), 'Stock item added. Receive stock to set its first quantity.', static fn ($id) => 'stock/items/' . $id);
    }

    public function update(int $id)
    {
        $data = $this->input($id) + ['is_active' => $this->post('is_active') === '1' ? 1 : 0];

        return $this->act(static fn () => service('stock')->updateItem($id, $data), 'Stock item saved.', 'stock/items/' . $id);
    }

    public function minimum(int $id)
    {
        $data = $this->check(['branch_id' => ['Branch', 'required|is_not_unique[branches.id]'], 'min_quantity' => ['Minimum', 'required|is_natural|less_than[1000000]']]);
        $this->must(service('auth')->inScope($data['branch_id']));

        return $this->act(static fn () => service('stock')->setMinimum($id, (int) $data['branch_id'], (int) $data['min_quantity']), 'Minimum stock saved.');
    }

    public function in()
    {
        return $this->form('in');
    }

    public function out()
    {
        return $this->form('out');
    }

    public function adjust()
    {
        return $this->form('adjust');
    }

    private function form(string $mode)
    {
        return $this->ok([
            'mode' => $mode, 'items' => model(StockItemModel::class)->choices(), 'branches' => $this->branchChoices(), 'suppliers' => $mode === 'in' ? model(SupplierModel::class)->options() : [],
            'users' => $mode === 'out' ? model(UserModel::class)->choices() : [], 'departments' => $mode === 'out' ? model(DepartmentModel::class)->options() : [],
            'item' => (int) $this->request->getGet('item'), 'branch' => (int) $this->request->getGet('branch'), 'needsApproval' => service('stock')->needsApproval($mode === 'adjust' ? 'adjust_in' : $mode),
        ]);
    }

    private function branchChoices(): array
    {
        $all   = model(BranchModel::class)->options();
        $scope = service('auth')->branchScope();

        return $scope === null ? $all : array_intersect_key($all, [$scope => 1]);
    }

    public function saveIn()
    {
        return $this->record('receive', [
            'unit_cost' => ['Unit cost', 'permit_empty|decimal|greater_than_equal_to[0]|less_than[10000000000]'], 'supplier_id' => ['Supplier', 'permit_empty|is_not_unique[suppliers.id]'],
            'invoice_no' => ['Invoice number', 'permit_empty|max_length[80]'], 'movement_date' => ['Delivery date', 'permit_empty|valid_date[Y-m-d]'],
        ]);
    }

    public function saveOut()
    {
        return $this->record('issue', [
            'issued_to' => ['Receiving employee', 'required|is_not_unique[users.id]'], 'department_id' => ['Department', 'permit_empty|is_not_unique[departments.id]'],
            'movement_date' => ['Issue date', 'permit_empty|valid_date[Y-m-d]'],
        ]);
    }

    public function saveAdjust()
    {
        $dir = $this->check(['direction' => ['Direction', 'required|in_list[adjust_in,adjust_out]']])['direction'];

        return $this->record($dir, []);
    }

    private function record(string $type, array $extraRules)
    {
        $data = $this->check([
            'stock_item_id' => ['Item', 'required|is_not_unique[stock_items.id]'],
            'branch_id'     => ['Branch', 'required|is_not_unique[branches.id]'],
            'quantity'      => ['Quantity', 'required|is_natural_no_zero|less_than[1000000]'],
            'reference_no'  => ['Reference number', 'permit_empty|max_length[80]'],
            'reason'        => ['Reason', 'required|max_length[500]'],
        ] + $extraRules);
        $extra = array_diff_key($data, array_flip(['stock_item_id', 'branch_id', 'quantity', 'reason']));
        $txn   = null;

        return $this->act(static function () use (&$txn, $type, $data, $extra) {
            $txn = service('stock')->record($type, (int) $data['stock_item_id'], (int) $data['branch_id'], (int) $data['quantity'], $data['reason'], $extra);

            return $txn['id'];
        }, static function () use (&$txn) {
            return $txn['status'] === 'pending' ? 'Transaction submitted. The stock changes after approval.' : 'Stock updated.';
        }, static fn ($id) => 'stock/transactions/' . $id);
    }

    public function transactions()
    {
        $f = $this->filters('type', 'status', 'branch_id', 'item_id', 'from', 'to');

        return $this->ok(['f' => $f, 'items' => model(StockItemModel::class)->choices(), 'branches' => model(BranchModel::class)->options()] + $this->paged(model(StockTransactionModel::class)->search($f)));
    }

    public function transaction(int $id)
    {
        $t = $this->must(model(StockTransactionModel::class)->detailed()->where('stock_transactions.id', $id)->first());
        $this->must(service('auth')->inScope($t['branch_id']));

        return $this->ok(['t' => $t]);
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
                return $this->act(fn () => service('stock')->review($id, $approve, $this->post('note')), $approve ? 'Transaction approved and posted.' : 'Transaction rejected.');
    }
}
