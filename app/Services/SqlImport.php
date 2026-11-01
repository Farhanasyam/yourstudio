<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Runs an uploaded .sql file of data changes (e.g. database/sql/harga_barang_2026_11.sql).
 *
 * Only plain data statements on the item tables are allowed: INSERT / UPDATE (and DELETE on
 * item_shopee_prices), which may read only those tables. Anything else (DROP, other tables
 * such as users, file access, ...) rejects the whole file before anything runs. All statements
 * run in one transaction: if one fails, nothing is changed. A dry run rolls back at the end.
 */
class SqlImport
{
    /** Tables a file may change, and the statements allowed on each */
    public const TABLES = [
        'items' => ['INSERT', 'UPDATE'],
        'item_shopee_prices' => ['INSERT', 'UPDATE', 'DELETE'],
        'categories' => ['INSERT', 'UPDATE'],
        'suppliers' => ['INSERT', 'UPDATE'],
    ];

    public const MAX_STATEMENTS = 5000;

    /** Columns a file may not name at all */
    private const PROTECTED_COLUMNS = ['stock_quantity'];

    /** Words that have no place in a data change (checked outside quoted text) */
    private const FORBIDDEN = [
        'DROP', 'ALTER', 'TRUNCATE', 'CREATE', 'RENAME', 'GRANT', 'REVOKE', 'LOAD', 'LOAD_FILE', 'OUTFILE', 'DUMPFILE', 'INFILE',
        'SLEEP', 'BENCHMARK', 'CALL', 'LOCK', 'UNLOCK', 'HANDLER', 'PREPARE', 'EXECUTE', 'DEALLOCATE', 'SHUTDOWN', 'KILL',
        'USE', 'SHOW', 'DESCRIBE', 'BEGIN', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'TRANSACTION',
        'INFORMATION_SCHEMA', 'PERFORMANCE_SCHEMA', 'MYSQL', 'SYS',
    ];

    /**
     * Split SQL text into statements, without comments. Quoted text may contain ; and --.
     *
     * @return string[]
     */
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql); // UTF-8 BOM
        $statements = [];
        $current = '';
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            // Quoted text: copy as is up to the closing quote ('' or \' inside does not close it)
            if ($c === "'" || $c === '"' || $c === '`') {
                $j = $i + 1;
                while ($j < $len) {
                    if ($sql[$j] === '\\' && $c !== '`') { $j += 2; continue; }
                    if ($sql[$j] === $c) {
                        if (($sql[$j + 1] ?? '') === $c) { $j += 2; continue; }
                        break;
                    }
                    $j++;
                }
                if ($j >= $len) {
                    throw new RuntimeException('Ada tanda kutip yang tidak ditutup.');
                }
                $current .= substr($sql, $i, $j - $i + 1);
                $i = $j;
                continue;
            }
            // Comments: -- and # to the end of the line, /* ... */ (also MySQL's /*! ... */, which is not run)
            if (($c === '-' && $next === '-') || $c === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $len : $end;
                $current .= ' ';
                continue;
            }
            if ($c === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    throw new RuntimeException('Ada komentar /* yang tidak ditutup.');
                }
                $i = $end + 1;
                $current .= ' ';
                continue;
            }
            if ($c === ';') {
                if (trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
                continue;
            }
            $current .= $c;
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }

        return $statements;
    }

    /**
     * Why a statement may not run, or null when it may.
     *
     * @param string[] $allTables every table in the database
     */
    public static function problem(string $statement, array $allTables): ?string
    {
        if (!preg_match('/^(INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM)\s+`?(\w+)`?/i', $statement, $m)) {
            return 'hanya INSERT, UPDATE atau DELETE yang boleh';
        }
        $verb = strtoupper(strtok($m[1], " \t\r\n"));
        $table = strtolower($m[2]);
        if (!isset(self::TABLES[$table])) {
            return "tabel {$table} tidak boleh diubah lewat impor";
        }
        if (!in_array($verb, self::TABLES[$table], true)) {
            return "{$verb} tidak boleh pada tabel {$table}";
        }

        // Look at the words outside quoted text
        $bare = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.|\"\")*\"/s", "''", $statement);
        foreach (self::FORBIDDEN as $word) {
            if (preg_match('/\b' . $word . '\b/i', $bare)) {
                return "perintah {$word} tidak boleh";
            }
        }
        // Stock only changes through stock in / adjustments / transfers, which write the kartu stok
        foreach (self::PROTECTED_COLUMNS as $column) {
            if (preg_match('/\b' . $column . '\b/i', $bare)) {
                return "kolom {$column} tidak boleh diubah lewat impor (pakai Barang Masuk atau Penyesuaian Stok)";
            }
        }
        // No other table of the database may be named anywhere (also not in a subquery or join)
        $named = array_map('strtolower', preg_split('/[^\w]+/', str_replace('`', ' ', $bare), -1, PREG_SPLIT_NO_EMPTY));
        foreach (array_intersect($named, array_map('strtolower', $allTables)) as $other) {
            if (!isset(self::TABLES[$other])) {
                return "tabel {$other} tidak boleh dipakai";
            }
        }

        return null;
    }

    /**
     * Check every statement, then run them all in one transaction.
     *
     * @return array{statements: int, changes: array<string, array<string, int>>}
     * @throws SqlImportException
     */
    public static function run(string $sql, bool $dryRun = false): array
    {
        try {
            $statements = self::split($sql);
        } catch (RuntimeException $e) {
            throw new SqlImportException($e->getMessage());
        }
        if (!$statements) {
            throw new SqlImportException('File tidak berisi perintah SQL.');
        }
        if (count($statements) > self::MAX_STATEMENTS) {
            throw new SqlImportException('Terlalu banyak perintah (maksimal ' . self::MAX_STATEMENTS . ').');
        }

        $allTables = Schema::getTableListing();
        foreach ($statements as $n => $statement) {
            if ($problem = self::problem($statement, $allTables)) {
                throw new SqlImportException("Perintah ke-" . ($n + 1) . " ditolak: {$problem}.", $n + 1, $statement);
            }
        }

        // Rows changed, per table and statement type
        $changes = [];
        DB::beginTransaction();
        try {
            foreach ($statements as $n => $statement) {
                preg_match('/^(INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM)\s+`?(\w+)`?/i', $statement, $m);
                $verb = strtoupper(strtok($m[1], " \t\r\n"));
                $table = strtolower($m[2]);
                try {
                    $rows = DB::affectingStatement($statement);
                } catch (\Throwable $e) {
                    throw new SqlImportException("Perintah ke-" . ($n + 1) . " gagal: " . self::shortError($e), $n + 1, $statement);
                }
                $changes[$table][$verb] = ($changes[$table][$verb] ?? 0) + $rows;
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['statements' => count($statements), 'changes' => $changes];
    }

    private static function shortError(\Throwable $e): string
    {
        $message = $e->getMessage();
        // "SQLSTATE[23000]: ...: 1062 Duplicate entry ... (Connection: mysql, SQL: ...)" -> without the SQL
        $message = preg_replace('/\s*\((?:Connection|SQL):.*$/s', '', $message);
        return mb_substr($message, 0, 300);
    }
}
