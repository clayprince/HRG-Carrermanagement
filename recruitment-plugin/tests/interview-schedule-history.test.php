<?php

if ( ! function_exists( 'wp_timezone' ) ) {
    function wp_timezone(): DateTimeZone {
        return new DateTimeZone( 'UTC' );
    }
}

require_once dirname( __DIR__ ) . '/database/connection/class-oracle-connection.php';
require_once dirname( __DIR__ ) . '/database/class-database.php';

$database = new Recruitment_Database();
$past_date = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
$result = $database->save_interview_schedules(
    'HR',
    [ $past_date ],
    [
        [
            'start' => '09:00',
            'end' => '10:00',
            'method' => 'OFFLINE',
            'location' => 'Kantor',
            'interviewer_name' => 'HR',
            'capacity' => 1,
        ],
    ]
);

if ( ! empty( $result['success'] ) || 'past_schedule_archived' !== ( $result['error'] ?? '' ) ) {
    throw new RuntimeException( 'Past interview schedules must be preserved and rejected for editing.' );
}

echo "Interview schedule history checks passed.\n";
