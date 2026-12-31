<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\BaseModel;
use App\Models\PurchaseModel;
use App\Models\StockTransactionModel;
use App\Models\SupplierModel;

class SupplierController extends MasterController
{
    protected string $route    = 'suppliers';
    protected string $title    = 'Suppliers';
    protected string $singular = 'Supplier';
    protected string $intro    = 'Companies that deliver assets and stock.';

    protected function model(): BaseModel
    {
        return model(SupplierModel::class);
    }

    /** Supplier with everything bought there, limited to what the user may see. */
    public function show(int $id)
    {
        $s = $this->must(model(SupplierModel::class)->find($id));
        $f = ['supplier_id' => (string) $id];

        return $this->ok([
            's' => $s, 'counts' => service('inventory')->assetCounts(['supplier_id' => $id]), 'assets' => can('assets.view') ? model(AssetModel::class)->search($f)->findAll(10) : [],
            'purchases' => can('stock.view') ? model(PurchaseModel::class)->search($f)->findAll(10) : [], 'receipts' => can('stock.view') ? model(StockTransactionModel::class)->search($f)->findAll(10) : [],
        ]);
    }

    protected function columns(): array
    {
        return ['name' => ['Name', 'name'], 'contact_person' => ['Contact', null], 'phone' => ['Phone', null], 'email' => ['E-mail', null]];
    }

    protected function fields(?array $row): array
    {
        return [
            'name'            => ['text', 'Name', 'required|max_length[150]|is_unique[suppliers.name,id,{id}]', ['required' => true]],
            'registration_no' => ['text', 'Business registration no.', 'permit_empty|max_length[50]', []],
            'contact_person'  => ['text', 'Contact person', 'permit_empty|max_length[120]', []],
            'phone'           => ['text', 'Phone', 'permit_empty|max_length[30]|regex_match[/^[0-9+()\- ]+$/]', []],
            'email'           => ['email', 'E-mail', 'permit_empty|valid_email|max_length[150]', []],
            'address'         => ['textarea', 'Address', 'permit_empty|max_length[255]', ['col' => 'col-12', 'rows' => 2]],
            'description'     => ['textarea', 'Description', 'permit_empty|max_length[500]', ['col' => 'col-12', 'rows' => 2, 'hint' => 'What this supplier delivers, contract details, remarks.']],
        ];
    }
}
