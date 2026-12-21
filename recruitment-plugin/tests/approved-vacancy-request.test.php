<?php

$GLOBALS['test_department_users'] = [ (object) [ 'ID' => 12 ] ];
$GLOBALS['test_post_meta'] = [
    46 => [ '_daw_fptk_code' => 'FPTK-2026-009' ],
];
$GLOBALS['test_user_meta'] = [
    12 => [
        'daw_department_id' => 4,
        'daw_department_job_requests' => [
            'FPTK-2026-009' => [
                'status' => 'Disetujui',
                'vacancy_id' => 46,
                'fields' => [ 'department_id' => 4, 'headcount' => 1 ],
            ],
        ],
    ],
];

function absint( $value ): int {
    return abs( (int) $value );
}

function sanitize_text_field( $value ): string {
    return trim( (string) $value );
}

function get_post_meta( int $post_id, string $key, bool $single = false ): string {
    return (string) ( $GLOBALS['test_post_meta'][ $post_id ][ $key ] ?? '' );
}

function get_users( array $args = [] ): array {
    return $GLOBALS['test_department_users'];
}

function get_user_meta( int $user_id, string $key, bool $single = true ) {
    return $GLOBALS['test_user_meta'][ $user_id ][ $key ] ?? '';
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$approved_request = recruitment_get_approved_vacancy_request( 46 );
if (
    ! is_array( $approved_request )
    || 12 !== $approved_request['owner_id']
    || 'FPTK-2026-009' !== $approved_request['request_code']
    || 1 !== $approved_request['headcount']
    || 4 !== $approved_request['fields']['department_id']
) {
    throw new RuntimeException( 'An approved User Department FPTK linked to a draft vacancy must remain available for editing.' );
}

if ( null !== recruitment_get_approved_vacancy_request( 47 ) ) {
    throw new RuntimeException( 'A vacancy without a linked approved FPTK must not be accepted for editing.' );
}

echo "Approved vacancy request checks passed.\n";
