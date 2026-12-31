<?php

namespace App\Controllers\Api;

use App\Models\BranchModel;
use App\Models\PurchaseModel;
use App\Models\StockItemModel;
use App\Models\SupplierModel;

/** Purchase records and the deliveries received for them. */
class PurchaseController extends BaseController
{
    public function index()
    {
        $f = $this->filters('status', 'branch_id', 'supplier_id', 'from', 'to');

        return $this->ok(['f' => $f, 'branches' => model(BranchModel::class)->options(), 'suppliers' => model(SupplierModel::class)->options()] + $this->paged(model(PurchaseModel::class)->search($f)));
    }

    public function create()
    {
        return $this->ok(['branches' => model(BranchModel::class)->options(), 'suppliers' => model(SupplierModel::class)->options(), 'items' => model(StockItemModel::class)->choices()]);
    }

    public function store()
    {
        $data = $this->check([
            'supplier_id'  => ['Supplier', 'required|is_not_unique[suppliers.id]'],
            'branch_id'    => ['Branch', 'required|is_not_unique[branches.id]'],
            'order_date'   => ['Order date', 'required|valid_date[Y-m-d]'],
            'reference_no' => ['Reference', 'permit_empty|max_length[80]'],
            'notes'        => ['Notes', 'permit_empty|max_length[500]'],
        ]);

        return $this->act(fn () => service('stock')->createPurchase($data, $this->purchaseLines()), 'Purchase recorded.', static fn ($id) => 'purchases/' . $id);
    }

    private function purchaseLines(): array
    {
        $post  = static fn ($v) => is_array($v) ? array_values($v) : [];
        $items = $post($this->body('item'));
        $qty   = $post($this->body('qty'));
        $cost  = $post($this->body('cost'));
        $known = model(StockItemModel::class)->choices();
        $lines = [];
        foreach (array_slice($items, 0, 100) as $i => $itemId) {
            if ($itemId === '') {
                continue;
            }
            $q = $qty[$i] ?? '';
            $c = ($cost[$i] ?? '') === '' ? '0' : $cost[$i];
            if (! is_string($itemId) || ! isset($known[$itemId]) || ! is_string($q) || ! ctype_digit($q) || (int) $q < 1 || (int) $q > 999999 || ! is_numeric($c) || $c < 0 || $c > 9999999999) {
                throw new \App\Exceptions\BusinessException('Line ' . ($i + 1) . ' needs an item, a whole quantity of at least 1 and a valid cost.');
            }
            if (isset($lines[(int) $itemId])) {
                throw new \App\Exceptions\BusinessException('Each item may appear only once in a purchase.');
            }
            $lines[(int) $itemId] = ['quantity' => (int) $q, 'unit_cost' => round((float) $c, 2)];
        }

        return $lines;
    }

    private function purchase(int $id): array
    {
        $p = $this->must(model(PurchaseModel::class)->search([])->where('purchases.id', $id)->first());

        return $p;
    }

    public function show(int $id)
    {
        $model = model(PurchaseModel::class);

        return $this->ok(['p' => $this->purchase($id), 'lines' => $model->lines($id), 'deliveries' => $model->deliveries($id)]);
    }

    public function deliver(int $id)
    {
        $this->purchase($id);
        $data = $this->check(['delivered_on' => ['Delivery date', 'required|valid_date[Y-m-d]'], 'delivery_note_no' => ['Delivery note no.', 'permit_empty|max_length[80]'], 'invoice_no' => ['Invoice number', 'permit_empty|max_length[80]'], 'notes' => ['Notes', 'permit_empty|max_length[500]']]);
        $qty  = array_filter((array) $this->body('received'), 'is_string');

        return $this->act(static fn () => service('stock')->receiveDelivery($id, $data, $qty), 'Delivery recorded and stock updated.');
    }

    public function cancel(int $id)
    {
        $this->purchase($id);

        return $this->act(static fn () => service('stock')->cancelPurchase($id), 'Purchase cancelled.');
    }
}
