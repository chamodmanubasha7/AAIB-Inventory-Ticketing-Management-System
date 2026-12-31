<?php

namespace App\Services;

/** Written orders for a job. Asset, technician and dates come from the job, so they can never differ. */
class WorkOrderService extends BaseService
{
    public function canCreate(array $m): bool
    {
        return service('maintenance')->canPlan($m) && ! $m['started_at'];
    }

    public function canEdit(array $order, array $m): bool
    {
        return service('maintenance')->canPlan($m) && ! in_array($order['status'], ['completed', 'cancelled'], true);
    }

    public function canApprove(array $order, array $m): bool
    {
        return $order['status'] === 'created' && ! $order['approved_at'] && service('maintenance')->isApprover($m);
    }

    /** @param array $data instructions, required_parts */
    public function create(int $maintenanceId, array $data): int
    {
        return $this->transaction(function () use ($maintenanceId, $data) {
            $m = $this->lock('maintenance_records', $maintenanceId, 'Maintenance');
            if (! $this->canCreate($m)) {
                $this->fail('A work order can be written until the work starts.');
            }
            if ($this->db->table('maintenance_work_orders')->where('maintenance_id', $maintenanceId)->countAllResults()) {
                $this->fail('This maintenance already has a work order.');
            }
            $no = $this->nextNumber('WO');
            $id = $this->insert('maintenance_work_orders', $data + ['work_order_no' => $no, 'maintenance_id' => $maintenanceId, 'created_by' => $this->userId(), 'created_at' => $this->now(), 'updated_at' => $this->now()]);
            service('maintenance')->track(['maintenance_id' => $maintenanceId], $m['status'], $m['status'], "{$no} written", 'work_order');
            service('audit')->log('work_order_created', 'maintenance', $id, $no, null, $data);
            service('notifier')->send(service('notifier')->holders('maintenance.approve', (int) $m['branch_id']), 'work_order_approval', 'Work order awaiting approval', "{$no} for {$m['maintenance_no']}", 'maintenance/work-orders/' . $id);

            return $id;
        });
    }

    public function edit(int $id, array $data): void
    {
        $this->transaction(function () use ($id, $data) {
            $o = $this->lock('maintenance_work_orders', $id, 'Work order');
            $m = $this->lock('maintenance_records', (int) $o['maintenance_id'], 'Maintenance');
            if (! $this->canEdit($o, $m)) {
                $this->fail('This work order can no longer be changed.');
            }
            $this->update('maintenance_work_orders', $id, $data + ['updated_at' => $this->now()]);
            service('maintenance')->track(['maintenance_id' => $m['id']], $m['status'], $m['status'], "{$o['work_order_no']} changed", 'work_order', array_intersect_key($o, $data));
            service('audit')->log('work_order_updated', 'maintenance', $id, $o['work_order_no'], $o, $data);
            service('notifier')->send([$m['technician_id']], 'work_order_changed', 'Work order changed', "{$o['work_order_no']}: read the instructions again.", 'maintenance/work-orders/' . $id);
        });
    }

    public function approve(int $id): void
    {
        $this->transaction(function () use ($id) {
            $o = $this->lock('maintenance_work_orders', $id, 'Work order');
            $m = $this->lock('maintenance_records', (int) $o['maintenance_id'], 'Maintenance');
            if (! $this->canApprove($o, $m)) {
                $this->fail('You cannot approve this work order.');
            }
            $this->update('maintenance_work_orders', $id, ['approved_by' => $this->userId(), 'approved_at' => $this->now(), 'status' => 'approved', 'updated_at' => $this->now()]);
            service('maintenance')->track(['maintenance_id' => $m['id']], $m['status'], $m['status'], "{$o['work_order_no']} approved", 'work_order');
            service('audit')->log('work_order_approved', 'maintenance', $id, $o['work_order_no']);
            service('notifier')->send([$o['created_by'], $m['technician_id']], 'work_order_approved', 'Work order approved', "{$o['work_order_no']} for {$m['maintenance_no']}", 'maintenance/work-orders/' . $id);
            service('maintenance')->refresh((int) $m['id']);
        });
    }
}
