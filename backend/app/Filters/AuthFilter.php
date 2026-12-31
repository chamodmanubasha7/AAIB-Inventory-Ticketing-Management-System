<?php

namespace App\Filters;

use App\Libraries\Api;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Only signed-in, active users pass. */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('auth')->user();
        if (! $user) {
            return Api::error(401, 'Please sign in to continue.', 'signed_out');
        }
        if ($user['must_change_password'] && ! preg_match('#^api/(auth|files)/#', uri_string())) {
            return Api::error(403, 'Choose a new password before you continue.', 'password_change_required');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Answers for signed-in users must not be readable from the browser cache after logout.
        $response->setHeader('Cache-Control', 'no-store, private');
    }
}
