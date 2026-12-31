<?php

/**
 * One of several processes that do the same thing at the same moment.
 * Started by InventoryWorkflowTest: php concurrent_worker.php <user> <start time> <service> <method> <arguments as JSON>
 */
define('HOMEPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
chdir(HOMEPATH);
require HOMEPATH . 'vendor/codeigniter4/framework/system/Test/bootstrap.php';

[, $user, $start, $service, $method, $arguments] = $argv;
$db = config('Database');
$db->tests['database'] = getenv('AAIB_TEST_DB') ?: $db->tests['database'];
helper('ui');
$row = db_connect()->table('users')->where('id', $user)->get()->getRowArray();
$_SESSION = ['user_id' => (int) $row['id'], 'auth_mark' => hash('sha256', 'aaib|' . $row['password_hash'])];
\Config\Services::injectMock('session', new \CodeIgniter\Test\Mock\MockSession(new \CodeIgniter\Session\Handlers\ArrayHandler(config('Session'), '127.0.0.1'), config('Session')));
service($service);
time_sleep_until((float) $start);
try {
    service($service)->{$method}(...json_decode($arguments, true));
    echo 'done';
} catch (\App\Exceptions\BusinessException $e) {
    echo 'refused: ' . $e->getMessage();
}
