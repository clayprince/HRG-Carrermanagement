<?php
$hr_identity = recruitment_get_current_hr_identity();
$display_name = $hr_identity['name'];
$list_url = recruitment_get_admin_url( 'hr-interview' );

$database = new Recruitment_Database();
$candidates = $database->get_hr_interview_candidates();
$load_error = $database->has_error();
$reviewed_candidates = [];
$reviewed_application_ids = [];
foreach ( $database->get_hr_interview_results() as $application ) {
	$result = strtoupper( trim( (string) ( $application['hr_interview_result'] ?? '' ) ) );
	$reviewed_application_id = absint( $application['application_id'] ?? 0 );
	if ( $reviewed_application_id < 1 || isset( $reviewed_application_ids[ $reviewed_application_id ] ) || ! in_array( $result, [ 'LOLOS', 'TIDAK_LOLOS' ], true ) ) {
		continue;
	}
	$reviewed_application_ids[ $reviewed_application_id ] = true;

	$reviewed_candidates[] = [
		'application_id' => $reviewed_application_id,
		'applicant_id' => absint( $application['applicant_id'] ?? 0 ),
		'candidate_id' => absint( $application['candidate_id'] ?? 0 ),
		'status' => (string) ( $application['status'] ?? '' ),
		'candidate_name' => (string) ( $application['candidate_name'] ?? 'Pelamar' ),
		'candidate_email' => (string) ( $application['candidate_email'] ?? '' ),
		'created_at' => (string) ( $application['created_at'] ?? '' ),
		'position' => (string) ( $application['position'] ?? 'Posisi belum ditentukan' ),
		'department' => (string) ( $application['department'] ?? '' ),
		'department_id' => (string) ( $application['department_id'] ?? '' ),
		'location' => (string) ( $application['location'] ?? '' ),
		'dealer' => (string) ( $application['dealer'] ?? '' ),
		'psychotest_score' => $application['psychotest_score'] ?? null,
		'scheduled_interview_date' => (string) ( $application['hr_interview_date'] ?? '' ),
		'scheduled_interview_time' => '',
		'scheduled_interview_method' => '',
		'scheduled_interview_location' => '',
		'scheduled_interview_link' => '',
		'scheduled_interviewer' => (string) ( $application['hr_interviewer'] ?? '' ),
		'hr_booking_confirmed' => 1,
		'interview_status' => 'Dinilai',
		'hr_interview_result' => $result,
		'hr_interview_rating' => (string) ( $application['hr_interview_rating'] ?? '' ),
		'hr_interview_recommendation' => (string) ( $application['hr_interview_recommendation'] ?? '' ),
		'hr_interviewer' => (string) ( $application['hr_interviewer'] ?? '' ),
		'hr_interview_date' => (string) ( $application['hr_interview_date'] ?? '' ),
		'hr_interview_notes' => (string) ( $application['hr_interview_notes'] ?? '' ),
		'hr_department_notes' => (string) ( $application['hr_department_notes'] ?? '' ),
		'user_interview_mode' => strtoupper( trim( (string) ( $application['user_interview_mode'] ?? 'DEPARTMENT' ) ) ),
		'user_interview_assignee_id' => absint( $application['user_interview_assignee_id'] ?? 0 ),
		'assigned_department_id' => (string) ( $application['assigned_department_id'] ?? '' ),
		'hr_aspect_ratings_json' => (string) ( $application['hr_aspect_ratings_json'] ?? '' ),
		'hr_psychotest_checklist_json' => (string) ( $application['hr_psychotest_checklist_json'] ?? '' ),
		'assigned_department' => (string) ( $application['assigned_department'] ?? '' ),
	];
}
$load_error = $load_error || $database->has_error();
$candidates = array_values(
	array_filter(
		$candidates,
		static fn ( array $candidate ): bool => ! isset( $reviewed_application_ids[ absint( $candidate['application_id'] ?? 0 ) ] )
	)
);
foreach ( $candidates as &$candidate ) {
	$is_scheduled = 1 === (int) ( $candidate['hr_booking_confirmed'] ?? 0 )
		|| ! empty( $candidate['scheduled_interview_date'] );
	$candidate['interview_status'] = $is_scheduled ? 'Terjadwal' : 'Menunggu Jadwal';
}
unset( $candidate );
$all_candidates = array_merge( $candidates, $reviewed_candidates );
$interview_status_filter = sanitize_text_field( wp_unslash( $_GET['interview_status'] ?? '' ) );
if ( ! in_array( $interview_status_filter, [ '', 'Menunggu Jadwal', 'Terjadwal', 'Dinilai' ], true ) ) {
	$interview_status_filter = '';
}
$interview_stats = [ 'waiting' => 0, 'scheduled' => 0, 'reviewed' => 0, 'passed' => 0, 'failed' => 0 ];
foreach ( $all_candidates as $candidate ) {
	$key = [
		'Menunggu Jadwal' => 'waiting',
		'Terjadwal' => 'scheduled',
		'Dinilai' => 'reviewed',
	][ $candidate['interview_status'] ];
	++$interview_stats[ $key ];
	if ( 'Dinilai' === $candidate['interview_status'] ) {
		if ( 'LOLOS' === strtoupper( trim( (string) ( $candidate['hr_interview_result'] ?? '' ) ) ) ) {
			++$interview_stats['passed'];
		} else {
			++$interview_stats['failed'];
		}
	}
}
$filtered_candidates = array_values(
	array_filter(
		$all_candidates,
		static fn ( array $candidate ): bool => '' === $interview_status_filter || $interview_status_filter === $candidate['interview_status']
	)
);
$departments = $database->get_departments();
$load_error = $load_error || $database->has_error();
$department_accounts = array_values(
	array_filter(
		$database->get_department_accounts(),
		static fn ( array $account ): bool => 'ACTIVE' === strtoupper( trim( (string) ( $account['status'] ?? '' ) ) )
	)
);
$load_error = $load_error || $database->has_error();
$hr_accounts = $database->get_active_hr_accounts();
$load_error = $load_error || $database->has_error();
$evaluation_schema_available = $database->is_interview_evaluation_schema_available();
$routing_schema_available = $database->is_hr_user_interview_routing_schema_available();

$application_id = absint( $_GET['application_id'] ?? 0 );
$selected_candidate = null;
foreach ( $all_candidates as $candidate ) {
	if ( $application_id === absint( $candidate['application_id'] ?? 0 ) ) {
		$selected_candidate = $candidate;
		break;
	}
}
$is_hr_result_saved = $selected_candidate && 'Dinilai' === ( $selected_candidate['interview_status'] ?? '' );
$selected_photo_url = '';
$hr_evidence_url = '';
if ( $selected_candidate ) {
	$profile_database = new Recruitment_Database();
	$application_profile = $profile_database->get_admin_application_profile( (string) $selected_candidate['application_id'] );
	$candidate_profile_id = absint( $application_profile['application']['candidate_id'] ?? 0 );
	$profile_photo = $application_profile['profile']['profile_details']['documents']['profile_photo'] ?? null;
	if ( $candidate_profile_id > 0 && is_array( $profile_photo ) && '' !== trim( (string) ( $profile_photo['key'] ?? '' ) ) ) {
		$selected_photo_url = recruitment_get_public_url(
			'applicant-file',
			[
				'candidate_id' => $candidate_profile_id,
				'application_id' => $selected_candidate['application_id'],
				'document' => 'profile_photo',
				'v' => substr( (string) $profile_photo['key'], 0, 8 ),
			]
		);
	}
	if ( $is_hr_result_saved ) {
		$hr_evidence_url = wp_nonce_url(
			add_query_arg(
				[
					'action' => 'daw_download_hr_interview_evidence',
					'application_id' => $application_id,
				],
				admin_url( 'admin-post.php' )
			),
			'daw_download_hr_interview_evidence_' . $application_id
		);
	}
}

$history = [];
$hr_draft = [];
$draft_schema_available = false;
$draft_schema_error = false;
if ( $selected_candidate && ! $is_hr_result_saved ) {
	$history = $database->get_hr_interview_history( (string) $application_id );
	$load_error = $load_error || $database->has_error();
	$draft_schema_available = $database->is_hr_interview_draft_schema_available();
	$draft_schema_error = $database->has_error();
	$load_error = $load_error || $draft_schema_error;
	if ( $draft_schema_available ) {
		$hr_draft = $database->get_hr_interview_draft( (string) $application_id );
		$load_error = $load_error || $database->has_error();
	}
}

$latest_note = $history[0] ?? [];
$notice = sanitize_key( wp_unslash( $_GET['hr_interview'] ?? '' ) );
$saved_user_interview_mode = isset( $_GET['user_interview_mode'] ) && is_scalar( $_GET['user_interview_mode'] )
	? strtoupper( sanitize_key( wp_unslash( (string) $_GET['user_interview_mode'] ) ) )
	: 'DEPARTMENT';
$notice_error = isset( $_GET['error'] ) && is_scalar( $_GET['error'] )
	? sanitize_text_field( wp_unslash( (string) $_GET['error'] ) )
	: 'Keputusan belum tersimpan. Kandidat masih berada di Wawancara HR.';
$selected_department = $selected_candidate
	? trim( (string) ( $selected_candidate['department'] ?? '' ) )
	: trim( (string) ( $latest_note['department'] ?? '' ) );
$selected_department_id = trim( (string) ( $selected_candidate['department_id'] ?? '' ) );
foreach ( $departments as $department ) {
	$department_id = (string) ( $department['id'] ?? '' );
	$department_name = trim( (string) ( $department['name'] ?? '' ) );
	if (
		( '' !== $selected_department_id && $selected_department_id === $department_id )
		|| ( '' === $selected_department_id && 0 === strcasecmp( $department_name, $selected_department ) )
	) {
		$selected_department = $department_name;
		$selected_department_id = $department_id;
		break;
	}
}
$selected_target_department_id = trim( (string) ( $latest_note['assigned_department_id'] ?? '' ) );
if ( '' === $selected_target_department_id && '' !== trim( (string) ( $latest_note['department'] ?? '' ) ) ) {
	foreach ( $departments as $department ) {
		if ( 0 === strcasecmp( trim( (string) ( $department['name'] ?? '' ) ), trim( (string) $latest_note['department'] ) ) ) {
			$selected_target_department_id = (string) ( $department['id'] ?? '' );
			break;
		}
	}
}
if ( '' === $selected_target_department_id ) {
	$selected_target_department_id = $selected_department_id;
}
$selected_account_id = (string) ( $latest_note['assigned_account_id'] ?? '' );
if ( ! in_array( $selected_account_id, array_map( static fn ( array $account ): string => (string) $account['id'], $department_accounts ), true ) ) {
	$selected_account_id = '';
}
if ( '' === $selected_account_id && '' !== $selected_target_department_id ) {
	$target_accounts = array_values(
		array_filter(
			$department_accounts,
			static fn ( array $account ): bool => $selected_target_department_id === (string) ( $account['department_id'] ?? '' )
		)
	);
	if ( 1 === count( $target_accounts ) ) {
		$selected_account_id = (string) $target_accounts[0]['id'];
	}
}
$interview_date = (string) ( $latest_note['interview_date'] ?? $selected_candidate['hr_interview_date'] ?? $selected_candidate['scheduled_interview_date'] ?? current_time( 'Y-m-d' ) );
$interviewer_name = trim( (string) ( $latest_note['interviewer'] ?? $selected_candidate['hr_interviewer'] ?? $selected_candidate['scheduled_interviewer'] ?? $display_name ) );
$saved_aspect_ratings = json_decode( (string) ( $latest_note['aspect_ratings_json'] ?? $selected_candidate['hr_aspect_ratings_json'] ?? '' ), true );
$saved_aspect_ratings = is_array( $saved_aspect_ratings ) ? $saved_aspect_ratings : [];
$saved_psychotest_checklist = json_decode( (string) ( $latest_note['psychotest_checklist_json'] ?? $selected_candidate['hr_psychotest_checklist_json'] ?? '' ), true );
$saved_psychotest_checklist = is_array( $saved_psychotest_checklist ) ? $saved_psychotest_checklist : [];
$online_psychotest_statuses = $selected_candidate && ! $is_hr_result_saved
	? recruitment_get_online_psychotest_completion_statuses(
		absint( $selected_candidate['candidate_id'] ?? 0 ),
		$application_id
	)
	: [];
$scheduled_date_timestamp = ! empty( $selected_candidate['scheduled_interview_date'] )
	? strtotime( (string) $selected_candidate['scheduled_interview_date'] )
	: false;
$scheduled_interview_date = $scheduled_date_timestamp ? date_i18n( 'j F Y', $scheduled_date_timestamp ) : '—';
$hr_booking_confirmed = $selected_candidate
	&& ! $is_hr_result_saved
	? 1 === (int) ( $selected_candidate['hr_booking_confirmed'] ?? 0 )
		|| ( ! empty( $selected_candidate['scheduled_interview_date'] ) && 1 !== (int) ( $selected_candidate['hr_booking_confirmed'] ?? 0 ) )
	: false;
$normalized_saved_ratings = Recruitment_Database::normalize_interview_aspect_ratings( $saved_aspect_ratings );
$interview_status_url = static function ( string $status ) use ( $list_url ): string {
	return add_query_arg( [ 'interview_status' => $status ], $list_url );
};
$selected_status_label = $selected_candidate ? (string) ( $selected_candidate['interview_status'] ?? '' ) : '';
$selected_status_filter = [
	'Menunggu Jadwal' => 'Menunggu Jadwal',
	'Terjadwal' => 'Terjadwal',
	'Dinilai' => 'Dinilai',
][ $selected_status_label ] ?? '';
?>
<div class="daw-user-interview daw-interview-screen<?= $selected_candidate ? '' : ' daw-interview-screen--list' ?>">
	<?php
	$daw_admin_topbar_label = $selected_candidate ? 'Catatan Wawancara HR' : 'Wawancara HR';
	require recruitment_get_plugin_path( 'admin/components/header.php' );
	?>

	<main class="daw-user-interview__main">
		<?php if ( 'saved' === $notice ) : ?><div class="notice notice-success inline"><p>Keputusan tersimpan. Kandidat dirutekan ke Wawancara User <?= 'HR' === $saved_user_interview_mode ? 'Admin HR' : 'User Department' ?>.</p></div><?php elseif ( 'failed' === $notice ) : ?><div class="notice notice-success inline"><p>Keputusan tersimpan. Kandidat dinyatakan tidak lolos.</p></div><?php elseif ( 'save_error' === $notice ) : ?><div class="notice notice-error inline" role="alert"><p><?= esc_html( $notice_error ) ?></p></div><?php endif; ?>
		<?php if ( ! $is_hr_result_saved && ! $evaluation_schema_available ) : ?><div class="notice notice-warning inline" role="alert"><p>Form penilaian terstruktur belum dapat disimpan. Minta pemilik Oracle meninjau dan menerapkan migrasi 025 terlebih dahulu.</p></div><?php endif; ?>
		<?php if ( ! $is_hr_result_saved && ! $routing_schema_available ) : ?><div class="notice notice-warning inline" role="alert"><p>Rute Wawancara User belum tersedia. Minta pemilik Oracle meninjau dan menerapkan migrasi 028 terlebih dahulu.</p></div><?php endif; ?>
		<?php if ( $selected_candidate && ! $is_hr_result_saved && ! $draft_schema_available && ! $draft_schema_error ) : ?><div class="notice notice-warning inline" role="alert"><p>Simpan otomatis catatan belum tersedia. Minta pemilik Oracle meninjau dan menerapkan migrasi 026.</p></div><?php endif; ?>
		<?php if ( $load_error ) : ?><div class="notice notice-error inline" role="alert"><p>Data wawancara HR, akun tujuan, atau riwayat catatan tidak dapat dimuat dari Oracle. Periksa penerapan migrasi database yang diperlukan.</p></div><?php endif; ?>

		<?php if ( $selected_candidate ) : ?>
			<a class="daw-user-interview__back" href="<?= esc_url( add_query_arg( [ 'interview_status' => $selected_status_filter ], $list_url ) ) ?>"><span aria-hidden="true">&#8249;</span> Kembali ke Daftar Wawancara</a>
			<nav class="daw-ud-pills" aria-label="Status wawancara HR">
				<a class="<?= 'Menunggu Jadwal' === $selected_status_label ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Menunggu Jadwal' ) ) ?>" <?= 'Menunggu Jadwal' === $selected_status_label ? 'aria-current="page"' : '' ?>>Menunggu <span><?= esc_html( (string) $interview_stats['waiting'] ) ?></span></a>
				<a class="<?= 'Terjadwal' === $selected_status_label ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Terjadwal' ) ) ?>" <?= 'Terjadwal' === $selected_status_label ? 'aria-current="page"' : '' ?>>Terjadwal <span><?= esc_html( (string) $interview_stats['scheduled'] ) ?></span></a>
				<a class="<?= 'Dinilai' === $selected_status_label ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Dinilai' ) ) ?>" <?= 'Dinilai' === $selected_status_label ? 'aria-current="page"' : '' ?>>Dinilai <span><?= esc_html( (string) $interview_stats['reviewed'] ) ?></span></a>
			</nav>

			<div class="daw-hr-interview__detail-grid">
				<section class="daw-hr-interview__card" aria-labelledby="hr-candidate-title">
					<h2 id="hr-candidate-title">Kandidat</h2>
					<div class="daw-hr-interview__candidate-profile">
						<span class="daw-hr-interview__candidate-avatar" aria-hidden="true">
							<?php if ( '' !== $selected_photo_url ) : ?><img class="daw-hr-interview__candidate-avatar-photo" src="<?= esc_url( $selected_photo_url ) ?>" alt="" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';"><?php endif; ?>
							<span class="daw-hr-interview__candidate-avatar-fallback" <?= '' !== $selected_photo_url ? 'style="display:none;"' : '' ?>><?= esc_html( strtoupper( substr( (string) ( $selected_candidate['candidate_name'] ?? 'PL' ), 0, 2 ) ) ) ?></span>
						</span>
						<span><strong><?= esc_html( (string) ( $selected_candidate['candidate_name'] ?? 'Pelamar' ) ) ?></strong><small>DAW-<?= esc_html( gmdate( 'Y', strtotime( (string) ( $selected_candidate['created_at'] ?? 'now' ) ) ?: time() ) ) ?>-<?= esc_html( str_pad( (string) ( $selected_candidate['candidate_id'] ?? $application_id ), 6, '0', STR_PAD_LEFT ) ) ?></small></span>
					</div>
					<dl class="daw-hr-interview__candidate-facts">
						<div><dt>Posisi</dt><dd><?= esc_html( (string) ( $selected_candidate['position'] ?? 'Posisi belum ditentukan' ) ) ?></dd></div>
						<div><dt>Departemen</dt><dd><?= esc_html( '' !== $selected_department ? $selected_department : 'Belum diatur pada lowongan' ) ?></dd></div>
						<div><dt>Cabang / Lokasi</dt><dd><?= esc_html( (string) ( $selected_candidate['location'] ?? 'Belum ditentukan' ) ) ?></dd></div>
						<div><dt>Dealer</dt><dd><?= esc_html( (string) ( $selected_candidate['dealer'] ?? '—' ) ) ?></dd></div>
						<div><dt>Tgl Wawancara</dt><dd><?= esc_html( $scheduled_interview_date ) ?></dd></div>
						<div><dt>Waktu</dt><dd><?= esc_html( (string) ( $selected_candidate['scheduled_interview_time'] ?? '—' ) ) ?></dd></div>
						<?php if ( ! empty( $selected_candidate['scheduled_interview_method'] ) ) : ?><div><dt>Metode</dt><dd><?= esc_html( 'ONLINE' === strtoupper( (string) $selected_candidate['scheduled_interview_method'] ) ? 'Online' : ( 'OFFLINE' === strtoupper( (string) $selected_candidate['scheduled_interview_method'] ) ? 'Tatap muka' : (string) $selected_candidate['scheduled_interview_method'] ) ) ?></dd></div><?php endif; ?>
						<?php if ( ! empty( $selected_candidate['scheduled_interview_location'] ) ) : ?><div><dt>Lokasi/Platform</dt><dd><?= esc_html( (string) $selected_candidate['scheduled_interview_location'] ) ?></dd></div><?php endif; ?>
						<?php if ( ! empty( $selected_candidate['scheduled_interview_link'] ) ) : ?><div><dt>Link Wawancara</dt><dd><a href="<?= esc_url( (string) $selected_candidate['scheduled_interview_link'] ) ?>" target="_blank" rel="noopener noreferrer"><?= esc_html( (string) $selected_candidate['scheduled_interview_link'] ) ?></a></dd></div><?php endif; ?>
					</dl>
					<a class="daw-hr-interview__profile-link" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-applicants', 'application_id' => $application_id ], admin_url( 'admin.php' ) ) ) ?>">Lihat Profil Lengkap</a>
				</section>

				<div class="daw-hr-interview__detail-content">
					<section class="daw-hr-interview__card" aria-labelledby="hr-notes-title">
						<?php if ( $is_hr_result_saved ) : ?>
							<div class="daw-ud-panel-heading"><div><h2 id="hr-notes-title">Preview Hasil Wawancara HR</h2><p>Hasil tersimpan · Hanya baca</p></div><span class="daw-ud-status <?= 'LOLOS' === strtoupper( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ? 'disetujui' : 'ditolak' ?>"><?= 'LOLOS' === strtoupper( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ? 'ACC / Lolos' : 'Tidak Lolos' ?></span></div>
							<p class="daw-hr-interview__evidence-action"><a class="button button-primary" href="<?= esc_url( $hr_evidence_url ) ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span>Unduh PDF Bukti Wawancara HR</a></p>
							<div class="daw-ud-result-panel">
								<div class="daw-ud-saved-result">
									<div class="<?= 'LOLOS' !== strtoupper( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ? 'daw-hr-interview__result--rejected' : '' ?>"><small>Skor Total</small><strong><?= esc_html( is_array( $normalized_saved_ratings ) ? (string) $normalized_saved_ratings['total_score'] : '—' ) ?><small>/100</small></strong></div>
									<div class="daw-ud-result-meta">
										<div><small>Keputusan HR</small><strong><?= 'LOLOS' === strtoupper( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ? 'ACC / Lolos' : 'Tidak Lolos' ?></strong></div>
										<div><small>Rekomendasi</small><strong><?= esc_html( (string) ( $selected_candidate['hr_interview_recommendation'] ?? '—' ) ?: '—' ) ?></strong></div>
										<div><small>Penilaian</small><strong><?= esc_html( (string) ( $selected_candidate['hr_interview_rating'] ?? '—' ) ?: '—' ) ?></strong></div>
										<div><small>Pewawancara</small><strong><?= esc_html( $interviewer_name ?: '—' ) ?></strong></div>
										<div><small>Tanggal Wawancara</small><strong><?= esc_html( $scheduled_interview_date ) ?></strong></div>
										<div><small>Departemen Penempatan</small><strong><?= esc_html( (string) ( $selected_candidate['assigned_department'] ?? '' ) ?: '—' ) ?></strong></div>
										<?php if ( 'LOLOS' === strtoupper( (string) ( $selected_candidate['hr_interview_result'] ?? '' ) ) ) : ?><div><small>Rute Wawancara User</small><strong><?= 'HR' === ( $selected_candidate['user_interview_mode'] ?? '' ) ? 'Admin HR' : 'User Department' ?></strong></div><?php endif; ?>
									</div>
								</div>
								<h3>Penilaian per Aspek</h3>
								<?php if ( ! empty( $saved_aspect_ratings ) ) : ?>
									<div class="daw-ud-readonly-ratings"><?php foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) : ?><div><span><?= esc_html( $label ) ?></span><strong><?= esc_html( (string) ( $saved_aspect_ratings[ $key ] ?? '—' ) ) ?></strong></div><?php endforeach; ?></div>
								<?php else : ?>
									<p>Rincian penilaian aspek tidak tersedia untuk hasil ini.</p>
								<?php endif; ?>
								<section class="daw-ud-saved-notes"><h3>Catatan Wawancara</h3><p><?= '' !== trim( (string) ( $selected_candidate['hr_interview_notes'] ?? '' ) ) ? nl2br( esc_html( (string) $selected_candidate['hr_interview_notes'] ) ) : 'Tidak ada catatan.' ?></p></section>
								<?php if ( '' !== trim( (string) ( $selected_candidate['hr_department_notes'] ?? '' ) ) ) : ?><section class="daw-ud-saved-notes"><h3>Catatan Penempatan</h3><p><?= nl2br( esc_html( (string) $selected_candidate['hr_department_notes'] ) ) ?></p></section><?php endif; ?>
								<section class="daw-ud-saved-notes"><h3>Checklist Psikotes</h3><div class="daw-hr-interview__psychotest-checklist">
									<?php foreach ( Recruitment_Database::ONLINE_PSYCHOTESTS as $key => $label ) : ?><div><span><?= esc_html( $label ) ?></span><strong><?= 'completed' === ( $saved_psychotest_checklist[ $key ] ?? 'not_completed' ) ? 'Selesai (online)' : 'Belum selesai' ?></strong></div><?php endforeach; ?>
									<?php foreach ( Recruitment_Database::OFFLINE_PSYCHOTESTS as $key => $label ) : ?><div><span><?= esc_html( $label ) ?></span><strong><?= 'completed' === ( $saved_psychotest_checklist[ $key ] ?? 'not_completed' ) ? 'Selesai' : 'Belum selesai' ?></strong></div><?php endforeach; ?>
								</div></section>
							</div>
						<?php else : ?>
						<h2 id="hr-notes-title">Catatan Wawancara HR</h2>
						<?php if ( ! $hr_booking_confirmed ) : ?>
							<div class="notice notice-warning inline" role="status">
								<p><strong>Menunggu Jadwal Wawancara</strong><br>Pelamar belum memesan jadwal wawancara HR. Form penilaian dan keputusan akan tersedia setelah pemesanan dikonfirmasi.</p>
							</div>
						<?php else : ?>
						<form class="daw-hr-interview__form" method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" data-hr-interview-form data-hr-vacancy-department-id="<?= esc_attr( $selected_department_id ) ?>" data-hr-draft-available="<?= $draft_schema_available ? '1' : '0' ?>" data-hr-evaluation-available="<?= $evaluation_schema_available ? '1' : '0' ?>" data-hr-routing-available="<?= $routing_schema_available ? '1' : '0' ?>" data-hr-draft-nonce="<?= esc_attr( wp_create_nonce( 'daw_autosave_hr_interview_draft_' . $application_id ) ) ?>">
							<input type="hidden" name="action" value="daw_save_hr_interview">
							<input type="hidden" name="application_id" value="<?= esc_attr( (string) $application_id ) ?>">
							<?php wp_nonce_field( 'daw_save_hr_interview_' . $application_id ); ?>
							<input type="hidden" name="intent" value="" data-hr-intent>

							<div class="daw-hr-interview__form-grid">
								<label>Nama Pewawancara <b>*</b>
									<input type="text" name="interviewer" value="<?= esc_attr( $interviewer_name ) ?>" maxlength="100" required>
								</label>
								<label>Tanggal Wawancara
									<input type="date" name="interview_date" value="<?= esc_attr( $interview_date ) ?>" required>
								</label>
							</div>

							<label>Catatan Wawancara
								<textarea name="notes" rows="3" maxlength="2000" placeholder="Catat observasi, poin diskusi, dan kesan umum kandidat..."><?= esc_textarea( array_key_exists( 'notes', $hr_draft ) ? (string) ( $hr_draft['notes'] ?? '' ) : (string) ( $latest_note['notes'] ?? '' ) ) ?></textarea>
							</label>
							<p class="daw-hr-interview__autosave" data-hr-draft-status role="status" aria-live="polite"><?= $draft_schema_available && ! empty( $hr_draft ) ? 'Draft tersimpan otomatis.' : ( $draft_schema_available ? 'Catatan disimpan otomatis saat Anda mengetik.' : ( $draft_schema_error ? 'Simpan otomatis belum dapat memeriksa Oracle.' : 'Simpan otomatis menunggu migrasi Oracle 026.' ) ) ?></p>

							<fieldset class="daw-hr-interview__choice-group daw-hr-interview__aspect-ratings">
								<legend>Penilaian Aspek <b>*</b></legend>
								<?php foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) : ?>
									<label><?= esc_html( $label ) ?>
										<select name="aspect_ratings[<?= esc_attr( $key ) ?>]" required>
											<option value="">Pilih penilaian...</option>
											<?php foreach ( Recruitment_Database::INTERVIEW_RATING_OPTIONS as $rating_option ) : ?>
												<option value="<?= esc_attr( $rating_option ) ?>" <?= selected( (string) ( $saved_aspect_ratings[ $key ] ?? '' ), $rating_option, false ) ?>><?= esc_html( $rating_option ) ?></option>
											<?php endforeach; ?>
										</select>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<fieldset class="daw-hr-interview__choice-group">
								<legend>Checklist Psikotes</legend>
								<p>Status tes online diambil otomatis dari lamaran ini. Centang tes yang dilakukan di luar sistem.</p>
								<div class="daw-hr-interview__psychotest-checklist">
									<?php foreach ( Recruitment_Database::ONLINE_PSYCHOTESTS as $key => $label ) : ?>
										<div><span><?= esc_html( $label ) ?></span><strong><?= 'completed' === ( $online_psychotest_statuses[ $key ] ?? 'not_completed' ) ? 'Selesai (online)' : 'Belum selesai' ?></strong></div>
									<?php endforeach; ?>
									<?php foreach ( Recruitment_Database::OFFLINE_PSYCHOTESTS as $key => $label ) : ?>
										<label><input type="checkbox" name="psychotest_checklist[<?= esc_attr( $key ) ?>]" value="1" <?= checked( 'completed', (string) ( $saved_psychotest_checklist[ $key ] ?? '' ), false ) ?>><span><?= esc_html( $label ) ?></span></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
							<div class="daw-hr-interview__decision" aria-labelledby="hr-decision-title">
								<h3 id="hr-decision-title">KEPUTUSAN WAWANCARA HR</h3>
								<div class="daw-hr-interview__decision-options">
									<label class="daw-hr-interview__decision-pass"><input type="radio" name="decision" value="pass" required><span aria-hidden="true">✓</span> ACC / Lolos</label>
									<label class="daw-hr-interview__decision-fail"><input type="radio" name="decision" value="fail"><span aria-hidden="true">×</span> Tidak Lolos</label>
								</div>
							</div>

							<section class="daw-hr-interview__history-section" aria-labelledby="hr-history-title">
								<h3 id="hr-history-title">Riwayat Catatan Sebelumnya</h3>
								<?php if ( ! empty( $history ) ) : ?>
									<ol class="daw-hr-interview__history">
										<?php foreach ( $history as $entry ) : ?>
											<li>
												<blockquote><?= nl2br( esc_html( (string) ( $entry['notes'] ?? '' ) ) ) ?></blockquote>
												<p><?= esc_html( (string) ( $entry['created_at'] ?? $entry['interview_date'] ?? '' ) ) ?> · <?= esc_html( (string) ( $entry['interviewer'] ?? 'Catatan wawancara' ) ) ?></p>
											</li>
										<?php endforeach; ?>
									</ol>
								<?php else : ?>
									<p class="daw-hr-interview__empty-history">Belum ada catatan wawancara sebelumnya.</p>
								<?php endif; ?>
							</section>

							<fieldset class="daw-hr-interview__department" data-hr-department-fields hidden disabled>
								<legend>RUTE WAWANCARA USER</legend>
								<p>Bagian ini hanya tersedia jika keputusan HR adalah ACC / Lolos. Tentukan departemen tujuan dan pihak yang akan mewawancarai kandidat.</p>
								<div class="daw-hr-interview__form-grid">
									<label>Wawancara oleh
										<select name="user_interview_mode" data-hr-route>
											<option value="DEPARTMENT">User Department</option>
											<option value="HR">Admin HR</option>
										</select>
									</label>
									<label>Departemen Lowongan
										<input type="text" value="<?= esc_attr( '' !== $selected_department ? $selected_department : 'Belum diatur pada lowongan' ) ?>" readonly>
									</label>
									<label>Departemen Penempatan
										<select name="target_department_id" data-hr-department>
											<option value="0">Pilih departemen...</option>
											<?php foreach ( $departments as $department ) : ?>
												<option value="<?= esc_attr( (string) $department['id'] ) ?>" <?= selected( $selected_target_department_id, (string) $department['id'], false ) ?>><?= esc_html( (string) $department['name'] ) ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<label>Pewawancara
										<select name="department_account_id" data-hr-account>
											<option value="0">Pilih akun penerima...</option>
											<?php foreach ( $department_accounts as $account ) : ?>
												<option value="<?= esc_attr( (string) $account['id'] ) ?>" data-role="DEPARTMENT" data-department-id="<?= esc_attr( (string) ( $account['department_id'] ?? '' ) ) ?>" <?= selected( $selected_account_id, (string) $account['id'], false ) ?>><?= esc_html( (string) $account['full_name'] . ' — ' . (string) ( $account['department'] ?: 'Departemen belum diatur' ) ) ?></option>
											<?php endforeach; ?>
											<?php foreach ( $hr_accounts as $account ) : ?>
												<option value="<?= esc_attr( (string) $account['id'] ) ?>" data-role="HR"><?= esc_html( (string) $account['full_name'] . ' — Admin HR' ) ?></option>
											<?php endforeach; ?>
											<?php if ( empty( $department_accounts ) && empty( $hr_accounts ) ) : ?><option value="" disabled>Tidak ada akun pewawancara aktif</option><?php endif; ?>
										</select>
									</label>
								</div>
								<p class="daw-hr-interview__routing-status" data-hr-routing-status role="status">Pilih rute, departemen tujuan, dan akun pewawancara aktif.</p>
								<label>Alasan Pengalihan
									<textarea name="department_notes" data-hr-department-reason rows="2" maxlength="1000" placeholder="Wajib diisi jika departemen penempatan berbeda dari departemen lowongan..."><?= esc_textarea( (string) ( $latest_note['department_notes'] ?? '' ) ) ?></textarea>
								</label>
							</fieldset>
							<button type="submit" class="daw-hr-interview__forward" data-hr-forward disabled>Simpan Keputusan</button>
						</form>
						<?php endif; ?>
						<?php endif; ?>
					</section>
				</div>
			</div>
		<?php else : ?>
			<section class="daw-interview-screen__stats" aria-label="Ringkasan wawancara HR">
				<article class="is-waiting"><strong><?= esc_html( (string) $interview_stats['waiting'] ) ?></strong><span>Menunggu Jadwal</span></article>
				<article class="is-scheduled"><strong><?= esc_html( (string) $interview_stats['scheduled'] ) ?></strong><span>Terjadwal</span></article>
				<article class="is-passed"><strong><?= esc_html( (string) $interview_stats['passed'] ) ?></strong><span>Dinilai · Lolos</span></article>
				<article class="is-failed"><strong><?= esc_html( (string) $interview_stats['failed'] ) ?></strong><span>Dinilai · Tidak Lolos</span></article>
			</section>
			<section class="daw-user-interview__panel daw-interview-screen__panel" aria-labelledby="hr-interview-candidates-title">
				<div class="daw-interview-screen__panel-heading">
					<h2 id="hr-interview-candidates-title">Daftar Kandidat</h2>
					<nav class="daw-ud-pills daw-interview-screen__status-filters" aria-label="Filter status wawancara HR">
						<a class="<?= '' === $interview_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( '' ) ) ?>" <?= '' === $interview_status_filter ? 'aria-current="page"' : '' ?>>Semua <span><?= esc_html( (string) count( $all_candidates ) ) ?></span></a>
						<a class="<?= 'Menunggu Jadwal' === $interview_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Menunggu Jadwal' ) ) ?>" <?= 'Menunggu Jadwal' === $interview_status_filter ? 'aria-current="page"' : '' ?>>Menunggu <span><?= esc_html( (string) $interview_stats['waiting'] ) ?></span></a>
						<a class="<?= 'Terjadwal' === $interview_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Terjadwal' ) ) ?>" <?= 'Terjadwal' === $interview_status_filter ? 'aria-current="page"' : '' ?>>Terjadwal <span><?= esc_html( (string) $interview_stats['scheduled'] ) ?></span></a>
						<a class="<?= 'Dinilai' === $interview_status_filter ? 'is-active' : '' ?>" href="<?= esc_url( $interview_status_url( 'Dinilai' ) ) ?>" <?= 'Dinilai' === $interview_status_filter ? 'aria-current="page"' : '' ?>>Dinilai <span><?= esc_html( (string) $interview_stats['reviewed'] ) ?></span></a>
					</nav>
				</div>
				<div class="daw-user-interview__table-wrap">
					<table class="daw-interview-screen__table daw-hr-interview__table">
						<caption class="screen-reader-text">Daftar kandidat menurut status wawancara HR</caption>
						<thead><tr><th scope="col">Kandidat</th><th scope="col">Posisi / Departemen</th><th scope="col">Dealer</th><th scope="col">Nilai Psikotes</th><th scope="col">Jadwal Wawancara</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
						<tbody>
							<?php if ( ! empty( $filtered_candidates ) ) : ?>
								<?php foreach ( $filtered_candidates as $candidate ) :
									$candidate_application_id = absint( $candidate['application_id'] ?? 0 );
									$candidate_status = (string) ( $candidate['interview_status'] ?? '' );
									$candidate_is_reviewed = 'Dinilai' === $candidate_status;
									$candidate_is_scheduled = 'Terjadwal' === $candidate_status;
									?>
									<tr>
										<td><span class="daw-user-interview__candidate"><?= esc_html( (string) ( $candidate['candidate_name'] ?? 'Pelamar' ) ) ?></span><small class="daw-user-interview__code">Lamaran #<?= esc_html( (string) $candidate_application_id ) ?></small></td>
										<td><?= esc_html( (string) ( $candidate['position'] ?? 'Posisi belum ditentukan' ) ) ?><small><?= esc_html( (string) ( $candidate['department'] ?? '' ) ) ?></small></td>
										<td><?= esc_html( (string) ( $candidate['dealer'] ?? '-' ) ) ?></td>
										<td><strong class="daw-interview-screen__score"><?= esc_html( (string) ( $candidate['psychotest_score'] ?? '—' ) ) ?></strong></td>
										<td>
											<?php if ( $candidate_is_scheduled || $candidate_is_reviewed ) : ?>
												<strong><?= esc_html( (string) $candidate['scheduled_interview_date'] ) ?></strong>
												<small><?= esc_html( (string) ( $candidate['scheduled_interview_time'] ?? '' ) ) ?><?= ! empty( $candidate['scheduled_interview_method'] ) ? ' · ' . esc_html( 'ONLINE' === strtoupper( (string) $candidate['scheduled_interview_method'] ) ? 'Online' : 'Tatap muka' ) : '' ?></small>
												<?php if ( ! empty( $candidate['scheduled_interview_location'] ) ) : ?><small><?= esc_html( (string) $candidate['scheduled_interview_location'] ) ?></small><?php endif; ?>
												<span class="daw-interview-screen__status is-booked"><?= $candidate_is_reviewed ? 'Wawancara selesai' : 'Jadwal dipesan' ?></span>
											<?php else : ?>
												<span class="daw-interview-screen__status is-waiting">Belum memilih jadwal</span>
											<?php endif; ?>
										</td>
										<td><span class="daw-interview-screen__status <?= $candidate_is_reviewed ? ( 'LOLOS' === strtoupper( (string) ( $candidate['hr_interview_result'] ?? '' ) ) ? 'is-booked' : 'is-waiting' ) : ( $candidate_is_scheduled ? 'is-booked' : 'is-waiting' ) ?>"><?= $candidate_is_reviewed ? ( 'LOLOS' === strtoupper( (string) ( $candidate['hr_interview_result'] ?? '' ) ) ? 'Dinilai · Lolos' : 'Dinilai · Tidak Lolos' ) : ( $candidate_is_scheduled ? 'Menunggu Keputusan HR' : 'Menunggu Jadwal Pelamar' ) ?></span></td>
										<td class="daw-interview-screen__td-action">
											<?php if ( $candidate_is_reviewed ) : ?>
												<a class="daw-interview-screen__action" href="<?= esc_url( add_query_arg( 'application_id', $candidate_application_id, $list_url ) ) ?>">Lihat Hasil</a>
											<?php elseif ( $candidate_is_scheduled ) : ?>
												<a class="daw-interview-screen__action" href="<?= esc_url( add_query_arg( 'application_id', $candidate_application_id, $list_url ) ) ?>">Detail / Catatan</a>
											<?php else : ?>
												<span class="daw-interview-screen__action is-disabled" aria-disabled="true">Belum dapat dinilai</span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr><td colspan="7" style="text-align:center; padding:32px 16px; color:#6b7280;">Tidak ada kandidat pada status ini.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</section>
		<?php endif; ?>
	</main>
</div>
<?php if ( $selected_candidate ) : ?>
<script>
document.querySelectorAll('[data-hr-interview-form]').forEach((form) => {
	const accountSelect = form.querySelector('[data-hr-account]');
	const departmentSelect = form.querySelector('[data-hr-department]');
	const routeSelect = form.querySelector('[data-hr-route]');
	const reasonInput = form.querySelector('[data-hr-department-reason]');
	const departmentFields = form.querySelector('[data-hr-department-fields]');
	const decisionInputs = form.querySelectorAll('input[name="decision"]');
	const forwardButton = form.querySelector('[data-hr-forward]');
	const routingStatus = form.querySelector('[data-hr-routing-status]');
	const intentInput = form.querySelector('[data-hr-intent]');
	const notesInput = form.querySelector('textarea[name="notes"]');
	const draftStatus = form.querySelector('[data-hr-draft-status]');
	const draftAvailable = '1' === form.dataset.hrDraftAvailable;
	const evaluationAvailable = '1' === form.dataset.hrEvaluationAvailable;
	const routingAvailable = '1' === form.dataset.hrRoutingAvailable;
	if (!accountSelect || !departmentSelect || !routeSelect || !departmentFields || !forwardButton || !intentInput || !notesInput) return;

	let saveTimer = null;
	let isSavingDraft = false;
	let saveAgain = false;
	let lastSavedNotes = notesInput.value;

	const updateDecision = () => {
		const decision = form.querySelector('input[name="decision"]:checked')?.value || '';
		const selectedDepartmentId = departmentSelect.value;
		const vacancyDepartmentId = form.dataset.hrVacancyDepartmentId || '';
		const route = routeSelect.value;
		let targetAccountCount = 0;
		Array.from(accountSelect.options).forEach((option) => {
			if (option.value === '0') return;
			const isMatchingRoute = option.dataset.role === route;
			const isInSelectedDepartment = 'HR' === route || option.dataset.departmentId === selectedDepartmentId;
			const isAvailable = isMatchingRoute && isInSelectedDepartment;
			if (isAvailable) targetAccountCount += 1;
			option.hidden = !isAvailable;
			option.disabled = !isAvailable;
		});
		const selectedAccount = accountSelect.selectedOptions[0];
		if (
			accountSelect.value !== '0'
			&& (
				selectedAccount?.dataset.role !== route
				|| ( 'DEPARTMENT' === route && selectedAccount?.dataset.departmentId !== selectedDepartmentId )
			)
		) {
			accountSelect.value = '0';
		}
		const recipientSelected = Boolean(
			selectedDepartmentId
			&& selectedDepartmentId !== '0'
			&& accountSelect.value !== '0'
			&& selectedAccount?.dataset.role === route
			&& ( 'HR' === route || selectedAccount?.dataset.departmentId === selectedDepartmentId )
		);
		const hasOverrideReason = selectedDepartmentId === vacancyDepartmentId || Boolean(reasonInput?.value.trim());
		if (reasonInput) reasonInput.required = 'pass' === decision && selectedDepartmentId !== vacancyDepartmentId;
		const isPass = 'pass' === decision;
		departmentFields.hidden = !isPass;
		departmentFields.disabled = !isPass;
		forwardButton.disabled = !evaluationAvailable || !routingAvailable || !decision || (isPass && ( !recipientSelected || !hasOverrideReason ));
		if (routingStatus) {
			routingStatus.textContent = !decision
				? 'Pilih keputusan HR terlebih dahulu.'
				: !isPass
					? 'Keputusan Tidak Lolos tidak memerlukan rute Wawancara User.'
					: recipientSelected && hasOverrideReason
						? 'Kandidat akan dirutekan ke ' + ( 'HR' === route ? 'Admin HR' : 'User Department' ) + ' setelah keputusan disimpan.'
						: !selectedDepartmentId || selectedDepartmentId === '0'
							? 'Pilih departemen penempatan.'
							: !hasOverrideReason
								? 'Isi alasan wajib untuk penempatan yang berbeda dari departemen lowongan.'
								: targetAccountCount === 0
									? 'Tidak ada akun aktif untuk rute wawancara yang dipilih.'
									: 'Pilih akun aktif untuk rute wawancara ini.';
		}
	};

	const saveDraft = async () => {
		if (!draftAvailable || notesInput.value === lastSavedNotes) return;
		if (isSavingDraft) {
			saveAgain = true;
			return;
		}

		isSavingDraft = true;
		const notesToSave = notesInput.value;
		let saveSucceeded = false;
		if (draftStatus) draftStatus.textContent = 'Menyimpan draft...';
		const body = new URLSearchParams({
			action: 'daw_autosave_hr_interview_draft',
			application_id: form.querySelector('input[name="application_id"]').value,
			nonce: form.dataset.hrDraftNonce,
			notes: notesToSave
		});
		try {
			const response = await fetch(window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			});
			const payload = await response.json();
			if (!response.ok || !payload.success) {
				throw new Error(payload.data?.message || 'Draft catatan belum tersimpan.');
			}
			lastSavedNotes = notesToSave;
			saveSucceeded = true;
			if (draftStatus) draftStatus.textContent = 'Draft tersimpan otomatis.';
		} catch (error) {
			if (draftStatus) draftStatus.textContent = error instanceof Error ? error.message : 'Draft catatan belum tersimpan.';
		} finally {
			isSavingDraft = false;
			if (saveAgain || (saveSucceeded && notesInput.value !== lastSavedNotes)) {
				saveAgain = false;
				void saveDraft();
			}
		}
	};

	if (draftAvailable) {
		notesInput.addEventListener('input', () => {
			if (draftStatus) draftStatus.textContent = 'Perubahan catatan menunggu disimpan...';
			window.clearTimeout(saveTimer);
			saveTimer = window.setTimeout(() => { void saveDraft(); }, 700);
		});
		notesInput.addEventListener('blur', () => {
			window.clearTimeout(saveTimer);
			void saveDraft();
		});
		window.addEventListener('beforeunload', (event) => {
			if (isSavingDraft || notesInput.value !== lastSavedNotes) {
				event.preventDefault();
				event.returnValue = '';
			}
		});
	}

	departmentSelect.addEventListener('change', updateDecision);
	routeSelect.addEventListener('change', updateDecision);
	accountSelect.addEventListener('change', updateDecision);
	reasonInput?.addEventListener('input', updateDecision);
	decisionInputs.forEach((input) => input.addEventListener('change', updateDecision));
	form.addEventListener('submit', (event) => {
		const decision = form.querySelector('input[name="decision"]:checked')?.value || '';
		const selectedDepartmentId = departmentSelect.value;
		const selectedAccountDepartmentId = accountSelect.selectedOptions[0]?.dataset.departmentId || '';
		const route = routeSelect.value;
		const hasOverrideReason = selectedDepartmentId === (form.dataset.hrVacancyDepartmentId || '') || Boolean(reasonInput?.value.trim());
		if (
			!decision
			|| !evaluationAvailable
			|| !routingAvailable
			|| ('pass' === decision && (
				accountSelect.value === '0'
				|| accountSelect.selectedOptions[0]?.dataset.role !== route
				|| ( 'DEPARTMENT' === route && selectedAccountDepartmentId !== selectedDepartmentId )
				|| !hasOverrideReason
			))
		) {
			event.preventDefault();
			updateDecision();
			return;
		}
		window.clearTimeout(saveTimer);
		intentInput.value = decision;
	});
	updateDecision();
});
</script>
<?php endif; ?>
