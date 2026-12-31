<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class Restore extends BaseCommand
{
    protected $group       = 'AAIB';
    protected $name        = 'aaib:restore';
    protected $description = 'REPLACES the current data by a backup. The present state is saved first.';
    protected $usage       = 'aaib:restore <file name>';
    protected $arguments   = ['file' => 'Name of a file in writable/backups'];

    public function run(array $params)
    {
        $name = db_connect()->getDatabase();
        try {
            if (empty($params[0])) {
                CLI::write('Available: ' . (implode(', ', service('backup')->all()) ?: 'none'));
                CLI::error('Give the name of the backup.');

                return EXIT_ERROR;
            }
            $file = service('backup')->find($params[0]);
            CLI::write('This replaces everything in the database ' . $name . ' by ' . basename($file) . '.', 'yellow');
            if (CLI::prompt('Type the name of the database to continue') !== $name) {
                CLI::write('Nothing was changed.');

                return EXIT_ERROR;
            }
            $safety = service('backup')->restore($file);
        } catch (\Throwable $e) {
            CLI::error('The restore failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        CLI::write('Restored.' . ($safety ? ' The state from before is in ' . basename($safety) . '.' : ''), 'green');
        CLI::write('Now run "php spark migrate", in case the backup comes from an older version.');

        return EXIT_SUCCESS;
    }
}
