<?php

/**
 * helpers.php — helper functions and WordPress mock (sandbox only).
 *
 * Berisi:
 * 1. Helper functions yang dipakai lintas module.
 * 2. Mock WordPress functions agar sandbox dapat berjalan tanpa WordPress.
 *    Hapus bagian mock ini saat dijalankan di WordPress asli.
 */

// ---------------------------------------------------------------------------
// WordPress time constants — fallback agar helpers.php aman di luar WordPress
// ---------------------------------------------------------------------------

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
    define( 'WEEK_IN_SECONDS', 604800 );
}

// ---------------------------------------------------------------------------
// Plugin helper functions
// ---------------------------------------------------------------------------

if ( ! function_exists( 'get_posts' ) ) {
    function get_posts( array $args = [] ): array {
        return [];
    }
}

if ( ! function_exists( 'get_post' ) ) {
    function get_post( $post_id = null ) {
        return null;
    }
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $value ): string {
        return trim( strip_tags( (string) $value ) );
    }
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
    function sanitize_textarea_field( $value ): string {
        return trim( strip_tags( (string) $value ) );
    }
}

if ( ! function_exists( 'sanitize_email' ) ) {
    function sanitize_email( $value ): string {
        return filter_var( trim( (string) $value ), FILTER_SANITIZE_EMAIL ) ?: '';
    }
}

if ( ! function_exists( 'is_email' ) ) {
    function is_email( $value ): bool {
        return false !== filter_var( (string) $value, FILTER_VALIDATE_EMAIL );
    }
}

if ( ! function_exists( 'sanitize_file_name' ) ) {
    function sanitize_file_name( $value ): string {
        return preg_replace( '/[^A-Za-z0-9._-]/', '-', basename( (string) $value ) );
    }
}

if ( ! function_exists( 'sanitize_mime_type' ) ) {
    function sanitize_mime_type( $value ): string {
        return preg_replace( '/[^A-Za-z0-9.+-]/', '', (string) $value );
    }
}

if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( $value ) {
        return is_string( $value ) ? stripslashes( $value ) : $value;
    }
}

if ( ! function_exists( 'current_time' ) ) {
    function current_time( string $type = 'mysql' ): string {
        return 'mysql' === $type ? date( 'Y-m-d H:i:s' ) : (string) time();
    }
}

if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( string $url ): string {
        return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( $value ): string {
        return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( $value ): string {
        return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'esc_textarea' ) ) {
    function esc_textarea( $value ): string {
        return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'wp_get_current_user' ) && ! defined( 'WPINC' ) ) {
    function wp_get_current_user(): object {
        return (object) [ 'ID' => 0, 'display_name' => 'Preview Applicant', 'user_email' => 'applicant@example.com', 'roles' => [] ];
    }
}

if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id(): int {
        return (int) ( wp_get_current_user()->ID ?? 0 );
    }
}

if ( ! function_exists( 'get_user_meta' ) ) {
    function get_user_meta( int $user_id, string $key = '', bool $single = false ) {
        return $single ? '' : [];
    }
}

if ( ! function_exists( 'delete_user_meta' ) ) {
    function delete_user_meta( int $user_id, string $meta_key ): bool {
        return false;
    }
}

if ( ! function_exists( 'wp_kses_post' ) ) {
    function wp_kses_post( $value ): string {
        return strip_tags( (string) $value, '<a><br><em><strong><p><ul><ol><li>' );
    }
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
    function wp_nonce_field( string $action = '-1', string $name = '_wpnonce' ): void {
        echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="sandbox-nonce">';
    }
}

if ( ! function_exists( 'wp_verify_nonce' ) && ! defined( 'WPINC' ) ) {
    function wp_verify_nonce( $nonce, string $action = '-1' ): bool {
        return (string) $nonce === 'sandbox-nonce';
    }
}

if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $value ): string {
        return (string) json_encode( $value );
    }
}

if ( ! function_exists( 'wp_safe_redirect' ) && ! defined( 'WPINC' ) ) {
    function wp_safe_redirect( string $location, int $status = 302 ): void {
        if ( ob_get_level() ) {
            ob_end_clean();
        }
        header( 'Location: ' . $location, true, $status );
    }
}

if ( ! function_exists( 'absint' ) ) {
    function absint( $value ): int {
        return abs( (int) $value );
    }
}

if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $value ): string {
        return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
    }
}

if ( ! function_exists( 'sanitize_title' ) ) {
    function sanitize_title( $value ): string {
        return sanitize_key( str_replace( ' ', '-', (string) $value ) );
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $option, $default = false ) {
        return $default;
    }
}

if ( ! function_exists( 'get_page_by_path' ) ) {
    function get_page_by_path( string $path ) {
        return null;
    }
}

if ( ! function_exists( 'get_permalink' ) ) {
    function get_permalink( $post = null ): string {
        return home_url( '/' );
    }
}

if ( ! function_exists( 'home_url' ) ) {
    function home_url( string $path = '/' ): string {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $request_uri = $_SERVER['REQUEST_URI'] ?? '/';
        $base_path = preg_replace( '#/[^/]+$#', '', parse_url( $request_uri, PHP_URL_PATH ) ?: '/' );
        $base_path = '/' === $base_path ? '' : $base_path;
        return 'http://' . $host . $base_path . '/' . ltrim( $path, '/' );
    }
}

if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( string $path = '' ): string {
        return home_url( $path );
    }
}

if ( ! function_exists( 'add_query_arg' ) ) {
    function add_query_arg( $key, $value = '', string $url = '' ): string {
        if ( is_array( $key ) ) {
            $args = $key;
            $url = (string) $value;
        } else {
            $args = [ $key => $value ];
        }

        $separator = str_contains( $url, '?' ) ? '&' : '?';
        return $url . $separator . http_build_query( $args );
    }
}

if ( ! function_exists( 'selected' ) ) {
    function selected( $selected, $current, bool $echo = true ): string {
        $attribute = (string) $selected === (string) $current ? 'selected="selected"' : '';
        if ( $echo ) {
            echo $attribute;
        }
        return $attribute;
    }
}

function recruitment_get_plugin_url( string $path = '' ): string {
    $base_url = defined( 'RECRUITMENT_STANDALONE_PLUGIN_URL' )
        ? RECRUITMENT_STANDALONE_PLUGIN_URL
        : RECRUITMENT_PLUGIN_URL;
    return $base_url . ltrim( $path, '/' );
}

function recruitment_get_plugin_path( string $path = '' ): string {
    return RECRUITMENT_PLUGIN_PATH . ltrim( $path, '/' );
}

/**
 * Get the URL to a specific public application page.
 *
 * @param string $slug E.g. 'careers', 'job-detail', 'application-form'.
 */
function recruitment_get_application_url( string $slug = 'careers', array $args = [] ): string {
    $page = get_page_by_path( 'recruitment-' . sanitize_title( $slug ) );
    $url  = $page ? get_permalink( $page ) : home_url( '/' );

    return add_query_arg( $args, $url );
}

function recruitment_get_public_url( string $screen = 'careers', array $args = [] ): string {
    if ( defined( 'RECRUITMENT_STANDALONE_FRONT_CONTROLLER' ) ) {
        if ( recruitment_is_ui_preview() ) {
            $args = array_merge( [ 'daw_ui_preview' => '1' ], $args );
        }

        return add_query_arg(
            array_merge( [ 'recruitment_page' => sanitize_key( $screen ) ], $args ),
            RECRUITMENT_STANDALONE_FRONT_CONTROLLER
        );
    }

    $page_id = absint( get_option( 'recruitment_public_page_id', 0 ) );
    if ( ! $page_id && function_exists( 'get_queried_object_id' ) ) {
        $page_id = absint( get_queried_object_id() );
    }
    $base_url = $page_id ? get_permalink( $page_id ) : home_url( '/' );
    if ( recruitment_is_ui_preview() ) {
        $args = array_merge( [ 'daw_ui_preview' => '1' ], $args );
    }

    return add_query_arg( array_merge( [ 'recruitment_page' => sanitize_key( $screen ) ], $args ), $base_url );
}

function recruitment_normalize_application_stage( $value ): string {
    $status_stages = [
        'submitted' => 'administration',
        'screening' => 'administration',
        'administrasi' => 'administration',
        'seleksi_administrasi' => 'administration',
        'administration' => 'administration',
        'administrative' => 'administration',
        'dalam_proses' => 'administration',
        'psychological_test' => 'psychological_test',
        'psych_test' => 'psychological_test',
        'psikotes' => 'psychological_test',
        'tes_psikologi' => 'psychological_test',
        'tes_psikotes' => 'psychological_test',
        'interview' => 'hr_interview',
        'interview_hr' => 'hr_interview',
        'wawancara_hr' => 'hr_interview',
        'hr_interview' => 'hr_interview',
        'interview_user' => 'user_interview',
        'wawancara_user' => 'user_interview',
        'user_interview' => 'user_interview',
        'accepted' => 'final',
        'diterima' => 'final',
        'lolos' => 'final',
        'rejected' => 'final',
        'ditolak' => 'final',
        'tidak_lolos' => 'final',
        'tidak_diterima' => 'final',
        'final' => 'final',
        'final_decision' => 'final',
        'keputusan_akhir' => 'final',
    ];
    $key = strtolower( trim( (string) $value ) );
    $key = str_replace( [ ' ', '-', '/', '\\' ], '_', $key );
    $key = preg_replace( '/_+/', '_', $key );

    return $status_stages[ $key ] ?? 'other';
}

function recruitment_is_final_application_decision( $value ): bool {
    $key = strtolower( trim( (string) $value ) );
    $key = str_replace( [ ' ', '-' ], '_', $key );

    return in_array( $key, [ 'accepted', 'diterima', 'lolos', 'rejected', 'ditolak', 'tidak_lolos', 'tidak_diterima', 'tolak' ], true );
}

/**
 * Count active applications by their current recruitment stage.
 *
 * @param array<int, array<string, mixed>> $applications
 * @return array{administration: int, psychological_test: int, hr_interview: int, user_interview: int, final: int}
 */
function recruitment_get_active_application_stage_counts( array $applications ): array {
    $counts = [
        'administration' => 0,
        'psychological_test' => 0,
        'hr_interview' => 0,
        'user_interview' => 0,
        'final' => 0,
    ];

    foreach ( $applications as $application ) {
        $application = array_change_key_case( $application, CASE_LOWER );
        $status = strtolower( str_replace( [ ' ', '-' ], '_', (string) ( $application['status'] ?? 'submitted' ) ) );
        $decision_status = strtolower( str_replace( [ ' ', '-' ], '_', (string) ( $application['final_status'] ?? '' ) ) );
        if ( '' === $decision_status ) {
            $decision_status = $status;
        }
        if ( recruitment_is_final_application_decision( $decision_status ) ) {
            continue;
        }

        $stage_source = trim( (string) ( $application['stage'] ?? '' ) );
        $stage = recruitment_normalize_application_stage( '' !== $stage_source ? $stage_source : $status );
        if ( isset( $counts[ $stage ] ) ) {
            $counts[ $stage ] += max( 0, (int) ( $application['count'] ?? 1 ) );
        }
    }

    return $counts;
}

/**
 * Get the public announcement for a selection decision recorded in the timeline.
 *
 * @param array<string, mixed> $event
 * @param array<string, mixed>|null $previous_event
 * @return array{stage_label: string, outcome: string, next_page: string, next_label: string, awaiting_final_decision: bool, is_final: bool}|null
 */
function recruitment_get_application_stage_announcement( array $event, ?array $previous_event = null ): ?array {
    $normalize = static function ( $value ): string {
        return trim( strtoupper( (string) preg_replace( '/[^a-z0-9]+/i', '_', (string) $value ) ), '_' );
    };
    $stage_key = $normalize( $event['stage'] ?? '' );
    $status_key = $normalize( $event['status'] ?? '' );
    $note_key = $normalize( $event['note'] ?? '' );
    $is_final_stage = 'FINAL' === $stage_key
        || false !== strpos( $stage_key, 'FINAL_DECISION' )
        || false !== strpos( $stage_key, 'KEPUTUSAN_AKHIR' )
        || false !== strpos( $stage_key, 'KEPUTUSAN_FINAL' );

    if ( $is_final_stage ) {
        if ( ! in_array( $status_key, [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
            return null;
        }

        return [
            'stage_label' => 'Keputusan Akhir',
            'outcome' => in_array( $status_key, [ 'DITERIMA', 'ACCEPTED' ], true ) ? 'passed' : 'failed',
            'next_page' => '',
            'next_label' => '',
            'awaiting_final_decision' => false,
            'is_final' => true,
        ];
    }

    $stage_labels = [
        'ADMINISTRASI' => 'Seleksi Administrasi',
        'SCREENING' => 'Seleksi Administrasi',
        'SUBMITTED' => 'Seleksi Administrasi',
        'PSIKOTES' => 'Psikotes',
        'INTERVIEW_HR' => 'Wawancara HR',
        'INTERVIEW_USER' => 'Wawancara User',
    ];

    if ( 'TIDAK_LOLOS_WAWANCARA_USER' === $status_key ) {
        return [
            'stage_label' => 'Wawancara User',
            'outcome' => 'failed',
            'next_page' => '',
            'next_label' => '',
            'awaiting_final_decision' => false,
            'is_final' => false,
        ];
    }

    if ( 'LOLOS_WAWANCARA_USER' === $status_key ) {
        return [
            'stage_label' => 'Wawancara User',
            'outcome' => 'passed',
            'next_page' => '',
            'next_label' => '',
            'awaiting_final_decision' => true,
            'is_final' => false,
        ];
    }

    if (
        'INTERVIEW_USER' === $stage_key
        && 'INTERVIEW_USER' === $status_key
        && false !== strpos( $note_key, 'HASIL_WAWANCARA_HR_LOLOS' )
        && false === strpos( $note_key, 'TIDAK_LOLOS' )
    ) {
        return [
            'stage_label' => 'Wawancara HR',
            'outcome' => 'passed',
            'next_page' => 'interview-booking',
            'next_label' => 'Lanjut ke Jadwal Wawancara User',
            'awaiting_final_decision' => false,
            'is_final' => false,
        ];
    }

    if ( 'DITOLAK' === $status_key && false !== strpos( $note_key, 'HASIL_WAWANCARA_HR' ) ) {
        return [
            'stage_label' => 'Wawancara HR',
            'outcome' => 'failed',
            'next_page' => '',
            'next_label' => '',
            'awaiting_final_decision' => false,
            'is_final' => false,
        ];
    }

    if ( 'DITOLAK' === $status_key && false !== strpos( $note_key, 'HASIL_SELEKSI_TIDAK_LOLOS' ) ) {
        return [
            'stage_label' => $stage_labels[ $stage_key ] ?? 'Seleksi',
            'outcome' => 'failed',
            'next_page' => '',
            'next_label' => '',
            'awaiting_final_decision' => false,
            'is_final' => false,
        ];
    }

    if ( false === strpos( $note_key, 'LOLOS_KE_TAHAP' ) ) {
        return null;
    }

    $next_steps = [
        'PSIKOTES' => [ 'Seleksi Administrasi', 'psychotest-preparation', 'Lanjut ke Persiapan Psikotes' ],
        'INTERVIEW_HR' => [ 'Psikotes', 'interview-booking', 'Lanjut ke Jadwal Wawancara HR' ],
        'INTERVIEW_USER' => [ 'Wawancara HR', 'interview-booking', 'Lanjut ke Jadwal Wawancara User' ],
        'FINAL' => [ 'Wawancara User', '', '' ],
    ];
    if ( ! isset( $next_steps[ $status_key ] ) ) {
        return null;
    }

    $previous_stage_key = $normalize( $previous_event['stage'] ?? '' );

    return [
        'stage_label' => $stage_labels[ $previous_stage_key ] ?? $next_steps[ $status_key ][0],
        'outcome' => 'passed',
        'next_page' => $next_steps[ $status_key ][1],
        'next_label' => $next_steps[ $status_key ][2],
        'awaiting_final_decision' => 'FINAL' === $status_key,
        'is_final' => false,
    ];
}

function recruitment_application_result_event_key( array $event ): string {
    $event_values = array_map(
        static fn ( string $field ): string => (string) ( $event[ $field ] ?? '' ),
        [ 'stage', 'status', 'changed_at', 'note' ]
    );

    return hash( 'sha256', implode( "\0", $event_values ) );
}

function recruitment_application_result_viewed_option_name( string $candidate_id, string $application_id, string $event_key ): ?string {
    if (
        ! ctype_digit( $candidate_id )
        || '0' === $candidate_id
        || ! ctype_digit( $application_id )
        || '0' === $application_id
        || ! preg_match( '/^[a-f0-9]{64}$/', $event_key )
    ) {
        return null;
    }

    return 'daw_result_viewed_' . substr( hash( 'sha256', $candidate_id . "\0" . $application_id . "\0" . $event_key ), 0, 40 );
}

function recruitment_has_viewed_application_result( string $candidate_id, string $application_id, string $event_key ): bool {
    return 0 < recruitment_get_application_result_viewed_at( $candidate_id, $application_id, $event_key );
}

function recruitment_get_application_result_viewed_at( string $candidate_id, string $application_id, string $event_key ): int {
    $option_name = recruitment_application_result_viewed_option_name( $candidate_id, $application_id, $event_key );
    if ( null === $option_name ) {
        return 0;
    }

    $viewed_at = get_option( $option_name, false );

    return is_numeric( $viewed_at ) ? max( 0, (int) $viewed_at ) : 0;
}

function recruitment_mark_application_result_viewed( string $candidate_id, string $application_id, string $event_key, ?int $viewed_at = null ): bool {
    $option_name = recruitment_application_result_viewed_option_name( $candidate_id, $application_id, $event_key );
    if ( null === $option_name ) {
        return false;
    }

    $viewed_at = $viewed_at ?? time();
    if ( add_option( $option_name, $viewed_at, '', false ) ) {
        return true;
    }

    $existing_viewed_at = recruitment_get_application_result_viewed_at( $candidate_id, $application_id, $event_key );
    if ( $existing_viewed_at < $viewed_at ) {
        return update_option( $option_name, $viewed_at, false );
    }

    return false;
}

function recruitment_final_decision_email_option_name( string $application_id ): ?string {
    if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
        return null;
    }

    return 'daw_final_decision_email_' . $application_id;
}

/**
 * @return array{status: string, decision: string, event_key: string, sent_at: string, attempted_at: string, error: string}|null
 */
function recruitment_get_final_decision_email_record( string $application_id, string $decision = '', string $event_key = '' ): ?array {
    $option_name = recruitment_final_decision_email_option_name( $application_id );
    if ( null === $option_name ) {
        return null;
    }

    $record = get_option( $option_name, null );
    if (
        ! is_array( $record )
        || ! in_array( (string) ( $record['status'] ?? '' ), [ 'sending', 'sent', 'failed' ], true )
        || ! in_array( (string) ( $record['decision'] ?? '' ), [ 'DITERIMA', 'DITOLAK' ], true )
        || ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $record['event_key'] ?? '' ) )
    ) {
        return null;
    }

    if ( '' !== $decision && $decision !== $record['decision'] ) {
        return null;
    }
    if ( '' !== $event_key && ! hash_equals( (string) $record['event_key'], $event_key ) ) {
        return null;
    }

    return [
        'status' => (string) $record['status'],
        'decision' => (string) $record['decision'],
        'event_key' => (string) $record['event_key'],
        'sent_at' => (string) ( $record['sent_at'] ?? '' ),
        'attempted_at' => (string) ( $record['attempted_at'] ?? '' ),
        'error' => (string) ( $record['error'] ?? '' ),
    ];
}

/**
 * @param array{status: string, decision: string, event_key: string, sent_at?: string, attempted_at?: string, error?: string} $record
 */
function recruitment_save_final_decision_email_record( string $application_id, array $record ): bool {
    $option_name = recruitment_final_decision_email_option_name( $application_id );
    if (
        null === $option_name
        || ! in_array( $record['status'] ?? '', [ 'sending', 'sent', 'failed' ], true )
        || ! in_array( $record['decision'] ?? '', [ 'DITERIMA', 'DITOLAK' ], true )
        || ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $record['event_key'] ?? '' ) )
    ) {
        return false;
    }

    return update_option(
        $option_name,
        [
            'status' => $record['status'],
            'decision' => $record['decision'],
            'event_key' => $record['event_key'],
            'sent_at' => (string) ( $record['sent_at'] ?? '' ),
            'attempted_at' => (string) ( $record['attempted_at'] ?? '' ),
            'error' => (string) ( $record['error'] ?? '' ),
        ],
        false
    );
}

function recruitment_final_decision_email_is_sent( string $application_id, string $event_key, string $decision ): bool {
    $record = recruitment_get_final_decision_email_record( $application_id, $decision, $event_key );

    return is_array( $record )
        && ( 'sent' === $record['status'] || ( 'sending' === $record['status'] && '' !== $record['sent_at'] ) );
}

/**
 * Check whether any timeline event records a completed User Department interview.
 *
 * @param array<int, array<string, mixed>> $timeline
 */
function recruitment_has_user_interview_result( array $timeline ): bool {
    foreach ( $timeline as $event ) {
        $status_key = strtoupper( trim( (string) preg_replace( '/[^a-z0-9]+/i', '_', (string) ( $event['status'] ?? '' ) ), '_' ) );
        if ( in_array( $status_key, [ 'LOLOS_WAWANCARA_USER', 'TIDAK_LOLOS_WAWANCARA_USER' ], true ) ) {
            return true;
        }
    }

    return false;
}

function recruitment_get_department_login_url( array $args = [] ): string {
    $page_id = absint( get_option( 'recruitment_department_login_page_id', 0 ) );
    $base_url = $page_id ? get_permalink( $page_id ) : recruitment_get_public_url( 'portal' );

    return add_query_arg(
        array_merge(
            [
                'recruitment_page' => 'login',
                'target' => 'user_department',
            ],
            $args
        ),
        $base_url
    );
}

function recruitment_is_ui_preview(): bool {
    if ( '1' !== sanitize_text_field( wp_unslash( $_GET['daw_ui_preview'] ?? '' ) ) ) {
        return false;
    }

    if ( ( defined( 'RECRUITMENT_SANDBOX' ) && RECRUITMENT_SANDBOX )
        || ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) ) {
        return true;
    }

    return false;
}

function recruitment_logout_form( string $label, string $redirect_url, string $class = '' ): string {
    if ( ! function_exists( 'admin_url' ) || ! function_exists( 'wp_nonce_field' ) ) {
        return '';
    }

    $is_applicant = recruitment_is_applicant_user()
        || 'service_unavailable' === recruitment_get_applicant_session_error();

    if ( $is_applicant ) {
        $redirect_url = recruitment_get_public_url( 'applicant-login' );
    } elseif ( home_url( '/' ) === untrailingslashit( $redirect_url ) . '/' ) {
        $account_type = is_user_logged_in() ? (string) get_user_meta( get_current_user_id(), 'daw_oracle_account_type', true ) : '';
        $redirect_url = 'user_department' === $account_type
            ? recruitment_get_department_login_url()
            : ( 'hr' === $account_type
                ? recruitment_get_public_url( 'login', [ 'target' => 'hr' ] )
                : recruitment_get_public_url( 'applicant-login' ) );
    }

    ob_start();
    ?>
    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" class="<?= esc_attr( $class ) ?>">
        <input type="hidden" name="action" value="<?= esc_attr( $is_applicant ? 'daw_applicant_logout' : 'daw_logout' ) ?>">
        <input type="hidden" name="redirect_to" value="<?= esc_attr( $redirect_url ) ?>">
        <?php wp_nonce_field( $is_applicant ? 'daw_applicant_logout' : 'daw_logout' ); ?>
        <button type="submit" class="<?= esc_attr( $class ) ?>"><?= esc_html( $label ) ?></button>
    </form>
    <?php
    return (string) ob_get_clean();
}

function recruitment_is_applicant_user(): bool {
    return null !== recruitment_get_current_applicant();
}

function recruitment_get_applicant_session_error(): string {
    return (string) ( $GLOBALS['daw_applicant_session_error'] ?? '' );
}

function recruitment_abort_if_applicant_session_unavailable(): void {
    if ( 'service_unavailable' !== recruitment_get_applicant_session_error() ) {
        return;
    }

    $message = __( 'Akun pelamar sedang tidak dapat diverifikasi. Sesi Anda tetap tersimpan; silakan coba muat ulang halaman beberapa saat lagi.', 'recruitment-plugin' );
    if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
        wp_send_json_error( [ 'message' => $message ], 503 );
    }

    wp_die( esc_html( $message ), esc_html__( 'Layanan akun sementara tidak tersedia', 'recruitment-plugin' ), [ 'response' => 503 ] );
}

/**
 * Refresh the isolated applicant-session cookie when its idle expiry is extended.
 */
function recruitment_set_applicant_session_cookie( string $token, int $expires_at ): bool {
    $cookie_options = [
        'expires' => $expires_at,
        'path' => COOKIEPATH ?: '/',
        'domain' => COOKIE_DOMAIN,
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    if ( ! setcookie( 'daw_applicant_session', $token, $cookie_options ) ) {
        return false;
    }

    $_COOKIE['daw_applicant_session'] = $token;
    return true;
}

/**
 * Validate and return the candidate associated with the isolated applicant cookie.
 *
 * @return array<string, mixed>|null
 */
function recruitment_get_current_applicant(): ?array {
    static $cached_token = null;
    static $cached_applicant = null;
    $token = isset( $_COOKIE['daw_applicant_session'] ) && is_string( $_COOKIE['daw_applicant_session'] )
        ? $_COOKIE['daw_applicant_session']
        : '';
    if ( $token === $cached_token ) {
        return $cached_applicant;
    }
    $cached_token = $token;
    $cached_applicant = null;
    $GLOBALS['daw_applicant_session_error'] = '';
    if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
        return null;
    }
    $session_key = 'daw_applicant_session_' . hash( 'sha256', $token );
    $session = get_transient( $session_key );
    if ( ! is_array( $session ) || empty( $session['login_id'] ) ) {
        return null;
    }
    $result = ( new Recruitment_Database() )->get_applicant_account( (string) $session['login_id'] );
    if ( empty( $result['success'] ) ) {
        if ( 'service_unavailable' === (string) ( $result['error'] ?? '' ) ) {
            $GLOBALS['daw_applicant_session_error'] = 'service_unavailable';
        } else {
            delete_transient( $session_key );
            recruitment_clear_applicant_session_cookie();
        }
        return null;
    }
    $remember = ! empty( $session['remember'] );
    $expiration = $remember ? 14 * DAY_IN_SECONDS : 2 * HOUR_IN_SECONDS;
    $now = time();
    $expires_at = absint( $session['expires_at'] ?? 0 );
    if ( $expires_at <= $now + HOUR_IN_SECONDS ) {
        $expires_at = $now + $expiration;
        $session['remember'] = $remember;
        $session['expires_at'] = $expires_at;
        if ( headers_sent() ) {
            error_log( 'Applicant session lifetime could not be refreshed after response headers were sent.' );
        } elseif ( ! set_transient( $session_key, $session, $expiration ) ) {
            error_log( 'Applicant session lifetime could not be refreshed in storage.' );
        } elseif ( ! recruitment_set_applicant_session_cookie( $token, $expires_at ) ) {
            error_log( 'Applicant session cookie could not be refreshed.' );
        }
    }
    $cached_applicant = $result['account'];
    $cached_applicant['session_token'] = $token;
    return $cached_applicant;
}

function recruitment_applicant_psychotest_stage_status( ?string $application_id = null ): ?bool {
    $applicant = recruitment_get_current_applicant();
    if ( ! is_array( $applicant ) || empty( $applicant['id'] ) ) {
        return false;
    }

    $database = new Recruitment_Database();
    $applications = $database->get_applicant_applications( (string) $applicant['id'] );
    if ( $database->has_error() ) {
        return null;
    }

    foreach ( $applications as $application ) {
        if ( null !== $application_id && (string) ( $application['id'] ?? '' ) !== $application_id ) {
            continue;
        }

        $latest_stage = (string) ( $application['latest_stage'] ?? $application['status'] ?? '' );
        $stage_key = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', $latest_stage ), '_' ) );
        $final_status = strtoupper( trim( (string) ( $application['final_status'] ?? '' ) ) );
        $is_psychotest_stage = (
            false !== strpos( $stage_key, 'psikotes' )
            || false !== strpos( $stage_key, 'psycholog' )
            || 'tes_psikologi' === $stage_key
        ) && ! in_array( $final_status, [ 'DITERIMA', 'DITOLAK', 'ACCEPTED', 'REJECTED' ], true );
        if ( $is_psychotest_stage ) {
            return true;
        }
    }

    return false;
}

/**
 * Select the newest ongoing application, falling back to the newest application.
 *
 * @param array<int, array<string, mixed>> $applications Applications ordered newest first.
 * @return array<string, mixed>|null
 */
function recruitment_get_default_applicant_application( array $applications ): ?array {
    foreach ( $applications as $application ) {
        $status = strtoupper( trim( (string) ( ( $application['final_status'] ?? '' ) ?: ( $application['status'] ?? '' ) ) ) );
        if ( ! in_array( $status, [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
            return $application;
        }
    }

    return $applications[0] ?? null;
}

/**
 * Start an isolated candidate session without changing WordPress administrator cookies.
 *
 * @param array{id: string} $account
 */
function recruitment_start_applicant_session( array $account, bool $remember = false ): bool {
    if ( empty( $account['id'] ) || ! ctype_digit( (string) $account['id'] ) ) {
        return false;
    }
    recruitment_clear_applicant_session_cookie();
    try {
        $token = bin2hex( random_bytes( 32 ) );
    } catch ( RuntimeException $exception ) {
        error_log( 'Applicant session token generation failed.' );
        return false;
    }
    $expiration = $remember ? 14 * DAY_IN_SECONDS : 2 * HOUR_IN_SECONDS;
    $session_key = 'daw_applicant_session_' . hash( 'sha256', $token );
    $expires_at = time() + $expiration;
    set_transient(
        $session_key,
        [
            'login_id' => (string) $account['id'],
            'remember' => $remember,
            'expires_at' => $expires_at,
        ],
        $expiration
    );
    if ( ! recruitment_set_applicant_session_cookie( $token, $expires_at ) ) {
        delete_transient( $session_key );
        return false;
    }
    return true;
}

function recruitment_get_assessment_user_id(): int {
    $applicant = recruitment_get_current_applicant();
    if ( is_array( $applicant ) ) {
        $profile_id = $applicant['profile_id'] ?? $applicant['id'] ?? null;
        if ( null !== $profile_id && ctype_digit( (string) $profile_id ) && (int) $profile_id > 0 ) {
            return absint( $profile_id );
        }
    }

    if ( is_user_logged_in() ) {
        $user = wp_get_current_user();
        if ( in_array( 'daw_applicant', (array) $user->roles, true ) ) {
            return absint( $user->ID );
        }
        if ( function_exists( 'current_user_can' ) && ( current_user_can( 'manage_options' ) || current_user_can( 'manage_recruitment' ) ) ) {
            return absint( $user->ID );
        }
    }

    return 0;
}

/**
 * Read assessment progress from the applicant's isolated session storage or legacy user meta.
 *
 * @return mixed
 */
function recruitment_get_assessment_state( int $user_id, string $key, int $application_id = 0 ) {
    static $resolving_app_id = false;
    if ( $application_id < 1 && ! $resolving_app_id ) {
        $resolving_app_id = true;
        $application_id = recruitment_get_psychotest_application_id();
        $resolving_app_id = false;
    }

    $applicant = recruitment_get_current_applicant();
    if ( is_array( $applicant ) && $user_id === absint( $applicant['profile_id'] ?? 0 ) ) {
        if ( $application_id > 0 ) {
            $scoped_name = recruitment_assessment_option_name( $user_id, $key, $application_id );
            $scoped_val = get_option( $scoped_name, null );
            if ( null !== $scoped_val ) {
                return $scoped_val;
            }
        }

        $legacy_name = recruitment_assessment_option_name( $user_id, $key );
        $legacy_val = get_option( $legacy_name, null );
        if ( null !== $legacy_val ) {
            if ( $application_id > 0 ) {
                $saved_app_id = absint( is_array( $legacy_val ) ? ( $legacy_val['application_id'] ?? 0 ) : 0 );
                if ( $saved_app_id > 0 && $saved_app_id !== $application_id ) {
                    return null;
                }
                if ( $saved_app_id < 1 ) {
                    return null;
                }
            }
            return $legacy_val;
        }

        return null;
    }

    if ( is_user_logged_in() && $user_id === get_current_user_id() ) {
        $user = wp_get_current_user();
        if ( in_array( 'daw_applicant', (array) $user->roles, true ) ) {
            if ( $application_id > 0 ) {
                $scoped_meta = get_user_meta( $user_id, $key . '_' . $application_id, true );
                if ( '' !== $scoped_meta && null !== $scoped_meta && false !== $scoped_meta ) {
                    return $scoped_meta;
                }
            }
            $legacy_val = get_user_meta( $user_id, $key, true );
            if ( '' !== $legacy_val && null !== $legacy_val && false !== $legacy_val ) {
                if ( $application_id > 0 ) {
                    $saved_app_id = absint( is_array( $legacy_val ) ? ( $legacy_val['application_id'] ?? 0 ) : 0 );
                    if ( $saved_app_id > 0 && $saved_app_id !== $application_id ) {
                        return null;
                    }
                    if ( $saved_app_id < 1 ) {
                        return null;
                    }
                }
                return $legacy_val;
            }
            return null;
        }
    }

    return null;
}

/**
 * Check that saved assessment progress belongs to the current candidate and application.
 *
 * @param mixed $state
 */
function recruitment_assessment_state_matches_candidate( $state, int $candidate_id, int $application_id = 0 ): bool {
    if ( $candidate_id < 1 || ! is_array( $state ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
        return false;
    }
    if ( $application_id > 0 ) {
        return absint( $state['application_id'] ?? 0 ) === $application_id;
    }
    return true;
}

function recruitment_is_iq_assessment_complete_for_application( int $candidate_id, int $application_id ): bool {
    if ( $candidate_id < 1 || $application_id < 1 ) {
        return false;
    }

    $state = recruitment_get_assessment_state( $candidate_id, 'recruitment_iq_assessment', $application_id );
    return recruitment_assessment_state_matches_candidate( $state, $candidate_id, $application_id )
        && 'complete' === (string) ( $state['status'] ?? '' );
}

/**
 * Get completion status for each online assessment tied to one application.
 *
 * @return array<string, string>
 */
function recruitment_get_online_psychotest_completion_statuses( int $candidate_id, int $application_id ): array {
    $statuses = [
        'iq' => 'not_completed',
        'pauli' => 'not_completed',
        'disc' => 'not_completed',
        'papi' => 'not_completed',
    ];
    if ( $candidate_id < 1 || $application_id < 1 ) {
        return $statuses;
    }
    if (
        ! function_exists( 'current_user_can' )
        || ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) )
        || ! function_exists( 'get_option' )
    ) {
        return $statuses;
    }

    $read_state = static function ( string $key ) use ( $candidate_id, $application_id ) {
        $state = get_option( recruitment_assessment_option_name( $candidate_id, $key, $application_id ), null );
        if ( null === $state ) {
            $state = get_option( recruitment_assessment_option_name( $candidate_id, $key ), null );
        }
        return $state;
    };

    $iq_state = $read_state( 'recruitment_iq_assessment' );
    if (
        recruitment_assessment_state_matches_candidate( $iq_state, $candidate_id, $application_id )
        && 'complete' === (string) ( $iq_state['status'] ?? '' )
    ) {
        $statuses['iq'] = 'completed';
    }

    $pauli_state = $read_state( 'recruitment_pauli_assessment' );
    if (
        recruitment_assessment_state_matches_candidate( $pauli_state, $candidate_id, $application_id )
        && 'complete' === (string) ( $pauli_state['status'] ?? '' )
    ) {
        $statuses['pauli'] = 'completed';
    }

    $personality_state = $read_state( 'recruitment_personality_assessment' );
    if ( recruitment_assessment_state_matches_candidate( $personality_state, $candidate_id, $application_id ) ) {
        foreach ( [ 'disc', 'papi' ] as $test_key ) {
            if ( 'complete' === (string) ( $personality_state['tests'][ $test_key ]['status'] ?? '' ) ) {
                $statuses[ $test_key ] = 'completed';
            }
        }
    }

    return $statuses;
}

/**
 * Get completed test result IDs saved for one candidate/application pair.
 *
 * @return array<int, int>
 */
function recruitment_get_psychotest_result_ids_for_application( int $candidate_id, int $application_id ): array {
    if ( $candidate_id < 1 || $application_id < 1 ) {
        return [];
    }

    $result_ids = [];
    $iq_state = recruitment_get_assessment_state( $candidate_id, 'recruitment_iq_assessment', $application_id );
    if (
        recruitment_assessment_state_matches_candidate( $iq_state, $candidate_id, $application_id )
    ) {
        foreach ( (array) ( $iq_state['tests'] ?? [] ) as $test ) {
            $result_id = absint( is_array( $test ) ? ( $test['result_id'] ?? 0 ) : 0 );
            if ( $result_id > 0 ) {
                $result_ids[] = $result_id;
            }
        }
        foreach ( (array) ( $iq_state['results'] ?? [] ) as $result_id ) {
            $result_id = absint( $result_id );
            if ( $result_id > 0 ) {
                $result_ids[] = $result_id;
            }
        }
    }

    $pauli_state = recruitment_get_assessment_state( $candidate_id, 'recruitment_pauli_assessment', $application_id );
    if (
        recruitment_assessment_state_matches_candidate( $pauli_state, $candidate_id, $application_id )
        && 'complete' === (string) ( $pauli_state['status'] ?? '' )
    ) {
        $result_id = absint( $pauli_state['result_id'] ?? 0 );
        if ( $result_id > 0 ) {
            $result_ids[] = $result_id;
        }
    }

    $personality_state = recruitment_get_assessment_state( $candidate_id, 'recruitment_personality_assessment', $application_id );
    if (
        recruitment_assessment_state_matches_candidate( $personality_state, $candidate_id, $application_id )
    ) {
        foreach ( (array) ( $personality_state['tests'] ?? [] ) as $test ) {
            if ( ! is_array( $test ) || 'complete' !== (string) ( $test['status'] ?? '' ) ) {
                continue;
            }
            $result_id = absint( $test['result_id'] ?? 0 );
            if ( $result_id > 0 ) {
                $result_ids[] = $result_id;
            }
        }
    }

    return array_values( array_unique( $result_ids ) );
}

function recruitment_resolve_psychotest_mode( string $configured_mode, bool $has_online_evidence, bool $has_offline_evidence ): string {
    if ( $has_online_evidence && $has_offline_evidence ) {
        return 'conflict';
    }
    if ( $has_online_evidence ) {
        return 'online';
    }
    if ( $has_offline_evidence ) {
        return 'offline';
    }

    $configured_mode = strtolower( trim( $configured_mode ) );
    return in_array( $configured_mode, [ 'online', 'offline' ], true ) ? $configured_mode : 'unknown';
}

/**
 * Check whether this application has an active or completed online assessment session.
 *
 * @param array<int, int> $storage_user_ids
 */
function recruitment_has_online_psychotest_activity_for_application( int $candidate_id, int $application_id, array $storage_user_ids = [] ): bool {
    if ( $candidate_id < 1 || $application_id < 1 ) {
        return false;
    }
    if (
        function_exists( 'current_user_can' )
        && ! current_user_can( 'manage_recruitment' )
        && ! current_user_can( 'manage_options' )
    ) {
        return false;
    }

    $assessment_keys = [
        'recruitment_iq_assessment',
        'recruitment_pauli_assessment',
        'recruitment_personality_assessment',
    ];
    $storage_user_ids = array_values(
        array_unique(
            array_filter(
                array_map( 'absint', array_merge( [ $candidate_id ], $storage_user_ids ) )
            )
        )
    );

    foreach ( $storage_user_ids as $storage_user_id ) {
        foreach ( $assessment_keys as $assessment_key ) {
            $states = [
                get_option( recruitment_assessment_option_name( $storage_user_id, $assessment_key, $application_id ), null ),
            ];
            if ( function_exists( 'get_user_meta' ) ) {
                $states[] = get_user_meta( $storage_user_id, $assessment_key . '_' . $application_id, true );
            }

            foreach ( $states as $state ) {
                if ( ! recruitment_assessment_state_matches_candidate( $state, $candidate_id, $application_id ) ) {
                    continue;
                }

                if ( 'recruitment_personality_assessment' === $assessment_key ) {
                    foreach ( (array) ( $state['tests'] ?? [] ) as $test ) {
                        if ( is_array( $test ) && in_array( (string) ( $test['status'] ?? '' ), [ 'active', 'complete' ], true ) ) {
                            return true;
                        }
                    }
                } elseif ( in_array( (string) ( $state['status'] ?? '' ), [ 'active', 'complete' ], true ) ) {
                    return true;
                }
            }
        }
    }

    return false;
}

function recruitment_get_psychotest_application_id(): int {
    static $is_resolving = false;
    if ( $is_resolving ) {
        return 0;
    }
    $is_resolving = true;

    try {
        foreach ( [ $_POST['application_id'] ?? null, $_GET['application_id'] ?? null ] as $value ) {
            if ( is_scalar( $value ) && ctype_digit( (string) $value ) && (int) $value > 0 ) {
                return (int) $value;
            }
        }

        $applicant = recruitment_get_current_applicant();
        if ( is_array( $applicant ) && ! empty( $applicant['id'] ) ) {
            $database = new Recruitment_Database();
            $applications = $database->get_applicant_applications( (string) $applicant['id'] );
            if ( ! $database->has_error() && is_array( $applications ) ) {
                foreach ( $applications as $app ) {
                    $latest_stage = (string) ( $app['latest_stage'] ?? $app['status'] ?? '' );
                    $stage_key = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', $latest_stage ), '_' ) );
                    $final_status = strtoupper( trim( (string) ( $app['final_status'] ?? '' ) ) );
                    $is_psychotest_stage = (
                        false !== strpos( $stage_key, 'psikotes' )
                        || false !== strpos( $stage_key, 'psycholog' )
                        || 'tes_psikologi' === $stage_key
                    ) && ! in_array( $final_status, [ 'DITERIMA', 'DITOLAK', 'ACCEPTED', 'REJECTED' ], true );

                    if ( $is_psychotest_stage && ! empty( $app['id'] ) ) {
                        return (int) $app['id'];
                    }
                }
            }
        }

        $candidate_id = recruitment_get_assessment_user_id();
        if ( $candidate_id > 0 ) {
            foreach ( [ 'recruitment_iq_assessment', 'recruitment_pauli_assessment', 'recruitment_personality_assessment' ] as $key ) {
                $legacy_name = recruitment_assessment_option_name( $candidate_id, $key );
                $state = get_option( $legacy_name, null );
                if ( ! is_array( $state ) && is_user_logged_in() ) {
                    $state = get_user_meta( $candidate_id, $key, true );
                }
                if (
                    recruitment_assessment_state_matches_candidate( $state, $candidate_id )
                    && ctype_digit( (string) ( $state['application_id'] ?? '' ) )
                    && (int) $state['application_id'] > 0
                ) {
                    $app_id = (int) $state['application_id'];
                    if ( recruitment_applicant_psychotest_stage_status( (string) $app_id ) ) {
                        return $app_id;
                    }
                }
            }
        }

        return 0;
    } finally {
        $is_resolving = false;
    }
}

function recruitment_require_psychotest_preparation( int $application_id ): void {
    if ( $application_id < 1 ) {
        wp_die( esc_html__( 'Pilih lamaran psikotes yang aktif sebelum memulai tes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
    }

    $stage_status = recruitment_applicant_psychotest_stage_status( (string) $application_id );
    if ( null === $stage_status ) {
        wp_die( esc_html__( 'Status lamaran tidak dapat diverifikasi. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
    }
    if ( ! $stage_status ) {
        wp_die( esc_html__( 'Tes psikologi hanya tersedia untuk lamaran yang sedang berada pada tahap psikotes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
    }

    $proctoring = new Recruitment_Psychotest_Proctoring();
    if ( $proctoring->has_current_consent( $application_id ) ) {
        return;
    }
    if ( $proctoring->get_current_session_error() ) {
        wp_die( esc_html__( 'Status persiapan tidak dapat dibaca dari Oracle. Tes belum dapat dimulai.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
    }
    wp_die( esc_html__( 'Selesaikan Persiapan Assesment dari beranda psikotes sebelum memulai tes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
}

/**
 * Persist assessment progress without changing the applicant's isolated login cookie.
 *
 * @param mixed $value
 */
function recruitment_update_assessment_state( int $user_id, string $key, $value, int $application_id = 0 ): bool {
    if ( $application_id < 1 ) {
        $application_id = absint( is_array( $value ) ? ( $value['application_id'] ?? 0 ) : 0 );
        if ( $application_id < 1 ) {
            $application_id = recruitment_get_psychotest_application_id();
        }
    }

    if ( is_array( $value ) && $application_id > 0 && empty( $value['application_id'] ) ) {
        $value['application_id'] = $application_id;
    }

    $applicant = recruitment_get_current_applicant();
    if ( is_array( $applicant ) && $user_id === absint( $applicant['profile_id'] ?? 0 ) ) {
        $success = true;
        if ( $application_id > 0 ) {
            $scoped_name = recruitment_assessment_option_name( $user_id, $key, $application_id );
            $existing_scoped = get_option( $scoped_name, null );
            $saved_scoped = null === $existing_scoped
                ? add_option( $scoped_name, $value, '', false )
                : update_option( $scoped_name, $value, false );
            $success = $saved_scoped || get_option( $scoped_name, null ) === $value;
        }

        $option_name = recruitment_assessment_option_name( $user_id, $key );
        $existing = get_option( $option_name, null );
        $saved = null === $existing
            ? add_option( $option_name, $value, '', false )
            : update_option( $option_name, $value, false );
        $success = $success && ( $saved || get_option( $option_name, null ) === $value );

        if ( $success ) {
            return true;
        }
        wp_die( esc_html__( 'Kemajuan tes gagal disimpan. Jawaban tidak akan dianggap tersimpan; silakan coba kembali.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
        return false;
    }

    if ( is_user_logged_in() && $user_id === get_current_user_id() ) {
        $user = wp_get_current_user();
        if ( in_array( 'daw_applicant', (array) $user->roles, true ) ) {
            $meta_key = $application_id > 0 ? $key . '_' . $application_id : $key;
            $saved = update_user_meta( $user_id, $meta_key, $value );
            update_user_meta( $user_id, $key, $value );
            if ( $saved || get_user_meta( $user_id, $meta_key, true ) === $value ) {
                return true;
            }
            wp_die( esc_html__( 'Kemajuan tes gagal disimpan. Jawaban tidak akan dianggap tersimpan; silakan coba kembali.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
            return false;
        }
    }

    wp_die( esc_html__( 'Sesi pelamar tidak valid. Kemajuan tes tidak disimpan.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
    return false;
}

function recruitment_assessment_option_name( int $user_id, string $key, int $application_id = 0 ): string {
    if ( $application_id > 0 ) {
        return 'daw_assessment_' . $user_id . '_' . $application_id . '_' . substr( hash( 'sha256', $key ), 0, 16 );
    }
    return 'daw_assessment_' . $user_id . '_' . substr( hash( 'sha256', $key ), 0, 20 );
}

function recruitment_psychotest_consent_key( string $test_key, int $application_id = 0 ): string {
    $user_id = recruitment_get_assessment_user_id();
    $applicant = recruitment_get_current_applicant();
    $session_id = is_array( $applicant )
        ? (string) ( $applicant['session_token'] ?? '' )
        : (string) ( function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '' );
    return 'daw_psychotest_consent_' . hash( 'sha256', $session_id . ':' . $user_id . ':' . $application_id . ':' . $test_key );
}

function recruitment_grant_psychotest_consent( string $test_key, int $application_id = 0 ): bool {
    $user_id = recruitment_get_assessment_user_id();
    if ( $user_id < 1 ) {
        if ( recruitment_is_ui_preview() ) {
            $user_id = 1;
        } else {
            return false;
        }
    }
    $consent_key = recruitment_psychotest_consent_key( $test_key, $application_id );
    $saved = set_transient( $consent_key, true, 10 * MINUTE_IN_SECONDS );
    return $saved || ! empty( get_transient( $consent_key ) );
}

function recruitment_consume_psychotest_consent( string $test_key, int $application_id = 0 ): bool {
    $consent_key = recruitment_psychotest_consent_key( $test_key, $application_id );
    if ( get_transient( $consent_key ) ) {
        delete_transient( $consent_key );
        return true;
    }
    return ( new Recruitment_Psychotest_Proctoring() )->has_current_consent( $application_id > 0 ? $application_id : null );
}

/**
 * Get the configured online test closing timestamp.
 *
 * @param array<string, mixed> $settings
 */
function recruitment_psychotest_closing_timestamp( array $settings ): ?int {
    $date = (string) ( $settings['closing_date'] ?? '' );
    $time = (string) ( $settings['closing_time'] ?? '' );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
        return null;
    }

    $closing_at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
    if ( ! $closing_at || $closing_at->format( 'Y-m-d H:i' ) !== $date . ' ' . $time ) {
        return null;
    }

    return $closing_at->getTimestamp();
}

/**
 * Get when an online psychotest opens in the site timezone.
 *
 * @param array<string, mixed> $settings
 */
function recruitment_psychotest_start_timestamp( array $settings ): ?int {
    $date = (string) ( $settings['test_date'] ?? '' );
    $time = (string) ( $settings['start_time'] ?? '' );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
        return null;
    }

    $start_at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
    if ( ! $start_at || $start_at->format( 'Y-m-d H:i' ) !== $date . ' ' . $time ) {
        return null;
    }

    return $start_at->getTimestamp();
}

/**
 * Get the date and daily time bounds for editing an attendance timestamp.
 *
 * @param array<string, mixed> $settings
 * @return array{start_date: string, end_date: string, start_time: string, end_time: string}|null
 */
function recruitment_psychotest_attendance_window( array $settings ): ?array {
    $start_date = (string) ( $settings['test_date'] ?? '' );
    $end_date = '' !== (string) ( $settings['closing_date'] ?? '' )
        ? (string) $settings['closing_date']
        : $start_date;
    $start_time = (string) ( $settings['start_time'] ?? '' );
    $end_time = (string) ( $settings['end_time'] ?? '' );
    $date_pattern = '/^\d{4}-\d{2}-\d{2}$/';
    $time_pattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

    if (
        ! preg_match( $date_pattern, $start_date )
        || ! preg_match( $date_pattern, $end_date )
    ) {
        return null;
    }

    if ( ! preg_match( $time_pattern, $start_time ) ) {
        $start_time = '00:00';
    }
    if ( ! preg_match( $time_pattern, $end_time ) ) {
        $end_time = '23:59';
    }

    $start_day = DateTimeImmutable::createFromFormat( '!Y-m-d', $start_date, wp_timezone() );
    $end_day = DateTimeImmutable::createFromFormat( '!Y-m-d', $end_date, wp_timezone() );
    if (
        ! $start_day
        || ! $end_day
        || $start_day->format( 'Y-m-d' ) !== $start_date
        || $end_day->format( 'Y-m-d' ) !== $end_date
        || $end_date < $start_date
    ) {
        return null;
    }

    return [
        'start_date' => $start_date,
        'end_date' => $end_date,
        'start_time' => $start_time,
        'end_time' => $end_time,
    ];
}

function recruitment_is_psychotest_attendance_time_in_window( array $settings, DateTimeImmutable $datetime ): bool {
    $window = recruitment_psychotest_attendance_window( $settings );
    if ( null === $window ) {
        return false;
    }

    $date = $datetime->format( 'Y-m-d' );

    // Gausah pake limitasi untuk yang dijamnya aja (validasi hanya rentang tanggal)
    return $date >= $window['start_date']
        && $date <= $window['end_date'];
}

/**
 * Close an expired online test immediately when settings or applicant pages load.
 *
 * @param array<string, mixed> $settings
 * @return array<string, mixed>
 */
function recruitment_sync_psychotest_closing( array $settings ): array {
    if ( 'online' === ( $settings['mode'] ?? '' ) && 'active' === ( $settings['status'] ?? '' ) ) {
        $closing_at = recruitment_psychotest_closing_timestamp( $settings );
        if ( null !== $closing_at && $closing_at <= time() ) {
            $settings['status'] = 'inactive';
            update_option( 'recruitment_psychotest_settings', $settings );
        }
    }

    return $settings;
}

/**
 * Schedule the automatic closure of an online psychotest.
 *
 * @param array<string, mixed> $settings
 */
function recruitment_schedule_psychotest_closing( array $settings ): void {
    wp_clear_scheduled_hook( 'recruitment_close_psychotest' );
    if ( 'online' !== ( $settings['mode'] ?? '' ) || 'active' !== ( $settings['status'] ?? '' ) ) {
        return;
    }

    $closing_at = recruitment_psychotest_closing_timestamp( $settings );
    if ( null !== $closing_at && $closing_at > time() ) {
        wp_schedule_single_event( $closing_at, 'recruitment_close_psychotest' );
    } elseif ( null !== $closing_at ) {
        recruitment_sync_psychotest_closing( $settings );
    }
}

function recruitment_ensure_psychotest_closing(): void {
    $settings = (array) get_option( 'recruitment_psychotest_settings', [] );
    $settings = recruitment_sync_psychotest_closing( $settings );
    $closing_at = recruitment_psychotest_closing_timestamp( $settings );
    if ( 'online' === ( $settings['mode'] ?? '' ) && 'active' === ( $settings['status'] ?? '' ) && null !== $closing_at && $closing_at > time() ) {
        if ( (int) wp_next_scheduled( 'recruitment_close_psychotest' ) !== $closing_at ) {
            recruitment_schedule_psychotest_closing( $settings );
        }
    } elseif ( wp_next_scheduled( 'recruitment_close_psychotest' ) ) {
        wp_clear_scheduled_hook( 'recruitment_close_psychotest' );
    }
}

function recruitment_close_psychotest_if_due(): void {
    $settings = (array) get_option( 'recruitment_psychotest_settings', [] );
    $settings = recruitment_sync_psychotest_closing( $settings );
    if ( 'active' === ( $settings['status'] ?? '' ) ) {
        recruitment_schedule_psychotest_closing( $settings );
    }
}

function recruitment_is_psychotest_test_enabled( string $test_key ): bool {
    $test_groups = [
        'iq'          => 'iq',
        'pauli'       => 'pauli',
        'personality' => 'personality',
        'disc'        => 'disc',
        'papi'        => 'papi',
    ];
    if ( ! isset( $test_groups[ $test_key ] ) ) {
        return false;
    }

    $settings = recruitment_sync_psychotest_closing( (array) get_option( 'recruitment_psychotest_settings', [] ) );
    if (
        'active' !== ( $settings['status'] ?? '' )
        || 'online' !== ( $settings['mode'] ?? '' )
        || null === ( $start_at = recruitment_psychotest_start_timestamp( $settings ) )
        || $start_at > time()
        || null === ( $closing_at = recruitment_psychotest_closing_timestamp( $settings ) )
        || $closing_at <= time()
    ) {
        return false;
    }

    $selected_tests = is_array( $settings['online_tests'] ?? null )
        ? array_map( static fn ( $test ): string => sanitize_key( (string) $test ), array_filter( $settings['online_tests'], 'is_scalar' ) )
        : [ 'iq', 'pauli', 'personality', 'disc', 'papi' ];

    $group = $test_groups[ $test_key ];
    $is_in_global = in_array( $group, $selected_tests, true )
        || ( in_array( $test_key, [ 'disc', 'papi' ], true ) && in_array( 'personality', $selected_tests, true ) );

    if ( ! $is_in_global ) {
        return false;
    }

    $individual_settings = (array) get_option( 'recruitment_psychotest_tests', [] );
    if ( isset( $individual_settings[ $test_key ]['active'] ) && empty( $individual_settings[ $test_key ]['active'] ) ) {
        return false;
    }

    return true;
}

function recruitment_clear_applicant_session_cookie(): void {
    if ( isset( $_COOKIE['daw_applicant_session'] ) && is_string( $_COOKIE['daw_applicant_session'] ) && preg_match( '/^[a-f0-9]{64}$/', $_COOKIE['daw_applicant_session'] ) ) {
        delete_transient( 'daw_applicant_session_' . hash( 'sha256', $_COOKIE['daw_applicant_session'] ) );
    }
    setcookie(
        'daw_applicant_session',
        '',
        [
            'expires' => time() - HOUR_IN_SECONDS,
            'path' => COOKIEPATH ?: '/',
            'domain' => COOKIE_DOMAIN,
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]
    );
    unset( $_COOKIE['daw_applicant_session'] );
}

/**
 * Return the public vacancy list used by careers, detail, and application pages.
 *
 * @return array<int, array<string, mixed>>
 */
function recruitment_get_public_jobs(): array {
    return recruitment_get_public_jobs_result()['jobs'];
}

/**
 * @return array{success: bool, jobs: array<int, array<string, mixed>>}
 */
function recruitment_get_public_jobs_result(): array {
    $wordpress_jobs = [];
    foreach (
        get_posts(
            [
                'post_type' => 'daw_vacancy',
                'post_status' => 'publish',
                'numberposts' => -1,
                'orderby' => 'date',
                'order' => 'DESC',
            ]
        ) as $vacancy_post
    ) {
        $headcount = filter_var( get_post_meta( $vacancy_post->ID, '_daw_headcount', true ), FILTER_VALIDATE_INT );
        $requested_headcount = recruitment_get_vacancy_requested_headcount( (int) $vacancy_post->ID );
        if (
            ! is_int( $headcount )
            || 1 > $headcount
            || ( is_int( $requested_headcount ) && $requested_headcount !== $headcount )
            || ! recruitment_has_approved_vacancy_request( (int) $vacancy_post->ID )
        ) {
            continue;
        }
        $status = (string) get_post_meta( $vacancy_post->ID, '_daw_vacancy_status', true );
        if ( '' !== $status && 'published' !== $status ) {
            continue;
        }
        if ( '1' === (string) get_post_meta( $vacancy_post->ID, '_daw_vacancy_filled', true ) ) {
            continue;
        }
        $deadline = (string) get_post_meta( $vacancy_post->ID, '_daw_deadline', true );
        if ( ! recruitment_is_valid_vacancy_deadline( $deadline ) ) {
            continue;
        }
        $wordpress_jobs[] = recruitment_map_vacancy( $vacancy_post );
    }

    return [ 'success' => true, 'jobs' => $wordpress_jobs ];
}

function recruitment_has_approved_vacancy_request( int $post_id ): bool {
    $request = recruitment_get_approved_vacancy_request( $post_id );
    return is_array( $request ) && is_int( $request['headcount'] ) && 1 <= $request['headcount'];
}

function recruitment_get_pending_department_request_count(): int {
    if ( ! function_exists( 'get_users' ) ) {
        return 0;
    }

    $pending_count = 0;
    foreach ( get_users( [ 'meta_key' => 'daw_department_job_requests', 'meta_compare' => 'EXISTS', 'fields' => 'all' ] ) as $department_user ) {
        $requests = get_user_meta( $department_user->ID, 'daw_department_job_requests', true );
        if ( ! is_array( $requests ) ) {
            continue;
        }

        foreach ( $requests as $request ) {
            if ( is_array( $request ) && in_array( $request['status'] ?? '', [ 'Review HR', 'Menunggu Review HR' ], true ) ) {
                ++$pending_count;
            }
        }
    }

    return $pending_count;
}

/**
 * @return array{headcount: int|null, fields: array<string, mixed>, owner_id: int, request_code: string, status: string}|null
 */
function recruitment_get_approved_vacancy_request( int $post_id ): ?array {
    if ( $post_id < 1 || ! function_exists( 'get_users' ) ) {
        return null;
    }

    $request_code = sanitize_text_field( (string) get_post_meta( $post_id, '_daw_fptk_code', true ) );
    if ( '' === $request_code ) {
        return null;
    }

    static $approved_requests = null;
    if ( null === $approved_requests ) {
        $approved_requests = [];
        foreach ( get_users( [ 'meta_key' => 'daw_department_job_requests', 'meta_compare' => 'EXISTS', 'fields' => 'all' ] ) as $department_user ) {
            $requests = get_user_meta( $department_user->ID, 'daw_department_job_requests', true );
            if ( ! is_array( $requests ) ) {
                continue;
            }

            foreach ( $requests as $code => $request ) {
                if (
                    ! is_array( $request )
                    || ! in_array( $request['status'] ?? '', [ 'Disetujui', 'Lowongan Dibuka', 'Ready for Recruitment' ], true )
                    || absint( $request['vacancy_id'] ?? 0 ) < 1
                ) {
                    continue;
                }

                $fields = is_array( $request['fields'] ?? null ) ? $request['fields'] : [];
                $headcount = filter_var( $fields['headcount'] ?? null, FILTER_VALIDATE_INT );
                $key = absint( $request['vacancy_id'] ) . ':' . (string) $code;
                $approved_requests[ $key ] = [
                    'headcount' => is_int( $headcount ) && 1 <= $headcount ? $headcount : null,
                    'fields' => $fields,
                    'owner_id' => (int) $department_user->ID,
                    'request_code' => (string) $code,
                    'status' => (string) ( $request['status'] ?? '' ),
                ];
            }
        }
    }

    return $approved_requests[ $post_id . ':' . $request_code ] ?? null;
}

function recruitment_get_vacancy_requested_headcount( int $post_id ): ?int {
    $request = recruitment_get_approved_vacancy_request( $post_id );
    return is_array( $request ) ? $request['headcount'] : null;
}

function recruitment_get_vacancy_effective_status( int $post_id ): string {
    if ( $post_id < 1 ) {
        return 'archived';
    }

    $vacancy = get_post( $post_id );
    if ( ! $vacancy || 'daw_vacancy' !== $vacancy->post_type || 'trash' === $vacancy->post_status ) {
        return 'archived';
    }

    $status = (string) get_post_meta( $post_id, '_daw_vacancy_status', true );
    if ( ! in_array( $status, [ 'published', 'draft', 'closed', 'filled', 'archived' ], true ) ) {
        $status = 'publish' === $vacancy->post_status
            ? 'published'
            : ( 'private' === $vacancy->post_status ? 'archived' : 'draft' );
    }

    $deadline = (string) get_post_meta( $post_id, '_daw_deadline', true );
    if ( 'published' === $status && ! recruitment_is_valid_vacancy_deadline( $deadline ) ) {
        $status = 'closed';
    }

    $stored_headcount = filter_var( get_post_meta( $post_id, '_daw_headcount', true ), FILTER_VALIDATE_INT );
    $requested_headcount = recruitment_get_vacancy_requested_headcount( $post_id );
    $has_consistent_headcount = recruitment_has_approved_vacancy_request( $post_id )
        && is_int( $stored_headcount )
        && 1 <= $stored_headcount
        && ( ! is_int( $requested_headcount ) || $requested_headcount === $stored_headcount );
    if ( ! $has_consistent_headcount && in_array( $status, [ 'published', 'closed' ], true ) ) {
        $status = 'archived';
    }

    if ( 'archived' !== $status && '1' === (string) get_post_meta( $post_id, '_daw_vacancy_filled', true ) ) {
        $status = 'filled';
    }

    return $status;
}

function recruitment_is_valid_vacancy_deadline( string $deadline ): bool {
    if ( '' === $deadline ) {
        return false;
    }

    $valid_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $deadline );
    $date_errors = DateTimeImmutable::getLastErrors();

    return $valid_date
        && ( false === $date_errors || ( 0 === $date_errors['warning_count'] && 0 === $date_errors['error_count'] ) )
        && $valid_date->format( 'Y-m-d' ) === $deadline
        && $deadline >= current_time( 'Y-m-d' );
}

/**
 * Use a saved publication deadline when present, otherwise seed it from the FPTK target date.
 *
 * @param array<string, mixed> $request_fields
 */
function recruitment_get_vacancy_deadline_seed( array $request_fields, string $saved_deadline = '' ): string {
    $deadline = '' !== trim( $saved_deadline )
        ? trim( $saved_deadline )
        : trim( (string) ( $request_fields['target_date'] ?? '' ) );
    if ( '' === $deadline ) {
        return '';
    }

    $valid_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $deadline );
    $date_errors = DateTimeImmutable::getLastErrors();

    return $valid_date
        && ( false === $date_errors || ( 0 === $date_errors['warning_count'] && 0 === $date_errors['error_count'] ) )
        && $valid_date->format( 'Y-m-d' ) === $deadline
            ? $deadline
            : '';
}

function recruitment_get_non_archived_vacancy_count(): int {
    static $vacancy_count = null;
    if ( null !== $vacancy_count ) {
        return $vacancy_count;
    }

    $vacancy_count = 0;
    foreach (
        get_posts(
            [
                'post_type' => 'daw_vacancy',
                'post_status' => [ 'publish', 'draft', 'private' ],
                'numberposts' => -1,
                'orderby' => 'date',
                'order' => 'DESC',
            ]
        ) as $vacancy
    ) {
        if ( 'archived' !== recruitment_get_vacancy_effective_status( (int) $vacancy->ID ) ) {
                ++$vacancy_count;
        }
    }

        return $vacancy_count;
}

/**
 * @return array<string, mixed>|null
 */
function recruitment_get_public_job( int $job_id ): ?array {
    foreach ( recruitment_get_public_jobs() as $job ) {
        if ( (int) $job['id'] === $job_id ) {
            return $job;
        }
    }

    return null;
}

/**
 * @param WP_Post|object $vacancy
 * @return array<string, mixed>
 */
function recruitment_map_vacancy( $vacancy ): array {
    $deadline = (string) get_post_meta( $vacancy->ID, '_daw_deadline', true );
    $responsibilities = (string) get_post_meta( $vacancy->ID, '_daw_responsibilities', true );
    $requirements_text = (string) get_post_meta( $vacancy->ID, '_daw_requirements', true );
    $description = wpautop( wp_kses_post( $vacancy->post_content ) );
    if ( '' !== trim( $responsibilities ) ) {
        $description .= '<h2>Tanggung Jawab</h2>' . wpautop( esc_html( $responsibilities ) );
    }
    $requirements = array_values(
        array_filter(
            array_map( 'trim', preg_split( '/\r\n|\r|\n/', $requirements_text ) ?: [] ),
            static fn ( string $requirement ): bool => '' !== $requirement
        )
    );
    return [
        'id' => (string) ( Recruitment_Database::WORDPRESS_VACANCY_ID_OFFSET + (int) $vacancy->ID ),
        'title' => get_the_title( $vacancy ),
        'location' => (string) get_post_meta( $vacancy->ID, '_daw_location', true ),
        'dealer' => (string) get_post_meta( $vacancy->ID, '_daw_dealer', true ),
        'region' => (string) get_post_meta( $vacancy->ID, '_daw_region', true ),
        'type' => (string) get_post_meta( $vacancy->ID, '_daw_type', true ),
        'description' => $description,
        'deadline' => $deadline ?: 'Belum ditentukan',
        'postedDate' => get_the_date( 'j F Y', $vacancy ),
        'requirements' => $requirements,
    ];
}

/**
 * Get the URL to a specific admin page.
 *
 * @param string $slug E.g. 'dashboard', 'vacancies', 'applicants'.
 */
function recruitment_get_admin_url( string $slug = 'dashboard' ): string {
    $slug = sanitize_key( $slug );

    if ( 'vacancies' === $slug ) {
        return add_query_arg( 'page', 'recruitment-vacancies', admin_url( 'admin.php' ) );
    }

    $pages = [
        'dashboard'           => 'recruitment-dashboard',
        'applicants'          => 'recruitment-applicants',
        'applications'        => 'recruitment-applications',
        'user-interview'      => 'recruitment-user-interview',
        'hr-interview'        => 'recruitment-hr-interview',
        'final-decision'      => 'recruitment-final-decision',
        'interview-schedule'  => 'recruitment-interview-schedule',
        'interview-schedule-user' => 'recruitment-interview-schedule-user',
        'user-management'     => 'recruitment-user-management',
        'hr-profile'          => 'recruitment-hr-profile',
        'psychotest-settings' => 'recruitment-psychotest-settings',
        'psychotest-results'  => 'recruitment-psychotest-results',
        'question-bank'       => 'recruitment-question-bank',
        'settings'            => 'recruitment-settings',
    ];

    if ( 'user-department' === $slug ) {
        $slug = 'daw-user-department';
    }

    return add_query_arg( 'page', $pages[ $slug ] ?? $slug, admin_url( 'admin.php' ) );
}

/**
 * Retrieve the current active HR administrator's verified profile (name, email, role).
 *
 * @return array{name: string, email: string, role: string, avatar: string}
 */
function recruitment_get_current_hr_identity(): array {
    $current_user = wp_get_current_user();
    if ( ! $current_user instanceof WP_User || ! $current_user->exists() ) {
        return [
            'name'   => 'Admin HR',
            'email'  => '',
            'role'   => 'Administrator HR',
            'avatar' => 'HR',
        ];
    }

    $oracle_account_id = (string) get_user_meta( $current_user->ID, 'daw_oracle_account_id', true );
    $name = '';
    $email = '';

    // Priority 1: Query Oracle Database directly for live data
    if ( ctype_digit( $oracle_account_id ) && '0' !== $oracle_account_id ) {
        try {
            $database = new Recruitment_Database();
            $hr_profile = $database->get_hr_profile( $oracle_account_id );
            if ( ! empty( $hr_profile['email'] ) ) {
                $email = (string) $hr_profile['email'];
            }
            if ( ! empty( $hr_profile['username'] ) ) {
                $name = (string) $hr_profile['username'];
            }
        } catch ( Throwable $e ) {
            // Fallback to meta
        }
    }

    // Priority 2: Fallback to user meta
    if ( '' === $email ) {
        $email = (string) get_user_meta( $current_user->ID, 'daw_oracle_email', true );
    }
    if ( '' === $name ) {
        $name = (string) get_user_meta( $current_user->ID, 'daw_oracle_username', true );
    }

    // Priority 3: Fallback to WordPress user fields (exclude internal bridge email)
    if ( '' === $email ) {
        $user_email = (string) $current_user->user_email;
        if ( false === strpos( $user_email, '@oracle-bridge.invalid' ) ) {
            $email = $user_email;
        }
    }
    if ( '' === $name ) {
        $name = $current_user->display_name ?: $current_user->user_login;
    }

    // If name is an email address and differs from the active email, sync name to active email
    if ( is_email( $name ) && '' !== $email && strtolower( $name ) !== strtolower( $email ) ) {
        $name = $email;
    }

    // If name is an email address and email is empty, use name as email
    if ( '' === $email && is_email( $name ) ) {
        $email = $name;
    }

    // If name is empty, use email or 'Admin HR'
    if ( '' === $name ) {
        $name = '' !== $email ? $email : 'Admin HR';
    }

    // Generate avatar initials
    $avatar = 'HR';
    if ( '' !== $name ) {
        $clean_name = trim( explode( '@', $name )[0] );
        $parts = preg_split( '/[\s._-]+/', $clean_name );
        if ( ! empty( $parts[0] ) ) {
            $first = strtoupper( mb_substr( $parts[0], 0, 1 ) );
            $second = ! empty( $parts[1] ) ? strtoupper( mb_substr( $parts[1], 0, 1 ) ) : ( mb_strlen( $parts[0] ) > 1 ? strtoupper( mb_substr( $parts[0], 1, 1 ) ) : '' );
            if ( ctype_alnum( $first ) ) {
                $avatar = $first . $second;
            }
        }
    }

    return [
        'name'   => $name,
        'email'  => $email,
        'role'   => 'Administrator HR',
        'avatar' => $avatar ?: 'HR',
    ];
}

/**
 * Return default email templates for recruitment notifications.
 *
 * @return array<string, array{id: string, title: string, category: string, stage: string, subject: string, body: string, is_default: bool}>
 */
function recruitment_get_default_email_templates(): array {
    return [
        'konfirmasi_lamaran' => [
            'id'         => 'konfirmasi_lamaran',
            'title'      => 'Konfirmasi Lamaran',
            'category'   => 'lamaran',
            'stage'      => 'ADMINISTRASI',
            'subject'    => 'Konfirmasi Penerimaan Lamaran - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nTerima kasih telah melamar posisi {{posisi}} di PT Daya Adicipta Wisesa ({{dealer}}). Lamaran Anda telah kami terima dan saat ini sedang dalam proses peninjauan oleh tim rekrutmen kami.\n\nSilakan masuk ke fitur Tracking Lamaran untuk melihat perkembangan proses seleksi Anda.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'lolos_administrasi' => [
            'id'         => 'lolos_administrasi',
            'title'      => 'Lolos Seleksi Administrasi',
            'category'   => 'administrasi',
            'stage'      => 'PSIKOTES',
            'subject'    => 'Selamat! Anda Lolos Seleksi Administrasi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nSelamat! Berdasarkan hasil seleksi berkas administrasi untuk posisi {{posisi}} di {{dealer}}, Anda dinyatakan LOLOS ke tahapan seleksi berikutnya (Psikotes).\n\nInformasi mengenai jadwal dan petunjuk tahapan selanjutnya akan kami sampaikan melalui portal karir rekrutmen DAW.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'tidak_lolos_administrasi' => [
            'id'         => 'tidak_lolos_administrasi',
            'title'      => 'Tidak Lolos Seleksi Administrasi',
            'category'   => 'administrasi hasil',
            'stage'      => 'ADMINISTRASI',
            'subject'    => 'Informasi Hasil Seleksi Administrasi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nTerima kasih atas partisipasi dan minat Anda melamar posisi {{posisi}} di PT Daya Adicipta Wisesa ({{dealer}}).\n\nSetelah melakukan peninjauan menyeluruh terhadap kualifikasi, saat ini kami belum dapat melanjutkan proses lamaran Anda ke tahapan berikutnya. Data profil Anda akan tetap tersimpan dalam database kami untuk kesempatan mendatang.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'undangan_psikotes' => [
            'id'         => 'undangan_psikotes',
            'title'      => 'Undangan Psikotes',
            'category'   => 'psikotes',
            'stage'      => 'PSIKOTES',
            'subject'    => 'Undangan Tes Psikologi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nAnda diundang untuk mengikuti tahapan Tes Psikologi untuk posisi {{posisi}} di PT Daya Adicipta Wisesa ({{dealer}}).\n\nSilakan masuk ke portal karir rekrutmen untuk mengonfirmasi kehadiran dan memilih sesi waktu yang tersedia.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'lolos_psikotes' => [
            'id'         => 'lolos_psikotes',
            'title'      => 'Lolos Tes Psikologi',
            'category'   => 'psikotes',
            'stage'      => 'INTERVIEW_HR',
            'subject'    => 'Selamat! Anda Lolos Tes Psikologi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nSelamat! Anda telah menyelesaikan Tes Psikologi untuk posisi {{posisi}} di {{dealer}} dan dinyatakan LOLOS ke tahapan berikutnya yaitu Wawancara HR.\n\nJadwal dan detail wawancara akan kami perbarui pada portal karir Anda.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'tidak_lolos_psikotes' => [
            'id'         => 'tidak_lolos_psikotes',
            'title'      => 'Tidak Lolos Tes Psikologi',
            'category'   => 'psikotes hasil',
            'stage'      => 'PSIKOTES',
            'subject'    => 'Informasi Hasil Tes Psikologi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nTerima kasih atas partisipasi dan waktu yang Anda luangkan dalam mengikuti tahapan Tes Psikologi untuk posisi {{posisi}} di PT Daya Adicipta Wisesa.\n\nBerdasarkan hasil evaluasi, saat ini kami belum dapat memproses lamaran Anda ke tahapan berikutnya. Kami sangat mengapresiasi minat dan kompetensi yang telah Anda tunjukkan.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'pengingat_psikotes' => [
            'id'         => 'pengingat_psikotes',
            'title'      => 'Pengingat Psikotes',
            'category'   => 'reminder psikotes',
            'stage'      => 'PSIKOTES',
            'subject'    => 'Pengingat: Tes Psikologi Besok - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nIni adalah pengingat bahwa jadwal Tes Psikologi Anda untuk posisi {{posisi}} akan dilaksanakan besok sesuai konfirmasi Anda.\n\nPastikan Anda mempersiapkan perangkat dan hadir tepat waktu sesuai konfirmasi yang telah Anda lakukan.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'undangan_wawancara_hr' => [
            'id'         => 'undangan_wawancara_hr',
            'title'      => 'Undangan Wawancara HR',
            'category'   => 'wawancara',
            'stage'      => 'INTERVIEW_HR',
            'subject'    => 'Undangan Wawancara HR - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nKami mengundang Anda untuk mengikuti tahapan Wawancara HR untuk posisi {{posisi}} di PT Daya Adicipta Wisesa ({{dealer}}).\n\nSilakan cek jadwal wawancara Anda di portal karir rekrutmen DAW untuk melihat informasi waktu dan tautan/lokasi wawancara.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'lolos_wawancara_hr' => [
            'id'         => 'lolos_wawancara_hr',
            'title'      => 'Lolos Wawancara HR',
            'category'   => 'wawancara',
            'stage'      => 'INTERVIEW_USER',
            'subject'    => 'Selamat! Anda Lolos Wawancara HR - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nSelamat! Berdasarkan hasil sesi Wawancara HR untuk posisi {{posisi}} di {{dealer}}, Anda dinyatakan LOLOS ke tahapan berikutnya yaitu Wawancara User (Departemen Terkait).\n\nInformasi mengenai jadwal wawancara user akan segera diinformasikan melalui portal rekrutmen DAW.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'tidak_lolos_wawancara_hr' => [
            'id'         => 'tidak_lolos_wawancara_hr',
            'title'      => 'Tidak Lolos Wawancara HR',
            'category'   => 'wawancara hasil',
            'stage'      => 'INTERVIEW_HR',
            'subject'    => 'Informasi Hasil Wawancara HR - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nTerima kasih telah meluangkan waktu untuk hadir dalam sesi Wawancara HR posisi {{posisi}} di PT Daya Adicipta Wisesa.\n\nSetelah mempertimbangkan kesesuaian profil dan kualifikasi saat ini, kami mohon maaf belum dapat melanjutkan proses seleksi Anda ke tahap berikutnya. Kami mendoakan yang terbaik untuk perjalanan karir Anda selanjutnya.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'undangan_wawancara_user' => [
            'id'         => 'undangan_wawancara_user',
            'title'      => 'Undangan Wawancara User',
            'category'   => 'wawancara',
            'stage'      => 'INTERVIEW_USER',
            'subject'    => 'Undangan Wawancara User - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nAnda diundang untuk mengikuti sesi Wawancara User bersama tim User Manager/Departemen untuk posisi {{posisi}} di PT Daya Adicipta Wisesa ({{dealer}}).\n\nDetail teknis dan waktu wawancara dapat Anda lihat melalui menu Tracking Lamaran Anda di portal rekrutmen DAW.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'lolos_wawancara_user' => [
            'id'         => 'lolos_wawancara_user',
            'title'      => 'Lolos Wawancara User',
            'category'   => 'wawancara',
            'stage'      => 'FINAL',
            'subject'    => 'Selamat! Anda Lolos Wawancara User - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nSelamat! Anda telah menyelesaikan Wawancara User untuk posisi {{posisi}} di {{dealer}} dengan hasil baik dan dinyatakan LOLOS ke tahapan Keputusan Akhir.\n\nTim HR kami akan memproses tahap finalisasi dan offering.\n\nSalam,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'pengumuman_diterima' => [
            'id'         => 'pengumuman_diterima',
            'title'      => 'Pengumuman Diterima',
            'category'   => 'hasil',
            'stage'      => 'DITERIMA',
            'subject'    => 'Selamat! Anda Diterima Bergabung di PT Daya Adicipta Wisesa - {{posisi}}',
            'body'       => "Halo {{nama}},\n\nSelamat! Berdasarkan seluruh rangkaian proses seleksi yang telah Anda lalui, dengan bangga kami informasikan bahwa Anda dinyatakan DITERIMA untuk bergabung dengan keluarga besar PT Daya Adicipta Wisesa pada posisi {{posisi}} ({{dealer}}).\n\nDokumen penawaran kerja (Offering Letter) dan informasi kelengkapan berkas orientasi akan dikirimkan lebih lanjut oleh tim HR.\n\nSelamat bergabung dan mari bertumbuh bersama DAW!\n\nSalam hormat,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
        'pengumuman_ditolak' => [
            'id'         => 'pengumuman_ditolak',
            'title'      => 'Informasi Hasil Akhir',
            'category'   => 'hasil',
            'stage'      => 'DITOLAK',
            'subject'    => 'Informasi Hasil Akhir Seleksi - {{posisi}} - PT Daya Adicipta Wisesa',
            'body'       => "Halo {{nama}},\n\nTerima kasih yang sebesar-besarnya atas komitmen, antusiasme, dan waktu yang telah Anda berikan selama mengikuti rangkaian seleksi posisi {{posisi}} di PT Daya Adicipta Wisesa.\n\nSetelah pertimbangan mendalam di antara para kandidat, saat ini kami memutuskan untuk belum dapat menawarkan posisi tersebut kepada Anda. Profil Anda akan tetap menjadi bagian dari database kami untuk peluang mendatang.\n\nSalam sukses,\nTim Rekrutmen DAW",
            'is_default' => true,
        ],
    ];
}

/**
 * Retrieve all email templates (defaults merged with custom/edited templates).
 *
 * @return array<string, array{id: string, title: string, category: string, stage: string, subject: string, body: string, is_default: bool}>
 */
function recruitment_get_email_templates(): array {
    $custom = get_option( 'recruitment_email_templates', null );
    $defaults = recruitment_get_default_email_templates();
    if ( ! is_array( $custom ) ) {
        return $defaults;
    }
    return array_merge( $defaults, $custom );
}

/**
 * Save (create or update) an email template.
 *
 * @param array<string, mixed> $data
 * @return bool
 */
function recruitment_save_email_template( array $data ): bool {
    $id = sanitize_key( (string) ( $data['id'] ?? '' ) );
    if ( '' === $id ) {
        $id = 'tpl_' . time() . '_' . wp_rand( 100, 999 );
    }

    $title    = sanitize_text_field( (string) ( $data['title'] ?? 'Template Baru' ) );
    $category = sanitize_text_field( (string) ( $data['category'] ?? 'lamaran' ) );
    $stage    = strtoupper( sanitize_key( (string) ( $data['stage'] ?? 'ADMINISTRASI' ) ) );
    $subject  = sanitize_text_field( (string) ( $data['subject'] ?? '' ) );
    $body     = sanitize_textarea_field( (string) ( $data['body'] ?? '' ) );

    $current_templates = get_option( 'recruitment_email_templates', [] );
    if ( ! is_array( $current_templates ) ) {
        $current_templates = [];
    }

    $defaults = recruitment_get_default_email_templates();
    $is_default = isset( $defaults[ $id ] );

    $current_templates[ $id ] = [
        'id'         => $id,
        'title'      => $title,
        'category'   => $category,
        'stage'      => $stage,
        'subject'    => $subject,
        'body'       => $body,
        'is_default' => $is_default,
    ];

    return update_option( 'recruitment_email_templates', $current_templates );
}

/**
 * Delete a custom email template. Default templates cannot be deleted.
 *
 * @param string $template_id
 * @return bool
 */
function recruitment_delete_email_template( string $template_id ): bool {
    $id = sanitize_key( $template_id );
    $defaults = recruitment_get_default_email_templates();
    if ( isset( $defaults[ $id ] ) ) {
        // Reset default template by removing override from option
        $custom = get_option( 'recruitment_email_templates', [] );
        if ( is_array( $custom ) && isset( $custom[ $id ] ) ) {
            unset( $custom[ $id ] );
            return update_option( 'recruitment_email_templates', $custom );
        }
        return false;
    }

    $current = get_option( 'recruitment_email_templates', [] );
    if ( is_array( $current ) && isset( $current[ $id ] ) ) {
        unset( $current[ $id ] );
        return update_option( 'recruitment_email_templates', $current );
    }

    return false;
}

/**
 * Replace template placeholder tags with actual candidate/vacancy values.
 *
 * @param string $text
 * @param array<string, string> $vars
 * @return string
 */
function recruitment_replace_template_placeholders( string $text, array $vars ): string {
    $replacements = [
        '{{nama}}'    => $vars['nama'] ?? $vars['name'] ?? 'Pelamar',
        '{{posisi}}'  => $vars['posisi'] ?? $vars['position'] ?? $vars['title'] ?? 'Posisi Terkait',
        '{{dealer}}'  => $vars['dealer'] ?? $vars['location'] ?? 'PT Daya Adicipta Wisesa',
        '{{tahap}}'   => $vars['tahap'] ?? $vars['stage'] ?? '',
        '{{tanggal}}' => $vars['tanggal'] ?? wp_date( 'j F Y' ),
    ];

    return str_replace( array_keys( $replacements ), array_values( $replacements ), $text );
}

/**
 * Build a complete DAW-branded HTML email message.
 *
 * @param string $subject
 * @param string $body
 * @param string $stage_badge
 * @return string
 */
function recruitment_build_status_email_html(
    string $subject,
    string $body,
    string $stage_badge = '',
    string $badge_label = 'Status Lamaran',
    string $footer_note = 'Email ini dikirim otomatis terkait proses seleksi Anda. Mohon tidak membalas email ini secara langsung.'
): string {
    $body_html = nl2br( esc_html( $body ) );
    $badge_html = '';
    if ( '' !== trim( $stage_badge ) ) {
        $badge_html = '<div style="margin-bottom:20px;padding:12px 16px;background:#fef2f2;border-left:4px solid #c8102e;border-radius:6px;">'
            . '<span style="font-size:12px;font-weight:700;color:#c8102e;text-transform:uppercase;letter-spacing:0.5px;">' . esc_html( $badge_label ) . ':</span> '
            . '<strong style="font-size:14px;color:#111827;">' . esc_html( $stage_badge ) . '</strong>'
            . '</div>';
    }
    $tracking_url = home_url( '/career/?recruitment_page=applicant-tracking' );

    return '<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $subject ) . '</title></head>
<body style="margin:0;padding:32px 16px;background:#f3f4f6;color:#111827;font-family:Arial,Helvetica,sans-serif;-webkit-font-smoothing:antialiased;">
    <table role="presentation" style="width:100%;max-width:620px;margin:0 auto;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 4px 6px -1px rgba(0,0,0,0.05);">
        <tr>
            <td style="padding:22px 28px;background:#c8102e;color:#fff;">
                <div style="font-size:18px;font-weight:800;letter-spacing:.04em;display:inline-block;">DAW <span style="color:#fee2e2;font-weight:400;font-size:14px;">| REKRUTMEN</span></div>
            </td>
        </tr>
        <tr>
            <td style="padding:32px 28px 24px;">
                ' . $badge_html . '
                <div style="font-size:14px;line-height:1.7;color:#374151;">
                    ' . $body_html . '
                </div>
                <div style="margin-top:28px;padding-top:20px;border-top:1px solid #f3f4f6;text-align:center;">
                    <a href="' . esc_url( $tracking_url ) . '" style="display:inline-block;background:#c8102e;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:8px;box-shadow:0 2px 4px rgba(200,16,46,0.25);">Masuk ke Tracking Lamaran</a>
                </div>
            </td>
        </tr>
        <tr>
            <td style="padding:18px 28px;background:#f9fafb;border-top:1px solid #e5e7eb;color:#6b7280;font-size:12px;line-height:1.5;">
                <strong>PT Daya Adicipta Wisesa</strong><br>
                Jl. Raya Manado-Bitung KM 9.5, Watutumou II, Kalawat, Minahasa Utara, Sulawesi Utara.<br>
                <span style="color:#9ca3af;font-size:11px;">' . esc_html( $footer_note ) . '</span>
            </td>
        </tr>
    </table>
</body>
</html>';
}

/**
 * @return array{subject: string, body: string, html: string}
 */
function recruitment_build_final_decision_email( string $name, string $position, string $decision, string $subject = '', string $body = '' ): array {
    $name = trim( $name ) ?: 'Pelamar';
    $position = trim( $position ) ?: 'lowongan yang Anda lamar';
    $normalized_decision = strtoupper( trim( $decision ) );
    $decision_label = 'DITERIMA' === $normalized_decision
        ? 'Diterima'
        : ( 'DITOLAK' === $normalized_decision ? 'Tidak Diterima' : trim( $decision ) );
    $subject = trim( $subject ) ?: 'Hasil Akhir Rekrutmen - ' . $position;
    $body = trim( $body ) ?: "Halo {$name},\n\n"
        . "Kami informasikan hasil akhir proses rekrutmen untuk posisi {$position}.\n\n"
        . "Keputusan akhir: {$decision_label}.\n\n"
        . "Terima kasih telah mengikuti proses rekrutmen DAW.\n\n"
        . "Salam,\nTim Rekrutmen DAW";

    return [
        'subject' => $subject,
        'body' => $body,
        'html' => recruitment_build_status_email_html( $subject, $body, $decision_label, 'Keputusan Akhir' ),
    ];
}

/**
 * Render a unified, dismissible pop-up notice card for admin and public pages.
 *
 * @param array<int, array{type?: string, title?: string, message?: string, html?: bool}> $notices
 * @return string
 */
function recruitment_render_notice_popup( array $notices ): string {
    $items = [];
    foreach ( $notices as $notice ) {
        if ( ! is_array( $notice ) ) {
            continue;
        }
        $message = trim( (string) ( $notice['message'] ?? '' ) );
        if ( '' === $message ) {
            continue;
        }
        $type = strtolower( trim( (string) ( $notice['type'] ?? 'info' ) ) );
        if ( ! in_array( $type, [ 'error', 'warning', 'success', 'info' ], true ) ) {
            $type = 'info';
        }
        $items[] = [
            'type'    => $type,
            'title'   => trim( (string) ( $notice['title'] ?? '' ) ),
            'message' => $message,
            'html'    => ! empty( $notice['html'] ),
        ];
    }

    if ( empty( $items ) ) {
        return '';
    }

    $priority = [ 'error' => 4, 'warning' => 3, 'info' => 2, 'success' => 1 ];
    $primary_type = 'info';
    $max_prio = 0;
    foreach ( $items as $item ) {
        $p = $priority[ $item['type'] ] ?? 1;
        if ( $p > $max_prio ) {
            $max_prio = $p;
            $primary_type = $item['type'];
        }
    }

    $type_meta = [
        'error'   => [ 'badge' => 'Terjadi Kesalahan', 'icon' => '!', 'heading' => 'Perhatian — Ada Kesalahan' ],
        'warning' => [ 'badge' => 'Peringatan', 'icon' => '!', 'heading' => 'Peringatan Sistem' ],
        'success' => [ 'badge' => 'Berhasil', 'icon' => '✓', 'heading' => 'Berhasil Diproses' ],
        'info'    => [ 'badge' => 'Informasi', 'icon' => 'i', 'heading' => 'Informasi' ],
    ];
    $meta = $type_meta[ $primary_type ];
    $card_title = '' !== $items[0]['title'] ? $items[0]['title'] : $meta['heading'];

    $list_html = '';
    foreach ( $items as $item ) {
        $item_msg = ! empty( $item['html'] )
            ? wp_kses_post( $item['message'] )
            : esc_html( $item['message'] );
        $item_tag = [
            'error'   => 'Error',
            'warning' => 'Peringatan',
            'success' => 'Sukses',
            'info'    => 'Info',
        ][ $item['type'] ];

        if ( count( $items ) > 1 ) {
            $list_html .= '<li class="daw-notice-popup__item daw-notice-popup__item--' . esc_attr( $item['type'] ) . '">'
                . '<span class="daw-notice-popup__item-tag">' . esc_html( $item_tag ) . '</span>'
                . '<span>' . $item_msg . '</span>'
                . '</li>';
        } else {
            $list_html .= '<p class="daw-notice-popup__single">' . $item_msg . '</p>';
        }
    }
    if ( count( $items ) > 1 ) {
        $list_html = '<ul class="daw-notice-popup__list">' . $list_html . '</ul>';
    }

    $auto_close = '5000';
    $role       = in_array( $primary_type, [ 'error', 'warning' ], true ) ? 'alert' : 'status';
    $aria_live  = 'alert' === $role ? 'assertive' : 'polite';

    $html = '<div class="daw-notice-popup daw-notice-popup--toast daw-notice-popup--' . esc_attr( $primary_type ) . '" data-daw-notice-popup data-auto-close="' . esc_attr( $auto_close ) . '" role="' . esc_attr( $role ) . '" aria-live="' . esc_attr( $aria_live ) . '">';
    $html .= '<div class="daw-notice-popup__card">'
        . '<div class="daw-notice-popup__header">'
        . '<div class="daw-notice-popup__title-wrap">'
        . '<span class="daw-notice-popup__icon" aria-hidden="true">' . esc_html( $meta['icon'] ) . '</span>'
        . '<div>'
        . '<span class="daw-notice-popup__badge">' . esc_html( $meta['badge'] ) . '</span>'
        . '<h3 class="daw-notice-popup__title">' . esc_html( $card_title ) . '</h3>'
        . '</div>'
        . '</div>'
        . '<button type="button" class="daw-notice-popup__close-x" data-daw-notice-close aria-label="Tutup notifikasi">&times;</button>'
        . '</div>'
        . '<div class="daw-notice-popup__body">' . $list_html . '</div>'
        . '<div class="daw-notice-popup__footer">'
        . '<button type="button" class="daw-notice-popup__close-btn" data-daw-notice-close>Tutup</button>'
        . '</div>'
        . '</div>'
        . '</div>';

    $html .= '<script>(function(){if(window.__dawNoticePopupInit)return;window.__dawNoticePopupInit=true;var stack=null;function animateShift(previous){previous.forEach(function(item){if(!item.el.parentNode)return;var rect=item.el.getBoundingClientRect();item.dx=item.rect.left-rect.left;item.dy=item.rect.top-rect.top;if(item.dx||item.dy){item.el.style.transition="none";item.el.style.transform="translate("+item.dx+"px,"+item.dy+"px)";}});if(!previous.length)return;document.body.offsetHeight;window.requestAnimationFrame(function(){previous.forEach(function(item){if(item.dx||item.dy){item.el.style.transition="";item.el.style.transform="";}});});}function closePopup(el){if(!el||!el.parentNode||el.hasAttribute("data-daw-popup-closing"))return;el.setAttribute("data-daw-popup-closing","");window.clearTimeout(el.__dawNoticeTimer);el.classList.add("is-closing");window.setTimeout(function(){if(!el.parentNode)return;var parent=el.parentNode;var previous=Array.prototype.map.call(parent.children,function(item){return item===el?null:{el:item,rect:item.getBoundingClientRect()};}).filter(Boolean);parent.removeChild(el);animateShift(previous);},180);}function processPopups(){if(!document.body)return;if(!stack){stack=document.createElement("div");stack.className="daw-notice-popup-stack";stack.setAttribute("data-daw-notice-stack","");document.body.appendChild(stack);}var popups=document.querySelectorAll("[data-daw-notice-popup]:not([data-daw-popup-ready])");if(!popups.length)return;var previous=Array.prototype.map.call(stack.children,function(el){return {el:el,rect:el.getBoundingClientRect()};});Array.prototype.forEach.call(popups,function(pop){pop.setAttribute("data-daw-popup-ready","");pop.classList.add("is-entering");stack.appendChild(pop);window.setTimeout(function(){pop.classList.remove("is-entering");},260);var ms=parseInt(pop.getAttribute("data-auto-close")||"0",10);if(ms>0)pop.__dawNoticeTimer=window.setTimeout(function(){closePopup(pop);},ms);});animateShift(previous);}function initialize(){processPopups();var observer=new MutationObserver(processPopups);observer.observe(document.body,{childList:true,subtree:true});}document.addEventListener("click",function(e){var target=e.target&&e.target.closest?e.target.closest("[data-daw-notice-close]"):null;if(target)closePopup(target.closest("[data-daw-notice-popup]"));});document.addEventListener("keydown",function(e){if("Escape"===e.key)document.querySelectorAll("[data-daw-notice-popup]").forEach(closePopup);});if("loading"===document.readyState)document.addEventListener("DOMContentLoaded",initialize,{once:true});else initialize();})();</script>';

    return $html;
}
