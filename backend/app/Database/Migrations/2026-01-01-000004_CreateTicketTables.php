<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTicketTables extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE ticket_categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE tickets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL UNIQUE,
            requester_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            department_id INT UNSIGNED NULL,
            asset_id INT UNSIGNED NULL,
            category_id INT UNSIGNED NOT NULL,
            subject VARCHAR(200) NOT NULL,
            description TEXT NOT NULL,
            priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
            status ENUM('submitted','under_review','assigned','in_progress','pending','resolved','closed','rejected','reopened') NOT NULL DEFAULT 'submitted',
            technician_id INT UNSIGNED NULL COMMENT 'Current assignee; history is in ticket_assignments',
            due_at DATETIME NULL,
            resolution TEXT NULL, resolved_at DATETIME NULL, closed_at DATETIME NULL,
            rating TINYINT UNSIGNED NULL, feedback VARCHAR(500) NULL, feedback_at DATETIME NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_t_status (status, priority), KEY idx_t_tech (technician_id, status), KEY idx_t_requester (requester_id), KEY idx_t_created (created_at),
            CONSTRAINT chk_t_rating CHECK (rating IS NULL OR rating BETWEEN 1 AND 5),
            CONSTRAINT fk_t_requester FOREIGN KEY (requester_id) REFERENCES users(id),
            CONSTRAINT fk_t_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_t_department FOREIGN KEY (department_id) REFERENCES departments(id),
            CONSTRAINT fk_t_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_t_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id),
            CONSTRAINT fk_t_technician FOREIGN KEY (technician_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE ticket_assignments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NOT NULL,
            assigned_by INT UNSIGNED NOT NULL,
            note VARCHAR(500) NULL,
            assigned_at DATETIME NOT NULL, accepted_at DATETIME NULL, ended_at DATETIME NULL,
            KEY idx_ta_ticket (ticket_id, id),
            CONSTRAINT fk_ta_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_ta_tech FOREIGN KEY (technician_id) REFERENCES users(id),
            CONSTRAINT fk_ta_by FOREIGN KEY (assigned_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE ticket_comments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Hidden from the requester',
            created_at DATETIME NOT NULL,
            KEY idx_tc_ticket (ticket_id, id),
            CONSTRAINT fk_tc_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_tc_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE ticket_attachments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            comment_id INT UNSIGNED NULL,
            kind ENUM('image','document') NOT NULL,
            original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(100) NOT NULL UNIQUE,
            mime_type VARCHAR(120) NOT NULL, size_bytes INT UNSIGNED NOT NULL,
            uploaded_by INT UNSIGNED NULL, created_at DATETIME NOT NULL,
            CONSTRAINT fk_tat_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_tat_comment FOREIGN KEY (comment_id) REFERENCES ticket_comments(id),
            CONSTRAINT fk_tat_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE ticket_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            from_status VARCHAR(20) NULL, to_status VARCHAR(20) NOT NULL,
            note VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_th_ticket (ticket_id, id),
            CONSTRAINT fk_th_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_th_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        foreach (['ticket_history', 'ticket_attachments', 'ticket_comments', 'ticket_assignments', 'tickets', 'ticket_categories'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
