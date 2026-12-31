<?php

namespace App\Controllers\Api;

/** Patterns and trends. Each part needs the permission for the reports of the same module. */
class AnalyticsController extends BaseController
{
    public function index()
    {
        $tabs = array_filter(['inventory' => 'Inventory', 'tickets' => 'Tickets', 'maintenance' => 'Maintenance'], static fn ($k) => can('reports.' . $k), ARRAY_FILTER_USE_KEY);
        $f    = $this->period('view');
        $f['view'] = isset($tabs[$f['view']]) ? $f['view'] : array_key_first($tabs);

        return $this->ok(['f' => $f, 'tabs' => $tabs] + $this->{$f['view']}($f));
    }

    private function inventory(array $f): array
    {
        $a     = service('analytics');
        $d     = service('inventory');
        $use   = $a->utilisationTotal();
        $moved = $d->movements($f['from'], $f['to']);

        return [
            'cards'  => [stat_card('Usable assets', $use['usable'], 'pc-display'), stat_card('In use now', $use['in_use'] === null ? '–' : $use['in_use'] . ' %', 'percent'), stat_card('Units issued in the period', array_sum($moved['series']['Issued']), 'box-arrow-up')],
            'charts' => [
                chart('Most allocated assets', 'hbar', $a->mostAllocated($f), 'No allocations in this period.', 'measured'),
                chart('Assets in use by category', 'hbar', $a->utilisation(), 'No asset is in use.', 'calculated', 'Allocated assets as a share of all available and allocated assets, now.'),
                chart('Assets by category', 'hbar', $d->byCategory(), 'No assets registered yet.', 'measured'),
                service('auth')->branchScope() === null ? chart('Assets by branch', 'hbar', $d->byBranch(), 'No assets registered yet.', 'measured') : null,
                chart('Stock consumption', 'line', ['labels' => $moved['labels'], 'series' => ['Units issued' => $moved['series']['Issued']]], 'Nothing was issued in this period.', 'measured'),
                chart('Most consumed items', 'hbar', $a->topConsumed($f), 'Nothing was issued in this period.', 'measured'),
                chart('Warranties ending in the next 12 months', 'bar', $a->warrantiesByMonth(), 'No warranty ends in the next 12 months.', 'measured'),
            ],
            'tables' => [
                ['Assets with repeated damage', 'measured', 'Damaged returns and repairs in the period, at least two together.', ['Asset', 'Damaged returns', 'Repairs', 'Status'],
                    array_map(static fn ($r) => [cell($r['name'], 'assets/' . $r['id'], $r['asset_code']), (int) $r['returned'], (int) $r['repairs'], ['status' => $r['status']]], $a->repeatedDamage($f)), 'No asset was damaged more than once'],
                ['How long the stock lasts', 'estimate', 'Assumes that items are used as fast as in the chosen period. Orders on the way and one-off needs are not known to this calculation.', ['Item', 'In stock', 'Used per month', 'Lasts about'],
                    array_map(static fn ($r) => [cell($r['name'], 'stock/items/' . $r['id']), $r['stock'] . ' ' . $r['unit'], number_format($r['per_month'], 1), $r['months'] < 0.1 ? 'Used up' : ($r['months'] > 24 ? 'More than 2 years' : number_format($r['months'], 1) . ' months')], $a->stockForecast($f)), 'Not enough history: an item must be issued in two different months'],
            ],
        ];
    }

    private function tickets(array $f): array
    {
        $a = service('analytics');
        $d = service('ticketDashboard');
        $n = $a->ticketTotals($f);

        return [
            'cards'  => [stat_card('Tickets created', $n['total'], 'ticket-detailed'), stat_card('Of these resolved', $n['resolved'], 'check2-circle', null, 'good'), stat_card('Share resolved', $n['rate'] === null ? '–' : $n['rate'] . ' %', 'percent'), stat_card('Average hours to resolve', $n['hours'] === null ? '–' : (string) $n['hours'], 'stopwatch')],
            'charts' => [
                chart('Ticket volume', 'line', $d->monthly($f['from'], $f['to']), 'No tickets in this period.', 'measured'),
                chart('Average hours to resolve', 'line', $d->resolutionTrend($f['from'], $f['to']), 'No ticket was resolved in this period.', 'calculated', 'Clock hours from creation to resolution, by the month of the resolution.'),
                chart('Most reported categories', 'hbar', $a->ticketsBy('category', $f), 'No tickets in this period.', 'measured'),
                chart('Frequently reported assets', 'hbar', $a->reportedAssets($f), 'No ticket names an asset.', 'measured'),
                service('auth')->branchScope() === null ? chart('Tickets by branch', 'hbar', $a->ticketsBy('branch', $f), 'No tickets in this period.', 'measured') : null,
                chart('Technician workload now', 'hbar', $d->workloadChart($d->workload()), 'No technician has an open ticket.', 'measured'),
            ],
            'tables' => [['Repeated issues', 'measured', 'The same asset was reported in the same category at least twice.', ['Asset', 'Category', 'Tickets', 'Last reported'],
                array_map(static fn ($r) => [cell($r['name'], can('assets.view') ? 'assets/' . $r['id'] : null, $r['asset_code']), $r['category'], cell((string) $r['n'], "tickets?asset_id={$r['id']}&category_id={$r['category_id']}"), fmt_date($r['last_at'])], $a->repeatedIssues($f)), 'No repeated issues in this period']],
        ];
    }

    private function maintenance(array $f): array
    {
        $a    = service('analytics');
        $d    = service('maintenanceDashboard');
        $span = ['from' => $f['from'], 'to' => $f['to']];
        $p    = $a->preventiveCompletion($f);
        $cost = can('maintenance.costs');
        $work = $d->byTechnician($span);

        return [
            'cards'  => [stat_card('Repairs in the period', $a->repairs($f), 'wrench'), stat_card('Planned work due', $p['due'], 'calendar-check'), stat_card('Planned work done', $p['rate'] === null ? '–' : $p['rate'] . ' %', 'percent'), ...($cost ? [stat_card('Expenditure', money($d->totalCost($span)), 'cash-stack', null, 'wide')] : [])],
            'charts' => [
                chart('Preventive and corrective work', 'line', $d->monthly($span, true), 'No maintenance in this period.', 'measured'),
                $cost ? chart('Expenditure', 'line', $d->costTrend($span), 'No cost in this period.', 'measured') : null,
                chart('Frequently repaired assets', 'hbar', $a->repairedAssets($f), 'No repairs in this period.', 'measured'),
                chart('Spare parts consumption', 'hbar', $d->partsUsed($span), 'No spare parts were used in this period.', 'measured'),
                chart('Jobs by technician', 'hbar', $work, 'No technician had a job in this period.', 'measured'),
            ],
            'tables' => [['Repeated repairs', 'calculated', 'Assets repaired at least twice. The interval is the average number of days between their repairs; it does not say why they failed.', ['Asset', 'Repairs', 'Average interval', 'Last repair'],
                array_map(static fn ($r) => [cell($r['name'], can('assets.view') ? 'assets/' . $r['id'] : null, $r['asset_code']), (int) $r['n'], number_format((float) $r['gap'], 0) . ' days', fmt_date($r['last_at'])], $a->repeatedRepairs($f)), 'No asset was repaired more than once']],
        ];
    }
}
