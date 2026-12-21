<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Core Database connection provider using PDO.
 */
class Database
{
    private static ?PDO $connection = null;

    /** @var array<string, array<string, mixed>> */
    private static array $schemaCache = [];

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            $config = require __DIR__ . '/../../config/database.php';

            $dsn = sprintf(
                '%s:host=%s;port=%d;dbname=%s;charset=%s',
                $config['driver'],
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );

            try {
                self::$connection = new CaseAwarePDO(
                    $dsn,
                    $config['username'],
                    $config['password'],
                    $config['options']
                );
            } catch (Throwable $e) {
                error_log('Database Connection Failure: ' . $e->getMessage());
                throw $e;
            }
        }

        return self::$connection;
    }

    public static function setConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
        self::$schemaCache = [];
    }

    /**
     * Determine whether a PDOException indicates a missing/case-mismatched table or column.
     */
    public static function isSchemaMismatchException(PDOException $e): bool
    {
        $code = (string) $e->getCode();
        if ($code === '42S02' || $code === '42S22') {
            return true;
        }

        $msg = strtolower($e->getMessage());
        return strpos($msg, 'base table or view not found') !== false
            || strpos($msg, 'unknown column') !== false
            || strpos($msg, 'no such table') !== false
            || strpos($msg, 'no such column') !== false
            || strpos($msg, "doesn't exist") !== false;
    }

    /**
     * Resolve actual database table names for logical table identifiers (handles lowercase Linux tables).
     *
     * @param string[] $logicalTables
     * @return array<string, string> Map of logical table name => actual safe SQL identifier
     */
    public static function resolveTableNames(PDO $db, array $logicalTables): array
    {
        $resolved = [];
        foreach ($logicalTables as $logical) {
            $resolved[$logical] = $logical;
        }

        if ($logicalTables === []) {
            return $resolved;
        }

        $driver = self::getDriverName($db);
        $cacheKey = self::getSchemaCacheKey($db, $driver) . ':tables:' . implode(',', $logicalTables);
        if (isset(self::$schemaCache[$cacheKey])) {
            return self::$schemaCache[$cacheKey];
        }

        $lowerMap = [];
        foreach ($logicalTables as $logical) {
            $lowerMap[strtolower($logical)] = $logical;
        }

        try {
            $baseSql = self::getTableListSql($driver);
            if ($baseSql !== null) {
                $placeholders = implode(', ', array_fill(0, count($lowerMap), '?'));
                $filterColumn = $driver === 'mysql' ? 'TABLE_NAME' : 'name';
                $stmt = $db->prepare($baseSql . " AND LOWER({$filterColumn}) IN ({$placeholders})");
                $stmt->execute(array_keys($lowerMap));
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $rows = [];
            }

            foreach ($rows as $row) {
                $actual = (string) ($row['table_name'] ?? '');
                $lower = strtolower($actual);
                if (isset($lowerMap[$lower]) && preg_match('/^[A-Za-z0-9_]+$/', $actual) === 1) {
                    $resolved[$lowerMap[$lower]] = $actual;
                }
            }
        } catch (Throwable $e) {
            error_log('Schema table resolution fallback warning: ' . $e->getMessage());
        }

        self::$schemaCache[$cacheKey] = $resolved;
        return $resolved;
    }

    /**
     * Check which candidate columns exist on a resolved database table.
     *
     * @param string[] $candidateColumns
     * @return array<string, bool>
     */
    public static function resolveTableColumns(PDO $db, string $actualTableName, array $candidateColumns): array
    {
        $exists = [];
        foreach ($candidateColumns as $col) {
            $exists[$col] = false;
        }

        if ($candidateColumns === [] || preg_match('/^[A-Za-z0-9_]+$/', $actualTableName) !== 1) {
            return $exists;
        }

        $driver = self::getDriverName($db);
        $cacheKey = self::getSchemaCacheKey($db, $driver) . ':cols:' . $actualTableName . ':' . implode(',', $candidateColumns);
        if (isset(self::$schemaCache[$cacheKey])) {
            return self::$schemaCache[$cacheKey];
        }

        $lowerMap = [];
        foreach ($candidateColumns as $col) {
            $lowerMap[strtolower($col)] = $col;
        }

        try {
            if ($driver === 'mysql') {
                $stmt = $db->prepare(
                    'SELECT COLUMN_NAME AS column_name FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
                );
                $stmt->execute(['table_name' => $actualTableName]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $colLower = strtolower((string) ($row['column_name'] ?? ''));
                    if (isset($lowerMap[$colLower])) {
                        $exists[$lowerMap[$colLower]] = true;
                    }
                }
            } elseif ($driver === 'sqlite') {
                $stmt = $db->query('PRAGMA table_info("' . $actualTableName . '")');
                if ($stmt !== false) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $colLower = strtolower((string) ($row['name'] ?? ''));
                        if (isset($lowerMap[$colLower])) {
                            $exists[$lowerMap[$colLower]] = true;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Schema column resolution fallback warning: ' . $e->getMessage());
        }

        self::$schemaCache[$cacheKey] = $exists;
        return $exists;
    }

    /**
     * Prepare and execute a parameterless SQL query so CaseAwarePDO rewrites table identifiers.
     */
    public static function queryStatement(PDO $db, string $sql): PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute();
        return $stmt;
    }

    /**
     * Return the driver-specific query to list table names in the active schema.
     */
    public static function getTableListSql(string $driver): ?string
    {
        switch (strtolower($driver)) {
            case 'mysql':
                return 'SELECT TABLE_NAME AS table_name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()';
            case 'sqlite':
                return "SELECT name AS table_name FROM sqlite_master WHERE type IN ('table', 'view')";
            default:
                return null;
        }
    }

    private static function getDriverName(PDO $db): string
    {
        try {
            return strtolower((string) $db->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable $e) {
            return '';
        }
    }

    private static function getSchemaCacheKey(PDO $db, string $driver): string
    {
        $dbName = '';
        if ($driver === 'mysql') {
            try {
                $stmt = $db->query('SELECT DATABASE()');
                $dbName = $stmt !== false ? (string) ($stmt->fetchColumn() ?: '') : '';
            } catch (Throwable $e) {
                $dbName = '';
            }
        }

        return spl_object_id($db) . ':' . $driver . ':' . $dbName;
    }
}
