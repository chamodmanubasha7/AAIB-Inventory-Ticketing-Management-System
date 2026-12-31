<?php

namespace App\Exceptions;

use App\Libraries\Api;
use CodeIgniter\HTTP\ResponsableInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Ends a request with an error answer. CodeIgniter sends the answer instead of treating it as a crash. */
class ApiException extends \RuntimeException implements ResponsableInterface
{
    /** @param array<string,string> $errors field => message */
    public function __construct(private readonly int $status, string $message, private readonly string $errorCode = '', private readonly array $errors = [])
    {
        parent::__construct($message, $status);
    }

    public function getResponse(): ResponseInterface
    {
        $response = Api::error($this->status, $this->getMessage(), $this->errorCode, $this->errors);
        // The filters that normally add these headers do not run after an exception.
        (new \App\Filters\SecurityHeadersFilter())->after(service('request'), $response);

        return $response;
    }
}
