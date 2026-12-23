<?php

require_once dirname( __DIR__ ) . '/database/class-database.php';

$all_good = array_fill_keys( array_keys( Recruitment_Database::INTERVIEW_ASPECTS ), 'Baik' );
$good_result = Recruitment_Database::normalize_interview_aspect_ratings( $all_good );
if ( ! is_array( $good_result ) || 'Baik' !== $good_result['rating'] || 100 !== $good_result['total_score'] ) {
    throw new RuntimeException( 'All-good structured ratings must normalize to Baik and 100.' );
}

$all_fair = array_fill_keys( array_keys( Recruitment_Database::INTERVIEW_ASPECTS ), 'Cukup' );
$fair_result = Recruitment_Database::normalize_interview_aspect_ratings( $all_fair );
if ( ! is_array( $fair_result ) || 'Cukup' !== $fair_result['rating'] || 50 !== $fair_result['total_score'] ) {
    throw new RuntimeException( 'All-cukup structured ratings must normalize to Cukup and 50.' );
}

$incomplete = $all_good;
unset( $incomplete['leadership'] );
if ( null !== Recruitment_Database::normalize_interview_aspect_ratings( $incomplete ) ) {
    throw new RuntimeException( 'Incomplete aspect ratings must be rejected.' );
}
$unexpected = $all_good;
$unexpected['unlisted'] = 'Baik';
if ( null !== Recruitment_Database::normalize_interview_aspect_ratings( $unexpected ) ) {
    throw new RuntimeException( 'Unknown aspect ratings must be rejected.' );
}

$checklist = array_fill_keys(
    array_merge( array_keys( Recruitment_Database::ONLINE_PSYCHOTESTS ), array_keys( Recruitment_Database::OFFLINE_PSYCHOTESTS ) ),
    'not_completed'
);
$checklist['iq'] = 'completed';
$normalized_checklist = Recruitment_Database::normalize_psychotest_checklist( $checklist );
if ( ! is_array( $normalized_checklist ) || 'completed' !== $normalized_checklist['statuses']['iq'] ) {
    throw new RuntimeException( 'A complete psychotest checklist must preserve automatic test statuses.' );
}
unset( $checklist['epps'] );
if ( null !== Recruitment_Database::normalize_psychotest_checklist( $checklist ) ) {
    throw new RuntimeException( 'A checklist missing an offline test key must be rejected.' );
}

if ( 'Selesai Wawancara User' !== Recruitment_Database::USER_INTERVIEW_COMPLETED_STATUS ) {
    throw new RuntimeException( 'User interview completion must remain separate from the final HR decision.' );
}

if (
    'Lanjut ke Tahap Berikutnya' !== Recruitment_Database::get_hr_recommendation_for_result( 'LOLOS' )
    || 'Tidak Dilanjutkan' !== Recruitment_Database::get_hr_recommendation_for_result( 'TIDAK_LOLOS' )
    || null !== Recruitment_Database::get_hr_recommendation_for_result( 'PENDING' )
) {
    throw new RuntimeException( 'HR recommendation must be derived exclusively from the saved HR decision.' );
}

$hr_route = Recruitment_Database::get_user_interview_route_for_actor_role( 'admin_hr' );
$department_route = Recruitment_Database::get_user_interview_route_for_actor_role( 'USER_DEPARTMENT' );
if (
    ! is_array( $hr_route )
    || 'HR' !== $hr_route['mode']
    || 'ADMIN_HR' !== $hr_route['oracle_role']
    || ! is_array( $department_route )
    || 'DEPARTMENT' !== $department_route['mode']
    || 'KEPALA_DEPARTEMEN' !== $department_route['oracle_role']
    || null !== Recruitment_Database::get_user_interview_route_for_actor_role( 'unknown' )
) {
    throw new RuntimeException( 'User interview routing must map only valid HR and User Department actors.' );
}

$database_source = file_get_contents( dirname( __DIR__ ) . '/database/class-database.php' );
$schedule_migration = file_get_contents( dirname( __DIR__ ) . '/database/migrations/018_interview_schedule_slots.sql' );
if (
    ! is_string( $database_source )
    || ! is_string( $schedule_migration )
    || ! preg_match( '/CREATE TABLE HRS_INTERVIEW_SCHEDULE\s*\((.*?)\)\s*\'/is', $schedule_migration, $schedule_table )
) {
    throw new RuntimeException( 'The interview schedule schema contract could not be read.' );
}

preg_match_all(
    '/^\s*([A-Z][A-Z0-9_]*)\s+(?=(?:NUMBER|VARCHAR2|DATE|TIMESTAMP)\b)/mi',
    $schedule_table[1],
    $schedule_columns
);
preg_match_all( '/\bbooking_schedule\.([A-Z][A-Z0-9_]*)/i', $database_source, $schedule_references );
$declared_schedule_columns = array_map( 'strtoupper', $schedule_columns[1] );
$referenced_schedule_columns = array_unique( array_map( 'strtoupper', $schedule_references[1] ) );
if (
    ! $referenced_schedule_columns
    || array_diff( $referenced_schedule_columns, $declared_schedule_columns )
) {
    throw new RuntimeException( 'User interview booking queries must only use columns defined by migration 018.' );
}

echo "Interview evaluation checks passed.\n";
