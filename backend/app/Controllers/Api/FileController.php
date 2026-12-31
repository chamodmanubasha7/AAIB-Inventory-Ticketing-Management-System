<?php

namespace App\Controllers\Api;

use App\Models\AssetModel;
use App\Models\MaintenanceModel;
use App\Models\TicketModel;
use App\Models\UserModel;

/** The only way to read an upload. Each area applies the access rule of the record it belongs to. */
class FileController extends BaseController
{
    public function asset(int $id)
    {
        $file  = $this->must($this->row('asset_files', $id));
        $asset = model(AssetModel::class)->find($file['asset_id']);
        $auth  = service('auth');
        if ($file['kind'] === 'image') {
            // Pictures are also shown in the catalogue of the branch and to the holder.
            $holder = service('assets')->activeAllocation((int) $asset['id']);
            $this->must($auth->inScope($asset['branch_id']) || (int) $asset['branch_id'] === (int) $auth->user()['branch_id'] || (int) ($holder['user_id'] ?? 0) === $auth->id());
        } else {
            $this->must(can('assets.view') && $auth->inScope($asset['branch_id']));
        }

        return $this->send('assets', $file);
    }

    public function ticket(int $id)
    {
        $file   = $this->must($this->row('ticket_attachments', $id));
        $ticket = model(TicketModel::class)->find($file['ticket_id']);
        $this->must(service('tickets')->canView($ticket));
        if ($file['comment_id'] && $this->row('ticket_comments', (int) $file['comment_id'])['is_internal']) {
            $this->must(service('tickets')->seesInternal($ticket));
        }

        return $this->send('tickets', $file);
    }

    public function maintenance(int $id)
    {
        $file = $this->must($this->row('maintenance_attachments', $id));
        if ($file['request_id']) {
            $this->must(service('maintenanceRequests')->canView($this->row('maintenance_requests', (int) $file['request_id'])));
        } else {
            $job = model(MaintenanceModel::class)->find($file['maintenance_id']);
            $this->must($file['expense_id'] ? service('maintenance')->canSeeCosts($job) : service('maintenance')->canView($job));
        }

        return $this->send('maintenance', $file);
    }

    public function avatar(int $userId)
    {
        $user = $this->must(model(UserModel::class)->select('profile_image')->find($userId));

        return $this->picture('avatars', (string) $user['profile_image']);
    }

    /** Public, because the sign-in page shows the logo. */
    public function logo()
    {
        return $this->picture('branding', setting('logo_file'));
    }

    private function row(string $table, int $id): ?array
    {
        return db_connect()->table($table)->where('id', $id)->get()->getRowArray();
    }

    private function picture(string $area, string $name)
    {
        $this->must($name !== '');
        $ext = pathinfo($name, PATHINFO_EXTENSION);

        return $this->send($area, ['stored_name' => $name, 'original_name' => 'picture.' . $ext, 'kind' => 'image', 'mime_type' => config('Aaib')->imageTypes[$ext][0] ?? '']);
    }

    private function send(string $area, array $file)
    {
        $path = service('uploads')->path($area, $file['stored_name']);
        $this->must(is_file($path));
        $inline = $file['kind'] === 'image' && ! $this->request->getGet('download');

        return $this->response->setContentType($file['mime_type'], '')
            ->setHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($file['original_name']))
            ->setHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->setBody(file_get_contents($path));
    }
}
