<?php

$pluginRoot = dirname(__DIR__);
$migrationDirectory = $pluginRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
$runner = file_get_contents($pluginRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'oracle' . DIRECTORY_SEPARATOR . 'run_migrations.php');
$master = file_get_contents($pluginRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'oracle' . DIRECTORY_SEPARATOR . 'run_all_migrations.sql');
$draftMigrationPath = $pluginRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '026_hr_interview_drafts.sql';
$draftMigration = file_get_contents($draftMigrationPath);

if (! is_string($draftMigration) || ! is_string($master)) {
    throw new RuntimeException('HR interview draft migration files could not be read.');
}

$draftStart = strpos($master, 'PROMPT [25/27] Menjalankan Migrasi: 026_hr_interview_drafts.sql');
$draftEnd = false === $draftStart
    ? false
    : strpos($master, 'PROMPT [26/27] Menjalankan Migrasi:', $draftStart);
if (false === $draftStart || false === $draftEnd) {
    throw new RuntimeException('HR interview draft migration could not be found in the SQL*Plus runner.');
}

$masterDraftMigration = substr($master, $draftStart, $draftEnd - $draftStart);
preg_match_all('/\bCONSTRAINT\s+([A-Z][A-Z0-9_$#]*)/i', $draftMigration, $sourceConstraints);
preg_match_all('/\bCONSTRAINT\s+([A-Z][A-Z0-9_$#]*)/i', $masterDraftMigration, $masterConstraints);
if ($sourceConstraints[1] !== $masterConstraints[1]) {
    throw new RuntimeException('The HR interview draft constraints must match in the migration and SQL*Plus runner.');
}
foreach ($sourceConstraints[1] as $constraintName) {
    if (30 < strlen($constraintName)) {
        throw new RuntimeException(sprintf('Oracle constraint name exceeds 30 characters: %s.', $constraintName));
    }
}

if (
    ! preg_match('/private const MIGRATIONS = \[(.*?)\];/s', $runner, $migrationBlock)
    || ! preg_match('/private const SKIPPED_MIGRATIONS = \[(.*?)\];/s', $runner, $skippedBlock)
) {
    throw new RuntimeException('Oracle migration registry could not be read.');
}

preg_match_all("/'([^']+\\.sql)'/", $migrationBlock[1], $registeredMatches);
preg_match_all("/'([^']+\\.sql)'\\s*=>/", $skippedBlock[1], $skippedMatches);
preg_match_all(
    '/PROMPT \[(\d+)\/(\d+)\] Menjalankan Migrasi: ([^\r\n]+)/',
    $master,
    $masterMatches,
    PREG_SET_ORDER
);
if (! preg_match('/DECLARE\s+pending_count.*?END;\s*\//s', $master, $pendingBlock)) {
    throw new RuntimeException('Oracle migration status checks could not be read from the SQL*Plus runner.');
}
preg_match_all("/SELECT '([^']+\\.sql)'(?:\\s+migration_name)? FROM dual/", $pendingBlock[0], $pendingMatches);
preg_match_all(
    "/INSERT INTO HRS_RECRUITMENT_MIGRATIONS \\(MIGRATION_NAME, APPLIED_AT\\) VALUES \\('([^']+\\.sql)'/",
    $master,
    $historyMatches
);

$registered = $registeredMatches[1];
$skipped = $skippedMatches[1];
$masterOrder = array_column($masterMatches, 3);
$migrationFiles = array_map('basename', glob($migrationDirectory . DIRECTORY_SEPARATOR . '*.sql') ?: []);

if ($registered !== $masterOrder) {
    foreach ($registered as $index => $filename) {
        if (($masterOrder[$index] ?? null) !== $filename) {
            throw new RuntimeException(sprintf(
                'Migration order differs at step %d: PHP has %s; SQL*Plus has %s.',
                $index + 1,
                $filename,
                $masterOrder[$index] ?? 'no step'
            ));
        }
    }
}

if ($registered !== $pendingMatches[1] || $registered !== $historyMatches[1]) {
    throw new RuntimeException('The SQL*Plus pending check and history update must cover the registered migration order.');
}

if (count($registered) !== 27 || count($masterMatches) !== 27) {
    throw new RuntimeException('The official migration sequence should contain 27 files.');
}

foreach ($masterMatches as $index => $step) {
    if ((int) $step[1] !== $index + 1 || (int) $step[2] !== count($masterMatches)) {
        throw new RuntimeException('The SQL*Plus migration step numbers are out of sequence.');
    }
}

$knownFiles = array_merge($registered, $skipped);
if (array_diff($migrationFiles, $knownFiles) || array_diff($knownFiles, $migrationFiles)) {
    throw new RuntimeException('Every migration file must be registered or explicitly marked as skipped.');
}

echo "Oracle migration order and registry checks passed.\n";
