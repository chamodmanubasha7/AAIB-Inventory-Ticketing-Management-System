<?php

namespace App\Commands;

use App\Services\SchedulerService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class Schedule extends BaseCommand
{
    protected $group       = 'AAIB';
    protected $name        = 'aaib:schedule';
    protected $description = 'Runs the automatic jobs that are due: reminders, warnings and e-mails. The app container starts it every minute.';
    protected $options     = ['--all' => 'Run every job now, also those that are not due yet'];

    public function run(array $params)
    {
        // The container starts this before a new installation has its tables.
        if (! db_connect()->tableExists('scheduled_notification_logs')) {
            CLI::write('The database is not ready yet. Run "php spark migrate" first.');

            return EXIT_SUCCESS;
        }
        $all    = array_key_exists('all', $params) || CLI::getOption('all') !== null;
        $result = service('scheduler')->run($all, $all ? 'manual' : 'scheduler');
        if ($result === null) {
            CLI::write('Another run is still busy.');

            return EXIT_SUCCESS;
        }
        $failed = false;
        foreach ($result as $job => $text) {
            CLI::write(date('Y-m-d H:i:s ') . SchedulerService::JOBS[$job][0] . ': ' . $text);
            $failed = $failed || str_starts_with($text, 'failed');
        }

        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
