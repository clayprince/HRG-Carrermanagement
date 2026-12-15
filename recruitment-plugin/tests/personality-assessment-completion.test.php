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
    return 'valid-nonce' === $nonce && 'recruitment_personality_complete_papi' === $action;
}

function recruitment_get_assessment_state( $user_id, $meta_key ) {
    return $GLOBALS['personality_assessment_test_state'];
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

class Personality_Assessment_Test_Redirect extends RuntimeException {
    public string $url;

    public function __construct( string $url ) {
        $this->url = $url;
        parent::__construct( $url );
    }
}

class Recruitment_Database {
    public int $completion_calls = 0;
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

echo "Personality assessment completion checks passed.\n";
