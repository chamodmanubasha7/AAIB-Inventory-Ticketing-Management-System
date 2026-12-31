<?php

namespace Tests\Support;

/** Short cuts to maintenance jobs in a certain state. */
abstract class MaintenanceTestCase extends AppTestCase
{
    protected function tech(): string
    {
        return (string) $this->user('technician')['id'];
    }

    /** A second technician without a login of their own. */
    protected function secondTech(): int
    {
        $u                = $this->user('technician');
        $u['employee_no'] = 'T-' . random_int(200, 99999);
        $u['email']       = bin2hex(random_bytes(4)) . '@aaib.test';
        $u['full_name']   = 'Second Technician';
        unset($u['id']);
        db_connect()->table('users')->insert($u);

        return (int) db_connect()->insertID();
    }

    protected function job(int $asset, array $data = [], string $as = 'admin'): int
    {
        $this->ok($as, 'maintenance', $data + ['asset_id' => $asset, 'maintenance_type' => 'corrective', 'priority' => 'medium', 'problem_description' => 'Does not start', 'technician_id' => $this->tech(), 'scheduled_date' => date('Y-m-d')]);

        return $this->id('maintenance_records', ['asset_id' => $asset]);
    }

    protected function started(int $asset, array $data = []): int
    {
        $m = $this->job($asset, $data);
        $this->ok('technician', "maintenance/{$m}/status", ['status' => 'in_progress']);

        return $m;
    }

    protected function report(array $data = []): array
    {
        return $data + ['work_performed' => 'Replaced the power supply', 'result' => 'repaired', 'condition_after' => 'good'];
    }

    protected function part(int $item, array $data = []): array
    {
        return $data + ['stock_item_id' => $item, 'quantity' => 2, 'unit_cost' => '150', 'used_on' => date('Y-m-d'), 'request_key' => bin2hex(random_bytes(16))];
    }

    protected function expense(array $data = []): array
    {
        return $data + ['category' => 'labour', 'description' => 'Work of one hour', 'quantity' => '1', 'unit_cost' => '500', 'expense_date' => date('Y-m-d')];
    }

    /** Finishes the open inspections; $bad is the outcome of the first question. */
    protected function inspect(int $maintenance, string $bad = 'pass'): int
    {
        $i     = $this->id('maintenance_inspections', ['maintenance_id' => $maintenance]);
        $lines = array_column(db_connect()->table('maintenance_inspection_results')->where('inspection_id', $i)->orderBy('position')->get()->getResultArray(), 'id');
        $this->ok('technician', "PUT maintenance/inspections/{$i}", ['outcome' => [$lines[0] => $bad] + array_fill_keys($lines, 'pass'), 'notes' => [$lines[0] => $bad === 'pass' ? '' : 'Broken part'], 'finish' => '1']);

        return $i;
    }

    protected function counted(string $table, array $where = []): int
    {
        return db_connect()->table($table)->where($where)->countAllResults();
    }
}
