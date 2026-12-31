<?php

namespace App\Controllers\Api;

use App\Exceptions\ApiException;
use App\Exceptions\BusinessException;
use App\Libraries\Api;
use App\Models\BaseModel;
use App\Models\MaintenanceModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/** Shared request handling of the REST API. Business rules live in app/Services, queries in app/Models. */
abstract class BaseController extends Controller
{
    private ?array $body = null;

    // ---- Answers

    protected function ok(mixed $data = null, string $message = '', int $status = 200): ResponseInterface
    {
        return Api::ok($data, $message, $status);
    }

    /** Stops here and answers with an error. 409: the request is valid, but a rule of the system forbids it now. */
    protected function fail(string $message, int $status = 409): never
    {
        throw new ApiException($status, $message);
    }

    /** 404 also covers records of other branches, so their existence is not revealed. */
    protected function must(mixed $record): mixed
    {
        return $record ?: $this->fail('The record does not exist or you do not have access to it.', 404);
    }

    /**
     * Runs a service call and answers with its message; a broken business rule becomes status 409.
     *
     * $to is the page to show next, as text or as a function of the result. A function means that
     * the call created the record whose number it returns (status 201).
     */
    protected function act(callable $work, string|callable $success, string|\Closure|null $to = null): ResponseInterface
    {
        try {
            $result = $work();
        } catch (BusinessException $e) {
            $this->fail($e->getMessage());
        }
        $target = $to instanceof \Closure ? $to($result) : $to;
        $data   = ($to instanceof \Closure && is_numeric($result) ? ['id' => (int) $result] : []) + ($target === null ? [] : ['redirect' => '/' . $target]);

        return $this->ok($data ?: null, is_string($success) ? $success : $success($result), isset($data['id']) ? 201 : 200);
    }

    // ---- What was sent

    /** One value of the request body, which may be JSON or a form (with files). Single values are always text. */
    protected function body(string $name): mixed
    {
        if ($this->body === null) {
            $json = str_contains(strtolower($this->request->getHeaderLine('Content-Type')), 'json');
            try {
                $body = $json ? $this->request->getJSON(true) : ($this->request->getPost() ?: $this->request->getRawInput());
            } catch (\Throwable) {
                $this->fail('The request could not be read.', 400);
            }
            $this->body = is_array($body) ? $body : [];
            array_walk_recursive($this->body, static function (&$v) { $v = $v === false ? '' : (string) $v; });
        }

        return $this->body[$name] ?? null;
    }

    protected function post(string $name): string
    {
        $v = $this->body($name);

        return is_string($v) ? trim($v) : '';
    }

    /** @return array<\CodeIgniter\HTTP\Files\UploadedFile> */
    protected function uploads(string $name): array
    {
        return $this->request->getFileMultiple($name) ?? [];
    }

    /** Splits a text into its non-empty lines. */
    protected function lines(string $name): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode("\n", $this->post($name))), 'strlen')), 0, 50);
    }

    /** The state asked for with "status": active or inactive. Without it, the opposite of the current one. */
    protected function wanted(bool $active): bool
    {
        return match ($this->post('status')) {
            'active'   => true,
            'inactive' => false,
            ''         => ! $active,
            default    => throw new ApiException(422, 'Please correct the highlighted fields.', 'invalid', ['status' => 'The status must be active or inactive.']),
        };
    }

    /**
     * Validates the fields and returns them trimmed, with blanks as NULL.
     * Otherwise the answer is status 422 with one message per field.
     *
     * @param array<string,array{0:string,1:string}> $rules field => [label, rules]
     */
    protected function check(array $rules): array
    {
        $data = $defs = [];
        foreach ($rules as $name => [$label, $rule]) {
            $value       = $this->body($name);
            $data[$name] = is_string($value) ? trim($value) : null;
            $defs[$name] = ['label' => $label, 'rules' => explode('|', $rule)];
        }
        if (! $this->validateData($data, $defs)) {
            throw new ApiException(422, 'Please correct the highlighted fields.', 'invalid', $this->validator->getErrors());
        }

        return array_map(static fn ($v) => $v === '' ? null : $v, $data);
    }

    // ---- Lists

    /** Reads list filters from the address. Arrays and unknown keys are ignored. */
    protected function filters(string ...$keys): array
    {
        $out = [];
        foreach ([...$keys, 'q', 'sort', 'dir'] as $k) {
            $v       = $this->request->getGet($k);
            $out[$k] = is_string($v) ? trim(mb_substr($v, 0, 120)) : '';
        }

        return $out;
    }

    /**
     * Period of a dashboard: the last six months, and never more than two years.
     * People who see every branch may choose one of them; all figures of the page then follow.
     */
    protected function period(string ...$keys): array
    {
        $f         = $this->filters('from', 'to', 'branch_id', ...$keys);
        $f['to']   = is_date($f['to']) ? min($f['to'], date('Y-m-d')) : date('Y-m-d');
        $first     = date('Y-m-d', strtotime($f['to'] . ' first day of -23 months'));
        $f['from'] = is_date($f['from']) && $f['from'] <= $f['to'] ? max($f['from'], $first) : date('Y-m-d', strtotime($f['to'] . ' first day of -5 months'));

        $f['branches']  = service('auth')->can('scope.all_branches') ? model(\App\Models\BranchModel::class)->options() : [];
        $f['branch_id'] = isset($f['branches'][$f['branch_id']]) ? $f['branch_id'] : '';
        service('auth')->viewBranch((int) $f['branch_id']);
        $f['scope_name'] = scope_name();

        return $f;
    }

    /** @return array{rows:array,pager:\CodeIgniter\Pager\Pager,total:int} */
    protected function paged(BaseModel $query): array
    {
        $rows = $query->paginate(max(5, min(100, (int) setting('items_per_page'))));

        return ['rows' => $rows, 'pager' => $query->pager, 'total' => $query->pager->getTotal()];
    }

    /** Maintenance jobs with the mark "late", and with their cost only for people who may see costs. */
    protected function jobs(array $rows): array
    {
        $rows = array_map(static fn ($m) => $m + ['is_late' => MaintenanceModel::isLate($m)], $rows);

        return service('auth')->can('maintenance.costs') ? $rows : $this->without($rows, 'total_cost');
    }

    /** Leaves out what the user may not see. Hiding it on the page alone would not be enough. */
    protected function without(array $rows, string ...$keys): array
    {
        return array_map(static fn ($r) => array_diff_key($r, array_flip($keys)), $rows);
    }
}
