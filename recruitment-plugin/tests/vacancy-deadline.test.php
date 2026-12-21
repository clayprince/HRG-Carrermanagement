<?php

function current_time( string $type = 'mysql' ): string {
    return '2026-12-16';
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$valid_deadlines = [ '2026-12-16', '2027-01-01' ];
foreach ( $valid_deadlines as $deadline ) {
    if ( ! recruitment_is_valid_vacancy_deadline( $deadline ) ) {
        throw new RuntimeException( 'A valid deadline today or later should be accepted.' );
    }
}

$invalid_deadlines = [ '', '2026-12-15', '2026-02-30', '16-12-2026' ];
foreach ( $invalid_deadlines as $deadline ) {
    if ( recruitment_is_valid_vacancy_deadline( $deadline ) ) {
        throw new RuntimeException( 'An empty, past, impossible, or malformed deadline must be rejected.' );
    }
}

echo "Vacancy deadline checks passed.\n";
