<?php

namespace App\Models;

class NotificationModel extends BaseModel
{
    protected $table         = 'notifications';
    protected $allowedFields = ['read_at'];
    protected $useTimestamps = false;

    /** Always limited to the signed-in user. */
    public function mine(): static
    {
        return $this->where('user_id', service('auth')->id());
    }

    /** Filters of the notification list. view: empty = inbox, unread, archived */
    public function search(array $f): static
    {
        $this->mine()->where('archived_at' . ($f['view'] === 'archived' ? ' !=' : ''), null);
        if ($f['view'] === 'unread') {
            $this->where('read_at', null);
        }

        return $this->matching($f['q'], ['title', 'message'])->exact($f, ['category' => 'category'])->period($f, 'created_at')->orderBy('id', 'DESC');
    }

    public function unreadCount(): int
    {
        return $this->mine()->where(['read_at' => null, 'archived_at' => null])->countAllResults();
    }

    public function latest(int $limit = 8): array
    {
        return $this->mine()->where('archived_at', null)->orderBy('id', 'DESC')->findAll($limit);
    }
}
