<?php

namespace App\Controllers\Api;

use App\Libraries\Api;
use App\Services\AuthService;

/** What anybody may ask before signing in. */
class SystemController extends BaseController
{
    /** Names and logo for the sign-in page, and the token that protects its forms. */
    public function app()
    {
        $names = ['org_name', 'org_short_name', 'system_name', 'logo_file'];

        return $this->ok(['settings' => array_combine($names, array_map('setting', $names)), 'signedIn' => service('auth')->user() !== null, 'rememberDays' => AuthService::REMEMBER_DAYS, 'csrf' => csrf_hash()]);
    }

    /** For Docker and monitoring: does the application answer, and does it reach its database? Tells nothing else. */
    public function health()
    {
        try {
            $ok = (int) db_connect()->query('SELECT 1 AS n')->getRow()->n === 1;
        } catch (\Throwable) {
            $ok = false;
        }

        return $ok ? $this->ok(['status' => 'ok']) : Api::error(503, 'The database does not answer.');
    }
}
