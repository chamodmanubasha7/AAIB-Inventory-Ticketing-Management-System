<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 06: notification centre, e-mail delivery with retries, scheduled jobs, export history and
 * the record type of audit entries. The tables notifications and audit_logs are extended, never
 * rebuilt; existing audit entries are not touched and keep an empty record type.
 */
class ExtendNotifications extends Migration
{
    private const ENGINE = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    public function up()
    {
        $this->db->query("ALTER TABLE notifications
            ADD category ENUM('inventory','tickets','maintenance','account','system') NOT NULL DEFAULT 'system' AFTER type,
            ADD event_key VARCHAR(120) NULL COMMENT 'Names the event, so that a job that runs twice notifies once' AFTER link,
            ADD archived_at DATETIME NULL AFTER read_at,
            ADD email_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER email_status,
            ADD email_next_at DATETIME NULL COMMENT 'Next attempt after a failure' AFTER email_attempts,
            ADD UNIQUE KEY uq_notif_event (user_id, event_key), ADD KEY idx_notif_list (user_id, archived_at, id), ADD KEY idx_notif_created (created_at),
            DROP KEY idx_notif_email, ADD KEY idx_notif_email (email_status, email_next_at)");
        $this->db->query("UPDATE notifications SET category = CASE WHEN type LIKE 'ticket%' THEN 'tickets' WHEN type LIKE 'maintenance%' OR type LIKE 'work_order%' THEN 'maintenance' ELSE 'inventory' END");

        $this->db->query("CREATE TABLE notification_preferences (
            user_id INT UNSIGNED NOT NULL,
            category ENUM('inventory','tickets','maintenance','account','system') NOT NULL,
            email TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'No row means yes',
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, category),
            CONSTRAINT fk_np_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE notification_templates (
            slug VARCHAR(50) NOT NULL PRIMARY KEY COMMENT 'Without a row the text delivered with the application is used',
            subject VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL,
            CONSTRAINT fk_nt_user FOREIGN KEY (updated_by) REFERENCES users(id)
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE notification_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            notification_id BIGINT UNSIGNED NULL COMMENT 'NULL for messages without an entry in the application, e.g. a password reset',
            user_id INT UNSIGNED NULL,
            recipient VARCHAR(150) NOT NULL,
            template VARCHAR(50) NOT NULL,
            subject VARCHAR(200) NOT NULL,
            status ENUM('sent','failed') NOT NULL,
            error VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_nl_created (created_at), KEY idx_nl_status (status, created_at),
            CONSTRAINT fk_nl_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE SET NULL,
            CONSTRAINT fk_nl_user FOREIGN KEY (user_id) REFERENCES users(id)
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE scheduled_notification_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            job VARCHAR(40) NOT NULL,
            source ENUM('scheduler','manual') NOT NULL DEFAULT 'scheduler',
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            status ENUM('running','completed','failed') NOT NULL DEFAULT 'running',
            items INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'What the job created or sent',
            runs INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Runs in a row without work share one line',
            message VARCHAR(500) NULL,
            KEY idx_snl_job (job, id), KEY idx_snl_started (started_at)
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE report_export_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            report_key VARCHAR(60) NOT NULL,
            title VARCHAR(150) NOT NULL,
            format ENUM('pdf','excel','csv','print') NOT NULL,
            criteria VARCHAR(500) NOT NULL,
            row_count INT UNSIGNED NOT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_rel_created (created_at), KEY idx_rel_report (report_key, created_at),
            CONSTRAINT fk_rel_user FOREIGN KEY (user_id) REFERENCES users(id)
        )" . self::ENGINE);

        $this->db->query("ALTER TABLE audit_logs ADD record_type VARCHAR(40) NULL COMMENT 'Kind of record; empty for entries from before Phase 06' AFTER module,
            ADD KEY idx_audit_record (record_type, record_id), ADD KEY idx_audit_user (user_id, created_at)");
        $this->db->query("ALTER TABLE stock_levels ADD low_notified_at DATETIME NULL COMMENT 'Warned since the stock fell to its minimum'");
        $this->db->query('ALTER TABLE asset_returns ADD KEY idx_ar_date (return_date)');

        // New installations get the permission from InitialSeeder.
        if ($this->db->table('permissions')->countAllResults()) {
            $this->db->table('permissions')->ignore(true)->insert(['slug' => 'announcements.send', 'name' => 'Send announcements to employees', 'module' => 'System']);
            $this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'announcements.send' WHERE r.slug IN ('super_admin','admin')");
        }
    }

    public function down()
    {
        $lost = $this->db->table('report_export_logs')->countAllResults() + $this->db->table('notification_templates')->countAllResults();
        if ($lost && ENVIRONMENT !== 'testing') {
            throw new \RuntimeException("{$lost} export records and changed templates would be lost. Restore a backup from before the migration instead.");
        }
        $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'announcements.send'");
        $this->db->table('permissions')->where('slug', 'announcements.send')->delete();
        $this->db->query('ALTER TABLE asset_returns DROP KEY idx_ar_date');
        $this->db->query('ALTER TABLE stock_levels DROP low_notified_at');
        // The foreign key needs an index. MySQL may have replaced its own by the one that goes now.
        $own = $this->db->query("SHOW INDEX FROM audit_logs WHERE Key_name = 'fk_audit_user'")->getNumRows() ? '' : 'ADD KEY fk_audit_user (user_id), ';
        $this->db->query('ALTER TABLE audit_logs ' . $own . 'DROP KEY idx_audit_user, DROP KEY idx_audit_record, DROP record_type');
        foreach (['report_export_logs', 'scheduled_notification_logs', 'notification_logs', 'notification_templates', 'notification_preferences'] as $t) {
            $this->forge->dropTable($t, true);
        }
        $this->db->query('ALTER TABLE notifications DROP KEY uq_notif_event, DROP KEY idx_notif_list, DROP KEY idx_notif_created, DROP KEY idx_notif_email, ADD KEY idx_notif_email (email_status),
            DROP category, DROP event_key, DROP archived_at, DROP email_attempts, DROP email_next_at');
    }
}
