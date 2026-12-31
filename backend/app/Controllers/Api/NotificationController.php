<?php

namespace App\Controllers\Api;

use App\Models\NotificationModel;
use App\Services\NotificationService;

/** Notifications of the signed-in user. Nobody can reach those of somebody else. */
class NotificationController extends BaseController
{
    public function index()
    {
        $f = $this->filters('view', 'category', 'from', 'to');

        return $this->ok(['f' => $f, 'days' => (int) setting('notification_retention_days')] + $this->paged(model(NotificationModel::class)->search($f)));
    }

    /** Read by the top bar when it opens and once a minute. */
    public function latest()
    {
        return $this->ok($this->state());
    }

    private function state(): array
    {
        $model = model(NotificationModel::class);

        return ['unread' => $model->unreadCount(), 'rows' => $model->latest()];
    }

    /** The page marks the notification as read and opens the linked record, which checks the permission itself. */
    public function show(int $id)
    {
        $n = $this->must(model(NotificationModel::class)->mine()->where('id', $id)->first());

        return $this->ok(['n' => $n]);
    }

    public function mark(int $id, string $action)
    {
        $this->must(model(NotificationModel::class)->mine()->where('id', $id)->first());
        service('notifier')->mark($action, $id);

        return $this->ok($this->state(), ['read' => 'Marked as read.', 'unread' => 'Marked as unread.', 'archive' => 'Moved to the archive.', 'restore' => 'Moved back to the inbox.'][$action]);
    }

    public function readAll()
    {
        service('notifier')->mark('read');

        return $this->ok($this->state(), 'All notifications are marked as read.');
    }

    public function preferences()
    {
        $off = array_column(db_connect()->table('notification_preferences')->where(['user_id' => service('auth')->id(), 'email' => 0])->get()->getResultArray(), 'category');

        return $this->ok(['off' => $off, 'ready' => service('mailer')->ready(), 'address' => service('auth')->user()['email']]);
    }

    public function savePreferences()
    {
        $db = db_connect();
        foreach (array_keys(NotificationService::CATEGORIES) as $category) {
            $db->table('notification_preferences')->replace(['user_id' => service('auth')->id(), 'category' => $category, 'email' => $this->post('email_' . $category) === '1' ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return $this->ok(null, 'Your choice was saved.');
    }
}
