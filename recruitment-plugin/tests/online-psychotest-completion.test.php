<?php

$GLOBALS['daw_test_assessment_options'] = [];
$GLOBALS['daw_test_capabilities'] = [];

if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( string $capability ): bool {
        return ! empty( $GLOBALS['daw_test_capabilities'][ $capability ] );
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $option, $default = false ) {
        return $GLOBALS['daw_test_assessment_options'][ $option ] ?? $default;
    }
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$candidate_id = 71;
$application_id = 304;
$GLOBALS['daw_test_capabilities']['manage_recruitment'] = true;
$GLOBALS['daw_test_assessment_options'][
    recruitment_assessment_option_name( $candidate_id, 'recruitment_iq_assessment', $application_id )
] = [
    'candidate_id' => $candidate_id,
    'application_id' => $application_id,
    'status' => 'complete',
];
$GLOBALS['daw_test_assessment_options'][
    recruitment_assessment_option_name( $candidate_id, 'recruitment_pauli_assessment' )
] = [
    'candidate_id' => $candidate_id,
    'application_id' => $application_id + 1,
    'status' => 'complete',
];
$GLOBALS['daw_test_assessment_options'][
    recruitment_assessment_option_name( $candidate_id, 'recruitment_personality_assessment' )
] = [
    'candidate_id' => $candidate_id,
    'application_id' => $application_id,
    'tests' => [
        'disc' => [ 'status' => 'complete' ],
        'papi' => [ 'status' => 'in_progress' ],
    ],
];

$statuses = recruitment_get_online_psychotest_completion_statuses( $candidate_id, $application_id );
if (
    'completed' !== $statuses['iq']
    || 'not_completed' !== $statuses['pauli']
    || 'completed' !== $statuses['disc']
    || 'not_completed' !== $statuses['papi']
) {
    throw new RuntimeException( 'Psychotest status must be application-scoped and read from both assessment storage formats.' );
}

$GLOBALS['daw_test_capabilities']['manage_recruitment'] = false;
$statuses = recruitment_get_online_psychotest_completion_statuses( $candidate_id, $application_id );
if ( 'not_completed' !== $statuses['iq'] ) {
    throw new RuntimeException( 'Psychotest status must not be exposed without HR permission.' );
}

echo "Online psychotest completion checks passed.\n";
