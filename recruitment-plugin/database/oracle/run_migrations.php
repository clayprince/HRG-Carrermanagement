<?php

/**
 * CLI Migration Runner for Oracle Database (DAW Recruitment)
 * 
 * Usage:
 *   php run_migrations.php [options]
 * 
 * Options:
 *   --env=<file>       Path to .env configuration file (default: D:/laragon/etc/hr-management.oracle.env)
 *   --dsn=<dsn>        Oracle connection string / DSN
 *   --user=<user>      Oracle database username
 *   --pass=<pass>      Oracle database password
 *   --dry-run          Validate files and statements without executing DDL/DML
 *   --help             Show this help message
 */

declare(strict_types=1);

// Ensure CLI only
if (PHP_SAPI !== 'cli') {
    die("This script can only be run from the command line.\n");
}

class OracleMigrationRunner {

    private const HISTORY_TABLE = 'HRS_RECRUITMENT_MIGRATIONS';

    private const MIGRATIONS = [
        '002_applicant_accounts.sql',
        '005_unified_portal_accounts.sql',
        '007_department_account_management.sql',
        '008_dynamic_application_forms_hrs.sql',
        '009_candidate_account_auth.sql',
        '009_hr_vacancy_form_details.sql',
        '010_applicant_profile_details.sql',
        '012_psychotest_candidate_results.sql',
        '013_application_tracking_tokens.sql',
        '014_psychotest_attendance_confirmation.sql',
        '015_psychotest_proctoring.sql',
        '016_interview_scheduler.sql',
        '017_hr_interview_department_assignment.sql',
        '018_interview_schedule_slots.sql',
        '018_hr_interview_rating_date.sql',
        '018_psychotest_question_metadata.sql',
        '019_interview_slot_bookings.sql',
        '019_application_scoped_records.sql',
        '020_interview_schedule_interviewer.sql',
        '021_psychotest_proctoring_application_reports.sql',
        '022_psychotest_event_client_metadata.sql',
        '023_psychotest_violation_lifecycle.sql',
        '024_user_department_assignment_history.sql',
        '025_interview_evaluation_form.sql',
        '026_hr_interview_drafts.sql',
        '027_user_interview_round_history.sql',
        '028_hr_user_interview_routing.sql',
    ];

    private const SKIPPED_MIGRATIONS = [
        '001_application_token.sql' => 'Legacy daw_applications schema; replaced by migration 013.',
        '003_dynamic_application_forms.sql' => 'Legacy non-HRS form tables; replaced by migration 008.',
        '004_portal_account_status.sql' => 'Base schema is created by updated.sql.',
        '006_safe_account_status_migration.sql' => 'Alternative to migration 005; do not run both.',
        '008_full_account_management.sql' => 'Overlaps migration 007; select one account-management variant.',
        '011_application_form_schema_compatibility.sql' => 'Legacy non-HRS form schema; replaced by migration 008.',
    ];

    private string $migrationsDir;
    private array $config = [];
    private bool $dryRun = false;
    private bool $migrationHistoryWasMissing = false;

    /** @var resource|PDO|null */
    private $connection = null;
    private string $driver = '';

    public function __construct(array $argv) {
        $this->migrationsDir = __DIR__ . '/../migrations';
        $this->parseArguments($argv);
    }

    private function parseArguments(array $argv): void {
        $envPath = null;
        $dsn = null;
        $user = null;
        $pass = null;

        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--help' || $arg === '-h') {
                $this->showHelp();
                exit(0);
            }
            if ($arg === '--dry-run') {
                $this->dryRun = true;
                continue;
            }
            if (str_starts_with($arg, '--env=')) {
                $envPath = substr($arg, 6);
                continue;
            }
            if (str_starts_with($arg, '--dsn=')) {
                $dsn = substr($arg, 6);
                continue;
            }
            if (str_starts_with($arg, '--user=')) {
                $user = substr($arg, 7);
                continue;
            }
            if (str_starts_with($arg, '--pass=')) {
                $pass = substr($arg, 7);
                continue;
            }
        }

        // Determine env path
        if (!$envPath) {
            $defaultEnv = 'D:/laragon/etc/hr-management.oracle.env';
            if (file_exists($defaultEnv)) {
                $envPath = $defaultEnv;
            } elseif (getenv('RECRUITMENT_DOTENV_PATH')) {
                $envPath = getenv('RECRUITMENT_DOTENV_PATH');
            } elseif (file_exists(__DIR__ . '/.env')) {
                $envPath = __DIR__ . '/.env';
            }
        }

        $envConfig = [];
        if ($envPath && file_exists($envPath)) {
            $this->log("Memuat konfigurasi dari: " . $envPath, 'cyan');
            $envConfig = $this->loadDotenv($envPath);
        }

        $this->config = [
            'dsn'      => $dsn ?: ($envConfig['RECRUITMENT_ORACLE_DSN'] ?? getenv('RECRUITMENT_ORACLE_DSN') ?: ''),
            'username' => $user ?: ($envConfig['RECRUITMENT_ORACLE_USER'] ?? getenv('RECRUITMENT_ORACLE_USER') ?: ''),
            'password' => $pass ?: ($envConfig['RECRUITMENT_ORACLE_PASSWORD'] ?? getenv('RECRUITMENT_ORACLE_PASSWORD') ?: ''),
        ];
    }

    private function showHelp(): void {
        echo <<<HELP
======================================================================
Oracle Migration Runner - DAW Recruitment
======================================================================
Usage:
  php run_migrations.php [options]

Options:
  --env=<path>       Path file konfigurasi .env
  --dsn=<dsn>        DSN Oracle (contoh: //localhost:1521/XEPDB1)
  --user=<username>  User Oracle
  --pass=<password>  Password Oracle
  --dry-run          Simulasi penguraian statement tanpa eksekusi ke DB
  --help             Tampilkan petunjuk ini

Catatan:
- File 001, 003, 004, dan 011 adalah migrasi legacy.
- File 006 alternatif migration 005; file 008_full alternatif migration 007.
- Menjalankan 27 migrasi resmi sesuai urutan yang didefinisikan.
- Status berhasil dicatat pada tabel HRS_RECRUITMENT_MIGRATIONS.
======================================================================

HELP;
    }

    private function loadDotenv(string $path): array {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return [];
        }
        $config = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ('' === $line || '#' === $line[0]) {
                continue;
            }
            if (preg_match('/^(?:export\s+)?([A-Za-z0-9_]+)\s*=\s*(.*)$/', $line, $matches)) {
                $key = $matches[1];
                $val = trim($matches[2]);
                if (('"' === $val[0] && '"' === $val[-1]) || ("'" === $val[0] && "'" === $val[-1])) {
                    $val = substr($val, 1, -1);
                }
                $config[$key] = $val;
            }
        }
        return $config;
    }

    public function run(): void {
        $this->printHeader();

        // 1. Verify all migration files exist
        $this->verifyFiles();

        // 2. Connect to Oracle
        if (!$this->dryRun) {
            $this->connect();
        } else {
            $this->log("[DRY-RUN MODE AKTIF] Tidak melakukan koneksi atau perubahan ke DB.\n", 'yellow');
        }

        $appliedMigrations = [];
        if (!$this->dryRun) {
            $appliedMigrations = $this->loadAppliedMigrations();
            $this->verifyAppliedMigrationOrder($appliedMigrations);
            $pendingMigrations = array_values(array_diff(self::MIGRATIONS, $appliedMigrations));
            if ($this->migrationHistoryWasMissing) {
                $this->log(
                    "WARNING: Tabel riwayat migrasi belum ada. Status migrasi Oracle sebelumnya tidak dapat dipastikan; semua migrasi resmi akan diproses sesuai urutan.",
                    'yellow'
                );
            }
            $this->warnPendingMigrations($pendingMigrations);
        }

        // 3. Process each migration in the declared order.
        $totalFiles = count(self::MIGRATIONS);
        $totalStatements = 0;
        $startTime = microtime(true);

        foreach (self::MIGRATIONS as $idx => $filename) {
            if (!$this->dryRun && in_array($filename, $appliedMigrations, true)) {
                $this->log(sprintf("[%02d/%02d] %-48s SKIPPED (sudah tercatat di Oracle)", $idx + 1, $totalFiles, $filename), 'cyan');
                continue;
            }

            $fileNum = $idx + 1;
            $filepath = $this->migrationsDir . '/' . $filename;
            $content = file_get_contents($filepath);
            $statements = $this->parseOracleSql($content);
            $stmtCount = count($statements);
            $totalStatements += $stmtCount;

            $this->log(sprintf("[%02d/%02d] %-48s (%2d stmts) ... ", $fileNum, $totalFiles, $filename, $stmtCount), 'white', false);

            if ($this->dryRun) {
                $this->log("VERIFIED", 'green');
                continue;
            }

            try {
                foreach ($statements as $stmt) {
                    $this->executeStatement($stmt);
                }
                $this->recordAppliedMigration($filename);
                $appliedMigrations[] = $filename;
                $this->log("OK", 'green');
            } catch (Throwable $e) {
                $this->log("FAILED", 'red');
                $this->log("\n------------------------------------------------------------", 'red');
                $this->log("ERROR saat mengeksekusi file: " . $filename, 'red');
                $this->log("Pesan Error: " . $e->getMessage(), 'yellow');
                $notApplied = array_values(array_diff(array_slice(self::MIGRATIONS, $idx), $appliedMigrations));
                $this->log("WARNING: Migrasi berikut belum tercatat selesai di Oracle:", 'yellow');
                foreach ($notApplied as $pendingFilename) {
                    $this->log(" - " . $pendingFilename, 'yellow');
                }
                $this->log("Periksa skema sebelum menjalankan ulang karena DDL Oracle dapat sudah tersimpan sebagian.", 'yellow');
                $this->log("------------------------------------------------------------\n", 'red');
                exit(1);
            }
        }

        if (!$this->dryRun) {
            $this->commit();
        }

        $duration = round(microtime(true) - $startTime, 2);
        $this->printFooter($totalFiles, $totalStatements, $duration);
    }

    private function verifyFiles(): void {
        $missing = [];
        $knownFiles = array_merge(self::MIGRATIONS, array_keys(self::SKIPPED_MIGRATIONS));
        foreach ($knownFiles as $file) {
            if (!file_exists($this->migrationsDir . '/' . $file)) {
                $missing[] = $file;
            }
        }
        if (!empty($missing)) {
            $this->log("ERROR: File migrasi berikut tidak ditemukan:", 'red');
            foreach ($missing as $m) {
                $this->log(" - " . $m, 'red');
            }
            exit(1);
        }

        $discoveredFiles = array_map('basename', glob($this->migrationsDir . '/*.sql') ?: []);
        $unregisteredFiles = array_values(array_diff($discoveredFiles, $knownFiles));
        if ($unregisteredFiles) {
            $this->log("WARNING: File migrasi belum masuk urutan resmi Oracle dan tidak akan dijalankan:", 'yellow');
            foreach ($unregisteredFiles as $file) {
                $this->log(" - " . $file, 'yellow');
            }
            $this->log("Tambahkan file tersebut ke MIGRATIONS setelah meninjau dependensi dan urutannya.", 'yellow');
        }

        if (self::SKIPPED_MIGRATIONS) {
            $this->log("WARNING: File migrasi berikut sengaja tidak dijalankan oleh runner:", 'yellow');
            foreach (self::SKIPPED_MIGRATIONS as $file => $reason) {
                $this->log(" - {$file}: {$reason}", 'yellow');
            }
        }

        $this->log("Semua " . count(self::MIGRATIONS) . " file migrasi terverifikasi di disk.\n", 'green');
    }

    private function loadAppliedMigrations(): array {
        $tableCheck = $this->queryOracleRows(
            "SELECT COUNT(*) AS TABLE_COUNT FROM USER_TABLES WHERE TABLE_NAME = '" . self::HISTORY_TABLE . "'"
        );
        $historyTableExists = (int) ($tableCheck[0]['TABLE_COUNT'] ?? 0) > 0;

        if (!$historyTableExists) {
            $this->migrationHistoryWasMissing = true;
            $this->executeStatement([
                'type' => 'PLSQL',
                'sql' => "BEGIN
                    EXECUTE IMMEDIATE 'CREATE TABLE " . self::HISTORY_TABLE . " (
                        MIGRATION_NAME VARCHAR2(255 CHAR) NOT NULL,
                        APPLIED_AT TIMESTAMP(6) DEFAULT SYSTIMESTAMP NOT NULL,
                        CONSTRAINT PK_HRS_RECRUITMENT_MIGRATIONS PRIMARY KEY (MIGRATION_NAME)
                    )';
                EXCEPTION
                    WHEN OTHERS THEN
                        IF SQLCODE != -955 THEN
                            RAISE;
                        END IF;
                END;",
            ]);
        }

        $rows = $this->queryOracleRows(
            'SELECT MIGRATION_NAME FROM ' . self::HISTORY_TABLE . ' ORDER BY MIGRATION_NAME'
        );
        $recordedMigrations = array_map(
            static fn(array $row): string => (string) $row['MIGRATION_NAME'],
            $rows
        );
        $knownMigrations = array_merge(self::MIGRATIONS, array_keys(self::SKIPPED_MIGRATIONS));
        $unknownMigrations = array_values(array_diff($recordedMigrations, $knownMigrations));
        if ($unknownMigrations) {
            $this->log("WARNING: Riwayat Oracle berisi migrasi yang tidak ada di urutan resmi saat ini:", 'yellow');
            foreach ($unknownMigrations as $filename) {
                $this->log(" - " . $filename, 'yellow');
            }
        }
        $retiredAppliedMigrations = array_values(array_intersect(
            array_keys(self::SKIPPED_MIGRATIONS),
            $recordedMigrations
        ));
        if ($retiredAppliedMigrations) {
            $this->log("WARNING: Oracle mencatat migrasi yang sekarang sengaja dikecualikan; perubahan yang sudah diterapkan tidak dibatalkan:", 'yellow');
            foreach ($retiredAppliedMigrations as $filename) {
                $this->log(" - " . $filename, 'yellow');
            }
        }

        return array_values(array_intersect(self::MIGRATIONS, $recordedMigrations));
    }

    private function verifyAppliedMigrationOrder(array $appliedMigrations): void {
        $lastAppliedIndex = -1;
        foreach (self::MIGRATIONS as $index => $filename) {
            if (in_array($filename, $appliedMigrations, true)) {
                $lastAppliedIndex = $index;
            }
        }

        if ($lastAppliedIndex < 0) {
            return;
        }

        $missingEarlierMigrations = array_values(array_diff(
            array_slice(self::MIGRATIONS, 0, $lastAppliedIndex + 1),
            $appliedMigrations
        ));
        if (!$missingEarlierMigrations) {
            return;
        }

        $this->log("ERROR: Riwayat Oracle tidak berurutan; migrasi berikut belum tercatat sebelum migrasi yang lebih baru:", 'red');
        foreach ($missingEarlierMigrations as $filename) {
            $this->log(" - " . $filename, 'yellow');
        }
        $this->log("Periksa skema dan riwayat migrasi sebelum melanjutkan agar urutan tidak terbalik.", 'yellow');
        exit(1);
    }

    private function warnPendingMigrations(array $pendingMigrations): void {
        if (!$pendingMigrations) {
            $this->log("Semua migrasi resmi sudah tercatat di Oracle.", 'green');
            return;
        }

        $this->log("WARNING: Migrasi berikut belum tercatat selesai di Oracle dan akan diproses:", 'yellow');
        foreach ($pendingMigrations as $filename) {
            $this->log(" - " . $filename, 'yellow');
        }
    }

    private function recordAppliedMigration(string $filename): void {
        $sql = 'INSERT INTO ' . self::HISTORY_TABLE . ' (MIGRATION_NAME, APPLIED_AT) VALUES (:migration_name, SYSTIMESTAMP)';

        if ($this->driver === 'pdo') {
            $statement = $this->connection->prepare($sql);
            $statement->execute(['migration_name' => $filename]);
        } else {
            $statement = oci_parse($this->connection, $sql);
            if (!$statement) {
                $error = oci_error($this->connection);
                throw new RuntimeException($error['message'] ?? 'Failed to prepare migration history insert');
            }
            oci_bind_by_name($statement, ':migration_name', $filename);
            if (!oci_execute($statement, OCI_NO_AUTO_COMMIT)) {
                $error = oci_error($statement);
                oci_free_statement($statement);
                throw new RuntimeException($error['message'] ?? 'Failed to record migration history');
            }
            oci_free_statement($statement);
        }

        $this->executeStatement(['type' => 'SQL', 'sql' => 'COMMIT']);
    }

    private function queryOracleRows(string $sql): array {
        if ($this->driver === 'pdo') {
            return $this->connection->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        }

        $statement = oci_parse($this->connection, $sql);
        if (!$statement) {
            $error = oci_error($this->connection);
            throw new RuntimeException($error['message'] ?? 'Failed to prepare Oracle query');
        }
        if (!oci_execute($statement, OCI_NO_AUTO_COMMIT)) {
            $error = oci_error($statement);
            oci_free_statement($statement);
            throw new RuntimeException($error['message'] ?? 'Failed to execute Oracle query');
        }

        $rows = [];
        while (($row = oci_fetch_assoc($statement)) !== false) {
            $rows[] = $row;
        }
        oci_free_statement($statement);

        return $rows;
    }

    private function connect(): void {
        if (empty($this->config['username']) || empty($this->config['password'])) {
            $this->log("ERROR: Username atau Password Oracle belum ditentukan.", 'red');
            $this->log("Gunakan argumen --env=<file> atau --user=... --pass=...", 'yellow');
            exit(1);
        }

        $dsn = $this->config['dsn'];
        $user = $this->config['username'];
        $pass = $this->config['password'];

        // Clean OCI DSN if prefixed with 'oci:dbname='
        $tns = $dsn;
        if (preg_match('/dbname=([^;]+)/', $dsn, $m)) {
            $tns = $m[1];
        }

        $this->log("Menghubungkan ke Oracle DB: " . ($tns ?: $dsn) . " (User: {$user}) ... ", 'cyan', false);

        // Try PDO first if driver available
        if (class_exists('PDO') && in_array('oci', PDO::getAvailableDrivers(), true)) {
            try {
                $pdoDsn = str_starts_with($dsn, 'oci:') ? $dsn : ('oci:dbname=' . $dsn);
                $this->connection = new PDO($pdoDsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_AUTOCOMMIT => false,
                ]);
                $this->driver = 'pdo';
                $this->log("CONNECTED (via PDO_OCI)", 'green');
                return;
            } catch (Throwable $e) {
                $this->log("PDO Gagal, mencoba OCI8 ... ", 'yellow', false);
            }
        }

        // Fallback to native OCI8
        if (function_exists('oci_connect')) {
            $conn = @oci_connect($user, $pass, $tns, 'AL32UTF8');
            if ($conn) {
                $this->connection = $conn;
                $this->driver = 'oci8';
                $this->log("CONNECTED (via OCI8)", 'green');
                return;
            }
            $err = oci_error();
            $this->log("FAILED", 'red');
            $this->log("Detail Error: " . ($err['message'] ?? 'Unknown Oracle connection error'), 'red');
            exit(1);
        }

        $this->log("FAILED: Tidak ada driver Oracle (PDO_OCI atau OCI8) yang tersedia di PHP ini.", 'red');
        exit(1);
    }

    private function parseOracleSql(string $sql): array {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $sql));
        $statements = [];
        $buffer = '';
        $inPlSql = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Ignore comments and blank lines outside buffer
            if ('' === $buffer && ('' === $trimmed || str_starts_with($trimmed, '--') || preg_match('/^\/\*.*\*\/$/', $trimmed))) {
                continue;
            }

            // Check if start of PL/SQL block
            if (!$inPlSql && '' === $buffer) {
                if (preg_match('/^(DECLARE|BEGIN|CREATE\s+(?:OR\s+REPLACE\s+)?(?:TRIGGER|PROCEDURE|FUNCTION|PACKAGE))\b/i', $trimmed)) {
                    $inPlSql = true;
                }
            }

            if ($inPlSql) {
                if ($trimmed === '/') {
                    $stmt = trim($buffer);
                    if ('' !== $stmt) {
                        $statements[] = ['type' => 'PLSQL', 'sql' => $stmt];
                    }
                    $buffer = '';
                    $inPlSql = false;
                    continue;
                }
                $buffer .= $line . "\n";
            } else {
                $buffer .= $line . "\n";
                if (str_ends_with($trimmed, ';')) {
                    $stmt = trim($buffer);
                    $stmt = preg_replace('/;\s*$/', '', $stmt);
                    $stmt = trim($stmt);
                    if ('' !== $stmt) {
                        $statements[] = ['type' => 'SQL', 'sql' => $stmt];
                    }
                    $buffer = '';
                }
            }
        }

        if ('' !== trim($buffer)) {
            $stmt = trim($buffer);
            $stmt = preg_replace('/[;\/]\s*$/', '', $stmt);
            if ('' !== $stmt) {
                $statements[] = ['type' => $inPlSql ? 'PLSQL' : 'SQL', 'sql' => $stmt];
            }
        }

        return $statements;
    }

    private function executeStatement(array $stmt): void {
        $sql = $stmt['sql'];
        $type = $stmt['type'];

        if ($this->driver === 'pdo') {
            /** @var PDO $pdo */
            $pdo = $this->connection;
            if (str_starts_with(strtoupper(trim($sql)), 'COMMIT')) {
                $pdo->commit();
                $pdo->beginTransaction();
                return;
            }
            if (str_starts_with(strtoupper(trim($sql)), 'SELECT')) {
                $pdo->query($sql);
                return;
            }
            $pdo->exec($sql);
        } else {
            /** @var resource $conn */
            $conn = $this->connection;
            if (str_starts_with(strtoupper(trim($sql)), 'COMMIT')) {
                oci_commit($conn);
                return;
            }
            $stid = oci_parse($conn, $sql);
            if (!$stid) {
                $e = oci_error($conn);
                throw new RuntimeException($e['message'] ?? 'Failed to parse Oracle statement');
            }
            $r = @oci_execute($stid, OCI_NO_AUTO_COMMIT);
            if (!$r) {
                $e = oci_error($stid);
                oci_free_statement($stid);
                throw new RuntimeException($e['message'] ?? 'Failed to execute statement');
            }
            oci_free_statement($stid);
        }
    }

    private function commit(): void {
        if ($this->driver === 'pdo') {
            try {
                $this->connection->commit();
            } catch (Throwable $e) {}
        } elseif ($this->driver === 'oci8') {
            oci_commit($this->connection);
        }
    }

    private function printHeader(): void {
        $this->log("======================================================================", 'cyan');
        $this->log("           DAW RECRUITMENT - ORACLE MIGRATION RUNNER", 'cyan');
        $this->log("======================================================================", 'cyan');
        $this->log("Urutan Migrasi: 27 file resmi (Oracle 11g / 12c / 19c Compatible)", 'white');
        $this->log("File Dilewati : 001, 003, 004, 006, 008_full, dan 011 (legacy/alternatif)", 'yellow');
        $this->log("Riwayat Oracle : " . self::HISTORY_TABLE, 'white');
        $this->log("----------------------------------------------------------------------\n", 'cyan');
    }

    private function printFooter(int $files, int $stmts, float $duration): void {
        $this->log("\n======================================================================", 'green');
        $this->log($this->dryRun ? "                     VALIDASI DRY-RUN SELESAI" : "                     MIGRASI BERHASIL DISELESAIKAN", $this->dryRun ? 'yellow' : 'green');
        $this->log("======================================================================", 'green');
        $this->log("Total File Migrasi  : {$files} file", 'white');
        $this->log("Total Statement DDL : {$stmts} statements", 'white');
        $this->log("Waktu Eksekusi      : {$duration} detik", 'white');
        $this->log(
            $this->dryRun
                ? "Status Skema Oracle : TIDAK DIPERIKSA (dry-run)"
                : "Status Migrasi Oracle: SELURUH MIGRASI RESMI TERCATAT",
            $this->dryRun ? 'yellow' : 'green'
        );
        $this->log("======================================================================\n", 'green');
    }

    private function log(string $msg, string $color = 'white', bool $newline = true): void {
        $colors = [
            'red'    => "\033[31m",
            'green'  => "\033[32m",
            'yellow' => "\033[33m",
            'cyan'   => "\033[36m",
            'white'  => "\033[0m",
        ];
        $reset = "\033[0m";
        $prefix = $colors[$color] ?? $colors['white'];
        echo $prefix . $msg . $reset . ($newline ? PHP_EOL : '');
    }
}

// Entrypoint
$runner = new OracleMigrationRunner($argv);
$runner->run();
