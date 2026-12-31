<?php

namespace App\Controllers\Api;

use App\Models\UserModel;

class ProfileController extends BaseController
{
    public function index()
    {
        return $this->ok(['user' => service('auth')->user()]);
    }

    public function update()
    {
        $data = $this->check(['phone' => ['Phone', 'permit_empty|max_length[30]|regex_match[/^[0-9+()\- ]+$/]']]);
        $user = service('auth')->user();

        return $this->act(function () use ($data, $user) {
            $file = $this->request->getFile('profile_image');
            if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $data['profile_image'] = service('uploads')->store($file, 'avatars', false)['stored_name'];
            }
            model(UserModel::class)->update($user['id'], $data);
            if (isset($data['profile_image'])) {
                service('uploads')->remove('avatars', $user['profile_image']);
            }
            service('audit')->log('profile_updated', 'users', (int) $user['id'], $user['full_name'], $user, $data);
        }, 'Your profile was saved.');
    }

    public function savePassword()
    {
        $this->check([
            'current'          => ['Current password', 'required|max_length[255]'],
            'password'         => ['New password', AuthController::PASSWORD_RULES . '|differs[current]'],
            'password_confirm' => ['Repeat password', 'required|matches[password]'],
        ]);
        $id = (int) service('auth')->id();
        if (! service('throttler')->check(md5('pwd' . $id), 5, 300)) {
            $this->fail('Too many attempts. Wait a few minutes and try again.', 429);
        }
        if (! service('auth')->checkPassword($id, (string) $this->body('current'))) {
            $this->fail('The current password is not correct.');
        }
        service('auth')->changePassword($id, $this->post('password'));

        return $this->ok(['redirect' => '/profile'], 'Your password was changed. Other sessions were signed out.');
    }
}
