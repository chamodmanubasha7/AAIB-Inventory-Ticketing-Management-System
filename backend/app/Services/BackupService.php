<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Copies of the database and of the uploaded files in writable/backups, which no browser can reach.
 * Names: aaib-20270131-021500.sql (made by a person) and aaib-auto-... (made by the scheduler).
 * Only automatic copies are removed after a time.
 */
class BackupService extends BaseService
{
    /** Restored here for a check. The name is fixed, so a check can never touch the real data. */
    public const CHECK_DATABASE = 'aaib_test_restore';

    /** Automatic copies that always stay, however old they are */
    private const KEEP_AT_LEAST = 3;

    private const NAME = '/^aaib-(auto-)?\d{8}-\d{6}\.sql$/D';

    public function __construct(private readonly string $folder = WRITEPATH . 'backups')
    {
        parent::__construct();
    }

    public function directory(): string
    {
        $dir = $this->folder . DIRECTORY_SEPARATOR;
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    /**
     * Saves the database and the uploaded files, and checks the result.
     *
     * @return array{file:string,tables:int,bytes:int,uploads:?string}
     */
    public function create(bool $automatic = false): array
    {
        $base = $this->directory() . 'aaib-' . ($automatic ? 'auto-' : '') . date('Ymd-His');
        $file = $base . '.sql';
        try {
            $this->client('mysqldump', $this->db, ['--single-transaction', '--routines', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file=' . $file, $this->db->database]);
            $tables = $this->verify($file);
            if ($tables !== ($now = count($this->tables($this->db)))) {
                throw new \RuntimeException("The copy has {$tables} of {$now} tables.");
            }
        } catch (\Throwable $e) {
            if (is_file($file)) {
                unlink($file);
            }

            throw $e;
        }
        chmod($file, 0640);

        return ['file' => $file, 'tables' => $tables, 'bytes' => (int) filesize($file), 'uploads' => $this->uploads($base . '-uploads.tar.gz')];
    }

    /** Returns the number of tables. mysqldump writes the last line only when it reached the end. */
    public function verify(string $file): int
    {
        $h = is_file($file) ? fopen($file, 'rb') : false;
        if (! $h) {
            throw new \RuntimeException('The backup file was not found.');
        }
        $tables = 0;
        $last   = '';
        while (($line = fgets($h)) !== false) {
            $tables += (int) str_starts_with($line, 'CREATE TABLE ');
            $last = trim($line) === '' ? $last : $line;
        }
        fclose($h);
        if (! str_starts_with($last, '-- Dump completed') || $tables === 0) {
            throw new \RuntimeException('The backup file is not complete.');
        }

        return $tables;
    }

    /** Full path of a backup by its name; without a name the newest one. */
    public function find(?string $name = null): string
    {
        $all  = $this->all();
        $name = $name === null ? end($all) : basename($name);
        if (! $name || ! in_array($name, $all, true)) {
            throw new \RuntimeException('There is no such backup in writable/backups.');
        }

        return $this->directory() . $name;
    }

    /** @return list<string> names of the database copies, oldest first */
    public function all(): array
    {
        $names = array_values(preg_grep(self::NAME, scandir($this->directory())));
        usort($names, static fn ($a, $b) => substr($a, -19) <=> substr($b, -19));

        return $names;
    }

    /** Removes automatic copies after the time chosen in the settings. */
    public function cleanUp(): int
    {
        $before = date('Ymd-His', time() - DAY * max(1, (int) service('settings')->get('backup_keep_days')));
        $auto   = array_values(array_filter($this->all(), static fn ($n) => str_starts_with($n, 'aaib-auto-')));
        $n      = 0;
        foreach (array_slice($auto, 0, max(0, count($auto) - self::KEEP_AT_LEAST)) as $name) {
            if (substr($name, -19, 15) < $before) {
                foreach ([$name, substr($name, 0, -4) . '-uploads.tar.gz'] as $old) {
                    if (is_file($this->directory() . $old)) {
                        unlink($this->directory() . $old);
                    }
                }
                $n++;
            }
        }

        return $n;
    }

    /**
     * Restores a copy into the separate database and compares it with the current one.
     *
     * @return array<string,array{0:?int,1:?int,2:bool}> table => rows in the copy, rows now, same content
     */
    public function test(string $file): array
    {
        $this->verify($file);
        $db = $this->checkConnection();
        try {
            $this->import($file, $db);
            $out = [];
            $a   = $this->tables($db);
            $b   = $this->tables($this->db);
            foreach (array_unique([...$a, ...$b]) as $t) {
                $rows = static fn (BaseConnection $c, array $has) => in_array($t, $has, true) ? $c->table($t)->countAllResults() : null;
                $sum  = static fn (BaseConnection $c) => $c->query('CHECKSUM TABLE ' . $c->escapeIdentifiers($t))->getRow()->Checksum;
                $r    = [$rows($db, $a), $rows($this->db, $b)];
                $out[$t] = [...$r, $r[0] !== null && $r[0] === $r[1] && $sum($db) === $sum($this->db)];
            }
            ksort($out);

            return $out;
        } finally {
            $db->query('DROP DATABASE IF EXISTS `' . self::CHECK_DATABASE . '`');
            $db->close();
        }
    }

    /** Replaces the current data by a copy. The present state is saved first; a new server has none yet. */
    public function restore(string $file): ?string
    {
        $this->verify($file);
        $safety = $this->tables($this->db) ? $this->create()['file'] : null;
        $this->import($file, $this->db);

        return $safety;
    }

    private function import(string $file, BaseConnection $db): void
    {
        $this->client('mysql', $db, ['--default-character-set=utf8mb4', $db->database], $file);
    }

    /** A connection to the empty check database, which nothing else uses. */
    private function checkConnection(): BaseConnection
    {
        if ($this->db->database === self::CHECK_DATABASE) {
            throw new \RuntimeException('The check database cannot be the active one.');
        }
        $params = ['database' => '', 'hostname' => $this->db->hostname, 'port' => $this->db->port, 'username' => $this->db->username, 'password' => $this->db->password] + config('Database')->default;
        $server = Database::connect($params, false);
        $server->query('DROP DATABASE IF EXISTS `' . self::CHECK_DATABASE . '`');
        $server->query('CREATE DATABASE `' . self::CHECK_DATABASE . '` CHARACTER SET utf8mb4');
        $server->close();

        return Database::connect(['database' => self::CHECK_DATABASE] + $params, false);
    }

    /** @return list<string> */
    private function tables(BaseConnection $db): array
    {
        return array_column($db->query("SELECT table_name t FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'", [$db->database])->getResultArray(), 't');
    }

    private function uploads(string $archive): ?string
    {
        $files = array_diff(scandir(WRITEPATH . 'uploads') ?: [], ['.', '..', 'index.html']);
        if (! $files) {
            return null;
        }
        $this->execute(['tar', '--create', '--gzip', '--file=' . $archive, '--directory=' . WRITEPATH, 'uploads']);
        chmod($archive, 0640);

        return $archive;
    }

    /** The password goes through the environment, so that it is not visible in the process list. */
    private function client(string $program, BaseConnection $db, array $arguments, ?string $input = null): void
    {
        $this->execute([$program, '--host=' . $db->hostname, '--port=' . $db->port, '--user=' . $db->username, ...$arguments], ['MYSQL_PWD' => $db->password], $input);
    }

    private function execute(array $command, array $environment = [], ?string $input = null): void
    {
        $errors  = tmpfile();
        $process = @proc_open($command, [0 => ['file', $input ?? '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => $errors], $pipes, null, $environment + getenv());
        if (! is_resource($process)) {
            throw new \RuntimeException("{$command[0]} was not found.");
        }
        $code = proc_close($process);
        rewind($errors);
        $text = trim(stream_get_contents($errors));
        if ($code !== 0) {
            throw new \RuntimeException("{$command[0]} failed: " . mb_substr($text, 0, 300));
        }
    }
}
