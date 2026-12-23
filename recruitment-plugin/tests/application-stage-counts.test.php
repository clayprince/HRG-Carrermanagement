<?php

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$counts = recruitment_get_active_application_stage_counts(
    [
        [ 'status' => 'SUBMITTED', 'final_status' => '', 'stage' => '', 'count' => 2 ],
        [ 'status' => 'IN_PROGRESS', 'final_status' => '', 'stage' => 'PSIKOTES', 'count' => 3 ],
        [ 'status' => 'INTERVIEW_HR', 'final_status' => '', 'stage' => 'WAWANCARA-HR', 'count' => 1 ],
        [ 'status' => 'INTERVIEW_USER', 'final_status' => '', 'stage' => 'INTERVIEW_USER', 'count' => 4 ],
        [ 'status' => 'FINAL', 'final_status' => '', 'stage' => 'FINAL', 'count' => 5 ],
        [ 'status' => 'ACCEPTED', 'final_status' => 'ACCEPTED', 'stage' => 'FINAL', 'count' => 6 ],
        [ 'status' => 'REJECTED', 'final_status' => 'REJECTED', 'stage' => 'FINAL', 'count' => 7 ],
        [ 'status' => 'UNKNOWN', 'final_status' => '', 'stage' => 'UNKNOWN', 'count' => 8 ],
    ]
);

$expected = [
    'administration' => 2,
    'psychological_test' => 3,
    'hr_interview' => 1,
    'user_interview' => 4,
    'final' => 5,
];
if ( $expected !== $counts ) {
    throw new RuntimeException( 'Active application counts must be grouped by current stage and exclude completed final decisions.' );
}

echo "Application stage counts checks passed.\n";
