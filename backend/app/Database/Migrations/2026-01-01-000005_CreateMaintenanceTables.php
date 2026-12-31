<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMaintenanceTables extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE maintenance_schedules (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            asset_id INT UNSIGNED NOT NULL,
            title VARCHAR(150) NOT NULL,
            maintenance_type ENUM('preventive','inspection') NOT NULL DEFAULT 'preventive',
            interval_days SMALLINT UNSIGNED NOT NULL,
            next_due_date DATE NOT NULL,
            technician_id INT UNSIGNED NULL,
            instructions VARCHAR(1000) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_ms_due (is_active, next_due_date),
            CONSTRAINT fk_ms_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_ms_tech FOREIGN KEY (technician_id) REFERENCES users(id),
            CONSTRAINT fk_ms_user FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE maintenance_records (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_no VARCHAR(30) NOT NULL UNIQUE,
            asset_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            ticket_id INT UNSIGNED NULL,
            schedule_id INT UNSIGNED NULL,
            maintenance_type ENUM('preventive','corrective','emergency','inspection') NOT NULL,
            problem_description TEXT NOT NULL,
            technician_id INT UNSIGNED NULL,
            scheduled_date DATE NULL, started_at DATETIME NULL, completed_at DATETIME NULL,
            work_performed TEXT NULL, inspection_details TEXT NULL,
            labour_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            other_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            result ENUM('repaired','serviced','no_fault_found','not_repairable') NULL,
            condition_after VARCHAR(20) NULL,
            next_service_date DATE NULL,
            status ENUM('requested','scheduled','in_progress','pending','on_hold','completed','cancelled') NOT NULL DEFAULT 'requested',
            reminded_at DATETIME NULL,
            requested_by INT UNSIGNED NOT NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_mr_status (status, scheduled_date), KEY idx_mr_asset (asset_id, status), KEY idx_mr_tech (technician_id, status), KEY idx_mr_completed (completed_at),
            CONSTRAINT fk_mr_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_mr_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_mr_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_mr_schedule FOREIGN KEY (schedule_id) REFERENCES maintenance_schedules(id),
            CONSTRAINT fk_mr_tech FOREIGN KEY (technician_id) REFERENCES users(id),
            CONSTRAINT fk_mr_requester FOREIGN KEY (requested_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE maintenance_checklists (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT UNSIGNED NULL COMMENT 'Template line of a schedule',
            maintenance_id INT UNSIGNED NULL COMMENT 'Actual line of a maintenance record',
            item VARCHAR(255) NOT NULL,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            done_by INT UNSIGNED NULL, done_at DATETIME NULL,
            CONSTRAINT fk_mc_schedule FOREIGN KEY (schedule_id) REFERENCES maintenance_schedules(id),
            CONSTRAINT fk_mc_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_mc_user FOREIGN KEY (done_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE maintenance_updates (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            from_status VARCHAR(20) NULL, to_status VARCHAR(20) NOT NULL,
            note VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            CONSTRAINT fk_mu_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_mu_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE spare_part_usages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_id INT UNSIGNED NOT NULL,
            stock_transaction_id BIGINT UNSIGNED NULL COMMENT 'Set when the part was drawn from stock',
            part_name VARCHAR(150) NOT NULL,
            quantity INT UNSIGNED NOT NULL,
            unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
            recorded_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            CONSTRAINT fk_sp_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_sp_txn FOREIGN KEY (stock_transaction_id) REFERENCES stock_transactions(id),
            CONSTRAINT fk_sp_user FOREIGN KEY (recorded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE maintenance_files (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_id INT UNSIGNED NOT NULL,
            kind ENUM('image','document') NOT NULL,
            original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(100) NOT NULL UNIQUE,
            mime_type VARCHAR(120) NOT NULL, size_bytes INT UNSIGNED NOT NULL,
            uploaded_by INT UNSIGNED NULL, created_at DATETIME NOT NULL,
            CONSTRAINT fk_mf_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_mf_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        foreach (['maintenance_files', 'spare_part_usages', 'maintenance_updates', 'maintenance_checklists', 'maintenance_records', 'maintenance_schedules'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
