<?php
$database = new Recruitment_Database();
$applications = $database->get_applications();
$applications_error = $database->has_error();
$application_interview_link_missing = false === $database->is_application_interview_link_available();
$applicants = $database->get_applicants();
$vacancies = $database->get_vacancies();
$department_accounts = $database->get_department_accounts();
$department_accounts_error = $database->has_error();
$active_department_accounts = array_values(
    array_filter(
        $department_accounts,
        static fn ( array $account ): bool => 'ACTIVE' === strtoupper( trim( (string) ( $account['status'] ?? '' ) ) )
    )
);
if ( function_exists( 'get_posts' ) ) {
    $wp_vacancies = get_posts( [ 'post_type' => 'daw_vacancy', 'post_status' => 'any', 'numberposts' => -1 ] );
    foreach ( $wp_vacancies as $wp_v ) {
        $vacancies[] = [
            'id'       => $wp_v->ID,
            'title'    => get_the_title( $wp_v ),
            'dealer'   => (string) get_post_meta( $wp_v->ID, '_daw_dealer', true ),
            'location' => (string) get_post_meta( $wp_v->ID, '_daw_location', true ),
            'region'   => (string) get_post_meta( $wp_v->ID, '_daw_region', true ),
            'type'     => (string) get_post_meta( $wp_v->ID, '_daw_type', true ),
        ];
    }
}

$search = trim( (string) ( $_GET['search'] ?? '' ) );
$year_filter = sanitize_text_field( (string) ( $_GET['year'] ?? '' ) );
$position_filter = sanitize_text_field( (string) ( $_GET['position'] ?? '' ) );
$dealer_filter = sanitize_text_field( (string) ( $_GET['dealer'] ?? '' ) );
$status_filter = sanitize_text_field( (string) ( $_GET['status'] ?? '' ) );
$selected_candidate_id = absint( $_GET['candidate_id'] ?? 0 );
$selected_application_id = absint( $_GET['application_id'] ?? 0 );

$all_statuses = [
    'all' => 'Semua Status',
    'active' => 'Semua Status Aktif',
    'diterima' => 'Diterima',
    'dalam_proses' => 'Dalam Proses',
    'tidak_diterima' => 'Tidak Diterima',
    'dipertimbangkan_kembali' => 'Dipertimbangkan Kembali',
    'belum_melamar' => 'Belum Melamar',
    'data_lamaran_tidak_tersedia' => 'Status Lamaran Tidak Terverifikasi',
];
$psychotest_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
$configured_psychotest_mode = strtolower( trim( (string) ( $psychotest_settings['mode'] ?? 'offline' ) ) );
if ( ! in_array( $configured_psychotest_mode, [ 'online', 'offline' ], true ) ) {
    $configured_psychotest_mode = 'offline';
}

$normalize_stage = static function ( $raw_status ): string {
    $status_key = strtolower( (string) $raw_status );
    $status_key = str_replace( [ ' ', '-', '/', '_' ], '_', $status_key );
    $status_key = preg_replace( '/_+/', '_', $status_key );

    if ( in_array( $status_key, [ 'accepted', 'diterima', 'lolos', 'final', 'completed' ], true ) ) {
        return 'final';
    }

    if ( in_array( $status_key, [ 'rejected', 'ditolak', 'tidak_diterima', 'tidak_lolos', 'tolak' ], true ) ) {
        return 'final';
    }

    if ( in_array( $status_key, [ 'administrasi', 'administration', 'screening', 'submitted', 'dalam_proses' ], true ) ) {
        return 'administration';
    }

    if ( in_array( $status_key, [ 'psychological_test', 'psych_test', 'psikotes' ], true ) ) {
        return 'psychological_test';
    }

    if ( in_array( $status_key, [ 'interview', 'interview_hr', 'wawancara_hr', 'hr_interview' ], true ) ) {
        return 'hr_interview';
    }

    if ( in_array( $status_key, [ 'interview_user', 'wawancara_user', 'user_interview' ], true ) ) {
        return 'user_interview';
    }

    return 'administration';
};

$normalize_status_bucket = static function ( $raw_status ): string {
    $status_key = strtolower( (string) $raw_status );
    $status_key = str_replace( [ ' ', '-', '/', '_' ], '_', $status_key );
    $status_key = preg_replace( '/_+/', '_', $status_key );

    if ( in_array( $status_key, [ 'accepted', 'diterima', 'lolos', 'final', 'completed' ], true ) ) {
        return 'diterima';
    }

    if ( in_array( $status_key, [ 'rejected', 'ditolak', 'tidak_diterima', 'tidak_lolos', 'tolak' ], true ) ) {
        return 'tidak_diterima';
    }

    if ( in_array( $status_key, [ 'considered_again', 'dipertimbangkan_kembali', 'reconsider', 'reconsideration' ], true ) ) {
        return 'dipertimbangkan_kembali';
    }

    if ( in_array( $status_key, [ 'not_applied', 'belum_melamar' ], true ) ) {
        return 'belum_melamar';
    }

    return 'dalam_proses';
};

$normalize_branch = static function ( $raw_branch ): string {
    $branch = strtolower( trim( (string) $raw_branch ) );
    if ( false !== strpos( $branch, 'bitung' ) ) {
        return 'DAW BITUNG';
    }
    if ( false !== strpos( $branch, 'maumbi' ) || false !== strpos( $branch, 'main dealer' ) ) {
        return 'Main Dealer DAW MAUMBI';
    }
    return '';
};

$applicant_map = [];
foreach ( $applicants as $applicant ) {
    $applicant = array_change_key_case( (array) $applicant, CASE_LOWER );
    $applicant_map[ (string) $applicant['id'] ] = $applicant;
}

$vacancy_map = [];
foreach ( $vacancies as $vacancy ) {
    $vacancy = array_change_key_case( (array) $vacancy, CASE_LOWER );
    $vacancy_map[ (string) $vacancy['id'] ] = $vacancy;
}

$latest_candidates = [];
$applicants_with_applications = [];
$psychotest_profile_details_cache = [];
foreach ( $applications as $application ) {
    $application = array_change_key_case( (array) $application, CASE_LOWER );
    $applicant_id = (int) ( $application['applicant_id'] ?? 0 );
    if ( $applicant_id > 0 ) {
        $applicants_with_applications[ (string) $applicant_id ] = true;
    }
    $candidate = $applicant_map[ (string) $applicant_id ] ?? [];
    $vacancy = $vacancy_map[ (string) ( $application['vacancy_id'] ?? 0 ) ] ?? [];

    if ( empty( $candidate ) && empty( $application['title'] ) ) {
        continue;
    }

    $created_at = (string) ( $application['created_at'] ?? $candidate['created_at'] ?? '' );
    $year = (string) date_i18n( 'Y', strtotime( $created_at ) );
    $position = (string) ( $application['title'] ?? $vacancy['title'] ?? $vacancy['job_title'] ?? $candidate['position'] ?? 'Posisi belum ditentukan' );
    $dealer_source = '';
    $dealer = '';
    $location_fallback = '';
    foreach ( [ $vacancy['dealer'] ?? '', $vacancy['location'] ?? '', $application['location'] ?? '', $candidate['dealer'] ?? '' ] as $branch_value ) {
        if ( ! is_scalar( $branch_value ) || '' === trim( (string) $branch_value ) ) {
            continue;
        }
        $branch_value = trim( (string) $branch_value );
        if ( '' === $dealer_source ) {
            $dealer_source = $branch_value;
        }
        $normalized_branch = $normalize_branch( $branch_value );
        if ( '' !== $normalized_branch ) {
            $dealer = $normalized_branch;
            break;
        }
    }
    if ( '' === $dealer ) {
        $vacancy_location = trim( (string) ( $vacancy['location'] ?? '' ) );
        $vacancy_dealer = trim( (string) ( $vacancy['dealer'] ?? '' ) );
        if ( '' !== $vacancy_location && 0 !== strcasecmp( $vacancy_location, $vacancy_dealer ) ) {
            $location_fallback = $vacancy_location;
        }
        $dealer = $location_fallback;
    }
    $category = trim( (string) ( $application['category'] ?? '' ) );
    if ( '' === $category ) {
        $category = trim( (string) ( $vacancy['type'] ?? '' ) );
    }
    $department = trim( (string) ( $application['department'] ?? '' ) );
    if ( '' === $department ) {
        $department = trim( (string) ( $vacancy['department'] ?? '' ) );
    }
    $region = (string) ( $vacancy['region'] ?? $vacancy['location'] ?? $application['province'] ?? $candidate['region'] ?? '' );
    $effective_status = (string) ( $application['final_status'] ?? '' );
    if ( '' === trim( $effective_status ) ) {
        $effective_status = (string) ( $application['status'] ?? $candidate['status'] ?? 'submitted' );
    }
    $status_bucket = $normalize_status_bucket( $effective_status );
    $stage_source = trim( (string) ( $application['stage'] ?? '' ) );
    $stage_key = $normalize_stage( '' !== $stage_source ? $stage_source : $effective_status );
    $stage_label = [
        'administration' => 'Seleksi Administrasi',
        'psychological_test' => 'Psikotes',
        'hr_interview' => 'Wawancara HR',
        'user_interview' => 'Wawancara User',
        'final' => 'Keputusan Akhir',
    ][ $stage_key ] ?? 'Seleksi Administrasi';
    if ( 'tidak_diterima' === $status_bucket ) {
        $stage_label = 'Tidak Lolos';
    }
    $status_label = 'dalam_proses' === $status_bucket
        ? $stage_label
        : ( $all_statuses[ $status_bucket ] ?? 'Dalam Proses' );
    $application_id = absint( $application['id'] ?? 0 );
    $candidate_profile_id = absint( $application['candidate_id'] ?? 0 );
    $psychotest_score = trim( (string) ( $application['psychotest_score'] ?? '' ) );
    $has_psychotest_score = '' !== $psychotest_score && is_numeric( $psychotest_score ) && (float) $psychotest_score > 0;
    $psychotest_mode = 'unknown';
    $has_active_psychotest = 'dalam_proses' === $status_bucket && 'psychological_test' === $stage_key;
    if ( $application_id > 0 && $candidate_profile_id > 0 && ( $has_active_psychotest || $has_psychotest_score ) ) {
        if ( ! array_key_exists( $candidate_profile_id, $psychotest_profile_details_cache ) ) {
            $psychotest_profile = $database->get_admin_applicant( (string) $applicant_id );
            $psychotest_profile_details_cache[ $candidate_profile_id ] = is_array( $psychotest_profile['profile_details'] ?? null )
                ? $psychotest_profile['profile_details']
                : [];
        }
        $profile_details = $psychotest_profile_details_cache[ $candidate_profile_id ];
        $application_key = (string) $application_id;
        $saved_mode = strtolower( trim( (string) ( $profile_details['psychotest_mode_by_application'][ $application_key ] ?? '' ) ) );
        $mode_fallback = in_array( $saved_mode, [ 'online', 'offline' ], true )
            ? $saved_mode
            : $configured_psychotest_mode;
        $offline_data = $profile_details['offline_psychotest_by_application'][ $application_key ] ?? null;
        $online_summary = $profile_details['online_psychotest_by_application'][ $application_key ] ?? null;
        $attendance = $database->get_psychotest_attendance( (string) $applicant_id, (string) $application_id );
        $has_offline_evidence = ( is_array( $offline_data ) && ! empty( $offline_data ) )
            || ! empty( $attendance['confirmed'] );
        $has_online_evidence = ( is_array( $online_summary ) && ! empty( $online_summary ) )
            || recruitment_has_online_psychotest_activity_for_application(
                $candidate_profile_id,
                $application_id,
                [ $applicant_id ]
            )
            || ( $has_psychotest_score && 'online' === $mode_fallback && ! $has_offline_evidence );
        $psychotest_mode = recruitment_resolve_psychotest_mode(
            $mode_fallback,
            $has_online_evidence,
            $has_offline_evidence
        );
    }

    $code = 'DAW-' . $year . '-' . str_pad( (string) $applicant_id, 3, '0', STR_PAD_LEFT );
    $applicant_name = (string) ( $candidate['name'] ?? $application['applicant_name'] ?? 'Pelamar #' . $applicant_id );
    $applicant_email = (string) ( $candidate['email'] ?? $application['applicant_email'] ?? '' );
    $search_text = strtolower( trim( $applicant_name . ' ' . $code . ' ' . $position . ' ' . $department . ' ' . $dealer_source . ' ' . $applicant_email ) );
    $application_key = (string) ( $application['id'] ?? $applicant_id );
    $latest_candidates[ $application_key ] = [
        'id' => $applicant_id,
        'application_id' => (int) ( $application['id'] ?? 0 ),
        'name' => $applicant_name,
        'code' => $code,
        'email' => $applicant_email,
        'phone' => (string) ( $candidate['phone'] ?? $application['applicant_phone'] ?? '' ),
        'position' => $position,
        'department' => '' !== $department ? $department : 'Departemen belum diatur',
        'department_id' => trim( (string) ( $application['department_id'] ?? '' ) ),
        'hr_interview_result' => strtoupper( trim( (string) ( $application['hr_interview_result'] ?? '' ) ) ),
        'user_interview_mode' => strtoupper( trim( (string) ( $application['user_interview_mode'] ?? 'DEPARTMENT' ) ) ),
        'department_account_id' => trim( (string) ( $application['department_account_id'] ?? '' ) ),
        'department_account_name' => trim( (string) ( $application['department_account_name'] ?? '' ) ),
        'department_account_role' => strtoupper( trim( (string) ( $application['department_account_role'] ?? '' ) ) ),
        'department_account_status' => strtoupper( trim( (string) ( $application['department_account_status'] ?? '' ) ) ),
        'assigned_department_id' => trim( (string) ( $application['assigned_department_id'] ?? '' ) ),
        'assigned_department' => trim( (string) ( $application['assigned_department'] ?? '' ) ),
        'dealer' => '' !== $dealer ? $dealer : 'Cabang belum ditentukan',
        'branch' => $dealer,
        'category' => '' !== $category ? $category : 'Kategori belum tersedia',
        'region' => $region,
        'year' => $year,
        'stage' => $stage_label,
        'stage_key' => $stage_key,
        'raw_status' => strtoupper( $effective_status ),
        'status_key' => $status_bucket,
        'status_label' => $status_label,
        'psychotest_score' => $psychotest_score,
        'has_psychotest_score' => $has_psychotest_score,
        'psychotest_mode' => $psychotest_mode,
        'has_active_psychotest' => $has_active_psychotest,
        'created_at' => $created_at,
        'search' => $search_text,
        'social' => [
            'instagram' => '',
            'linkedin' => '',
        ],
    ];
}

$applicants_without_applications = $applicant_map;
foreach ( $applicants_without_applications as $applicant_id => $candidate ) {
    if ( isset( $applicants_with_applications[ (string) $applicant_id ] ) ) {
        continue;
    }

    $created_at = (string) ( $candidate['created_at'] ?? '' );
    $timestamp = '' !== $created_at ? strtotime( $created_at ) : false;
    $year = false !== $timestamp ? (string) date_i18n( 'Y', $timestamp ) : (string) date_i18n( 'Y' );
    $code = 'DAW-' . $year . '-' . str_pad( (string) $applicant_id, 3, '0', STR_PAD_LEFT );
    $applicant_name = (string) ( $candidate['name'] ?? 'Pelamar #' . $applicant_id );
    $application_status_unknown = $applications_error;
    $latest_candidates[ 'profile-' . $applicant_id ] = [
        'id' => (int) $applicant_id,
        'application_id' => 0,
        'name' => $applicant_name,
        'code' => $code,
        'email' => (string) ( $candidate['email'] ?? '' ),
        'phone' => (string) ( $candidate['phone'] ?? '' ),
        'position' => $application_status_unknown ? 'Data lamaran tidak tersedia' : 'Belum ada lamaran',
        'department' => '',
        'department_id' => '',
        'hr_interview_result' => '',
        'user_interview_mode' => '',
        'department_account_id' => '',
        'department_account_name' => '',
        'department_account_role' => '',
        'department_account_status' => '',
        'assigned_department_id' => '',
        'assigned_department' => '',
        'dealer' => '-',
        'region' => '',
        'year' => $year,
        'stage' => $application_status_unknown ? 'Status Lamaran Tidak Diketahui' : 'Belum Melamar',
        'raw_status' => $application_status_unknown ? 'STATUS_LAMARAN_TIDAK_DIVERIFIKASI' : 'BELUM_MELAMAR',
        'status_key' => $application_status_unknown ? 'data_lamaran_tidak_tersedia' : 'belum_melamar',
        'status_label' => $application_status_unknown ? $all_statuses['data_lamaran_tidak_tersedia'] : $all_statuses['belum_melamar'],
        'created_at' => $created_at,
        'search' => strtolower( trim( $applicant_name . ' ' . $code . ' ' . (string) ( $candidate['email'] ?? '' ) ) ),
        'social' => [
            'instagram' => '',
            'linkedin' => '',
        ],
    ];
}

$all_candidates = array_values( $latest_candidates );
$filtered_candidates = [];
foreach ( $all_candidates as $candidate ) {
    $matches_search = '' === $search || false !== strpos( $candidate['search'], strtolower( $search ) );
    $matches_year = '' === $year_filter || (string) $candidate['year'] === $year_filter;
    $matches_position = '' === $position_filter || strtolower( $candidate['position'] ) === strtolower( $position_filter );
    $matches_dealer = '' === $dealer_filter || strtolower( (string) ( $candidate['branch'] ?? '' ) ) === strtolower( $dealer_filter );
    $matches_status = '' === $status_filter || 'all' === $status_filter;
    if ( 'active' === $status_filter ) {
        $matches_status = ! empty( $candidate['application_id'] )
            && in_array( $candidate['status_key'], [ 'dalam_proses', 'dipertimbangkan_kembali' ], true );
    } elseif ( '' !== $status_filter && 'all' !== $status_filter ) {
        $matches_status = $candidate['status_key'] === $status_filter;
    }

    if ( $matches_search && $matches_year && $matches_position && $matches_dealer && $matches_status ) {
        $filtered_candidates[] = $candidate;
    }
}

$offline_filter = isset( $_GET['offline_filter'] ) ? sanitize_key( (string) $_GET['offline_filter'] ) : '';
$all_filtered_before_offline = $filtered_candidates;
$offline_count_scored = 0;
$offline_count_unscored = 0;

foreach ( $all_filtered_before_offline as $cand ) {
    if ( 'offline' !== ( $cand['psychotest_mode'] ?? '' ) ) {
        continue;
    }
    if ( ! empty( $cand['has_psychotest_score'] ) ) {
        $offline_count_scored++;
    } elseif ( ! empty( $cand['has_active_psychotest'] ) ) {
        $offline_count_unscored++;
    }
}

if ( 'scored' === $offline_filter ) {
    $filtered_candidates = array_values( array_filter( $all_filtered_before_offline, static function( array $cand ): bool {
        return 'offline' === ( $cand['psychotest_mode'] ?? '' ) && ! empty( $cand['has_psychotest_score'] );
    } ) );
} elseif ( 'unscored' === $offline_filter ) {
    $filtered_candidates = array_values( array_filter( $all_filtered_before_offline, static function( array $cand ): bool {
        return 'offline' === ( $cand['psychotest_mode'] ?? '' ) && empty( $cand['has_psychotest_score'] ) && ! empty( $cand['has_active_psychotest'] );
    } ) );
}

$years = [];
foreach ( $all_candidates as $candidate ) {
    $years[ (string) $candidate['year'] ] = (string) $candidate['year'];
}
ksort( $years );
$years = array_reverse( $years, true );

$positions = [];
foreach ( $all_candidates as $candidate ) {
    if ( '' !== $candidate['position'] ) {
        $positions[ strtolower( $candidate['position'] ) ] = $candidate['position'];
    }
}
ksort( $positions );

$dealers = [
    'Main Dealer DAW MAUMBI' => 'Main Dealer DAW MAUMBI',
    'DAW BITUNG' => 'DAW BITUNG',
];
foreach ( $all_candidates as $candidate ) {
    $branch = trim( (string) ( $candidate['branch'] ?? '' ) );
    if ( '' !== $branch ) {
        $dealers[ $branch ] = $branch;
    }
}
ksort( $dealers );

$stats = [
    'total' => count( $filtered_candidates ),
    'diterima' => 0,
    'dalam_proses' => 0,
    'tidak_diterima' => 0,
    'dipertimbangkan_kembali' => 0,
];
foreach ( $filtered_candidates as $candidate ) {
    if ( isset( $stats[ $candidate['status_key'] ] ) ) {
        $stats[ $candidate['status_key'] ]++;
    }
}


$selected_candidate = null;
if ( $selected_candidate_id > 0 ) {
    foreach ( $all_candidates as $candidate ) {
        if ( ( $selected_application_id > 0 && (int) $candidate['application_id'] === $selected_application_id )
            || ( 0 === $selected_application_id && (int) $candidate['id'] === $selected_candidate_id ) ) {
            $selected_candidate = $candidate;
            break;
        }

    }
}
$detail_source = isset( $_GET['from'] ) && is_scalar( $_GET['from'] ) ? sanitize_key( (string) $_GET['from'] ) : '';
$is_active_candidate_detail = $selected_candidate && 'active' === $detail_source;
$selected_vacancy_department_accounts = $selected_candidate
    ? array_values(
        array_filter(
            $active_department_accounts,
            static fn ( array $account ): bool => '' !== (string) ( $selected_candidate['department_id'] ?? '' )
                && (string) ( $account['department_id'] ?? '' ) === (string) $selected_candidate['department_id']
        )
    )
    : [];
$selected_department_accounts = $active_department_accounts;
$assignment_departments = [];
foreach ( $active_department_accounts as $account ) {
    $account_department_id = trim( (string) ( $account['department_id'] ?? '' ) );
    $account_department_name = trim( (string) ( $account['department'] ?? '' ) );
    if ( '' !== $account_department_id && '' !== $account_department_name ) {
        $assignment_departments[ $account_department_id ] = $account_department_name;
    }
}
asort( $assignment_departments, SORT_NATURAL | SORT_FLAG_CASE );
$selected_assignment_is_valid = $selected_candidate
    && 'DEPARTMENT' === ( $selected_candidate['user_interview_mode'] ?? 'DEPARTMENT' )
    && 'LOLOS' === ( $selected_candidate['hr_interview_result'] ?? '' )
    && '' !== (string) ( $selected_candidate['department_account_id'] ?? '' )
    && 'KEPALA_DEPARTEMEN' === ( $selected_candidate['department_account_role'] ?? '' )
    && 'ACTIVE' === ( $selected_candidate['department_account_status'] ?? '' )
    && '' !== (string) ( $selected_candidate['assigned_department_id'] ?? '' )
    && '' !== (string) ( $selected_candidate['assigned_department'] ?? '' );
$selected_hr_user_interview_route = $selected_candidate
    && 'HR' === ( $selected_candidate['user_interview_mode'] ?? '' )
    && (int) ( $selected_candidate['department_account_id'] ?? 0 ) > 0;
$selected_assignment_department_id = trim( (string) ( $selected_candidate['assigned_department_id'] ?? '' ) );
if ( '' === $selected_assignment_department_id ) {
    $selected_assignment_department_id = trim( (string) ( $selected_candidate['department_id'] ?? '' ) );
}
$assignment_history = [];
$assignment_history_error = false;
if (
    $selected_candidate
    && ! empty( $selected_candidate['application_id'] )
    && 'user_interview' === ( $selected_candidate['stage_key'] ?? '' )
) {
    $assignment_history = $database->get_user_department_assignment_history( (string) $selected_candidate['application_id'] );
    $assignment_history_error = $database->has_error();
}

$selected_profile = $selected_candidate ? $database->get_admin_applicant( (string) $selected_candidate['id'] ) : null;
$selected_profile_id = absint( $selected_profile['profile_id'] ?? 0 );
$selected_report_available = false;
if ( $selected_candidate && ( current_user_can( 'manage_recruitment' ) || current_user_can( 'manage_options' ) ) ) {
    $candidate_id = $selected_profile_id;
    $application_id = absint( $selected_candidate['application_id'] ?? 0 );
    $selected_report_available = ! empty(
        recruitment_get_psychotest_result_ids_for_application( $candidate_id, $application_id )
    );
}

$selected_answers = $selected_candidate ? $database->get_admin_application_answers( (string) ( $selected_candidate['application_id'] ?? 0 ) ) : [];
$selected_attendance = null;
$selected_attendance_lookup_failed = false;
$psychotest_attendance_window = recruitment_psychotest_attendance_window(
    (array) get_option( 'recruitment_psychotest_settings', [] )
);
if (
    $selected_candidate
    && ! empty( $selected_candidate['application_id'] )
    && 'Psikotes' === ( $selected_candidate['stage'] ?? '' )
) {
    $selected_attendance = $database->get_psychotest_attendance(
        (string) $selected_candidate['id'],
        (string) $selected_candidate['application_id']
    );
    $selected_attendance_lookup_failed = $database->has_error();
}
if ( is_array( $selected_profile ) ) {
    $selected_candidate['name'] = (string) ( $selected_profile['name'] ?? $selected_candidate['name'] );
    $selected_candidate['email'] = (string) ( $selected_profile['email'] ?? $selected_candidate['email'] );
    $selected_candidate['phone'] = (string) ( $selected_profile['phone'] ?? $selected_candidate['phone'] );
}
$selected_offline_psychotest = null;
$selected_psychotest_breakdown = null;
$has_offline_psychotest = false;
$has_online_psychotest = false;
$has_online_psychotest_data = false;
$online_psychotest_completion_statuses = [];
$psychotest_mode = 'unknown';
if ( $selected_candidate ) {
    $cand_kandidat_id = (int) ( $selected_profile['profile_id'] ?? $selected_candidate['id'] );
    $application_id = absint( $selected_candidate['application_id'] ?? 0 );
    $online_psychotest_completion_statuses = recruitment_get_online_psychotest_completion_statuses( $cand_kandidat_id, $application_id );
    $selected_offline_psychotest = $selected_profile['profile_details']['offline_psychotest_by_application'][ (string) $application_id ] ?? null;
    if ( empty( $selected_offline_psychotest ) && $cand_kandidat_id > 0 && $application_id > 0 ) {
        $selected_offline_psychotest = $database->get_offline_psychotest_score( $cand_kandidat_id, $application_id );
    }
    if ( ! empty( $selected_offline_psychotest['score_total'] ) ) {
        $selected_candidate['psychotest_score'] = (string) $selected_offline_psychotest['score_total'];
    }
    if ( $cand_kandidat_id > 0 ) {
        $selected_psychotest_breakdown = $database->get_candidate_psychotest_score_breakdown( $cand_kandidat_id, $application_id );
        if ( ! empty( $selected_psychotest_breakdown['has_data'] ) && empty( $selected_candidate['psychotest_score'] ) ) {
            $selected_candidate['psychotest_score'] = (string) $selected_psychotest_breakdown['total_score'];
        }
    }

    $has_offline_psychotest = ! empty( $selected_offline_psychotest['is_offline'] )
        || ! empty( $selected_offline_psychotest['score_total'] )
        || ! empty( $selected_offline_psychotest['score_iq'] )
        || ! empty( $selected_offline_psychotest['score_pauli'] )
        || ! empty( $selected_offline_psychotest['score_disc'] )
        || ! empty( $selected_offline_psychotest['score_papi'] )
        || ! empty( $selected_offline_psychotest['notes'] );
    $has_offline_attendance = ! empty( $selected_attendance['confirmed'] );
    $has_online_psychotest_data = ! empty( $selected_psychotest_breakdown['has_data'] )
        && empty( $selected_psychotest_breakdown['is_offline'] );
    $online_summary = $selected_profile['profile_details']['online_psychotest_by_application'][ (string) $application_id ] ?? null;
    $has_online_psychotest = $selected_report_available
        || ( is_array( $online_summary ) && ! empty( $online_summary ) )
        || $has_online_psychotest_data;
    $psychotest_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
    $saved_mode = strtolower( trim( (string) ( $selected_profile['profile_details']['psychotest_mode_by_application'][ (string) $application_id ] ?? '' ) ) );
    $mode_fallback = in_array( $saved_mode, [ 'online', 'offline' ], true )
        ? $saved_mode
        : (string) ( $psychotest_settings['mode'] ?? 'offline' );
    $psychotest_mode = recruitment_resolve_psychotest_mode(
        $mode_fallback,
        $has_online_psychotest,
        $has_offline_psychotest || $has_offline_attendance
    );
}
$offline_scores_complete = $has_offline_psychotest
    && ! empty( $selected_offline_psychotest['score_total'] )
    && '' !== (string) ( $selected_offline_psychotest['score_iq'] ?? '' )
    && '' !== (string) ( $selected_offline_psychotest['score_pauli'] ?? '' )
    && '' !== (string) ( $selected_offline_psychotest['score_disc'] ?? '' )
    && '' !== (string) ( $selected_offline_psychotest['recommendation'] ?? '' );
$assessment_candidate_id = (int) ( $selected_profile['profile_id'] ?? $selected_candidate['id'] ?? 0 );
$assessment_application_id = absint( $selected_candidate['application_id'] ?? 0 );
$assessment_pdf_url = $assessment_candidate_id > 0 && $assessment_application_id > 0
    ? wp_nonce_url(
        admin_url( 'admin-post.php?action=daw_download_assessment_report&candidate_id=' . $assessment_candidate_id . '&application_id=' . $assessment_application_id ),
        'daw_download_assessment_report_' . $assessment_candidate_id
    )
    : '';
$selected_documents = is_array( $selected_profile['profile_details']['documents'] ?? null ) ? $selected_profile['profile_details']['documents'] : [];
$has_selected_applicant_document = static function ( string $document_key ) use ( $selected_documents ): bool {
    $document = $selected_documents[ $document_key ] ?? null;
    return is_array( $document )
        && is_scalar( $document['key'] ?? null )
        && '' !== trim( (string) $document['key'] );
};
$selected_photo_url = '';
$selected_profile_photo = $selected_documents['profile_photo'] ?? null;
$selected_application_id = absint( $selected_candidate['application_id'] ?? 0 );
if (
    $selected_profile_id > 0
    && $selected_application_id > 0
    && is_array( $selected_profile_photo )
    && '' !== trim( (string) ( $selected_profile_photo['key'] ?? '' ) )
) {
    $selected_photo_url = recruitment_get_public_url(
        'applicant-file',
        [
            'candidate_id' => $selected_profile_id,
            'application_id' => $selected_application_id,
            'document' => 'profile_photo',
            'v' => substr( (string) $selected_profile_photo['key'], 0, 8 ),
        ]
    );
}
$email_preview_html = '';
$email_recipient = (string) ( $selected_candidate['email'] ?? '' );
$pending_email_status = $selected_candidate
    ? get_transient( 'daw_app_status_email_' . get_current_user_id() . '_' . (int) $selected_candidate['application_id'] )
    : false;
$email_confirmation_pending = is_string( $pending_email_status ) && '' !== $pending_email_status;
$show_email_preview = ( '1' === (string) ( $_GET['email_preview'] ?? '' ) || '1' === (string) ( $_GET['status_updated'] ?? '' ) ) && $email_confirmation_pending;

$all_email_templates = recruitment_get_email_templates();
$candidate_vars = [
    'nama'    => (string) ( $selected_candidate['name'] ?? 'Pelamar' ),
    'posisi'  => (string) ( $selected_candidate['position'] ?? 'Posisi Terkait' ),
    'dealer'  => (string) ( $selected_candidate['dealer'] ?? 'PT Daya Adicipta Wisesa' ),
    'tahap'   => (string) ( $pending_email_status ?: ( $selected_candidate['raw_status'] ?? '' ) ),
    'tanggal' => wp_date( 'j F Y' ),
];

$prepared_templates = [];
foreach ( $all_email_templates as $tid => $tpl ) {
    $prepared_templates[ $tid ] = [
        'id'       => $tpl['id'],
        'title'    => $tpl['title'],
        'category' => $tpl['category'],
        'stage'    => $tpl['stage'],
        'subject'  => recruitment_replace_template_placeholders( $tpl['subject'], $candidate_vars ),
        'body'     => recruitment_replace_template_placeholders( $tpl['body'], $candidate_vars ),
    ];
}

$default_template_id = $selected_candidate
    ? (string) get_transient( 'daw_app_status_email_' . get_current_user_id() . '_' . (int) $selected_candidate['application_id'] . '_tpl' )
    : '';

if ( '' === $default_template_id || ! isset( $prepared_templates[ $default_template_id ] ) ) {
    $st = strtoupper( (string) ( $pending_email_status ?: ( $selected_candidate['raw_status'] ?? '' ) ) );
    if ( 'DITOLAK' === $st ) {
        $default_template_id = 'tidak_lolos_administrasi';
    } elseif ( 'DITERIMA' === $st ) {
        $default_template_id = 'pengumuman_diterima';
    } elseif ( 'PSIKOTES' === $st ) {
        $default_template_id = 'undangan_psikotes';
    } elseif ( 'INTERVIEW_HR' === $st ) {
        $default_template_id = 'undangan_wawancara_hr';
    } elseif ( 'INTERVIEW_USER' === $st ) {
        $default_template_id = 'undangan_wawancara_user';
    } else {
        $default_template_id = 'konfirmasi_lamaran';
    }
}

$active_template = $prepared_templates[ $default_template_id ] ?? reset( $prepared_templates );
$initial_subject = $active_template['subject'] ?? 'Pembaruan Status Lamaran';
$initial_body    = $active_template['body'] ?? '';
$email_preview_html = recruitment_build_status_email_html( $initial_subject, $initial_body, (string) ( $pending_email_status ?: ( $selected_candidate['raw_status'] ?? '' ) ) );

$answers_map = [];
foreach ( $selected_answers as $ans_item ) {
    $k = (string) ( $ans_item['field_key'] ?? '' );
    $answers_map[ $k ] = trim( (string) ( $ans_item['answer_value'] ?? $ans_item['file_name'] ?? '' ) );
}
$profile_answers = is_array( $selected_profile['profile_details']['application_answers'] ?? null ) ? $selected_profile['profile_details']['application_answers'] : [];
$merged_answers = array_merge( $profile_answers, $answers_map );

$filter_query = array_filter(
    [
        'page' => 'recruitment-applicants',
        'search' => $search !== '' ? $search : null,
        'year' => $year_filter !== '' ? $year_filter : null,
        'position' => $position_filter !== '' ? $position_filter : null,
        'dealer' => $dealer_filter !== '' ? $dealer_filter : null,
        'status' => $status_filter !== '' ? $status_filter : null,
        'offline_filter' => $offline_filter !== '' ? $offline_filter : null,
    ],
    static fn ( $value ) => null !== $value && '' !== $value
);
$back_url = $is_active_candidate_detail
    ? add_query_arg( [ 'page' => 'recruitment-dashboard', 'stage' => 'all' ], admin_url( 'admin.php' ) )
    : add_query_arg( $filter_query, admin_url( 'admin.php' ) );

$detail_tabs = [
    [ 'id' => 'data-diri', 'label' => 'Data Diri' ],
    [ 'id' => 'pendidikan', 'label' => 'Pendidikan' ],
    [ 'id' => 'pengalaman', 'label' => 'Pengalaman' ],
    [ 'id' => 'dokumen', 'label' => 'Dokumen' ],
    [ 'id' => 'riwayat-seleksi', 'label' => 'Riwayat Seleksi' ],
];
if ( ! $is_active_candidate_detail ) {
    array_splice( $detail_tabs, 3, 0, [ [ 'id' => 'administrasi', 'label' => 'Form Administrasi' ] ] );
}

$detail_fields = [
    [ 'label' => 'Nama Lengkap', 'value' => $selected_candidate['name'] ?? 'Belum diisi' ],
    [ 'label' => 'NIK', 'value' => (string) ( $merged_answers['nomor_ktp'] ?? $merged_answers['nik'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Tempat Lahir', 'value' => (string) ( $selected_profile['birth_place'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Tanggal Lahir', 'value' => (string) ( $selected_profile['birth_date'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Jenis Kelamin', 'value' => (string) ( $selected_profile['gender'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Agama', 'value' => (string) ( $merged_answers['agama'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Status Pernikahan', 'value' => (string) ( $selected_profile['profile_details']['marital_status'] ?? $merged_answers['status_pernikahan'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Kewarganegaraan', 'value' => (string) ( $merged_answers['kewarganegaraan'] ?? 'WNI' ) ],
    [ 'label' => 'Alamat Domisili', 'value' => (string) ( $selected_profile['address'] ?? $merged_answers['alamat_domisili'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Kota', 'value' => (string) ( $selected_profile['city'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Provinsi', 'value' => (string) ( $selected_profile['province'] ?? $selected_candidate['region'] ?? 'Belum diisi' ) ],
    [ 'label' => 'Email', 'value' => $selected_candidate['email'] ?? 'Belum diisi' ],
    [ 'label' => 'Nomor Telepon / HP', 'value' => $selected_candidate['phone'] ?? 'Belum diisi' ],
];
$format_indonesian_date = static function ( string $value ): string {
    $timestamp = '' !== $value ? strtotime( $value ) : false;
    if ( false === $timestamp ) {
        $oracle_date = DateTimeImmutable::createFromFormat( '!d-M-y h.i.s.u A', strtoupper( $value ) );
        if ( false === $oracle_date ) {
            $oracle_date = DateTimeImmutable::createFromFormat( '!d-M-y', strtoupper( $value ) );
        }
        if ( false === $oracle_date ) {
            return '' !== $value ? $value : 'Belum diisi';
        }
        $timestamp = $oracle_date->getTimestamp();
    }

    $months = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $month_index = (int) date_i18n( 'n', $timestamp ) - 1;
    return date_i18n( 'j', $timestamp ) . ' ' . $months[ $month_index ] . ' ' . date_i18n( 'Y', $timestamp );
};
if ( $is_active_candidate_detail ) {
    $birth_date = (string) ( $selected_profile['birth_date'] ?? '' );
    $nik = trim( (string) ( $merged_answers['nomor_ktp'] ?? $merged_answers['nik'] ?? '' ) );
    $birth_place = trim( (string) ( $selected_profile['birth_place'] ?? '' ) );
    $gender = trim( (string) ( $selected_profile['gender'] ?? '' ) );
    $city = trim( (string) ( $selected_profile['city'] ?? '' ) );
    $province = trim( (string) ( $selected_profile['province'] ?? $selected_candidate['region'] ?? '' ) );
    $address = trim( (string) ( $selected_profile['address'] ?? '' ) );
    $detail_fields = [
        [ 'label' => 'Nama Lengkap', 'value' => $selected_candidate['name'] ?? 'Belum diisi' ],
        [ 'label' => 'NIK', 'value' => '' !== $nik ? $nik : 'Belum diisi' ],
        [ 'label' => 'Tempat Lahir', 'value' => '' !== $birth_place ? $birth_place : 'Belum diisi' ],
        [ 'label' => 'Tanggal Lahir', 'value' => $format_indonesian_date( $birth_date ) ],
        [ 'label' => 'Jenis Kelamin', 'value' => '' !== $gender ? $gender : 'Belum diisi' ],
        [ 'label' => 'Provinsi', 'value' => '' !== $province ? $province : 'Belum diisi' ],
        [ 'label' => 'Kota', 'value' => '' !== $city ? $city : 'Belum diisi' ],
        [ 'label' => 'Alamat', 'value' => '' !== $address ? $address : 'Belum diisi' ],
    ];
}
$profile_name_parts = preg_split( '/\s+/u', trim( (string) ( $selected_candidate['name'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );
$profile_avatar_text = '';
foreach ( array_slice( is_array( $profile_name_parts ) ? $profile_name_parts : [], 0, $is_active_candidate_detail ? 2 : 1 ) as $name_part ) {
    $profile_avatar_text .= function_exists( 'mb_substr' ) ? mb_substr( $name_part, 0, 1, 'UTF-8' ) : substr( $name_part, 0, 1 );
}
$profile_meta = $is_active_candidate_detail
    ? array_filter(
        [
            (string) ( $selected_candidate['position'] ?? '' ),
            '' !== trim( (string) ( $selected_candidate['department'] ?? '' ) ) ? 'Departemen lowongan: ' . (string) $selected_candidate['department'] : '',
            '' !== (string) ( $selected_candidate['branch'] ?? '' ) ? (string) $selected_candidate['branch'] : '',
            (string) ( $selected_candidate['region'] ?? '' ),
        ],
        static fn ( string $value ): bool => '' !== trim( $value ) && 'Cabang belum ditentukan' !== $value
    )
    : [
        (string) ( $selected_candidate['position'] ?? '' ),
        (string) ( $selected_candidate['category'] ?? '' ),
        (string) ( $selected_candidate['department'] ?? '' ),
        (string) ( $selected_candidate['dealer'] ?? '' ),
    ];

$actual_history = [];
if ( ! empty( $selected_candidate['application_id'] ) ) {
    $actual_history = $database->get_selection_history( (string) $selected_candidate['application_id'] );
}

$timeline_steps = [
    [ 'key' => 'lamaran_diterima', 'label' => 'Lamaran Diterima', 'status' => 'Selesai' ],
    [ 'key' => 'seleksi_administrasi', 'label' => 'Seleksi Administrasi', 'status' => 'Selesai' ],
    [ 'key' => 'psikotes', 'label' => 'Psikotes', 'status' => 'Sedang Berlangsung' ],
    [ 'key' => 'wawancara_hr', 'label' => 'Wawancara HR', 'status' => 'Belum Dimulai' ],
    [ 'key' => 'wawancara_user', 'label' => 'Wawancara User', 'status' => 'Belum Dimulai' ],
    [ 'key' => 'keputusan_akhir', 'label' => 'Keputusan Akhir', 'status' => 'Belum Dimulai' ],
];

if ( 'diterima' === ( $selected_candidate['status_key'] ?? '' ) ) {
    $timeline_steps[0]['status'] = 'Selesai';
    $timeline_steps[1]['status'] = 'Selesai';
    $timeline_steps[2]['status'] = 'Selesai';
    $timeline_steps[3]['status'] = 'Selesai';
    $timeline_steps[4]['status'] = 'Selesai';
    $timeline_steps[5]['status'] = 'Selesai';
} elseif ( 'dalam_proses' === ( $selected_candidate['status_key'] ?? '' ) ) {
    $timeline_steps[0]['status'] = 'Selesai';
    $timeline_steps[1]['status'] = 'Sedang Berlangsung';
    $timeline_steps[2]['status'] = 'Belum Dimulai';
    $timeline_steps[3]['status'] = 'Belum Dimulai';
    $timeline_steps[4]['status'] = 'Belum Dimulai';
    $timeline_steps[5]['status'] = 'Belum Dimulai';
} elseif ( 'tidak_diterima' === ( $selected_candidate['status_key'] ?? '' ) ) {
    $timeline_steps[0]['status'] = 'Selesai';
    $timeline_steps[1]['status'] = 'Selesai';
    $timeline_steps[2]['status'] = 'Selesai';
    $timeline_steps[3]['status'] = 'Selesai';
    $timeline_steps[4]['status'] = 'Selesai';
    $timeline_steps[5]['status'] = 'Tidak Lolos';
} elseif ( 'dipertimbangkan_kembali' === ( $selected_candidate['status_key'] ?? '' ) ) {
    $timeline_steps[0]['status'] = 'Selesai';
    $timeline_steps[1]['status'] = 'Selesai';
    $timeline_steps[2]['status'] = 'Menunggu Review';
    $timeline_steps[3]['status'] = 'Belum Dimulai';
    $timeline_steps[4]['status'] = 'Belum Dimulai';
    $timeline_steps[5]['status'] = 'Belum Dimulai';
} elseif ( 'data_lamaran_tidak_tersedia' === ( $selected_candidate['status_key'] ?? '' ) ) {
    foreach ( $timeline_steps as &$step ) {
        $step['status'] = 'Data Tidak Tersedia';
    }
    unset( $step );
}

$view_mode = $selected_candidate ? 'detail' : 'list';
$current_admin = wp_get_current_user();
$current_admin_name = $current_admin && $current_admin->exists()
    ? (string) $current_admin->display_name
    : 'Admin HR';
$current_admin_email = $current_admin && $current_admin->exists()
    ? (string) $current_admin->user_email
    : '';
$current_admin_initial = function_exists( 'mb_substr' )
    ? mb_substr( $current_admin_name, 0, 1, 'UTF-8' )
    : substr( $current_admin_name, 0, 1 );
?>
<div class="wrap recruitment-admin daw-applicants-page <?= 'detail' === $view_mode ? 'daw-applicants-page--detail' : '' ?> <?= $is_active_candidate_detail ? 'daw-applicants-page--active-detail' : '' ?>" data-applicants-screen>
    <?php
    $app_popups = [];
    if ( $applications_error ) {
        $app_popups[] = [ 'type' => 'error', 'title' => 'Kendala Koneksi Oracle', 'message' => 'Data lamaran belum dapat dimuat dari Oracle. Profil kandidat tetap ditampilkan, tetapi status lamaran dan riwayat seleksi belum dapat diverifikasi. Aksi HR per lamaran dinonaktifkan sampai data lamaran tersedia.' ];
    }
    if ( $department_accounts_error ) {
        $app_popups[] = [ 'type' => 'error', 'title' => 'Kendala Akun Departemen', 'message' => 'Akun User Department tidak dapat dimuat dari Oracle. Penugasan kandidat tidak tersedia saat ini.' ];
    }
    if ( $application_interview_link_missing ) {
        $app_popups[] = [ 'type' => 'warning', 'title' => 'Catatan Data Lama', 'message' => 'Data lamaran dan profil tetap dimuat. Hasil wawancara User Department per lamaran belum tersedia karena kolom Oracle LAMARAN_ID belum ada; hasil lama tidak dikaitkan otomatis.' ];
    }
    if ( ! empty( $selected_candidate['application_id'] ) ) {
        if ( '1' === (string) ( $_GET['offline_psychotest_saved'] ?? '' ) ) {
            $app_popups[] = [ 'type' => 'success', 'title' => 'Psikotes Offline Tersimpan', 'message' => 'Nilai psikotes offline berhasil disimpan dan otomatis diperbarui di profil, laporan hasil psikotes, serta akun User Department.' ];
        }
        if ( ! empty( $_GET['offline_psychotest_error'] ) ) {
            $app_popups[] = [ 'type' => 'error', 'title' => 'Gagal Simpan Psikotes Offline', 'message' => 'Nilai psikotes offline gagal disimpan: ' . urldecode( (string) $_GET['offline_psychotest_error'] ) ];
        }
        if ( '1' === (string) ( $_GET['status_updated'] ?? '' ) ) {
            $app_popups[] = [ 'type' => 'success', 'title' => 'Status Lamaran Diperbarui', 'message' => 'Status lamaran berhasil diperbarui. Tracker kandidat akan membaca status terbaru dari Oracle.' ];
        }
        if ( '1' === (string) ( $_GET['assignment_updated'] ?? '' ) ) {
            $app_popups[] = [ 'type' => 'success', 'title' => 'Penugasan Departemen', 'message' => 'Kandidat berhasil ditugaskan ke akun User Department. Kandidat kini tersedia pada daftar Wawancara User departemen tersebut.' ];
        }
        $attendance_time_result_pop = isset( $_GET['attendance_time_result'] ) && is_scalar( $_GET['attendance_time_result'] )
            ? sanitize_key( wp_unslash( (string) $_GET['attendance_time_result'] ) )
            : '';
        if ( 'updated' === $attendance_time_result_pop ) {
            $app_popups[] = [ 'type' => 'success', 'title' => 'Konfirmasi Psikotes', 'message' => 'Waktu konfirmasi psikotes berhasil diperbarui.' ];
        } elseif ( in_array( $attendance_time_result_pop, [ 'invalid', 'error' ], true ) ) {
            $app_popups[] = [ 'type' => 'error', 'title' => 'Gagal Perbarui Waktu', 'message' => 'Waktu konfirmasi psikotes tidak berhasil diperbarui. Periksa tanggal dan jam, lalu coba lagi.' ];
        }
        if ( '1' === (string) ( $_GET['status_email_sent'] ?? '' ) ) {
            $app_popups[] = [ 'type' => 'success', 'title' => 'Email Terkirim', 'message' => 'Email pembaruan status berhasil dikirim ke ' . ( ! empty( $_GET['sent_to'] ) ? urldecode( (string) $_GET['sent_to'] ) : ( ( $email_recipient ?? '' ) ?: 'pelamar' ) ) . '.' ];
        }
        if ( '1' === (string) ( $_GET['status_email_error'] ?? '' ) ) {
            $app_popups[] = [ 'type' => 'error', 'title' => 'Email Gagal Dikirim', 'message' => 'Email belum berhasil dikirim. ' . ( ! empty( $_GET['mail_error_msg'] ) ? urldecode( (string) $_GET['mail_error_msg'] ) : 'Periksa konfigurasi email lalu coba ACC kembali.' ) ];
        }
    }
    if ( ! empty( $app_popups ) ) {
        echo recruitment_render_notice_popup( $app_popups );
    }
    ?>
    <?php
    $daw_admin_topbar_label = 'detail' === $view_mode ? 'Profil Kandidat' : 'Database Pelamar';
    $daw_admin_topbar_identity = [
        'name' => $current_admin_name,
        'email' => $current_admin_email,
        'avatar' => strtoupper( $current_admin_initial ),
    ];
    require recruitment_get_plugin_path( 'admin/components/header.php' );
    ?>
    <?php if ( 'detail' === $view_mode && $selected_candidate ) : ?>
        <div class="daw-applicants__header daw-applicants__header--back-only">
            <a class="daw-applicants__back" href="<?= esc_url( $back_url ) ?>">← Kembali ke Daftar Pelamar</a>
        </div>

        <?php if ( $is_active_candidate_detail ) : ?><div class="daw-active-candidate-overview"><?php endif; ?>
        <section class="daw-applicant-profile-card">
            <div class="daw-applicant-profile-card__avatar" aria-hidden="true">
                <?php if ( '' !== $selected_photo_url ) : ?>
                    <img class="daw-applicant-profile-card__photo" src="<?= esc_url( $selected_photo_url ) ?>" alt="" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                <?php endif; ?>
                <span <?= '' !== $selected_photo_url ? 'style="display:none;"' : '' ?>><?= esc_html( strtoupper( $profile_avatar_text ) ) ?></span>
            </div>
            <div class="daw-applicant-profile-card__identity">
                <h1><?= esc_html( $selected_candidate['name'] ) ?></h1>
                <p class="daw-applicant-profile-card__code"><?= esc_html( $selected_candidate['code'] ) ?></p>
                <div class="daw-applicant-profile-card__meta">
                    <?php foreach ( $profile_meta as $meta ) : ?>
                        <?php if ( '' !== trim( $meta ) ) : ?><span><?= esc_html( $meta ) ?></span><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="daw-applicant-profile-card__stage">
                <span class="daw-stage-badge daw-stage-badge--<?= esc_attr( strtolower( str_replace( [ ' ', '/' ], '-', $selected_candidate['stage'] ) ) ) ?> daw-stage-badge--status-<?= esc_attr( $selected_candidate['status_key'] ) ?>"><?= esc_html( $selected_candidate['stage'] ) ?></span>
            </div>
        </section>

        <section class="daw-detail-contact-row">
            <div class="daw-detail-contact-row__item">
                <span>Tanggal Daftar</span>
                <strong><?= esc_html( $is_active_candidate_detail
                    ? $format_indonesian_date( (string) $selected_candidate['created_at'] )
                    : date_i18n( 'd F Y', strtotime( $selected_candidate['created_at'] ) ) ) ?></strong>
            </div>
            <div class="daw-detail-contact-row__item">
                <span>Email</span>
                <strong><?= $selected_candidate['email'] ? '<a href="mailto:' . esc_attr( $selected_candidate['email'] ) . '">' . esc_html( $selected_candidate['email'] ) . '</a>' : '-' ?></strong>
            </div>
            <div class="daw-detail-contact-row__item">
                <span>Telepon</span>
                <strong><?= $selected_candidate['phone'] ? '<a href="tel:' . esc_attr( $selected_candidate['phone'] ) . '">' . esc_html( $selected_candidate['phone'] ) . '</a>' : '-' ?></strong>
            </div>
        </section>

        <?php if ( $is_active_candidate_detail ) : ?>
            <section class="daw-applicant-downloads daw-applicant-downloads--compact" aria-label="Unduh dokumen pelamar">
                <h2 class="daw-applicant-downloads__title">Unduh Dokumen</h2>
                <div class="daw-documents-panel__actions">
                    <?php if ( $selected_profile ) : ?>
                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                            <input type="hidden" name="action" value="daw_download_applicant_profile">
                            <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                            <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                            <?php wp_nonce_field( 'daw_download_applicant_profile_' . (int) $selected_candidate['id'] ); ?>
                            <button type="submit" class="button daw-document-btn daw-document-btn--available" title="Download Profil Pelamar"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>Download Profil Pelamar</button>
                        </form>
                    <?php else : ?>
                        <span class="button daw-document-btn daw-document-btn--disabled" aria-disabled="true"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>Download Profil Pelamar · Belum tersedia</span>
                    <?php endif; ?>
                    <?php foreach ( [ 'resume' => 'CV', 'portfolio' => 'Portofolio' ] as $document_key => $document_label ) : ?>
                        <?php if ( $has_selected_applicant_document( $document_key ) ) : ?>
                            <a class="button daw-document-btn daw-document-btn--available" href="<?= esc_url( recruitment_get_public_url( 'applicant-file', [ 'candidate_id' => $selected_candidate['id'], 'document' => $document_key ] ) ) ?>" title="Download <?= esc_attr( strtolower( $document_label ) ) ?>"><span class="dashicons <?= 'resume' === $document_key ? 'dashicons-media-document' : 'dashicons-portfolio' ?>" aria-hidden="true"></span>Download <?= esc_html( $document_label ) ?></a>
                        <?php else : ?>
                            <span class="button daw-document-btn daw-document-btn--disabled" aria-disabled="true" <?= 'portfolio' !== $document_key ? 'title="' . esc_attr( $document_label . ' belum tersedia' ) . '"' : '' ?>><span class="dashicons <?= 'resume' === $document_key ? 'dashicons-media-document' : 'dashicons-portfolio' ?>" aria-hidden="true"></span>Download <?= esc_html( $document_label ) ?><?= 'portfolio' === $document_key ? '' : ' · Belum tersedia' ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ( 'online' === $psychotest_mode && $has_online_psychotest_data && '' !== $assessment_pdf_url ) : ?>
                        <a class="button daw-document-btn daw-document-btn--available" href="<?= esc_url( $assessment_pdf_url ) ?>" title="Download Laporan Psikotes"><span class="dashicons dashicons-pdf" aria-hidden="true"></span>Download Laporan Psikotes</a>
                    <?php elseif ( 'offline' === $psychotest_mode && $offline_scores_complete ) : ?>
                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                            <input type="hidden" name="action" value="daw_download_offline_psychotest_analysis">
                            <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                            <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                            <?php wp_nonce_field( 'daw_download_offline_psychotest_analysis_' . (int) $selected_candidate['id'] ); ?>
                            <button type="submit" class="button daw-document-btn daw-document-btn--available" title="Download Laporan Psikotes"><span class="dashicons dashicons-pdf" aria-hidden="true"></span>Download Laporan Psikotes</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div><?php endif; ?>

        <?php if ( ! empty( $selected_candidate['application_id'] ) ) : ?>
            <?php
            $attendance_time_result = isset( $_GET['attendance_time_result'] ) && is_scalar( $_GET['attendance_time_result'] )
                ? sanitize_key( wp_unslash( (string) $_GET['attendance_time_result'] ) )
                : '';
            ?>
            <?php if ( $email_confirmation_pending && ! $show_email_preview ) : ?><div class="notice notice-info inline"><p>Status sudah tersimpan tetapi email belum dikirim. <a href="<?= esc_url( add_query_arg( 'email_preview', '1' ) ) ?>">Buka kembali pratinjau email</a>.</p></div><?php endif; ?>
            <?php if ( is_array( $selected_attendance ) && ! empty( $selected_attendance['confirmed'] ) ) :
                $attendance_datetime_raw = (string) ( $selected_attendance['confirmed_at'] ?? '' );
                $attendance_datetime = '' !== $attendance_datetime_raw
                    ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $attendance_datetime_raw, wp_timezone() )
                    : false;
                $attendance_datetime_valid = $attendance_datetime instanceof DateTimeImmutable
                    && $attendance_datetime->format( 'Y-m-d H:i:s' ) === $attendance_datetime_raw;
                ?>
                <section class="daw-documents-panel daw-psychotest-attendance-edit" aria-labelledby="daw-psychotest-attendance-edit-title">
                    <h2 id="daw-psychotest-attendance-edit-title">Konfirmasi Kehadiran Psikotes</h2>
                    <?php if ( $attendance_datetime_valid ) : ?>
                        <p>Waktu konfirmasi saat ini: <strong><?= esc_html( wp_date( 'j F Y', $attendance_datetime->getTimestamp() ) . ' pukul ' . wp_date( 'H:i', $attendance_datetime->getTimestamp() ) ) ?></strong></p>
                        <p>Perubahan hanya untuk catatan waktu konfirmasi lamaran ini dan harus berada dalam rentang tanggal jadwal HR: <?= null !== $psychotest_attendance_window ? esc_html( $psychotest_attendance_window['start_date'] . ' sampai ' . $psychotest_attendance_window['end_date'] ) : 'jadwal tanggal belum lengkap atau tidak valid' ?>.</p>
                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" class="daw-psychotest-attendance__edit-form">
                            <input type="hidden" name="action" value="daw_update_psychotest_attendance_time">
                            <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                            <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                            <?php wp_nonce_field( 'daw_update_psychotest_attendance_time_' . (int) $selected_candidate['application_id'] . '_' . (int) $selected_candidate['id'] ); ?>
                            <?php if ( null !== $psychotest_attendance_window ) : ?>
                                <label for="daw-admin-psychotest-confirmed-date">Edit tanggal konfirmasi</label>
                                <input id="daw-admin-psychotest-confirmed-date" type="date" name="confirmed_date" min="<?= esc_attr( $psychotest_attendance_window['start_date'] ) ?>" max="<?= esc_attr( $psychotest_attendance_window['end_date'] ) ?>" value="<?= esc_attr( $attendance_datetime->format( 'Y-m-d' ) ) ?>" required>
                                <label for="daw-admin-psychotest-confirmed-time">Edit jam konfirmasi</label>
                                <input id="daw-admin-psychotest-confirmed-time" type="time" name="confirmed_time" value="<?= esc_attr( $attendance_datetime->format( 'H:i' ) ) ?>" required>
                                <button type="submit" class="button button-primary">Simpan Perubahan</button>
                            <?php endif; ?>
                        </form>
                    <?php else : ?>
                        <p class="notice notice-error inline">Waktu konfirmasi tidak dapat dibaca untuk diedit.</p>
                    <?php endif; ?>
                </section>
            <?php elseif ( $selected_attendance_lookup_failed ) : ?>
                <div class="notice notice-error inline"><p>Data konfirmasi psikotes belum dapat dimuat dari Oracle.</p></div>
            <?php endif; ?>
            <?php
            $raw_status = strtoupper( trim( (string) ( $selected_candidate['raw_status'] ?? 'SUBMITTED' ) ) );
            $current_stage_key = 'ADMINISTRASI';
            if ( in_array( $raw_status, [ 'PSIKOTES' ], true ) ) {
                $current_stage_key = 'PSIKOTES';
            } elseif ( in_array( $raw_status, [ 'INTERVIEW_HR' ], true ) ) {
                $current_stage_key = 'INTERVIEW_HR';
            } elseif ( in_array( $raw_status, [ 'INTERVIEW_USER' ], true ) ) {
                $current_stage_key = 'INTERVIEW_USER';
            } elseif ( in_array( $raw_status, [ 'FINAL', 'DITERIMA', 'DITOLAK' ], true ) ) {
                $current_stage_key = 'FINAL';
            }

            $stage_configs = [
                'ADMINISTRASI' => [
                    'pass_label'  => 'Lolos Seleksi Administrasi',
                    'fail_label'  => 'Tidak Lolos Seleksi Administrasi',
                    'default_nxt' => 'PSIKOTES',
                    'next_stages' => [
                        'PSIKOTES' => 'Psikotes (Tes Psikologi)',
                    ],
                ],
                'PSIKOTES' => [
                    'pass_label'  => 'Lolos Tes Psikologi',
                    'fail_label'  => 'Tidak Lolos Tes Psikologi',
                    'default_nxt' => 'INTERVIEW_HR',
                    'next_stages' => [
                        'INTERVIEW_HR' => 'Wawancara HR',
                    ],
                ],
                'INTERVIEW_HR' => [
                    'pass_label'  => 'Lolos Wawancara HR',
                    'fail_label'  => 'Tidak Lolos Wawancara HR',
                    'default_nxt' => 'INTERVIEW_USER',
                    'next_stages' => [
                        'INTERVIEW_USER' => 'Wawancara User (Departemen)',
                    ],
                ],
                'INTERVIEW_USER' => [
                    'pass_label'  => 'Lolos Wawancara User',
                    'fail_label'  => 'Tidak Lolos Wawancara User',
                    'default_nxt' => 'FINAL',
                    'next_stages' => [
                        'FINAL'    => 'Keputusan Akhir (Offering)',
                        'DITERIMA' => 'Diterima Bergabung Langsung',
                    ],
                ],
                'FINAL' => [
                    'pass_label'  => 'Diterima Bergabung di DAW (Offering)',
                    'fail_label'  => 'Tidak Lolos Seleksi Akhir (Ditolak)',
                    'default_nxt' => 'DITERIMA',
                    'next_stages' => [
                        'DITERIMA' => 'Diterima Bergabung (Offering Letter)',
                        'DITOLAK'  => 'Ditolak / Belum Memenuhi Syarat',
                    ],
                ],
            ];

            $cfg = $stage_configs[ $current_stage_key ] ?? $stage_configs['ADMINISTRASI'];
            ?>
            <?php if ( 'offline' === $psychotest_mode && ( 'PSIKOTES' === $current_stage_key || $has_offline_psychotest ) ) : ?>
            <section class="daw-documents-panel daw-offline-psychotest-section" style="margin-bottom:20px;border-top:3px solid #c8102e;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:10px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 style="margin:0;font-size:16px;color:#111827;">Input &amp; Nilai Psikotes (Offline)</h2>
                        <?php if ( $has_offline_psychotest ) : ?>
                            <span style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:700;">✓ Nilai Tersimpan</span>
                        <?php else : ?>
                            <span style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;">Belum Diinput</span>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <?php if ( $has_offline_psychotest ) : ?>
                            <button type="button" class="button" onclick="const f = document.getElementById('daw-offline-psychotest-form-box'); f.hidden = !f.hidden; this.textContent = f.hidden ? 'Edit / Perbarui Nilai' : 'Tutup Form Edit';">
                                Edit / Perbarui Nilai
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ( $has_offline_psychotest ) : ?>
                    <div class="daw-offline-score-display" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:16px;">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(130px, 1fr));gap:12px;margin-bottom:14px;">
                            <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #e2e8f0;text-align:center;">
                                <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Skor Total / Akhir</span>
                                <strong style="font-size:24px;color:#c8102e;"><?= esc_html( (string) $selected_offline_psychotest['score_total'] ) ?></strong>
                            </div>
                            <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #e2e8f0;text-align:center;">
                                <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Tes IQ</span>
                                <strong style="font-size:18px;color:#1e293b;"><?= esc_html( (string) ( $selected_offline_psychotest['score_iq'] ?: '—' ) ) ?></strong>
                            </div>
                            <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #e2e8f0;text-align:center;">
                                <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Tes Pauli</span>
                                <strong style="font-size:18px;color:#1e293b;"><?= esc_html( (string) ( $selected_offline_psychotest['score_pauli'] ?: '—' ) ) ?></strong>
                            </div>
                            <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #e2e8f0;text-align:center;">
                                <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Tipe DISC</span>
                                <strong style="font-size:18px;color:#1e293b;"><?= esc_html( (string) ( $selected_offline_psychotest['score_disc'] ?: '—' ) ) ?></strong>
                            </div>
                            <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #e2e8f0;text-align:center;">
                                <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Rekomendasi</span>
                                <?php
                                $rec = (string) ( $selected_offline_psychotest['recommendation'] ?? '' );
                                $rec_color = 'Disarankan' === $rec ? '#059669' : ( 'Tidak Disarankan' === $rec ? '#dc2626' : '#d97706' );
                                ?>
                                <strong style="font-size:14px;color:<?= esc_attr( $rec_color ) ?>;"><?= esc_html( $rec ?: '—' ) ?></strong>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:12px;color:#334155;border-top:1px dashed #cbd5e1;padding-top:10px;">
                            <div>
                                <strong>PAPI Kostick:</strong> <?= esc_html( (string) ( $selected_offline_psychotest['score_papi'] ?: 'Belum diisi' ) ) ?><br>
                                <strong>Tanggal Pelaksanaan:</strong> <?= esc_html( (string) ( $selected_offline_psychotest['test_date'] ?: '—' ) ) ?>
                            </div>
                            <div>
                                <strong>Evaluator HR:</strong> <?= esc_html( (string) ( $selected_offline_psychotest['evaluator'] ?: 'HR Recruitment' ) ) ?><br>
                                <strong>Catatan Evaluasi:</strong> <?= esc_html( (string) ( $selected_offline_psychotest['notes'] ?: 'Tidak ada catatan khusus.' ) ) ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="daw-offline-psychotest-form-box" <?= $has_offline_psychotest ? 'hidden' : '' ?> style="background:#fafafa;border:1px solid #e5e7eb;border-radius:8px;padding:18px;">
                    <p style="margin:0 0 14px;font-size:13px;color:#4b5563;">
                        Masukkan nilai hasil pelaksanaan psikotes offline pelamar. Nilai ini akan otomatis terhubung ke database Oracle, hasil tahapan profil pelamar, laporan hasil psikotes HR, serta akun User Department.
                    </p>
                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                        <input type="hidden" name="action" value="daw_save_offline_psychotest">
                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                        <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                        <?php wp_nonce_field( 'daw_save_offline_psychotest_' . (int) $selected_candidate['id'] ); ?>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:14px;">
                            <div>
                                <label style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:4px;">
                                    Skor Total / Nilai Akhir Psikotes <span style="color:#dc2626;">*</span>
                                </label>
                                <input type="number" step="any" name="total_score" value="<?= esc_attr( (string) ( $selected_offline_psychotest['score_total'] ?? '' ) ) ?>" placeholder="Contoh: 85 atau 115" required style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;font-weight:600;">
                                <small style="color:#6b7280;font-size:11px;">Skor utama yang dibaca oleh sistem dan User Department.</small>
                            </div>
                            <div>
                                <label style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:4px;">
                                    Tanggal Pelaksanaan Tes Offline
                                </label>
                                <input type="date" name="test_date" value="<?= esc_attr( (string) ( $selected_offline_psychotest['test_date'] ?? current_time( 'Y-m-d' ) ) ) ?>" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:14px;">
                            <div>
                                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Nilai IQ</label>
                                <input type="text" name="score_iq" value="<?= esc_attr( (string) ( $selected_offline_psychotest['score_iq'] ?? '' ) ) ?>" placeholder="Contoh: 110" style="width:100%;height:36px;padding:4px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                            </div>
                            <div>
                                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Nilai Pauli</label>
                                <input type="text" name="score_pauli" value="<?= esc_attr( (string) ( $selected_offline_psychotest['score_pauli'] ?? '' ) ) ?>" placeholder="Contoh: 80 / Baik" style="width:100%;height:36px;padding:4px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                            </div>
                            <div>
                                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Tipe DISC</label>
                                <select name="score_disc" style="width:100%;height:36px;padding:4px 8px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                                    <option value="">-- Pilih Tipe --</option>
                                    <?php foreach ( [ 'Dominance (D)', 'Influence (I)', 'Steadiness (S)', 'Compliance (C)', 'D-I', 'D-C', 'I-S', 'S-C' ] as $disc_opt ) : ?>
                                        <option value="<?= esc_attr( $disc_opt ) ?>" <?= ( ( $selected_offline_psychotest['score_disc'] ?? '' ) === $disc_opt ) ? 'selected' : '' ?>><?= esc_html( $disc_opt ) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Rekomendasi HR</label>
                                <select name="recommendation" style="width:100%;height:36px;padding:4px 8px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                                    <option value="">-- Pilih --</option>
                                    <?php foreach ( [ 'Disarankan', 'Dipertimbangkan', 'Tidak Disarankan' ] as $rec_opt ) : ?>
                                        <option value="<?= esc_attr( $rec_opt ) ?>" <?= ( ( $selected_offline_psychotest['recommendation'] ?? '' ) === $rec_opt ) ? 'selected' : '' ?>><?= esc_html( $rec_opt ) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div style="margin-bottom:14px;">
                            <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Hasil PAPI Kostick (Kepribadian Kerja)</label>
                            <input type="text" name="score_papi" value="<?= esc_attr( (string) ( $selected_offline_psychotest['score_papi'] ?? '' ) ) ?>" placeholder="Contoh: Peran kepemimpinan tinggi, patuh aturan, orientasi kerja tim" style="width:100%;height:36px;padding:4px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                        </div>

                        <div style="margin-bottom:14px;">
                            <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Catatan &amp; Evaluasi Psikotes Offline</label>
                            <textarea name="notes" rows="2" placeholder="Catatan khusus dari hasil observasi atau evaluasi psikotes..." style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;"><?= esc_textarea( (string) ( $selected_offline_psychotest['notes'] ?? '' ) ) ?></textarea>
                        </div>

                        <button type="submit" class="button button-primary" style="background:#059669;border-color:#047857;padding:6px 18px;font-weight:600;">
                            ✓ <?= $has_offline_psychotest ? 'Perbarui Nilai Psikotes' : 'Simpan Nilai Psikotes (Offline)' ?>
                        </button>
                    </form>
                </div>
            </section>
            <?php elseif ( 'conflict' === $psychotest_mode ) : ?>
                <div class="notice notice-error inline" role="alert"><p>Data psikotes online dan offline terdeteksi bersamaan untuk lamaran ini. Input nilai manual dinonaktifkan sampai data diperiksa.</p></div>
            <?php elseif ( 'unknown' === $psychotest_mode && 'PSIKOTES' === $current_stage_key ) : ?>
                <div class="notice notice-warning inline" role="status"><p>Metode psikotes belum dapat dipastikan. Periksa pengaturan psikotes dan data kehadiran sebelum memasukkan nilai manual.</p></div>
            <?php endif; ?>
            <?php
            if ( empty( $selected_vacancy_department_accounts ) ) {
                unset( $cfg['next_stages']['INTERVIEW_USER'] );
                if ( ! isset( $cfg['next_stages'][ $cfg['default_nxt'] ] ) ) {
                    $cfg['default_nxt'] = (string) array_key_first( $cfg['next_stages'] );
                }
            }
            ?>
            <?php if ( 'INTERVIEW_USER' === $current_stage_key ) : ?>
                <?php if ( $selected_hr_user_interview_route ) : ?>
                    <section class="daw-documents-panel daw-application-decision">
                        <h2>Wawancara User oleh Admin HR</h2>
                        <div class="notice notice-success inline"><p>Departemen tujuan: <strong><?= esc_html( $selected_candidate['assigned_department'] ?: 'Belum diatur' ) ?></strong>. Pewawancara yang ditetapkan: <strong><?= esc_html( $selected_candidate['department_account_name'] ) ?></strong> (Admin HR). Akun ini tidak diperlakukan sebagai akun User Department.</p></div>
                        <p>Pengelolaan dan penyimpanan hasil wawancara dilakukan oleh Admin HR yang ditugaskan melalui menu Wawancara User.</p>
                    </section>
                <?php elseif ( 'LOLOS' !== strtoupper( trim( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ) ) : ?>
                    <div class="notice notice-error inline" role="alert"><p>Data hasil Wawancara HR tidak sesuai dengan tahap kandidat. Periksa hasil HR sebelum membuat penugasan.</p></div>
                <?php elseif ( empty( $selected_department_accounts ) ) : ?>
                    <div class="notice notice-error inline" role="alert"><p>Belum ada akun User Department aktif di departemen mana pun. Aktifkan atau buat akun sebelum menugaskan kandidat.</p></div>
                <?php else : ?>
                    <section class="daw-documents-panel daw-application-decision">
                        <h2>Penugasan Wawancara User</h2>
                        <?php if ( $selected_assignment_is_valid ) : ?>
                            <div class="notice notice-success inline"><p>Departemen lowongan: <strong><?= esc_html( $selected_candidate['department'] ) ?></strong>. Penempatan saat ini: <strong><?= esc_html( $selected_candidate['assigned_department'] ) ?></strong> — <?= esc_html( $selected_candidate['department_account_name'] ) ?>.</p></div>
                            <p>Anda dapat mengganti departemen penempatan atau pewawancara jika diperlukan. Perubahan harus disertai alasan.</p>
                        <?php else : ?>
                            <p>Kandidat ini sudah berada di tahap Wawancara User, tetapi penugasannya belum lengkap. Pilih departemen penempatan dan akun aktif.</p>
                        <?php endif; ?>
                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" data-assignment-form>
                            <input type="hidden" name="action" value="daw_assign_user_department">
                            <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                            <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                            <?php wp_nonce_field( 'daw_assign_user_department_' . (int) $selected_candidate['application_id'] ); ?>
                            <p><label>Departemen Lowongan<br>
                                <input type="text" value="<?= esc_attr( $selected_candidate['department'] ) ?>" readonly style="width:100%;max-width:520px;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;background:#f8fafc;">
                            </label></p>
                            <p><label>Departemen Penempatan<br>
                                <select name="department_id" data-assignment-department required style="width:100%;max-width:520px;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;">
                                    <option value="">Pilih departemen...</option>
                                    <?php foreach ( $assignment_departments as $department_id => $department_name ) : ?>
                                        <option value="<?= esc_attr( $department_id ) ?>" <?= selected( $selected_assignment_department_id, (string) $department_id, false ) ?>><?= esc_html( $department_name ) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label></p>
                            <p><label>Penanggung jawab User Department<br>
                                <select name="department_account_id" data-assignment-account required style="width:100%;max-width:520px;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;">
                                    <option value="">Pilih akun aktif...</option>
                                    <?php foreach ( $selected_department_accounts as $account ) : ?>
                                        <option value="<?= esc_attr( (string) $account['id'] ) ?>" data-department-id="<?= esc_attr( (string) ( $account['department_id'] ?? '' ) ) ?>" <?= (string) $account['id'] === (string) ( $selected_candidate['department_account_id'] ?? '' ) ? 'selected' : '' ?>><?= esc_html( (string) $account['full_name'] . ' — ' . (string) $account['department'] . ' (' . (string) $account['username'] . ')' ) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label></p>
                            <p><label>Alasan penugasan / perubahan<br>
                                <textarea name="reason" rows="2" maxlength="1000" required style="width:100%;max-width:520px;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;" placeholder="Contoh: pewawancara sebelumnya berhalangan..."></textarea>
                            </label></p>
                            <button type="submit" class="button button-primary">Tugaskan ke User Department</button>
                        </form>
                        <script>
                        document.querySelectorAll('[data-assignment-form]').forEach((form) => {
                            const departmentSelect = form.querySelector('[data-assignment-department]');
                            const accountSelect = form.querySelector('[data-assignment-account]');
                            if (!departmentSelect || !accountSelect) return;
                            const filterAccounts = () => {
                                Array.from(accountSelect.options).forEach((option) => {
                                    if (!option.dataset.departmentId) return;
                                    const matches = option.dataset.departmentId === departmentSelect.value;
                                    option.hidden = !matches;
                                    option.disabled = !matches;
                                });
                                if (accountSelect.selectedOptions[0]?.dataset.departmentId !== departmentSelect.value) {
                                    accountSelect.value = '';
                                }
                            };
                            departmentSelect.addEventListener('change', filterAccounts);
                            filterAccounts();
                        });
                        </script>
                        <?php if ( $assignment_history_error ) : ?>
                            <div class="notice notice-warning inline" role="status"><p>Riwayat perubahan belum dapat dimuat. Terapkan migrasi Oracle 024 sebelum menggunakan pencatatan pengalihan.</p></div>
                        <?php elseif ( ! empty( $assignment_history ) ) : ?>
                            <h3>Riwayat Perubahan Penugasan</h3>
                            <ul>
                                <?php foreach ( $assignment_history as $entry ) : ?>
                                    <li><strong><?= esc_html( (string) ( $entry['changed_at'] ?? '' ) ) ?></strong> · <?= esc_html( (string) ( $entry['changed_by'] ?? 'HR' ) ) ?>: <?= esc_html( (string) ( $entry['old_department'] ?: 'Belum ditugaskan' ) ) ?> / <?= esc_html( (string) ( $entry['old_account'] ?: '—' ) ) ?> → <?= esc_html( (string) ( $entry['new_department'] ?? '' ) ) ?> / <?= esc_html( (string) ( $entry['new_account'] ?? '' ) ) ?>. Alasan: <?= esc_html( (string) ( $entry['reason'] ?? '' ) ) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            <?php endif;             ?>
            <?php if ( in_array( $current_stage_key, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) ) : ?>
                <section class="daw-documents-panel daw-application-decision" style="margin-bottom:16px;">
                    <h2><?= 'INTERVIEW_HR' === $current_stage_key ? 'Wawancara HR' : 'Wawancara User' ?></h2>
                    <p><?= 'INTERVIEW_HR' === $current_stage_key
                        ? 'Simpan hasil dan teruskan kandidat ke User Department melalui halaman Wawancara HR.'
                        : 'Kandidat sudah berada di antrean User Department. Hasilnya dapat ditinjau HR setelah departemen mengirim penilaian.' ?></p>
                    <?php if ( 'INTERVIEW_HR' === $current_stage_key ) : ?>
                        <a class="button button-primary" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-hr-interview', 'application_id' => (int) $selected_candidate['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">Buka Wawancara HR</a>
                    <?php else : ?>
                        <a class="button button-primary" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-user-interview', 'view' => 'results', 'application_id' => (int) $selected_candidate['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">Lihat Hasil Wawancara User</a>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ( ! in_array( $raw_status, [ 'DITERIMA', 'DITOLAK' ], true ) ) : ?>
            <section class="daw-documents-panel daw-application-decision">
                <h2>Perbarui Status Lamaran</h2>
                <?php if ( 'success' === sanitize_key( wp_unslash( $_GET['pauli_reset'] ?? '' ) ) ) : ?>
                    <div class="notice notice-success inline" role="status"><p>Hasil Pauli untuk lamaran ini sudah direset. Kandidat dapat mengerjakan ulang Pauli.</p></div>
                <?php endif; ?>
                <?php if (
                    'PSIKOTES' === $current_stage_key
                    && 'online' === $psychotest_mode
                    && $has_online_psychotest_data
                    && 'completed' === ( $online_psychotest_completion_statuses['pauli'] ?? '' )
                    && ( current_user_can( 'manage_recruitment' ) || current_user_can( 'manage_options' ) )
                ) : ?>
                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="margin:0 0 16px;padding:12px;border:1px solid #fecaca;border-radius:8px;background:#fff7f7;" onsubmit="return confirm('Reset hanya hasil dan jawaban Pauli pada lamaran ini? Tes IQ dan tes lain tidak akan diubah.')">
                        <input type="hidden" name="action" value="daw_reset_pauli_assessment">
                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                        <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                        <?php wp_nonce_field( 'daw_reset_pauli_assessment_' . (int) $selected_candidate['id'] . '_' . (int) $selected_candidate['application_id'] ); ?>
                        <p style="margin:0 0 8px;">Reset akan menghapus hasil Pauli lama khusus lamaran ini agar nilainya tidak tercampur dengan tes ulang. Tes IQ dan tes lainnya tidak berubah.</p>
                        <button type="submit" class="button button-secondary">Reset Hasil Tes Pauli</button>
                    </form>
                <?php endif; ?>
                <div class="daw-application-decision__current" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                    <div>
                        <span style="font-size:12px;color:#6b7280;display:block;">Tahap Seleksi Saat Ini</span>
                        <strong style="font-size:16px;color:#111827;"><?= esc_html( $selected_candidate['stage'] ) ?></strong>
                    </div>
                    <div>
                        <span class="daw-status-badge daw-status-badge--<?= esc_attr( $selected_candidate['status_key'] ) ?>"><?= esc_html( $selected_candidate['status_label'] ) ?></span>
                    </div>
                </div>

                <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" class="daw-application-decision__form" data-administrative-decision-form data-action-confirm data-confirm-candidate="<?= esc_attr( $selected_candidate['name'] ) ?>" data-confirm-vacancy="<?= esc_attr( $selected_candidate['position'] ) ?>" data-confirm-stage="<?= esc_attr( $selected_candidate['stage'] ?? $current_stage_key ) ?>" data-confirm-pass-label="<?= esc_attr( $cfg['pass_label'] ) ?>" data-confirm-fail-label="<?= esc_attr( $cfg['fail_label'] ) ?>">
                    <input type="hidden" name="action" value="daw_update_application_status">
                    <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                    <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                    <input type="hidden" name="current_stage" value="<?= esc_attr( $current_stage_key ) ?>">
                    <?php wp_nonce_field( 'daw_update_application_status_' . (int) $selected_candidate['application_id'] ); ?>

                    <p class="daw-application-decision__field"><label>Hasil Keputusan Seleksi<br>
                        <select name="administrative_result" id="daw-selection-decision-select" required style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                            <option value="">Pilih keputusan untuk tahap ini</option>
                            <option value="passed"><?= esc_html( $cfg['pass_label'] ) ?></option>
                            <option value="failed"><?= esc_html( $cfg['fail_label'] ) ?></option>
                        </select>
                    </label></p>

                    <p class="daw-application-decision__field" data-administrative-next-stage hidden><label>Tahap Berikutnya<br>
                        <select name="next_stage" id="daw-selection-next-stage-select" disabled style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                            <option value="">Pilih tahap berikutnya</option>
                            <?php foreach ( $cfg['next_stages'] as $stg_val => $stg_lbl ) : ?>
                                <option value="<?= esc_attr( $stg_val ) ?>" <?= $stg_val === $cfg['default_nxt'] ? 'selected' : '' ?>>
                                    <?= esc_html( $stg_lbl ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label></p>

                    <?php if ( isset( $cfg['next_stages']['INTERVIEW_USER'] ) && ! empty( $selected_vacancy_department_accounts ) ) : ?>
                        <p class="daw-application-decision__field" data-user-department-assignment hidden><label>Akun User Department tujuan<br>
                            <select name="department_account_id" disabled style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                                <option value="">Pilih akun User Department</option>
                                <?php foreach ( $selected_vacancy_department_accounts as $account ) : ?>
                                    <option value="<?= esc_attr( (string) $account['id'] ) ?>" <?= (string) $account['id'] === (string) ( $selected_candidate['department_account_id'] ?? '' ) ? 'selected' : '' ?>><?= esc_html( (string) $account['full_name'] . ' — ' . (string) $account['username'] ) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label></p>
                    <?php elseif ( in_array( $current_stage_key, [ 'ADMINISTRASI', 'PSIKOTES', 'INTERVIEW_HR' ], true ) && empty( $selected_vacancy_department_accounts ) ) : ?>
                        <div class="notice notice-error inline" role="alert"><p>Penugasan Wawancara User tidak tersedia karena belum ada akun aktif untuk departemen lowongan ini.</p></div>
                    <?php endif; ?>

                    <p class="daw-application-decision__field daw-application-decision__field--note"><label>Catatan untuk pelamar (opsional)<br>
                        <textarea name="note" rows="2" placeholder="Tulis catatan jika ada..." style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;"></textarea>
                    </label></p>

                    <button type="submit" class="button button-primary daw-application-decision__submit" style="background:#c8102e;border-color:#b00e28;color:#fff;padding:8px 20px;font-weight:600;border-radius:6px;cursor:pointer;">
                        Simpan Status &amp; Siapkan Email
                    </button>
                </form>
            </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ( $show_email_preview ) : ?>
            <div class="daw-email-confirmation" role="presentation">
                <section class="daw-email-confirmation__dialog" role="dialog" aria-modal="true" aria-labelledby="daw-email-confirmation-title" tabindex="-1" style="max-width:700px;max-height:92vh;display:flex;flex-direction:column;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);">
                    <div class="daw-email-confirmation__header" style="padding:18px 24px 12px;border-bottom:1px solid #e5e7eb;">
                        <div>
                            <span class="daw-email-confirmation__eyebrow" style="color:#059669;font-weight:700;font-size:11px;letter-spacing:0.5px;">STATUS SUDAH TERSIMPAN</span>
                            <h2 id="daw-email-confirmation-title" style="margin:4px 0 6px;font-size:20px;font-weight:700;color:#111827;">Konfirmasi email pelamar</h2>
                            <p style="margin:0;font-size:13px;color:#6b7280;">Periksa template dan sesuaikan pesan jika diperlukan. Email hanya dikirim setelah Anda menekan tombol ACC.</p>
                        </div>
                        <a class="daw-email-confirmation__close" href="<?= esc_url( remove_query_arg( [ 'email_preview', 'status_updated' ] ) ) ?>" aria-label="Tutup pratinjau email" style="font-size:24px;text-decoration:none;color:#9ca3af;line-height:1;">&times;</a>
                    </div>

                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" id="daw-status-email-form" style="display:flex;flex-direction:column;flex:1;min-height:0;margin:0;">
                        <input type="hidden" name="action" value="daw_send_application_status_email">
                        <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                        <?php wp_nonce_field( 'daw_send_application_status_email_' . (int) $selected_candidate['application_id'] . '_' . (int) $selected_candidate['id'] ); ?>

                        <div style="padding:18px 24px;overflow-y:auto;flex:1;">
                            <div class="daw-email-confirmation__recipient" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;margin-bottom:16px;">
                                <label for="daw-modal-recipient-input" style="font-size:11px;color:#374151;display:block;text-transform:uppercase;font-weight:700;letter-spacing:0.5px;margin-bottom:6px;">
                                    Email Penerima / Tujuan *
                                </label>
                                <input type="email" id="daw-modal-recipient-input" name="recipient_email" value="<?= esc_attr( $email_recipient ) ?>" required style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;color:#111827;background:#fff;">
                                <small style="display:block;color:#6b7280;font-size:11px;margin-top:4px;">Pastikan email penerima benar. Anda dapat mengedit alamat email tujuan pengiriman di sini.</small>
                            </div>

                            <div style="margin-bottom:14px;">
                                <label for="daw-modal-template-select" style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:5px;">
                                    Template Email (dari Email Recruitment)
                                </label>
                                <select id="daw-modal-template-select" name="selected_template_id" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;background:#fff;">
                                    <?php foreach ( $prepared_templates as $tid => $tpl ) : ?>
                                        <option value="<?= esc_attr( $tid ) ?>" <?= $tid === $default_template_id ? 'selected' : '' ?>>
                                            [<?= esc_html( strtoupper( $tpl['category'] ) ) ?>] <?= esc_html( $tpl['title'] ) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div style="margin-bottom:14px;">
                                <label for="daw-modal-email-subject" style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:5px;">
                                    Subjek Email
                                </label>
                                <input type="text" id="daw-modal-email-subject" name="email_subject" value="<?= esc_attr( $initial_subject ) ?>" required style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;">
                            </div>

                            <div style="margin-bottom:14px;">
                                <label for="daw-modal-email-body" style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:5px;">
                                    Isi Pesan Email
                                </label>
                                <textarea id="daw-modal-email-body" name="email_body" rows="6" required style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;line-height:1.6;resize:vertical;"><?= esc_textarea( $initial_body ) ?></textarea>
                            </div>

                            <div style="margin-bottom:8px;">
                                <span style="display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:5px;">Pratinjau Tampilan Email:</span>
                                <iframe id="daw-status-preview-frame" class="daw-email-confirmation__preview" title="Pratinjau isi email pembaruan status" sandbox="" srcdoc="<?= esc_attr( $email_preview_html ) ?>" style="width:100%;height:190px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;"></iframe>
                            </div>
                        </div>

                        <div class="daw-email-confirmation__actions" style="padding:14px 24px;border-top:1px solid #e5e7eb;background:#f9fafb;display:flex;justify-content:flex-end;gap:12px;align-items:center;">
                            <a class="button daw-email-confirmation__cancel" href="<?= esc_url( remove_query_arg( [ 'email_preview', 'status_updated' ] ) ) ?>" style="border-radius:6px;padding:8px 18px;font-size:13px;text-decoration:none;color:#4b5563;border:1px solid #d1d5db;background:#fff;">Nanti saja</a>
                            <button type="submit" id="daw-status-email-submit-btn" class="button button-primary daw-email-confirmation__approve" style="background:#2563eb;border-color:#1d4ed8;padding:8px 22px;font-weight:600;color:#fff;border-radius:6px;cursor:pointer;font-size:13px;">
                                ACC &amp; Kirim Status Terbaru
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <script>
            (function() {
                const templates = <?= wp_json_encode( $prepared_templates ) ?>;
                const select = document.getElementById('daw-modal-template-select');
                const subjInput = document.getElementById('daw-modal-email-subject');
                const bodyInput = document.getElementById('daw-modal-email-body');
                const frame = document.getElementById('daw-status-preview-frame');
                const form = document.getElementById('daw-status-email-form');
                const submitBtn = document.getElementById('daw-status-email-submit-btn');
                const trackingUrl = <?= wp_json_encode( home_url( '/career/?recruitment_page=applicant-tracking' ) ) ?>;
                const stageBadge = <?= wp_json_encode( (string) ( $pending_email_status ?: ( $selected_candidate['raw_status'] ?? '' ) ) ) ?>;

                if (form && submitBtn) {
                    form.addEventListener('submit', function() {
                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Mengirim email...';
                    });
                }

                function escapeHtml(str) {
                    return (str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                }

                function buildPreviewHtml(subject, body) {
                    const bodyLines = escapeHtml(body).replace(/\n/g, '<br>');
                    let badgeHtml = '';
                    if (stageBadge) {
                        badgeHtml = '<div style="margin-bottom:20px;padding:12px 16px;background:#fef2f2;border-left:4px solid #c8102e;border-radius:6px;"><span style="font-size:12px;font-weight:700;color:#c8102e;text-transform:uppercase;">Status Lamaran:</span> <strong style="font-size:14px;color:#111827;">' + escapeHtml(stageBadge) + '</strong></div>';
                    }
                    return '<!doctype html><html lang="id"><body style="margin:0;padding:24px 16px;background:#f3f4f6;font-family:Arial,sans-serif;"><table style="width:100%;max-width:580px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;"><tr><td style="padding:16px 22px;background:#c8102e;color:#fff;font-weight:800;font-size:16px;">DAW <span style="font-weight:400;font-size:13px;color:#fee2e2;">| REKRUTMEN</span></td></tr><tr><td style="padding:24px 22px 18px;">' + badgeHtml + '<div style="font-size:13px;line-height:1.6;color:#374151;">' + bodyLines + '</div><div style="margin-top:20px;text-align:center;"><a href="' + trackingUrl + '" style="display:inline-block;background:#c8102e;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;">Masuk ke Tracking Lamaran</a></div></td></tr><tr><td style="padding:14px 22px;background:#f9fafb;border-top:1px solid #e5e7eb;font-size:11px;color:#6b7280;">PT Daya Adicipta Wisesa &bull; Rekrutmen Resmi</td></tr></table></body></html>';
                }

                if (select) {
                    select.addEventListener('change', function() {
                        const chosen = templates[this.value];
                        if (chosen) {
                            if (subjInput) subjInput.value = chosen.subject;
                            if (bodyInput) bodyInput.value = chosen.body;
                            if (frame) frame.srcdoc = buildPreviewHtml(chosen.subject, chosen.body);
                        }
                    });
                }

                if (bodyInput && frame) {
                    bodyInput.addEventListener('input', function() {
                        frame.srcdoc = buildPreviewHtml(subjInput ? subjInput.value : '', this.value);
                    });
                }
            })();
            </script>
        <?php endif; ?>

        <?php if ( ! $is_active_candidate_detail ) : ?>
        <section class="daw-applicant-downloads daw-applicant-downloads--compact" aria-label="Unduh dokumen pelamar">
            <h2 class="daw-applicant-downloads__title">Unduh Dokumen</h2>
            <div class="daw-documents-panel__actions">
                <?php if ( $selected_profile ) : ?>
                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                        <input type="hidden" name="action" value="daw_download_applicant_profile">
                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                        <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                        <?php wp_nonce_field( 'daw_download_applicant_profile_' . (int) $selected_candidate['id'] ); ?>
                        <button type="submit" class="button daw-document-btn daw-document-btn--available" title="Download Profil Pelamar"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>Download Profil Pelamar</button>
                    </form>
                <?php else : ?>
                    <span class="button daw-document-btn daw-document-btn--disabled" aria-disabled="true"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>Download Profil Pelamar · Belum tersedia</span>
                <?php endif; ?>
                <?php foreach ( [ 'resume' => 'CV', 'portfolio' => 'Portofolio' ] as $document_key => $document_label ) : ?>
                    <?php if ( $has_selected_applicant_document( $document_key ) ) : ?>
                        <a class="button daw-document-btn daw-document-btn--available" href="<?= esc_url( recruitment_get_public_url( 'applicant-file', [ 'candidate_id' => $selected_candidate['id'], 'document' => $document_key ] ) ) ?>" title="Download <?= esc_attr( strtolower( $document_label ) ) ?>"><span class="dashicons <?= 'resume' === $document_key ? 'dashicons-media-document' : 'dashicons-portfolio' ?>" aria-hidden="true"></span>Download <?= esc_html( $document_label ) ?></a>
                    <?php else : ?>
                        <span class="button daw-document-btn daw-document-btn--disabled" aria-disabled="true" <?= 'portfolio' !== $document_key ? 'title="' . esc_attr( $document_label . ' belum tersedia' ) . '"' : '' ?>><span class="dashicons <?= 'resume' === $document_key ? 'dashicons-media-document' : 'dashicons-portfolio' ?>" aria-hidden="true"></span>Download <?= esc_html( $document_label ) ?><?= 'portfolio' === $document_key ? '' : ' · Belum tersedia' ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ( 'online' === $psychotest_mode && $has_online_psychotest_data && '' !== $assessment_pdf_url ) : ?>
                    <a class="button daw-document-btn daw-document-btn--available" href="<?= esc_url( $assessment_pdf_url ) ?>" title="Download Laporan Psikotes"><span class="dashicons dashicons-pdf" aria-hidden="true"></span>Download Laporan Psikotes</a>
                <?php elseif ( 'offline' === $psychotest_mode && $offline_scores_complete ) : ?>
                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                        <input type="hidden" name="action" value="daw_download_offline_psychotest_analysis">
                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (int) $selected_candidate['id'] ) ?>">
                        <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                        <?php wp_nonce_field( 'daw_download_offline_psychotest_analysis_' . (int) $selected_candidate['id'] ); ?>
                        <button type="submit" class="button daw-document-btn daw-document-btn--available" title="Download Laporan Psikotes"><span class="dashicons dashicons-pdf" aria-hidden="true"></span>Download Laporan Psikotes</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="daw-applicant-detail-tabs" data-applicant-tabs>
            <div class="daw-applicant-detail-tabs__nav" role="tablist" aria-label="Detail kandidat">
                <?php foreach ( $detail_tabs as $index => $tab ) : ?>
                    <button
                        type="button"
                        class="daw-applicant-detail-tabs__tab <?= 0 === $index ? 'is-active' : '' ?>"
                        data-applicant-tab="<?= esc_attr( $tab['id'] ) ?>"
                        role="tab"
                        aria-selected="<?= 0 === $index ? 'true' : 'false' ?>"
                    >
                        <?= esc_html( $tab['label'] ) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="daw-applicant-detail-tabs__content">
                <div class="daw-applicant-detail-panel is-active" data-applicant-panel="data-diri" role="tabpanel">
                    <div class="daw-detail-grid">
                        <?php foreach ( $detail_fields as $field ) : ?>
                            <div class="daw-detail-field">
                                <span><?= esc_html( $field['label'] ) ?></span>
                                <strong><?= esc_html( $field['value'] ) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if ( in_array( 'psikotes', array_column( $detail_tabs, 'id' ), true ) ) : ?>
                <div class="daw-applicant-detail-panel" data-applicant-panel="psikotes" role="tabpanel" hidden>
                    <?php
                    $has_online_data = $has_online_psychotest_data;
                    ?>
                    <?php if ( 'conflict' === $psychotest_mode ) : ?>
                        <div class="notice notice-error inline" role="alert"><p>Data online dan offline tercatat pada lamaran yang sama. Nilai tidak ditampilkan sebagai satu metode; periksa sumber data sebelum mengambil keputusan.</p></div>
                    <?php endif; ?>
                    <?php if ( $has_online_data || $has_offline_psychotest || ! empty( $selected_candidate['psychotest_score'] ) ) : ?>
                        <?php if ( $has_online_data ) : ?>
                            <div class="daw-profile__table-wrap" style="margin-bottom:24px;border:1px solid #10b981;border-radius:8px;padding:16px;background:#f0fdf4;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
                                    <div>
                                        <h3 style="font-size:16px; margin:0 0 4px; font-weight:700;color:#065f46;">📊 Hasil Evaluasi Psikotes Online</h3>
                                        <p style="margin:0;font-size:13px;color:#047857;">Perhitungan otomatis sistem: skor, akurasi jawaban benar/salah, estimasi IQ, dan profil kepribadian.</p>
                                    </div>
                                    <?php if ( '' !== $assessment_pdf_url ) : ?>
                                        <a href="<?= esc_url( $assessment_pdf_url ) ?>" class="button button-primary" style="background:#059669;border-color:#047857;padding:6px 14px;font-weight:600;font-size:12px;">
                                            Unduh Laporan Assesment
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(130px, 1fr));gap:12px;margin-bottom:12px;">
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Skor Total</span>
                                        <strong style="font-size:24px;color:#059669;"><?= esc_html( (string) $selected_psychotest_breakdown['total_score'] ) ?></strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Jawaban Benar</span>
                                        <strong style="font-size:24px;color:#10b981;"><?= esc_html( (string) $selected_psychotest_breakdown['total_correct'] ) ?></strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Jawaban Salah</span>
                                        <strong style="font-size:24px;color:#ef4444;"><?= esc_html( (string) $selected_psychotest_breakdown['total_wrong'] ) ?></strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Tingkat Akurasi</span>
                                        <strong style="font-size:24px;color:#0284c7;"><?= esc_html( (string) $selected_psychotest_breakdown['accuracy'] ) ?>%</strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Estimasi IQ (TIKI)</span>
                                        <strong style="font-size:24px;color:#7c3aed;"><?= esc_html( (string) $selected_psychotest_breakdown['score_iq'] ) ?></strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Soal Terjawab / Bank</span>
                                        <strong style="font-size:24px;color:#0f172a;"><?= esc_html( (string) $selected_psychotest_breakdown['total_answered'] ) ?> <span style="font-size:14px;color:#64748b;font-weight:600;">/ <?= esc_html( (string) $selected_psychotest_breakdown['total_questions'] ) ?></span></strong>
                                    </div>
                                    <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #d1fae5;text-align:center;">
                                        <span style="display:block;font-size:11px;color:#64748b;text-transform:uppercase;font-weight:700;">Rekomendasi</span>
                                        <span style="display:inline-block;margin-top:6px;font-weight:700;font-size:13px;color:<?= 'Disarankan' === $selected_psychotest_breakdown['recommendation'] ? '#059669' : '#dc2626' ?>;">
                                            <?= esc_html( $selected_psychotest_breakdown['recommendation'] ) ?>
                                        </span>
                                    </div>
                                </div>
                                <div style="background:#fff;padding:10px 14px;border-radius:6px;border:1px solid #d1fae5;font-size:13px;">
                                    <strong>Profil DISC:</strong> <?= esc_html( '' !== (string) ( $selected_psychotest_breakdown['disc_type'] ?? '' ) ? $selected_psychotest_breakdown['disc_type'] : '— (Belum Mengikuti Tes DISC)' ) ?>
                                </div>
                                <?php if ( ! empty( $selected_psychotest_breakdown['score_pauli'] ) || ! empty( $selected_psychotest_breakdown['score_papi'] ) ) : ?>
                                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:12px;margin-top:12px;">
                                        <?php if ( ! empty( $selected_psychotest_breakdown['score_pauli'] ) ) : ?>
                                            <div style="background:#fff;padding:10px 14px;border-radius:6px;border:1px solid #d1fae5;font-size:13px;">
                                                <strong>Hasil Tes Pauli:</strong> <?= esc_html( $selected_psychotest_breakdown['score_pauli'] ) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $selected_psychotest_breakdown['score_papi'] ) ) : ?>
                                            <div style="background:#fff;padding:10px 14px;border-radius:6px;border:1px solid #d1fae5;font-size:13px;">
                                                <strong>Hasil PAPI Kostick:</strong> <?= esc_html( $selected_psychotest_breakdown['score_papi'] ) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ( $has_offline_psychotest ) : ?>
                            <div class="daw-profile__table-wrap" style="margin-bottom:24px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:10px;">
                                    <h3 style="font-size:16px; margin:0; font-weight:600;">Hasil Tes Psikologi / Psikotes (Input Manual HR)</h3>
                                    <?php if ( $offline_scores_complete ) : ?>
                                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="margin:0;">
                                            <input type="hidden" name="action" value="daw_download_offline_psychotest_analysis">
                                            <input type="hidden" name="candidate_id" value="<?= esc_attr( $cand_kandidat_id ) ?>">
                                            <input type="hidden" name="application_id" value="<?= esc_attr( (int) $selected_candidate['application_id'] ) ?>">
                                            <?php wp_nonce_field( 'daw_download_offline_psychotest_analysis_' . $cand_kandidat_id ); ?>
                                            <button type="submit" class="button" style="background:#4b5563;color:#fff;border-color:#374151;">
                                                📄 Unduh Dokumen Analisa Offline (PDF)
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <table class="daw-profile__work-table">
                                    <thead>
                                        <tr>
                                            <th>Skor Total</th>
                                            <th>Tes IQ</th>
                                            <th>Tes Pauli</th>
                                            <th>Tipe DISC</th>
                                            <th>Rekomendasi</th>
                                            <th>Tanggal Tes</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong style="font-size:16px;color:#c8102e;"><?= esc_html( (string) ( $selected_offline_psychotest['score_total'] ?? $selected_candidate['psychotest_score'] ?? '—' ) ) ?></strong></td>
                                            <td><?= esc_html( (string) ( ( $selected_offline_psychotest['score_iq'] ?? '' ) ?: '—' ) ) ?></td>
                                            <td><?= esc_html( (string) ( ( $selected_offline_psychotest['score_pauli'] ?? '' ) ?: '—' ) ) ?></td>
                                            <td><?= esc_html( (string) ( ( $selected_offline_psychotest['score_disc'] ?? '' ) ?: '—' ) ) ?></td>
                                            <td>
                                                <?php if ( ! empty( $selected_offline_psychotest['recommendation'] ) ) : ?>
                                                    <span style="font-weight:700;color:<?= 'Disarankan' === $selected_offline_psychotest['recommendation'] ? '#059669' : '#dc2626' ?>;"><?= esc_html( $selected_offline_psychotest['recommendation'] ) ?></span>
                                                <?php else : ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td><?= esc_html( (string) ( ( $selected_offline_psychotest['test_date'] ?? '' ) ?: '—' ) ) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                                <?php if ( ! empty( $selected_offline_psychotest['score_papi'] ) || ! empty( $selected_offline_psychotest['notes'] ) ) : ?>
                                    <div style="margin-top:14px;padding:12px 14px;background:#f8fafc;border-radius:6px;border:1px solid #e2e8f0;font-size:13px;line-height:1.6;">
                                        <?php if ( ! empty( $selected_offline_psychotest['score_papi'] ) ) : ?>
                                            <p style="margin:0 0 6px;"><strong>Hasil PAPI Kostick:</strong> <?= esc_html( $selected_offline_psychotest['score_papi'] ) ?></p>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $selected_offline_psychotest['notes'] ) ) : ?>
                                            <p style="margin:0;"><strong>Catatan Evaluasi HR:</strong> <?= nl2br( esc_html( $selected_offline_psychotest['notes'] ) ) ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php else : ?>
                        <div class="daw-empty-state">
                            <p style="margin:0 0 10px;">Data nilai psikotes belum tersedia untuk kandidat ini.</p>
                            <?php if ( 'online' === $psychotest_mode ) : ?>
                                <p style="margin:0;font-size:13px;color:#6b7280;">Pelamar mengikuti metode online. Nilai akan dihitung otomatis setelah ujian selesai; input manual tidak diperlukan.</p>
                            <?php elseif ( 'offline' === $psychotest_mode ) : ?>
                                <p style="margin:0;font-size:13px;color:#6b7280;">Pelamar mengikuti metode offline. Silakan input nilainya pada formulir <strong>Input &amp; Nilai Psikotes (Offline)</strong> di atas.</p>
                            <?php elseif ( 'conflict' === $psychotest_mode ) : ?>
                                <p style="margin:0;font-size:13px;color:#6b7280;">Metode psikotes belum dapat dipastikan karena terdapat data yang bertentangan.</p>
                            <?php else : ?>
                                <p style="margin:0;font-size:13px;color:#6b7280;">Metode pelaksanaan belum dapat dipastikan. Periksa pengaturan atau konfirmasi kehadiran terlebih dahulu.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="daw-applicant-detail-panel" data-applicant-panel="pendidikan" role="tabpanel" hidden>
                    <?php
                    $education_rows = [];

                    // 1. Dari education_history jika ada (array)
                    if ( ! empty( $selected_profile['profile_details']['education_history'] ) && is_array( $selected_profile['profile_details']['education_history'] ) ) {
                        foreach ( $selected_profile['profile_details']['education_history'] as $eh ) {
                            if ( is_array( $eh ) && ( ! empty( $eh['level'] ) || ! empty( $eh['institution'] ) || ! empty( $eh['major'] ) ) ) {
                                $education_rows[] = [
                                    'level'       => (string) ( $eh['level'] ?? $eh['education_level'] ?? '—' ),
                                    'institution' => (string) ( $eh['institution'] ?? $eh['school_name'] ?? '—' ),
                                    'major'       => (string) ( $eh['major'] ?? $eh['study_program'] ?? '—' ),
                                    'gpa'         => (string) ( $eh['gpa'] ?? '—' ),
                                    'year'        => (string) ( $eh['graduation_year'] ?? $eh['year'] ?? '—' ),
                                ];
                            }
                        }
                    }

                    // 2. Dari field berulang pada form aplikasi (pendidikan_formal_1_*, pendidikan_formal_2_*, dst)
                    if ( empty( $education_rows ) ) {
                        for ( $i = 1; $i <= 5; $i++ ) {
                            $prefix = "pendidikan_formal_{$i}_";
                            $lvl = (string) ( $merged_answers[ "{$prefix}tingkat" ] ?? '' );
                            $inst = (string) ( $merged_answers[ "{$prefix}nama_sekolah" ] ?? '' );
                            $maj = (string) ( $merged_answers[ "{$prefix}program_studi" ] ?? $merged_answers[ "{$prefix}fakultas" ] ?? '' );
                            $gpa = (string) ( $merged_answers[ "{$prefix}ipk" ] ?? '' );
                            $yr = (string) ( $merged_answers[ "{$prefix}tahun_lulus" ] ?? '' );

                            if ( '' !== $lvl || '' !== $inst || '' !== $maj ) {
                                $education_rows[] = [
                                    'level'       => '' !== $lvl ? $lvl : '—',
                                    'institution' => '' !== $inst ? $inst : '—',
                                    'major'       => '' !== $maj ? $maj : '—',
                                    'gpa'         => '' !== $gpa ? $gpa : '—',
                                    'year'        => '' !== $yr ? $yr : '—',
                                ];
                            }
                        }
                    }

                    // 3. Fallback profil tunggal atau field form standar
                    if ( empty( $education_rows ) ) {
                        $lvl = (string) ( $selected_profile['profile_details']['education_level'] ?? $selected_profile['education'] ?? $merged_answers['pendidikan_terakhir'] ?? '' );
                        $inst = (string) ( $selected_profile['profile_details']['institution'] ?? $merged_answers['nama_institusi'] ?? '' );
                        $maj = (string) ( $selected_profile['profile_details']['major'] ?? $merged_answers['jurusan_program_studi'] ?? '' );
                        $gpa = (string) ( $selected_profile['profile_details']['gpa'] ?? $merged_answers['ipk'] ?? '' );
                        $yr = (string) ( $selected_profile['profile_details']['graduation_year'] ?? $merged_answers['tahun_lulus'] ?? '' );

                        if ( '' !== $lvl || '' !== $inst || '' !== $maj ) {
                            $education_rows[] = [
                                'level'       => '' !== $lvl ? $lvl : '—',
                                'institution' => '' !== $inst ? $inst : '—',
                                'major'       => '' !== $maj ? $maj : '—',
                                'gpa'         => '' !== $gpa ? $gpa : '—',
                                'year'        => '' !== $yr ? $yr : '—',
                            ];
                        }
                    }
                    $has_edu = ! empty( $education_rows );
                    ?>
                    <?php if ( $has_edu ) : ?>
                        <div class="daw-profile__table-wrap" style="margin-bottom:24px;">
                            <h3 style="font-size:16px; margin:0 0 12px; font-weight:600;">Pendidikan Formal</h3>
                            <table class="daw-profile__work-table">
                                <thead>
                                    <tr>
                                        <th>Jenjang</th>
                                        <th>Nama Institusi / Sekolah</th>
                                        <th>Jurusan / Program Studi</th>
                                        <th>IPK / Nilai</th>
                                        <th>Tahun Lulus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $education_rows as $edu ) : ?>
                                        <tr>
                                            <td><?= esc_html( $edu['level'] ) ?></td>
                                            <td><?= esc_html( $edu['institution'] ) ?></td>
                                            <td><?= esc_html( $edu['major'] ) ?></td>
                                            <td><?= esc_html( $edu['gpa'] ) ?></td>
                                            <td><?= esc_html( $edu['year'] ) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else : ?>
                        <div class="daw-empty-state">Data pendidikan formal belum tersedia untuk kandidat ini.</div>
                    <?php endif; ?>
                </div>

                <div class="daw-applicant-detail-panel" data-applicant-panel="pengalaman" role="tabpanel" hidden>
                    <?php
                    $work_experiences = is_array( $selected_profile['profile_details']['work_experiences'] ?? null ) ? $selected_profile['profile_details']['work_experiences'] : [];

                    // Jika kosong di profile_details, periksa field riwayat pekerjaan dari formulir lamaran
                    if ( empty( $work_experiences ) ) {
                        for ( $i = 1; $i <= 5; $i++ ) {
                            $co = (string) ( $merged_answers[ "riwayat_pekerjaan_{$i}_nama_perusahaan" ] ?? $merged_answers[ "atasan_dan_bawahan_{$i}_nama_perusahaan" ] ?? '' );
                            $pos = (string) ( $merged_answers[ "riwayat_pekerjaan_{$i}_jabatan" ] ?? $merged_answers[ "riwayat_pekerjaan_{$i}_posisi" ] ?? $merged_answers[ "atasan_dan_bawahan_{$i}_jabatan_atasan" ] ?? '' );
                            $per = (string) ( $merged_answers[ "riwayat_pekerjaan_{$i}_periode" ] ?? $merged_answers[ "riwayat_pekerjaan_{$i}_tahun" ] ?? '' );

                            if ( '' !== $co || '' !== $pos ) {
                                $work_experiences[] = [
                                    'company'  => '' !== $co ? $co : '—',
                                    'position' => '' !== $pos ? $pos : '—',
                                    'period'   => '' !== $per ? $per : '—',
                                ];
                            }
                        }
                    }
                    $org_experience = trim( (string) ( $merged_answers['pengalaman_organisasi'] ?? '' ) );
                    ?>
                    <?php if ( ! empty( $work_experiences ) || '' !== $org_experience ) : ?>
                        <?php if ( ! empty( $work_experiences ) ) : ?>
                            <div class="daw-profile__table-wrap" style="margin-bottom:24px;">
                                <h3 style="font-size:16px; margin:0 0 12px; font-weight:600;">Pengalaman Kerja</h3>
                                <table class="daw-profile__work-table">
                                    <thead>
                                        <tr>
                                            <th>Nama Perusahaan</th>
                                            <th>Posisi / Jabatan</th>
                                            <th>Periode</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $work_experiences as $exp ) : ?>
                                            <tr>
                                                <td><?= esc_html( $exp['company'] ?? '—' ) ?></td>
                                                <td><?= esc_html( $exp['position'] ?? '—' ) ?></td>
                                                <td><?= esc_html( $exp['period'] ?? '—' ) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        <?php if ( '' !== $org_experience ) : ?>
                            <div class="daw-profile__table-wrap" style="margin-bottom:24px;">
                                <h3 style="font-size:16px; margin:0 0 12px; font-weight:600;">Pengalaman Organisasi</h3>
                                <div style="background:#fff;padding:14px 18px;border-radius:6px;border:1px solid #e5e7eb;font-size:13px;line-height:1.6;">
                                    <?= nl2br( esc_html( $org_experience ) ) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php else : ?>
                        <div class="daw-empty-state">Riwayat pengalaman kerja belum diisi oleh kandidat.</div>
                    <?php endif; ?>
                </div>

                <div class="daw-applicant-detail-panel" data-applicant-panel="dokumen" role="tabpanel" hidden>
                    <?php
                    $documents = is_array( $selected_profile['profile_details']['documents'] ?? null ) ? $selected_profile['profile_details']['documents'] : [];
                    $doc_labels = [
                        'profile_photo' => 'Foto Profil / Foto Terkini',
                        'resume'        => 'Curriculum Vitae (CV) / Resume',
                        'portfolio'     => 'Portofolio',
                        'ktp'           => 'Kartu Tanda Penduduk (KTP)',
                        'ijazah'        => 'Ijazah Terakhir',
                        'transkrip'     => 'Transkrip Nilai',
                    ];
                    ?>
                    <?php if ( ! empty( $documents ) ) : ?>
                        <div class="daw-profile__table-wrap">
                            <table class="daw-profile__work-table">
                                <thead>
                                    <tr>
                                        <th>Jenis Dokumen</th>
                                        <th>Nama File</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $documents as $doc_key => $doc_item ) : ?>
                                        <?php if ( is_array( $doc_item ) && ! empty( $doc_item['name'] ) ) : ?>
                                            <tr>
                                                <td>
                                                    <strong><?= esc_html( $doc_labels[ $doc_key ] ?? ucwords( str_replace( '_', ' ', (string) $doc_key ) ) ) ?></strong>
                                                </td>
                                                <td><?= esc_html( $doc_item['name'] ) ?></td>
                                                <td>
                                                    <a class="button button-small" href="<?= esc_url( recruitment_get_public_url( 'applicant-file', [ 'candidate_id' => $selected_candidate['id'], 'document' => $doc_key ] ) ) ?>" target="_blank" rel="noopener">
                                                        Lihat / Unduh Dokumen
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else : ?>
                        <div class="daw-empty-state">Belum ada dokumen yang diunggah untuk kandidat ini.</div>
                    <?php endif; ?>
                </div>

                <?php if ( ! $is_active_candidate_detail ) : ?>
                <div class="daw-applicant-detail-panel" data-applicant-panel="administrasi" role="tabpanel" hidden>
                    <?php if ( ! empty( $selected_answers ) || ! empty( $merged_answers ) ) : ?>
                        <div class="daw-profile__table-wrap">
                            <table class="daw-profile__qa-table">
                                <thead>
                                    <tr>
                                        <th style="width:40%;">Pertanyaan / Field Administrasi</th>
                                        <th style="width:60%;">Jawaban Pelamar</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ( ! empty( $selected_answers ) ) : ?>
                                        <?php foreach ( $selected_answers as $ans ) : ?>
                                            <?php
                                            $val = trim( (string) ( $ans['answer_value'] ?? '' ) );
                                            if ( '' === $val && ! empty( $ans['file_name'] ) ) {
                                                $val = 'File: ' . $ans['file_name'];
                                            }
                                            if ( '' === $val || preg_match( '/^Resource\s+id\s+#\d+$/i', $val ) ) {
                                                $field_k = (string) ( $ans['field_key'] ?? '' );
                                                if ( false !== strpos( $field_k, 'alamat' ) ) {
                                                    $val = trim( (string) ( $selected_profile['address'] ?? $merged_answers['alamat_ktp'] ?? '' ) );
                                                } else {
                                                    $val = '';
                                                }
                                            }
                                            ?>
                                            <tr>
                                                <td><strong><?= esc_html( $ans['field_title'] ?? $ans['field_key'] ?? 'Pertanyaan' ) ?></strong></td>
                                                <td><?= esc_html( '' !== $val ? $val : '—' ) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <?php foreach ( $merged_answers as $key => $val ) : ?>
                                            <?php if ( is_scalar( $val ) && '' !== trim( (string) $val ) ) : ?>
                                                <?php
                                                $val_str = trim( (string) $val );
                                                if ( preg_match( '/^Resource\s+id\s+#\d+$/i', $val_str ) ) {
                                                    if ( false !== strpos( (string) $key, 'alamat' ) ) {
                                                        $val_str = trim( (string) ( $selected_profile['address'] ?? '' ) );
                                                    } else {
                                                        $val_str = '';
                                                    }
                                                }
                                                if ( '' === $val_str ) {
                                                    continue;
                                                }
                                                ?>
                                                <tr>
                                                    <td><strong><?= esc_html( ucwords( str_replace( '_', ' ', (string) $key ) ) ) ?></strong></td>
                                                    <td><?= esc_html( $val_str ) ?></td>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else : ?>
                        <div class="daw-empty-state">Data administrasi lamaran belum tersedia untuk kandidat ini.</div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="daw-applicant-detail-panel" data-applicant-panel="riwayat-seleksi" role="tabpanel" hidden>
                    <div class="daw-selection-history">
                        <?php if ( ! empty( $actual_history ) ) : ?>
                            <?php foreach ( $actual_history as $hist ) : ?>
                                <div class="daw-selection-history__item">
                                    <span class="daw-selection-history__marker daw-selection-history__marker--selesai"></span>
                                    <div class="daw-selection-history__content">
                                        <div class="daw-selection-history__header">
                                            <strong><?= esc_html( $hist['stage'] ?: 'Tahap Seleksi' ) ?></strong>
                                            <span class="daw-status-badge daw-status-badge--selesai"><?= esc_html( $hist['status'] ?: 'Tercatat' ) ?></span>
                                        </div>
                                        <p><?= esc_html( $hist['note'] ?: 'Status lamaran dicatat di Oracle Database.' ) ?> <small style="display:block; color:#6b7280;"><?= esc_html( $hist['date'] ) ?></small></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <?php foreach ( $timeline_steps as $step ) : ?>
                                <div class="daw-selection-history__item">
                                    <span class="daw-selection-history__marker daw-selection-history__marker--<?= esc_attr( strtolower( str_replace( ' ', '-', $step['status'] ) ) ) ?>"></span>
                                    <div class="daw-selection-history__content">
                                        <div class="daw-selection-history__header">
                                            <strong><?= esc_html( $step['label'] ) ?></strong>
                                            <span class="daw-status-badge daw-status-badge--<?= esc_attr( strtolower( str_replace( ' ', '-', $step['status'] ) ) ) ?>"><?= esc_html( $step['status'] ) ?></span>
                                        </div>
                                        <p><?= esc_html( 'Tanggal proses belum tersedia untuk tahap ini.' ) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    <?php else : ?>
        <form method="get" class="daw-applicant-filter-panel" action="<?= esc_url( admin_url( 'admin.php' ) ) ?>">
            <input type="hidden" name="page" value="recruitment-applicants" />

            <div class="daw-applicant-filter-panel__row">
                <label class="daw-applicant-filter-field daw-applicant-search">
                    <span>Cari Pelamar</span>
                    <span class="daw-applicant-search__control">
                        <span class="dashicons dashicons-search" aria-hidden="true"></span>
                        <input type="search" name="search" value="<?= esc_attr( $search ) ?>" placeholder="Nama atau kode..." />
                    </span>
                </label>

                <label class="daw-applicant-filter-field">
                    <span>Tahun</span>
                    <select name="year">
                    <option value="">Semua Tahun</option>
                    <?php foreach ( $years as $year ) : ?>
                        <option value="<?= esc_attr( $year ) ?>" <?= selected( $year_filter, $year, false ) ?>><?= esc_html( $year ) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>

                <label class="daw-applicant-filter-field">
                    <span>Posisi</span>
                    <select name="position">
                    <option value="">Semua Posisi</option>
                    <?php foreach ( $positions as $position ) : ?>
                        <option value="<?= esc_attr( $position ) ?>" <?= selected( $position_filter, $position, false ) ?>><?= esc_html( $position ) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>

                <label class="daw-applicant-filter-field">
                    <span>Dealer / Cabang</span>
                    <select name="dealer">
                    <option value="">Semua Dealer / Cabang</option>
                    <?php foreach ( $dealers as $dealer ) : ?>
                        <option value="<?= esc_attr( $dealer ) ?>" <?= selected( $dealer_filter, $dealer, false ) ?>><?= esc_html( $dealer ) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>

                <label class="daw-applicant-filter-field">
                    <span>Status Lamaran</span>
                    <select name="status">
                    <option value="">Pilih status</option>
                    <?php foreach ( $all_statuses as $status_key => $status_label ) : ?>
                        <option value="<?= esc_attr( $status_key ) ?>" <?= selected( $status_filter, $status_key, false ) ?>><?= esc_html( $status_label ) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>

                <button type="submit" class="daw-applicant-filter-panel__submit">Terapkan</button>
                <a href="<?= esc_url( admin_url( 'admin.php?page=recruitment-applicants' ) ) ?>" class="daw-applicant-filter-panel__reset">Reset</a>
            </div>
        </form>

        <section class="daw-applicant-stats" aria-label="Statistik pelamar">
            <div class="daw-applicant-stat-card daw-applicant-stat-card--dark">
                <span>Total Pelamar</span>
                <strong><?= esc_html( number_format_i18n( $stats['total'] ) ) ?></strong>
            </div>
            <div class="daw-applicant-stat-card daw-applicant-stat-card--green">
                <span>Diterima</span>
                <strong><?= esc_html( number_format_i18n( $stats['diterima'] ) ) ?></strong>
            </div>
            <div class="daw-applicant-stat-card daw-applicant-stat-card--blue">
                <span>Dalam Proses</span>
                <strong><?= esc_html( number_format_i18n( $stats['dalam_proses'] ) ) ?></strong>
            </div>
            <div class="daw-applicant-stat-card daw-applicant-stat-card--red">
                <span>Tidak Diterima</span>
                <strong><?= esc_html( number_format_i18n( $stats['tidak_diterima'] ) ) ?></strong>
            </div>
        </section>

        <section class="daw-applicant-table-card">
            <?php if ( $offline_count_scored + $offline_count_unscored > 0 || '' !== $offline_filter ) : ?>
            <div class="daw-applicant-table-card__top" style="display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:12px;">
                <div class="daw-offline-filter-pills" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <span style="font-size:12px;font-weight:600;color:#64748b;margin-right:2px;">Psikotes Offline:</span>
                    <a href="<?= esc_url( add_query_arg( array_merge( $filter_query, [ 'offline_filter' => '' ] ), admin_url( 'admin.php' ) ) ) ?>" class="button <?= '' === $offline_filter ? 'button-primary' : '' ?>" style="border-radius:16px;font-size:12px;padding:1px 12px;min-height:28px;line-height:26px;">Semua (<?= esc_html( $offline_count_scored + $offline_count_unscored ) ?>)</a>
                    <a href="<?= esc_url( add_query_arg( array_merge( $filter_query, [ 'offline_filter' => 'scored' ] ), admin_url( 'admin.php' ) ) ) ?>" class="button <?= 'scored' === $offline_filter ? 'button-primary' : '' ?>" style="border-radius:16px;font-size:12px;padding:1px 12px;min-height:28px;line-height:26px;background:<?= 'scored' === $offline_filter ? '#059669' : '#ecfdf5' ?>;border-color:<?= 'scored' === $offline_filter ? '#047857' : '#a7f3d0' ?>;color:<?= 'scored' === $offline_filter ? '#fff' : '#065f46' ?>;font-weight:600;">✓ Sudah Diinput (<?= esc_html( $offline_count_scored ) ?>)</a>
                    <a href="<?= esc_url( add_query_arg( array_merge( $filter_query, [ 'offline_filter' => 'unscored' ] ), admin_url( 'admin.php' ) ) ) ?>" class="button <?= 'unscored' === $offline_filter ? 'button-primary' : '' ?>" style="border-radius:16px;font-size:12px;padding:1px 12px;min-height:28px;line-height:26px;background:<?= 'unscored' === $offline_filter ? '#d97706' : '#fffbeb' ?>;border-color:<?= 'unscored' === $offline_filter ? '#b45309' : '#fde68a' ?>;color:<?= 'unscored' === $offline_filter ? '#fff' : '#92400e' ?>;font-weight:600;">⏳ Belum Diinput (<?= esc_html( $offline_count_unscored ) ?>)</a>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( empty( $filtered_candidates ) ) : ?>
                <div class="daw-empty-state">Kandidat tidak ditemukan.</div>
            <?php else : ?>
                <div class="daw-applicant-table-wrap">
                    <table class="daw-applicant-table">
                        <thead>
                            <tr>
                                <th>Nama / Kode</th>
                                <th>Posisi / Dealer / Departemen</th>
                                <th>Tahun</th>
                                <th>Tahap Terakhir</th>
                                <th>Status</th>
                                <th>Sosmed</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $filtered_candidates as $candidate ) : ?>
                                <tr>
                                    <td>
                                        <div class="daw-applicant-name-cell">
                                            <span class="daw-applicant-name-cell__avatar"><?= esc_html( strtoupper( substr( $candidate['name'], 0, 1 ) ) ) ?></span>
                                            <div>
                                                <strong><?= esc_html( $candidate['name'] ) ?></strong>
                                                <small><?= esc_html( $candidate['code'] ) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="daw-applicant-position-cell">
                                            <strong><?= esc_html( $candidate['position'] ) ?></strong>
                                            <small><?= esc_html( $candidate['dealer'] ) ?></small>
                                            <small>Lowongan: <?= esc_html( $candidate['department'] ) ?></small>
                                        </div>
                                    </td>
                                    <td><span class="daw-year-badge"><?= esc_html( $candidate['year'] ) ?></span></td>
                                    <td>
                                        <span class="daw-stage-badge daw-stage-badge--<?= esc_attr( strtolower( str_replace( ' ', '-', $candidate['stage'] ) ) ) ?> daw-stage-badge--status-<?= esc_attr( $candidate['status_key'] ) ?>"><?= esc_html( $candidate['stage'] ) ?></span>
                                        <?php if ( empty( $candidate['has_psychotest_score'] ) && ! empty( $candidate['has_active_psychotest'] ) && 'offline' === $candidate['psychotest_mode'] ) : ?>
                                            <div style="margin-top:4px;"><span style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;font-size:10px;font-weight:600;padding:2px 8px;border-radius:10px;display:inline-block;">⏳ Belum Input Nilai</span></div>
                                        <?php elseif ( empty( $candidate['has_psychotest_score'] ) && ! empty( $candidate['has_active_psychotest'] ) && 'online' === $candidate['psychotest_mode'] ) : ?>
                                            <div style="margin-top:4px;"><span style="background:#e0f2fe;color:#075985;border:1px solid #bae6fd;font-size:10px;font-weight:600;padding:2px 8px;border-radius:10px;display:inline-block;">Psikotes Online</span></div>
                                        <?php elseif ( empty( $candidate['has_psychotest_score'] ) && ! empty( $candidate['has_active_psychotest'] ) && 'conflict' === $candidate['psychotest_mode'] ) : ?>
                                            <div style="margin-top:4px;"><span style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;font-size:10px;font-weight:600;padding:2px 8px;border-radius:10px;display:inline-block;">Periksa Metode Psikotes</span></div>
                                        <?php elseif ( empty( $candidate['has_psychotest_score'] ) && ! empty( $candidate['has_active_psychotest'] ) && 'unknown' === $candidate['psychotest_mode'] ) : ?>
                                            <div style="margin-top:4px;"><span style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;font-size:10px;font-weight:600;padding:2px 8px;border-radius:10px;display:inline-block;">Metode Belum Terverifikasi</span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="daw-status-badge daw-status-badge--<?= esc_attr( $candidate['status_key'] ) ?>"><?= esc_html( $candidate['status_label'] ) ?></span></td>
                                    <td class="daw-social-cell">
                                        <?php if ( ! empty( $candidate['social']['instagram'] ) ) : ?>
                                            <a href="<?= esc_url( $candidate['social']['instagram'] ) ?>" target="_blank" rel="noopener noreferrer" aria-label="Instagram">📷</a>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $candidate['social']['linkedin'] ) ) : ?>
                                            <a href="<?= esc_url( $candidate['social']['linkedin'] ) ?>" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn">in</a>
                                        <?php endif; ?>
                                        <?php if ( empty( $candidate['social']['instagram'] ) && empty( $candidate['social']['linkedin'] ) ) : ?>
                                            <span>-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a class="daw-detail-button" href="<?= esc_url( add_query_arg( array_merge( $filter_query, [ 'candidate_id' => (int) $candidate['id'], 'application_id' => (int) $candidate['application_id'] ] ), admin_url( 'admin.php' ) ) ) ?>">Detail</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php require recruitment_get_plugin_path( 'admin/components/action-confirmation-dialog.php' ); ?>
