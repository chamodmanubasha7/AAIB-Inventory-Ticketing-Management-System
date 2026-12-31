<?php

namespace App\Services;

class AuditService extends BaseService
{
    private const HIDDEN = ['updated_at', 'created_at'];
    /** Fields with such a name are never written to the log, whatever the caller passes. */
    private const SECRET = '/password|token|secret|smtp/i';

    /** Start of an action => kind of record, where the module alone does not tell */
    private const TYPES = [
        'maintenance_request_' => 'maintenance_request', 'work_order_' => 'work_order', 'schedule_' => 'maintenance_schedule', 'checklist_' => 'checklist', 'inspection_' => 'inspection',
        'stock_item_' => 'stock_item', 'stock_minimum_' => 'stock_item', 'purchase_' => 'purchase', 'delivery_' => 'purchase', 'sla_policy_' => 'sla_policy', 'workflow_' => 'ticket_workflow',
    ];
    private const MODULES = [
        'auth' => 'user', 'users' => 'user', 'roles' => 'role', 'branches' => 'branch', 'departments' => 'department', 'locations' => 'location', 'categories' => 'category', 'suppliers' => 'supplier', 'ticket-categories' => 'ticket_category',
        'assets' => 'asset', 'stock' => 'stock_transaction', 'requests' => 'equipment_request', 'allocations' => 'allocation', 'returns' => 'return', 'transfers' => 'transfer', 'tickets' => 'ticket', 'maintenance' => 'maintenance',
        'reports' => 'report', 'settings' => 'setting', 'notifications' => 'notification',
    ];
    /** Page of a record */
    private const PAGES = [
        'user' => 'users/', 'role' => 'roles/edit/', 'branch' => 'branches/edit/', 'department' => 'departments/edit/', 'location' => 'locations/edit/', 'category' => 'categories/', 'supplier' => 'suppliers/', 'ticket_category' => 'ticket-categories/edit/',
        'asset' => 'assets/', 'stock_item' => 'stock/items/', 'stock_transaction' => 'stock/transactions/', 'purchase' => 'purchases/', 'equipment_request' => 'requests/', 'allocation' => 'allocations/', 'return' => 'returns/', 'transfer' => 'transfers/',
        'ticket' => 'tickets/', 'maintenance' => 'maintenance/', 'maintenance_request' => 'maintenance/requests/', 'work_order' => 'maintenance/work-orders/', 'maintenance_schedule' => 'maintenance/schedules/', 'inspection' => 'maintenance/inspections/', 'checklist' => 'maintenance/checklists/edit/',
    ];

    /** Pages that need a permission not everybody has who may read the audit log */
    private const NEEDS = [
        'user' => ['users.view', 'users.manage'], 'role' => ['roles.manage'], 'branch' => ['branches.manage'], 'location' => ['branches.manage'], 'department' => ['departments.manage'],
        'category' => ['categories.manage', 'assets.view'], 'supplier' => ['suppliers.manage', 'assets.view'], 'ticket_category' => ['tickets.categories'], 'checklist' => ['maintenance.settings'],
    ];

    public static function typeOf(string $module, string $action): string
    {
        foreach (self::TYPES as $start => $type) {
            if (str_starts_with($action, $start)) {
                return $type;
            }
        }

        return self::MODULES[$module] ?? $module;
    }

    /** Where to look at the record of an entry. The page itself checks the permission again. */
    public static function linkOf(array $entry): ?string
    {
        $page = self::PAGES[$entry['record_type'] ?? ''] ?? null;

        $needs = self::NEEDS[$entry['record_type'] ?? ''] ?? [];
        if ($needs && ! service('auth')->can(...$needs)) {
            return null;
        }

        return $page && $entry['record_id'] && ! str_contains($entry['action'], 'deleted') ? $page . $entry['record_id'] : null;
    }

    public function log(string $action, string $module, ?int $recordId = null, ?string $description = null, ?array $old = null, ?array $new = null): void
    {
        [$old, $new] = $this->onlyChanges($old, $new);
        $request     = service('request');

        $this->db->table('audit_logs')->insert([
            'user_id'     => $this->userId() ?: null,
            'action'      => $action,
            'module'      => $module,
            'record_type' => self::typeOf($module, $action),
            'record_id'   => $recordId,
            'description' => $description === null ? null : mb_substr($description, 0, 255),
            'old_values'  => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            'new_values'  => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            'ip_address'  => is_cli() && ENVIRONMENT !== 'testing' ? null : $request->getIPAddress(),
            'created_at'  => $this->now(),
        ]);
    }

    /** Drops secrets, and keeps only the fields that differ when both sides are given. */
    private function onlyChanges(?array $old, ?array $new): array
    {
        $allowed = static fn ($k) => ! in_array($k, self::HIDDEN, true) && ! preg_match(self::SECRET, (string) $k);
        $old     = $old === null ? null : array_filter($old, $allowed, ARRAY_FILTER_USE_KEY);
        $new     = $new === null ? null : array_filter($new, $allowed, ARRAY_FILTER_USE_KEY);
        if ($old !== null && $new !== null) {
            $new = array_filter($new, static fn ($v, $k) => (string) ($old[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH);
            $old = array_intersect_key($old, $new);
        }

        return [$old, $new];
    }
}
