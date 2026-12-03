<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Génère une sauvegarde SQL compressée (.sql.gz) 100 % en PHP (PDO),
 * compatible hébergement mutualisé LWS (même sans exec()/mysqldump).
 */
class DatabaseBackupService
{
    public function buildSqlDump(): string
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();

        $out = [];
        $out[] = '-- MboaCar Database Backup';
        $out[] = '-- Generated at: '.now()->toIso8601String();
        $out[] = '-- Driver: '.$driver;
        $out[] = '';

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $out[] = 'SET NAMES utf8mb4;';
            $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $out[] = 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
            $out[] = 'START TRANSACTION;';
            $out[] = '';

            $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $row) {
                $table = (string) $row[0];
                $quotedTable = '`'.str_replace('`', '``', $table).'`';

                $createRow = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM);
                $createSql = $createRow[1] ?? null;
                if (! $createSql) {
                    continue;
                }

                $out[] = "-- Structure de la table {$quotedTable}";
                $out[] = "DROP TABLE IF EXISTS {$quotedTable};";
                $out[] = $createSql.';';
                $out[] = '';

                $this->appendTableRows($pdo, $table, $quotedTable, $out);
            }

            $out[] = 'COMMIT;';
            $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
        } else {
            // SQLite (tests automatisés / dev local)
            $out[] = 'PRAGMA foreign_keys=OFF;';
            $out[] = 'BEGIN TRANSACTION;';
            $out[] = '';

            $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tables as $t) {
                $table = (string) $t['name'];
                $quotedTable = '"'.str_replace('"', '""', $table).'"';

                $out[] = "-- Table {$table}";
                $out[] = "DROP TABLE IF EXISTS {$quotedTable};";
                if (! empty($t['sql'])) {
                    $out[] = $t['sql'].';';
                }
                $out[] = '';

                $this->appendTableRows($pdo, $table, $quotedTable, $out, '"');
            }

            $out[] = 'COMMIT;';
            $out[] = 'PRAGMA foreign_keys=ON;';
        }

        return implode("\n", $out)."\n";
    }

    public function buildGzippedDump(): string
    {
        $sql = $this->buildSqlDump();
        $gz = gzencode($sql, 6);

        return is_string($gz) ? $gz : $sql;
    }

    public function streamDownload(): StreamedResponse
    {
        $filename = 'mboacar-backup-'.now()->format('Ymd-His').'.sql.gz';
        $payload = $this->buildGzippedDump();

        return response()->streamDownload(function () use ($payload): void {
            echo $payload;
        }, $filename, [
            'Content-Type' => 'application/gzip',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Enregistre une sauvegarde compressée hors webroot (storage/app/private/backups)
     * avec rotation automatique (supprime les archives plus vieilles que $keepDays jours).
     *
     * @return array{path: string, size_bytes: int, pruned: int}
     */
    public function saveRotatedBackup(int $keepDays = 14): array
    {
        $dir = 'backups';
        $filename = 'mboacar-backup-'.now()->format('Ymd-His').'.sql.gz';
        $path = "{$dir}/{$filename}";

        $payload = $this->buildGzippedDump();
        Storage::disk('local')->put($path, $payload);

        $pruned = 0;
        $cutoff = now()->subDays(max(1, $keepDays))->getTimestamp();
        foreach (Storage::disk('local')->files($dir) as $existing) {
            if (! str_ends_with($existing, '.sql.gz')) {
                continue;
            }
            if (Storage::disk('local')->lastModified($existing) < $cutoff) {
                Storage::disk('local')->delete($existing);
                $pruned++;
            }
        }

        return [
            'path' => $path,
            'size_bytes' => strlen($payload),
            'pruned' => $pruned,
        ];
    }

    private function appendTableRows(PDO $pdo, string $table, string $quotedTable, array &$out, string $colQuote = '`'): void
    {
        $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
        if (! $stmt) {
            return;
        }

        $batch = [];
        $columnsSql = null;

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columnsSql === null) {
                $cols = array_map(
                    fn ($col) => $colQuote.str_replace($colQuote, $colQuote.$colQuote, (string) $col).$colQuote,
                    array_keys($row)
                );
                $columnsSql = '('.implode(', ', $cols).')';
            }

            $values = [];
            foreach ($row as $val) {
                if ($val === null) {
                    $values[] = 'NULL';
                } elseif (is_bool($val)) {
                    $values[] = $val ? '1' : '0';
                } elseif (is_int($val) || is_float($val)) {
                    $values[] = (string) $val;
                } else {
                    $values[] = $pdo->quote((string) $val);
                }
            }

            $batch[] = '('.implode(', ', $values).')';

            if (count($batch) >= 200) {
                $out[] = "INSERT INTO {$quotedTable} {$columnsSql} VALUES\n".implode(",\n", $batch).';';
                $batch = [];
            }
        }

        if (! empty($batch) && $columnsSql !== null) {
            $out[] = "INSERT INTO {$quotedTable} {$columnsSql} VALUES\n".implode(",\n", $batch).';';
            $out[] = '';
        }
    }
}
