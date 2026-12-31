<?php

namespace App\Libraries;

use App\Filters\SecurityHeadersFilter;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\SecurityException;
use Throwable;

/** Unexpected errors as JSON. Details go to the log; only a developer's computer also sees them in the answer. */
final class ApiExceptionHandler implements ExceptionHandlerInterface
{
    private const MESSAGES = [
        400 => 'The request could not be read.', 401 => 'Please sign in to continue.', 403 => 'You do not have permission to do this.',
        404 => 'This address or record does not exist.', 405 => 'This is not possible here.', 413 => 'The files are too large.',
    ];

    public function handle(Throwable $exception, RequestInterface $request, ResponseInterface $response, int $statusCode, int $exitCode): void
    {
        $csrf = $exception instanceof SecurityException && $exception->getCode() === 403;
        if ($exception instanceof SecurityException) {
            $statusCode = $csrf ? 403 : 400;
        }
        $statusCode = $statusCode >= 400 && $statusCode < 600 ? $statusCode : 500;
        $answer     = Api::error($statusCode, $csrf ? 'The form has expired. Please try again.' : (self::MESSAGES[$statusCode] ?? 'Something went wrong. The error was recorded. Please try again.'), $csrf ? 'csrf' : '');
        if ($statusCode >= 500 && ENVIRONMENT === 'development') {
            $answer->setJSON(json_decode($answer->getBody(), true) + ['debug' => $exception::class . ': ' . $exception->getMessage() . ' in ' . clean_path($exception->getFile()) . ':' . $exception->getLine()]);
        }
        (new SecurityHeadersFilter())->after($request, $answer);
        while (ob_get_level() > 0 && @ob_end_clean()) {
            continue;
        }
        $answer->send();
        if (ENVIRONMENT !== 'testing') {
            exit($exitCode);
        }
    }
}
