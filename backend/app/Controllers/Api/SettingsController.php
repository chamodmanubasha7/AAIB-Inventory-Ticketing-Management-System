<?php

namespace App\Controllers\Api;

use App\Services\SettingsService;

class SettingsController extends BaseController
{
    public function index()
    {
        $values = [];
        foreach (array_keys(SettingsService::DEFAULTS) as $k) {
            $values[$k] = setting($k);
        }

        return $this->ok(['s' => $values]);
    }

    public function save()
    {
        $data = $this->check([
            'org_name'                  => ['Organisation name', 'required|max_length[150]'],
            'org_short_name'            => ['Short name', 'required|alpha_numeric|max_length[10]'],
            'system_name'               => ['System name', 'required|max_length[150]'],
            'org_address'               => ['Address', 'permit_empty|max_length[255]'],
            'org_phone'                 => ['Phone', 'permit_empty|max_length[30]'],
            'org_email'                 => ['E-mail', 'permit_empty|valid_email'],
            'items_per_page'            => ['Rows per page', 'required|is_natural_no_zero|greater_than_equal_to[5]|less_than_equal_to[100]'],
            'stock_approval'            => ['Stock approval', 'required|in_list[none,adjustments,all]'],
            'stock_default_minimum'     => ['Default minimum stock', 'required|is_natural|less_than[1000000]'],
            'warranty_reminder_days'    => ['Warranty reminder period', 'required|is_natural_no_zero|less_than_equal_to[365]'],
            'maintenance_reminder_days' => ['Reminder period', 'required|is_natural_no_zero|less_than_equal_to[90]'],
        ]);
        $data['stock_alerts_enabled'] = $this->post('stock_alerts_enabled') === '1' ? '1' : '0';

        return $this->act(function () use ($data) {
            $file = $this->request->getFile('logo');
            $old  = setting('logo_file');
            if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $data['logo_file'] = service('uploads')->store($file, 'branding', false)['stored_name'];
            }
            service('settings')->save(array_map('strval', $data));
            if (isset($data['logo_file'])) {
                service('uploads')->remove('branding', $old);
            }
        }, 'Settings saved.');
    }
}
