<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Individually tracked assets and quantity-based stock. */
class CreateInventoryTables extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(10) NOT NULL UNIQUE COMMENT 'Used as the prefix of generated asset IDs',
            name VARCHAR(120) NOT NULL UNIQUE,
            kind ENUM('asset','consumable','both') NOT NULL DEFAULT 'asset',
            description VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE suppliers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL UNIQUE,
            contact_person VARCHAR(120) NULL, phone VARCHAR(30) NULL, email VARCHAR(150) NULL,
            address VARCHAR(255) NULL, registration_no VARCHAR(50) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE assets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            asset_code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            description TEXT NULL,
            serial_number VARCHAR(100) NULL UNIQUE,
            model VARCHAR(120) NULL, manufacturer VARCHAR(120) NULL,
            purchase_date DATE NULL, purchase_cost DECIMAL(14,2) NULL,
            supplier_id INT UNSIGNED NULL,
            warranty_start DATE NULL, warranty_expiry DATE NULL,
            branch_id INT UNSIGNED NOT NULL,
            department_id INT UNSIGNED NULL,
            location_id INT UNSIGNED NULL,
            asset_condition ENUM('excellent','good','fair','damaged','unserviceable') NOT NULL DEFAULT 'good',
            status ENUM('available','allocated','under_maintenance','damaged','lost','disposed') NOT NULL DEFAULT 'available',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            disposed_at DATE NULL, disposal_reason VARCHAR(500) NULL,
            next_service_date DATE NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_assets_name (name), KEY idx_assets_status (status, is_active), KEY idx_assets_branch_status (branch_id, status),
            CONSTRAINT fk_assets_category FOREIGN KEY (category_id) REFERENCES categories(id),
            CONSTRAINT fk_assets_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
            CONSTRAINT fk_assets_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_assets_department FOREIGN KEY (department_id) REFERENCES departments(id),
            CONSTRAINT fk_assets_location FOREIGN KEY (location_id) REFERENCES locations(id),
            CONSTRAINT fk_assets_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE asset_files (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            asset_id INT UNSIGNED NOT NULL,
            kind ENUM('image','document') NOT NULL,
            original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(100) NOT NULL UNIQUE,
            mime_type VARCHAR(120) NOT NULL, size_bytes INT UNSIGNED NOT NULL,
            uploaded_by INT UNSIGNED NULL, created_at DATETIME NOT NULL,
            CONSTRAINT fk_af_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_af_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE asset_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            asset_id INT UNSIGNED NOT NULL,
            event VARCHAR(50) NOT NULL,
            description VARCHAR(500) NOT NULL,
            user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            KEY idx_ah_asset (asset_id, id),
            CONSTRAINT fk_ah_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_ah_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE stock_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            item_code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL UNIQUE,
            category_id INT UNSIGNED NOT NULL,
            unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
            supplier_id INT UNSIGNED NULL COMMENT 'Preferred supplier',
            description VARCHAR(500) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            CONSTRAINT fk_si_category FOREIGN KEY (category_id) REFERENCES categories(id),
            CONSTRAINT fk_si_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE stock_levels (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            stock_item_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            quantity INT NOT NULL DEFAULT 0,
            min_quantity INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_level (stock_item_id, branch_id),
            CONSTRAINT chk_level_not_negative CHECK (quantity >= 0),
            CONSTRAINT fk_sl_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
            CONSTRAINT fk_sl_branch FOREIGN KEY (branch_id) REFERENCES branches(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE purchases (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            purchase_no VARCHAR(30) NOT NULL UNIQUE,
            supplier_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL COMMENT 'Receiving branch',
            order_date DATE NOT NULL,
            reference_no VARCHAR(80) NULL,
            notes VARCHAR(500) NULL,
            status ENUM('ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'ordered',
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_purchases_status (status),
            CONSTRAINT fk_p_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
            CONSTRAINT fk_p_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_p_user FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE purchase_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            purchase_id INT UNSIGNED NOT NULL,
            stock_item_id INT UNSIGNED NOT NULL,
            quantity INT UNSIGNED NOT NULL,
            received_quantity INT UNSIGNED NOT NULL DEFAULT 0,
            unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            UNIQUE KEY uq_purchase_item (purchase_id, stock_item_id),
            CONSTRAINT chk_received CHECK (received_quantity <= quantity),
            CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id),
            CONSTRAINT fk_pi_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE deliveries (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            delivery_no VARCHAR(30) NOT NULL UNIQUE,
            purchase_id INT UNSIGNED NOT NULL,
            delivery_note_no VARCHAR(80) NULL COMMENT 'Reference printed on the supplier document',
            delivered_on DATE NOT NULL,
            notes VARCHAR(500) NULL,
            received_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            CONSTRAINT fk_d_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id),
            CONSTRAINT fk_d_user FOREIGN KEY (received_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE stock_transactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            transaction_no VARCHAR(30) NOT NULL UNIQUE,
            stock_item_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            type ENUM('receive','issue','adjust_in','adjust_out') NOT NULL,
            quantity INT UNSIGNED NOT NULL,
            previous_quantity INT UNSIGNED NULL COMMENT 'Set when the transaction is posted',
            updated_quantity INT UNSIGNED NULL,
            unit_cost DECIMAL(12,2) NULL,
            supplier_id INT UNSIGNED NULL,
            delivery_id INT UNSIGNED NULL,
            issued_to INT UNSIGNED NULL, department_id INT UNSIGNED NULL,
            reference_no VARCHAR(80) NULL,
            reason VARCHAR(500) NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            created_by INT UNSIGNED NOT NULL,
            reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL, review_note VARCHAR(500) NULL,
            transaction_date DATETIME NOT NULL,
            KEY idx_st_item (stock_item_id, branch_id, id), KEY idx_st_date (transaction_date), KEY idx_st_type (type, status),
            CONSTRAINT chk_st_qty CHECK (quantity > 0),
            CONSTRAINT fk_st_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
            CONSTRAINT fk_st_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_st_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
            CONSTRAINT fk_st_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(id),
            CONSTRAINT fk_st_issued FOREIGN KEY (issued_to) REFERENCES users(id),
            CONSTRAINT fk_st_department FOREIGN KEY (department_id) REFERENCES departments(id),
            CONSTRAINT fk_st_creator FOREIGN KEY (created_by) REFERENCES users(id),
            CONSTRAINT fk_st_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        foreach (['stock_transactions', 'deliveries', 'purchase_items', 'purchases', 'stock_levels', 'stock_items', 'asset_history', 'asset_files', 'assets', 'suppliers', 'categories'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
