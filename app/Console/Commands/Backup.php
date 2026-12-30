<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes the whole database to one file that phpMyAdmin can import. deploy/install.sh runs it before every update.
 * It uses only the database connection, so it works on hosting without mysqldump.
 */
class Backup extends Command
{
    private const KEEP = 5;

    protected $signature = 'teams:backup';

    protected $description = 'Saves a copy of the database in storage/app/private/backups';

    public function handle(): int
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Only MySQL and MariaDB databases can be backed up here.');

            return self::FAILURE;
        }
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
            throw new RuntimeException("Could not create $dir");
        }
        $file = $dir.'/teams-'.now(config('teams.timezone'))->format('Y-m-d-His').'.sql.gz';
        umask(0077); // it holds everything, so only this account may read it
        $rows = $this->write("$file.part");
        rename("$file.part", $file);
        foreach (array_slice(array_reverse(glob("$dir/teams-*.sql.gz") ?: []), self::KEEP) as $old) {
            unlink($old);
        }
        $this->line("$file ($rows rows)");

        return self::SUCCESS;
    }

    private function write(string $file): int
    {
        $out = gzopen($file, 'wb6') ?: throw new RuntimeException("Could not write $file");
        $put = function (string $s) use ($out) {
            if (gzwrite($out, $s) !== strlen($s)) {
                throw new RuntimeException('The backup could not be written. Is the disk full?');
            }
        };
        $pdo = DB::connection()->getPdo();
        $name = fn (string $n) => '`'.str_replace('`', '``', $n).'`';
        $total = 0;
        $put("-- Meriity Teams, ".now()->toDateTimeString()." UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->beginTransaction(); // every table as it was at the same moment
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_NUM) as [$table]) {
            $put("\nDROP TABLE IF EXISTS {$name($table)};\n".$pdo->query("SHOW CREATE TABLE {$name($table)}")->fetch(\PDO::FETCH_NUM)[1].";\n");
            $n = 0;
            foreach ($pdo->query("SELECT * FROM {$name($table)}", \PDO::FETCH_ASSOC) as $row) {
                $values = implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row));
                $put(($n % 100 ? ",\n" : ($n ? ";\n" : '')."INSERT INTO {$name($table)} (".implode(',', array_map($name, array_keys($row))).") VALUES\n")."($values)");
                $n++;
            }
            $put($n ? ";\n" : '');
            $total += $n;
        }
        $pdo->commit();
        $put("\nSET FOREIGN_KEY_CHECKS=1;\n");
        if (! gzclose($out)) {
            throw new RuntimeException('The backup could not be finished. Is the disk full?');
        }

        return $total;
    }
}
