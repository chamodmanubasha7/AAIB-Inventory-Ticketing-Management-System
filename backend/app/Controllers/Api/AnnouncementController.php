<?php

namespace App\Controllers\Api;

use App\Models\AuditLogModel;
use App\Models\BranchModel;
use App\Models\RoleModel;

/** Messages of the administration to employees. */
class AnnouncementController extends BaseController
{
    public function index()
    {
        $sent = array_map(static fn ($r) => json_decode($r['new_values'], true) + $r, model(AuditLogModel::class)->search(['action' => 'announcement_sent'])->findAll(20));

        return $this->ok([
            'sent' => $sent, 'branches' => service('auth')->branchScope() === null ? model(BranchModel::class)->options() : [], 'roles' => array_column(model(RoleModel::class)->orderBy('name')->findAll(), 'name', 'id'),
        ]);
    }

    public function send()
    {
        $d = $this->check([
            'title'     => ['Title', 'required|max_length[150]'],
            'message'   => ['Message', 'required|max_length[500]'],
            'branch_id' => ['Branch', 'permit_empty|is_not_unique[branches.id]'],
            'role_id'   => ['Role', 'permit_empty|is_not_unique[roles.id]'],
        ]);
        $n = 0;

        return $this->act(function () use ($d, &$n) {
            $n = service('notifier')->announce($d['title'], $d['message'], (int) $d['branch_id'] ?: null, (int) $d['role_id'] ?: null);
        }, 'The announcement was sent.', 'announcements');
    }
}
