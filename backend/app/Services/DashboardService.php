<?php

namespace App\Services;

use App\Models\EquipmentRequestModel;
use App\Models\MaintenanceModel;
use App\Models\StockItemModel;
use App\Models\StockTransactionModel;
use App\Models\TicketModel;
use CodeIgniter\Database\BaseBuilder;

/**
 * Figures of the central dashboard that no module dashboard has. Every number is counted from the
 * tables and limited to the branches the user may see.
 */
class DashboardService extends BaseService
{
    private function scoped(BaseBuilder $b, string $column): BaseBuilder
    {
        $scope = service('auth')->branchScope();

        return $scope === null ? $b : $b->where($column, $scope);
    }

    private function one(BaseBuilder $b, string $select): array
    {
        return array_map('intval', $b->select($select, false)->get()->getRowArray());
    }

    public function organisation(): array
    {
        return $this->one($this->scoped($this->db->table('users'), 'branch_id'), "COUNT(*) users, COALESCE(SUM(status='active'),0) active")
            + ['branches' => $this->db->table('branches')->where('is_active', 1)->countAllResults(), 'departments' => $this->db->table('departments')->where('is_active', 1)->countAllResults()];
    }

    public function assets(): array
    {
        return $this->one($this->scoped($this->db->table('assets'), 'branch_id')->where('is_active', 1)->where('status !=', 'disposed'),
            "COUNT(*) total, COALESCE(SUM(status='available'),0) available, COALESCE(SUM(status='allocated'),0) allocated, COALESCE(SUM(status='under_maintenance'),0) under_maintenance, COALESCE(SUM(status='damaged'),0) damaged, COALESCE(SUM(status='lost'),0) lost");
    }

    public function pendingRequests(): int
    {
        return $this->scoped($this->db->table('equipment_requests'), 'branch_id')->whereIn('status', config('Aaib')->requestUndecided)->countAllResults();
    }

    public function pendingReturns(): int
    {
        return $this->scoped($this->db->table('asset_returns r')->join('asset_allocations al', 'al.id = r.allocation_id'), 'al.branch_id')->whereIn('r.status', config('Aaib')->returnOpen)->countAllResults();
    }

    /** Work in the hands of the signed-in technician. */
    public function technician(): array
    {
        $open = "'" . implode("','", config('Aaib')->ticketOpen) . "'";
        $t    = $this->one($this->db->table('tickets')->where('technician_id', $this->userId()), "COALESCE(SUM(status IN ({$open})),0) assigned, COALESCE(SUM(priority='critical' AND status IN ({$open})),0) critical, COALESCE(SUM(status='in_progress'),0) in_progress");
        $m    = $this->one($this->db->table('maintenance_records')->where('technician_id', $this->userId()), "COALESCE(SUM(status IN ('requested','pending','on_hold','awaiting_approval')),0) m_pending, COALESCE(SUM(status='scheduled'),0) m_upcoming, COALESCE(SUM(status='in_progress'),0) m_progress, COALESCE(SUM(status='completed'),0) m_completed");

        // Results of the last 30 days
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));
        $done  = $this->db->table('tickets')->where('technician_id', $this->userId())->where('resolved_at >=', $since)->select('COUNT(*) n, AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) / 60 h', false)->get()->getRowArray();

        return $t + $m + ['resolved' => (int) $done['n'], 'hours' => $done['h'] === null ? null : round((float) $done['h'], 1),
            'm_overdue' => $this->db->table('maintenance_records')->where('technician_id', $this->userId())->where(MaintenanceModel::late(), null, false)->countAllResults()];
    }

    public function mine(): array
    {
        $id   = $this->userId();
        $open = config('Aaib')->ticketOpen;

        return [
            'allocated' => $this->db->table('asset_allocations')->where(['user_id' => $id, 'status' => 'active'])->countAllResults(),
            'requests'  => $this->db->table('equipment_requests')->where('user_id', $id)->whereIn('status', config('Aaib')->requestOpen)->countAllResults(),
            'tickets'   => $this->db->table('tickets')->where('requester_id', $id)->whereIn('status', $open)->countAllResults(),
            'resolved'  => $this->db->table('tickets')->where(['requester_id' => $id, 'status' => 'resolved'])->countAllResults(),
        ];
    }

    public function assetStatusChart(): array
    {
        $a = $this->assets();
        unset($a['total']);

        return ['labels' => array_map('label', array_keys($a)), 'series' => ['Assets' => array_values($a)]];
    }

    public function openByCategoryChart(): array
    {
        $rows = $this->scoped($this->db->table('tickets t')->join('ticket_categories c', 'c.id = t.category_id'), 't.branch_id')->select('c.name, COUNT(*) n', false)
            ->whereIn('t.status', config('Aaib')->ticketOpen)->groupBy('c.id, c.name')->orderBy('n', 'DESC')->limit(8)->get()->getResultArray();

        return ['labels' => array_column($rows, 'name'), 'series' => ['Open tickets' => array_map('intval', array_column($rows, 'n'))]];
    }

    public function recentTickets(array $filters = []): array
    {
        return model(TicketModel::class)->search($filters)->findAll(6);
    }

    /** Jobs that are planned next; with $own only those of the signed-in technician */
    public function upcomingMaintenance(bool $own = false): array
    {
        $q = model(MaintenanceModel::class)->detailed()->visible()->whereIn('maintenance_records.status', config('Aaib')->maintenanceOpen);
        if ($own) {
            $q->where('maintenance_records.technician_id', $this->userId());
        }

        return $q->orderBy('maintenance_records.scheduled_date IS NULL, maintenance_records.scheduled_date', '', false)->findAll(6);
    }

    /** What the signed-in user did, without the visits themselves */
    public function myActivity(): array
    {
        return $this->db->table('audit_logs')->select('action, description, created_at')->where('user_id', $this->userId())->whereNotIn('module', ['auth'])->orderBy('id', 'DESC')->limit(6)->get()->getResultArray();
    }

    public function openRequests(): array
    {
        return model(EquipmentRequestModel::class)->search(['status' => 'open'])->findAll(6);
    }

    public function myRequests(): array
    {
        return model(EquipmentRequestModel::class)->search(['mine' => '1'])->findAll(5);
    }

    public function lowStock(): array
    {
        return model(StockItemModel::class)->low(6);
    }

    public function recentTransactions(): array
    {
        return model(StockTransactionModel::class)->search([])->findAll(6);
    }

    /** Damaged or lost assets, and on request also warranties that end within 60 days. */
    public function attention(bool $warranties): array
    {
        $b = $this->scoped($this->db->table('assets'), 'branch_id')->select('id, asset_code, name, status, asset_condition, warranty_expiry')->where('is_active', 1)->where('status !=', 'disposed')
            ->groupStart()->whereIn('status', ['damaged', 'lost']);
        if ($warranties) {
            $b->orGroupStart()->where('warranty_expiry >=', date('Y-m-d'))->where('warranty_expiry <=', date('Y-m-d', strtotime('+60 days')))->groupEnd();
        }
        $b->groupEnd();

        return $b->orderBy('updated_at', 'DESC')->limit(6)->get()->getResultArray();
    }
}
