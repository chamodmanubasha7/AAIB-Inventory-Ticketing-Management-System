<?php

namespace App\Controllers\Api;

use App\Models\AssetHistoryModel;
use App\Models\NotificationModel;
use App\Models\TicketHistoryModel;
use App\Models\TicketModel;
use App\Services\EmailNotificationService;
use App\Services\NotificationService;
use App\Services\SchedulerService;
use App\Services\TicketWorkflowService;

/** Signing in and out, the signed-in user, and passwords. The session cookie is HttpOnly; the page never sees it. */
class AuthController extends BaseController
{
    public const PASSWORD_RULES = 'required|max_length[72]|strong_password';

    /** Settings that pages use and everybody may know */
    private const PUBLIC_SETTINGS = ['org_name', 'org_short_name', 'system_name', 'currency', 'ticket_feedback_scale', 'ticket_reopen_days', 'maintenance_reminder_days', 'maintenance_job_limit'];

    public function login()
    {
        $data = $this->check(['email' => ['E-mail', 'required|valid_email|max_length[150]'], 'password' => ['Password', 'required|max_length[255]']]);

        // Five tries per account and address and twenty per address in five minutes,
        // and thirty per account in an hour, wherever they come from.
        $ip       = $this->request->getIPAddress();
        $throttle = service('throttler');
        $account  = md5('login-account' . strtolower($data['email']));
        if (! $throttle->check(md5('login' . $ip), 20, 300) || ! $throttle->check(md5('login' . $ip . strtolower($data['email'])), 5, 300) || ! $throttle->check($account, 30, HOUR)) {
            $this->fail('Too many attempts. Wait a few minutes and try again.', 429);
        }
        if (! service('auth')->attempt($data['email'], (string) $this->body('password'))) {
            $this->fail('The e-mail or password is not correct, or the account is inactive.', 401);
        }
        if ($this->post('remember') === '1') {
            service('auth')->rememberBrowser();
        }
        $throttle->remove($account);
        $throttle->remove(md5('login' . $ip . strtolower($data['email'])));

        return $this->ok($this->session(), 'You are signed in.');
    }

    public function logout()
    {
        service('auth')->logout();

        return $this->ok(['redirect' => '/login'], 'You are signed out.');
    }

    /** Everything the pages need to know about the signed-in user. Permissions are checked again for every request. */
    public function me()
    {
        return $this->ok($this->session());
    }

    private function session(): array
    {
        $auth = service('auth');
        $user = $auth->user();
        if ($user['must_change_password']) {
            return ['user' => array_intersect_key($user, array_flip(['id', 'full_name', 'role_name', 'must_change_password', 'profile_image'])), 'permissions' => [], 'settings' => $this->publicSettings(), 'csrf' => csrf_hash(), 'timezone' => app_timezone()];
        }

        return [
            'user' => $user, 'permissions' => $auth->permissions(), 'branchScope' => $auth->branchScope(), 'scopeName' => scope_name(),
            'unread' => model(NotificationModel::class)->unreadCount(), 'settings' => $this->publicSettings(), 'lists' => $this->lists(), 'csrf' => csrf_hash(), 'timezone' => app_timezone(),
        ];
    }

    private function publicSettings(): array
    {
        return array_combine(self::PUBLIC_SETTINGS, array_map('setting', self::PUBLIC_SETTINGS));
    }

    /** Fixed lists of values, so that they are written down only in the backend. */
    private function lists(): array
    {
        return array_diff_key(get_object_vars(config('Aaib')), array_flip(['exampleChecklists', 'imageTypes', 'documentTypes', 'maxImageBytes', 'maxDocumentBytes', 'maxImageEdge'])) + [
            'notificationCategories' => NotificationService::CATEGORIES,
            'emailTemplates'         => can('settings.manage') ? EmailNotificationService::TEMPLATES : [],
            'emailPlaceholders'      => can('settings.manage') ? EmailNotificationService::PLACEHOLDERS : [],
            'jobs'                   => can('settings.manage') ? SchedulerService::JOBS : [],
            'jobIntervals'           => can('settings.manage') ? array_map(static fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys(SchedulerService::INTERVALS), SchedulerService::INTERVALS) : [],
            'ticketEvents'           => TicketHistoryModel::EVENTS,
            'assetActivities'        => AssetHistoryModel::ACTIVITIES,
            'newTicketDays'          => TicketModel::NEW_DAYS,
            'noteAlways'             => TicketWorkflowService::NOTE_ALWAYS,
            'maintenanceTitles'      => MaintenanceController::TITLES,
            'inboundStock'           => array_values(array_filter(config('Aaib')->stockTypes, static fn ($t) => service('stock')->isInbound($t))),
        ];
    }

    public function forgotPassword()
    {
        $data = $this->check(['email' => ['E-mail', 'required|valid_email|max_length[150]']]);
        if (! service('throttler')->check(md5('reset' . $this->request->getIPAddress()), 5, 900)) {
            $this->fail('Too many requests. Try again in a few minutes.', 429);
        }
        service('auth')->requestReset($data['email']);

        return $this->ok(['redirect' => '/login'], 'If the address belongs to an active account, a reset link was sent. It is valid for one hour.');
    }

    /** Tells the page whether the link of the e-mail still works. */
    public function checkReset(string $token)
    {
        return $this->ok(['valid' => (bool) $this->resetOf($token)]);
    }

    public function resetPassword()
    {
        $reset = $this->resetOf($this->post('token'));
        $this->check(['password' => ['New password', self::PASSWORD_RULES], 'password_confirm' => ['Repeat password', 'required|matches[password]']]);
        service('auth')->changePassword((int) $reset['user_id'], $this->post('password'));

        return $this->ok(['redirect' => '/login'], 'Your password was changed. Sign in with the new one.');
    }

    private function resetOf(string $token): array
    {
        return service('auth')->findReset($token) ?? $this->fail('This link is invalid or has expired. Request a new one.', 410);
    }
}
