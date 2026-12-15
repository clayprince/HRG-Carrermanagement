<?php
$analytics_application_ids = [];
$accepted_application_ids  = [];
$accepted_applications     = [];

foreach ( $applications as $application ) {
	$application = array_change_key_case( $application, CASE_LOWER );
	$application_id = (string) ( $application['id'] ?? '' );
	$status = trim( (string) ( $application['final_status'] ?? '' ) );
	if ( '' === $status ) {
		$status = (string) ( $application['status'] ?? '' );
	}
	$status = strtolower( str_replace( [ ' ', '-' ], '_', trim( $status ) ) );
	if ( ctype_digit( $application_id ) && '0' !== $application_id ) {
		$analytics_application_ids[] = $application_id;
		if ( in_array( $status, [ 'accepted', 'diterima', 'lolos' ], true ) ) {
			$accepted_application_ids[] = $application_id;
			$accepted_applications[ (string) ( $application['vacancy_id'] ?? '' ) ][] = $application_id;
		}
	}
}

$answers_by_application = $database->get_admin_application_answers_batch( $analytics_application_ids );
$answers_query_failed   = $database->has_error();
$acceptance_dates       = $database->get_application_acceptance_dates( $accepted_application_ids );
$history_query_failed   = $database->has_error();
$analytics_applications = [];

foreach ( $applications as $application ) {
	$application = array_change_key_case( $application, CASE_LOWER );
	$application_id = (string) ( $application['id'] ?? '' );
	$answer_map = [];
	foreach ( $answers_by_application[ $application_id ] ?? [] as $answer ) {
		$field_key = strtolower( (string) ( $answer['field_key'] ?? '' ) );
		$field_key = str_replace( [ ' ', '-', '/', '\\' ], '_', $field_key );
		$value = trim( (string) ( $answer['answer_value'] ?? '' ) );
		if ( '' !== $value && ! isset( $answer_map[ $field_key ] ) ) {
			$answer_map[ $field_key ] = $value;
		}
	}

	$source = 'Tidak disebutkan';
	$institution = 'Tidak disebutkan';
	$applicant = $applicants_by_id[ (string) ( $application['applicant_id'] ?? '' ) ] ?? [];
	$education_level = trim( (string) ( $applicant['education'] ?? '' ) ) ?: 'Tidak disebutkan';
	foreach ( $answer_map as $field_key => $value ) {
		if ( 'Tidak disebutkan' === $source && ( false !== strpos( $field_key, 'sumber' ) || false !== strpos( $field_key, 'source' ) ) ) {
			$source = $value;
		}
		if (
			'Tidak disebutkan' === $institution
			&& (
				false !== strpos( $field_key, 'institusi' )
				|| false !== strpos( $field_key, 'nama_sekolah' )
				|| false !== strpos( $field_key, 'nama_universitas' )
				|| false !== strpos( $field_key, 'perguruan_tinggi' )
				|| false !== strpos( $field_key, 'kampus' )
				|| false !== strpos( $field_key, 'institution' )
			)
		) {
			$institution = $value;
		}
		if (
			'Tidak disebutkan' === $education_level
			&& ( false !== strpos( $field_key, 'tingkat' ) || false !== strpos( $field_key, 'jenjang' ) || false !== strpos( $field_key, 'education_level' ) )
		) {
			$education_level = $value;
		}
	}

	$analytics_applications[] = [
		'applicationId' => $application_id,
		'applicantId'   => (string) ( $application['applicant_id'] ?? '' ),
		'vacancyId'     => (string) ( $application['vacancy_id'] ?? '' ),
		'date'          => substr( (string) ( $application['created_at'] ?? '' ), 0, 10 ),
		'department'    => trim( (string) ( $application['department'] ?? '' ) ) ?: 'Tidak disebutkan',
		'position'      => trim( (string) ( $application['title'] ?? '' ) ) ?: 'Tidak disebutkan',
		'source'        => $source,
		'institution'   => $institution,
		'education'     => $education_level,
	];
}

$analytics_vacancies = [];
foreach (
	get_posts(
		[
			'post_type' => 'daw_vacancy',
			'post_status' => [ 'publish', 'draft', 'private' ],
			'numberposts' => -1,
		]
	) as $vacancy
) {
	$wordpress_vacancy_id = (int) $vacancy->ID;
	$vacancy_status = recruitment_get_vacancy_effective_status( $wordpress_vacancy_id );
	$oracle_vacancy_id = (string) ( Recruitment_Database::WORDPRESS_VACANCY_ID_OFFSET + $wordpress_vacancy_id );
	$stored_headcount = filter_var( get_post_meta( $wordpress_vacancy_id, '_daw_headcount', true ), FILTER_VALIDATE_INT );
	$requested_headcount = recruitment_get_vacancy_requested_headcount( $wordpress_vacancy_id );
	$target_headcount = is_int( $stored_headcount ) && 1 <= $stored_headcount
		? $stored_headcount
		: ( is_int( $requested_headcount ) && 1 <= $requested_headcount ? $requested_headcount : 1 );
	$accepted_count = count( $accepted_applications[ $oracle_vacancy_id ] ?? [] );
	if (
		'archived' !== $vacancy_status
		&& (
			'1' === (string) get_post_meta( $wordpress_vacancy_id, '_daw_vacancy_filled', true )
			|| $accepted_count >= $target_headcount
		)
	) {
		$vacancy_status = 'filled';
	}
	if ( 'published' !== $vacancy_status ) {
		continue;
	}

	$analytics_vacancies[] = [
		'vacancyId'  => $oracle_vacancy_id,
		'date'       => substr( (string) $vacancy->post_date, 0, 10 ),
		'department' => trim( (string) get_post_meta( $wordpress_vacancy_id, '_daw_department', true ) ) ?: 'Tidak disebutkan',
		'position'   => trim( (string) preg_replace( '/^Private:\s*/i', '', get_the_title( $vacancy ) ) ) ?: 'Tidak disebutkan',
	];
}

$analytics_requests = [];
$accepted_by_oracle_vacancy = [];
foreach ( $accepted_applications as $vacancy_id => $application_ids ) {
	$accepted_by_oracle_vacancy[ $vacancy_id ] = array_values(
		array_filter(
			array_map(
				static function ( string $application_id ) use ( $acceptance_dates ): ?string {
					return $acceptance_dates[ $application_id ] ?? null;
				},
				$application_ids
			)
		)
	);
}
$today = current_time( 'Y-m-d' );
$today_timestamp = strtotime( $today );
$request_users = get_users(
	[
		'meta_key'     => 'daw_department_job_requests',
		'meta_compare' => 'EXISTS',
		'fields'       => 'all',
	]
);

foreach ( $request_users as $request_user ) {
	$user_requests = get_user_meta( $request_user->ID, 'daw_department_job_requests', true );
	if ( ! is_array( $user_requests ) ) {
		continue;
	}

	foreach ( $user_requests as $request_code => $request ) {
		if ( ! is_array( $request ) ) {
			continue;
		}
		$original_status = trim( (string) ( $request['status'] ?? '' ) );
		if ( '' === $original_status || 'draft' === strtolower( $original_status ) ) {
			continue;
		}

		$fields = is_array( $request['fields'] ?? null ) ? $request['fields'] : [];
		$headcount = filter_var( $fields['headcount'] ?? null, FILTER_VALIDATE_INT );
		$headcount = is_int( $headcount ) && 1 <= $headcount ? $headcount : 0;
		$wordpress_vacancy_id = absint( $request['vacancy_id'] ?? 0 );
		$oracle_vacancy_id = $wordpress_vacancy_id > 0
			? (string) ( Recruitment_Database::WORDPRESS_VACANCY_ID_OFFSET + $wordpress_vacancy_id )
			: '';
		$vacancy_status = $wordpress_vacancy_id > 0
			? recruitment_get_vacancy_effective_status( $wordpress_vacancy_id )
			: 'not_created';
		$accepted_dates = '' !== $oracle_vacancy_id
			? ( $accepted_by_oracle_vacancy[ $oracle_vacancy_id ] ?? [] )
			: [];
		sort( $accepted_dates, SORT_STRING );
		$accepted_count = '' !== $oracle_vacancy_id
			? count( $accepted_applications[ $oracle_vacancy_id ] ?? [] )
			: 0;
		if ( 'archived' !== $vacancy_status && $headcount > 0 && $accepted_count >= $headcount ) {
			$vacancy_status = 'filled';
		}
		$is_completed = 'filled' === $vacancy_status;
		$completed_at = $is_completed && $headcount > 0 && count( $accepted_dates ) >= $headcount
			? $accepted_dates[ $headcount - 1 ]
			: '';
		$requested_at = substr( (string) ( $request['created_at'] ?? '' ), 0, 10 );
		$requested_timestamp = '' !== $requested_at ? strtotime( $requested_at ) : false;
		$completed_timestamp = '' !== $completed_at ? strtotime( $completed_at ) : false;
		$target_date = substr( trim( (string) ( $fields['target_date'] ?? '' ) ), 0, 10 );
		$target_timestamp = '' !== $target_date ? strtotime( $target_date ) : false;
		$duration_days = null;
		if ( false !== $requested_timestamp ) {
			if ( $is_completed && false !== $completed_timestamp ) {
				$duration_days = max( 0, (int) floor( ( $completed_timestamp - $requested_timestamp ) / DAY_IN_SECONDS ) );
			} elseif ( 'published' === $vacancy_status ) {
				$duration_days = max( 0, (int) floor( ( $today_timestamp - $requested_timestamp ) / DAY_IN_SECONDS ) );
			}
		}

		$hr_status = 'Data belum lengkap';
		if ( 'closed' === $vacancy_status ) {
			$hr_status = 'Ditutup';
		} elseif ( 'archived' === $vacancy_status ) {
			$hr_status = 'Diarsipkan';
		} elseif ( 'draft' === $vacancy_status ) {
			$hr_status = 'Lowongan belum dibuka';
		} elseif ( 'not_created' === $vacancy_status ) {
			$hr_status = 'Belum ada lowongan';
		} elseif ( null !== $duration_days ) {
			$hr_status = $duration_days > 30
				? 'Terlambat'
				: ( $is_completed ? 'Tepat Waktu' : 'Berjalan' );
		}
		$user_status = 'Target belum diatur';
		if ( 'closed' === $vacancy_status ) {
			$user_status = 'Ditutup';
		} elseif ( 'archived' === $vacancy_status ) {
			$user_status = 'Diarsipkan';
		} elseif ( in_array( $vacancy_status, [ 'draft', 'not_created' ], true ) ) {
			$user_status = 'Belum ada lowongan';
		} elseif ( false !== $target_timestamp ) {
			if ( $is_completed ) {
				$user_status = false !== $completed_timestamp
					? ( $completed_timestamp <= $target_timestamp ? 'Tepat Target' : 'Lewat Target' )
					: 'Data belum lengkap';
			} elseif ( $target_timestamp < $today_timestamp ) {
				$user_status = 'Lewat Target';
			} elseif ( $target_timestamp <= $today_timestamp + ( 7 * DAY_IN_SECONDS ) ) {
				$user_status = 'Mendekati Target';
			} else {
				$user_status = 'Dalam Target';
			}
		}

		$analytics_requests[] = [
			'code'          => trim( (string) ( $request['code'] ?? $request_code ) ),
			'department'    => trim( (string) ( $fields['department'] ?? '' ) ) ?: 'Tidak disebutkan',
			'position'      => trim( (string) ( $fields['position'] ?? '' ) ) ?: 'Tidak disebutkan',
			'vacancyId'     => $oracle_vacancy_id,
			'vacancyStatus' => $vacancy_status,
			'headcount'     => $headcount,
			'requestedAt'   => $requested_at,
			'targetDate'    => $target_date,
			'completedAt'   => $completed_at,
			'durationDays'  => $duration_days,
			'acceptedCount' => $accepted_count,
			'completed'     => $is_completed,
			'hrStatus'      => $hr_status,
			'userStatus'    => $user_status,
			'status'        => $original_status,
		];
	}
}

$analytics_data = [
	'applications' => $analytics_applications,
	'vacancies'    => $analytics_vacancies,
	'requests'     => $analytics_requests,
	'warnings'     => array_values(
		array_filter(
			[
				$answers_query_failed ? 'Jawaban lamaran tidak dapat dimuat sepenuhnya; grafik sumber dan pendidikan mungkin tidak lengkap.' : '',
				$history_query_failed ? 'Riwayat keputusan diterima tidak dapat dimuat; tanggal penyelesaian dan durasi dapat tidak lengkap.' : '',
			]
		)
	),
	'updatedAt'     => current_time( 'mysql' ),
];
?>
<section class="daw-analytics" data-recruitment-analytics aria-label="Analitik rekrutmen">
	<script type="application/json" data-analytics-data><?= wp_json_encode( $analytics_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ?></script>
	<div class="daw-analytics__heading">
		<time class="daw-analytics__updated" data-analytics-updated datetime="">Memuat waktu...</time>
	</div>

	<div class="daw-analytics__filters" role="group" aria-label="Filter analitik rekrutmen">
		<label><span>Mulai</span><input type="date" data-analytics-start></label>
		<label><span>Sampai</span><input type="date" data-analytics-end></label>
		<label><span>Periode</span><select data-analytics-period><option value="all">Semua periode</option><option value="30">30 hari terakhir</option><option value="90">90 hari terakhir</option><option value="year">Tahun ini</option><option value="custom">Rentang khusus</option></select></label>
		<label><span>Departemen</span><select data-analytics-department><option value="">Semua departemen</option></select></label>
		<label><span>Posisi</span><select data-analytics-position><option value="">Semua posisi</option></select></label>
		<button class="daw-analytics__export" type="button" data-analytics-export><span class="dashicons dashicons-download" aria-hidden="true"></span> Ekspor Data</button>
	</div>
	<p class="daw-analytics__feedback" data-analytics-feedback role="status" aria-live="polite">Memuat data analitik...</p>

	<section class="daw-analytics__kpis" aria-label="Indikator rekrutmen">
		<article class="daw-analytics__kpi daw-analytics__kpi--applicants"><span class="dashicons dashicons-groups" aria-hidden="true"></span><span>Total Pelamar</span><strong data-kpi-applicants>0</strong><small>Pelamar pada periode terpilih</small></article>
		<article class="daw-analytics__kpi daw-analytics__kpi--vacancies"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><span>Total Lowongan</span><strong data-kpi-vacancies>0</strong><small>Lowongan berstatus Published</small></article>
		<article class="daw-analytics__kpi daw-analytics__kpi--completed"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span>Recruitment Selesai</span><strong data-kpi-completed>0</strong><small>FPTK dengan jumlah kebutuhan terpenuhi</small></article>
		<article class="daw-analytics__kpi daw-analytics__kpi--late"><span class="dashicons dashicons-clock" aria-hidden="true"></span><span>Recruitment Melebihi Target</span><strong data-kpi-late>0</strong><small>Durasi recruitment lebih dari 30 hari</small></article>
	</section>

	<div class="daw-analytics__distribution">
		<section class="daw-analytics__panel" aria-labelledby="daw-analytics-source-title">
			<header><div><h2 id="daw-analytics-source-title">Sumber Pelamar</h2><p>Asal informasi lowongan yang dipilih pelamar</p></div></header>
			<div class="daw-analytics__bar-list" data-analytics-sources></div>
		</section>
		<section class="daw-analytics__panel" aria-labelledby="daw-analytics-education-title">
			<header><div><h2 id="daw-analytics-education-title">Institusi &amp; Jenjang Pendidikan</h2><p>Institusi pendidikan pada data lamaran</p></div></header>
			<div class="daw-analytics__bar-list" data-analytics-institutions></div>
		</section>
	</div>

	<div class="daw-analytics__targets">
		<section class="daw-analytics__panel daw-analytics__target-panel" aria-labelledby="daw-analytics-hr-title">
			<header><div><h2 id="daw-analytics-hr-title">Pencapaian KPI HR</h2><p>Target durasi recruitment maksimal 30 hari</p></div><span class="daw-analytics__target-tag">TARGET HR</span></header>
			<div class="daw-analytics__donut-row">
				<div class="daw-analytics__donut" data-hr-donut role="img" aria-label="Belum ada data KPI HR"><div><strong data-hr-percent>—</strong><span>dalam KPI</span></div></div>
				<div class="daw-analytics__legend" data-hr-legend></div>
			</div>
		</section>
		<section class="daw-analytics__panel daw-analytics__target-panel" aria-labelledby="daw-analytics-user-title">
			<header><div><h2 id="daw-analytics-user-title">Monitoring Target User Department</h2><p>Status pemenuhan terhadap target tanggal kebutuhan</p></div><span class="daw-analytics__target-tag daw-analytics__target-tag--user">TARGET USER</span></header>
			<div class="daw-analytics__donut-row">
				<div class="daw-analytics__donut" data-user-donut role="img" aria-label="Belum ada data target User Department"><div><strong data-user-percent>—</strong><span>on track</span></div></div>
				<div class="daw-analytics__legend" data-user-legend></div>
			</div>
		</section>
	</div>

	<section class="daw-analytics__panel daw-analytics__duration-panel" aria-labelledby="daw-analytics-duration-title">
		<header><div><h2 id="daw-analytics-duration-title">Durasi Recruitment per Request FPTK</h2><p>Perbandingan waktu sejak pengajuan diterima hingga proses selesai atau hari ini</p></div><span class="daw-analytics__target-tag">BATAS KPI 30 HARI</span></header>
		<div class="daw-analytics__duration-chart" data-analytics-duration></div>
	</section>

	<section class="daw-analytics__panel daw-analytics__requests-panel" aria-labelledby="daw-analytics-requests-title">
		<header class="daw-analytics__requests-heading">
			<div><h2 id="daw-analytics-requests-title">Monitoring Pengajuan FPTK</h2><p>Daftar kebutuhan tenaga kerja dan pencapaian target recruitment</p></div>
			<div class="daw-analytics__table-filters">
				<label><span class="screen-reader-text">Cari pengajuan FPTK</span><input type="search" placeholder="Cari FPTK, departemen, posisi..." data-request-search></label>
				<label><span class="screen-reader-text">Filter status KPI</span><select data-request-status><option value="">Semua status KPI</option><option value="Berjalan">Berjalan</option><option value="Selesai">Selesai</option><option value="Terlambat">Terlambat</option><option value="Ditutup">Ditutup</option><option value="Diarsipkan">Diarsipkan</option><option value="Lowongan belum dibuka">Lowongan belum dibuka</option><option value="Belum ada lowongan">Belum ada lowongan</option><option value="Data belum lengkap">Data belum lengkap</option></select></label>
			</div>
		</header>
		<div class="daw-analytics__table-wrap">
			<table class="daw-analytics__table">
				<thead><tr><th>No. FPTK</th><th>Departemen</th><th>Posisi</th><th>Kebutuhan</th><th>Tanggal Pengajuan</th><th>Recruitment Selesai</th><th>Durasi</th><th>Status KPI HR</th><th>Status Target User</th></tr></thead>
				<tbody data-analytics-request-rows><tr><td colspan="9" class="daw-analytics__empty">Memuat data pengajuan...</td></tr></tbody>
			</table>
		</div>
		<footer class="daw-analytics__table-footer"><span data-request-count aria-live="polite">0 pengajuan</span><div><button type="button" data-request-previous disabled aria-label="Halaman sebelumnya">Sebelumnya</button><span data-request-page>1 / 1</span><button type="button" data-request-next disabled aria-label="Halaman berikutnya">Berikutnya</button></div></footer>
	</section>
</section>
