<?php

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

function absint( $value ): int {
    return abs( (int) $value );
}

function sanitize_text_field( $value ): string {
    return is_scalar( $value ) ? trim( (string) $value ) : '';
}

function sanitize_key( $value ): string {
    return is_scalar( $value ) ? strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ) : '';
}

function wp_unslash( $value ) {
    return $value;
}

function wp_verify_nonce( $nonce, $action ): bool {
    return 'valid-nonce' === $nonce && str_starts_with( $action, 'recruitment_personality_complete_' );
}

function recruitment_get_assessment_state( $user_id, $meta_key ) {
    return $GLOBALS['personality_assessment_test_state'];
}

function recruitment_update_assessment_state( $user_id, $meta_key, array $state ): void {
    $GLOBALS['personality_assessment_test_state'] = $state;
}

function get_option( $key, $default = false ) {
    return 'recruitment_psychotest_tests' === $key
        ? ( $GLOBALS['personality_assessment_test_settings'] ?? $default )
        : $default;
}

function recruitment_get_public_url( $page, array $args = [] ): string {
    return '/public-site/?' . http_build_query( $args );
}

function wp_safe_redirect( $url ): void {
    throw new Personality_Assessment_Test_Redirect( $url );
}

function wp_die( $message, $title = '', $args = [] ): void {
    throw new RuntimeException( (string) $message );
}

function is_wp_error( $value ): bool {
    return $value instanceof WP_Error;
}

class WP_Error {
}

class Personality_Assessment_Test_Redirect extends RuntimeException {
    public string $url;

    public function __construct( string $url ) {
        $this->url = $url;
        parent::__construct( $url );
    }
}

class Recruitment_Database {
    public int $completion_calls = 0;
    public array $completed_response_ids = [];

    public function __construct() {
        $GLOBALS['personality_assessment_test_database'] = $this;
    }

    public function complete_personality_assessment( int $candidate_id, int $application_id, int $test_id, int $started_at, array $response_ids ): array {
        $this->completion_calls++;
        $this->completed_response_ids = $response_ids;
        return [ 'success' => true, 'result_id' => 991 ];
    }
}

require_once dirname( __DIR__ ) . '/includes/class-personality-assessment.php';

$GLOBALS['personality_assessment_test_state'] = [
    'candidate_id' => 101,
    'application_id' => 141,
    'active_test' => '',
    'tests' => [
        'disc' => [ 'status' => 'complete', 'result_id' => 51 ],
        'papi' => [ 'status' => 'complete', 'result_id' => 52 ],
    ],
];
$_POST = [
    '_wpnonce' => 'valid-nonce',
    'personality_action' => 'complete',
];
$_GET = [];

$assessment = new Recruitment_Personality_Assessment();
$completion_handler = new ReflectionMethod( Recruitment_Personality_Assessment::class, 'handle_complete_request' );
if ( PHP_VERSION_ID < 80100 ) {
    $completion_handler->setAccessible( true );
}

try {
    $completion_handler->invoke( $assessment, 7, 101, 'papi' );
    throw new RuntimeException( 'Repeating a completed PAPI submission must redirect instead of returning an error.' );
} catch ( Personality_Assessment_Test_Redirect $redirect ) {
    if ( '/public-site/?test=papi&application_id=141' !== $redirect->url ) {
        throw new RuntimeException( 'A repeated completion must return to the completed test for its application.' );
    }
}

$deadline_method = new ReflectionMethod( Recruitment_Personality_Assessment::class, 'get_test_deadline' );
if ( PHP_VERSION_ID < 80100 ) {
    $deadline_method->setAccessible( true );
}
$GLOBALS['personality_assessment_test_settings'] = [ 'disc' => [ 'duration' => 37 ] ];
$configured_deadline = $deadline_method->invoke( $assessment, 'disc', [ 'started_at' => 1000 ] );
$stored_deadline = $deadline_method->invoke(
    $assessment,
    'disc',
    [ 'started_at' => 1000, 'duration_minutes' => 12 ]
);
if ( 3220 !== $configured_deadline || 1720 !== $stored_deadline ) {
    throw new RuntimeException( 'Personality deadlines must use the configured duration and preserve the session duration.' );
}

$GLOBALS['personality_assessment_test_state'] = [
    'candidate_id' => 101,
    'application_id' => 141,
    'active_test' => 'disc',
    'tests' => [
        'disc' => [
            'id' => 20,
            'status' => 'active',
            'started_at' => time() - 600,
            'deadline' => time() - 1,
            'question_order' => [ 301, 302 ],
            'answers' => [ 301 => [ 'most' => 0, 'least' => 1 ] ],
            'response_ids' => [ 301 => 701 ],
        ],
        'papi' => [ 'status' => 'locked' ],
    ],
];
$_POST = [
    '_wpnonce' => 'valid-nonce',
    'personality_action' => 'complete',
    'answers' => [],
];

try {
    $completion_handler->invoke( $assessment, 7, 101, 'disc' );
    throw new RuntimeException( 'An expired personality assessment must complete with saved answers only.' );
} catch ( Personality_Assessment_Test_Redirect $redirect ) {
    if ( '/public-site/?test=disc' !== $redirect->url ) {
        throw new RuntimeException( 'An expired assessment must return to its completed page.' );
    }
}

if ( 1 !== $GLOBALS['personality_assessment_test_database']->completion_calls
    || [ 701 ] !== $GLOBALS['personality_assessment_test_database']->completed_response_ids
    || 'complete' !== $GLOBALS['personality_assessment_test_state']['tests']['disc']['status'] ) {
    throw new RuntimeException( 'Expired completion must include saved responses and omit unanswered questions.' );
}

echo "Personality assessment completion checks passed.\n";
