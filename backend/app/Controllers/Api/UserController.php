<?php

namespace App\Controllers\Api;

use App\Models\AllocationModel;
use App\Models\AuditLogModel;
use App\Models\BranchModel;
use App\Models\DepartmentModel;
use App\Models\RoleModel;
use App\Models\UserModel;

class UserController extends BaseController
{
    public function index()
    {
        $f = $this->filters('branch_id', 'department_id', 'role_id', 'status');

        return $this->ok(['f' => $f, 'roles' => array_column(model(RoleModel::class)->findAll(), 'name', 'id')] + $this->choices() + $this->paged(model(UserModel::class)->search($f)));
    }

    private function choices(?array $user = null): array
    {
        return ['branches' => model(BranchModel::class)->options('name', $user['branch_id'] ?? null), 'departments' => model(DepartmentModel::class)->options('name', $user['department_id'] ?? null)];
    }

    /** Loads an account within reach of the current user. */
    private function account(int $id, bool $forChange = false): array
    {
        $user = $this->must(model(UserModel::class)->detailed()->where('users.id', $id)->first());
        $this->must(service('auth')->inScope($user['branch_id']));
        if ($forChange) {
            $this->must($this->mayChange($user));
        }

        return $user;
    }

    private function mayChange(array $user): bool
    {
        return can('users.manage') && (! $user['is_privileged'] || can('users.manage_admins'));
    }

    public function show(int $id)
    {
        $user = $this->account($id);

        return $this->ok([
            'user' => $user, 'mayChange' => $this->mayChange($user),
            'allocations' => model(AllocationModel::class)->detailed()->where(['asset_allocations.user_id' => $id, 'asset_allocations.status' => 'active'])->findAll(),
            'activity'    => can('audit.view') ? model(AuditLogModel::class)->where('user_id', $id)->orderBy('id', 'DESC')->findAll(15) : null,
        ]);
    }

    public function create()
    {
        return $this->ok(['user' => null, 'roles' => model(RoleModel::class)->assignable()] + $this->choices());
    }

    public function edit(int $id)
    {
        $user = $this->account($id, true);

        return $this->ok(['user' => $user, 'roles' => model(RoleModel::class)->assignable()] + $this->choices($user));
    }

    private function input(int $id): array
    {
        $data = $this->check([
            'employee_no'   => ['Employee ID', "required|max_length[30]|regex_match[/^[A-Za-z0-9\\-\\/]+$/]|is_unique[users.employee_no,id,{$id}]"],
            'full_name'     => ['Full name', 'required|max_length[150]'],
            'email'         => ['E-mail', "required|valid_email|max_length[150]|is_unique[users.email,id,{$id}]"],
            'phone'         => ['Phone', 'permit_empty|max_length[30]|regex_match[/^[0-9+()\- ]+$/]'],
            'role_id'       => ['Role', 'required|is_not_unique[roles.id]'],
            'branch_id'     => ['Branch', 'required|is_not_unique[branches.id]'],
            'department_id' => ['Department', 'permit_empty|is_not_unique[departments.id]'],
            'job_position'  => ['Job position', 'permit_empty|max_length[120]'],
        ] + ($id ? [] : ['password' => ['Temporary password', AuthController::PASSWORD_RULES]]));

        // Never trust the select box: a privileged role needs the matching permission.
        $this->must(isset(model(RoleModel::class)->assignable()[$data['role_id']]) && service('auth')->inScope($data['branch_id']));

        return $data;
    }

    public function store()
    {
        $data                         = $this->input(0);
        $data['password_hash']        = password_hash($data['password'], PASSWORD_DEFAULT);
        $data['must_change_password'] = 1;
        unset($data['password']);

        return $this->act(function () use ($data) {
            $id = (int) model(UserModel::class)->insert($data);
            service('audit')->log('user_created', 'users', $id, $data['full_name'], null, $data);
            service('notifier')->send([$id], 'account_created', 'Welcome to ' . setting('system_name'), 'Sign in with this e-mail address and the temporary password you receive from your administrator. You choose your own password at the first login.', 'profile', true);

            return $id;
        }, 'Employee account created. The temporary password must be changed at the first login.', static fn ($id) => 'users/' . $id);
    }

    public function update(int $id)
    {
        $user = $this->account($id, true);
        $data = $this->input($id);

        return $this->act(function () use ($id, $user, $data) {
            $roleChanged = (int) $data['role_id'] !== (int) $user['role_id'];
            if ($roleChanged && $id === service('auth')->id()) {
                throw new \App\Exceptions\BusinessException('You cannot change your own role.');
            }
            if ((int) $data['branch_id'] !== (int) $user['branch_id'] && model(AllocationModel::class)->where(['user_id' => $id, 'status' => 'active'])->countAllResults()) {
                throw new \App\Exceptions\BusinessException('This employee still holds equipment of the current branch. Record its return before changing the branch.');
            }
            $this->keepOneSuperAdmin($user, $roleChanged);
            model(UserModel::class)->update($id, $data);
            service('audit')->log('user_updated', 'users', $id, $data['full_name'], $user, $data);
            if ($roleChanged) {
                service('audit')->log('role_changed', 'users', $id, $data['full_name'], ['role' => $user['role_name']], ['role' => $role = model(RoleModel::class)->find($data['role_id'])['name']]);
                service('notifier')->send([$id], 'account_role', 'Your role was changed', "Your role is now {$role}.", 'profile');
            }
            service('auth')->reset();
        }, 'Employee saved.', 'users/' . $id);
    }

    public function status(int $id)
    {
        $user   = $this->account($id, true);
        $status = $this->wanted($user['status'] === 'active') ? 'active' : 'inactive';

        return $this->setStatus($id, $user, $status);
    }

    /** Accounts are never erased, because records name them: "delete" takes away the access. */
    public function delete(int $id)
    {
        return $this->setStatus($id, $this->account($id, true), 'inactive');
    }

    private function setStatus(int $id, array $user, string $status)
    {
        if ($user['status'] === $status) {
            return $this->ok(null, 'The account already has this status.');
        }

        return $this->act(function () use ($id, $user, $status) {
            if ($id === service('auth')->id()) {
                throw new \App\Exceptions\BusinessException('You cannot deactivate your own account.');
            }
            $this->keepOneSuperAdmin($user, $status === 'inactive');
            model(UserModel::class)->update($id, ['status' => $status]);
            service('auth')->forgetAllBrowsers($id);
            service('audit')->log($status === 'active' ? 'user_activated' : 'user_deactivated', 'users', $id, $user['full_name'], ['status' => $user['status']], ['status' => $status]);
            $status === 'active'
                ? service('notifier')->send([$id], 'account_activated', 'Your account is active again', 'You can sign in with your e-mail address and password.', 'profile')
                : service('notifier')->send([$id], 'account_deactivated', 'Your account was deactivated', 'You can no longer sign in. Contact your administrator if this is a mistake.', 'profile');
        }, 'Account status changed.');
    }

    public function resetPassword(int $id)
    {
        $this->account($id, true);
        $this->check(['new_password' => ['Temporary password', AuthController::PASSWORD_RULES]]);
        service('auth')->changePassword($id, $this->post('new_password'), true);
        service('notifier')->send([$id], 'account_password', 'Your password was reset', 'An administrator set a temporary password. You choose a new one at the next login. If you did not expect this, contact your administrator.', 'profile/password');

        return $this->ok(null, 'Temporary password set. The employee must change it at the next login.');
    }

    private function keepOneSuperAdmin(array $user, bool $losing): void
    {
        if ($losing && $user['role_slug'] === 'super_admin' && $user['status'] === 'active'
            && model(UserModel::class)->where(['role_id' => $user['role_id'], 'status' => 'active'])->countAllResults() < 2) {
            throw new \App\Exceptions\BusinessException('The last active Super Admin cannot be removed.');
        }
    }
}
