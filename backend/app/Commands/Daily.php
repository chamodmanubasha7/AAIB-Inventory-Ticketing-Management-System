<?php

namespace App\Commands;

/** Name from earlier phases; the same as "aaib:schedule --all". */
class Daily extends Schedule
{
    protected $name        = 'aaib:daily';
    protected $description = 'Runs every automatic job once: due maintenance, reminders, warnings and e-mails.';
    protected $options     = [];

    public function run(array $params)
    {
        return parent::run($params + ['all' => null]);
    }
}
