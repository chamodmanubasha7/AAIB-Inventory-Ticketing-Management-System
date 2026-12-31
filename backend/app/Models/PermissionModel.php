<?php

namespace App\Models;

class PermissionModel extends BaseModel
{
    protected $table         = 'permissions';
    protected $allowedFields = ['slug', 'name', 'module'];
    protected $useTimestamps = false;

    /** module => permissions */
    public function byModule(): array
    {
        $out = [];
        foreach ($this->orderBy('id')->findAll() as $p) {
            $out[$p['module']][] = $p;
        }

        return $out;
    }
}
