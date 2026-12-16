<?php

namespace App\Support\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Dump & restore MySQL memakai PHP (Slice 11B, keputusan 3a; tanpa mysqldump).
 *
 * Satu pernyataan SQL per baris (nilai di-escape PDO::quote, termasuk baris baru), jadi restore cukup
 * menjalankan baris demi baris. Dump dibaca dalam satu transaksi REPEATABLE READ agar konsisten.
 */
final class DatabaseDumper
{
    private const ROWS_PER_INSERT = 200;

    /** @return array<string, int> jumlah baris per tabel */
    public function dump(string $target, ?string $connection = null): array
    {
        $db = DB::connection($connection);
        $this->assertMysql($db);

        $out = fopen($target, 'wb');
        if ($out === false) {
            throw new RuntimeException('Tidak bisa menulis dump database.');
        }

        $counts = [];
        $pdo = $db->getPdo();
        $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->statement('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        try {
            fwrite($out, '-- Nayla Service backup '.now()->toIso8601String()."\n");
            fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");

            foreach ($this->tables($db) as $table) {
                $quoted = '`'.str_replace('`', '``', $table).'`';
                $create = (array) $db->selectOne("SHOW CREATE TABLE {$quoted}");
                $ddl = (string) ($create['Create Table'] ?? array_values($create)[1]);

                fwrite($out, "DROP TABLE IF EXISTS {$quoted};\n");
                fwrite($out, str_replace(["\r\n", "\n"], ' ', $ddl).";\n");

                $counts[$table] = 0;
                // Kolom generated dihitung ulang database; mengisinya ditolak MariaDB/MySQL saat restore.
                $generated = array_flip($this->generatedColumns($db, $table));
                // Tanpa buffer: baris dibaca bertahap, tabel besar tidak dimuat sekaligus ke memori.
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $statement = $pdo->query("SELECT * FROM {$quoted}", PDO::FETCH_ASSOC);
                $buffer = [];
                $columns = null;
                foreach ($statement as $row) {
                    $row = array_diff_key($row, $generated);
                    $columns ??= '('.implode(',', array_map(fn ($c) => '`'.str_replace('`', '``', $c).'`', array_keys($row))).')';
                    $buffer[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                    $counts[$table]++;
                    if (count($buffer) === self::ROWS_PER_INSERT) {
                        fwrite($out, "INSERT INTO {$quoted} {$columns} VALUES ".implode(',', $buffer).";\n");
                        $buffer = [];
                    }
                }
                if ($buffer !== []) {
                    fwrite($out, "INSERT INTO {$quoted} {$columns} VALUES ".implode(',', $buffer).";\n");
                }
                $statement->closeCursor();
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }

            fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $db->statement('COMMIT');
            fclose($out);
        }

        return $counts;
    }

    public function restore(string $source, string $connection): int
    {
        $db = DB::connection($connection);
        $this->assertMysql($db);

        $in = fopen($source, 'rb');
        if ($in === false) {
            throw new RuntimeException('Tidak bisa membaca dump database.');
        }

        $pdo = $db->getPdo();
        $executed = 0;
        try {
            while (($line = fgets($in)) !== false) {
                $line = rtrim($line, "\r\n");
                if ($line === '' || str_starts_with($line, '--')) {
                    continue;
                }
                $pdo->exec($line);
                $executed++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            fclose($in);
        }

        return $executed;
    }

    /** @return list<string> */
    private function tables(Connection $db): array
    {
        return array_map(
            fn ($row) => (string) array_values((array) $row)[0],
            $db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")
        );
    }

    /** @return list<string> */
    private function generatedColumns(Connection $db, string $table): array
    {
        // MySQL: "VIRTUAL/STORED GENERATED"; MariaDB: juga "PERSISTENT GENERATED". DEFAULT_GENERATED bukan kolom generated.
        return array_map(
            fn ($row) => (string) $row->name,
            $db->select(
                "SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA REGEXP 'VIRTUAL|STORED|PERSISTENT'",
                [$table]
            )
        );
    }

    private function assertMysql(Connection $db): void
    {
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup hanya mendukung MySQL/MariaDB.');
        }
    }
}
