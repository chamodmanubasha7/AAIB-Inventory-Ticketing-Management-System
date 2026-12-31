<?php

namespace App\Controllers\Api;

use App\Models\AuditLogModel;
use App\Services\AuditService;

class AuditLogController extends BaseController
{
    public function index()
    {
        $f     = $this->filters('module', 'action', 'record_type', 'record_id', 'user_id', 'from', 'to');
        $model = model(AuditLogModel::class);

        $list  = $this->paged($model->search($f));
        $list['rows'] = array_map(static fn ($r) => $r + ['page' => AuditService::linkOf($r)], $list['rows']);

        return $this->ok(['f' => $f, 'modules' => $model->valuesOf('module'), 'actions' => $model->valuesOf('action'), 'types' => $model->valuesOf('record_type'), 'users' => $model->actors()] + $list);
    }
}
