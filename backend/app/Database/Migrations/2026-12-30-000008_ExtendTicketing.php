<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 04: response and resolution targets, a configurable workflow, feedback with history,
 * replies, assignment details. Existing tickets, assignments, comments and ratings are kept.
 */
class ExtendTicketing extends Migration
{
    private const CATEGORY_NAMES = [
        'Computer Hardware'    => 'Computer Hardware Issues',
        'Network and Internet' => 'Network and Internet Issues',
        'Printer and Scanner'  => 'Printer and Scanner Issues',
        'Office Equipment'     => 'Office Equipment Issues',
    ];

    private const PRIORITIES = [
        'low'      => 'Minor issue without significant disruption of the work.',
        'medium'   => 'Normal operational issue that needs attention.',
        'high'     => 'Significant disruption that needs prompt action.',
        'critical' => 'Serious operational issue that needs urgent attention.',
    ];

    /** from, to, manager, technician, requester, reason required */
    private const TRANSITIONS = [
        ['submitted', 'under_review', 1, 0, 0, 0], ['submitted', 'rejected', 1, 0, 0, 1],
        ['under_review', 'pending', 1, 0, 0, 1], ['under_review', 'rejected', 1, 0, 0, 1],
        ['assigned', 'in_progress', 0, 1, 0, 0], ['assigned', 'pending', 1, 1, 0, 1], ['assigned', 'rejected', 1, 0, 0, 1],
        ['in_progress', 'pending', 1, 1, 0, 1], ['in_progress', 'resolved', 1, 1, 0, 1],
        ['pending', 'under_review', 1, 0, 0, 0], ['pending', 'in_progress', 0, 1, 0, 0], ['pending', 'rejected', 1, 0, 0, 1],
        ['resolved', 'closed', 1, 0, 1, 0], ['resolved', 'reopened', 1, 0, 1, 1],
        ['closed', 'reopened', 1, 0, 1, 1], ['rejected', 'reopened', 1, 0, 1, 1],
        ['reopened', 'under_review', 1, 0, 0, 0], ['reopened', 'in_progress', 0, 1, 0, 0], ['reopened', 'rejected', 1, 0, 0, 1],
    ];

    private const PERMISSIONS = [
        'tickets.inventory' => ['View tickets that are linked to equipment', ['super_admin', 'inventory_officer']],
        'tickets.policies'  => ['Configure response targets and the ticket workflow', ['super_admin', 'admin']],
    ];

    public function up()
    {
        $now = date('Y-m-d H:i:s');

        $this->db->query("CREATE TABLE ticket_sla_policies (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            priority ENUM('low','medium','high','critical') NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            response_hours DECIMAL(6,1) NULL COMMENT 'NULL = no target',
            resolution_hours DECIMAL(6,1) NULL COMMENT 'NULL = no target',
            updated_by INT UNSIGNED NULL, updated_at DATETIME NULL,
            CONSTRAINT chk_tsp_hours CHECK ((response_hours IS NULL OR response_hours > 0) AND (resolution_hours IS NULL OR resolution_hours > 0)),
            CONSTRAINT fk_tsp_user FOREIGN KEY (updated_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // The due hours that were in the general settings become the resolution targets.
        $old = array_column($this->db->table('system_settings')->like('setting_key', 'ticket_due_', 'after')->get()->getResultArray(), 'setting_value', 'setting_key');
        foreach (self::PRIORITIES as $priority => $description) {
            $hours = (int) ($old['ticket_due_' . $priority] ?? 0);
            $this->db->table('ticket_sla_policies')->insert(['priority' => $priority, 'description' => $description, 'resolution_hours' => $hours ?: null, 'updated_at' => $now]);
        }
        $this->db->table('system_settings')->like('setting_key', 'ticket_due_', 'after')->delete();

        $this->db->query("CREATE TABLE ticket_status_transitions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            from_status VARCHAR(20) NOT NULL, to_status VARCHAR(20) NOT NULL,
            by_manager TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'People with the permission tickets.assign',
            by_technician TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The assigned technician',
            by_requester TINYINT(1) NOT NULL DEFAULT 0,
            note_required TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_by INT UNSIGNED NULL, updated_at DATETIME NULL,
            UNIQUE KEY uq_tst_step (from_status, to_status),
            CONSTRAINT fk_tst_user FOREIGN KEY (updated_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach (self::TRANSITIONS as [$from, $to, $manager, $technician, $requester, $note]) {
            $this->db->table('ticket_status_transitions')->insert(['from_status' => $from, 'to_status' => $to, 'by_manager' => $manager, 'by_technician' => $technician, 'by_requester' => $requester, 'note_required' => $note, 'updated_at' => $now]);
        }

        $this->db->query("CREATE TABLE ticket_feedback (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NULL,
            rating TINYINT UNSIGNED NOT NULL,
            scale TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT 'Highest rating when it was given',
            comment VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            withdrawn_at DATETIME NULL, withdrawn_by INT UNSIGNED NULL, withdraw_reason VARCHAR(255) NULL,
            active_ticket_id INT UNSIGNED GENERATED ALWAYS AS (IF(withdrawn_at IS NULL, ticket_id, NULL)) STORED,
            UNIQUE KEY uq_tf_active (active_ticket_id), KEY idx_tf_ticket (ticket_id), KEY idx_tf_created (created_at),
            CONSTRAINT chk_tf_rating CHECK (rating BETWEEN 1 AND scale),
            CONSTRAINT fk_tf_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_tf_user FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT fk_tf_tech FOREIGN KEY (technician_id) REFERENCES users(id),
            CONSTRAINT fk_tf_withdrawer FOREIGN KEY (withdrawn_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query('INSERT INTO ticket_feedback (ticket_id, user_id, technician_id, rating, scale, comment, created_at)
            SELECT id, requester_id, technician_id, rating, 5, feedback, COALESCE(feedback_at, updated_at) FROM tickets WHERE rating IS NOT NULL');

        $this->db->query("ALTER TABLE tickets
            DROP CHECK chk_t_rating, DROP rating, DROP feedback, DROP feedback_at,
            ADD waiting_for VARCHAR(20) NULL COMMENT 'Only while pending' AFTER status,
            ADD first_response_at DATETIME NULL AFTER technician_id,
            ADD response_due_at DATETIME NULL COMMENT 'Target of the policy' AFTER first_response_at,
            ADD resolution_due_at DATETIME NULL COMMENT 'Target of the policy' AFTER response_due_at,
            MODIFY due_at DATETIME NULL COMMENT 'Date agreed for this ticket; follows the target unless someone sets it',
            ADD response_notified_for DATETIME NULL COMMENT 'Targets for which a warning was sent' AFTER closed_at,
            ADD due_notified_for DATETIME NULL AFTER response_notified_for,
            ADD overdue_notified_for DATETIME NULL AFTER due_notified_for,
            ADD KEY idx_t_due (due_at), ADD KEY idx_t_updated (updated_at)");
        $this->db->query('UPDATE tickets SET resolution_due_at = due_at');

        $this->db->query("ALTER TABLE ticket_assignments
            ADD due_at DATETIME NULL AFTER note,
            ADD status ENUM('assigned','accepted','reassigned','completed','cancelled') NOT NULL DEFAULT 'assigned' AFTER due_at");
        $this->db->query("UPDATE ticket_assignments a JOIN tickets t ON t.id = a.ticket_id JOIN (SELECT ticket_id, MAX(id) id FROM ticket_assignments GROUP BY ticket_id) l ON l.ticket_id = a.ticket_id SET
            a.status = CASE WHEN a.id < l.id THEN 'reassigned' WHEN t.status = 'rejected' THEN 'cancelled' WHEN a.ended_at IS NOT NULL OR t.status IN ('resolved','closed') THEN 'completed' WHEN a.accepted_at IS NOT NULL THEN 'accepted' ELSE 'assigned' END,
            a.ended_at = CASE WHEN a.ended_at IS NULL AND t.status IN ('resolved','closed','rejected') THEN COALESCE(t.resolved_at, t.updated_at) ELSE a.ended_at END");

        $this->db->query('ALTER TABLE ticket_comments ADD parent_id INT UNSIGNED NULL AFTER ticket_id, ADD CONSTRAINT fk_tc_parent FOREIGN KEY (parent_id) REFERENCES ticket_comments(id)');
        $this->db->query("ALTER TABLE ticket_history ADD event VARCHAR(20) NOT NULL DEFAULT 'status' AFTER user_id, ADD KEY idx_th_created (created_at)");
        $this->db->query("UPDATE ticket_history SET event = 'priority' WHERE from_status = to_status");

        // First answer = first step or visible comment by somebody else than the requester
        $step  = "(SELECT MIN(h.created_at) FROM ticket_history h WHERE h.ticket_id = t.id AND h.user_id <> t.requester_id AND h.event = 'status')";
        $reply = '(SELECT MIN(c.created_at) FROM ticket_comments c WHERE c.ticket_id = t.id AND c.user_id <> t.requester_id AND c.is_internal = 0)';
        $this->db->query("UPDATE tickets t SET t.first_response_at = LEAST(COALESCE({$step}, {$reply}), COALESCE({$reply}, {$step}))");

        foreach (self::CATEGORY_NAMES as $from => $to) {
            $this->db->query('UPDATE IGNORE ticket_categories SET name = ? WHERE name = ?', [$to, $from]);
        }

        // New installations get permissions from InitialSeeder.
        if ($this->db->table('permissions')->countAllResults()) {
            foreach (self::PERMISSIONS as $slug => [$name, $roles]) {
                $this->db->table('permissions')->ignore(true)->insert(['slug' => $slug, 'name' => $name, 'module' => 'Tickets']);
                $this->grant($slug, $roles);
            }
            $this->grant('tickets.assign', ['branch_manager']);
        }
    }

    private function grant(string $permission, array $roles): void
    {
        $this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = ? WHERE r.slug IN ?', [$permission, $roles]);
    }

    public function down()
    {
        // The older tables cannot hold withdrawn feedback. Never throw it away silently.
        $lost = $this->db->table('ticket_feedback')->where('withdrawn_at IS NOT NULL')->countAllResults();
        if ($lost && ENVIRONMENT !== 'testing') {
            throw new \RuntimeException("{$lost} earlier feedback records would be lost. Restore a backup from before the migration instead.");
        }

        $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug IN ('tickets.inventory','tickets.policies')");
        $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id WHERE p.slug = 'tickets.assign' AND r.slug = 'branch_manager'");
        $this->db->table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->delete();
        foreach (self::CATEGORY_NAMES as $from => $to) {
            $this->db->query('UPDATE IGNORE ticket_categories SET name = ? WHERE name = ?', [$from, $to]);
        }

        $this->db->query('ALTER TABLE ticket_history DROP KEY idx_th_created, DROP event');
        $this->db->query('ALTER TABLE ticket_comments DROP FOREIGN KEY fk_tc_parent, DROP parent_id');
        $this->db->query('ALTER TABLE ticket_assignments DROP due_at, DROP status');
        $this->db->query('ALTER TABLE tickets DROP KEY idx_t_due, DROP KEY idx_t_updated, DROP waiting_for, DROP first_response_at, DROP response_due_at, DROP resolution_due_at, DROP response_notified_for, DROP due_notified_for, DROP overdue_notified_for,
            ADD rating TINYINT UNSIGNED NULL AFTER closed_at, ADD feedback VARCHAR(500) NULL AFTER rating, ADD feedback_at DATETIME NULL AFTER feedback, ADD CONSTRAINT chk_t_rating CHECK (rating IS NULL OR rating BETWEEN 1 AND 5)');
        $this->db->query('UPDATE tickets t JOIN ticket_feedback f ON f.active_ticket_id = t.id SET t.rating = GREATEST(1, ROUND(f.rating / f.scale * 5)), t.feedback = f.comment, t.feedback_at = f.created_at');

        foreach ($this->db->table('ticket_sla_policies')->get()->getResultArray() as $p) {
            $this->db->table('system_settings')->replace(['setting_key' => 'ticket_due_' . $p['priority'], 'setting_value' => $p['resolution_hours'] === null ? '' : (string) (int) ceil((float) $p['resolution_hours']), 'updated_at' => date('Y-m-d H:i:s')]);
        }
        foreach (['ticket_feedback', 'ticket_status_transitions', 'ticket_sla_policies'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
