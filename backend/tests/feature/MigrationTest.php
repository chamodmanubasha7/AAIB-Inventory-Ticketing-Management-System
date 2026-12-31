<?php

use App\Database\Migrations\ExtendInventoryWorkflows;
use App\Database\Migrations\ExtendMaintenance;
use App\Database\Migrations\ExtendNotifications;
use App\Database\Migrations\ExtendTicketing;
use App\Database\Migrations\IntegrateBranches;
use Tests\Support\AppTestCase;

/** Records made before Phase 03 to 06 keep their meaning when the tables are extended. */
final class MigrationTest extends AppTestCase
{
    /** Migrations build on each other, so the latest ones are taken back first and applied again at the end. */
    private function latest(): object
    {
        require_once APPPATH . 'Database/Migrations/2026-12-30-000009_ExtendMaintenance.php';
        require_once APPPATH . 'Database/Migrations/2026-12-30-000010_ExtendNotifications.php';
        require_once APPPATH . 'Database/Migrations/2026-12-30-000011_IntegrateBranches.php';

        return new class () {
            public function down(): void
            {
                (new IntegrateBranches())->down();
                (new ExtendNotifications())->down();
                (new ExtendMaintenance())->down();
            }

            public function up(): void
            {
                (new ExtendMaintenance())->up();
                (new ExtendNotifications())->up();
                (new IntegrateBranches())->up();
            }
        };
    }

    public function testOlderNotificationsSurviveTheUpgrade(): void
    {
        $db = db_connect();
        require_once APPPATH . 'Database/Migrations/2026-12-30-000010_ExtendNotifications.php';
        $m = new ExtendNotifications();
        $m->down();
        $db->resetDataCache();
        $this->assertFalse($db->tableExists('notification_logs'));
        $base = ['user_id' => $this->user('admin')['id'], 'title' => 'Old', 'message' => 'x', 'email_status' => 'none', 'created_at' => date('Y-m-d H:i:s')];
        foreach (['ticket_created' => 'tickets', 'maintenance_assigned' => 'maintenance', 'low_stock' => 'inventory'] as $type => $category) {
            $db->table('notifications')->insert(['type' => $type] + $base);
        }
        $db->table('audit_logs')->insert(['user_id' => $base['user_id'], 'module' => 'assets', 'action' => 'asset_created', 'record_id' => 7, 'created_at' => $base['created_at']]);
        $entry = $db->insertID();
        $m->up();
        $db->resetDataCache();
        foreach (['ticket_created' => 'tickets', 'maintenance_assigned' => 'maintenance', 'low_stock' => 'inventory'] as $type => $category) {
            $this->assertSame(1, $db->table('notifications')->where(['type' => $type, 'title' => 'Old', 'category' => $category, 'event_key' => null, 'archived_at' => null])->countAllResults());
        }
        $this->assertNull($this->row('audit_logs', $entry)['record_type'], 'Old audit entries are not rewritten');
        $this->assertStringContainsString('Old', $this->text('admin', 'notifications'));
        $this->assertStatusCode(200, 'auditor', 'GET', 'audit-logs');
        $this->assertStatusCode(200, 'admin', 'GET', 'announcements');
    }

    public function testOlderRecordsSurviveTheUpgrade(): void
    {
        $asset = $this->makeAsset('TB1');
        $form  = ['category_id' => $this->id('categories', ['code' => 'COM']), 'needed_from' => date('Y-m-d')];
        $this->ok('staff', 'equipment-requests', ['purpose' => 'Old open request'] + $form);
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        $moving = $this->makeAsset('HO');
        $this->ok('inventory_officer', 'transfers', ['asset_id' => $moving, 'to_branch_id' => $this->branch('TB1'), 'reason' => 'Old transfer']);
        $request  = $this->id('equipment_requests', ['purpose' => 'Old open request']);
        $transfer = $this->id('asset_transfers', ['asset_id' => $moving]);

        require_once APPPATH . 'Database/Migrations/2026-12-30-000007_ExtendInventoryWorkflows.php';
        $db        = db_connect();
        $this->latest()->down();
        $migration = new ExtendInventoryWorkflows();
        $states    = fn () => [$this->row('equipment_requests', $request)['status'], $this->row('asset_transfers', $transfer)['status']];
        $migration->down();
        $db->resetDataCache();
        $this->assertFalse($db->fieldExists('stock_item_id', 'asset_transfers'));
        $this->assertSame(['pending', 'pending'], $states(), 'The tables look like before Phase 03');

        foreach (['in_transit' => 'dispatched', 'completed' => 'received', 'pending' => 'requested'] as $old => $new) {
            $db->table('asset_transfers')->where('id', $transfer)->update(['status' => $old]);
            $migration->up();
            $this->assertSame(['submitted', $new], $states());
            $this->assertSame('active', $db->table('asset_allocations')->where('asset_id', $asset)->get()->getRow()->status);
            $this->assertSame(2, $db->table('assets')->countAllResults());
            if ($old !== 'pending') {
                $migration->down();
            }
        }
        $this->latest()->up();
        $db->resetDataCache();
        $this->ok('inventory_officer', "transfers/{$transfer}/review");
    }

    public function testOlderTicketsSurviveTheUpgrade(): void
    {
        $tech = $this->user('technician')['id'];
        $done = $this->makeTicket(['priority' => 'high']);
        $this->ok('admin', "tickets/{$done}/assign", ['technician_id' => $tech]);
        $this->ok('technician', "tickets/{$done}/status", ['status' => 'in_progress']);
        $this->ok('technician', "tickets/{$done}/comments", ['body' => 'Looking at it']);
        $this->ok('technician', "tickets/{$done}/status", ['status' => 'resolved', 'note' => 'Fixed']);
        $this->ok('staff', "tickets/{$done}/feedback", ['rating' => 4, 'feedback' => 'Good work']);
        $open = $this->makeTicket();
        $this->ok('admin', "tickets/{$open}/assign", ['technician_id' => $tech]);
        $fresh = $this->makeTicket();
        $db    = db_connect();
        $this->latest()->down();
        $db->resetDataCache();
        $db->table('ticket_sla_policies')->where('priority', 'high')->update(['resolution_hours' => 24]);
        $count = fn () => array_map(static fn ($t) => $db->table($t)->countAllResults(), ['tickets', 'ticket_assignments', 'ticket_comments', 'ticket_history', 'users', 'role_permissions', 'permissions', 'ticket_categories']);
        $state = $count();
        $first = $this->row('tickets', $done)['first_response_at'];

        require_once APPPATH . 'Database/Migrations/2026-12-30-000008_ExtendTicketing.php';
        $migration = new ExtendTicketing();
        $migration->down();
        $db->resetDataCache();
        $old = $this->row('tickets', $done);
        $this->assertSame(['4', 'Good work'], [(string) $old['rating'], $old['feedback']]);
        $this->assertSame('24', $db->table('system_settings')->where('setting_key', 'ticket_due_high')->get()->getRow()->setting_value);
        $this->assertSame(1, $db->table('ticket_categories')->where('name', 'Computer Hardware')->countAllResults());

        $migration->up();
        $db->resetDataCache();
        $this->assertSame($state, $count(), 'Nothing is lost or doubled');
        $feedback = $db->table('ticket_feedback')->get()->getResultArray();
        $this->assertCount(1, $feedback);
        $this->assertSame(['4', '5', 'Good work', (string) $tech], [(string) $feedback[0]['rating'], (string) $feedback[0]['scale'], $feedback[0]['comment'], (string) $feedback[0]['technician_id']]);
        $this->assertSame('24.0', $db->table('ticket_sla_policies')->where('priority', 'high')->get()->getRow()->resolution_hours);
        $this->assertSame(0, $db->table('system_settings')->like('setting_key', 'ticket_due_', 'after')->countAllResults());
        $this->assertSame($first, $this->row('tickets', $done)['first_response_at']);
        $this->assertNull($this->row('tickets', $fresh)['first_response_at']);
        $this->assertSame(['completed', 'assigned'], array_column($db->table('ticket_assignments')->orderBy('id')->get()->getResultArray(), 'status'));
        // Before Phase 04 an assignment stayed open after the ticket was solved.
        $migration->down();
        $db->table('ticket_assignments')->update(['ended_at' => null], '1=1');
        $migration->up();
        $db->resetDataCache();
        $rows = $db->table('ticket_assignments')->orderBy('id')->get()->getResultArray();
        $this->assertSame(['completed', 'assigned'], array_column($rows, 'status'));
        $this->assertSame([$this->row('tickets', $done)['resolved_at'], null], array_column($rows, 'ended_at'));
        $this->latest()->up();
        $db->resetDataCache();
        $this->ok('technician', "tickets/{$open}/accept");
        $this->ok('staff', "tickets/{$done}/status", ['status' => 'closed']);
    }

    public function testOlderMaintenanceSurvivesTheUpgrade(): void
    {
        $db    = db_connect();
        $asset = $this->makeAsset('TB1');
        $tech  = $this->user('technician')['id'];
        $admin = $this->user('admin')['id'];
        $now   = date('Y-m-d H:i:s');
        $m9    = $this->latest();
        $m9->down();
        $db->resetDataCache();
        $this->assertTrue($db->tableExists('maintenance_checklists'));
        $db->table('maintenance_schedules')->insert(['asset_id' => $asset, 'title' => 'Old service', 'maintenance_type' => 'preventive', 'interval_days' => 90, 'next_due_date' => '2027-02-01', 'technician_id' => $tech, 'is_active' => 1, 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $schedule = $db->insertID();
        $db->table('maintenance_checklists')->insertBatch([['schedule_id' => $schedule, 'item' => 'Oil'], ['schedule_id' => $schedule, 'item' => 'Filter']]);
        $db->table('maintenance_records')->insert(['maintenance_no' => 'MNT-2026-90001', 'asset_id' => $asset, 'branch_id' => $this->branch('TB1'), 'schedule_id' => $schedule, 'maintenance_type' => 'preventive', 'problem_description' => 'Old job', 'status' => 'completed', 'technician_id' => $tech, 'scheduled_date' => '2026-11-01', 'requested_by' => $admin, 'started_at' => $now, 'completed_at' => $now, 'work_performed' => 'Oil changed', 'result' => 'serviced', 'condition_after' => 'good', 'labour_cost' => '1500.00', 'other_cost' => '250.50', 'created_at' => $now, 'updated_at' => $now]);
        $job = $db->insertID();
        $db->table('maintenance_checklists')->insert(['maintenance_id' => $job, 'item' => 'Oil', 'is_done' => 1, 'done_by' => $tech, 'done_at' => $now]);
        $db->table('maintenance_updates')->insert(['maintenance_id' => $job, 'user_id' => $tech, 'from_status' => 'in_progress', 'to_status' => 'completed', 'note' => 'Old note', 'created_at' => $now]);
        $db->table('spare_part_usages')->insert(['maintenance_id' => $job, 'part_name' => 'Old filter', 'quantity' => 2, 'unit_cost' => '100.00', 'recorded_by' => $tech, 'created_at' => $now]);

        foreach ([1, 2] as $round) {
            $m9->up();
            $db->resetDataCache();
            $s = $this->row('maintenance_schedules', $schedule);
            $this->assertSame(['active', 'custom', '90', '2027-02-01'], [$s['status'], $s['recurrence'], (string) $s['interval_days'], $s['next_due_date']]);
            $this->assertSame(['Oil', 'Filter'], array_column($db->table('maintenance_checklist_items')->where('template_id', $s['template_id'])->orderBy('position')->get()->getResultArray(), 'question'));
            $result = $db->table('maintenance_inspection_results r')->select('r.*')->join('maintenance_inspections i', 'i.id = r.inspection_id')->where('i.maintenance_id', $job)->get()->getResultArray();
            $this->assertSame([['Oil', 'pass']], array_map(static fn ($r) => [$r['question'], $r['outcome']], $result));
            $this->assertSame('Old note', $db->table('maintenance_history')->where('maintenance_id', $job)->get()->getRow()->note);
            $html = $this->text('admin', "maintenance/{$job}");
            $this->assertEquals(1950.5, $this->answer('data.m.total_cost'), 'Labour, other cost and parts still add up');
            $this->assertStringContainsString('Old filter', $html);
            $this->assertStringContainsString('Oil changed', $this->text('admin', "maintenance/history?asset_id={$asset}"));
            if ($round === 1) {
                $m9->down();
                $db->resetDataCache();
                $old = $this->row('maintenance_records', $job);
                $this->assertSame(['1500.00', '250.50'], [$old['labour_cost'], $old['other_cost']]);
            }
        }
    }
}
