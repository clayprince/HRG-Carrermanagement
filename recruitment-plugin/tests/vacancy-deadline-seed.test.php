<?php

function current_time( string $type = 'mysql' ): string {
    return '2026-12-28';
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$deadline = recruitment_get_vacancy_deadline_seed( [ 'target_date' => '2027-01-15' ] );
if ( '2027-01-15' !== $deadline ) {
    throw new RuntimeException( 'A valid FPTK target date should seed the vacancy application deadline.' );
}

$deadline = recruitment_get_vacancy_deadline_seed(
    [ 'target_date' => '2027-01-15' ],
    '2027-02-01'
);
if ( '2027-02-01' !== $deadline ) {
    throw new RuntimeException( 'An HR-edited deadline should be preserved instead of being replaced by the FPTK target date.' );
}

if ( '' !== recruitment_get_vacancy_deadline_seed( [ 'target_date' => 'not-a-date' ] ) ) {
    throw new RuntimeException( 'An invalid target date should not be copied to the draft deadline.' );
}

if ( '' !== recruitment_get_vacancy_deadline_seed( [ 'target_date' => '2027-02-31' ] ) ) {
    throw new RuntimeException( 'An impossible calendar date should not be copied to the draft deadline.' );
}

if ( '' !== recruitment_get_vacancy_deadline_seed( [] ) ) {
    throw new RuntimeException( 'A missing target date should leave the draft deadline empty.' );
}

echo "Vacancy deadline seed checks passed.\n";
