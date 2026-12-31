<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Organisation, identity, access control, settings, audit and notifications. */
class CreateFoundationTables extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE roles (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(80) NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Built-in role, cannot be deleted',
            is_privileged TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Only holders of users.manage_admins may assign it',
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE permissions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            module VARCHAR(50) NOT NULL,
            KEY idx_permissions_module (module)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE role_permissions (
            role_id INT UNSIGNED NOT NULL,
            permission_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (role_id, permission_id),
            CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE branches (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(10) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL UNIQUE,
            address VARCHAR(255) NULL, phone VARCHAR(30) NULL, email VARCHAR(150) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE departments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(10) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE locations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            branch_id INT UNSIGNED NOT NULL,
            name VARCHAR(120) NOT NULL,
            description VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            UNIQUE KEY uq_location (branch_id, name),
            CONSTRAINT fk_location_branch FOREIGN KEY (branch_id) REFERENCES branches(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            employee_no VARCHAR(30) NOT NULL UNIQUE,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            phone VARCHAR(30) NULL,
            password_hash VARCHAR(255) NOT NULL,
            role_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            department_id INT UNSIGNED NULL,
            job_position VARCHAR(120) NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            profile_image VARCHAR(100) NULL,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            last_login_at DATETIME NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_users_name (full_name), KEY idx_users_status (status),
            CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
            CONSTRAINT fk_users_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE password_resets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE system_settings (
            setting_key VARCHAR(60) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NULL,
            CONSTRAINT fk_setting_user FOREIGN KEY (updated_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE number_sequences (
            name VARCHAR(40) PRIMARY KEY,
            last_number INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Gap-safe counters for reference numbers'");

        $this->db->query("CREATE TABLE notifications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(150) NOT NULL,
            message VARCHAR(500) NOT NULL,
            link VARCHAR(200) NULL COMMENT 'Path relative to the application root',
            email_status ENUM('none','queued','sent','failed') NOT NULL DEFAULT 'none',
            read_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            KEY idx_notif_user (user_id, read_at, id),
            KEY idx_notif_email (email_status),
            CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE audit_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            action VARCHAR(60) NOT NULL,
            module VARCHAR(50) NOT NULL,
            record_id BIGINT UNSIGNED NULL,
            description VARCHAR(255) NULL,
            old_values JSON NULL,
            new_values JSON NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_audit_created (created_at), KEY idx_audit_module (module, record_id), KEY idx_audit_action (action),
            CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        foreach (['audit_logs', 'notifications', 'number_sequences', 'system_settings', 'password_resets', 'users', 'locations', 'departments', 'branches', 'role_permissions', 'permissions', 'roles'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
