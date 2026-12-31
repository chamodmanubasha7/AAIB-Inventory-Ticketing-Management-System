<?php

use App\Database\Seeds\DemoSeeder;
use Tests\Support\AppTestCase;

/** Scenarios 1-3: login, invalid login, password reset; plus sessions and CSRF. */
final class AuthTest extends AppTestCase
{
    private function login(string $email, string $password): void
    {
        $this->go(null, 'POST', 'auth/login', ['email' => $email, 'password' => $password]);
    }

    public function testValidLogin(): void
    {
        $this->login('staff@aaib.test', DemoSeeder::PASSWORD);
        $this->assertSame((int) $this->user('staff')['id'], $_SESSION['user_id'] ?? null);
        $this->assertAudited('login', (int) $this->user('staff')['id']);
        $this->assertNotNull($this->user('staff')['last_login_at']);
        $this->assertSame('Test Employee', $this->answer('data.user.full_name'));
        $this->assertStringNotContainsString('password_hash', json_encode($this->answer()));
    }

    public function testInvalidLogins(): void
    {
        foreach ([['staff@aaib.test', 'wrong-Password1'], ['nobody@aaib.test', DemoSeeder::PASSWORD], ["' OR 1=1 --@x.lk", 'x']] as [$email, $password]) {
            $this->login($email, $password);
            $this->assertArrayNotHasKey('user_id', $_SESSION);
            $this->assertFalse($this->answer('success'));
            $this->assertNotEmpty($this->answer('message'));
            $this->assertNull($this->answer('data'));
        }
    }

    public function testRepeatedFailuresAreBlocked(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->login('auditor@aaib.test', 'wrong-Password1');
        }
        $this->assertStringContainsString('Too many attempts', $this->answer('message'));
        $this->last()->assertStatus(429);
    }

    public function testPasswordsNeverStayInTheSession(): void
    {
        $this->login('staff@aaib.test', 'Secret-Typo-99');
        $this->assertStringNotContainsString('Secret-Typo-99', json_encode($_SESSION));
    }

    public function testInactiveAccountIsLockedOutImmediately(): void
    {
        $id = $this->user('technician')['id'];
        db_connect()->table('users')->where('id', $id)->update(['status' => 'inactive']);
        $this->login('technician@aaib.test', DemoSeeder::PASSWORD);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertStatusCode(401, 'technician', 'GET', 'dashboard/summary');
        db_connect()->table('users')->where('id', $id)->update(['status' => 'active']);
    }

    public function testPasswordReset(): void
    {
        $user = $this->user('auditor');
        $this->go(null, 'POST', 'auth/forgot-password', ['email' => $user['email']]);
        $this->assertSame(1, db_connect()->table('password_resets')->where('user_id', $user['id'])->countAllResults());

        // Only the hash is stored, so the test places a token of its own.
        $token = bin2hex(random_bytes(32));
        db_connect()->table('password_resets')->where('user_id', $user['id'])->update(['token_hash' => hash('sha256', $token)]);
        $this->go(null, 'GET', 'auth/reset-password/' . $token)->assertOK();
        $this->go(null, 'POST', 'auth/reset-password', ['token' => $token, 'password' => 'weak', 'password_confirm' => 'weak']);
        $this->last()->assertStatus(422);
        $this->go(null, 'POST', 'auth/reset-password', ['token' => $token, 'password' => 'Brand-New-Pass1', 'password_confirm' => 'Brand-New-Pass1']);
        $this->assertTrue(password_verify('Brand-New-Pass1', $this->user('auditor')['password_hash']));

        $this->go(null, 'POST', 'auth/reset-password', ['token' => $token, 'password' => 'Another-Pass-22', 'password_confirm' => 'Another-Pass-22']);
        $this->assertTrue(password_verify('Brand-New-Pass1', $this->user('auditor')['password_hash']), 'A link works only once');
    }

    public function testExpiredResetLink(): void
    {
        $token = bin2hex(random_bytes(32));
        db_connect()->table('password_resets')->insert(['user_id' => $this->user('staff')['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() - 5), 'created_at' => date('Y-m-d H:i:s')]);
        $this->assertStatusCode(410, null, 'GET', 'auth/reset-password/' . $token);
        $this->assertStatusCode(410, null, 'POST', 'auth/reset-password', ['token' => $token, 'password' => 'Brand-New-Pass1', 'password_confirm' => 'Brand-New-Pass1']);
    }

    public function testUnknownAddressGetsTheSameAnswer(): void
    {
        $this->go(null, 'POST', 'auth/forgot-password', ['email' => 'nobody@aaib.test']);
        $this->assertStringContainsString('If the address belongs', $this->answer('message'));
    }

    public function testChangePasswordEndsOtherSessions(): void
    {
        $old  = $this->user('branch_manager');
        $mark = ['user_id' => (int) $old['id'], 'auth_mark' => hash('sha256', 'aaib|' . $old['password_hash'])];
        $this->refused('branch_manager', 'auth/change-password', ['current' => 'wrong', 'password' => 'Fresh-Pass-2026', 'password_confirm' => 'Fresh-Pass-2026']);
        $this->ok('branch_manager', 'auth/change-password', ['current' => DemoSeeder::PASSWORD, 'password' => 'Fresh-Pass-2026', 'password_confirm' => 'Fresh-Pass-2026']);
        \Config\Services::resetSingle('auth');
        $this->withSession($mark)->call('GET', 'api/dashboard/summary')->assertStatus(401);
    }

    public function testLogout(): void
    {
        $this->go('staff', 'POST', 'auth/logout');
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertAudited('logout', (int) $this->user('staff')['id']);
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        config('Filters')->globals['before'][] = 'csrf';
        \Config\Services::resetSingle('filters');
        $before = db_connect()->table('tickets')->countAllResults();
        try {
            $this->go('staff', 'POST', 'tickets', ['subject' => 'Forged ticket', 'description' => 'x', 'category_id' => 1, 'priority' => 'low']);
            $this->fail('The request was accepted');
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame($before, db_connect()->table('tickets')->countAllResults());
    }

    /** Signs in with "remember me" and returns the cookie the browser would keep. */
    private function rememberedCookie(string $email): string
    {
        \Config\Services::resetSingle('response');
        $response = $this->go(null, 'POST', 'auth/login', ['email' => $email, 'password' => DemoSeeder::PASSWORD, 'remember' => '1'])->response();
        $cookie   = $response->getCookie('aaib_remember');
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertGreaterThan(time() + 29 * DAY, $cookie->getExpiresTimestamp());

        return $cookie->getValue();
    }

    private function opensDashboardWith(string $cookie): bool
    {
        service('superglobals')->setCookie('aaib_remember', $cookie);
        try {
            return $this->go(null, 'GET', 'dashboard/summary')->response()->getStatusCode() === 200;
        } finally {
            service('superglobals')->setCookieArray([]);
        }
    }

    public function testRememberMe(): void
    {
        $cookie = $this->rememberedCookie('inventory@aaib.test');
        $id     = (int) $this->user('inventory_officer')['id'];
        $stored = db_connect()->table('remember_tokens')->where('user_id', $id)->get()->getRowArray();
        [$selector, $secret] = explode(':', $cookie);
        $this->assertSame(hash('sha256', $secret), $stored['token_hash'], 'Only the hash is stored');

        $this->assertTrue($this->opensDashboardWith($cookie));
        $this->assertSame($id, $_SESSION['user_id']);

        // Wrong secret, SQL and rubbish
        foreach ([$selector . ':' . str_repeat('0', 64), "' OR 1=1 --", 'x:y', ''] as $bad) {
            $this->assertFalse($this->opensDashboardWith($bad));
        }
        db_connect()->table('remember_tokens')->where('id', $stored['id'])->update(['expires_at' => date('Y-m-d H:i:s', time() - 5)]);
        $this->assertFalse($this->opensDashboardWith($cookie), 'Expired');
    }

    public function testRememberMeEndsWithLogoutDeactivationAndPasswordChange(): void
    {
        $id     = $this->user('inventory_officer')['id'];
        $cookie = $this->rememberedCookie('inventory@aaib.test');
        service('superglobals')->setCookie('aaib_remember', $cookie);
        $this->go('inventory_officer', 'POST', 'auth/logout');
        $this->assertFalse($this->opensDashboardWith($cookie), 'After signing out');

        $cookie = $this->rememberedCookie('inventory@aaib.test');
        $this->ok('super_admin', "PATCH users/{$id}/status", ['status' => 'inactive']);
        $this->ok('super_admin', "PATCH users/{$id}/status", ['status' => 'active']);
        $this->assertFalse($this->opensDashboardWith($cookie), 'After deactivation, even when active again');

        $cookie = $this->rememberedCookie('inventory@aaib.test');
        service('auth')->changePassword((int) $id, DemoSeeder::PASSWORD);
        $this->assertFalse($this->opensDashboardWith($cookie), 'After a password change');
    }

    public function testNothingIsRememberedWithoutTheCheckbox(): void
    {
        $before = db_connect()->table('remember_tokens')->countAllResults();
        $this->login('inventory@aaib.test', DemoSeeder::PASSWORD);
        $this->assertArrayHasKey('user_id', $_SESSION);
        $this->assertSame($before, db_connect()->table('remember_tokens')->countAllResults());
    }
}
