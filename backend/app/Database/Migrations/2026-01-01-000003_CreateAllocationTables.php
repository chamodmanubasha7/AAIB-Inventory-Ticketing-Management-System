<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Request -> allocation -> return, and transfers between branches. */
class CreateAllocationTables extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE equipment_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(30) NOT NULL UNIQUE,
            user_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            asset_id INT UNSIGNED NULL COMMENT 'Specific asset, or NULL when any asset of the category will do',
            category_id INT UNSIGNED NOT NULL,
            purpose VARCHAR(500) NOT NULL,
            needed_from DATE NOT NULL, expected_return DATE NULL,
            status ENUM('pending','approved','rejected','issued','cancelled') NOT NULL DEFAULT 'pending',
            reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL, review_note VARCHAR(500) NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_er_status (status, branch_id), KEY idx_er_user (user_id, status),
            CONSTRAINT fk_er_user FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT fk_er_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_er_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_er_category FOREIGN KEY (category_id) REFERENCES categories(id),
            CONSTRAINT fk_er_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // active_asset_id is only filled while the allocation is open, so the
        // unique key makes a double allocation impossible at database level.
        $this->db->query("CREATE TABLE asset_allocations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            allocation_no VARCHAR(30) NOT NULL UNIQUE,
            asset_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            request_id INT UNSIGNED NULL UNIQUE,
            issued_by INT UNSIGNED NOT NULL,
            issued_at DATETIME NOT NULL,
            expected_return DATE NULL,
            condition_out VARCHAR(20) NOT NULL,
            notes VARCHAR(500) NULL,
            status ENUM('active','returned') NOT NULL DEFAULT 'active',
            returned_at DATETIME NULL,
            active_asset_id INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'active', asset_id, NULL)) VIRTUAL,
            UNIQUE KEY uq_one_active_allocation (active_asset_id),
            KEY idx_aa_user (user_id, status), KEY idx_aa_issued (issued_at),
            CONSTRAINT fk_aa_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_aa_user FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT fk_aa_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_aa_request FOREIGN KEY (request_id) REFERENCES equipment_requests(id),
            CONSTRAINT fk_aa_issuer FOREIGN KEY (issued_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE asset_returns (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            return_no VARCHAR(30) NOT NULL UNIQUE,
            allocation_id INT UNSIGNED NOT NULL,
            requested_by INT UNSIGNED NOT NULL,
            reason VARCHAR(500) NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            inspected_by INT UNSIGNED NULL, inspected_at DATETIME NULL,
            condition_in VARCHAR(20) NULL, resulting_status VARCHAR(30) NULL,
            inspection_notes VARCHAR(500) NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_ar_status (status),
            CONSTRAINT fk_ar_allocation FOREIGN KEY (allocation_id) REFERENCES asset_allocations(id),
            CONSTRAINT fk_ar_user FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_ar_inspector FOREIGN KEY (inspected_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE asset_transfers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            transfer_no VARCHAR(30) NOT NULL UNIQUE,
            asset_id INT UNSIGNED NOT NULL,
            from_branch_id INT UNSIGNED NOT NULL,
            to_branch_id INT UNSIGNED NOT NULL,
            to_department_id INT UNSIGNED NULL,
            reason VARCHAR(500) NOT NULL,
            status ENUM('pending','in_transit','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
            requested_by INT UNSIGNED NOT NULL,
            approved_by INT UNSIGNED NULL, approved_at DATETIME NULL,
            received_by INT UNSIGNED NULL, received_at DATETIME NULL,
            decision_note VARCHAR(500) NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_at_status (status), KEY idx_at_asset (asset_id, status),
            CONSTRAINT fk_at_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_at_from FOREIGN KEY (from_branch_id) REFERENCES branches(id),
            CONSTRAINT fk_at_to FOREIGN KEY (to_branch_id) REFERENCES branches(id),
            CONSTRAINT fk_at_dept FOREIGN KEY (to_department_id) REFERENCES departments(id),
            CONSTRAINT fk_at_requester FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_at_approver FOREIGN KEY (approved_by) REFERENCES users(id),
            CONSTRAINT fk_at_receiver FOREIGN KEY (received_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        foreach (['asset_transfers', 'asset_returns', 'asset_allocations', 'equipment_requests'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
