<?php

$GLOBALS['test_department_users'] = [
    (object) [ 'ID' => 12 ],
    (object) [ 'ID' => 13 ],
    (object) [ 'ID' => 14 ],
];
$GLOBALS['test_user_meta'] = [
    12 => [
        'daw_department_job_requests' => [
            'FPTK-2026-001' => [ 'status' => 'Review HR' ],
            'FPTK-2026-002' => [ 'status' => 'Disetujui' ],
        ],
    ],
    13 => [
        'daw_department_job_requests' => [
            'FPTK-2026-003' => [ 'status' => 'Menunggu Review HR' ],
        ],
    ],
    14 => [
        'daw_department_job_requests' => [
            'FPTK-2026-004' => [ 'status' => 'Draft' ],
            'FPTK-2026-005' => [ 'status' => 'Perlu Revisi' ],
        ],
    ],
];

function get_users( array $args = [] ): array {
    return $GLOBALS['test_department_users'];
}

function get_user_meta( int $user_id, string $key, bool $single = true ) {
    return $GLOBALS['test_user_meta'][ $user_id ][ $key ] ?? '';
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

if ( 2 !== recruitment_get_pending_department_request_count() ) {
    throw new RuntimeException( 'Only requests awaiting HR review should be counted as pending notifications.' );
}

echo "Pending department request count checks passed.\n";
