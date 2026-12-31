<?php

use Tests\Support\AppTestCase;

/** Phase 07: hostile and senseless values in the addresses of all lists. */
final class InputTest extends AppTestCase
{
    public function testHostileInputInListsIsHarmless(): void
    {
        $this->makeAsset('HO');
        $this->makeTicket();
        $lists = ['assets', 'tickets', 'users', 'stock', 'stock/history', 'equipment-requests', 'allocations', 'transfers', 'returns', 'maintenance', 'maintenance/requests', 'notifications', 'audit-logs', 'search', 'reports/total-inventory', 'reports/ticket-summary', 'asset-history', 'ticket-history'];
        $evil  = ["' OR '1'='1", '1; DROP TABLE users', '<script>alert(1)</script>', '%', '_', '\\', str_repeat('x', 500), "\u{1F600}", '0'];
        foreach ($lists as $path) {
            foreach ($evil as $v) {
                foreach (['q', 'sort', 'status', 'branch_id', 'from', 'page'] as $key) {
                    if ($key === 'page' && ! ctype_digit($v)) {
                        continue;
                    }
                    $r = $this->go('super_admin', 'GET', $path, [$key => $v] + ($key === 'sort' ? ['dir' => $v] : []));
                    $this->assertSame(200, $r->response()->getStatusCode(), "{$path}?{$key}={$v}");
                    $this->assertStringContainsString('application/json', $r->response()->getHeaderLine('Content-Type'), $path);
                }
            }
            $this->assertSame(200, $this->go('super_admin', 'GET', $path, ['q' => ['a', 'b'], 'page' => 99999, 'from' => '2026-02-31', 'to' => 'tomorrow'])->response()->getStatusCode(), $path);
        }
        $this->assertGreaterThan(6, db_connect()->table('users')->countAllResults());
    }

    /** A quotation mark in the search is text, not SQL: nothing is found instead of everything. */
    public function testSearchTermsAreData(): void
    {
        $this->makeAsset('HO');
        $this->assertStringContainsString('AAIB-COM-', $this->text('admin', 'assets'));
        $this->assertStringNotContainsString('AAIB-COM-', $this->text('admin', 'assets?q=' . rawurlencode("x' OR '1'='1")));
    }
}
