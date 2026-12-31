<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Throwable;

/** Shared plumbing for services: transactions, row locks, numbering, and the parts that all figures have in common. */
abstract class BaseService
{
    protected BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    private static int $depth = 0;

    /**
     * Runs $work in a database transaction and rolls everything back when it throws.
     *
     * READ COMMITTED: whoever waited for a lock then sees what the other person has just saved. With the default
     * of MySQL, a check such as "is there an open transfer already?" would still see the state from before the wait.
     *
     * @template T
     * @param callable():T $work
     * @return T
     */
    protected function transaction(callable $work): mixed
    {
        if (self::$depth === 0) {
            $this->db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
        $this->db->transBegin();
        self::$depth++;
        try {
            $result = $work();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('The database transaction failed.');
            }
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            $this->db->resetTransStatus();

            throw $e;
        } finally {
            self::$depth--;
        }
    }

    /** Reads one row and locks it until the surrounding transaction ends. */
    protected function lock(string $table, int $id, string $label = 'Record'): array
    {
        $row = $this->db->query('SELECT * FROM ' . $this->db->escapeIdentifiers($table) . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
        if (! $row) {
            throw new BusinessException($label . ' was not found.');
        }

        return $row;
    }

    protected function insert(string $table, array $data): int
    {
        $this->db->table($table)->insert($data);

        return (int) $this->db->insertID();
    }

    protected function update(string $table, int $id, array $data): void
    {
        $this->db->table($table)->where('id', $id)->update($data);
    }

    /** Next reference such as TKT-2026-00012. Concurrent callers never get the same number. */
    public function nextNumber(string $prefix, bool $yearly = true): string
    {
        $name = $yearly ? $prefix . '-' . date('Y') : $prefix;
        $this->db->query('INSERT INTO number_sequences (name, last_number) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)', [$name]);
        $n = (int) $this->db->query('SELECT LAST_INSERT_ID() AS n')->getRow()->n;

        return $name . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }

    /** Limits figures to the branches the user may see. */
    protected function scoped(BaseBuilder $b, string $column): BaseBuilder
    {
        $scope = service('auth')->branchScope();

        return $scope === null ? $b : $b->where($column, $scope);
    }

    /**
     * Chart data with one value for each month from $from to $to.
     *
     * @param array<string,array<string,int|float|string>> $series  name => month (2026-05) => value
     * @param int|null                                     $missing value of a month without data
     */
    protected function byMonth(string $from, string $to, array $series, ?int $missing = 0): array
    {
        $labels = [];
        $out    = array_fill_keys(array_keys($series), []);
        for ($t = strtotime(substr($from, 0, 7) . '-01'); date('Y-m', $t) <= substr($to, 0, 7); $t = strtotime('+1 month', $t)) {
            $labels[] = date('M Y', $t);
            foreach ($series as $name => $values) {
                $value        = $values[date('Y-m', $t)] ?? null;
                $out[$name][] = $value === null ? $missing : $value + 0; // the database sends numbers as text
            }
        }

        return ['labels' => $labels, 'series' => $out];
    }

    protected function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    protected function userId(): int
    {
        return (int) service('auth')->id();
    }

    protected function fail(string $message): never
    {
        throw new BusinessException($message);
    }

    protected function requireText(?string $text, string $message): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            $this->fail($message);
        }

        return $text;
    }
}
