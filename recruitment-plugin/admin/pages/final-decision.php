<?php
$section = sanitize_key( $_GET['section'] ?? 'decision' );
$allowed_sections = [ 'decision', 'email', 'analytics' ];
if ( ! in_array( $section, $allowed_sections, true ) ) {
	$section = 'decision';
}

$filters = [
	'search' => sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) ),
	'batch' => sanitize_text_field( wp_unslash( $_GET['batch'] ?? '' ) ),
	'year' => sanitize_text_field( wp_unslash( $_GET['year'] ?? '' ) ),
	'dealer' => sanitize_text_field( wp_unslash( $_GET['dealer'] ?? '' ) ),
	'department' => sanitize_text_field( wp_unslash( $_GET['department'] ?? '' ) ),
	'position' => sanitize_text_field( wp_unslash( $_GET['position'] ?? '' ) ),
	'user_result' => sanitize_text_field( wp_unslash( $_GET['user_result'] ?? '' ) ),
	'decision' => sanitize_text_field( wp_unslash( $_GET['decision'] ?? '' ) ),
	'email_status' => sanitize_text_field( wp_unslash( $_GET['email_status'] ?? '' ) ),
	'period' => sanitize_text_field( wp_unslash( $_GET['period'] ?? '' ) ),
];
$application_id_filter = absint( $_GET['application_id'] ?? 0 );
$email_page = max( 1, absint( $_GET['email_page'] ?? 1 ) );
$email_page_size = 20;
$analytics_view = 'table' === sanitize_key( $_GET['view'] ?? 'pipeline' ) ? 'table' : 'pipeline';
$page_url = admin_url( 'admin.php' );
$page_base_args = [ 'page' => 'recruitment-final-decision' ];
$tab_url = static function ( string $tab ) use ( $page_url, $page_base_args ): string {
	return add_query_arg( array_merge( $page_base_args, [ 'section' => $tab ] ), $page_url );
};

$database = new Recruitment_Database();
$applications = $database->get_applications();

$decision_notice = '';
if ( '1' === sanitize_text_field( wp_unslash( $_GET['decision_saved'] ?? '' ) ) ) {
	$decision_notice = 'Keputusan berhasil disimpan ke Oracle Database.';
}
if ( '1' === sanitize_text_field( wp_unslash( $_GET['vacancy_close_warning'] ?? '' ) ) ) {
	$decision_notice = 'Keputusan tersimpan, tetapi status lowongan WordPress belum berhasil ditutup. Periksa lowongan tersebut sebelum melanjutkan.';
}
if ( isset( $GLOBALS['daw_final_decision_error'] ) ) {
	$decision_notice = (string) $GLOBALS['daw_final_decision_error'];
}
$email_result = isset( $_GET['email_result'] ) && is_scalar( $_GET['email_result'] )
	? sanitize_key( wp_unslash( (string) $_GET['email_result'] ) )
	: '';
$email_notices = [
	'sent' => 'Email berhasil diserahkan ke layanan pengiriman. Hasil akhir kini tersedia di tracking pelamar.',
	'failed' => 'Email gagal dikirim. Periksa konfigurasi email lalu coba kirim ulang.',
	'invalid' => 'Lamaran tidak valid untuk pengiriman email.',
	'lookup_failed' => 'Data lamaran dari Oracle tidak dapat diverifikasi. Email belum dikirim.',
	'decision_missing' => 'Keputusan akhir belum tersimpan sebagai keputusan yang valid.',
	'decision_ineligible' => 'Email keputusan hanya dapat dikirim setelah kandidat lolos wawancara HR dan menyelesaikan wawancara User.',
	'invalid_recipient' => 'Alamat email pelamar tidak valid. Perbarui alamat email sebelum mengirim.',
	'recipient_update_failed' => 'Alamat email tidak berhasil diperbarui di profil pelamar. Email belum dikirim.',
	'empty_fields' => 'Subjek dan isi email wajib diisi.',
	'final_event_missing' => 'Riwayat keputusan akhir belum tersedia atau tidak cocok dengan keputusan tersimpan.',
	'stale_preview' => 'Pratinjau sudah kedaluwarsa karena data keputusan berubah. Muat ulang sebelum mengirim.',
	'sending' => 'Pengiriman untuk lamaran ini sedang diproses. Tunggu sebentar sebelum mencoba lagi.',
	'storage_failed' => 'Status pengiriman tidak dapat disiapkan. Email belum dikirim; silakan coba kembali.',
	'failed_storage' => 'Email gagal dikirim dan status kegagalannya tidak tersimpan. Periksa log email sebelum mencoba kembali.',
	'tracking_error' => 'Email mungkin sudah dikirim, tetapi statusnya gagal disimpan. Pastikan terlebih dahulu sebelum mencoba kirim ulang.',
];
$email_notice = $email_notices[ $email_result ] ?? '';

$candidates = [];
foreach ( $applications as $app ) {
	$cand_id = (int) $app['applicant_id'];
	$app_id = (int) $app['id'];
	$created_at = (string) ( $app['created_at'] ?? '' );
	$year = $created_at ? date( 'Y', strtotime( $created_at ) ) : date( 'Y' );
	$batch = $created_at ? date( 'Y-m', strtotime( $created_at ) ) : date( 'Y-m' );
	$raw_status = strtoupper( (string) ( $app['status'] ?? 'SUBMITTED' ) );

	$final_decision = strtoupper( trim( (string) ( $app['hr_final_decision'] ?? '' ) ) );
	if ( '' === $final_decision ) {
		$final_decision = strtoupper( trim( (string) ( $app['final_status'] ?? '' ) ) );
	}
	if ( '' === $final_decision && in_array( $raw_status, [ 'DITERIMA', 'DITOLAK' ], true ) ) {
		$final_decision = $raw_status;
	}
	$decision = 'Menunggu Keputusan';
	if ( in_array( $final_decision, [ 'DITERIMA', 'ACCEPTED', 'LOLOS', 'Diterima' ], true ) ) {
		$decision = 'Diterima';
	} elseif ( in_array( $final_decision, [ 'DITOLAK', 'REJECTED', 'TIDAK_LOLOS', 'Tidak Diterima' ], true ) ) {
		$decision = 'Tidak Diterima';
	}
	$user_selection_status = trim( (string) ( $app['user_selection_status'] ?? '' ) );
	$user_passed = in_array( strtoupper( $user_selection_status ), [ strtoupper( Recruitment_Database::USER_INTERVIEW_COMPLETED_STATUS ), 'LOLOS WAWANCARA USER', 'LOLOS' ], true );
	$hr_passed = 'LOLOS' === strtoupper( trim( (string) ( $app['hr_result'] ?? '' ) ) );
	$user_recommendation = trim( (string) ( $app['user_recommendation'] ?? '' ) );
	$user_result = '' !== $user_selection_status
		? $user_selection_status . ( '' !== $user_recommendation ? ' · ' . $user_recommendation : '' )
		: 'Belum dinilai';

	$email_record = in_array( $decision, [ 'Diterima', 'Tidak Diterima' ], true )
		? recruitment_get_final_decision_email_record( (string) $app_id, 'Diterima' === $decision ? 'DITERIMA' : 'DITOLAK' )
		: null;
	$sending_timestamp = is_array( $email_record ) ? absint( $email_record['attempted_at'] ) : 0;
	$stale_sending = is_array( $email_record )
		&& 'sending' === $email_record['status']
		&& ( 0 === $sending_timestamp || time() - $sending_timestamp >= 15 * MINUTE_IN_SECONDS );
	$email_status = ! is_array( $email_record )
		? 'Belum Dikirim'
		: ( 'sent' === $email_record['status']
			? 'Terkirim'
			: ( 'failed' === $email_record['status']
				? 'Gagal'
				: ( 'sending' === $email_record['status'] ? ( $stale_sending ? 'Perlu Verifikasi' : 'Sedang Dikirim' ) : 'Belum Dikirim' ) ) );

	$candidates[] = [
		'id'            => $cand_id,
		'application_id'=> $app_id,
		'name'          => (string) ( $app['applicant_name'] ?: 'Pelamar #' . $cand_id ),
		'code'          => 'DW-' . $year . '-' . str_pad( (string) $cand_id, 4, '0', STR_PAD_LEFT ),
		'position'      => (string) ( $app['title'] ?: 'Posisi belum ditentukan' ),
		'dealer'        => (string) ( $app['dealer'] ?: '-' ),
		'department'    => (string) ( $app['department'] ?: '-' ),
		'batch'         => $batch,
		'year'          => $year,
		'stage'          => (string) ( $app['stage'] ?? '' ),
		'hr_result'      => (string) ( $app['hr_result'] ?? '—' ),
		'user_result'   => $user_result,
		'decision'      => $decision,
		'decision_date' => $created_at ? date( 'Y-m-d', strtotime( $created_at ) ) : '',
		'email_status'  => $email_status,
		'email_date'    => is_array( $email_record ) && 'sent' === $email_record['status'] && '' !== $email_record['sent_at']
			? wp_date( 'j M Y H:i', absint( $email_record['sent_at'] ) )
			: '',
		'email_error'   => is_array( $email_record ) ? $email_record['error'] : '',
		'email'         => (string) ( $app['applicant_email'] ?: '' ),
		'user_interview_ready' => $hr_passed && $user_passed,
	];
}

$analytics_records = [];
foreach ( $candidates as $cand ) {
	$analytics_records[] = [
		'name'          => $cand['name'],
		'code'          => $cand['code'],
		'batch'         => $cand['batch'],
		'year'          => $cand['year'],
		'dealer'        => $cand['dealer'],
		'department'    => $cand['department'],
		'position'      => $cand['position'],
		'period'        => 'Semester ' . ( (int) date( 'n', strtotime( $cand['decision_date'] ?: 'now' ) ) <= 6 ? '1' : '2' ),
		'source'        => 'Website Karier DAW',
		'stage'         => 'Final Decision',
		'status'        => $cand['decision'],
		'admin_pass'    => in_array( strtoupper( (string) ( $cand['stage'] ?? '' ) ), [ 'ADMINISTRASI', 'PSIKOTES', 'INTERVIEW_HR', 'INTERVIEW_USER', 'FINAL' ], true ),
		'psych_active'  => in_array( strtoupper( (string) ( $cand['stage'] ?? '' ) ), [ 'PSIKOTES', 'INTERVIEW_HR', 'INTERVIEW_USER', 'FINAL' ], true ),
		'psych_pass'    => in_array( strtoupper( (string) ( $cand['stage'] ?? '' ) ), [ 'INTERVIEW_HR', 'INTERVIEW_USER', 'FINAL' ], true ),
		'hr_interview'  => in_array( strtoupper( (string) ( $cand['stage'] ?? '' ) ), [ 'INTERVIEW_USER', 'FINAL' ], true ),
		'user_interview'=> $cand['user_interview_ready'],
	];
}

$options = [ 'batch' => [], 'year' => [], 'dealer' => [], 'department' => [], 'position' => [], 'user_result' => [], 'decision' => [], 'email_status' => [], 'period' => [] ];
foreach ( $candidates as $candidate ) {
	foreach ( $options as $key => $values ) {
		if ( isset( $candidate[ $key ] ) ) {
			$options[ $key ][ $candidate[ $key ] ] = $candidate[ $key ];
		}
	}
}
foreach ( $options as &$values ) {
	ksort( $values );
}
unset( $values );

$filtered_candidates = [];
foreach ( $candidates as $candidate ) {
	$searchable = strtolower( $candidate['name'] . ' ' . $candidate['code'] . ' ' . $candidate['position'] . ' ' . $candidate['dealer'] . ' ' . $candidate['department'] . ' ' . $candidate['user_result'] );
	$matches_search = '' === $filters['search'] || false !== strpos( $searchable, strtolower( $filters['search'] ) );
	$matches = $matches_search;
	foreach ( [ 'batch', 'year', 'dealer', 'department', 'position', 'user_result' ] as $key ) {
		if ( '' !== $filters[ $key ] && $candidate[ $key ] !== $filters[ $key ] ) {
			$matches = false;
		}
	}
	if ( 'decision' === $section && $application_id_filter > 0 && $candidate['application_id'] !== $application_id_filter ) {
		$matches = false;
	}
	if ( 'decision' === $section && '' !== $filters['decision'] && $candidate['decision'] !== $filters['decision'] ) {
		$matches = false;
	}
	if ( 'email' === $section && '' !== $filters['decision'] && $candidate['decision'] !== $filters['decision'] ) {
		$matches = false;
	}
	if ( 'email' === $section && '' !== $filters['email_status'] && $candidate['email_status'] !== $filters['email_status'] ) {
		$matches = false;
	}
	if ( 'email' === $section && ( 'Menunggu Keputusan' === $candidate['decision'] || empty( $candidate['user_interview_ready'] ) ) ) {
		$matches = false;
	}
	if ( $matches ) {
		$filtered_candidates[] = $candidate;
	}
}

$decision_candidates = array_values(
	array_filter(
		$filtered_candidates,
		static fn ( array $candidate ): bool => ! empty( $candidate['user_interview_ready'] )
	)
);
$final_decision_stats = [ 'total' => count( $decision_candidates ), 'waiting' => 0, 'accepted' => 0, 'rejected' => 0 ];
foreach ( $decision_candidates as $candidate ) {
	if ( 'Diterima' === $candidate['decision'] ) {
		$final_decision_stats['accepted']++;
	} elseif ( 'Tidak Diterima' === $candidate['decision'] ) {
		$final_decision_stats['rejected']++;
	} else {
		$final_decision_stats['waiting']++;
	}
}

$selected_candidate = null;
foreach ( $candidates as $candidate ) {
	if ( (int) $candidate['application_id'] === $application_id_filter ) {
		$selected_candidate = $candidate;
		break;
	}
}
$selected_final_event_key = '';
if ( $selected_candidate && 'Menunggu Keputusan' !== $selected_candidate['decision'] ) {
	$selected_timeline = $database->get_applicant_application_timeline(
		(string) $selected_candidate['id'],
		(string) $selected_candidate['application_id']
	);
	$selected_latest_event = $selected_timeline ? $selected_timeline[ count( $selected_timeline ) - 1 ] : null;
	$selected_announcement = is_array( $selected_latest_event )
		? recruitment_get_application_stage_announcement( $selected_latest_event )
		: null;
	$selected_decision_outcome = 'Diterima' === $selected_candidate['decision'] ? 'passed' : 'failed';
	if (
		! $database->has_error()
		&& is_array( $selected_latest_event )
		&& is_array( $selected_announcement )
		&& ! empty( $selected_announcement['is_final'] )
		&& $selected_decision_outcome === $selected_announcement['outcome']
	) {
		$selected_final_event_key = recruitment_application_result_event_key( $selected_latest_event );
	}
}
$prepared_final_email_templates = [];
$selected_final_template_id = 'Diterima' === ( $selected_candidate['decision'] ?? '' )
	? 'pengumuman_diterima'
	: 'pengumuman_ditolak';
$selected_email_content = null;
if ( $selected_candidate ) {
	$final_email_vars = [
		'nama' => $selected_candidate['name'],
		'posisi' => $selected_candidate['position'],
		'dealer' => $selected_candidate['dealer'],
		'tahap' => 'Final Decision',
		'tanggal' => wp_date( 'j F Y' ),
	];
	foreach ( recruitment_get_email_templates() as $template_id => $template ) {
		$prepared_final_email_templates[ $template_id ] = [
			'id' => (string) ( $template['id'] ?? $template_id ),
			'title' => (string) ( $template['title'] ?? $template_id ),
			'category' => (string) ( $template['category'] ?? '' ),
			'subject' => recruitment_replace_template_placeholders( (string) ( $template['subject'] ?? '' ), $final_email_vars ),
			'body' => recruitment_replace_template_placeholders( (string) ( $template['body'] ?? '' ), $final_email_vars ),
		];
	}
	$selected_template = $prepared_final_email_templates[ $selected_final_template_id ] ?? [];
	$selected_email_content = recruitment_build_final_decision_email(
		$selected_candidate['name'],
		$selected_candidate['position'],
		$selected_candidate['decision'],
		(string) ( $selected_template['subject'] ?? '' ),
		(string) ( $selected_template['body'] ?? '' )
	);
}

$analytics_filters = [ 'batch', 'year', 'dealer', 'department', 'position', 'period' ];
$filtered_analytics = [];
foreach ( $analytics_records as $record ) {
	$matches = true;
	foreach ( $analytics_filters as $key ) {
		if ( '' !== $filters[ $key ] && $record[ $key ] !== $filters[ $key ] ) {
			$matches = false;
		}
	}
	if ( '' !== $filters['search'] && false === strpos( strtolower( $record['name'] . ' ' . $record['code'] ), strtolower( $filters['search'] ) ) ) {
		$matches = false;
	}
	if ( $matches ) {
		$filtered_analytics[] = $record;
	}
}

$email_stats = [ 'total' => count( $filtered_candidates ), 'sent' => 0, 'pending' => 0, 'failed' => 0 ];
$decision_stats = [ 'total' => count( $filtered_candidates ), 'waiting' => 0, 'accepted' => 0, 'rejected' => 0 ];
foreach ( $filtered_candidates as $candidate ) {
	if ( 'Terkirim' === $candidate['email_status'] ) {
		$email_stats['sent']++;
	} elseif ( 'Gagal' === $candidate['email_status'] ) {
		$email_stats['failed']++;
	} else {
		$email_stats['pending']++;
	}
	if ( 'Diterima' === $candidate['decision'] ) {
		$decision_stats['accepted']++;
	} elseif ( 'Tidak Diterima' === $candidate['decision'] ) {
		$decision_stats['rejected']++;
	} else {
		$decision_stats['waiting']++;
	}
}
$email_total_pages = max( 1, (int) ceil( count( $filtered_candidates ) / $email_page_size ) );
$email_page = min( $email_page, $email_total_pages );
$email_page_candidates = array_slice( $filtered_candidates, ( $email_page - 1 ) * $email_page_size, $email_page_size );
$email_page_filter_args = array_filter( $filters, static fn ( string $value ): bool => '' !== $value );
$email_page_url = add_query_arg(
	array_merge( $page_base_args, [ 'section' => 'email' ], $email_page_filter_args ),
	$page_url
);

$analytics_stats = [ 'total' => count( $filtered_analytics ), 'admin' => 0, 'psych_active' => 0, 'psych_pass' => 0, 'hr' => 0, 'user' => 0, 'accepted' => 0, 'rejected' => 0 ];
$source_counts = [];
$accepted_sources = [];
foreach ( $filtered_analytics as $record ) {
	foreach ( [ 'admin_pass' => 'admin', 'psych_active' => 'psych_active', 'psych_pass' => 'psych_pass', 'hr_interview' => 'hr', 'user_interview' => 'user' ] as $source_key => $stat_key ) {
		if ( $record[ $source_key ] ) {
			$analytics_stats[ $stat_key ]++;
		}
	}
	if ( 'Diterima' === $record['status'] ) {
		$analytics_stats['accepted']++;
		$accepted_sources[ $record['source'] ] = ( $accepted_sources[ $record['source'] ] ?? 0 ) + 1;
	} elseif ( 'Tidak Diterima' === $record['status'] ) {
		$analytics_stats['rejected']++;
	}
	$source_counts[ $record['source'] ] = ( $source_counts[ $record['source'] ] ?? 0 ) + 1;
}
arsort( $source_counts );
arsort( $accepted_sources );
$pipeline = [
	[ 'label' => 'Lamaran Masuk', 'value' => $analytics_stats['total'] ],
	[ 'label' => 'Seleksi Administrasi', 'value' => $analytics_stats['admin'] ],
	[ 'label' => 'Psikotes', 'value' => $analytics_stats['psych_active'] ],
	[ 'label' => 'Wawancara HR', 'value' => $analytics_stats['hr'] ],
	[ 'label' => 'Wawancara User', 'value' => $analytics_stats['user'] ],
	[ 'label' => 'Final Decision', 'value' => ( $analytics_stats['accepted'] + $analytics_stats['rejected'] ) ],
];

$filter_options = static function ( string $key, array $values ) use ( $filters ): void {
	foreach ( $values as $value ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $value ), selected( $filters[ $key ], (string) $value, false ), esc_html( (string) $value ) );
	}
};
$filter_form = static function ( string $tab, array $fields, string $search_placeholder = 'Cari nama, kode lamaran, atau posisi...' ) use ( $options, $filters, $page_url, $page_base_args, $filter_options ): void {
	?>
	<form method="get" class="daw-fd-filter daw-fd-filter--<?= esc_attr( $tab ) ?>" action="<?= esc_url( $page_url ) ?>">
		<input type="hidden" name="page" value="<?= esc_attr( $page_base_args['page'] ) ?>" />
		<input type="hidden" name="section" value="<?= esc_attr( $tab ) ?>" />
		<?php if ( absint( $_GET['application_id'] ?? 0 ) > 0 ) : ?><input type="hidden" name="application_id" value="<?= esc_attr( (string) absint( $_GET['application_id'] ) ) ?>" /><?php endif; ?>
		<div class="daw-fd-filter__search"><input type="search" name="search" value="<?= esc_attr( $filters['search'] ) ?>" placeholder="<?= esc_attr( $search_placeholder ) ?>" /><button class="button" type="submit">Cari</button><a class="button" href="<?= esc_url( add_query_arg( array_merge( $page_base_args, [ 'section' => $tab ] ), $page_url ) ) ?>">Reset</a></div>
		<div class="daw-fd-filter__fields">
			<?php foreach ( $fields as $field => $label ) : ?>
				<label><span><?= esc_html( $label ) ?></span><select name="<?= esc_attr( $field ) ?>"><option value="">Semua</option><?php $filter_options( $field, $options[ $field ] ?? [] ); ?></select></label>
			<?php endforeach; ?>
			<button class="button button-primary" type="submit">Terapkan</button>
		</div>
	</form>
	<?php
};
?>
<div class="wrap recruitment-admin daw-final-decision-page">
	<?php require recruitment_get_plugin_path( 'admin/components/header.php' ); ?>

	<nav class="daw-fd-tabs" aria-label="Final Decision">
		<a href="<?= esc_url( $tab_url( 'decision' ) ) ?>" class="<?= 'decision' === $section ? 'is-active' : '' ?>" <?= 'decision' === $section ? 'aria-current="page"' : '' ?>>Keputusan Akhir</a>
		<a href="<?= esc_url( $tab_url( 'email' ) ) ?>" class="<?= 'email' === $section ? 'is-active' : '' ?>" <?= 'email' === $section ? 'aria-current="page"' : '' ?>>Email &amp; Pemberitahuan</a>
		<a href="<?= esc_url( $tab_url( 'analytics' ) ) ?>" class="<?= 'analytics' === $section ? 'is-active' : '' ?>" <?= 'analytics' === $section ? 'aria-current="page"' : '' ?>>Statistik Rekrutmen</a>
	</nav>

	<?php if ( 'decision' === $section ) : ?>
		<?php if ( '' !== $decision_notice ) : ?><p class="daw-fd-notice"><?= esc_html( $decision_notice ) ?></p><?php endif; ?>
		<section class="daw-fd-stats" aria-label="Ringkasan keputusan akhir">
			<article><span>Total Kandidat Tahap Akhir</span><strong><?= esc_html( (string) $final_decision_stats['total'] ) ?></strong></article>
			<article><span>Menunggu Keputusan</span><strong class="is-amber"><?= esc_html( (string) $final_decision_stats['waiting'] ) ?></strong></article>
			<article><span>Diterima</span><strong class="is-green"><?= esc_html( (string) $final_decision_stats['accepted'] ) ?></strong></article>
			<article><span>Tidak Diterima</span><strong class="is-red"><?= esc_html( (string) $final_decision_stats['rejected'] ) ?></strong></article>
		</section>
		<?php $filter_form( 'decision', [ 'batch' => 'Batch Rekrutmen', 'year' => 'Tahun', 'dealer' => 'Dealer', 'department' => 'Departemen', 'position' => 'Posisi', 'user_result' => 'Hasil Wawancara User', 'decision' => 'Status Keputusan' ], 'Cari nama, kode lamaran, atau posisi...' ); ?>
		<div class="daw-fd-table-card daw-fd-ready-card">
			<div class="daw-fd-table-scroll"><table class="daw-fd-table daw-fd-ready-table">
				<thead><tr><th>No.</th><th>Nama Pelamar</th><th>Posisi</th><th>Dealer / Departemen</th><th>Hasil User</th><th>Tanggal</th><th>Status Keputusan</th><th>Aksi</th></tr></thead>
				<tbody>
				<?php if ( empty( $decision_candidates ) ) : ?>
					<tr><td class="daw-fd-empty" colspan="8">Belum ada kandidat pada tahap ini.</td></tr>
				<?php else : ?>
					<?php foreach ( $decision_candidates as $candidate_index => $candidate ) : ?>
						<tr id="final-decision-candidate-<?= esc_attr( (string) $candidate['application_id'] ) ?>">
							<td><?= esc_html( (string) ( $candidate_index + 1 ) ) ?></td>
							<td><strong><?= esc_html( $candidate['name'] ) ?></strong><small><?= esc_html( $candidate['code'] ) ?></small></td>
							<td><?= esc_html( $candidate['position'] ) ?></td>
							<td><?= esc_html( $candidate['dealer'] ) ?><small><?= esc_html( $candidate['department'] ?: '-' ) ?></small></td>
							<td><span class="daw-fd-badge <?= 'Belum dinilai' === $candidate['user_result'] ? 'is-amber' : 'is-blue' ?>"><?= esc_html( $candidate['user_result'] ) ?></span></td>
							<td><?= esc_html( $candidate['decision_date'] ?: '—' ) ?></td>
							<td><span class="daw-fd-badge <?= esc_attr( 'Diterima' === $candidate['decision'] ? 'is-green' : ( 'Tidak Diterima' === $candidate['decision'] ? 'is-red' : 'is-amber' ) ) ?>"><?= esc_html( 'Tidak Diterima' === $candidate['decision'] ? 'Ditolak' : ( 'Menunggu Keputusan' === $candidate['decision'] ? 'Pending' : $candidate['decision'] ) ) ?></span></td>
							<td><div class="daw-fd-row-actions">
								<a class="daw-fd-text-link" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-user-interview', 'view' => 'notes', 'application_id' => $candidate['application_id'] ], $page_url ) ) ?>">Lihat Detail</a>
								<?php if ( 'Menunggu Keputusan' === $candidate['decision'] ) : ?>
									<form method="post" action="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-final-decision', 'section' => 'decision' ], $page_url ) ) ?>" class="daw-fd-decision-actions">
										<?php wp_nonce_field( 'daw_save_final_decision' ); ?>
										<input type="hidden" name="daw_final_decision_action" value="save_final_decision" />
										<input type="hidden" name="application_id" value="<?= esc_attr( (string) $candidate['application_id'] ) ?>" />
										<button class="button button-small" type="submit" name="decision" value="accept">Diterima</button>
										<button class="button button-small daw-fd-reject-button" type="submit" name="decision" value="reject">Tidak Diterima</button>
									</form>
								<?php endif; ?>
							</div></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table></div>
		</div>

	<?php elseif ( 'email' === $section ) : ?>
		<?php if ( '' !== $decision_notice ) : ?><p class="daw-fd-notice"><?= esc_html( $decision_notice ) ?></p><?php endif; ?>
		<?php if ( '' !== $email_notice ) : ?><p class="daw-fd-notice" role="status"><?= esc_html( $email_notice ) ?></p><?php endif; ?>
		<section class="daw-fd-stats daw-fd-stats--email" aria-label="Ringkasan email">
			<article><span>Total Email</span><strong><?= esc_html( number_format_i18n( $email_stats['total'] ) ) ?></strong></article>
			<article><span>Terkirim</span><strong class="is-blue"><?= esc_html( number_format_i18n( $email_stats['sent'] ) ) ?></strong></article>
			<article><span>Belum Dikirim</span><strong class="is-amber"><?= esc_html( number_format_i18n( $email_stats['pending'] ) ) ?></strong></article>
			<article><span>Gagal Dikirim</span><strong class="is-red"><?= esc_html( number_format_i18n( $email_stats['failed'] ) ) ?></strong></article>
		</section>
		<?php $filter_form( 'email', [ 'batch' => 'Batch', 'position' => 'Posisi', 'dealer' => 'Dealer', 'decision' => 'Keputusan Akhir', 'email_status' => 'Status Email' ], 'Nama / kode...' ); ?>

		<?php if ( $selected_candidate && 'email' === $section ) : ?>
			<?php
			$modal_close_url = add_query_arg(
				array_merge( $page_base_args, [ 'section' => 'email', 'email_page' => $email_page ], $email_page_filter_args ),
				$page_url
			);
			$can_send_final_email = '' !== $selected_final_event_key
				&& ! empty( $selected_candidate['user_interview_ready'] )
				&& 'Sedang Dikirim' !== $selected_candidate['email_status']
				&& is_email( $selected_candidate['email'] );
			?>
			<div class="daw-email-confirmation" role="presentation">
				<section class="daw-email-confirmation__dialog daw-email-confirmation__dialog--final" role="dialog" aria-modal="true" aria-labelledby="daw-final-email-title" tabindex="-1">
					<div class="daw-email-confirmation__header">
						<div>
							<span class="daw-email-confirmation__eyebrow">FINAL DECISION</span>
							<h2 id="daw-final-email-title">Pratinjau &amp; kirim email</h2>
							<p>Periksa dan edit email sebelum dikirim kepada <?= esc_html( $selected_candidate['name'] ) ?>.</p>
						</div>
						<a class="daw-email-confirmation__close" href="<?= esc_url( $modal_close_url ) ?>" aria-label="Tutup pratinjau email">&times;</a>
					</div>

					<form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" id="daw-final-email-form">
						<input type="hidden" name="action" value="daw_send_final_decision_email" />
						<input type="hidden" name="application_id" value="<?= esc_attr( (string) $selected_candidate['application_id'] ) ?>" />
						<input type="hidden" name="event_key" value="<?= esc_attr( $selected_final_event_key ) ?>" />
						<?php wp_nonce_field( 'daw_send_final_decision_email_' . $selected_candidate['application_id'] ); ?>

						<div class="daw-email-confirmation__body">
							<div class="daw-email-confirmation__recipient">
								<label for="daw-final-email-recipient">Email Penerima / Tujuan *</label>
								<input type="email" id="daw-final-email-recipient" name="recipient_email" value="<?= esc_attr( $selected_candidate['email'] ) ?>" required />
								<small>Alamat email ini akan diperbarui pada profil pelamar jika Anda mengubahnya.</small>
							</div>

							<div class="daw-email-confirmation__field">
								<label for="daw-final-email-template">Template Email (dari Email Recruitment)</label>
								<select id="daw-final-email-template" name="selected_template_id">
									<?php foreach ( $prepared_final_email_templates as $template_id => $template ) : ?>
										<option value="<?= esc_attr( (string) $template_id ) ?>" <?= (string) $template_id === $selected_final_template_id ? 'selected' : '' ?>>[<?= esc_html( strtoupper( $template['category'] ) ) ?>] <?= esc_html( $template['title'] ) ?></option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="daw-email-confirmation__field">
								<label for="daw-final-email-subject">Subjek Email</label>
								<input type="text" id="daw-final-email-subject" name="email_subject" value="<?= esc_attr( $selected_email_content['subject'] ) ?>" required />
							</div>

							<div class="daw-email-confirmation__field">
								<label for="daw-final-email-body">Isi Pesan Email</label>
								<textarea id="daw-final-email-body" name="email_body" rows="6" required><?= esc_textarea( $selected_email_content['body'] ) ?></textarea>
							</div>

							<div class="daw-email-confirmation__preview-wrap">
								<span>Pratinjau Tampilan Email:</span>
								<iframe id="daw-final-email-preview" class="daw-email-confirmation__preview" title="Pratinjau email keputusan akhir" sandbox="" srcdoc="<?= esc_attr( $selected_email_content['html'] ) ?>"></iframe>
							</div>

							<?php if ( 'Gagal' === $selected_candidate['email_status'] ) : ?><p class="daw-fd-notice" role="status">Pengiriman terakhir gagal. Periksa konfigurasi email lalu coba kirim ulang.</p><?php elseif ( 'Terkirim' === $selected_candidate['email_status'] && '' !== $selected_candidate['email_error'] ) : ?><p class="daw-fd-notice" role="status">Email sebelumnya sudah terkirim, tetapi percobaan kirim ulang gagal. Hasil tracking tetap tersedia.</p><?php elseif ( 'Perlu Verifikasi' === $selected_candidate['email_status'] ) : ?><p class="daw-fd-notice" role="status">Status percobaan sebelumnya belum terverifikasi. Pastikan email belum diterima pelamar sebelum mencoba ulang.</p><?php endif; ?>
							<?php if ( ! $can_send_final_email ) : ?>
								<p class="daw-fd-inline-notice"><?= '' === $selected_final_event_key ? 'Riwayat keputusan akhir belum dapat diverifikasi. Email belum bisa dikirim.' : ( 'Sedang Dikirim' === $selected_candidate['email_status'] ? 'Pengiriman sedang diproses.' : ( empty( $selected_candidate['user_interview_ready'] ) ? 'Email keputusan hanya tersedia setelah seluruh tahap wawancara selesai.' : 'Alamat email pelamar belum valid.' ) ) ?></p>
							<?php endif; ?>
						</div>

						<div class="daw-email-confirmation__actions">
							<a class="button daw-email-confirmation__cancel" href="<?= esc_url( $modal_close_url ) ?>">Batal</a>
							<button type="button" id="daw-final-email-submit" class="button button-primary daw-email-confirmation__approve" data-final-email-confirm-open <?= $can_send_final_email ? '' : 'disabled' ?>><?= in_array( $selected_candidate['email_status'], [ 'Terkirim', 'Perlu Verifikasi' ], true ) ? 'Kirim Ulang' : 'Kirim Email' ?></button>
						</div>
					</form>
				</section>
			</div>

			<dialog id="daw-final-email-confirmation" class="daw-email-send-confirmation" aria-labelledby="daw-final-email-confirmation-title">
				<div class="daw-email-confirmation__header">
					<div>
						<span class="daw-email-confirmation__eyebrow">KONFIRMASI PENGIRIMAN</span>
						<h2 id="daw-final-email-confirmation-title">Kirim email keputusan akhir?</h2>
						<p>Pastikan detail email sudah benar sebelum dikirim.</p>
					</div>
					<button type="button" class="daw-email-confirmation__close" data-final-email-confirm-cancel aria-label="Kembali ke edit email">&times;</button>
				</div>
				<div class="daw-email-send-confirmation__details">
					<p><strong>Penerima</strong><span data-final-email-confirm-recipient></span></p>
					<p><strong>Keputusan</strong><span><?= esc_html( $selected_candidate['decision'] ) ?></span></p>
					<p><strong>Subjek</strong><span data-final-email-confirm-subject></span></p>
				</div>
				<div class="daw-email-confirmation__actions">
					<button type="button" class="button daw-email-confirmation__cancel" data-final-email-confirm-cancel>Periksa Kembali</button>
					<button type="button" id="daw-final-email-confirm-submit" class="button button-primary daw-email-confirmation__approve">Ya, Kirim Email</button>
				</div>
			</dialog>

			<script>
			(function() {
				const templates = <?= wp_json_encode( $prepared_final_email_templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ?>;
				const select = document.getElementById('daw-final-email-template');
				const recipientInput = document.getElementById('daw-final-email-recipient');
				const subjectInput = document.getElementById('daw-final-email-subject');
				const bodyInput = document.getElementById('daw-final-email-body');
				const frame = document.getElementById('daw-final-email-preview');
				const form = document.getElementById('daw-final-email-form');
				const openConfirmButton = document.querySelector('[data-final-email-confirm-open]');
				const confirmation = document.getElementById('daw-final-email-confirmation');
				const confirmRecipient = document.querySelector('[data-final-email-confirm-recipient]');
				const confirmSubject = document.querySelector('[data-final-email-confirm-subject]');
				const confirmButtons = document.querySelectorAll('[data-final-email-confirm-cancel]');
				const confirmSubmitButton = document.getElementById('daw-final-email-confirm-submit');
				const trackingUrl = <?= wp_json_encode( home_url( '/career/?recruitment_page=applicant-tracking' ) ) ?>;
				const decisionLabel = <?= wp_json_encode( 'Diterima' === $selected_candidate['decision'] ? 'Diterima' : 'Tidak Diterima' ) ?>;

				function escapeHtml(value) {
					return String(value || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
				}

				function updatePreview() {
					if (!frame || !subjectInput || !bodyInput) {
						return;
					}
					const bodyHtml = escapeHtml(bodyInput.value).replace(/\r\n|\r|\n/g, '<br />\n');
					const badgeHtml = '<div style="margin-bottom:20px;padding:12px 16px;background:#fef2f2;border-left:4px solid #c8102e;border-radius:6px;"><span style="font-size:12px;font-weight:700;color:#c8102e;text-transform:uppercase;letter-spacing:0.5px;">Keputusan Akhir:</span> <strong style="font-size:14px;color:#111827;">' + escapeHtml(decisionLabel) + '</strong></div>';
					frame.srcdoc = '<!doctype html>\n<html lang="id">\n<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' + escapeHtml(subjectInput.value) + '</title></head>\n<body style="margin:0;padding:32px 16px;background:#f3f4f6;color:#111827;font-family:Arial,Helvetica,sans-serif;-webkit-font-smoothing:antialiased;">\n<table role="presentation" style="width:100%;max-width:620px;margin:0 auto;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 4px 6px -1px rgba(0,0,0,0.05);">\n<tr><td style="padding:22px 28px;background:#c8102e;color:#fff;"><div style="font-size:18px;font-weight:800;letter-spacing:.04em;display:inline-block;">DAW <span style="color:#fee2e2;font-weight:400;font-size:14px;">| REKRUTMEN</span></div></td></tr>\n<tr><td style="padding:32px 28px 24px;">' + badgeHtml + '<div style="font-size:14px;line-height:1.7;color:#374151;">' + bodyHtml + '</div><div style="margin-top:28px;padding-top:20px;border-top:1px solid #f3f4f6;text-align:center;"><a href="' + escapeHtml(trackingUrl) + '" style="display:inline-block;background:#c8102e;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:8px;box-shadow:0 2px 4px rgba(200,16,46,0.25);">Masuk ke Tracking Lamaran</a></div></td></tr>\n<tr><td style="padding:18px 28px;background:#f9fafb;border-top:1px solid #e5e7eb;color:#6b7280;font-size:12px;line-height:1.5;"><strong>PT Daya Adicipta Wisesa</strong><br>Jl. Raya Manado-Bitung KM 9.5, Watutumou II, Kalawat, Minahasa Utara, Sulawesi Utara.<br><span style="color:#9ca3af;font-size:11px;">Email ini dikirim otomatis terkait proses seleksi Anda. Mohon tidak membalas email ini secara langsung.</span></td></tr>\n</table>\n</body>\n</html>';
				}

				if (select) {
					select.addEventListener('change', function() {
						const template = templates[this.value];
						if (template && subjectInput && bodyInput) {
							subjectInput.value = template.subject;
							bodyInput.value = template.body;
							updatePreview();
						}
					});
				}
				if (subjectInput) subjectInput.addEventListener('input', updatePreview);
				if (bodyInput) bodyInput.addEventListener('input', updatePreview);
				if (openConfirmButton && confirmation && form) {
					openConfirmButton.addEventListener('click', function() {
						if (!form.reportValidity()) {
							return;
						}
						if (confirmRecipient && recipientInput) confirmRecipient.textContent = recipientInput.value;
						if (confirmSubject && subjectInput) confirmSubject.textContent = subjectInput.value;
						confirmation.showModal();
					});
				}
				confirmButtons.forEach(function(button) {
					button.addEventListener('click', function() {
						if (confirmation) confirmation.close();
					});
				});
				if (confirmSubmitButton && confirmation && form) {
					confirmSubmitButton.addEventListener('click', function() {
						if (!form.reportValidity()) {
							return;
						}
						confirmation.close();
						form.requestSubmit();
					});
				}
				if (form && confirmSubmitButton) {
					form.addEventListener('submit', function() {
						confirmSubmitButton.disabled = true;
						confirmSubmitButton.textContent = 'Mengirim email...';
					});
				}
				updatePreview();
			})();
			</script>
		<?php endif; ?>

		<div class="daw-fd-table-card">
			<div class="daw-fd-table-scroll"><table class="daw-fd-table daw-fd-email-table">
				<thead><tr><th>Nama Pelamar</th><th>Posisi / Dealer</th><th>Keputusan Akhir</th><th>Status Email</th><th>Tanggal Pengiriman</th><th>Aksi</th></tr></thead>
				<tbody>
				<?php if ( empty( $filtered_candidates ) ) : ?><tr><td class="daw-fd-empty" colspan="6">Tidak ada email yang sesuai dengan filter.</td></tr><?php endif; ?>
				<?php foreach ( $email_page_candidates as $candidate ) : ?>
					<tr>
						<td><strong><?= esc_html( $candidate['name'] ) ?></strong><small><?= esc_html( $candidate['code'] ) ?></small></td>
						<td><?= esc_html( $candidate['position'] ) ?><small><?= esc_html( $candidate['dealer'] ) ?></small></td>
						<td><span class="daw-fd-badge <?= esc_attr( 'Diterima' === $candidate['decision'] ? 'is-green' : ( 'Tidak Diterima' === $candidate['decision'] ? 'is-red' : 'is-amber' ) ) ?>"><?= esc_html( $candidate['decision'] ) ?></span></td>
						<td><span class="daw-fd-badge <?= esc_attr( 'Terkirim' === $candidate['email_status'] ? 'is-blue' : ( 'Gagal' === $candidate['email_status'] ? 'is-red' : 'is-amber' ) ) ?>"><?= esc_html( $candidate['email_status'] ) ?></span></td>
						<td><?= '' !== $candidate['email_date'] ? esc_html( $candidate['email_date'] ) : '—' ?></td>
						<td><a class="daw-fd-text-link" href="<?= esc_url( add_query_arg( array_merge( [ 'application_id' => $candidate['application_id'], 'email_page' => $email_page ], $email_page_filter_args, $page_base_args, [ 'section' => 'email' ] ), $page_url ) ) ?>">Pratinjau / Kirim</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		</div>
		<?php if ( count( $filtered_candidates ) > $email_page_size ) : ?>
			<nav class="daw-fd-carousel" aria-label="Navigasi daftar pelamar" aria-roledescription="carousel">
				<span>Pelamar <?= esc_html( (string) ( ( $email_page - 1 ) * $email_page_size + 1 ) ) ?>–<?= esc_html( (string) min( $email_page * $email_page_size, count( $filtered_candidates ) ) ) ?> dari <?= esc_html( number_format_i18n( count( $filtered_candidates ) ) ) ?> <small>Tampilan <?= esc_html( (string) $email_page ) ?> dari <?= esc_html( (string) $email_total_pages ) ?></small></span>
				<div>
					<?php if ( 1 < $email_page ) : ?><a class="button" href="<?= esc_url( add_query_arg( 'email_page', $email_page - 1, $email_page_url ) ) ?>" rel="prev">‹ Sebelumnya</a><?php else : ?><span class="button is-disabled" aria-disabled="true">‹ Sebelumnya</span><?php endif; ?>
					<?php if ( $email_page < $email_total_pages ) : ?><a class="button button-primary" href="<?= esc_url( add_query_arg( 'email_page', $email_page + 1, $email_page_url ) ) ?>" rel="next">Berikutnya ›</a><?php else : ?><span class="button is-disabled" aria-disabled="true">Berikutnya ›</span><?php endif; ?>
				</div>
			</nav>
		<?php endif; ?>

	<?php else : ?>
		<?php
		$analytics_options = [
			'batch' => [ '1-2026', '2-2026', '3-2026' ],
			'year' => [ '2026' ],
			'dealer' => array_values( array_unique( array_column( $analytics_records, 'dealer' ) ) ),
			'department' => array_values( array_unique( array_column( $analytics_records, 'department' ) ) ),
			'position' => array_values( array_unique( array_column( $analytics_records, 'position' ) ) ),
			'period' => [ 'Semester 1', 'Semester 2' ],
		];
		?>
		<form method="get" class="daw-fd-analytics-filter" action="<?= esc_url( $page_url ) ?>">
			<input type="hidden" name="page" value="recruitment-final-decision" /><input type="hidden" name="section" value="analytics" />
			<div class="daw-fd-analytics-filter__heading"><div><strong>Filter Statistik</strong><small>Data pelamar bersumber langsung dari Oracle Database.</small></div><div class="daw-fd-view-toggle"><a class="<?= 'pipeline' === $analytics_view ? 'is-active' : '' ?>" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-final-decision', 'section' => 'analytics', 'view' => 'pipeline' ], $page_url ) ) ?>">Pipeline View</a><a class="<?= 'table' === $analytics_view ? 'is-active' : '' ?>" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-final-decision', 'section' => 'analytics', 'view' => 'table' ], $page_url ) ) ?>">Table View</a></div></div>
			<div class="daw-fd-analytics-filter__fields">
				<?php foreach ( [ 'batch' => 'Batch Rekrutmen', 'year' => 'Tahun', 'dealer' => 'Dealer', 'department' => 'Departemen', 'position' => 'Posisi', 'period' => 'Periode' ] as $field => $label ) : ?>
					<label><span><?= esc_html( $label ) ?></span><select name="<?= esc_attr( $field ) ?>"><option value="">Semua</option><?php foreach ( $analytics_options[ $field ] as $value ) : ?><option value="<?= esc_attr( $value ) ?>" <?= selected( $filters[ $field ], $value, false ) ?>><?= esc_html( $value ) ?></option><?php endforeach; ?></select></label>
				<?php endforeach; ?><button class="button button-primary" type="submit">Terapkan</button><a class="button" href="<?= esc_url( add_query_arg( [ 'page' => 'recruitment-final-decision', 'section' => 'analytics', 'view' => $analytics_view ], $page_url ) ) ?>">Reset</a>
			</div>
		</form>

		<section class="daw-fd-stats daw-fd-stats--analytics" aria-label="Statistik rekrutmen">
			<article><span>Total Pelamar</span><strong><?= esc_html( number_format_i18n( $analytics_stats['total'] ) ) ?></strong></article>
			<article><span>Lolos Administrasi</span><strong><?= esc_html( number_format_i18n( $analytics_stats['admin'] ) ) ?></strong></article>
			<article><span>Mengikuti Psikotes</span><strong><?= esc_html( number_format_i18n( $analytics_stats['psych_active'] ) ) ?></strong></article>
			<article><span>Lolos Psikotes</span><strong><?= esc_html( number_format_i18n( $analytics_stats['psych_pass'] ) ) ?></strong></article>
			<article><span>Lolos Wawancara HR</span><strong><?= esc_html( number_format_i18n( $analytics_stats['hr'] ) ) ?></strong></article>
			<article><span>Wawancara User</span><strong><?= esc_html( number_format_i18n( $analytics_stats['user'] ) ) ?></strong></article>
			<article><span>Diterima</span><strong class="is-green"><?= esc_html( number_format_i18n( $analytics_stats['accepted'] ) ) ?></strong></article>
			<article><span>Tidak Diterima</span><strong class="is-red"><?= esc_html( number_format_i18n( $analytics_stats['rejected'] ) ) ?></strong></article>
		</section>

		<?php if ( 'pipeline' === $analytics_view ) : ?>
			<section class="daw-fd-panel">
				<h2>Recruitment Pipeline</h2><p>Pilih tahap untuk melihat banyak kandidat yang mencapai tahapan tersebut.</p>
				<div class="daw-fd-pipeline-cards">
					<?php foreach ( $pipeline as $step ) : ?><article><span><?= esc_html( $step['label'] ) ?></span><strong><?= esc_html( number_format_i18n( $step['value'] ) ) ?></strong><small>Dalam proses: <?= esc_html( number_format_i18n( max( 0, $step['value'] - $analytics_stats['accepted'] - $analytics_stats['rejected'] ) ) ) ?></small><div class="daw-fd-progress"><span style="width: <?= esc_attr( (string) ( $analytics_stats['total'] > 0 ? round( $step['value'] / $analytics_stats['total'] * 100 ) : 0 ) ) ?>%"></span></div></article><?php endforeach; ?>
				</div>
			</section>
			<div class="daw-fd-analytics-grid">
				<section class="daw-fd-panel"><h2>Sumber Informasi Lowongan</h2><p>Berdasarkan sumber informasi kandidat pada periode aktif.</p>
					<div class="daw-fd-sources"><?php foreach ( $source_counts as $source => $count ) : ?><div class="daw-fd-source"><span><?= esc_html( $source ) ?></span><div class="daw-fd-progress"><span style="width: <?= esc_attr( (string) ( $analytics_stats['total'] > 0 ? round( $count / $analytics_stats['total'] * 100 ) : 0 ) ) ?>%"></span></div><small><?= esc_html( (string) $count ) ?> · <?= esc_html( (string) ( $analytics_stats['total'] > 0 ? round( $count / $analytics_stats['total'] * 100 ) : 0 ) ) ?>%</small></div><?php endforeach; ?></div>
					<div class="daw-fd-mini-table"><strong>Sumber</strong><strong>Pelamar</strong><strong>Lolos Admin</strong><strong>Diterima</strong><?php foreach ( $source_counts as $source => $count ) : ?><span><?= esc_html( $source ) ?></span><span><?= esc_html( (string) $count ) ?></span><span><?= esc_html( (string) min( $count, max( 0, $count - 1 ) ) ) ?></span><span><?= esc_html( (string) ( $accepted_sources[ $source ] ?? 0 ) ) ?></span><?php endforeach; ?></div>
				</section>
				<section class="daw-fd-panel"><h2>Sumber Pelamar Diterima</h2><p>Distribusi kontribusi sumber berdasarkan kandidat yang diterima.</p>
					<ul class="daw-fd-accepted-sources"><?php foreach ( $accepted_sources as $source => $count ) : ?><li><span><?= esc_html( $source ) ?></span><strong><?= esc_html( (string) $count ) ?></strong></li><?php endforeach; ?></ul>
					<div class="daw-fd-acceptance"><span>Acceptance Rate</span><strong><?= esc_html( (string) ( $analytics_stats['total'] > 0 ? round( $analytics_stats['accepted'] / $analytics_stats['total'] * 100 ) : 0 ) ) ?>%</strong><small>Diterima dibanding total pelamar pada filter aktif.</small></div>
				</section>
			</div>
		<?php else : ?>
			<section class="daw-fd-table-card"><div class="daw-fd-table-scroll"><table class="daw-fd-table"><thead><tr><th>Kode Lamaran</th><th>Nama</th><th>Dealer / Departemen</th><th>Posisi</th><th>Sumber</th><th>Tahap</th><th>Status</th></tr></thead><tbody>
				<?php if ( empty( $filtered_analytics ) ) : ?><tr><td colspan="7" class="daw-fd-empty">Tidak ada data untuk filter ini.</td></tr><?php endif; ?>
				<?php foreach ( $filtered_analytics as $record ) : ?><tr><td><?= esc_html( $record['code'] ) ?></td><td><strong><?= esc_html( $record['name'] ) ?></strong></td><td><?= esc_html( $record['dealer'] ) ?><small><?= esc_html( $record['department'] ) ?></small></td><td><?= esc_html( $record['position'] ) ?></td><td><?= esc_html( $record['source'] ) ?></td><td><?= esc_html( $record['stage'] ) ?></td><td><span class="daw-fd-badge <?= esc_attr( 'Diterima' === $record['status'] ? 'is-green' : ( 'Tidak Diterima' === $record['status'] ? 'is-red' : 'is-amber' ) ) ?>"><?= esc_html( $record['status'] ) ?></span></td></tr><?php endforeach; ?>
				</tbody></table></div></section>
		<?php endif; ?>
	<?php endif; ?>
</div>