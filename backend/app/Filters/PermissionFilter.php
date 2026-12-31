<?php

namespace App\Filters;

use App\Libraries\Api;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Usage in routes: 'perm:assets.view,assets.manage' - any one of the listed permissions is enough. */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (service('auth')->can(...($arguments ?? []))) {
            return;
        }
        // One entry for the same person and page within five minutes is enough.
        if (service('throttler')->check(md5('denied' . service('auth')->id() . uri_string()), 1, 300)) {
            service('audit')->log('access_denied', 'auth', service('auth')->id(), $request->getMethod() . ' ' . uri_string());
        }

        return Api::error(403, 'You do not have permission to do this.', 'forbidden');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
