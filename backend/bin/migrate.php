<?php

declare(strict_types=1);

// Ensure execution from Command Line Interface (CLI) only
if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Error: This tool must be executed from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

final class MigrationRunner
{
    /** Preserve databases that recorded the old colliding migration filename. */
    private const MIGRATION_ALIASES = [
        '0005_20261030_add_subject_department_review' => '0006_20261030_add_subject_department_review',
        '0007_20261103_add_user_profile_pictures' => '0010_20261105_add_user_profile_pictures',
        '0012_20261111_add_contact_number_to_ticket' => '0014_20261111_add_contact_number_to_ticket',
        '0013_20261111_add_ticket_inspections' => '0015_20261111_add_ticket_inspections',
        '0014_20261111_ticket_lifecycle_redesign' => '0016_20261111_ticket_lifecycle_redesign',
    ];
    private PDO $db;
    private string $migrationsDir;

    public function __construct(PDO $db, string $migrationsDir)
    {
        $this->db = $db;
        $this->migrationsDir = rtrim($migrationsDir, '/\\');
    }

    /**
     * Ensure the tracking table exists.
     */
    public function ensureTrackingTable(): void
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(255) PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                execution_time_ms INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
        ";
        $this->db->exec($sql);
    }

    /**
     * Retrieve all applied migration versions.
     */
    public function getAppliedMigrations(): array
    {
        $this->ensureTrackingTable();
        $stmt = Database::queryStatement($this->db, "SELECT version, applied_at, execution_time_ms FROM schema_migrations ORDER BY version ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve all migration files found in the migrations folder.
     */
    public function getMigrationFiles(): array
    {
        $files = glob($this->migrationsDir . '/*.sql');
        if ($files === false) {
            return [];
        }
        sort($files, SORT_STRING);
        $this->validateMigrationSequence($files);
        return $files;
    }

    /**
     * Prevent ambiguous ordering when two migration files reuse a sequence number.
     */
    private function validateMigrationSequence(array $files): void
    {
        $sequences = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (preg_match('/^(\d{4})_/', $version, $matches) !== 1) {
                throw new RuntimeException("Invalid migration filename '{$version}'; expected NNNN_YYYYMMDD_description.sql.");
            }

            $sequence = $matches[1];
            if (isset($sequences[$sequence])) {
                throw new RuntimeException(
                    "Duplicate migration sequence '{$sequence}' in '{$sequences[$sequence]}' and '{$version}'. "
                    . 'Assign the pending migration the next unused sequence number.'
                );
            }
            $sequences[$sequence] = $version;
        }
    }

    /**
     * Display current migration status.
     */
    public function status(): void
    {
        $applied = $this->getAppliedMigrations();
        $appliedMap = [];
        foreach ($applied as $row) {
            $appliedMap[$row['version']] = $row;
        }

        $files = $this->getMigrationFiles();

        echo "\n=======================================================\n";
        echo "  SLR ICT Support & Maintenance - Migration Status\n";
        echo "=======================================================\n\n";

        if (empty($files)) {
            echo "No migration files found in: {$this->migrationsDir}\n\n";
            return;
        }

        printf("%-45s | %-10s | %-19s | %s\n", "Migration Version", "Status", "Applied At", "Duration");
        echo str_repeat('-', 90) . "\n";

        foreach ($files as $file) {
            $version = basename($file, '.sql');
            $legacyVersion = array_search($version, self::MIGRATION_ALIASES, true);
            if (isset($appliedMap[$version]) || ($legacyVersion !== false && isset($appliedMap[$legacyVersion]))) {
                $info = $appliedMap[$version] ?? $appliedMap[$legacyVersion];
                printf("%-45s | \033[32m%-10s\033[0m | %-19s | %d ms\n", $version, "APPLIED", $info['applied_at'], $info['execution_time_ms']);
            } else {
                printf("%-45s | \033[33m%-10s\033[0m | %-19s | -\n", $version, "PENDING", "-");
            }
        }
        echo "\n";
    }

    /**
     * Mark baseline migration as applied without executing destructive SQL.
     */
    public function baseline(): void
    {
        $this->ensureTrackingTable();
        $applied = array_column($this->getAppliedMigrations(), 'version');
        $files = $this->getMigrationFiles();

        if (empty($files)) {
            echo "No migration files found.\n";
            return;
        }

        $first = basename($files[0], '.sql');
        if (in_array($first, $applied, true)) {
            echo "Baseline '{$first}' is already recorded as applied.\n";
            return;
        }

        $stmt = $this->db->prepare("INSERT INTO schema_migrations (version, execution_time_ms) VALUES (:version, 0)");
        $stmt->execute(['version' => $first]);
        echo "Successfully baselined existing database to '{$first}'.\n";
    }

    /**
     * Run all pending migrations.
     */
    public function up(?string $onlyVersion = null): void
    {
        $this->ensureTrackingTable();
        $applied = array_column($this->getAppliedMigrations(), 'version');
        if ($onlyVersion !== null) {
            $onlyVersion = self::MIGRATION_ALIASES[$onlyVersion] ?? $onlyVersion;
        }
        $files = $this->getMigrationFiles();

        $pending = [];
        if ($onlyVersion !== null) {
            foreach ($files as $file) {
                if (basename($file, '.sql') === $onlyVersion) {
                    $normalizedApplied = array_map(
                        static fn (string $version): string => self::MIGRATION_ALIASES[$version] ?? $version,
                        $applied
                    );
                    if (in_array($onlyVersion, $normalizedApplied, true)) {
                        echo "Migration '{$onlyVersion}' is already applied.\n";
                        return;
                    }
                    $pending[$onlyVersion] = $file;
                    break;
                }
            }

            if ($pending === []) {
                throw new RuntimeException("Migration '{$onlyVersion}' was not found.");
            }
        } else {
            $knownVersions = array_map(
                static fn (string $file): string => basename($file, '.sql'),
                $files
            );
            $normalizedApplied = array_map(
                static fn (string $version): string => self::MIGRATION_ALIASES[$version] ?? $version,
                $applied
            );
            $appliedKnownVersions = array_values(array_intersect($knownVersions, $normalizedApplied));
            $latestApplied = $appliedKnownVersions !== [] ? end($appliedKnownVersions) : null;

            foreach ($files as $file) {
                $version = basename($file, '.sql');
                if (!in_array($version, $normalizedApplied, true)) {
                    if ($latestApplied !== null && strcmp($version, $latestApplied) < 0) {
                        throw new RuntimeException(
                            "Refusing to apply older pending migration '{$version}' after '{$latestApplied}' is already applied. "
                            . 'Verify the database history and apply a specific migration version if appropriate.'
                        );
                    }
                    $pending[$version] = $file;
                }
            }
        }

        if (empty($pending)) {
            echo "Database is already up to date. No pending migrations.\n";
            return;
        }

        echo "Found " . count($pending) . " pending migration(s) to apply:\n\n";

        foreach ($pending as $version => $filePath) {
            echo "Applying {$version}... ";
            $content = (string) file_get_contents($filePath);
            $sql = $this->extractUpSection($content, dirname($filePath));

            if (trim($sql) === '') {
                echo "SKIPPED (Empty UP section)\n";
                continue;
            }

            $start = microtime(true);
            try {
                $this->db->exec($sql);
                $duration = (int) round((microtime(true) - $start) * 1000);

                $stmt = $this->db->prepare("INSERT INTO schema_migrations (version, execution_time_ms) VALUES (:version, :duration)");
                $stmt->execute([
                    'version' => $version,
                    'duration' => $duration,
                ]);

                echo "DONE ({$duration} ms)\n";
            } catch (Throwable $e) {
                echo "FAILED!\n";
                fwrite(STDERR, "Migration failed on {$version}:\n" . $e->getMessage() . "\n");
                exit(1);
            }
        }

        echo "\nAll pending migrations applied successfully.\n";
    }

    /**
     * Rollback the most recently applied migration.
     */
    public function down(): void
    {
        $this->ensureTrackingTable();
        $applied = $this->getAppliedMigrations();

        if (empty($applied)) {
            echo "No applied migrations found to roll back.\n";
            return;
        }

        $last = end($applied);
        $version = $last['version'];
        $fileVersion = self::MIGRATION_ALIASES[$version] ?? $version;
        $filePath = $this->migrationsDir . '/' . $fileVersion . '.sql';

        if (!file_exists($filePath)) {
            fwrite(STDERR, "Error: Migration file not found for version '{$version}': {$filePath}\n");
            exit(1);
        }

        echo "Rolling back {$version}... ";
        $content = (string) file_get_contents($filePath);
        $sql = $this->extractDownSection($content, dirname($filePath));

        if (trim($sql) === '') {
            echo "ABORTED (No DOWN instructions provided; irreversible migration)\n";
            return;
        }

        try {
            $this->db->exec($sql);
            $stmt = $this->db->prepare("DELETE FROM schema_migrations WHERE version = :version");
            $stmt->execute(['version' => $version]);
            echo "DONE (Rolled back successfully)\n";
        } catch (Throwable $e) {
            echo "FAILED!\n";
            fwrite(STDERR, "Rollback failed on {$version}:\n" . $e->getMessage() . "\n");
            exit(1);
        }
    }

    /**
     * Parse the UP section from a migration file and resolve SOURCE directives.
     */
    private function extractUpSection(string $content, string $baseDir): string
    {
        $sql = $content;
        if (preg_match('/--\s*UP(.*?)(--\s*DOWN|$)/is', $content, $matches)) {
            $sql = $matches[1];
        }
        return $this->resolveDirectives(trim($sql), $baseDir);
    }

    /**
     * Parse the DOWN section from a migration file.
     */
    private function extractDownSection(string $content, string $baseDir): string
    {
        $sql = '';
        if (preg_match('/--\s*DOWN(.*)$/is', $content, $matches)) {
            $sql = $matches[1];
        }
        return $this->resolveDirectives(trim($sql), $baseDir);
    }

    /**
     * Resolves CLI-specific directives like 'SOURCE <path>;' into inline SQL content.
     */
    private function resolveDirectives(string $sql, string $baseDir): string
    {
        return (string) preg_replace_callback('/^\s*SOURCE\s+([^;]+);/im', function (array $matches) use ($baseDir): string {
            $relativePath = trim($matches[1]);
            $resolvedPath = realpath($baseDir . '/' . $relativePath);

            if ($resolvedPath === false || !file_exists($resolvedPath)) {
                throw new RuntimeException("Could not resolve SOURCE file path: {$relativePath}");
            }

            return (string) file_get_contents($resolvedPath);
        }, $sql);
    }
}

// -------------------------------------------------------------
// CLI Dispatcher
// -------------------------------------------------------------
try {
    $db = Database::getConnection();
    $migrationsDir = __DIR__ . '/../database/migrations';
    $runner = new MigrationRunner($db, $migrationsDir);

    $command = strtolower($argv[1] ?? 'status');

    switch ($command) {
        case 'up':
            $runner->up($argv[2] ?? null);
            break;
        case 'down':
        case 'rollback':
            $runner->down();
            break;
        case 'status':
            $runner->status();
            break;
        case 'baseline':
            $runner->baseline();
            break;
        default:
            echo "Usage: php migrate.php [status | up [migration_version] | down | baseline]\n";
            exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Fatal Error: " . $e->getMessage() . "\n");
    exit(1);
}
