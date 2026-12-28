<?php
$view = sanitize_key( $_GET['view'] ?? '' );
$show_notes = 'notes' === $view;
$show_queue = ! $show_notes && 'results' !== $view;
$show_results = ! $show_notes && ! $show_queue;
$list_url = recruitment_get_admin_url( 'user-interview' );
$queue_url = add_query_arg( 'view', 'queue', $list_url );
$results_url = add_query_arg( 'view', 'results', $list_url );
$notes_url = add_query_arg( 'view', 'notes', $list_url );
$result_search = sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) );
$result_department = sanitize_text_field( wp_unslash( $_GET['department'] ?? '' ) );
$result_rating = sanitize_text_field( wp_unslash( $_GET['rating'] ?? '' ) );

$database = new Recruitment_Database();
$applications = $database->get_applications();
$database_error = $database->has_error();
$active_candidate_count = $database->get_active_applicant_count();

$candidates = [];
$stats = [
    'waiting'     => 0,
    'interviewed' => 0,
    'passed'      => 0,
    'failed'      => 0,
];

foreach ( $applications as $app ) {
    $raw_status = strtoupper( (string) ( $app['status'] ?? 'SUBMITTED' ) );
    $selection_status = trim( (string) ( $app['user_selection_status'] ?? '' ) );
    $has_result = '' !== $selection_status;
    $is_passed = in_array( $selection_status, [ 'Lolos Wawancara User', 'Lolos' ], true );
    $is_failed = in_array( $selection_status, [ 'Tidak Lolos Wawancara User', 'Tidak Lolos' ], true );
    $is_completed = 'Selesai Wawancara User' === $selection_status;
    $is_waiting = 'INTERVIEW_USER' === $raw_status && ! $has_result;

    if ( ! $has_result && ! $is_waiting ) {
        continue;
    }

    if ( $is_waiting ) {
        $stats['waiting']++;
    } elseif ( $has_result ) {
        $stats['interviewed']++;
        if ( $is_passed || 'Diterima' === (string) ( $app['user_recommendation'] ?? '' ) ) {
            $stats['passed']++;
        } elseif ( $is_failed || 'Tidak Diterima' === (string) ( $app['user_recommendation'] ?? '' ) ) {
            $stats['failed']++;
        }
    }

    $created_at = (string) ( $app['created_at'] ?? '' );
    $year = $created_at ? date( 'Y', strtotime( $created_at ) ) : date( 'Y' );
    $cand_id = (int) ( $app['applicant_id'] ?? 0 );
    $final_decision = strtoupper( trim( (string) ( $app['hr_final_decision'] ?? '' ) ) );
    if ( '' === $final_decision ) {
        $final_decision = strtoupper( trim( (string) ( $app['final_status'] ?? '' ) ) );
    }

    $candidates[] = [
        'id'             => $cand_id,
        'application_id' => (int) $app['id'],
        'raw_status' => $raw_status,
        'name'           => (string) ( $app['applicant_name'] ?: 'Pelamar #' . $cand_id ),
        'code'           => 'DAW-' . $year . '-' . str_pad( (string) $cand_id, 4, '0', STR_PAD_LEFT ),
        'position'       => (string) ( $app['title'] ?: 'Posisi belum ditentukan' ),
        'dealer'         => (string) ( $app['dealer'] ?: '-' ),
        'department'     => trim( (string) ( $app['assigned_department'] ?? '' ) ) ?: (string) ( $app['department'] ?: '-' ),
        'assigned_department_id' => (int) ( $app['assigned_department_id'] ?? 0 ),
        'user_interview_mode' => strtoupper( trim( (string) ( $app['user_interview_mode'] ?? 'DEPARTMENT' ) ) ),
        'user_interview_assignee_id' => (int) ( $app['user_interview_assignee_id'] ?? 0 ),
        'user_interview_actor_role' => strtoupper( trim( (string) ( $app['user_interview_actor_role'] ?? '' ) ) ),
        'region'         => (string) ( $app['location'] ?: $app['province'] ?: '-' ),
        'hr_result'      => trim( (string) ( $app['hr_result'] ?? '' ) ) ?: 'Belum tersedia',
        'interview_date' => trim( (string) ( $app['user_scheduled_interview_date'] ?? '' ) ) ?: ( trim( (string) ( $app['user_interview_date'] ?? '' ) ) ?: '—' ),
        'interview_time' => trim( (string) ( $app['user_scheduled_interview_time'] ?? '' ) ),
        'interview_method' => [
            'ONLINE' => 'Online',
            'OFFLINE' => 'Tatap muka',
        ][ strtoupper( trim( (string) ( $app['user_scheduled_interview_method'] ?? '' ) ) ) ] ?? '',
        'interview_location' => trim( (string) ( $app['user_scheduled_interview_location'] ?? '' ) ),
        'interview_link' => trim( (string) ( $app['user_scheduled_interview_link'] ?? '' ) ),
        'status'         => $is_completed ? 'Menunggu Keputusan HR' : ( $has_result ? $selection_status : 'Menunggu Wawancara' ),
        'status_class'   => $is_passed ? 'is-passed' : ( $is_failed ? 'is-failed' : ( $has_result ? 'is-completed' : 'is-waiting' ) ),
        'score'          => (string) ( $app['user_score'] ?? '' ),
        'recommendation' => trim( (string) ( $app['user_recommendation'] ?? '' ) ),
        'interviewer'    => trim( (string) ( $app['user_interviewer'] ?? '' ) ) ?: trim( (string) ( $app['user_scheduled_interviewer'] ?? '' ) ),
        'notes'          => trim( (string) ( $app['user_interview_notes'] ?? '' ) ),
        'aspect_ratings' => is_array( json_decode( (string) ( $app['user_aspect_ratings_json'] ?? '' ), true ) )
            ? json_decode( (string) ( $app['user_aspect_ratings_json'] ?? '' ), true )
            : [],
        'hr_rating' => trim( (string) ( $app['hr_interview_rating'] ?? '' ) ),
        'hr_recommendation' => trim( (string) ( $app['hr_interview_recommendation'] ?? '' ) ),
        'hr_interviewer' => trim( (string) ( $app['hr_interviewer'] ?? '' ) ),
        'hr_interview_date' => trim( (string) ( $app['hr_interview_date'] ?? '' ) ),
        'hr_interview_notes' => trim( (string) ( $app['hr_interview_notes'] ?? '' ) ),
        'hr_department_notes' => trim( (string) ( $app['hr_department_notes'] ?? '' ) ),
        'hr_aspect_ratings' => is_array( json_decode( (string) ( $app['hr_aspect_ratings_json'] ?? '' ), true ) )
            ? json_decode( (string) ( $app['hr_aspect_ratings_json'] ?? '' ), true )
            : [],
        'psychotest_checklist' => is_array( json_decode( (string) ( $app['hr_psychotest_checklist_json'] ?? '' ), true ) )
            ? json_decode( (string) ( $app['hr_psychotest_checklist_json'] ?? '' ), true )
            : [],
        'has_result'     => $has_result,
        'final_decision' => [
            'DITERIMA' => 'Diterima',
            'ACCEPTED' => 'Diterima',
            'LOLOS' => 'Diterima',
            'DITOLAK' => 'Ditolak',
            'REJECTED' => 'Ditolak',
            'TIDAK DITERIMA' => 'Ditolak',
            'TIDAK_LOLOS' => 'Ditolak',
        ][ $final_decision ] ?? 'Pending',
    ];
}

$user_status_filter = sanitize_text_field( wp_unslash( $_GET['interview_status'] ?? '' ) );
if ( ! in_array( $user_status_filter, [ '', 'Menunggu', 'Selesai' ], true ) ) {
    $user_status_filter = '';
}
$user_status_url = static function ( string $status ) use ( $list_url ): string {
    return add_query_arg( [ 'interview_status' => $status ], $list_url );
};
$filtered_candidates = array_values(
    array_filter(
        $candidates,
        static function ( array $candidate ) use ( $user_status_filter ): bool {
            if ( 'Menunggu' === $user_status_filter ) {
                return empty( $candidate['has_result'] );
            }
            if ( 'Selesai' === $user_status_filter ) {
                return ! empty( $candidate['has_result'] );
            }
            return true;
        }
    )
);

$result_candidates = array_values(
    array_filter(
        $candidates,
        static fn ( array $candidate ): bool => ! empty( $candidate['has_result'] )
    )
);
$filtered_result_candidates = array_values(
    array_filter(
        $result_candidates,
        static function ( array $candidate ) use ( $result_search, $result_department, $result_rating ): bool {
            $searchable = strtolower( implode( ' ', [ $candidate['name'], $candidate['code'], $candidate['position'], $candidate['dealer'], $candidate['department'] ?? '' ] ) );
            return ( '' === $result_search || false !== strpos( $searchable, strtolower( $result_search ) ) )
                && ( '' === $result_department || $candidate['department'] === $result_department )
                && ( '' === $result_rating || $candidate['recommendation'] === $result_rating );
        }
    )
);
$result_departments = array_values( array_unique( array_filter( array_column( $result_candidates, 'department' ) ) ) );
$result_ratings = array_values( array_unique( array_filter( array_column( $result_candidates, 'recommendation' ) ) ) );
sort( $result_departments );
sort( $result_ratings );
$result_filter_url = static function ( array $args = [] ) use ( $list_url, $result_search, $result_department, $result_rating ): string {
    $current_filters = array_filter(
        [
            'search' => $result_search,
            'department' => $result_department,
            'rating' => $result_rating,
        ],
        static fn ( string $value ): bool => '' !== $value
    );
    return add_query_arg( array_merge( [ 'view' => 'results' ], $current_filters, $args ), $list_url );
};
$result_stats = [
    'total' => count( $result_candidates ),
    'good' => count(
        array_filter(
            $result_candidates,
            static fn ( array $candidate ): bool => 'Diterima' === $candidate['recommendation']
        )
    ),
    'accepted' => count( array_filter( $result_candidates, static fn ( array $candidate ): bool => 'Diterima' === $candidate['final_decision'] ) ),
    'pending' => count( array_filter( $result_candidates, static fn ( array $candidate ): bool => 'Pending' === $candidate['final_decision'] ) ),
];

$selected_candidate_id = absint( $_GET['candidate_id'] ?? 0 );
$selected_application_id = absint( $_GET['application_id'] ?? 0 );
$selected_cand = null;
if ( $selected_application_id > 0 || $selected_candidate_id > 0 ) {
    foreach ( $candidates as $c ) {
        if ( ( $selected_application_id > 0 && $c['application_id'] === $selected_application_id )
            || ( 0 === $selected_application_id && $c['id'] === $selected_candidate_id ) ) {
            $selected_cand = $c;
            break;
        }
    }
}
if ( ! $selected_cand && 0 === $selected_application_id && 0 === $selected_candidate_id && ! empty( $candidates ) ) {
    $selected_cand = $candidates[0];
}
$department_accounts = [];
$interview_history = [];
$round_history_available = false;
$detail_database_error = false;
if ( $show_notes && $selected_cand ) {
    $round_history_available = $database->user_interview_round_history_available();
    if ( $round_history_available ) {
        $interview_history = $database->get_user_interview_result_history( (string) $selected_cand['application_id'] );
    }
    if ( empty( $selected_cand['has_result'] ) && ! empty( $interview_history ) ) {
        $selected_cand['status'] = 'Menunggu Jadwal Wawancara Baru';
    }
    $department_accounts = $database->get_department_accounts();
    $detail_database_error = $database->has_error();
}
$transfer_accounts = array_values(
    array_filter(
        $department_accounts,
        static function ( array $account ) use ( $selected_cand ): bool {
            return 'ACTIVE' === strtoupper( trim( (string) ( $account['status'] ?? '' ) ) )
                && (int) ( $account['department_id'] ?? 0 ) !== (int) ( $selected_cand['assigned_department_id'] ?? 0 );
        }
    )
);
$selected_photo_url = '';
if ( $show_notes && $selected_cand ) {
    $profile_database = new Recruitment_Database();
    $application_profile = $profile_database->get_admin_application_profile( (string) $selected_cand['application_id'] );
    $candidate_profile_id = absint( $application_profile['application']['candidate_id'] ?? 0 );
    $profile_photo = $application_profile['profile']['profile_details']['documents']['profile_photo'] ?? null;
    if ( $candidate_profile_id > 0 && is_array( $profile_photo ) && '' !== trim( (string) ( $profile_photo['key'] ?? '' ) ) ) {
        $selected_photo_url = recruitment_get_public_url(
            'applicant-file',
            [
                'candidate_id' => $candidate_profile_id,
                'application_id' => $selected_cand['application_id'],
                'document' => 'profile_photo',
                'v' => substr( (string) $profile_photo['key'], 0, 8 ),
            ]
        );
    }
}
$transfer_error = (string) ( $GLOBALS['daw_user_interview_transfer_error'] ?? '' );
$hr_interview_submission = is_array( $GLOBALS['daw_user_interview_submission'] ?? null )
    ? $GLOBALS['daw_user_interview_submission']
    : [];
$hr_submission_ratings = is_array( $hr_interview_submission['aspect_ratings'] ?? null )
    ? $hr_interview_submission['aspect_ratings']
    : [];
$hr_submission_error = (string) ( $hr_interview_submission['error'] ?? '' );
$current_oracle_account_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
$can_submit_hr_user_interview = $selected_cand
    && current_user_can( 'manage_recruitment' )
    && 'HR' === ( $selected_cand['user_interview_mode'] ?? '' )
    && $current_oracle_account_id > 0
    && $current_oracle_account_id === (int) ( $selected_cand['user_interview_assignee_id'] ?? 0 )
    && 'INTERVIEW_USER' === ( $selected_cand['raw_status'] ?? '' )
    && empty( $selected_cand['has_result'] );
$current_interviewer_name = wp_get_current_user()->display_name ?: wp_get_current_user()->user_login;
?>
<div class="daw-user-interview<?= $show_notes || $show_results ? ' daw-user-interview--notes daw-user-interview--results' : '' ?>">
    <?php if ( $show_notes || $show_results ) : ?>
        <aside class="daw-user-interview__sidebar">
            <a class="daw-user-interview__brand" href="<?= esc_url( $queue_url ) ?>"><span>DAW</span><strong>Admin</strong></a>
            <nav aria-label="Navigasi admin">
                <span class="daw-user-interview__nav-item">Dashboard</span>
                <span class="daw-user-interview__nav-heading">Recruitment</span>
                <span class="daw-user-interview__nav-item">Semua Kandidat Aktif <b><?= esc_html( number_format_i18n( $active_candidate_count ) ) ?></b></span>
                <span class="daw-user-interview__nav-item">Seleksi Administrasi</span>
                <span class="daw-user-interview__nav-item">Psikotes</span>
                <span class="daw-user-interview__nav-item">Wawancara HR</span>
                <a class="daw-user-interview__nav-item" href="<?= esc_url( $queue_url ) ?>">Wawancara User</a>
                <a class="daw-user-interview__nav-item daw-user-interview__nav-subitem <?= $show_results ? 'is-active' : '' ?>" href="<?= esc_url( $results_url ) ?>">Detail Hasil Wawancara User</a>
                <a class="daw-user-interview__nav-item" href="<?= esc_url( recruitment_get_admin_url( 'final-decision' ) ) ?>">Final Decision</a>
                <span class="daw-user-interview__nav-item">Database Pelamar</span>
                <details class="daw-user-interview__nav-group" open>
                    <summary class="daw-user-interview__nav-item">Lowongan</summary>
                    <a class="daw-user-interview__nav-item daw-user-interview__nav-subitem" href="<?= esc_url( recruitment_get_admin_url( 'vacancies' ) ) ?>">Daftar Lowongan</a>
                    <a class="daw-user-interview__nav-item daw-user-interview__nav-subitem" href="<?= esc_url( recruitment_get_admin_url( 'applications' ) ) ?>">Pengajuan Lowongan</a>
                </details>
                <a class="daw-user-interview__nav-item" href="<?= esc_url( recruitment_get_admin_url( 'interview-schedule' ) ) ?>">Jadwal Wawancara HR</a>
                <a class="daw-user-interview__nav-item" href="<?= esc_url( recruitment_get_admin_url( 'interview-schedule-user' ) ) ?>">Jadwal Wawancara User</a>
                <span class="daw-user-interview__nav-item">Email Recruitment</span>
                <span class="daw-user-interview__nav-item">Akun User Dept</span>
            </nav>
        </aside>
    <?php endif; ?>
    <?php
    $daw_admin_topbar_label = $show_notes ? 'Hasil Wawancara User' : ( $show_results ? 'Detail Hasil Wawancara User' : 'Wawancara User' );
    require recruitment_get_plugin_path( 'admin/components/header.php' );
    ?>

    <main class="daw-user-interview__main">
        <?php if ( $show_notes ) : ?>
            <?php if ( $database_error ) : ?><div class="notice notice-error"><p>Data hasil wawancara User belum dapat dimuat dari Oracle. Silakan coba kembali.</p></div><?php endif; ?>
            <?php if ( $detail_database_error ) : ?><div class="notice notice-error"><p>Data akun departemen atau riwayat wawancara belum dapat dimuat. Coba kembali sebelum melakukan tindakan.</p></div><?php endif; ?>
            <?php if ( '' !== $transfer_error ) : ?><div class="notice notice-error"><p><?= esc_html( $transfer_error ) ?></p></div><?php endif; ?>
            <?php if ( '' !== $hr_submission_error ) : ?><div class="notice notice-error" role="alert"><p><?= esc_html( $hr_submission_error ) ?></p></div><?php endif; ?>
            <?php if ( '1' === sanitize_text_field( wp_unslash( $_GET['saved'] ?? '' ) ) ) : ?><div class="notice notice-success"><p>Hasil Wawancara User berhasil disimpan.</p></div><?php endif; ?>
            <a class="daw-user-interview__back" href="<?= esc_url( $list_url ) ?>"><span aria-hidden="true">&#8249;</span> Kembali ke Daftar Wawancara</a>
            <?php if ( '1' === sanitize_text_field( wp_unslash( $_GET['transferred'] ?? '' ) ) ) : ?>
                <div class="notice notice-success"><p>Kandidat dipindahkan ke departemen tujuan. Hasil wawancara sebelumnya tersimpan di riwayat dan kandidat menunggu jadwal wawancara baru.</p></div>
            <?php endif; ?>
            <?php if ( $selected_cand ) : ?>
                <div class="daw-user-interview__detail-grid">
                    <section class="daw-user-interview__card daw-user-interview__candidate-card" aria-labelledby="candidate-card-title">
                        <h1 id="candidate-card-title">Kandidat</h1>
                        <div class="daw-user-interview__candidate-profile">
                            <span class="daw-user-interview__candidate-avatar" aria-hidden="true">
                                <?php if ( '' !== $selected_photo_url ) : ?><img class="daw-user-interview__candidate-avatar-photo" src="<?= esc_url( $selected_photo_url ) ?>" alt="" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';"><?php endif; ?>
                                <span class="daw-user-interview__candidate-avatar-fallback" <?= '' !== $selected_photo_url ? 'style="display:none;"' : '' ?>><?= esc_html( strtoupper( substr( $selected_cand['name'], 0, 2 ) ) ) ?></span>
                            </span>
                            <span><strong><?= esc_html( $selected_cand['name'] ) ?></strong><small><?= esc_html( $selected_cand['code'] ) ?></small></span>
                        </div>
                        <dl class="daw-user-interview__candidate-facts">
                            <div><dt>Posisi</dt><dd><?= esc_html( $selected_cand['position'] ) ?></dd></div>
                            <div><dt>Departemen User</dt><dd><?= esc_html( $selected_cand['department'] ) ?></dd></div>
                            <div><dt>Dealer</dt><dd><?= esc_html( $selected_cand['dealer'] ) ?></dd></div>
                            <div><dt>Wilayah</dt><dd><?= esc_html( $selected_cand['region'] ) ?></dd></div>
                            <div><dt>Hasil HR</dt><dd><?= esc_html( $selected_cand['hr_result'] ) ?></dd></div>
                        </dl>
                        <details class="daw-user-interview__profile-details">
                            <summary>Lihat Profil Lengkap</summary>
                            <p><?= esc_html( $selected_cand['name'] . ' · ' . $selected_cand['position'] . ' · ' . $selected_cand['dealer'] ) ?></p>
                            <a class="button button-small" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-applicants', 'candidate_id' => $selected_cand['id'], 'application_id' => $selected_cand['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">Buka Database Pelamar</a>
                        </details>
                    </section>

                    <section class="daw-user-interview__card daw-user-interview__notes-card" aria-labelledby="notes-title">
                        <div class="daw-ud-interview-summary">
                            <div><small>Jadwal</small><strong><?= esc_html( trim( $selected_cand['interview_date'] . ' ' . $selected_cand['interview_time'] ) ?: 'Belum dijadwalkan' ) ?></strong></div>
                            <?php if ( '' !== $selected_cand['interview_method'] ) : ?><div><small>Metode</small><strong><?= esc_html( $selected_cand['interview_method'] ) ?></strong></div><?php endif; ?>
                            <?php if ( '' !== $selected_cand['interview_location'] ) : ?><div><small>Lokasi/Platform</small><strong><?= esc_html( $selected_cand['interview_location'] ) ?></strong></div><?php endif; ?>
                            <?php if ( '' !== $selected_cand['interview_link'] ) : ?><div><small>Link Wawancara</small><strong><a href="<?= esc_url( $selected_cand['interview_link'] ) ?>" target="_blank" rel="noopener noreferrer"><?= esc_html( $selected_cand['interview_link'] ) ?></a></strong></div><?php endif; ?>
                        </div>
                        <section class="daw-ud-detail-panel daw-ud-result-panel" aria-labelledby="notes-title">
                            <div class="daw-ud-panel-heading">
                                <div><h2 id="notes-title">Hasil Wawancara User</h2><p><?= ! empty( $selected_cand['has_result'] ) ? 'Penilaian telah disimpan' : 'Hasil wawancara belum tersedia' ?></p></div>
                            </div>
                            <?php if ( ! empty( $selected_cand['has_result'] ) ) : ?>
                                <div class="daw-ud-saved-result">
                                    <div><small>Skor Wawancara User</small><strong><?= '' !== $selected_cand['score'] ? esc_html( $selected_cand['score'] ) : '—' ?><?php if ( '' !== $selected_cand['score'] ) : ?><small>/100</small><?php endif; ?></strong></div>
                                    <div class="daw-ud-result-meta">
                                        <div><small>Status</small><strong><?= esc_html( $selected_cand['status'] ) ?></strong></div>
                                        <div><small>Rekomendasi</small><strong><?= esc_html( $selected_cand['recommendation'] ?: 'Belum tersedia' ) ?></strong></div>
                                        <div><small>Interviewer</small><strong><?= esc_html( $selected_cand['interviewer'] ?: '—' ) ?><?php if ( '' !== $selected_cand['user_interview_actor_role'] ) : ?> · <?= 'ADMIN_HR' === $selected_cand['user_interview_actor_role'] ? 'Admin HR' : 'User Department' ?><?php endif; ?></strong></div>
                                        <div><small>Keputusan Final HR</small><strong><?= esc_html( 'Pending' === $selected_cand['final_decision'] ? 'Menunggu Keputusan' : $selected_cand['final_decision'] ) ?></strong></div>
                                    </div>
                                </div>
                                <h3>Penilaian per Aspek</h3>
                                <?php if ( ! empty( $selected_cand['aspect_ratings'] ) ) : ?>
                                    <div class="daw-ud-readonly-ratings">
                                        <?php foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $aspect_key => $aspect_label ) : ?>
                                            <?php $aspect_rating = $selected_cand['aspect_ratings'][ $aspect_key ] ?? null; ?>
                                            <div><span><?= esc_html( $aspect_label ) ?></span><strong><?= is_scalar( $aspect_rating ) && '' !== trim( (string) $aspect_rating ) ? esc_html( (string) $aspect_rating ) : '—' ?></strong></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else : ?>
                                    <p>Rincian penilaian per aspek belum tersedia.</p>
                                <?php endif; ?>
                                <section class="daw-ud-saved-notes"><h3>Catatan Wawancara</h3><p><?= '' !== $selected_cand['notes'] ? nl2br( esc_html( $selected_cand['notes'] ) ) : 'Tidak ada catatan.' ?></p></section>
                            <?php else : ?>
                                <div class="daw-ud-summary-grid">
                                    <div><small>Status</small><strong><?= esc_html( $selected_cand['status'] ) ?></strong></div>
                                    <div><small>Interviewer</small><strong><?= esc_html( $selected_cand['interviewer'] ?: '—' ) ?></strong></div>
                                </div>
                            <?php endif; ?>
                        </section>
                        <div class="daw-user-interview__detail-actions">
                            <?php if ( ! empty( $selected_cand['has_result'] ) ) : ?>
                                <?php
                                $evidence_url = wp_nonce_url(
                                    add_query_arg(
                                        [
                                            'action' => 'daw_download_user_interview_evidence',
                                            'application_id' => $selected_cand['application_id'],
                                        ],
                                        admin_url( 'admin-post.php' )
                                    ),
                                    'daw_download_user_interview_evidence_' . $selected_cand['application_id']
                                );
                                ?>
                                <a class="button button-primary daw-user-interview__evidence-button" href="<?= esc_url( $evidence_url ) ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span>Unduh PDF Bukti Wawancara</a>
                            <?php endif; ?>
                        </div>
                        <?php if ( $can_submit_hr_user_interview ) : ?>
                            <form class="daw-hr-interview__card daw-hr-interview__form" method="post" action="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-user-interview', 'view' => 'notes', 'application_id' => $selected_cand['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">
                                <h2>Penilaian Wawancara User oleh Admin HR</h2>
                                <?php wp_nonce_field( 'daw_save_user_interview', 'daw_user_interview_nonce' ); ?>
                                <input type="hidden" name="daw_ud_action" value="save_user_interview" />
                                <input type="hidden" name="candidate_code" value="<?= esc_attr( (string) $selected_cand['application_id'] ) ?>" />
                                <fieldset class="daw-hr-interview__choice-group daw-hr-interview__aspect-ratings">
                                    <legend>Penilaian Aspek <b>*</b></legend>
                                    <?php foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) : ?>
                                        <label class="daw-ud-rating-row"><?= esc_html( $label ) ?><select name="aspect_ratings[<?= esc_attr( $key ) ?>]" required><option value="">Pilih penilaian...</option><?php foreach ( Recruitment_Database::INTERVIEW_RATING_OPTIONS as $rating_option ) : ?><option value="<?= esc_attr( $rating_option ) ?>" <?= selected( (string) ( $hr_submission_ratings[ $key ] ?? '' ), $rating_option, false ) ?>><?= esc_html( $rating_option ) ?></option><?php endforeach; ?></select></label>
                                    <?php endforeach; ?>
                                </fieldset>
                                <label>Nama Pewawancara <b>*</b><input type="text" name="interviewer" value="<?= esc_attr( (string) ( $hr_interview_submission['interviewer'] ?? $current_interviewer_name ) ) ?>" maxlength="100" required /></label>
                                <fieldset class="daw-ud-recommendation"><legend>Rekomendasi <b>*</b></legend><div><?php foreach ( [ 'Diterima', 'Dipertimbangkan', 'Tidak Diterima' ] as $recommendation ) : ?><label><input type="radio" name="recommendation" value="<?= esc_attr( $recommendation ) ?>" <?= checked( (string) ( $hr_interview_submission['recommendation'] ?? '' ), $recommendation, false ) ?> required /><span><?= esc_html( $recommendation ) ?></span></label><?php endforeach; ?></div></fieldset>
                                <label>Catatan Wawancara<textarea name="interview_notes" rows="4" maxlength="2000"><?= esc_textarea( (string) ( $hr_interview_submission['notes'] ?? '' ) ) ?></textarea></label>
                                <button class="button button-primary" type="submit">Simpan Hasil Wawancara User</button>
                            </form>
                        <?php endif; ?>
                        <?php if ( ! empty( $selected_cand['has_result'] ) && 'Pending' === $selected_cand['final_decision'] ) : ?>
                            <details class="daw-user-interview__transfer">
                                <summary>Pindahkan ke Departemen Lain</summary>
                                <?php if ( ! $round_history_available ) : ?>
                                    <p>Transfer belum aktif. Terapkan migrasi Oracle 027 agar hasil wawancara lama tersimpan sebagai riwayat.</p>
                                <?php elseif ( empty( $transfer_accounts ) ) : ?>
                                    <p>Tidak ada akun aktif dari departemen lain yang dapat dipilih.</p>
                                <?php else : ?>
                                    <form method="post" action="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-user-interview', 'view' => 'notes', 'application_id' => $selected_cand['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">
                                        <?php wp_nonce_field( 'daw_transfer_user_interview_department_' . $selected_cand['application_id'] ); ?>
                                        <input type="hidden" name="daw_user_interview_transfer_action" value="transfer_department" />
                                        <input type="hidden" name="application_id" value="<?= esc_attr( (string) $selected_cand['application_id'] ) ?>" />
                                        <input type="hidden" name="candidate_id" value="<?= esc_attr( (string) $selected_cand['id'] ) ?>" />
                                        <label>
                                            <span>Departemen dan pewawancara tujuan</span>
                                            <select name="department_account_id" required>
                                                <option value="">Pilih departemen</option>
                                                <?php foreach ( $transfer_accounts as $account ) : ?>
                                                    <option value="<?= esc_attr( (string) $account['id'] ) ?>"><?= esc_html( (string) $account['department'] . ' — ' . (string) $account['full_name'] ) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label>
                                            <span>Alasan pemindahan</span>
                                            <textarea name="transfer_reason" maxlength="1000" rows="2" required></textarea>
                                        </label>
                                        <button class="button" type="submit">Pindahkan &amp; Minta Jadwal Baru</button>
                                    </form>
                                <?php endif; ?>
                            </details>
                        <?php endif; ?>
                    </section>
                </div>
                <?php if ( ! empty( $interview_history ) ) : ?>
                    <details class="daw-user-interview__round-history">
                        <summary>Riwayat Wawancara Sebelumnya <span><?= esc_html( (string) count( $interview_history ) ) ?></span></summary>
                        <?php foreach ( $interview_history as $past_interview ) : ?>
                            <article>
                                <header><strong><?= esc_html( $past_interview['department'] ?: 'Departemen tidak tercatat' ) ?></strong><span><?= esc_html( $past_interview['interview_date'] ?: 'Tanggal tidak tercatat' ) ?></span></header>
                                <p><?= esc_html( $past_interview['recommendation'] ?: 'Tanpa rekomendasi' ) ?><?= '' !== (string) ( $past_interview['score'] ?? '' ) ? ' · ' . esc_html( $past_interview['score'] . '/100' ) : '' ?><?= '' !== (string) ( $past_interview['interviewer'] ?? '' ) ? ' · ' . esc_html( $past_interview['interviewer'] ) : '' ?></p>
                                <?php if ( '' !== trim( (string) ( $past_interview['notes'] ?? '' ) ) ) : ?><p><?= nl2br( esc_html( $past_interview['notes'] ) ) ?></p><?php endif; ?>
                                <small>Dipindahkan <?= esc_html( $past_interview['transferred_at'] ?: '—' ) ?> oleh <?= esc_html( $past_interview['transferred_by'] ?: 'HR' ) ?><?= '' !== trim( (string) ( $past_interview['transfer_reason'] ?? '' ) ) ? ' · ' . esc_html( $past_interview['transfer_reason'] ) : '' ?></small>
                            </article>
                        <?php endforeach; ?>
                    </details>
                <?php endif; ?>
            <?php else : ?>
                <div class="daw-empty-state" style="padding:40px; text-align:center; background:#fff; border-radius:8px;">Belum ada kandidat yang tersedia untuk wawancara user.</div>
            <?php endif; ?>
        <?php elseif ( $show_results ) : ?>
            <?php if ( $database_error ) : ?><div class="notice notice-error"><p>Data hasil wawancara User belum dapat dimuat dari Oracle. Silakan coba kembali.</p></div><?php endif; ?>
            <div class="daw-user-results__heading">
                <div><h1>Detail Hasil Wawancara User</h1><p>Rekap hasil wawancara user yang telah disampaikan oleh Kepala Departemen. Data ini hanya untuk review HR — bukan tempat HR melakukan wawancara user.</p></div>
            </div>
            <section class="daw-user-results__stats" aria-label="Ringkasan hasil wawancara User">
                <article><span>Total Diwawancarai</span><strong><?= esc_html( (string) $result_stats['total'] ) ?></strong></article>
                <article><span>Rekomendasi Diterima</span><strong class="is-green"><?= esc_html( (string) $result_stats['good'] ) ?></strong></article>
                <article><span>Diterima</span><strong class="is-green"><?= esc_html( (string) $result_stats['accepted'] ) ?></strong></article>
                <article><span>Menunggu Keputusan</span><strong class="is-amber"><?= esc_html( (string) $result_stats['pending'] ) ?></strong></article>
            </section>
            <div class="daw-user-results__filter-bar">
                <nav class="daw-user-results__filters daw-user-results__filters--departments" aria-label="Filter departemen">
                    <a class="<?= '' === $result_department ? 'is-active' : '' ?>" href="<?= esc_url( $result_filter_url( [ 'department' => '' ] ) ) ?>">Semua</a>
                    <?php foreach ( $result_departments as $department_name ) : ?>
                        <a class="<?= $result_department === $department_name ? 'is-active' : '' ?>" href="<?= esc_url( $result_filter_url( [ 'department' => $department_name ] ) ) ?>"><?= esc_html( $department_name ) ?></a>
                    <?php endforeach; ?>
                </nav>
                <nav class="daw-user-results__filters daw-user-results__filters--ratings" aria-label="Filter hasil wawancara">
                    <a class="<?= '' === $result_rating ? 'is-active' : '' ?>" href="<?= esc_url( $result_filter_url( [ 'rating' => '' ] ) ) ?>">Semua</a>
                    <?php foreach ( $result_ratings as $rating_name ) : ?>
                        <a class="<?= $result_rating === $rating_name ? 'is-active' : '' ?>" href="<?= esc_url( $result_filter_url( [ 'rating' => $rating_name ] ) ) ?>"><?= esc_html( $rating_name ) ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <section class="daw-user-results__list" aria-label="Daftar hasil wawancara User">
                <?php if ( empty( $filtered_result_candidates ) ) : ?>
                    <div class="daw-user-results__empty">Belum ada hasil wawancara yang sesuai dengan filter.</div>
                <?php else : ?>
                    <?php foreach ( $filtered_result_candidates as $candidate ) :
                        $final_status_class = 'Diterima' === $candidate['final_decision'] ? 'is-accepted' : ( 'Ditolak' === $candidate['final_decision'] ? 'is-rejected' : 'is-pending' );
                        $rating_class = 'Diterima' === $candidate['recommendation'] ? 'is-good' : ( 'Dipertimbangkan' === $candidate['recommendation'] ? 'is-consider' : ( 'Tidak Diterima' === $candidate['recommendation'] ? 'is-not-recommended' : 'is-unavailable' ) );
                        ?>
                        <details class="daw-user-results__item" <?= (int) ( $_GET['application_id'] ?? 0 ) === $candidate['application_id'] ? 'open' : '' ?>>
                            <summary>
                                <span class="daw-user-results__avatar" aria-hidden="true"><?= esc_html( strtoupper( substr( $candidate['name'], 0, 2 ) ) ) ?></span>
                                <span class="daw-user-results__identity"><strong><?= esc_html( $candidate['name'] ) ?></strong><small><?= esc_html( $candidate['code'] . ' · ' . $candidate['position'] . ' · ' . $candidate['department'] . ' · ' . $candidate['dealer'] ) ?></small></span>
                                <span class="daw-user-results__badges"><span class="daw-user-results__badge <?= esc_attr( $rating_class ) ?>"><?= esc_html( $candidate['recommendation'] ?: 'Belum dinilai' ) ?></span><span class="daw-user-results__badge <?= esc_attr( $final_status_class ) ?>">Final: <?= esc_html( $candidate['final_decision'] ) ?></span></span>
                                <span class="daw-user-results__interviewer"><?= esc_html( $candidate['interviewer'] ?: 'Interviewer belum tercatat' ) ?><small><?= esc_html( $candidate['interview_date'] ) ?></small></span>
                                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                            </summary>
                            <div class="daw-user-results__details">
                                <dl><div><dt>Departemen</dt><dd><?= esc_html( $candidate['department'] ) ?></dd></div><div><dt>Interviewer</dt><dd><?= esc_html( $candidate['interviewer'] ?: '—' ) ?></dd></div><div><dt>Tanggal Wawancara</dt><dd><?= esc_html( $candidate['interview_date'] ) ?></dd></div><div><dt>Hasil User</dt><dd><?= esc_html( $candidate['recommendation'] ?: 'Belum tersedia' ) ?><?= '' !== $candidate['score'] ? ' · ' . esc_html( $candidate['score'] . '/100' ) : '' ?></dd></div></dl>
                                <div class="daw-user-results__notes"><strong>Catatan Wawancara User</strong><p><?= '' !== $candidate['notes'] ? nl2br( esc_html( $candidate['notes'] ) ) : 'Tidak ada catatan wawancara.' ?></p></div>
                                <?php if ( 'Pending' === $candidate['final_decision'] ) : ?><a class="daw-user-results__final-link" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-final-decision', 'section' => 'decision', 'application_id' => $candidate['application_id'] ], admin_url( 'admin.php' ) ) ) ?>">Lanjut ke Final Decision</a><?php endif; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php else : ?>
            <?php if ( $database_error ) : ?><div class="notice notice-error"><p>Data wawancara User belum dapat dimuat dari Oracle. Silakan coba kembali.</p></div><?php endif; ?>
            <section class="daw-interview-screen__stats" aria-label="Ringkasan wawancara user">
                <article class="is-waiting"><strong><?= esc_html( (string) $stats['waiting'] ) ?></strong><span>Menunggu Wawancara</span></article>
                <article class="is-scheduled"><strong><?= esc_html( (string) $stats['interviewed'] ) ?></strong><span>Sudah Diwawancarai</span></article>
                <article class="is-passed"><strong><?= esc_html( (string) $stats['passed'] ) ?></strong><span>Rekomendasi Diterima</span></article>
                <article class="is-failed"><strong><?= esc_html( (string) $stats['failed'] ) ?></strong><span>Rekomendasi Tidak Diterima</span></article>
            </section>
            <section class="daw-user-interview__panel daw-interview-screen__panel" aria-labelledby="user-interview-title">
                <div class="daw-interview-screen__panel-heading">
                    <h2 id="user-interview-title">Daftar Kandidat</h2>
                    <nav class="daw-ud-pills daw-interview-screen__status-filters" aria-label="Filter status wawancara User">
                        <a class="<?= '' === $user_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $user_status_url( '' ) ) ?>" <?= '' === $user_status_filter ? 'aria-current="page"' : '' ?>>Semua <span><?= esc_html( (string) count( $candidates ) ) ?></span></a>
                        <a class="<?= 'Menunggu' === $user_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $user_status_url( 'Menunggu' ) ) ?>" <?= 'Menunggu' === $user_status_filter ? 'aria-current="page"' : '' ?>>Menunggu <span><?= esc_html( (string) $stats['waiting'] ) ?></span></a>
                        <a class="<?= 'Selesai' === $user_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $user_status_url( 'Selesai' ) ) ?>" <?= 'Selesai' === $user_status_filter ? 'aria-current="page"' : '' ?>>Selesai <span><?= esc_html( (string) $stats['interviewed'] ) ?></span></a>
                    </nav>
                    <a class="daw-user-results__queue-link" href="<?= esc_url( $results_url ) ?>">Detail Hasil Wawancara User</a>
                </div>
                <div class="daw-user-interview__table-wrap">
                    <table class="daw-interview-screen__table daw-interview-screen__table--user">
                        <caption class="screen-reader-text">Daftar kandidat wawancara user</caption>
                        <thead>
                            <tr>
                                <th scope="col">Kandidat</th>
                                <th scope="col">Posisi</th>
                                <th scope="col">Dealer</th>
                                <th scope="col">Wilayah</th>
                                <th scope="col">Hasil Wawancara HR</th>
                                <th scope="col">Tgl Wawancara User</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ( ! empty( $filtered_candidates ) ) : ?>
                                <?php foreach ( $filtered_candidates as $candidate ) : ?>
                                    <tr>
                                        <td>
                                            <span class="daw-user-interview__candidate"><?= esc_html( $candidate['name'] ) ?></span>
                                            <small class="daw-user-interview__code"><?= esc_html( $candidate['code'] ) ?></small>
                                        </td>
                                        <td><?= esc_html( $candidate['position'] ) ?></td>
                                        <td><?= esc_html( $candidate['dealer'] ) ?></td>
                                        <td><?= esc_html( $candidate['region'] ) ?></td>
                                        <td><span class="daw-interview-screen__result"><?= esc_html( $candidate['hr_result'] ) ?></span></td>
                                        <td><?= esc_html( $candidate['interview_date'] ) ?></td>
                                        <td class="daw-interview-screen__td-status"><span class="daw-interview-screen__status <?= esc_attr( $candidate['status_class'] ) ?>"><?= esc_html( $candidate['status'] ) ?></span></td>
                                        <td class="daw-interview-screen__td-action"><a class="daw-interview-screen__action" href="<?= esc_url( add_query_arg( [ 'view' => 'notes', 'candidate_id' => $candidate['id'], 'application_id' => $candidate['application_id'] ], $list_url ) ) ?>">Lihat Hasil</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr><td colspan="8" style="text-align:center; padding:32px 16px; color:#6b7280;">Tidak ada kandidat pada status ini.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php if ( defined( 'RECRUITMENT_SANDBOX' ) ) : ?>
    <?php require recruitment_get_plugin_path( 'public/components/screen-explorer.php' ); ?>
<?php endif; ?>
