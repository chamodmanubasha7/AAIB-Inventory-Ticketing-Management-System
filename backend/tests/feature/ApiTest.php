<?php

use Tests\Support\AppTestCase;

/** The common rules of the REST API: form of the answers, status codes and what each role receives. */
final class ApiTest extends AppTestCase
{
    private function code(string $role, string $method, string $path, array $data = []): int
    {
        return $this->go($role, $method, $path, $data)->response()->getStatusCode();
    }

    public function testStatusCodesAndFormOfTheAnswers(): void
    {
        $supplier = ['name' => 'Api Supplier', 'email' => 'api@supplier.test'];
        $this->assertSame(201, $this->code('admin', 'POST', 'suppliers', $supplier));
        $id = $this->answer('data.id');
        $this->assertSame($this->id('suppliers', ['name' => 'Api Supplier']), $id);
        $this->assertSame(200, $this->code('admin', 'PUT', "suppliers/{$id}", ['name' => 'Api Supplier 2'] + $supplier));
        $this->assertSame('Api Supplier 2', $this->row('suppliers', $id)['name']);

        $this->assertSame(422, $this->code('admin', 'POST', 'suppliers', ['name' => '', 'email' => 'x']));
        $this->assertSame('invalid', $this->answer('code'));
        $this->assertSame(['email', 'name'], $this->sorted(array_keys($this->answer('errors'))));

        $this->makeAsset('HO', ['supplier_id' => $id]);
        $this->assertSame(409, $this->code('admin', 'DELETE', "suppliers/{$id}"), 'A rule of the system forbids it');
        $this->assertSame(404, $this->code('admin', 'PUT', 'suppliers/999999', $supplier));
        $this->assertSame(403, $this->code('staff', 'PUT', "suppliers/{$id}", $supplier));
        $this->assertSame('forbidden', $this->answer('code'));
        $this->assertStatusCode(404, 'admin', 'PATCH', "suppliers/{$id}");
        foreach (['success', 'message', 'data'] as $key) {
            $this->assertSame(200, $this->code('admin', 'GET', 'suppliers'));
            $this->assertArrayHasKey($key, $this->answer());
        }
    }

    private function sorted(array $a): array
    {
        sort($a);

        return $a;
    }

    public function testSwitchingARecordOnAndOffCanBeRepeated(): void
    {
        $this->ok('admin', 'suppliers', ['name' => 'Switch']);
        $id = $this->answer('data.id');
        foreach (['inactive' => 0, 'active' => 1] as $status => $expected) {
            $this->ok('admin', "PATCH suppliers/{$id}/status", ['status' => $status]);
            $this->ok('admin', "PATCH suppliers/{$id}/status", ['status' => $status]);
            $this->assertSame((string) $expected, (string) $this->row('suppliers', $id)['is_active'], 'Asking twice changes nothing more');
        }
        $this->refused('admin', "PATCH suppliers/{$id}/status", ['status' => 'maybe'], 'active or inactive');
    }

    /** Pages may hide a value; the API must not send it in the first place. */
    public function testCostsAndInternalTextsAreNotSentToEverybody(): void
    {
        $asset = $this->makeAsset('TB1', ['purchase_cost' => '77777.77', 'name' => 'Costly']);
        foreach (['catalogue', 'equipment-requests/form', 'search?q=Costly'] as $path) {
            $this->assertStringNotContainsString('77777.77', $this->text('staff', $path), $path);
        }
        $this->ok('inventory_officer', 'allocations', ['asset_id' => $asset, 'user_id' => $this->user('staff')['id']]);
        foreach (['dashboard/summary', 'allocations', 'allocations/' . $this->id('asset_allocations', ['asset_id' => $asset])] as $path) {
            $this->assertStringNotContainsString('77777.77', $this->text('staff', $path), $path);
        }
        $this->assertStringContainsString('77777.77', $this->text('inventory_officer', "assets/{$asset}"));
        $this->assertStatusCode(403, 'staff', 'GET', "assets/{$asset}");

        $ticket = $this->makeTicket(['asset_id' => $asset]);
        $this->ok('admin', "tickets/{$ticket}/comments", ['body' => 'Only for technicians', 'is_internal' => '1']);
        $this->assertStringNotContainsString('Only for technicians', $this->text('staff', "tickets/{$ticket}") . $this->text('staff', 'dashboard/tickets') . $this->text('staff', 'notifications'));
        $this->assertStringContainsString('Only for technicians', $this->text('admin', "tickets/{$ticket}"));
    }

    public function testSignedInUserAndSettingsHoldNoSecrets(): void
    {
        foreach (['super_admin', 'staff'] as $role) {
            $data = $this->data($role, 'auth/me');
            $this->assertSame($this->user($role)['email'], $data['user']['email']);
            $this->assertNotEmpty($data['permissions']);
            $this->assertDoesNotMatchRegularExpression('/"(password_hash|smtp\w*|SMTP\w*|db_\w+|hostname|encryption\w*)"/', json_encode($data));
            $this->assertStringNotContainsString($this->user($role)['password_hash'], json_encode($data));
        }
        $this->assertNotContains('assets.manage', $this->data('staff', 'auth/me')['permissions']);
    }

    /** The browser sends requests side by side; a session number that changes in between would sign the user out. */
    public function testTheSessionNumberDoesNotChangeByTime(): void
    {
        $this->assertSame(0, config('Session')->timeToUpdate);
        $this->assertTrue(config('Cookie')->httponly);
        $this->assertContains(config('Cookie')->samesite, ['Lax', 'Strict']);
    }
}
