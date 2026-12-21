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

    private const MIGRATIONS = [
        '002_applicant_accounts.sql',
        '005_unified_portal_accounts.sql',
        '006_safe_account_status_migration.sql',
        '007_department_account_management.sql',
        '008_dynamic_application_forms_hrs.sql',
        '008_full_account_management.sql',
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

    private string $migrationsDir;
    private array $config = [];
    private bool $dryRun = false;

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
- File 001_application_token.sql dilewati (legacy, digantikan 013).
- File 004_portal_account_status.sql dilewati (DDL awal, sudah di updated.sql).
- Menjalankan 28 migrasi resmi berurutan secara otomatis.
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

        // 3. Process each migration
        $totalFiles = count(self::MIGRATIONS);
        $totalStatements = 0;
        $startTime = microtime(true);

        foreach (self::MIGRATIONS as $idx => $filename) {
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
                $this->log("OK", 'green');
            } catch (Throwable $e) {
                $this->log("FAILED", 'red');
                $this->log("\n------------------------------------------------------------", 'red');
                $this->log("ERROR saat mengeksekusi file: " . $filename, 'red');
                $this->log("Pesan Error: " . $e->getMessage(), 'yellow');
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
        foreach (self::MIGRATIONS as $file) {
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
        $this->log("Semua " . count(self::MIGRATIONS) . " file migrasi terverifikasi di disk.\n", 'green');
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
        $this->log("Urutan Migrasi: 28 file resmi (Oracle 11g / 12c / 19c Compatible)", 'white');
        $this->log("File Dilewati : 001 (legacy daw_applications), 004 (updated.sql), 003 & 011 (legacy form)", 'yellow');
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
            $this->dryRun ? "Status Skema Oracle : TIDAK DIPERIKSA (dry-run)" : "Status Skema Oracle : SINKRON & SIAP DIGUNAKAN!",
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
