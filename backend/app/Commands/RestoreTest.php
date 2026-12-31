<?php

namespace App\Commands;

use App\Services\BackupService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class RestoreTest extends BaseCommand
{
    protected $group       = 'AAIB';
    protected $name        = 'aaib:restore-test';
    protected $description = 'Restores a backup into a separate database, compares it with the current data and removes that database again.';
    protected $usage       = 'aaib:restore-test [file name]';
    protected $arguments   = ['file' => 'Name of a file in writable/backups; the newest one when empty'];

    public function run(array $params)
    {
        try {
            $file = service('backup')->find($params[0] ?? null);
            CLI::write('Restoring ' . basename($file) . ' into the separate database ' . BackupService::CHECK_DATABASE . ' ...');
            $result = service('backup')->test($file);
        } catch (\Throwable $e) {
            CLI::error('The test failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        $same    = count(array_filter($result, static fn ($r) => $r[2]));
        $changed = array_filter($result, static fn ($r) => ! $r[2]);
        if ($changed) {
            CLI::table(array_map(static fn ($t, $r) => [$t, $r[0] ?? 'missing', $r[1] ?? 'missing'], array_keys($changed), $changed), ['Table that differs', 'Rows in the backup', 'Rows now']);
        }
        CLI::write("The backup can be restored. {$same} of " . count($result) . ' tables are identical to the current data.', 'green');
        if ($changed) {
            CLI::write('Differences are normal when people worked with the system after the backup.');
        }

        return EXIT_SUCCESS;
    }
}
