<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 03: quantity stock in requests, allocations and transfers, the longer approval
 * workflows, and extra purchase, return and history details. Only adds to the tables;
 * existing rows are kept and their statuses are translated to the new names.
 */
class ExtendInventoryWorkflows extends Migration
{
    /** table => [old status => new status] */
    private const STATUSES = [
        'equipment_requests' => ['pending' => 'submitted'],
        'asset_transfers'    => ['pending' => 'requested', 'in_transit' => 'dispatched', 'completed' => 'received'],
    ];

    public function up()
    {
        $this->db->query("ALTER TABLE assets
            ADD invoice_no VARCHAR(80) NULL AFTER purchase_cost,
            ADD warranty_notified_for DATE NULL COMMENT 'Expiry date for which a reminder was sent' AFTER warranty_expiry,
            ADD KEY idx_assets_warranty (warranty_expiry), ADD KEY idx_assets_purchased (purchase_date)");
        $this->db->query('ALTER TABLE suppliers ADD description VARCHAR(500) NULL AFTER registration_no');
        $this->db->query("ALTER TABLE asset_history
            ADD reference_no VARCHAR(30) NULL COMMENT 'Number of the related transaction' AFTER description,
            ADD reference_link VARCHAR(60) NULL COMMENT 'Path of its page' AFTER reference_no,
            ADD KEY idx_ah_created (created_at)");
        $this->db->query('ALTER TABLE deliveries ADD invoice_no VARCHAR(80) NULL AFTER delivery_note_no');

        $this->db->query("ALTER TABLE equipment_requests
            ADD stock_item_id INT UNSIGNED NULL COMMENT 'Quantity item; asset_id is NULL then' AFTER asset_id,
            ADD quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER category_id,
            ADD CONSTRAINT chk_er_quantity CHECK (quantity > 0),
            ADD CONSTRAINT fk_er_stock_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id)");

        $this->db->query("ALTER TABLE asset_transfers
            MODIFY asset_id INT UNSIGNED NULL,
            ADD stock_item_id INT UNSIGNED NULL COMMENT 'Quantity item; asset_id is NULL then' AFTER asset_id,
            ADD quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER stock_item_id,
            ADD reviewed_by INT UNSIGNED NULL AFTER requested_by, ADD reviewed_at DATETIME NULL AFTER reviewed_by,
            ADD dispatched_by INT UNSIGNED NULL AFTER approved_at, ADD dispatched_at DATETIME NULL AFTER dispatched_by,
            ADD dispatch_note VARCHAR(500) NULL AFTER decision_note, ADD receipt_note VARCHAR(500) NULL AFTER dispatch_note,
            ADD KEY idx_at_stock (stock_item_id, status),
            ADD CONSTRAINT chk_at_one_subject CHECK ((asset_id IS NULL) <> (stock_item_id IS NULL)),
            ADD CONSTRAINT chk_at_quantity CHECK (quantity > 0),
            ADD CONSTRAINT fk_at_stock_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
            ADD CONSTRAINT fk_at_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
            ADD CONSTRAINT fk_at_dispatcher FOREIGN KEY (dispatched_by) REFERENCES users(id)");

        $this->db->query("ALTER TABLE stock_transactions
            MODIFY type ENUM('receive','issue','adjust_in','adjust_out','transfer_out','transfer_in') NOT NULL,
            ADD transfer_id INT UNSIGNED NULL AFTER delivery_id,
            ADD invoice_no VARCHAR(80) NULL AFTER reference_no,
            ADD movement_date DATE NULL COMMENT 'Delivery date of a receipt, issue date of an issue' AFTER invoice_no,
            ADD CONSTRAINT fk_st_transfer FOREIGN KEY (transfer_id) REFERENCES asset_transfers(id)");

        $this->db->query("ALTER TABLE asset_allocations
            MODIFY asset_id INT UNSIGNED NULL,
            ADD stock_item_id INT UNSIGNED NULL COMMENT 'Quantity item; asset_id is NULL then' AFTER asset_id,
            ADD quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER stock_item_id,
            ADD stock_transaction_id BIGINT UNSIGNED NULL COMMENT 'Stock issue that belongs to it' AFTER quantity,
            ADD department_id INT UNSIGNED NULL COMMENT 'Set when a department receives it; user_id signs for it' AFTER branch_id,
            MODIFY condition_out VARCHAR(20) NULL,
            MODIFY status ENUM('active','returned','issued') NOT NULL DEFAULT 'active' COMMENT 'issued = consumable stock, nothing to return',
            ADD CONSTRAINT chk_aa_one_subject CHECK ((asset_id IS NULL) <> (stock_item_id IS NULL)),
            ADD CONSTRAINT chk_aa_quantity CHECK (quantity > 0),
            ADD CONSTRAINT fk_aa_stock_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
            ADD CONSTRAINT fk_aa_stock_txn FOREIGN KEY (stock_transaction_id) REFERENCES stock_transactions(id),
            ADD CONSTRAINT fk_aa_department FOREIGN KEY (department_id) REFERENCES departments(id)");

        $this->db->query("ALTER TABLE asset_returns
            ADD return_date DATE NULL COMMENT 'Day the equipment was handed back' AFTER reason,
            ADD damage_description VARCHAR(1000) NULL AFTER resulting_status,
            MODIFY status ENUM('pending','further_inspection','approved','rejected') NOT NULL DEFAULT 'pending'");
        $this->db->query('UPDATE asset_returns SET return_date = DATE(created_at) WHERE return_date IS NULL');

        $this->statuses('equipment_requests', "'submitted','under_review','approved','rejected','issued','cancelled'", 'submitted', self::STATUSES['equipment_requests']);
        $this->statuses('asset_transfers', "'requested','under_review','approved','dispatched','received','rejected','cancelled'", 'requested', self::STATUSES['asset_transfers']);

        // New installations get this category from InitialSeeder.
        if ($this->db->table('categories')->countAllResults()) {
            $now = date('Y-m-d H:i:s');
            $this->db->table('categories')->ignore(true)->insert(['code' => 'PRN', 'name' => 'Printers and Scanners', 'kind' => 'asset', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Changes the allowed statuses without losing the ones already stored. */
    private function statuses(string $table, string $new, string $default, array $map): void
    {
        $old = implode(',', array_map(fn ($s) => $this->db->escape($s), array_keys($map)));
        $this->db->query("ALTER TABLE {$table} MODIFY status ENUM({$new},{$old}) NOT NULL DEFAULT '{$default}'");
        foreach ($map as $from => $to) {
            $this->db->table($table)->where('status', $from)->update(['status' => $to]);
        }
        $this->db->query("ALTER TABLE {$table} MODIFY status ENUM({$new}) NOT NULL DEFAULT '{$default}'");
    }

    public function down()
    {
        // The older tables cannot describe quantity stock. Never throw such records away silently.
        $stock = 0;
        foreach (['asset_allocations', 'asset_transfers', 'equipment_requests'] as $t) {
            $stock += $this->db->table($t)->where('stock_item_id IS NOT NULL')->countAllResults();
        }
        if ($stock && ENVIRONMENT !== 'testing') {
            throw new \RuntimeException("{$stock} records of quantity stock would be lost. Restore a backup from before the migration instead.");
        }
        $this->db->table('asset_allocations')->where('stock_item_id IS NOT NULL')->delete();
        $this->db->table('stock_transactions')->where('transfer_id IS NOT NULL')->delete();
        $this->db->table('asset_transfers')->where('stock_item_id IS NOT NULL')->delete();
        $this->db->table('equipment_requests')->where('stock_item_id IS NOT NULL')->delete();

        $this->db->table('equipment_requests')->where('status', 'under_review')->update(['status' => 'submitted']);
        $this->db->table('asset_transfers')->where('status', 'under_review')->update(['status' => 'requested']);
        $this->db->table('asset_transfers')->where('status', 'approved')->update(['status' => 'dispatched']);
        $this->db->table('asset_returns')->where('status', 'further_inspection')->update(['status' => 'pending']);
        $this->statuses('equipment_requests', "'pending','approved','rejected','issued','cancelled'", 'pending', ['submitted' => 'pending', 'under_review' => 'pending']);
        $this->statuses('asset_transfers', "'pending','in_transit','completed','rejected','cancelled'", 'pending', array_flip(self::STATUSES['asset_transfers']) + ['under_review' => 'pending', 'approved' => 'in_transit']);

        $this->db->query("ALTER TABLE asset_returns DROP return_date, DROP damage_description, MODIFY status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'");
        $this->db->query("ALTER TABLE asset_allocations DROP CHECK chk_aa_one_subject, DROP CHECK chk_aa_quantity, DROP FOREIGN KEY fk_aa_stock_item, DROP FOREIGN KEY fk_aa_stock_txn, DROP FOREIGN KEY fk_aa_department,
            DROP stock_item_id, DROP quantity, DROP stock_transaction_id, DROP department_id, MODIFY condition_out VARCHAR(20) NOT NULL, MODIFY status ENUM('active','returned') NOT NULL DEFAULT 'active'");
        $this->assetRequired('asset_allocations', 'fk_aa_asset');
        $this->db->query("ALTER TABLE stock_transactions DROP FOREIGN KEY fk_st_transfer, DROP transfer_id, DROP invoice_no, DROP movement_date, MODIFY type ENUM('receive','issue','adjust_in','adjust_out') NOT NULL");
        $this->db->query('ALTER TABLE asset_transfers DROP CHECK chk_at_one_subject, DROP CHECK chk_at_quantity, DROP FOREIGN KEY fk_at_stock_item, DROP FOREIGN KEY fk_at_reviewer, DROP FOREIGN KEY fk_at_dispatcher, DROP KEY idx_at_stock,
            DROP stock_item_id, DROP quantity, DROP reviewed_by, DROP reviewed_at, DROP dispatched_by, DROP dispatched_at, DROP dispatch_note, DROP receipt_note');
        $this->assetRequired('asset_transfers', 'fk_at_asset');
        $this->db->query('ALTER TABLE equipment_requests DROP CHECK chk_er_quantity, DROP FOREIGN KEY fk_er_stock_item, DROP stock_item_id, DROP quantity');
        $this->db->query('ALTER TABLE deliveries DROP invoice_no');
        $this->db->query('ALTER TABLE asset_history DROP KEY idx_ah_created, DROP reference_no, DROP reference_link');
        $this->db->query('ALTER TABLE suppliers DROP description');
        $this->db->query('ALTER TABLE assets DROP KEY idx_assets_warranty, DROP KEY idx_assets_purchased, DROP invoice_no, DROP warranty_notified_for');
    }

    /** MySQL refuses NOT NULL on a column while a foreign key uses it. */
    private function assetRequired(string $table, string $key): void
    {
        $this->db->query("ALTER TABLE {$table} DROP FOREIGN KEY {$key}");
        $this->db->query("ALTER TABLE {$table} MODIFY asset_id INT UNSIGNED NOT NULL");
        $this->db->query("ALTER TABLE {$table} ADD CONSTRAINT {$key} FOREIGN KEY (asset_id) REFERENCES assets(id)");
    }
}
