<?php

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$applications = [
    [ 'id' => '103', 'final_status' => 'DITOLAK', 'status' => 'DITOLAK' ],
    [ 'id' => '102', 'final_status' => 'ACCEPTED', 'status' => 'ACCEPTED' ],
    [ 'id' => '101', 'final_status' => '', 'status' => 'INTERVIEW_HR' ],
];
$selected = recruitment_get_default_applicant_application( $applications );
if ( '101' !== ( $selected['id'] ?? '' ) ) {
    throw new RuntimeException( 'The default tracking selection must prefer the newest ongoing application.' );
}

$selected = recruitment_get_default_applicant_application( array_slice( $applications, 0, 2 ) );
if ( '103' !== ( $selected['id'] ?? '' ) ) {
    throw new RuntimeException( 'When all applications are complete, tracking must fall back to the newest application.' );
}

if ( null !== recruitment_get_default_applicant_application( [] ) ) {
    throw new RuntimeException( 'An empty application list must not produce a selection.' );
}

echo "Applicant tracking default selection checks passed.\n";
