<?php

namespace App\Services;

use App\Models\MaintenanceModel;
use App\Models\TicketModel;
use CodeIgniter\Database\BaseBuilder;

/**
 * Definitions of all reports. The list, the screen, print, PDF and Excel all use the
 * same definition, so they can never show different figures.
 *
 * A definition has: title, group, perm, about, columns (alias => [heading, format]),
 * query (closure returning a builder) and the filters it supports:
 * date / branch / department / employee / category / status / priority / technician / asset / type = column (branch may be a list: any of them);
 * statuses = list; search = columns; noTotals = columns without a sum.
 */
class ReportService extends BaseService
{
    private ?array $all = null;

    /** Reports the current user may open, by group. */
    public function available(): array
    {
        $out = [];
        foreach ($this->definitions() as $key => $r) {
            if ($this->allowed($r)) {
                $out[$r['group']][$key] = $r;
            }
        }

        return $out;
    }

    public function get(string $key): ?array
    {
        $r = $this->definitions()[$key] ?? null;

        return $r && $this->allowed($r) ? $r + ['key' => $key] : null;
    }

    /** "also" is a second permission that is needed on top, e.g. for cost figures. */
    private function allowed(array $r): bool
    {
        return service('auth')->can($r['perm']) && (! isset($r['also']) || service('auth')->can($r['also']));
    }

    /** Columns that can be added up. Ages, rates, limits and states before or after a movement cannot. */
    private const SUMMED = ['total', 'available', 'allocated', 'maintenance', 'damaged', 'lost', 'cost', 'purchase_cost', 'assets', 'asset_cost', 'purchases', 'units', 'stock_cost', 'quantity', 'value', 'shortage', 'open', 'overdue', 'critical', 'resolved', 'closed', 'rejected', 'reopened',
        'assigned', 'jobs', 'planned', 'unplanned', 'completed', 'open_jobs', 'waiting', 'running', 'paused', 'reports', 'repaired', 'on_time', 'with_date', 'returned', 'parts', 'labour', 'external', 'transport', 'other', 'total_cost', 'problems', 'response_total', 'response_met', 'response_missed', 'met', 'missed',
        'received', 'issued', 'employees', 'tickets', 'rows_exported'];

    private function filtered(array $report, array $f): BaseBuilder
    {
        $b = ($report['query'])($f);
        foreach (['category' => 'category_id', 'status' => 'status', 'priority' => 'priority', 'technician' => 'technician_id', 'asset' => 'asset_id', 'type' => 'type', 'department' => 'department_id', 'employee' => 'employee_id'] as $filter => $input) {
            if (isset($report[$filter]) && ($f[$input] ?? '') !== '') {
                $b->where($report[$filter], $f[$input]);
            }
        }
        foreach (isset($report['branch']) ? [$f['branch_id'] ?? '', service('auth')->branchScope() ?? ''] : [] as $branch) {
            if ($branch !== '') {
                $b->groupStart();
                foreach ((array) $report['branch'] as $column) {
                    $b->orWhere($column, $branch);
                }
                $b->groupEnd();
            }
        }
        if (isset($report['date'])) {
            if (is_date($f['from'] ?? '')) {
                $b->where($report['date'] . ' >=', $f['from'] . ' 00:00:00');
            }
            if (is_date($f['to'] ?? '')) {
                $b->where($report['date'] . ' <=', $f['to'] . ' 23:59:59');
            }
        }
        if (isset($report['search']) && ($f['q'] ?? '') !== '') {
            $b->groupStart();
            foreach ($report['search'] as $c) {
                $b->orLike($c, $f['q']);
            }
            $b->groupEnd();
        }

        return $b;
    }

    /** The rows as an open result, so that long exports read one line at a time. A column name in "sort" replaces the usual order. */
    public function cursor(array $report, array $f, int $limit, int $offset = 0): \CodeIgniter\Database\ResultInterface
    {
        $b = $this->filtered($report, $f);
        if (isset($report['columns'][$f['sort'] ?? ''])) {
            return $this->db->query('SELECT * FROM (' . $b->getCompiledSelect(false) . ') report ORDER BY ' . $this->db->escapeIdentifiers($f['sort']) . (($f['dir'] ?? '') === 'desc' ? ' DESC' : ' ASC') . " LIMIT {$limit} OFFSET {$offset}");
        }

        return $b->limit($limit, $offset)->get();
    }

    /** @return array{0:array,1:int,2:array<string,float>} rows, total number of rows, and the sums of all rows by column */
    public function run(array $report, array $f, int $limit, int $offset = 0): array
    {
        $sums = array_values(array_diff(array_intersect(array_keys($report['columns']), self::SUMMED), $report['noTotals'] ?? []));
        $sql  = 'SELECT COUNT(*) row_total';
        foreach ($sums as $c) {
            $sql .= ', SUM(' . $this->db->escapeIdentifiers($c) . ') ' . $this->db->escapeIdentifiers($c);
        }
        $all   = $this->db->query($sql . ' FROM (' . $this->filtered($report, $f)->getCompiledSelect(false) . ') report')->getRowArray();
        $total = (int) array_shift($all);

        return [$this->cursor($report, $f, $limit, $offset)->getResultArray(), $total, $total > 1 ? array_map('floatval', $all) : []];
    }

    /** Text form of a cell, shared by screen, PDF and print. */
    public function format(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        return match ($format) {
            'date'     => fmt_date($value),
            'datetime' => fmt_datetime($value),
            'money'    => number_format((float) $value, 2),
            'number'   => number_format((float) $value),
            'decimal'  => number_format((float) $value, 1),
            'label'    => label($value),
            default    => (string) $value,
        };
    }

    private function definitions(): array
    {
        return $this->all ??= $this->inventory() + $this->stock() + $this->allocations() + $this->tickets() + $this->maintenance() + $this->administration();
    }

    private function assets(string $order = 'a.asset_code'): BaseBuilder
    {
        return $this->db->table('assets a')->select('a.asset_code, a.name, c.name category, a.serial_number, a.model, b.name branch, d.name department, l.name location, a.asset_condition, a.status, a.purchase_date, a.purchase_cost, a.invoice_no, a.manufacturer, s.name supplier, a.warranty_start, a.warranty_expiry, DATEDIFF(a.warranty_expiry, CURDATE()) warranty_days, a.disposed_at, a.disposal_reason, u.full_name holder')
            ->join('categories c', 'c.id = a.category_id')->join('branches b', 'b.id = a.branch_id')->join('departments d', 'd.id = a.department_id', 'left')->join('locations l', 'l.id = a.location_id', 'left')->join('suppliers s', 's.id = a.supplier_id', 'left')
            ->join('asset_allocations al', 'al.active_asset_id = a.id', 'left')->join('users u', 'u.id = al.user_id', 'left')->orderBy($order);
    }

    private function inventory(): array
    {
        $base = ['group' => 'Inventory', 'perm' => 'reports.inventory', 'branch' => 'a.branch_id', 'category' => 'a.category_id'];
        $list = $base + ['date' => 'a.purchase_date', 'dateLabel' => 'Purchased', 'department' => 'a.department_id', 'employee' => 'al.user_id', 'employeeLabel' => 'Held by', 'search' => ['a.asset_code', 'a.name', 'a.serial_number', 'a.model', 'u.full_name']];
        $cols = ['asset_code' => ['Asset ID', 'text'], 'name' => ['Name', 'text'], 'category' => ['Category', 'text'], 'serial_number' => ['Serial no.', 'text'], 'branch' => ['Branch', 'text'], 'department' => ['Department', 'text'], 'location' => ['Location', 'text'], 'asset_condition' => ['Condition', 'label']];
        $cost = ['purchase_date' => ['Purchased', 'date'], 'purchase_cost' => ['Cost (' . $this->currency() . ')', 'money']];
        $sums = "COUNT(*) total, SUM(a.status='available') available, SUM(a.status='allocated') allocated, SUM(a.status='under_maintenance') maintenance, SUM(a.status='damaged') damaged, SUM(a.status='lost') lost, SUM(a.purchase_cost) cost";
        $scol = ['total' => ['Total', 'number'], 'available' => ['Available', 'number'], 'allocated' => ['Allocated', 'number'], 'maintenance' => ['Under maintenance', 'number'], 'damaged' => ['Damaged', 'number'], 'lost' => ['Lost', 'number'], 'cost' => ['Purchase cost (' . $this->currency() . ')', 'money']];
        $by   = fn (string $table, string $col, string $empty = '') => $this->db->table('assets a')->select(($empty ? "COALESCE(g.name, '{$empty}')" : 'g.name') . " name, {$sums}", false)->join("{$table} g", "g.id = a.{$col}", $empty ? 'left' : 'inner')->where('a.status !=', 'disposed')->where('a.is_active', 1)->groupBy('g.id, g.name')->orderBy('g.name');

        return [
            'total-inventory'   => $list + ['title' => 'Complete asset register', 'about' => 'Every registered asset, including disposed ones.', 'status' => 'a.status', 'statuses' => config('Aaib')->assetStatuses, 'columns' => $cols + ['status' => ['Status', 'label'], 'supplier' => ['Supplier', 'text'], 'invoice_no' => ['Invoice no.', 'text']] + $cost, 'query' => fn () => $this->assets()],
            'asset-categories'  => $base + ['title' => 'Assets by category', 'about' => 'Active assets per category and status.', 'columns' => ['name' => ['Category', 'text']] + $scol, 'query' => static fn () => $by('categories', 'category_id')],
            'asset-condition'   => $base + ['department' => 'a.department_id', 'title' => 'Asset condition', 'about' => 'Active assets per condition and status.', 'columns' => ['name' => ['Condition', 'label']] + $scol,
                'query' => fn () => $this->db->table('assets a')->select("a.asset_condition name, {$sums}", false)->where('a.status !=', 'disposed')->where('a.is_active', 1)->groupBy('a.asset_condition')->orderBy("FIELD(a.asset_condition, 'excellent', 'good', 'fair', 'damaged', 'unserviceable')", '', false)],
            'branch-inventory'  => $base + ['title' => 'Branch-wise inventory', 'about' => 'Active assets per branch and status.', 'columns' => ['name' => ['Branch', 'text']] + $scol, 'query' => static fn () => $by('branches', 'branch_id')],
            'department-assets' => $base + ['title' => 'Department-wise assets', 'about' => 'Active assets per department and status.', 'columns' => ['name' => ['Department', 'text']] + $scol, 'query' => static fn () => $by('departments', 'department_id', 'No department')],
            'available-assets'  => $list + ['title' => 'Available assets', 'about' => 'Assets ready to be issued.', 'columns' => $cols + $cost, 'query' => fn () => $this->assets()->where(['a.status' => 'available', 'a.is_active' => 1])],
            'allocated-assets'  => $list + ['title' => 'Allocated assets', 'about' => 'Assets currently held by employees.', 'columns' => $cols + ['holder' => ['Held by', 'text']], 'query' => fn () => $this->assets()->where('al.id IS NOT NULL')],
            'damaged-assets'    => $list + ['title' => 'Damaged assets', 'about' => 'Assets that are damaged or unserviceable.', 'columns' => $cols + ['status' => ['Status', 'label']] + $cost, 'query' => fn () => $this->assets()->where('a.status !=', 'disposed')->groupStart()->where('a.status', 'damaged')->orWhereIn('a.asset_condition', ['damaged', 'unserviceable'])->groupEnd()],
            'maintenance-assets' => $list + ['title' => 'Assets under maintenance', 'about' => 'Assets that are being repaired or serviced now.', 'columns' => $cols + $cost, 'query' => fn () => $this->assets()->where('a.status', 'under_maintenance')],
            'warranty-expiration' => ['date' => 'a.warranty_expiry', 'dateLabel' => 'Warranty ends'] + $list + ['title' => 'Warranty expiration', 'about' => 'Assets with a warranty, the earliest end first. A negative number of days means the warranty is over.', 'status' => 'a.status', 'statuses' => config('Aaib')->assetStatuses,
                'columns' => ['asset_code' => ['Asset ID', 'text'], 'name' => ['Name', 'text'], 'category' => ['Category', 'text'], 'serial_number' => ['Serial no.', 'text'], 'branch' => ['Branch', 'text'], 'supplier' => ['Supplier', 'text'], 'status' => ['Status', 'label'], 'warranty_start' => ['Warranty from', 'date'], 'warranty_expiry' => ['Warranty until', 'date'], 'warranty_days' => ['Days left', 'number']],
                'query'   => fn () => $this->assets('a.warranty_expiry')->where('a.warranty_expiry IS NOT NULL')->where('a.status !=', 'disposed')->where('a.is_active', 1)],
            'suppliers'         => ['group' => 'Inventory', 'perm' => 'reports.inventory', 'title' => 'Suppliers', 'about' => 'Assets and stock received per supplier.', 'search' => ['s.name', 's.contact_person', 's.registration_no'], 'status' => 's.is_active', 'statuses' => ['1', '0'], 'statusNames' => ['1' => 'Active', '0' => 'Inactive'],
                'columns' => ['name' => ['Supplier', 'text'], 'registration_no' => ['Registration no.', 'text'], 'contact_person' => ['Contact', 'text'], 'phone' => ['Phone', 'text'], 'email' => ['E-mail', 'text'], 'assets' => ['Assets', 'number'], 'asset_cost' => ['Asset cost (' . $this->currency() . ')', 'money'], 'purchases' => ['Purchases', 'number'], 'units' => ['Stock units received', 'number'], 'stock_cost' => ['Stock cost (' . $this->currency() . ')', 'money']],
                'query'   => fn () => $this->suppliers()],
            'disposed-assets'   => ['date' => 'a.disposed_at', 'dateLabel' => 'Disposed'] + $list + ['title' => 'Disposed assets', 'about' => 'Assets taken out of use, with the reason.', 'columns' => ['asset_code' => ['Asset ID', 'text'], 'name' => ['Name', 'text'], 'category' => ['Category', 'text'], 'branch' => ['Branch', 'text'], 'purchase_cost' => ['Cost (' . $this->currency() . ')', 'money'], 'disposed_at' => ['Disposed on', 'date'], 'disposal_reason' => ['Reason', 'text']], 'query' => fn () => $this->assets()->where('a.status', 'disposed')],
        ];
    }

    private function suppliers(): BaseBuilder
    {
        $scope = service('auth')->branchScope();
        $and   = static fn (string $c) => $scope === null ? '' : " AND {$c} = " . (int) $scope;
        $moved = "FROM stock_transactions t WHERE t.supplier_id = s.id AND t.type = 'receive' AND t.status = 'approved'" . $and('t.branch_id');

        return $this->db->table('suppliers s')->select("s.name, s.registration_no, s.contact_person, s.phone, s.email,
            (SELECT COUNT(*) FROM assets a WHERE a.supplier_id = s.id{$and('a.branch_id')}) assets, (SELECT SUM(a.purchase_cost) FROM assets a WHERE a.supplier_id = s.id{$and('a.branch_id')}) asset_cost,
            (SELECT COUNT(*) FROM purchases p WHERE p.supplier_id = s.id AND p.status != 'cancelled'{$and('p.branch_id')}) purchases,
            (SELECT COALESCE(SUM(t.quantity), 0) {$moved}) units, (SELECT SUM(t.quantity * t.unit_cost) {$moved}) stock_cost", false)->orderBy('s.name');
    }

    private function stock(): array
    {
        $query = fn (array $types) => $this->db->table('stock_transactions t')->select('t.transaction_no, t.transaction_date, i.item_code, i.name item, t.type, t.quantity, t.previous_quantity, t.updated_quantity, b.name branch, t.reference_no, t.invoice_no, t.movement_date, t.reason, u.full_name user, s.name supplier, t.quantity * t.unit_cost value, r.full_name receiver, d.name department', false)
            ->join('stock_items i', 'i.id = t.stock_item_id')->join('branches b', 'b.id = t.branch_id')->join('users u', 'u.id = t.created_by')->join('suppliers s', 's.id = t.supplier_id', 'left')
            ->join('users r', 'r.id = t.issued_to', 'left')->join('departments d', 'd.id = t.department_id', 'left')->where('t.status', 'approved')->whereIn('t.type', $types)->orderBy('t.id', 'DESC');
        $base = ['group' => 'Stock', 'perm' => 'reports.stock', 'branch' => 't.branch_id', 'category' => 'i.category_id', 'date' => 't.transaction_date', 'search' => ['t.transaction_no', 'i.item_code', 'i.name', 't.reference_no', 't.reason']];
        $cols = static fn (array $extra) => ['transaction_no' => ['Transaction', 'text'], 'transaction_date' => ['Date', 'datetime'], 'item_code' => ['Item ID', 'text'], 'item' => ['Item', 'text']] + $extra + ['quantity' => ['Qty', 'number'], 'previous_quantity' => ['Before', 'number'], 'updated_quantity' => ['After', 'number'], 'branch' => ['Branch', 'text'], 'reference_no' => ['Reference', 'text'], 'reason' => ['Reason', 'text'], 'user' => ['Recorded by', 'text']];

        // Movements inside the chosen period, next to the quantity now
        $moved = function (array $f, string $types): string {
            $sql = "(SELECT COALESCE(SUM(t.quantity),0) FROM stock_transactions t WHERE t.stock_item_id = l.stock_item_id AND t.branch_id = l.branch_id AND t.status = 'approved' AND t.type IN ({$types})";
            foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $k => [$op, $time]) {
                $sql .= is_date($f[$k] ?? '') ? " AND t.transaction_date {$op} " . $this->db->escape($f[$k] . $time) : '';
            }

            return $sql . ')';
        };

        return [
            'stock-summary'     => ['group' => 'Stock', 'perm' => 'reports.stock', 'branch' => 'l.branch_id', 'category' => 'i.category_id', 'search' => ['i.item_code', 'i.name'], 'date' => null, 'periodInQuery' => true, 'noTotals' => ['quantity', 'received', 'issued'], 'title' => 'Stock summary', 'about' => 'Quantity now per item and branch. The period applies to the received and issued units.',
                'columns' => ['item_code' => ['Item ID', 'text'], 'item' => ['Item', 'text'], 'category' => ['Category', 'text'], 'branch' => ['Branch', 'text'], 'received' => ['Received', 'number'], 'issued' => ['Issued', 'number'], 'quantity' => ['In stock now', 'number'], 'min_quantity' => ['Minimum', 'number'], 'unit' => ['Unit', 'text'], 'level' => ['Level', 'label']],
                'query'   => fn (array $f) => $this->db->table('stock_levels l')->select("i.item_code, i.name item, c.name category, b.name branch, {$moved($f, "'receive','transfer_in','adjust_in'")} received, {$moved($f, "'issue','transfer_out','adjust_out'")} issued, l.quantity, l.min_quantity, i.unit, IF(l.quantity = 0, 'out_of_stock', IF(l.quantity <= l.min_quantity, 'low_stock', 'available')) level", false)
                    ->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1')->join('categories c', 'c.id = i.category_id')->join('branches b', 'b.id = l.branch_id')->orderBy('i.name')->orderBy('b.name')],
            'stock-in'          => $base + ['title' => 'Stock in', 'about' => 'Received stock.', 'columns' => $cols(['supplier' => ['Supplier', 'text'], 'invoice_no' => ['Invoice no.', 'text'], 'movement_date' => ['Delivered', 'date'], 'value' => ['Value (' . $this->currency() . ')', 'money']]), 'query' => static fn () => $query(['receive'])],
            'stock-out'         => $base + ['department' => 't.department_id', 'employee' => 't.issued_to', 'employeeLabel' => 'Issued to', 'title' => 'Stock out', 'about' => 'Issued stock, including spare parts.', 'columns' => $cols(['receiver' => ['Issued to', 'text'], 'department' => ['Department', 'text'], 'movement_date' => ['Issued on', 'date']]), 'query' => static fn () => $query(['issue'])],
            'stock-adjustments' => $base + ['noTotals' => ['quantity'], 'title' => 'Stock adjustments', 'about' => 'Corrections of stock quantities.', 'columns' => $cols(['type' => ['Type', 'label']]), 'query' => static fn () => $query(['adjust_in', 'adjust_out'])],
            'low-stock'         => ['group' => 'Stock', 'perm' => 'reports.stock', 'branch' => 'l.branch_id', 'category' => 'i.category_id', 'search' => ['i.item_code', 'i.name'], 'title' => 'Low stock', 'about' => 'Items at or below their minimum, per branch.',
                'columns' => ['item_code' => ['Item ID', 'text'], 'item' => ['Item', 'text'], 'category' => ['Category', 'text'], 'branch' => ['Branch', 'text'], 'quantity' => ['In stock', 'number'], 'min_quantity' => ['Minimum', 'number'], 'shortage' => ['Shortage', 'number'], 'unit' => ['Unit', 'text'], 'supplier' => ['Preferred supplier', 'text']],
                'query'   => fn () => $this->db->table('stock_levels l')->select('i.item_code, i.name item, c.name category, b.name branch, l.quantity, l.min_quantity, CAST(l.min_quantity AS SIGNED) - l.quantity shortage, i.unit, s.name supplier', false)
                    ->join('stock_items i', 'i.id = l.stock_item_id AND i.is_active = 1')->join('categories c', 'c.id = i.category_id')->join('branches b', 'b.id = l.branch_id')->join('suppliers s', 's.id = i.supplier_id', 'left')
                    ->where('l.quantity <= l.min_quantity', null, false)->orderBy('shortage', 'DESC')->orderBy('i.name')],
            'stock-movement'    => $base + ['noTotals' => ['quantity'], 'title' => 'Stock movement', 'about' => 'All posted transactions.', 'status' => 't.type', 'statuses' => config('Aaib')->stockTypes, 'statusLabel' => 'Type', 'columns' => $cols(['type' => ['Type', 'label']]), 'query' => static fn () => $query(config('Aaib')->stockTypes)],
        ];
    }

    private function allocations(): array
    {
        $base = ['group' => 'Allocation', 'perm' => 'reports.allocations', 'branch' => 'al.branch_id', 'department' => 'COALESCE(al.department_id, u.department_id)', 'employee' => 'al.user_id', 'category' => 'COALESCE(a.category_id, si.category_id)', 'search' => ['al.allocation_no', 'a.asset_code', 'a.name', 'si.item_code', 'si.name', 'u.full_name', 'u.employee_no']];
        $from = fn () => $this->db->table('asset_allocations al')->join('assets a', 'a.id = al.asset_id', 'left')->join('stock_items si', 'si.id = al.stock_item_id', 'left')->join('departments ad', 'ad.id = al.department_id', 'left')->join('users u', 'u.id = al.user_id')->join('branches b', 'b.id = al.branch_id')->join('departments d', 'd.id = u.department_id', 'left');
        $cols = ['employee_no' => ['Employee ID', 'text'], 'full_name' => ['Employee', 'text'], 'department' => ['Department', 'text'], 'branch' => ['Branch', 'text'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text']];

        return [
            'employee-allocations' => $base + ['title' => 'Equipment allocation', 'about' => 'Who received which equipment or stock, and when.', 'date' => 'al.issued_at', 'dateLabel' => 'Issued', 'status' => 'al.status', 'statuses' => ['active', 'returned', 'issued'],
                'columns' => ['allocation_no' => ['Allocation', 'text']] + $cols + ['quantity' => ['Qty', 'number'], 'issued_at' => ['Issued', 'datetime'], 'expected_return' => ['Expected return', 'date'], 'returned_at' => ['Returned', 'datetime'], 'status' => ['Status', 'label']],
                'query'   => static fn () => $from()->select('al.allocation_no, u.employee_no, u.full_name, COALESCE(ad.name, d.name) department, b.name branch, COALESCE(a.asset_code, si.item_code) asset_code, COALESCE(a.name, si.name) asset, al.quantity, al.issued_at, al.expected_return, al.returned_at, al.status', false)->orderBy('al.id', 'DESC')],
            'equipment-returns' => $base + ['title' => 'Equipment returns', 'about' => 'Returns with the inspection result.', 'date' => 'r.created_at', 'dateLabel' => 'Requested', 'status' => 'r.status', 'statuses' => config('Aaib')->returnStatuses,
                'columns' => ['return_no' => ['Return', 'text']] + $cols + ['return_date' => ['Returned on', 'date'], 'status' => ['Status', 'label'], 'condition_out' => ['Condition out', 'label'], 'condition_in' => ['Condition in', 'label'], 'resulting_status' => ['Asset status', 'label'], 'damage_description' => ['Damage', 'text'], 'inspector' => ['Inspected by', 'text']],
                'query'   => static fn () => $from()->join('asset_returns r', 'r.allocation_id = al.id')->join('users i', 'i.id = r.inspected_by', 'left')->select('r.return_no, u.employee_no, u.full_name, d.name department, b.name branch, a.asset_code, a.name asset, r.return_date, r.status, r.damage_description, al.condition_out, r.condition_in, r.resulting_status, i.full_name inspector')->orderBy('r.id', 'DESC')],
            'asset-transfers' => ['group' => 'Allocation', 'perm' => 'reports.allocations', 'branch' => ['t.from_branch_id', 't.to_branch_id'], 'category' => 'COALESCE(a.category_id, si.category_id)', 'search' => ['t.transfer_no', 'a.asset_code', 'a.name', 'si.item_code', 'si.name'],
                'title' => 'Branch transfers', 'about' => 'Assets and stock moved between branches.', 'date' => 't.created_at', 'dateLabel' => 'Requested', 'status' => 't.status', 'statuses' => config('Aaib')->transferStatuses,
                'columns' => ['transfer_no' => ['Transfer', 'text'], 'asset_code' => ['ID', 'text'], 'asset' => ['Asset or item', 'text'], 'quantity' => ['Qty', 'number'], 'source' => ['From', 'text'], 'destination' => ['To', 'text'], 'status' => ['Status', 'label'], 'created_at' => ['Requested', 'date'], 'approved_at' => ['Decided', 'date'], 'dispatched_at' => ['Dispatched', 'date'], 'received_at' => ['Received', 'date'], 'receiver' => ['Received by', 'text']],
                'query'   => fn () => $this->db->table('asset_transfers t')->select('t.transfer_no, COALESCE(a.asset_code, si.item_code) asset_code, COALESCE(a.name, si.name) asset, t.quantity, bf.name source, bt.name destination, t.status, t.created_at, t.approved_at, t.dispatched_at, t.received_at, u.full_name receiver', false)
                    ->join('assets a', 'a.id = t.asset_id', 'left')->join('stock_items si', 'si.id = t.stock_item_id', 'left')->join('branches bf', 'bf.id = t.from_branch_id')->join('branches bt', 'bt.id = t.to_branch_id')->join('users u', 'u.id = t.received_by', 'left')->orderBy('t.id', 'DESC')],
        ];
    }

    private function tickets(): array
    {
        $cfg   = config('Aaib');
        $open  = "'" . implode("','", $cfg->ticketOpen) . "'";
        $now   = $this->db->escape($this->now());
        $scale = max(1, (int) service('settings')->get('ticket_feedback_scale'));
        $rated = "AVG(f.rating / f.scale) * {$scale}";
        $hours = 'AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at)) / 60';
        // Tickets that were reopened. Read once for the whole report, not again for every ticket.
        $again = "(SELECT ticket_id, COUNT(*) n, MAX(created_at) last_at FROM ticket_history WHERE event = 'status' AND to_status = 'reopened' GROUP BY ticket_id) re";
        $base  = ['group' => 'Tickets', 'perm' => 'reports.tickets', 'branch' => 't.branch_id', 'department' => 't.department_id', 'employee' => 't.requester_id', 'employeeLabel' => 'Requester', 'ticketCategory' => true, 'category' => 't.category_id', 'priority' => 't.priority', 'technician' => 't.technician_id', 'date' => 't.created_at', 'dateLabel' => 'Created'];

        // One row for each ticket
        $cols = ['ticket_no' => ['Ticket', 'text'], 'subject' => ['Subject', 'text'], 'category' => ['Category', 'text'], 'priority' => ['Priority', 'label'], 'status' => ['Status', 'label'], 'requester' => ['Requester', 'text'], 'branch' => ['Branch', 'text'], 'department' => ['Department', 'text'], 'technician' => ['Technician', 'text'], 'created_at' => ['Created', 'datetime']];
        $plan = ['due_at' => ['Due', 'datetime'], 'age_days' => ['Age (days)', 'number']];
        $list = $base + ['search' => ['t.ticket_no', 't.subject', 'u.full_name', 'u.employee_no', 'k.full_name', 'a.asset_code'], 'columns' => $cols + $plan];
        $any  = ['status' => 't.status', 'statuses' => $cfg->ticketStatuses];
        $live = ['status' => 't.status', 'statuses' => $cfg->ticketOpen];
        $rows = fn () => $this->db->table('tickets t')->select("t.ticket_no, t.subject, c.name category, t.priority, t.status, u.full_name requester, b.name branch, d.name department, k.full_name technician, t.created_at, t.due_at, DATEDIFF(COALESCE(t.resolved_at, NOW()), t.created_at) age_days,
                t.waiting_for, t.first_response_at, t.resolved_at, t.closed_at, t.resolution, t.updated_at, COALESCE(re.n, 0) reopened, re.last_at reopened_at,
                TIMESTAMPDIFF(MINUTE, t.created_at, t.first_response_at) / 60 response_hours, TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) / 60 hours, TIMESTAMPDIFF(MINUTE, t.due_at, {$now}) / 60 late_hours", false)
            ->join('ticket_categories c', 'c.id = t.category_id')->join('users u', 'u.id = t.requester_id')->join('branches b', 'b.id = t.branch_id')->join('departments d', 'd.id = t.department_id', 'left')->join('users k', 'k.id = t.technician_id', 'left')->join('assets a', 'a.id = t.asset_id', 'left')->join($again, 're.ticket_id = t.id', 'left', false)->orderBy('t.id', 'DESC');

        // One row for each group
        $sums = "COUNT(*) total, SUM(t.status IN ({$open})) open, SUM(t.status IN ({$open}) AND t.due_at < {$now}) overdue, SUM(t.priority = 'critical') critical, SUM(t.status = 'resolved') resolved, SUM(t.status = 'closed') closed, SUM(t.status = 'rejected') rejected, COUNT(re.ticket_id) reopened, {$hours} hours, {$rated} rating";
        $scol = ['total' => ['Total', 'number'], 'open' => ['Open', 'number'], 'overdue' => ['Overdue', 'number'], 'critical' => ['Critical', 'number'], 'resolved' => ['Resolved', 'number'], 'closed' => ['Closed', 'number'], 'rejected' => ['Rejected', 'number'], 'reopened' => ['Reopened', 'number'], 'hours' => ['Avg. hours to resolve', 'decimal'], 'rating' => ["Avg. rating (of {$scale})", 'decimal']];
        $by   = fn (string $table, string $column, string $empty = '') => $this->db->table('tickets t')->select(($empty === '' ? 'g.name' : "COALESCE(g.name, '{$empty}')") . " name, {$sums}", false)->join("{$table} g", "g.id = t.{$column}", $empty === '' ? 'inner' : 'left')->join('ticket_feedback f', 'f.active_ticket_id = t.id', 'left')->join($again, 're.ticket_id = t.id', 'left', false)->groupBy('g.id, g.name')->orderBy('g.name');

        return [
            'total-tickets'    => $list + $any + ['title' => 'All tickets', 'about' => 'Every ticket with its status.', 'query' => static fn () => $rows()],
            'new-tickets'      => $list + $any + ['title' => 'New tickets', 'about' => 'Tickets created in the last ' . TicketModel::NEW_DAYS . ' days.', 'query' => static fn () => $rows()->where('t.created_at >=', TicketModel::newSince())],
            'open-tickets'     => $list + $live + ['title' => 'Open tickets', 'about' => 'All tickets that are not yet resolved, closed or rejected.', 'query' => static fn () => $rows()->whereIn('t.status', $cfg->ticketOpen)],
            'pending-tickets'  => ['columns' => $cols + ['waiting_for' => ['Waiting for', 'label']] + $plan] + $list + ['title' => 'Pending tickets', 'about' => 'Tickets on hold, with what they wait for.', 'query' => static fn () => $rows()->where('t.status', 'pending')],
            'critical-tickets' => array_diff_key($list, ['priority' => 1]) + $any + ['title' => 'Critical tickets', 'about' => 'Tickets with critical priority.', 'query' => static fn () => $rows()->where('t.priority', 'critical')],
            'resolved-tickets' => ['date' => 't.resolved_at', 'dateLabel' => 'Resolved', 'columns' => $cols + ['resolved_at' => ['Resolved', 'datetime'], 'resolution' => ['Resolution', 'text']]] + $list + ['title' => 'Resolved tickets', 'about' => 'Solved tickets that are not closed yet.', 'query' => static fn () => $rows()->where('t.status', 'resolved')],
            'closed-tickets'   => ['date' => 't.closed_at', 'dateLabel' => 'Closed', 'columns' => $cols + ['resolved_at' => ['Resolved', 'datetime'], 'closed_at' => ['Closed', 'datetime']]] + $list + ['title' => 'Closed tickets', 'about' => 'Finished tickets.', 'query' => static fn () => $rows()->where('t.status', 'closed')],
            'reopened-tickets' => ['columns' => $cols + ['reopened' => ['Times reopened', 'number'], 'reopened_at' => ['Last reopened', 'datetime']]] + $list + $any + ['title' => 'Reopened tickets', 'about' => 'Tickets that were reopened at least once, whatever their status is now.', 'query' => static fn () => $rows()->where('re.n > 0', null, false)],
            'overdue-tickets'  => ['date' => 't.due_at', 'dateLabel' => 'Due', 'columns' => $cols + ['due_at' => ['Due', 'datetime'], 'late_hours' => ['Late (hours)', 'number']]] + $list + $live + ['title' => 'Overdue tickets', 'about' => 'Open tickets after their due date. Tickets without a due date are not listed.', 'query' => static fn () => $rows()->whereIn('t.status', $cfg->ticketOpen)->where("t.due_at < {$now}", null, false)],
            'branch-tickets'     => $base + ['title' => 'Tickets by branch', 'about' => 'Number of tickets and average results per branch.', 'columns' => ['name' => ['Branch', 'text']] + $scol, 'query' => static fn () => $by('branches', 'branch_id')],
            'department-tickets' => $base + ['title' => 'Tickets by department', 'about' => 'Number of tickets and average results per department.', 'columns' => ['name' => ['Department', 'text']] + $scol, 'query' => static fn () => $by('departments', 'department_id', 'No department')],
            'ticket-summary'     => $base + ['title' => 'Tickets by category', 'about' => 'Number of tickets and average results per category.', 'columns' => ['name' => ['Category', 'text']] + $scol, 'query' => static fn () => $by('ticket_categories', 'category_id')],
            'priority-tickets'   => array_diff_key($base, ['priority' => 1]) + ['title' => 'Tickets by priority', 'about' => 'Number of tickets and average results per priority.', 'columns' => ['name' => ['Priority', 'label']] + $scol,
                'query' => fn () => $this->db->table('tickets t')->select("t.priority name, {$sums}", false)->join('ticket_feedback f', 'f.active_ticket_id = t.id', 'left')->join($again, 're.ticket_id = t.id', 'left', false)->groupBy('t.priority')->orderBy('t.priority', 'DESC')],
            'ticket-assignments' => ['date' => 'x.assigned_at', 'dateLabel' => 'Assigned', 'technician' => 'x.technician_id'] + $base + ['title' => 'Technician assignments', 'about' => 'Every assignment, including earlier ones.', 'status' => 'x.status', 'statuses' => ['assigned', 'accepted', 'reassigned', 'completed', 'cancelled'], 'search' => ['t.ticket_no', 't.subject', 'k.full_name', 'g.full_name'],
                'columns' => ['id' => ['No.', 'text'], 'ticket_no' => ['Ticket', 'text'], 'subject' => ['Subject', 'text'], 'priority' => ['Priority', 'label'], 'branch' => ['Branch', 'text'], 'technician' => ['Technician', 'text'], 'assigner' => ['Assigned by', 'text'], 'assigned_at' => ['Assigned', 'datetime'], 'due_at' => ['Due', 'datetime'], 'accepted_at' => ['Accepted', 'datetime'], 'ended_at' => ['Ended', 'datetime'], 'status' => ['Status', 'label']],
                'query'   => fn () => $this->db->table('ticket_assignments x')->select('x.id, t.ticket_no, t.subject, t.priority, b.name branch, k.full_name technician, g.full_name assigner, x.assigned_at, x.due_at, x.accepted_at, x.ended_at, x.status')->join('tickets t', 't.id = x.ticket_id')->join('branches b', 'b.id = t.branch_id')->join('users k', 'k.id = x.technician_id')->join('users g', 'g.id = x.assigned_by')->orderBy('x.id', 'DESC')],
            'technician-work'  => ['group' => 'Tickets', 'perm' => 'reports.tickets', 'branch' => 'u.branch_id', 'technician' => 'u.id', 'search' => ['u.full_name', 'u.employee_no'], 'date' => null, 'periodInQuery' => true, 'title' => 'Technician workload', 'about' => 'Workload and results per technician. The period applies to the assignment and completion dates; the branch is that of the technician.',
                'columns' => ['employee_no' => ['Employee ID', 'text'], 'full_name' => ['Technician', 'text'], 'branch' => ['Branch', 'text'], 'assigned' => ['Tickets assigned', 'number'], 'resolved' => ['Tickets resolved', 'number'], 'open' => ['Open now', 'number'], 'overdue' => ['Overdue now', 'number'], 'hours' => ['Avg. hours to resolve', 'decimal'], 'rating' => ["Avg. rating (of {$scale})", 'decimal'], 'maintenance' => ['Maintenance completed', 'number']],
                'query'   => function (array $f) use ($open, $now, $scale) {
                    $during = function (string $col) use ($f): string {
                        $sql = '';
                        if (is_date($f['from'] ?? '')) {
                            $sql .= " AND {$col} >= " . $this->db->escape($f['from'] . ' 00:00:00');
                        }
                        if (is_date($f['to'] ?? '')) {
                            $sql .= " AND {$col} <= " . $this->db->escape($f['to'] . ' 23:59:59');
                        }

                        return $sql;
                    };
                    $done = 'FROM tickets t WHERE t.technician_id = u.id AND t.resolved_at IS NOT NULL' . $during('t.resolved_at');
                    $ids  = array_unique(array_merge(service('notifier')->holders('tickets.work'), service('notifier')->holders('maintenance.work'))) ?: [0];

                    return $this->db->table('users u')->select("u.employee_no, u.full_name, b.name branch,
                        (SELECT COUNT(DISTINCT a.ticket_id) FROM ticket_assignments a WHERE a.technician_id = u.id{$during('a.assigned_at')}) assigned,
                        (SELECT COUNT(*) {$done}) resolved, (SELECT COUNT(*) FROM tickets t WHERE t.technician_id = u.id AND t.status IN ({$open})) open, (SELECT COUNT(*) FROM tickets t WHERE t.technician_id = u.id AND t.status IN ({$open}) AND t.due_at < {$now}) overdue,
                        (SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at))/60 {$done}) hours, (SELECT AVG(f.rating / f.scale) * {$scale} FROM ticket_feedback f WHERE f.technician_id = u.id AND f.withdrawn_at IS NULL{$during('f.created_at')}) rating,
                        (SELECT COUNT(*) FROM maintenance_records m WHERE m.technician_id = u.id AND m.status = 'completed'{$during('m.completed_at')}) maintenance", false)
                        ->join('branches b', 'b.id = u.branch_id')->whereIn('u.id', $ids)->orderBy('u.full_name');
                }],
            'resolution-time'  => ['date' => 't.resolved_at', 'dateLabel' => 'Resolved', 'columns' => array_diff_key($cols, ['requester' => 1, 'department' => 1]) + ['response_hours' => ['First response (hours)', 'decimal'], 'resolved_at' => ['Resolved', 'datetime'], 'hours' => ['Time to resolve (hours)', 'decimal']]] + $list + ['title' => 'Resolution time', 'about' => 'How long each solved ticket took, in clock hours from its creation.', 'query' => static fn () => $rows()->where('t.resolved_at IS NOT NULL')],
            'sla-performance'  => array_diff_key($base, ['priority' => 1]) + ['title' => 'SLA performance', 'about' => 'Tickets with a target, per priority. Rejected tickets and tickets without a target are left out; “running” means the target can still be met.',
                'columns' => ['name' => ['Priority', 'label'], 'response_total' => ['With response target', 'number'], 'response_met' => ['Answered in time', 'number'], 'response_missed' => ['Answered late', 'number'], 'response_rate' => ['Answered in time (%)', 'decimal'], 'total' => ['With resolution target', 'number'], 'met' => ['Resolved in time', 'number'], 'missed' => ['Late', 'number'], 'running' => ['Running', 'number'], 'rate' => ['Resolved in time (%)', 'decimal']],
                'query'   => function () use ($now) {
                    $met  = static fn (string $done, string $due) => "SUM({$due} IS NOT NULL AND {$done} IS NOT NULL AND {$done} <= {$due})";
                    $late = static fn (string $done, string $due) => "SUM({$due} IS NOT NULL AND COALESCE({$done}, {$now}) > {$due})";
                    [$a, $b] = [['t.first_response_at', 't.response_due_at'], ['t.resolved_at', 't.resolution_due_at']];

                    return $this->db->table('tickets t')->select("t.priority name, SUM(t.response_due_at IS NOT NULL) response_total, {$met(...$a)} response_met, {$late(...$a)} response_missed, {$met(...$a)} / NULLIF({$met(...$a)} + {$late(...$a)}, 0) * 100 response_rate,
                        SUM(t.resolution_due_at IS NOT NULL) total, {$met(...$b)} met, {$late(...$b)} missed, SUM(t.resolution_due_at IS NOT NULL AND t.resolved_at IS NULL AND t.resolution_due_at >= {$now}) running, {$met(...$b)} / NULLIF({$met(...$b)} + {$late(...$b)}, 0) * 100 rate", false)
                        ->where('t.status !=', 'rejected')->where('(t.response_due_at IS NOT NULL OR t.resolution_due_at IS NOT NULL)', null, false)->groupBy('t.priority')->orderBy('t.priority', 'DESC');
                }],
            'ticket-feedback'  => ['date' => 'f.created_at', 'dateLabel' => 'Submitted', 'technician' => 'f.technician_id'] + $base + ['title' => 'Employee feedback', 'about' => 'Ratings and comments of requesters. Withdrawn feedback is left out.', 'search' => ['t.ticket_no', 't.subject', 'u.full_name', 'k.full_name', 'f.comment'],
                'columns' => ['ticket_no' => ['Ticket', 'text'], 'subject' => ['Subject', 'text'], 'category' => ['Category', 'text'], 'branch' => ['Branch', 'text'], 'requester' => ['Requester', 'text'], 'technician' => ['Technician', 'text'], 'rating' => ['Rating', 'number'], 'scale' => ['Of', 'number'], 'comment' => ['Comment', 'text'], 'created_at' => ['Submitted', 'datetime']],
                'query'   => fn () => $this->db->table('ticket_feedback f')->select('t.ticket_no, t.subject, c.name category, b.name branch, u.full_name requester, k.full_name technician, f.rating, f.scale, f.comment, f.created_at')->join('tickets t', 't.id = f.ticket_id')->join('ticket_categories c', 'c.id = t.category_id')->join('branches b', 'b.id = t.branch_id')->join('users u', 'u.id = f.user_id')->join('users k', 'k.id = f.technician_id', 'left')->where('f.withdrawn_at', null)->orderBy('f.id', 'DESC')],
        ];
    }

    private function currency(): string
    {
        return service('settings')->get('currency');
    }

    private function maintenance(): array
    {
        $c     = config('Aaib');
        $money = service('auth')->can('maintenance.costs');
        $cost  = MaintenanceModel::COST;
        $late  = MaintenanceModel::late();
        $lines = MaintenanceModel::COST_LINES;
        $query = fn (string $order = 'maintenance_records.id DESC') => $this->db->table('maintenance_records')->select("maintenance_records.maintenance_no, w.work_order_no, a.asset_code, a.name asset, maintenance_records.maintenance_type, maintenance_records.priority, b.name branch, t.full_name technician, tk.ticket_no, maintenance_records.problem_description, maintenance_records.created_at, maintenance_records.scheduled_date, maintenance_records.expected_completion, maintenance_records.started_at, maintenance_records.completed_at, maintenance_records.work_performed, maintenance_records.result, maintenance_records.condition_after, maintenance_records.next_service_date, maintenance_records.status, DATEDIFF(CURDATE(), IF(maintenance_records.started_at IS NULL, maintenance_records.scheduled_date, maintenance_records.expected_completion)) days_late, {$cost} total_cost", false)
            ->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('users t', 't.id = maintenance_records.technician_id', 'left')->join('tickets tk', 'tk.id = maintenance_records.ticket_id', 'left')->join('maintenance_work_orders w', 'w.maintenance_id = maintenance_records.id', 'left')->orderBy($order, '', false);
        $filters = ['branch' => 'maintenance_records.branch_id', 'department' => '(SELECT x.department_id FROM assets x WHERE x.id = maintenance_records.asset_id)', 'technician' => 'maintenance_records.technician_id', 'asset' => 'maintenance_records.asset_id', 'type' => 'maintenance_records.maintenance_type'];
        $group   = ['group' => 'Maintenance', 'perm' => 'reports.maintenance', 'technicians' => 'maintenance.work'];
        $base    = $group + $filters + ['search' => ['maintenance_records.maintenance_no', 'w.work_order_no', 'a.asset_code', 'a.name', 't.full_name', 'tk.ticket_no'], 'date' => 'maintenance_records.created_at', 'dateLabel' => 'Opened', 'status' => 'maintenance_records.status', 'statuses' => $c->maintenanceStatuses];
        $cols    = ['maintenance_no' => ['Maintenance', 'text'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'maintenance_type' => ['Type', 'label'], 'branch' => ['Branch', 'text'], 'technician' => ['Technician', 'text']];
        $prio    = ['priority' => ['Priority', 'label']];
        $dates   = ['scheduled_date' => ['Scheduled', 'date'], 'completed_at' => ['Completed', 'date']];
        $state   = ['status' => ['Status', 'label']];
        $sum     = $money ? ['total_cost' => ['Cost (' . $this->currency() . ')', 'money']] : [];
        $untyped = array_diff_key($cols, ['maintenance_type' => 1]);
        $done    = ['date' => 'maintenance_records.completed_at', 'dateLabel' => 'Completed'];
        $ofType  = static fn (string $title, string $about, array $types, array $columns) => ['title' => $title, 'about' => $about, 'columns' => $columns, 'query' => static fn () => $query()->whereIn('maintenance_records.maintenance_type', $types)] + array_diff_key($base, ['type' => 1]);
        $figures = "COUNT(*) jobs, COALESCE(SUM(maintenance_records.maintenance_type IN ('preventive','inspection')),0) planned, COALESCE(SUM(maintenance_records.maintenance_type IN ('corrective','emergency')),0) unplanned, COALESCE(SUM(maintenance_records.status = 'completed'),0) completed, COALESCE(SUM({$late}),0) overdue";
        // Grouped reports apply their filters inside, so the list of filters is the same everywhere.
        $costs   = fn () => $this->db->table('maintenance_records')->join("{$lines} x", 'x.maintenance_id = maintenance_records.id', '', false)->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id');
        $kinds   = "SUM(IF(x.category = 'spare_parts', x.amount, 0)) parts, SUM(IF(x.category = 'labour', x.amount, 0)) labour, SUM(IF(x.category = 'external_service', x.amount, 0)) external, SUM(IF(x.category = 'transport', x.amount, 0)) transport, SUM(IF(x.category = 'other', x.amount, 0)) other, SUM(x.amount) total_cost";
        $amounts = [];
        foreach (['parts' => 'Spare parts', 'labour' => 'Labour', 'external' => 'External services', 'transport' => 'Transport', 'other' => 'Other', 'total_cost' => 'Total'] as $k => $h) {
            $amounts[$k] = ["{$h} (" . $this->currency() . ')', 'money'];
        }
        $secret = ['also' => 'maintenance.costs', 'date' => 'x.cost_date', 'dateLabel' => 'Cost date'] + $group + $filters;

        $reports = [
            'all-maintenance'        => ['title' => 'Complete maintenance report', 'about' => 'Every maintenance job.', 'columns' => $cols + $prio + $dates + $state + $sum, 'query' => static fn () => $query()] + $base,
            'preventive-maintenance' => $ofType('Preventive maintenance', 'Planned servicing, open and done.', ['preventive'], $untyped + $dates + $state + ['next_service_date' => ['Next service', 'date']]),
            'corrective-maintenance' => $ofType('Corrective maintenance', 'Repairs of reported faults.', ['corrective'], $untyped + $prio + ['ticket_no' => ['Ticket', 'text']] + $dates + ['result' => ['Result', 'label']] + $state + $sum),
            'emergency-maintenance'  => $ofType('Emergency maintenance', 'Urgent repairs.', ['emergency'], $untyped + $prio + ['created_at' => ['Reported', 'datetime'], 'started_at' => ['Started', 'datetime'], 'completed_at' => ['Completed', 'datetime']] + $state + $sum),
            'routine-inspections'    => ['title' => 'Routine inspections', 'about' => 'Completed and open inspections with their result.', 'date' => 'i.completed_at', 'dateLabel' => 'Inspected', 'status' => 'i.outcome', 'statuses' => ['pass', 'requires_attention', 'fail'], 'statusLabel' => 'Result', 'search' => ['i.inspection_no', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name', 'i.title'],
                'columns' => ['inspection_no' => ['Inspection', 'text'], 'maintenance_no' => ['Maintenance', 'text'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'title' => ['Checklist', 'text'], 'inspector' => ['Inspector', 'text'], 'completed_at' => ['Inspected', 'datetime'], 'outcome' => ['Result', 'label'], 'problems' => ['Problems', 'number']], 'query' => fn () => $this->inspections()] + $group + $filters,
            'upcoming-maintenance'   => ['title' => 'Upcoming maintenance', 'about' => 'Jobs planned for today or later that have not started.', 'date' => 'maintenance_records.scheduled_date', 'dateLabel' => 'Scheduled', 'columns' => $cols + $prio + ['scheduled_date' => ['Scheduled', 'date'], 'expected_completion' => ['Expected completion', 'date']] + $state,
                'query' => static fn () => $query('maintenance_records.scheduled_date')->whereIn('maintenance_records.status', ['requested', 'scheduled'])->where('maintenance_records.scheduled_date >=', date('Y-m-d'))] + array_diff_key($base, ['status' => 1]),
            'overdue-maintenance'    => ['title' => 'Overdue maintenance', 'about' => 'Jobs not started by the planned date or not finished by the expected date.', 'date' => 'maintenance_records.scheduled_date', 'dateLabel' => 'Scheduled', 'columns' => $cols + $prio + ['scheduled_date' => ['Scheduled', 'date'], 'expected_completion' => ['Expected completion', 'date'], 'days_late' => ['Days late', 'number']] + $state, 'query' => static fn () => $query()->where($late, null, false)] + $base,
            'completed-maintenance'  => $done + ['title' => 'Completed maintenance', 'about' => 'Verified jobs with their result.', 'columns' => $cols + ['completed_at' => ['Completed', 'datetime'], 'result' => ['Result', 'label'], 'condition_after' => ['Condition', 'label']] + $sum, 'query' => static fn () => $query()->where('maintenance_records.status', 'completed')] + array_diff_key($base, ['status' => 1]),
            'maintenance-history'    => $done + ['title' => 'Asset maintenance history', 'about' => 'What was done to each asset, by asset and date. Disposed assets are included.', 'columns' => ['asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'maintenance_no' => ['Maintenance', 'text'], 'maintenance_type' => ['Type', 'label'], 'problem_description' => ['Problem', 'text'], 'work_performed' => ['Work performed', 'text'], 'technician' => ['Technician', 'text'], 'completed_at' => ['Completed', 'date'], 'result' => ['Result', 'label']] + $sum,
                'query' => static fn () => $query('a.asset_code, maintenance_records.completed_at')->where('maintenance_records.status', 'completed')] + array_diff_key($base, ['status' => 1]),
            'maintenance-workload'   => ['title' => 'Maintenance workload', 'about' => 'Open jobs of every technician.', 'columns' => ['employee_no' => ['Employee ID', 'text'], 'technician' => ['Technician', 'text'], 'home' => ['Branch', 'text'], 'open_jobs' => ['Open', 'number'], 'waiting' => ['Not started', 'number'], 'running' => ['In progress', 'number'], 'paused' => ['On hold', 'number'], 'reports' => ['Awaiting approval', 'number'], 'overdue' => ['Overdue', 'number']],
                'query' => fn () => $this->perTechnician("COALESCE(SUM(maintenance_records.status IN ('requested','scheduled','in_progress','pending','on_hold')),0) open_jobs, COALESCE(SUM(maintenance_records.status IN ('requested','scheduled')),0) waiting, COALESCE(SUM(maintenance_records.status = 'in_progress'),0) running, COALESCE(SUM(maintenance_records.status IN ('pending','on_hold')),0) paused, COALESCE(SUM(maintenance_records.status = 'awaiting_approval'),0) reports, COALESCE(SUM({$late}),0) overdue", 'open_jobs')] + $group + array_diff_key($filters, ['asset' => 1]),
            'maintenance-performance' => ['title' => 'Maintenance performance of technicians', 'about' => 'Completed jobs, returned reports, time needed and punctuality.', 'date' => 'maintenance_records.completed_at', 'dateLabel' => 'Completed', 'columns' => ['employee_no' => ['Employee ID', 'text'], 'technician' => ['Technician', 'text'], 'completed' => ['Completed', 'number'], 'repaired' => ['Repaired or serviced', 'number'], 'on_time' => ['On time', 'number'], 'with_date' => ['With expected date', 'number'], 'returned' => ['Reports returned', 'number'], 'hours' => ['Average hours', 'decimal']],
                'query' => fn () => $this->perTechnician("COUNT(*) completed, COALESCE(SUM(maintenance_records.result IN ('repaired','serviced')),0) repaired, COALESCE(SUM(DATE(maintenance_records.completed_at) <= maintenance_records.expected_completion),0) on_time, COUNT(maintenance_records.expected_completion) with_date, COALESCE(SUM((SELECT COUNT(*) FROM maintenance_history h WHERE h.maintenance_id = maintenance_records.id AND h.from_status = 'awaiting_approval' AND h.to_status = 'in_progress')),0) returned, AVG(TIMESTAMPDIFF(MINUTE, maintenance_records.started_at, maintenance_records.completed_at)) / 60 hours", 'completed')->where('maintenance_records.status', 'completed')] + $group + $filters,
            'maintenance-cost'       => $secret + ['title' => 'Maintenance cost by job', 'about' => 'Spare parts, labour, services, transport and other cost of each job.', 'search' => ['maintenance_records.maintenance_no', 'a.asset_code', 'a.name'], 'columns' => ['maintenance_no' => ['Maintenance', 'text'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'maintenance_type' => ['Type', 'label'], 'branch' => ['Branch', 'text']] + $amounts,
                'query' => static fn () => $costs()->select("maintenance_records.maintenance_no, a.asset_code, a.name asset, maintenance_records.maintenance_type, b.name branch, {$kinds}", false)->groupBy('maintenance_records.id, a.id, b.id')->orderBy('maintenance_records.id', 'DESC')],
            'maintenance-cost-asset' => $secret + ['title' => 'Maintenance cost by asset', 'about' => 'What each asset has cost, the most expensive first.', 'search' => ['a.asset_code', 'a.name'], 'columns' => ['asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'jobs' => ['Jobs', 'number']] + $amounts,
                'query' => static fn () => $costs()->select("a.asset_code, a.name asset, b.name branch, COUNT(DISTINCT maintenance_records.id) jobs, {$kinds}", false)->groupBy('a.id, b.id')->orderBy('total_cost', 'DESC')],
            'maintenance-cost-month' => $secret + ['title' => 'Maintenance cost by month', 'about' => 'Monthly expenditure.', 'columns' => ['month' => ['Month', 'text'], 'jobs' => ['Jobs', 'number']] + $amounts,
                'query' => static fn () => $costs()->select("DATE_FORMAT(x.cost_date, '%Y-%m') month, COUNT(DISTINCT maintenance_records.id) jobs, {$kinds}", false)->groupBy('month')->orderBy('month', 'DESC')],
            'branch-maintenance'     => ['title' => 'Maintenance by branch', 'about' => 'Jobs of each branch' . ($money ? ' and their cost.' : '.'), 'date' => 'maintenance_records.created_at', 'dateLabel' => 'Opened', 'columns' => ['branch' => ['Branch', 'text'], 'jobs' => ['Jobs', 'number'], 'planned' => ['Preventive and inspections', 'number'], 'unplanned' => ['Corrective and emergency', 'number'], 'completed' => ['Completed', 'number'], 'overdue' => ['Overdue', 'number']] + $sum,
                'query' => fn () => $this->db->table('maintenance_records')->select("b.name branch, {$figures}, SUM({$cost}) total_cost", false)->join('branches b', 'b.id = maintenance_records.branch_id')->groupBy('b.id, b.name')->orderBy('b.name')] + $group + $filters,
            'spare-parts-usage'      => ['title' => 'Spare parts usage', 'about' => 'Parts taken from stock for maintenance; returned parts are left out.', 'date' => 'p.used_on', 'dateLabel' => 'Used', 'search' => ['p.part_name', 'i.item_code', 'maintenance_records.maintenance_no', 'a.asset_code', 'a.name'],
                'columns' => ['used_on' => ['Used', 'date'], 'item_code' => ['Item code', 'text'], 'part_name' => ['Part', 'text'], 'quantity' => ['Quantity', 'number'], 'maintenance_no' => ['Maintenance', 'text'], 'asset_code' => ['Asset ID', 'text'], 'branch' => ['Branch', 'text'], 'officer' => ['Recorded by', 'text'], 'transaction_no' => ['Stock transaction', 'text']] + ($money ? ['unit_cost' => ['Unit cost (' . $this->currency() . ')', 'money'], 'total_cost' => ['Cost (' . $this->currency() . ')', 'money']] : []),
                'query' => fn () => $this->db->table('spare_part_usages p')->select('p.used_on, i.item_code, p.part_name, p.quantity, maintenance_records.maintenance_no, a.asset_code, b.name branch, u.full_name officer, t.transaction_no, p.unit_cost, p.quantity * p.unit_cost total_cost', false)->join('maintenance_records', 'maintenance_records.id = p.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('users u', 'u.id = p.recorded_by')->join('stock_items i', 'i.id = p.stock_item_id', 'left')->join('stock_transactions t', 't.id = p.stock_transaction_id', 'left')->where('p.voided_at', null)->orderBy('p.id', 'DESC')] + $group + $filters,
            'maintenance-schedule'   => ['title' => 'Maintenance schedule', 'about' => 'Recurring maintenance and its next date.', 'branch' => 'a.branch_id', 'technician' => 's.technician_id', 'asset' => 's.asset_id', 'type' => 's.maintenance_type', 'types' => ['preventive', 'inspection'], 'date' => 's.next_due_date', 'dateLabel' => 'Next date', 'status' => 's.status', 'statuses' => $c->scheduleStatuses, 'search' => ['s.schedule_no', 's.title', 'a.asset_code', 'a.name'],
                'columns' => ['schedule_no' => ['Schedule', 'text'], 'title' => ['Title', 'text'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'maintenance_type' => ['Type', 'label'], 'recurrence' => ['Repeats', 'label'], 'next_due_date' => ['Next date', 'date'], 'technician' => ['Technician', 'text'], 'status' => ['Status', 'label']],
                'query' => fn () => $this->db->table('maintenance_schedules s')->select("s.schedule_no, s.title, a.asset_code, a.name asset, b.name branch, s.maintenance_type, IF(s.recurrence = 'custom', CONCAT('every ', s.interval_days, ' days'), s.recurrence) recurrence, s.next_due_date, t.full_name technician, s.status", false)->join('assets a', 'a.id = s.asset_id')->join('branches b', 'b.id = a.branch_id')->join('users t', 't.id = s.technician_id', 'left')->orderBy('s.next_due_date IS NULL, s.next_due_date', '', false)] + $group,
            'failed-inspections'     => ['title' => 'Failed inspections', 'about' => 'Every check that failed or needs attention, with its follow-up.', 'date' => 'i.completed_at', 'dateLabel' => 'Inspected', 'status' => 'r.outcome', 'statuses' => ['fail', 'requires_attention'], 'statusLabel' => 'Result', 'search' => ['i.inspection_no', 'a.asset_code', 'a.name', 'r.question', 'r.note'],
                'columns' => ['inspection_no' => ['Inspection', 'text'], 'completed_at' => ['Inspected', 'date'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'question' => ['Check', 'text'], 'outcome' => ['Result', 'label'], 'note' => ['Finding', 'text'], 'follow_up' => ['Follow-up', 'text']],
                'query' => fn () => $this->db->table('maintenance_inspection_results r')->select('i.inspection_no, i.completed_at, a.asset_code, a.name asset, b.name branch, r.question, r.outcome, r.note, COALESCE(q.request_no, k.ticket_no) follow_up', false)->join('maintenance_inspections i', 'i.id = r.inspection_id AND i.completed_at IS NOT NULL')->join('maintenance_records', 'maintenance_records.id = i.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('maintenance_requests q', 'q.inspection_id = i.id', 'left')->join('tickets k', 'k.id = i.follow_up_ticket_id', 'left')->whereIn('r.outcome', ['fail', 'requires_attention'])->orderBy('i.id', 'DESC')->orderBy('r.position')] + $group + $filters,
            'assets-to-maintain'     => ['title' => 'Assets requiring maintenance', 'about' => 'Damaged assets, assets past their next service date and assets with an open job.', 'branch' => 'a.branch_id', 'asset' => 'a.id', 'category' => 'a.category_id', 'date' => 'a.next_service_date', 'dateLabel' => 'Next service', 'search' => ['a.asset_code', 'a.name'],
                'columns' => ['asset_code' => ['Asset ID', 'text'], 'name' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'asset_condition' => ['Condition', 'label'], 'status' => ['Status', 'label'], 'next_service_date' => ['Next service', 'date'], 'open_job' => ['Open job', 'text']],
                'query' => fn () => $this->db->table('assets a')->select("a.asset_code, a.name, b.name branch, a.asset_condition, a.status, a.next_service_date, (SELECT MIN(m.maintenance_no) FROM maintenance_records m WHERE m.asset_id = a.id AND m.status NOT IN ('completed','cancelled')) open_job", false)->join('branches b', 'b.id = a.branch_id')->where('a.is_active', 1)->whereNotIn('a.status', ['disposed', 'lost'])
                    ->groupStart()->whereIn('a.asset_condition', ['damaged', 'unserviceable'])->orWhere('a.next_service_date <', date('Y-m-d'))->orWhere("EXISTS (SELECT 1 FROM maintenance_records m WHERE m.asset_id = a.id AND m.status NOT IN ('completed','cancelled'))", null, false)->groupEnd()->orderBy('a.asset_code')] + $group,
            'maintenance-frequency'  => ['title' => 'Maintenance frequency', 'about' => 'How often each asset needed maintenance, the most frequent first.', 'date' => 'maintenance_records.created_at', 'dateLabel' => 'Opened', 'search' => ['a.asset_code', 'a.name'], 'columns' => ['asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'jobs' => ['Jobs', 'number'], 'planned' => ['Preventive and inspections', 'number'], 'unplanned' => ['Corrective and emergency', 'number'], 'completed' => ['Completed', 'number'], 'last_done' => ['Last completed', 'date']],
                'query' => fn () => $this->db->table('maintenance_records')->select("a.asset_code, a.name asset, b.name branch, {$figures}, MAX(maintenance_records.completed_at) last_done", false)->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = a.branch_id')->groupBy('a.id, b.id')->orderBy('jobs', 'DESC')] + $group + $filters,
        ];

        return $reports;
    }

    private function inspections(): BaseBuilder
    {
        return $this->db->table('maintenance_inspections i')->select("i.inspection_no, maintenance_records.maintenance_no, a.asset_code, a.name asset, b.name branch, i.title, u.full_name inspector, i.completed_at, COALESCE(i.outcome, 'open') outcome, (SELECT COUNT(*) FROM maintenance_inspection_results r WHERE r.inspection_id = i.id AND r.outcome IN ('fail','requires_attention')) problems", false)
            ->join('maintenance_records', 'maintenance_records.id = i.maintenance_id')->join('assets a', 'a.id = maintenance_records.asset_id')->join('branches b', 'b.id = maintenance_records.branch_id')->join('users u', 'u.id = i.inspector_id', 'left')->orderBy('i.id', 'DESC');
    }

    private function perTechnician(string $figures, string $order): BaseBuilder
    {
        return $this->db->table('maintenance_records')->select("t.employee_no, t.full_name technician, h.name home, {$figures}", false)->join('users t', 't.id = maintenance_records.technician_id')->join('branches h', 'h.id = t.branch_id')->groupBy('t.id, h.id')->orderBy($order, 'DESC');
    }

    private function administration(): array
    {
        $scope  = service('auth')->branchScope();
        $base   = ['group' => 'Administration', 'perm' => 'reports.users'];
        $audit  = ['perm' => 'audit.view', 'branch' => 'u.branch_id', 'date' => 'g.created_at', 'employee' => 'u.id', 'search' => ['u.full_name', 'u.employee_no', 'g.action', 'g.description', 'g.ip_address']] + $base;
        $who    = ['created_at' => ['Time', 'datetime'], 'employee_no' => ['Employee ID', 'text'], 'full_name' => ['User', 'text']];
        $what   = ['action' => ['Action', 'label'], 'description' => ['Details', 'text']];
        $ip     = ['ip_address' => ['IP address', 'text']];
        // A failed sign-in has no user, but names the account it was meant for.
        $logs   = fn () => $this->db->table('audit_logs g')->select("g.id, g.created_at, u.employee_no, COALESCE(u.full_name, 'System') full_name, g.module, g.action, g.record_type, g.record_id, g.description, LEFT(g.old_values, 300) old_values, LEFT(g.new_values, 300) new_values, g.ip_address", false)
            ->join('users u', "u.id = COALESCE(g.user_id, IF(g.module = 'auth', g.record_id, NULL))", 'left', false)->orderBy('g.id', 'DESC');
        $places = function (array $f, string $table, string $key) use ($scope): BaseBuilder {
            // Departments are shared by all branches, so their figures follow the chosen branch.
            $branch = $scope ?? (ctype_digit($f['branch_id'] ?? '') ? (int) $f['branch_id'] : null);
            $only   = static fn (string $c) => $table === 'departments' && $branch !== null ? " AND {$c} = {$branch}" : '';
            $open   = static fn (string $list) => "'" . implode("','", config('Aaib')->{$list}) . "'";

            return $this->db->table("{$table} g")->select("g.code, g.name, IF(g.is_active, 'active', 'inactive') status, (SELECT COUNT(*) FROM users u WHERE u.{$key} = g.id AND u.status = 'active'{$only('u.branch_id')}) employees,
                (SELECT COUNT(*) FROM assets a WHERE a.{$key} = g.id AND a.is_active = 1 AND a.status <> 'disposed'{$only('a.branch_id')}) assets, (SELECT SUM(a.purchase_cost) FROM assets a WHERE a.{$key} = g.id AND a.is_active = 1 AND a.status <> 'disposed'{$only('a.branch_id')}) asset_cost,
                (SELECT COUNT(*) FROM tickets t WHERE t.{$key} = g.id AND t.status IN ({$open('ticketOpen')}){$only('t.branch_id')}) tickets,
                (SELECT COUNT(*) FROM maintenance_records m JOIN assets x ON x.id = m.asset_id WHERE " . ($key === 'branch_id' ? 'm' : 'x') . ".{$key} = g.id AND m.status IN ({$open('maintenanceOpen')}){$only('m.branch_id')}) jobs", false)->orderBy('g.name');
        };
        $pcol = ['code' => ['Code', 'text'], 'name' => ['Name', 'text'], 'status' => ['Status', 'label'], 'employees' => ['Active employees', 'number'], 'assets' => ['Assets', 'number'], 'asset_cost' => ['Purchase cost (' . $this->currency() . ')', 'money'], 'tickets' => ['Open tickets', 'number'], 'jobs' => ['Open maintenance', 'number']];

        return [
            'user-activity'     => ['perm' => 'reports.users', 'title' => 'User activity', 'about' => 'Recorded actions of all users.', 'columns' => $who + ['module' => ['Module', 'label']] + $what + $ip, 'query' => static fn () => $logs()->where('g.user_id IS NOT NULL')] + $audit,
            'employee-report'   => $base + ['title' => 'Employees', 'about' => 'Accounts with their role, equipment and open tickets.', 'branch' => 'u.branch_id', 'department' => 'u.department_id', 'status' => 'u.status', 'statuses' => ['active', 'inactive'], 'date' => 'u.created_at', 'dateLabel' => 'Registered', 'search' => ['u.full_name', 'u.employee_no', 'u.email', 'u.job_position'],
                'columns' => ['employee_no' => ['Employee ID', 'text'], 'full_name' => ['Name', 'text'], 'role' => ['Role', 'text'], 'branch' => ['Branch', 'text'], 'department' => ['Department', 'text'], 'job_position' => ['Position', 'text'], 'status' => ['Status', 'label'], 'last_login_at' => ['Last sign-in', 'datetime'], 'assets' => ['Assets held', 'number'], 'tickets' => ['Open tickets', 'number']],
                'query'   => fn () => $this->db->table('users u')->select("u.employee_no, u.full_name, r.name role, b.name branch, d.name department, u.job_position, u.status, u.last_login_at, (SELECT COUNT(*) FROM asset_allocations al WHERE al.user_id = u.id AND al.status = 'active') assets, (SELECT COUNT(*) FROM tickets t WHERE t.requester_id = u.id AND t.status IN ('" . implode("','", config('Aaib')->ticketOpen) . "')) tickets", false)
                    ->join('roles r', 'r.id = u.role_id')->join('branches b', 'b.id = u.branch_id')->join('departments d', 'd.id = u.department_id', 'left')->orderBy('u.full_name')],
            'branch-report'     => $base + ['title' => 'Branches', 'about' => 'Employees, assets and open work of each branch.', 'branch' => 'g.id', 'columns' => $pcol, 'query' => static fn (array $f) => $places($f, 'branches', 'branch_id')],
            'department-report' => $base + ['title' => 'Departments', 'about' => 'Employees, assets and open work of each department.', 'branchInQuery' => true, 'columns' => $pcol, 'query' => static fn (array $f) => $places($f, 'departments', 'department_id')],
            'asset-transactions' => ['group' => 'Administration', 'perm' => 'reports.inventory', 'title' => 'Asset transactions', 'about' => 'Everything that happened to the assets.', 'branch' => 'a.branch_id', 'category' => 'a.category_id', 'department' => 'a.department_id', 'employee' => 'h.user_id', 'employeeLabel' => 'Recorded by', 'date' => 'h.created_at', 'search' => ['a.asset_code', 'a.name', 'h.description', 'h.reference_no'],
                'columns' => ['created_at' => ['Time', 'datetime'], 'asset_code' => ['Asset ID', 'text'], 'asset' => ['Asset', 'text'], 'branch' => ['Branch', 'text'], 'event' => ['Event', 'label'], 'description' => ['Details', 'text'], 'reference_no' => ['Reference', 'text'], 'full_name' => ['Recorded by', 'text']],
                'query'   => fn () => $this->db->table('asset_history h')->select('h.created_at, a.asset_code, a.name asset, b.name branch, h.event, h.description, h.reference_no, u.full_name')->join('assets a', 'a.id = h.asset_id')->join('branches b', 'b.id = a.branch_id')->join('users u', 'u.id = h.user_id', 'left')->orderBy('h.id', 'DESC')],
            'system-audit'      => $audit + ['title' => 'System audit', 'about' => 'The complete audit log with the values before and after each change.', 'columns' => ['id' => ['Log', 'text']] + $who + ['module' => ['Module', 'label']] + $what + ['record_type' => ['Record type', 'label'], 'record_id' => ['Record ID', 'text'], 'old_values' => ['Before', 'text'], 'new_values' => ['After', 'text']] + $ip, 'query' => static fn () => $logs()],
            'login-activity'    => $audit + ['title' => 'Login activity', 'about' => 'Sign-ins, failed attempts, sign-outs and password resets.', 'status' => 'g.action', 'statuses' => ['login', 'login_failed', 'logout', 'password_reset_requested'], 'statusLabel' => 'Action', 'columns' => $who + $what + $ip, 'query' => static fn () => $logs()->where('g.module', 'auth')->where('g.action !=', 'access_denied')],
            'access-activity'   => $audit + ['title' => 'Authorization and access', 'about' => 'Changes to roles, permissions and accounts, and refused attempts to open a page.', 'columns' => $who + $what + ['old_values' => ['Before', 'text'], 'new_values' => ['After', 'text']] + $ip,
                'query' => static fn () => $logs()->groupStart()->where('g.module', 'roles')->orWhereIn('g.action', ['access_denied', 'role_changed', 'user_created', 'user_activated', 'user_deactivated', 'password_changed'])->groupEnd()],
            'report-exports'    => $base + ['title' => 'Report exports', 'about' => 'Who exported or printed which report.', 'branch' => 'u.branch_id', 'employee' => 'e.user_id', 'date' => 'e.created_at', 'status' => 'e.format', 'statuses' => ['pdf', 'excel', 'csv', 'print'], 'statusLabel' => 'Format', 'search' => ['e.title', 'u.full_name', 'u.employee_no'],
                'columns' => $who + ['title' => ['Report', 'text'], 'format' => ['Format', 'label'], 'criteria' => ['Filters', 'text'], 'rows_exported' => ['Rows', 'number']] + $ip,
                'query'   => fn () => $this->db->table('report_export_logs e')->select('e.created_at, u.employee_no, u.full_name, e.title, e.format, e.criteria, e.row_count rows_exported, e.ip_address')->join('users u', 'u.id = e.user_id')->orderBy('e.id', 'DESC')],
        ];
    }
}
