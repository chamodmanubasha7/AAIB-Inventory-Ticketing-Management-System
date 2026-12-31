<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 05: requests, recurring schedules, assignments, work orders, inspections with checklist
 * templates, expenses and verified completion. Existing jobs, schedules, checklists, parts,
 * files and costs are kept; three tables get the name they have in the specification.
 */
class ExtendMaintenance extends Migration
{
    private const PERMISSIONS = [
        'maintenance.request'  => ['Submit maintenance requests', ['super_admin', 'admin', 'inventory_officer', 'branch_manager', 'staff', 'technician']],
        'maintenance.approve'  => ['Review requests, approve work orders and verify completed work', ['super_admin', 'admin', 'branch_manager']],
        'maintenance.parts'    => ['Record spare parts for any maintenance job', ['super_admin', 'admin', 'inventory_officer']],
        'maintenance.costs'    => ['View maintenance costs', ['super_admin', 'admin', 'branch_manager', 'auditor']],
        'maintenance.settings' => ['Manage checklist templates and maintenance settings', ['super_admin', 'admin']],
    ];

    private const ENGINE = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    private const TYPES  = "ENUM('preventive','corrective','emergency','inspection')";

    public function up()
    {
        $this->db->query("CREATE TABLE maintenance_checklist_templates (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL UNIQUE,
            category_id INT UNSIGNED NULL COMMENT 'NULL = for every asset category',
            instructions VARCHAR(1000) NULL,
            is_example TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Delivered example, not an official AAIB standard',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
            CONSTRAINT fk_mct_category FOREIGN KEY (category_id) REFERENCES categories(id),
            CONSTRAINT fk_mct_user FOREIGN KEY (created_by) REFERENCES users(id)
        )" . self::ENGINE);
        $this->db->query("CREATE TABLE maintenance_checklist_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            template_id INT UNSIGNED NOT NULL,
            position SMALLINT UNSIGNED NOT NULL,
            question VARCHAR(255) NOT NULL,
            instructions VARCHAR(500) NULL,
            UNIQUE KEY uq_mci_position (template_id, position),
            CONSTRAINT fk_mci_template FOREIGN KEY (template_id) REFERENCES maintenance_checklist_templates(id)
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE maintenance_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(30) NOT NULL UNIQUE,
            asset_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL COMMENT 'Branch of the asset',
            department_id INT UNSIGNED NULL,
            ticket_id INT UNSIGNED NULL,
            inspection_id INT UNSIGNED NULL COMMENT 'Inspection that found the problem',
            requester_id INT UNSIGNED NOT NULL,
            maintenance_type " . self::TYPES . " NOT NULL DEFAULT 'corrective',
            priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
            problem_description TEXT NOT NULL,
            requested_date DATE NULL COMMENT 'When the requester would like it done',
            status ENUM('submitted','under_review','approved','rejected','scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'submitted',
            reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL, review_note VARCHAR(500) NULL,
            created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_mrq_status (status, created_at), KEY idx_mrq_asset (asset_id, status), KEY idx_mrq_branch (branch_id, status),
            CONSTRAINT fk_mrq_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
            CONSTRAINT fk_mrq_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
            CONSTRAINT fk_mrq_department FOREIGN KEY (department_id) REFERENCES departments(id),
            CONSTRAINT fk_mrq_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_mrq_requester FOREIGN KEY (requester_id) REFERENCES users(id),
            CONSTRAINT fk_mrq_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        )" . self::ENGINE);

        // Jobs: priority, planned times, the full report and its verification
        $this->db->query("ALTER TABLE maintenance_records
            ADD request_id INT UNSIGNED NULL AFTER ticket_id,
            ADD occurrence_date DATE NULL COMMENT 'Due date of the schedule this job was created for' AFTER schedule_id,
            ADD priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium' AFTER maintenance_type,
            ADD start_time TIME NULL AFTER scheduled_date, ADD end_time TIME NULL AFTER start_time,
            ADD expected_completion DATE NULL AFTER end_time,
            ADD condition_before VARCHAR(20) NULL COMMENT 'Condition of the asset when the work started' AFTER completed_at,
            ADD diagnosis TEXT NULL AFTER condition_before,
            ADD labour_details VARCHAR(1000) NULL AFTER work_performed,
            ADD recommendations TEXT NULL AFTER inspection_details,
            ADD submitted_by INT UNSIGNED NULL COMMENT 'Who sent the completion report' AFTER next_service_date,
            ADD submitted_at DATETIME NULL AFTER submitted_by,
            ADD verified_by INT UNSIGNED NULL AFTER submitted_at, ADD verified_at DATETIME NULL AFTER verified_by,
            ADD verification_note VARCHAR(500) NULL COMMENT 'Last decision about the report' AFTER verified_at,
            ADD overdue_notified_at DATETIME NULL AFTER reminded_at,
            MODIFY status ENUM('requested','scheduled','in_progress','pending','on_hold','awaiting_approval','completed','cancelled') NOT NULL DEFAULT 'requested',
            ADD UNIQUE KEY uq_mr_request (request_id), ADD UNIQUE KEY uq_mr_occurrence (schedule_id, occurrence_date), ADD KEY idx_mr_type (maintenance_type, status),
            ADD CONSTRAINT fk_mr_request FOREIGN KEY (request_id) REFERENCES maintenance_requests(id),
            ADD CONSTRAINT fk_mr_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
            ADD CONSTRAINT fk_mr_verifier FOREIGN KEY (verified_by) REFERENCES users(id)");
        $this->db->query('UPDATE maintenance_records m LEFT JOIN maintenance_records later ON later.schedule_id = m.schedule_id AND later.scheduled_date = m.scheduled_date AND later.id > m.id
            SET m.occurrence_date = m.scheduled_date WHERE m.schedule_id IS NOT NULL AND later.id IS NULL');

        // Schedules: a fixed rhythm counted from the start date instead of days since the last job
        $this->db->query("ALTER TABLE maintenance_schedules
            ADD schedule_no VARCHAR(30) NULL AFTER id,
            ADD description TEXT NULL AFTER title,
            ADD priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium' AFTER maintenance_type,
            ADD recurrence ENUM('once','daily','weekly','monthly','quarterly','half_yearly','yearly','custom') NOT NULL DEFAULT 'custom' AFTER priority,
            MODIFY interval_days SMALLINT UNSIGNED NULL COMMENT 'Only for the recurrence custom',
            ADD start_date DATE NULL COMMENT 'First date; all later dates are counted from it' AFTER interval_days,
            ADD end_date DATE NULL AFTER start_date,
            MODIFY next_due_date DATE NULL COMMENT 'NULL when no date is left',
            ADD start_time TIME NULL AFTER next_due_date, ADD end_time TIME NULL AFTER start_time,
            ADD template_id INT UNSIGNED NULL AFTER technician_id,
            ADD status ENUM('active','paused','completed','cancelled') NOT NULL DEFAULT 'active' AFTER instructions,
            ADD CONSTRAINT fk_ms_template FOREIGN KEY (template_id) REFERENCES maintenance_checklist_templates(id)");
        $this->db->query("UPDATE maintenance_schedules SET schedule_no = CONCAT('MSC-', YEAR(COALESCE(created_at, NOW())), '-', LPAD(id, 5, '0')), start_date = next_due_date, status = IF(is_active, 'active', 'paused')");
        // New schedules continue after the numbers that were just given out.
        $this->db->query("INSERT INTO number_sequences (name, last_number) SELECT CONCAT('MSC-', YEAR(COALESCE(created_at, NOW()))), MAX(id) FROM maintenance_schedules GROUP BY 1 ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number))");
        $this->db->query('ALTER TABLE maintenance_schedules MODIFY schedule_no VARCHAR(30) NOT NULL, ADD UNIQUE KEY uq_ms_no (schedule_no), DROP KEY idx_ms_due, DROP is_active, MODIFY start_date DATE NOT NULL, ADD KEY idx_ms_due (status, next_due_date)');

        $this->db->query("CREATE TABLE maintenance_assignments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NOT NULL,
            assigned_by INT UNSIGNED NULL COMMENT 'NULL = by the schedule',
            instructions VARCHAR(1000) NULL,
            expected_completion DATE NULL,
            status ENUM('assigned','accepted','reassigned','completed','cancelled') NOT NULL DEFAULT 'assigned',
            assigned_at DATETIME NOT NULL, accepted_at DATETIME NULL, ended_at DATETIME NULL,
            open_maintenance_id INT UNSIGNED GENERATED ALWAYS AS (IF(ended_at IS NULL, maintenance_id, NULL)) STORED,
            UNIQUE KEY uq_ma_open (open_maintenance_id), KEY idx_ma_tech (technician_id, status),
            CONSTRAINT fk_ma_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_ma_tech FOREIGN KEY (technician_id) REFERENCES users(id),
            CONSTRAINT fk_ma_user FOREIGN KEY (assigned_by) REFERENCES users(id)
        )" . self::ENGINE);
        $this->db->query("INSERT INTO maintenance_assignments (maintenance_id, technician_id, assigned_by, status, assigned_at, accepted_at, ended_at)
            SELECT id, technician_id, requested_by, CASE WHEN status = 'completed' THEN 'completed' WHEN status = 'cancelled' THEN 'cancelled' WHEN started_at IS NOT NULL THEN 'accepted' ELSE 'assigned' END,
                COALESCE(created_at, NOW()), started_at, CASE WHEN status IN ('completed','cancelled') THEN COALESCE(completed_at, updated_at, NOW()) END FROM maintenance_records WHERE technician_id IS NOT NULL");

        $this->db->query("CREATE TABLE maintenance_work_orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            work_order_no VARCHAR(30) NOT NULL UNIQUE,
            maintenance_id INT UNSIGNED NOT NULL UNIQUE,
            instructions TEXT NOT NULL,
            required_parts TEXT NULL,
            status ENUM('created','approved','assigned','in_progress','on_hold','completed','cancelled') NOT NULL DEFAULT 'created',
            approved_by INT UNSIGNED NULL, approved_at DATETIME NULL,
            created_by INT UNSIGNED NOT NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_mwo_status (status),
            CONSTRAINT fk_mwo_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_mwo_approver FOREIGN KEY (approved_by) REFERENCES users(id),
            CONSTRAINT fk_mwo_user FOREIGN KEY (created_by) REFERENCES users(id)
        )" . self::ENGINE);

        $this->db->query("CREATE TABLE maintenance_inspections (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            inspection_no VARCHAR(30) NOT NULL UNIQUE,
            maintenance_id INT UNSIGNED NOT NULL,
            template_id INT UNSIGNED NULL,
            title VARCHAR(150) NOT NULL,
            instructions VARCHAR(1000) NULL,
            outcome ENUM('pass','requires_attention','fail') NULL COMMENT 'Worst result; set on completion',
            notes TEXT NULL,
            inspector_id INT UNSIGNED NULL, completed_at DATETIME NULL,
            follow_up_ticket_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_mi_outcome (outcome, completed_at),
            CONSTRAINT fk_mi_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_mi_template FOREIGN KEY (template_id) REFERENCES maintenance_checklist_templates(id),
            CONSTRAINT fk_mi_inspector FOREIGN KEY (inspector_id) REFERENCES users(id),
            CONSTRAINT fk_mi_ticket FOREIGN KEY (follow_up_ticket_id) REFERENCES tickets(id),
            CONSTRAINT fk_mi_user FOREIGN KEY (created_by) REFERENCES users(id)
        )" . self::ENGINE);
        $this->db->query('ALTER TABLE maintenance_requests ADD CONSTRAINT fk_mrq_inspection FOREIGN KEY (inspection_id) REFERENCES maintenance_inspections(id)');
        $this->moveChecklists();

        $this->db->query('RENAME TABLE maintenance_updates TO maintenance_history, maintenance_files TO maintenance_attachments');
        $this->db->query("ALTER TABLE maintenance_history
            MODIFY maintenance_id INT UNSIGNED NULL,
            ADD request_id INT UNSIGNED NULL AFTER maintenance_id, ADD schedule_id INT UNSIGNED NULL AFTER request_id,
            ADD event VARCHAR(20) NOT NULL DEFAULT 'status' AFTER user_id,
            MODIFY to_status VARCHAR(20) NULL, MODIFY note VARCHAR(1000) NULL,
            ADD details JSON NULL COMMENT 'Earlier version of what was changed' AFTER note,
            ADD KEY idx_mh_created (created_at),
            ADD CONSTRAINT fk_mh_request FOREIGN KEY (request_id) REFERENCES maintenance_requests(id),
            ADD CONSTRAINT fk_mh_schedule FOREIGN KEY (schedule_id) REFERENCES maintenance_schedules(id)");
        $this->db->query("UPDATE maintenance_history SET event = 'note' WHERE from_status = to_status");

        $this->db->query("ALTER TABLE spare_part_usages
            ADD stock_item_id INT UNSIGNED NULL COMMENT 'NULL only for parts recorded before Phase 05 that were bought directly' AFTER maintenance_id,
            ADD description VARCHAR(255) NULL AFTER part_name,
            ADD used_on DATE NULL AFTER unit_cost,
            ADD request_key CHAR(32) NULL COMMENT 'Key of the form, so that sending it twice counts once' AFTER used_on,
            ADD voided_at DATETIME NULL, ADD voided_by INT UNSIGNED NULL, ADD void_reason VARCHAR(255) NULL,
            ADD return_transaction_id BIGINT UNSIGNED NULL COMMENT 'Stock transaction that brought the part back',
            ADD UNIQUE KEY uq_sp_key (request_key), ADD KEY idx_sp_used (used_on),
            ADD CONSTRAINT fk_sp_item FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
            ADD CONSTRAINT fk_sp_voider FOREIGN KEY (voided_by) REFERENCES users(id),
            ADD CONSTRAINT fk_sp_return FOREIGN KEY (return_transaction_id) REFERENCES stock_transactions(id)");
        $this->db->query('UPDATE spare_part_usages p LEFT JOIN stock_transactions t ON t.id = p.stock_transaction_id SET p.stock_item_id = t.stock_item_id, p.used_on = DATE(p.created_at)');
        $this->db->query('ALTER TABLE spare_part_usages MODIFY used_on DATE NOT NULL');

        $this->db->query("CREATE TABLE maintenance_expenses (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            maintenance_id INT UNSIGNED NOT NULL,
            category ENUM('spare_parts','labour','external_service','transport','other') NOT NULL,
            description VARCHAR(255) NOT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
            unit_cost DECIMAL(12,2) NOT NULL,
            total DECIMAL(16,2) GENERATED ALWAYS AS (ROUND(quantity * unit_cost, 2)) STORED,
            expense_date DATE NOT NULL,
            status ENUM('draft','approved','void') NOT NULL DEFAULT 'draft' COMMENT 'Approved together with the completion report',
            void_reason VARCHAR(255) NULL,
            recorded_by INT UNSIGNED NOT NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
            KEY idx_me_date (expense_date, category),
            CONSTRAINT chk_me_amount CHECK (quantity > 0 AND unit_cost >= 0),
            CONSTRAINT fk_me_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
            CONSTRAINT fk_me_user FOREIGN KEY (recorded_by) REFERENCES users(id)
        )" . self::ENGINE);
        foreach (['labour' => 'Labour cost', 'other' => 'Other cost'] as $kind => $text) {
            $this->db->query("INSERT INTO maintenance_expenses (maintenance_id, category, description, quantity, unit_cost, expense_date, status, recorded_by, created_at, updated_at)
                SELECT id, '{$kind}', '{$text} from the completion report', 1, {$kind}_cost, DATE(COALESCE(completed_at, updated_at, created_at)), IF(status = 'completed', 'approved', 'draft'), COALESCE(technician_id, requested_by), completed_at, completed_at FROM maintenance_records WHERE {$kind}_cost > 0");
        }
        $this->db->query('ALTER TABLE maintenance_records DROP labour_cost, DROP other_cost');
        // Work finished before there was a verification counts as verified by nobody in particular.
        $this->db->query("UPDATE maintenance_records SET submitted_by = technician_id, submitted_at = completed_at WHERE status = 'completed'");

        $this->db->query("ALTER TABLE maintenance_attachments MODIFY maintenance_id INT UNSIGNED NULL,
            ADD request_id INT UNSIGNED NULL AFTER maintenance_id, ADD expense_id INT UNSIGNED NULL COMMENT 'Invoice; shown only to people who may see costs' AFTER request_id,
            ADD CONSTRAINT fk_mat_request FOREIGN KEY (request_id) REFERENCES maintenance_requests(id),
            ADD CONSTRAINT fk_mat_expense FOREIGN KEY (expense_id) REFERENCES maintenance_expenses(id)");

        // New installations get permissions and example checklists from InitialSeeder.
        if ($this->db->table('permissions')->countAllResults()) {
            foreach (self::PERMISSIONS as $slug => [$name, $roles]) {
                $this->db->table('permissions')->ignore(true)->insert(['slug' => $slug, 'name' => $name, 'module' => 'Maintenance']);
                $this->grant($slug, $roles);
            }
            $this->grant('reports.maintenance', ['inventory_officer']);
            // Planning is the task of administrators; inventory officers look after the parts.
            $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id WHERE p.slug = 'maintenance.manage' AND r.slug = 'inventory_officer'");
            (new \App\Database\Seeds\InitialSeeder(config('Database'), $this->db))->exampleChecklists();
        }
    }

    /** Lines of schedules become templates, lines of jobs become inspection results. */
    private function moveChecklists(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->query('RENAME TABLE maintenance_checklists TO maintenance_inspection_results');
        $this->db->query("ALTER TABLE maintenance_inspection_results
            ADD inspection_id INT UNSIGNED NULL AFTER id, ADD position SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER inspection_id,
            CHANGE item question VARCHAR(255) NOT NULL, ADD instructions VARCHAR(500) NULL AFTER question,
            ADD outcome ENUM('pass','fail','requires_attention','not_applicable') NULL COMMENT 'NULL = not checked yet' AFTER instructions, ADD note VARCHAR(500) NULL AFTER outcome,
            CHANGE done_by recorded_by INT UNSIGNED NULL, CHANGE done_at recorded_at DATETIME NULL");
        $lines = $this->db->table('maintenance_inspection_results')->orderBy('id')->get()->getResultArray();
        $made  = $count = [];
        foreach ($lines as $l) {
            $key         = $l['schedule_id'] ? 's' . $l['schedule_id'] : 'm' . $l['maintenance_id'];
            $count[$key] = ($count[$key] ?? 0) + 1;
            if ($l['schedule_id']) {
                if (! isset($made[$key])) {
                    $s = $this->db->table('maintenance_schedules')->where('id', $l['schedule_id'])->get()->getRowArray();
                    $this->db->table('maintenance_checklist_templates')->insert(['name' => mb_substr($s['title'], 0, 130) . " ({$s['schedule_no']})", 'created_by' => $s['created_by'], 'created_at' => $now, 'updated_at' => $now]);
                    $made[$key] = $this->db->insertID();
                    $this->db->table('maintenance_schedules')->where('id', $s['id'])->update(['template_id' => $made[$key]]);
                }
                $this->db->table('maintenance_checklist_items')->insert(['template_id' => $made[$key], 'position' => $count[$key], 'question' => $l['question']]);

                continue;
            }
            if (! isset($made[$key])) {
                $m = $this->db->table('maintenance_records')->where('id', $l['maintenance_id'])->get()->getRowArray();
                $n = substr($m['maintenance_no'], 4);
                $done = $m['status'] === 'completed';
                $this->db->table('maintenance_inspections')->insert(['inspection_no' => "INS-M{$n}", 'maintenance_id' => $m['id'], 'title' => 'Checklist', 'outcome' => $done ? 'pass' : null, 'inspector_id' => $done ? $m['technician_id'] : null, 'completed_at' => $done ? $m['completed_at'] : null, 'created_by' => $m['requested_by'], 'created_at' => $m['created_at'], 'updated_at' => $m['updated_at']]);
                $made[$key] = $this->db->insertID();
            }
            $this->db->table('maintenance_inspection_results')->where('id', $l['id'])->update(['inspection_id' => $made[$key], 'position' => $count[$key], 'outcome' => $l['is_done'] ? 'pass' : null]);
        }
        $this->db->table('maintenance_inspection_results')->where('inspection_id', null)->delete(); // lines that are templates now
        $this->db->query('ALTER TABLE maintenance_inspection_results DROP FOREIGN KEY fk_mc_schedule, DROP FOREIGN KEY fk_mc_maintenance, DROP schedule_id, DROP maintenance_id, DROP is_done, MODIFY inspection_id INT UNSIGNED NOT NULL,
            ADD UNIQUE KEY uq_mir_position (inspection_id, position), ADD CONSTRAINT fk_mir_inspection FOREIGN KEY (inspection_id) REFERENCES maintenance_inspections(id)');
    }

    private function grant(string $permission, array $roles): void
    {
        $this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = ? WHERE r.slug IN ?', [$permission, $roles]);
    }

    public function down()
    {
        // The older tables have no place for these records. Never throw them away silently.
        $lost = $this->db->table('maintenance_requests')->countAllResults() + $this->db->table('maintenance_work_orders')->countAllResults()
            + $this->db->table('maintenance_expenses')->whereNotIn('category', ['labour', 'other'])->countAllResults() + $this->db->table('spare_part_usages')->where('voided_at IS NOT NULL')->countAllResults();
        if ($lost && ENVIRONMENT !== 'testing') {
            throw new \RuntimeException("{$lost} maintenance records would be lost. Restore a backup from before the migration instead.");
        }

        $slugs = array_keys(self::PERMISSIONS);
        $this->db->query('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug IN ?', [$slugs]);
        $this->db->table('permissions')->whereIn('slug', $slugs)->delete();
        $this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id WHERE p.slug = 'reports.maintenance' AND r.slug = 'inventory_officer'");
        $this->grant('maintenance.manage', ['inventory_officer']);

        $this->db->query("ALTER TABLE maintenance_records ADD labour_cost DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER inspection_details, ADD other_cost DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER labour_cost");
        $this->db->query("UPDATE maintenance_records m SET m.labour_cost = (SELECT COALESCE(SUM(total),0) FROM maintenance_expenses e WHERE e.maintenance_id = m.id AND e.category = 'labour' AND e.status <> 'void'),
            m.other_cost = (SELECT COALESCE(SUM(total),0) FROM maintenance_expenses e WHERE e.maintenance_id = m.id AND e.category <> 'labour' AND e.status <> 'void')");

        $this->db->query('DELETE FROM maintenance_attachments WHERE maintenance_id IS NULL');
        $this->db->query('ALTER TABLE maintenance_attachments DROP FOREIGN KEY fk_mat_request, DROP FOREIGN KEY fk_mat_expense, DROP request_id, DROP expense_id, MODIFY maintenance_id INT UNSIGNED NOT NULL');
        $this->db->query('DELETE FROM maintenance_history WHERE maintenance_id IS NULL OR to_status IS NULL');
        $this->db->query("UPDATE maintenance_history SET from_status = IF(from_status = 'awaiting_approval', 'in_progress', from_status), to_status = IF(to_status = 'awaiting_approval', 'in_progress', to_status), note = LEFT(note, 500)");
        $this->db->query('ALTER TABLE maintenance_history DROP FOREIGN KEY fk_mu_maintenance, DROP FOREIGN KEY fk_mh_request, DROP FOREIGN KEY fk_mh_schedule, DROP KEY idx_mh_created, DROP request_id, DROP schedule_id, DROP event, DROP details, MODIFY maintenance_id INT UNSIGNED NOT NULL, MODIFY to_status VARCHAR(20) NOT NULL, MODIFY note VARCHAR(500) NULL');
        $this->db->query('ALTER TABLE maintenance_history ADD CONSTRAINT fk_mu_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id)');
        $this->db->query('RENAME TABLE maintenance_history TO maintenance_updates, maintenance_attachments TO maintenance_files');

        $this->db->query('DELETE FROM spare_part_usages WHERE voided_at IS NOT NULL');
        $this->db->query('ALTER TABLE spare_part_usages DROP FOREIGN KEY fk_sp_item, DROP FOREIGN KEY fk_sp_voider, DROP FOREIGN KEY fk_sp_return, DROP KEY uq_sp_key, DROP KEY idx_sp_used, DROP stock_item_id, DROP description, DROP used_on, DROP request_key, DROP voided_at, DROP voided_by, DROP void_reason, DROP return_transaction_id');

        $this->db->query("ALTER TABLE maintenance_inspection_results ADD schedule_id INT UNSIGNED NULL COMMENT 'Template line of a schedule' AFTER id, ADD maintenance_id INT UNSIGNED NULL COMMENT 'Actual line of a maintenance record' AFTER schedule_id, ADD is_done TINYINT(1) NOT NULL DEFAULT 0 AFTER question, MODIFY inspection_id INT UNSIGNED NULL");
        $this->db->query('UPDATE maintenance_inspection_results r JOIN maintenance_inspections i ON i.id = r.inspection_id SET r.maintenance_id = i.maintenance_id, r.is_done = (r.outcome IS NOT NULL)');
        $this->db->query('ALTER TABLE maintenance_inspection_results DROP FOREIGN KEY fk_mir_inspection, DROP KEY uq_mir_position, DROP inspection_id, DROP position, DROP instructions, DROP outcome, DROP note, CHANGE question item VARCHAR(255) NOT NULL, CHANGE recorded_by done_by INT UNSIGNED NULL, CHANGE recorded_at done_at DATETIME NULL');
        $this->db->query('INSERT INTO maintenance_inspection_results (schedule_id, item) SELECT s.id, i.question FROM maintenance_schedules s JOIN maintenance_checklist_items i ON i.template_id = s.template_id ORDER BY s.id, i.position');
        $this->db->query('RENAME TABLE maintenance_inspection_results TO maintenance_checklists');
        $this->db->query('ALTER TABLE maintenance_checklists ADD CONSTRAINT fk_mc_schedule FOREIGN KEY (schedule_id) REFERENCES maintenance_schedules(id), ADD CONSTRAINT fk_mc_maintenance FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id)');

        $this->db->query("ALTER TABLE maintenance_schedules ADD is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER instructions");
        $this->db->query("UPDATE maintenance_schedules SET is_active = (status = 'active' AND next_due_date IS NOT NULL), next_due_date = COALESCE(next_due_date, end_date, start_date),
            interval_days = CASE recurrence WHEN 'daily' THEN 1 WHEN 'weekly' THEN 7 WHEN 'monthly' THEN 30 WHEN 'quarterly' THEN 91 WHEN 'half_yearly' THEN 182 WHEN 'yearly' THEN 365 WHEN 'once' THEN 3650 ELSE interval_days END");
        $this->db->query('ALTER TABLE maintenance_schedules DROP FOREIGN KEY fk_ms_template, DROP KEY uq_ms_no, DROP KEY idx_ms_due, DROP schedule_no, DROP description, DROP priority, DROP recurrence, DROP start_date, DROP end_date, DROP start_time, DROP end_time, DROP template_id, DROP status, MODIFY interval_days SMALLINT UNSIGNED NOT NULL, MODIFY next_due_date DATE NOT NULL, ADD KEY idx_ms_due (is_active, next_due_date)');

        $this->db->query('ALTER TABLE maintenance_requests DROP FOREIGN KEY fk_mrq_inspection');
        foreach (['maintenance_expenses', 'maintenance_work_orders', 'maintenance_assignments', 'maintenance_inspections', 'maintenance_checklist_items', 'maintenance_checklist_templates'] as $t) {
            $this->forge->dropTable($t, true);
        }
        $this->db->query("UPDATE maintenance_records SET status = 'in_progress' WHERE status = 'awaiting_approval'");
        // The foreign key needs an index of its own again
        $index = $this->db->query("SHOW INDEX FROM maintenance_records WHERE Key_name = 'fk_mr_schedule'")->getNumRows() ? '' : 'ADD KEY fk_mr_schedule (schedule_id), ';
        $this->db->query("ALTER TABLE maintenance_records DROP FOREIGN KEY fk_mr_request, DROP FOREIGN KEY fk_mr_submitter, DROP FOREIGN KEY fk_mr_verifier,
            {$index}DROP KEY uq_mr_request, DROP KEY uq_mr_occurrence, DROP KEY idx_mr_type,
            DROP request_id, DROP occurrence_date, DROP priority, DROP start_time, DROP end_time, DROP expected_completion, DROP condition_before, DROP diagnosis, DROP labour_details, DROP recommendations,
            DROP submitted_by, DROP submitted_at, DROP verified_by, DROP verified_at, DROP verification_note, DROP overdue_notified_at,
            MODIFY status ENUM('requested','scheduled','in_progress','pending','on_hold','completed','cancelled') NOT NULL DEFAULT 'requested'");
        $this->forge->dropTable('maintenance_requests', true);
        $this->db->query("DELETE FROM number_sequences WHERE name LIKE 'MSC-%' OR name LIKE 'MRQ-%' OR name LIKE 'WO-%' OR name LIKE 'INS-%'");
    }
}
