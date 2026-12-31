<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class Backup extends BaseCommand
{
    protected $group       = 'AAIB';
    protected $name        = 'aaib:backup';
    protected $description = 'Saves the database and the uploaded files to writable/backups and checks the copy.';

    public function run(array $params)
    {
        try {
            $b = service('backup')->create();
        } catch (\Throwable $e) {
            CLI::error('The backup failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        CLI::write('Backup saved: ' . $b['file'], 'green');
        CLI::write("Checked: {$b['tables']} tables, " . number_format($b['bytes'] / 1024) . ' KB, complete.');
        CLI::write($b['uploads'] ? 'Uploaded files: ' . $b['uploads'] : 'There are no uploaded files yet.');

        return EXIT_SUCCESS;
    }
}
