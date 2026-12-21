<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use Throwable;

/**
 * PDO wrapper that transparently resolves table-name casing differences
 * (e.g., Windows lowercase exports imported onto case-sensitive Linux MySQL).
 */
class CaseAwarePDO extends PDO
{
    /** @var array<string, string> Map of lowercase table name => actual DB table name */
    private array $tableMap = [];

    private bool $tableMapLoaded = false;

    private string $driverName = '';

    /** @var array<string, bool> SQL keywords never rewritten as table identifiers */
    private const RESERVED_KEYWORDS = [
        'select' => true, 'from' => true, 'where' => true, 'join' => true, 'inner' => true,
        'left' => true, 'right' => true, 'cross' => true, 'outer' => true, 'on' => true,
        'using' => true, 'insert' => true, 'into' => true, 'values' => true, 'update' => true,
        'set' => true, 'delete' => true, 'create' => true, 'alter' => true, 'drop' => true,
        'table' => true, 'if' => true, 'not' => true, 'exists' => true, 'null' => true,
        'and' => true, 'or' => true, 'in' => true, 'is' => true, 'like' => true, 'as' => true,
        'order' => true, 'by' => true, 'group' => true, 'having' => true, 'limit' => true,
        'offset' => true, 'asc' => true, 'desc' => true, 'distinct' => true, 'count' => true,
        'sum' => true, 'avg' => true, 'min' => true, 'max' => true, 'coalesce' => true,
        'case' => true, 'when' => true, 'then' => true, 'else' => true, 'end' => true,
        'union' => true, 'all' => true, 'primary' => true, 'key' => true, 'foreign' => true,
        'references' => true, 'index' => true, 'unique' => true, 'default' => true,
        'database' => true, 'schema' => true, 'show' => true, 'describe' => true,
        'explain' => true, 'begin' => true, 'commit' => true, 'rollback' => true,
        'transaction' => true, 'truncate' => true, 'rename' => true, 'to' => true,
    ];

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn, $username, $password, $options);
        $this->driverName = strtolower(explode(':', $dsn, 2)[0]);
    }

    /**
     * @param string $query
     * @param array<int|string, mixed> $options
     * @return \PDOStatement|false
     */
    #[\ReturnTypeWillChange]
    public function prepare($query, $options = [])
    {
        $sql = (string) $query;
        return $this->executeWithCaseFallback(
            $sql,
            function (string $rewritten) use ($options) {
                return parent::prepare($rewritten, is_array($options) ? $options : []);
            }
        );
    }

    /**
     * @param string $statement
     * @return int|false
     */
    #[\ReturnTypeWillChange]
    public function exec($statement)
    {
        $sql = (string) $statement;
        $result = $this->executeWithCaseFallback(
            $sql,
            function (string $rewritten) {
                return parent::exec($rewritten);
            }
        );
        if ($this->isDdlStatement($sql)) {
            $this->tableMapLoaded = false;
        }
        return $result;
    }

    /**
     * Rewrite table identifiers in SQL to match the connected database's actual table casing.
     */
    public function rewriteSql(string $sql): string
    {
        $this->ensureTableMap();
        if ($this->tableMap === []) {
            return $sql;
        }

        $out = '';
        $len = strlen($sql);
        $i = 0;
        $prevWordUpper = '';
        $afterDot = false;

        while ($i < $len) {
            $ch = $sql[$i];

            // Single- or double-quoted string literals (preserve contents verbatim)
            if ($ch === "'" || $ch === '"') {
                $end = $this->scanQuotedLiteral($sql, $i, $len, $ch);
                $out .= substr($sql, $i, $end - $i);
                $i = $end;
                $prevWordUpper = '';
                $afterDot = false;
                continue;
            }

            // Line comments (-- ... or # ...)
            if ($ch === '#' || ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-')) {
                $nl = strpos($sql, "\n", $i);
                $end = $nl === false ? $len : $nl + 1;
                $out .= substr($sql, $i, $end - $i);
                $i = $end;
                $afterDot = false;
                continue;
            }

            // Block comments (/* ... */)
            if ($ch === '/' && $i + 1 < $len && $sql[$i + 1] === '*') {
                $close = strpos($sql, '*/', $i + 2);
                $end = $close === false ? $len : $close + 2;
                $out .= substr($sql, $i, $end - $i);
                $i = $end;
                $afterDot = false;
                continue;
            }

            // Named parameter placeholders (:param)
            if ($ch === ':' && $i + 1 < $len && (ctype_alpha($sql[$i + 1]) || $sql[$i + 1] === '_')) {
                $j = $this->scanIdentifierEnd($sql, $i + 1, $len);
                $out .= substr($sql, $i, $j - $i);
                $i = $j;
                $prevWordUpper = '';
                $afterDot = false;
                continue;
            }

            // Backtick-quoted identifier (`ident`)
            if ($ch === '`') {
                $close = strpos($sql, '`', $i + 1);
                if ($close === false) {
                    $out .= substr($sql, $i);
                    break;
                }
                $ident = substr($sql, $i + 1, $close - $i - 1);
                $resolved = $this->resolveIdentifier($ident, $afterDot, $prevWordUpper);
                $out .= '`' . $resolved . '`';
                $i = $close + 1;
                $prevWordUpper = strtoupper($ident);
                $afterDot = false;
                continue;
            }

            // Unquoted identifier
            if (ctype_alpha($ch) || $ch === '_') {
                $j = $this->scanIdentifierEnd($sql, $i + 1, $len);
                $ident = substr($sql, $i, $j - $i);
                $out .= $this->resolveIdentifier($ident, $afterDot, $prevWordUpper);
                $i = $j;
                $prevWordUpper = strtoupper($ident);
                $afterDot = false;
                continue;
            }

            if ($ch === '.') {
                $out .= '.';
                $afterDot = true;
                $i++;
                continue;
            }

            if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r") {
                $ws = strspn($sql, " \t\n\r", $i);
                $out .= substr($sql, $i, $ws);
                $i += $ws;
                continue;
            }

            $out .= $ch;
            $prevWordUpper = '';
            $afterDot = false;
            $i++;
        }

        return $out;
    }

    /**
     * @param callable(string): mixed $executor
     * @return mixed
     */
    private function executeWithCaseFallback(string $sql, callable $executor)
    {
        $rewritten = $this->rewriteSql($sql);

        try {
            return $executor($rewritten);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }

            $this->loadTableMap(true);
            $retried = $this->rewriteSql($sql);
            if ($retried === $rewritten) {
                throw $e;
            }

            return $executor($retried);
        }
    }

    private function resolveIdentifier(string $ident, bool $afterDot, string $prevWordUpper): string
    {
        if ($afterDot || $prevWordUpper === 'AS') {
            return $ident;
        }

        $lower = strtolower($ident);
        if (isset(self::RESERVED_KEYWORDS[$lower])) {
            return $ident;
        }

        return $this->tableMap[$lower] ?? $ident;
    }

    private function ensureTableMap(): void
    {
        if (!$this->tableMapLoaded) {
            $this->loadTableMap(false);
        }
    }

    private function loadTableMap(bool $force): void
    {
        if ($this->tableMapLoaded && !$force) {
            return;
        }

        $this->tableMapLoaded = true;
        $this->tableMap = [];

        $metadataSql = Database::getTableListSql($this->driverName);
        if ($metadataSql === null) {
            return;
        }

        try {
            $stmt = parent::query($metadataSql);
            if ($stmt === false) {
                return;
            }

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $actual = (string) ($row['table_name'] ?? '');
                if ($actual !== '' && preg_match('/^[A-Za-z0-9_]+$/', $actual) === 1) {
                    $this->tableMap[strtolower($actual)] = $actual;
                }
            }
        } catch (Throwable $e) {
            error_log('CaseAwarePDO table map warning: ' . $e->getMessage());
        }
    }

    private function scanQuotedLiteral(string $sql, int $start, int $len, string $quote): int
    {
        $i = $start + 1;
        while ($i < $len) {
            $ch = $sql[$i];
            if ($ch === '\\') {
                $i += 2;
                continue;
            }
            if ($ch === $quote) {
                if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                    $i += 2;
                    continue;
                }
                return $i + 1;
            }
            $i++;
        }
        return $len;
    }

    private function scanIdentifierEnd(string $sql, int $start, int $len): int
    {
        $j = $start;
        while ($j < $len && (ctype_alnum($sql[$j]) || $sql[$j] === '_')) {
            $j++;
        }
        return $j;
    }

    private function isDdlStatement(string $sql): bool
    {
        return preg_match('/^\s*(?:CREATE|ALTER|DROP|RENAME|USE)\b/i', $sql) === 1;
    }
}
