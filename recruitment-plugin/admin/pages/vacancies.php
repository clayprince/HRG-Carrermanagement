<?php
$hr_identity = recruitment_get_current_hr_identity();
$list_url = recruitment_get_admin_url( 'vacancies' );
$view = sanitize_key( $_GET['view'] ?? 'list' );
$notice = sanitize_key( wp_unslash( $_GET['vacancy_notice'] ?? '' ) );
$notice_messages = [
    'saved' => 'Lowongan berhasil disimpan.',
    'status_updated' => 'Status lowongan berhasil diperbarui.',
    'draft_deleted' => 'Draft lowongan dipindahkan ke Trash dan dapat dipulihkan.',
    'draft_delete_failed' => 'Draft lowongan gagal dipindahkan ke Trash. Periksa kembali status lowongan.',
    'draft_deleted_fptk_unlink_failed' => 'Draft sudah dipindahkan ke Trash, tetapi tautan FPTK gagal dilepas. Hubungi admin sebelum menggunakan FPTK tersebut kembali.',
    'invalid_data' => 'Lowongan belum disimpan. Periksa nama posisi dan departemen; Dealer serta deadline wajib diisi dengan tanggal hari ini atau sesudahnya sebelum publish.',
    'headcount_required' => 'Jumlah kebutuhan belum tersimpan dan tidak ditemukan pada request FPTK yang tertaut. Lowongan tetap tidak dipublikasikan; lengkapi jumlah kebutuhan terlebih dahulu.',
    'headcount_save_first' => 'Jumlah kebutuhan dari request FPTK ditemukan. Simpan lowongan melalui formulir edit terlebih dahulu agar jumlah tersimpan dan tersinkron.',
    'request_required' => 'Lowongan hanya dapat diproses dari pengajuan FPTK akun User Department yang telah disetujui.',
    'deadline_required' => 'Isi deadline lamaran yang valid (hari ini atau sesudahnya) sebelum memublikasikan lowongan.',
    'request_mismatch' => 'Departemen dan jumlah kebutuhan lowongan harus sama dengan FPTK yang dipilih.',
    'publish_failed' => 'Lowongan dan FPTK sudah tersimpan, tetapi publikasi gagal. Periksa lowongan lalu coba publish kembali.',
    'department_unavailable' => 'Daftar departemen Oracle tidak tersedia. Lowongan belum disimpan.',
    'save_failed' => 'Lowongan belum dapat disimpan. Silakan coba kembali.',
    'headcount_sync_failed' => 'Lowongan tersimpan di WordPress, tetapi jumlah kebutuhan gagal disinkronkan ke Oracle. Periksa data dan coba kembali.',
    'close_warning' => 'Jumlah kebutuhan dan status penutupan tersimpan di Oracle, tetapi penutupan lowongan WordPress perlu diperiksa.',
    'already_filled' => 'Lowongan sudah memenuhi jumlah kebutuhan dan tidak dapat dipublikasikan kembali.',
];
$edit_id = absint( $_GET['edit_vacancy'] ?? 0 );
$editing_vacancy = $edit_id ? get_post( $edit_id ) : null;
if ( ! $editing_vacancy || 'daw_vacancy' !== $editing_vacancy->post_type ) {
    $editing_vacancy = null;
    $edit_id = 0;
}
$is_edit_view = in_array( $view, [ 'edit', 'create' ], true ) && $editing_vacancy;
$database = new Recruitment_Database();
$departments = $database->get_departments();
$department_lookup_error = $database->has_error();
$editing_request = $edit_id ? recruitment_get_approved_vacancy_request( $edit_id ) : null;
$editing_request_fields = is_array( $editing_request['fields'] ?? null ) ? $editing_request['fields'] : [];
$editing_dealer = $edit_id ? (string) get_post_meta( $edit_id, '_daw_dealer', true ) : '';
$editing_location = $edit_id ? (string) get_post_meta( $edit_id, '_daw_location', true ) : '';
if ( '' === trim( $editing_dealer ) ) {
    $editing_dealer = (string) ( $editing_request_fields['dealer'] ?? '' );
}
if ( '' === trim( $editing_location ) ) {
    $editing_location = (string) ( $editing_request_fields['location'] ?? '' );
}
$editing_deadline = $edit_id
    ? recruitment_get_vacancy_deadline_seed( $editing_request_fields, (string) get_post_meta( $edit_id, '_daw_deadline', true ) )
    : '';
$editing_has_approved_request = is_array( $editing_request )
    && is_int( $editing_request['headcount'] )
    && 1 <= $editing_request['headcount'];
$editing_department_id = $editing_has_approved_request
    ? absint( $editing_request['fields']['department_id'] ?? get_user_meta( $editing_request['owner_id'], 'daw_department_id', true ) )
    : 0;
$selected_department_id = $editing_department_id
    ? (string) $editing_department_id
    : ( $edit_id ? (string) get_post_meta( $edit_id, '_daw_department_id', true ) : '' );
$accepted_applications = $database->get_accepted_applications_by_vacancy();
$vacancy_posts = get_posts(
    [
        'post_type' => 'daw_vacancy',
        'post_status' => [ 'publish', 'draft', 'private' ],
        'numberposts' => -1,
        'orderby' => 'date',
        'order' => 'DESC',
    ]
);
$vacancies = [];
foreach ( $vacancy_posts as $vacancy_post ) {
    $status = recruitment_get_vacancy_effective_status( (int) $vacancy_post->ID );
    $deadline = (string) get_post_meta( $vacancy_post->ID, '_daw_deadline', true );
    $deadline_timestamp = ! empty( $deadline ) ? strtotime( $deadline ) : 0;
    $stored_headcount = filter_var( get_post_meta( $vacancy_post->ID, '_daw_headcount', true ), FILTER_VALIDATE_INT );
    $requested_headcount = recruitment_get_vacancy_requested_headcount( (int) $vacancy_post->ID );
    $has_approved_request = recruitment_has_approved_vacancy_request( (int) $vacancy_post->ID );
    $display_headcount = is_int( $stored_headcount ) && 1 <= $stored_headcount
        ? ( is_int( $requested_headcount ) && $requested_headcount !== $stored_headcount ? 'Tidak sesuai FPTK' : (string) $stored_headcount )
        : (string) ( $requested_headcount ?? '' );

    // Sinkronisasi status lowongan terpenuhi dan kalkulasi KPI pemenuhan
    $post_id = (int) $vacancy_post->ID;
    $oracle_vid = 1000000000000 + $post_id;
    $raw_title = (string) $vacancy_post->post_title;
    $matched_accepted = [];
    foreach ( $accepted_applications as $app ) {
        $a_vid = (int) ( $app['vacancy_id'] ?? 0 );
        $a_title = trim( (string) ( $app['title'] ?? '' ) );
        if ( $a_vid === $post_id || $a_vid === $oracle_vid || ( '' !== $a_title && 0 === strcasecmp( $a_title, $raw_title ) ) ) {
            $matched_accepted[] = $app;
        }
    }

    $target_headcount = is_int( $stored_headcount ) && $stored_headcount >= 1 ? $stored_headcount : ( is_int( $requested_headcount ) && $requested_headcount >= 1 ? $requested_headcount : 1 );
    $is_meta_filled = '1' === (string) get_post_meta( $post_id, '_daw_vacancy_filled', true );
    $is_filled = $is_meta_filled || ( count( $matched_accepted ) >= $target_headcount && count( $matched_accepted ) > 0 );

    $kpi_days = null;
    $kpi_overdue = 0;
    $kpi_text = '—';
    $kpi_detail = '';

    if ( $is_filled && 'archived' !== $status ) {
        $status = 'filled';
        $decision_dates = [];
        foreach ( $matched_accepted as $ma ) {
            $d_date = ! empty( $ma['decision_date'] )
                ? $ma['decision_date']
                : ( ! empty( $ma['hr_decision_date'] )
                    ? $ma['hr_decision_date']
                    : substr( (string) ( $ma['updated_at'] ?? '' ), 0, 10 ) );
            if ( empty( $d_date ) ) {
                $d_date = substr( (string) ( $ma['application_created_at'] ?? '' ), 0, 10 );
            }
            $decision_dates[] = $d_date;
        }
        sort( $decision_dates );
        $fulfilled_index = min( count( $decision_dates ) - 1, max( 0, $target_headcount - 1 ) );
        $fulfilled_date = $decision_dates[ $fulfilled_index ] ?? substr( (string) $vacancy_post->post_date, 0, 10 );

        $start_ts = strtotime( substr( (string) $vacancy_post->post_date, 0, 10 ) );
        $done_ts  = strtotime( $fulfilled_date );
        $kpi_days = max( 0, (int) round( ( $done_ts - $start_ts ) / 86400 ) );

        if ( $deadline_timestamp && $done_ts > $deadline_timestamp ) {
            $kpi_overdue = (int) round( ( $done_ts - $deadline_timestamp ) / 86400 );
            $kpi_text = sprintf( '%d hari', $kpi_days );
            $kpi_detail = sprintf( 'Melebihi deadline: %d hari terlewat', $kpi_overdue );
        } else {
            $kpi_text = sprintf( '%d hari', $kpi_days );
            $kpi_detail = 'Tepat waktu';
        }
    }

    $vacancies[] = [
        'id' => (int) $vacancy_post->ID,
        'title' => trim( (string) preg_replace( '/^Private:\s*/i', '', get_the_title( $vacancy_post ) ) ),
        'dealer' => (string) get_post_meta( $vacancy_post->ID, '_daw_dealer', true ),
        'region' => (string) get_post_meta( $vacancy_post->ID, '_daw_region', true ),
        'department' => (string) get_post_meta( $vacancy_post->ID, '_daw_department', true ),
        'type' => (string) get_post_meta( $vacancy_post->ID, '_daw_type', true ),
        'headcount' => $display_headcount,
        'has_approved_request' => $has_approved_request,
        'has_valid_deadline' => recruitment_is_valid_vacancy_deadline( $deadline ),
        'deadline' => $deadline_timestamp ? wp_date( 'j M Y', $deadline_timestamp ) : '—',
        'posted' => get_the_date( 'j M Y', $vacancy_post ),
        'status' => $status,
        'kpi_days' => $kpi_days,
        'kpi_overdue' => $kpi_overdue,
        'kpi_text' => $kpi_text,
        'kpi_detail' => $kpi_detail,
    ];
}
$status_labels = [ 'published' => 'Published', 'draft' => 'Draft', 'filled' => 'Terpenuhi', 'closed' => 'Closed', 'archived' => 'Archived' ];
$active_vacancies = array_filter( $vacancies, static fn( array $vacancy ): bool => 'archived' !== $vacancy['status'] );
$editing_headcount = $editing_has_approved_request
    ? $editing_request['headcount']
    : ( $edit_id ? get_post_meta( $edit_id, '_daw_headcount', true ) : '' );
$editing_has_unapproved_request_code = $edit_id
    && ! $editing_has_approved_request
    && '' !== (string) get_post_meta( $edit_id, '_daw_fptk_code', true );
?>
<div class="daw-vacancies">
    <aside class="daw-vacancies__sidebar">
        <a class="daw-vacancies__brand" href="<?= esc_url( recruitment_get_admin_url( 'vacancies' ) ) ?>"><span>DAW</span><strong>Admin</strong></a>
        <nav aria-label="Navigasi admin">
            <span class="daw-vacancies__nav-item">Dashboard</span>
            <span class="daw-vacancies__nav-heading">Recruitment</span>
            <span class="daw-vacancies__nav-item">Semua Kandidat Aktif</span>
            <span class="daw-vacancies__nav-item">Seleksi Administrasi</span>
            <span class="daw-vacancies__nav-item">Psikotes</span>
            <span class="daw-vacancies__nav-item">Wawancara HR</span>
            <span class="daw-vacancies__nav-item">Wawancara User</span>
            <span class="daw-vacancies__nav-item">Final Decision</span>
            <span class="daw-vacancies__nav-item">Database Pelamar</span>
            <details class="daw-vacancies__nav-group" open>
                <summary class="daw-vacancies__nav-parent">Lowongan</summary>
                <div class="daw-vacancies__nav-children">
                    <a class="daw-vacancies__nav-item daw-vacancies__nav-subitem <?= ! $is_edit_view ? 'is-active' : '' ?>" href="<?= esc_url( $list_url ) ?>" <?= ! $is_edit_view ? 'aria-current="page"' : '' ?>>Semua Lowongan</a>
                    <a class="daw-vacancies__nav-item daw-vacancies__nav-subitem" href="<?= esc_url( recruitment_get_admin_url( 'applications' ) ) ?>">Pengajuan Lowongan</a>
                </div>
            </details>
            <span class="daw-vacancies__nav-item">Psikotes</span>
            <span class="daw-vacancies__nav-item">Jadwal Wawancara</span>
            <span class="daw-vacancies__nav-item">Email Recruitment</span>
            <span class="daw-vacancies__nav-item">Akun User Dept</span>
        </nav>
        <span class="daw-vacancies__collapse">‹‹ Ciutkan</span>
    </aside>

    <div class="daw-vacancies__workspace">
        <?php
        $daw_admin_topbar_label = $is_edit_view ? 'Edit Lowongan' : 'Semua Lowongan';
        require recruitment_get_plugin_path( 'admin/components/header.php' );
        ?>

        <main class="daw-vacancies__main <?= $is_edit_view ? 'daw-vacancies__main--edit' : '' ?>">
            <?php if ( $is_edit_view ) : ?>
                <a class="daw-vacancies__back" href="<?= esc_url( $list_url ) ?>">&#8592; Semua Lowongan</a>
                <?php if ( isset( $notice_messages[ $notice ] ) ) : ?><p class="daw-vacancies__feedback daw-vacancies__feedback--error" role="alert"><?= esc_html( $notice_messages[ $notice ] ) ?></p><?php endif; ?>
                <?php if ( $department_lookup_error ) : ?><p class="daw-vacancies__feedback daw-vacancies__feedback--error" role="alert"><?= esc_html( $notice_messages['department_unavailable'] ) ?></p><?php endif; ?>
                <?php if ( $editing_has_approved_request ) : ?><p class="daw-vacancies__feedback" role="status">FPTK <?= esc_html( $editing_request['request_code'] ) ?> telah disetujui. Departemen dan jumlah kebutuhan mengikuti data pengajuan.</p><?php elseif ( $editing_has_unapproved_request_code ) : ?><p class="daw-vacancies__feedback daw-vacancies__feedback--error" role="alert">FPTK pada lowongan ini tidak lagi terverifikasi. Lowongan tidak dapat diedit atau dipublikasikan.</p><?php else : ?><p class="daw-vacancies__feedback daw-vacancies__feedback--error" role="alert">Lowongan ini belum memiliki FPTK yang disetujui. Buat akun User Department untuk HR HRGA, ajukan FPTK, lalu setujui melalui Pengajuan Lowongan.</p><?php endif; ?>
                <form class="daw-vacancies__edit-form" method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                    <input type="hidden" name="action" value="daw_save_vacancy">
                    <input type="hidden" name="vacancy_id" value="<?= esc_attr( (string) $edit_id ) ?>">
                    <?php wp_nonce_field( 'daw_save_vacancy' ); ?>
                    <label>Nama Posisi <span>*</span><input name="title" value="<?= esc_attr( $editing_vacancy ? $editing_vacancy->post_title : '' ) ?>" maxlength="255" required></label>
                    <label>Deskripsi Pekerjaan<textarea name="description" placeholder="Deskripsi singkat tentang posisi dan tanggung jawab utama..."><?= esc_textarea( $editing_vacancy ? $editing_vacancy->post_content : '' ) ?></textarea></label>
                    <label>Tanggung Jawab<textarea name="responsibilities" placeholder="Tanggung jawab utama"><?= esc_textarea( $edit_id ? get_post_meta( $edit_id, '_daw_responsibilities', true ) : '' ) ?></textarea></label>
                    <label>Persyaratan<textarea name="requirements" placeholder="Pendidikan, pengalaman, atau persyaratan lain"><?= esc_textarea( $edit_id ? get_post_meta( $edit_id, '_daw_requirements', true ) : '' ) ?></textarea></label>
                    <div class="daw-vacancies__form-row"><label>Jenis Pekerjaan<select name="type"><?php foreach ( [ 'Full-time', 'Part-time', 'Kontrak', 'Magang' ] as $type ) : ?><option value="<?= esc_attr( $type ) ?>" <?= selected( $edit_id ? get_post_meta( $edit_id, '_daw_type', true ) : 'Full-time', $type, false ) ?>><?= esc_html( $type ) ?></option><?php endforeach; ?></select></label><label>Wilayah<select name="region"><?php foreach ( [ 'Sulawesi Utara', 'Gorontalo', 'Maluku Utara' ] as $region ) : ?><option value="<?= esc_attr( $region ) ?>" <?= selected( $edit_id ? get_post_meta( $edit_id, '_daw_region', true ) : 'Sulawesi Utara', $region, false ) ?>><?= esc_html( $region ) ?></option><?php endforeach; ?></select></label></div>
                    <label>Departemen <span>*</span><select disabled><option value="">Pilih departemen</option><?php foreach ( $departments as $department ) : $department_id = (string) $department['id']; ?><option value="<?= esc_attr( $department_id ) ?>" <?= selected( $selected_department_id, $department_id, false ) ?>><?= esc_html( $department['name'] ) ?></option><?php endforeach; ?></select><input type="hidden" name="department_id" value="<?= esc_attr( $selected_department_id ) ?>"></label>
                    <div class="daw-vacancies__form-row"><label>Dealer <span>*</span><input name="dealer" value="<?= esc_attr( $editing_dealer ) ?>" placeholder="Nama Dealer / AHASS" maxlength="255" required></label><label>Lokasi<input name="location" value="<?= esc_attr( $editing_location ) ?>" placeholder="Kota/Kabupaten" maxlength="255"></label></div>
                    <div class="daw-vacancies__form-row"><label>Jumlah Kebutuhan<input type="number" min="1" step="1" value="<?= esc_attr( $editing_headcount ) ?>" readonly aria-readonly="true"></label><label>Deadline Lamaran <span>*</span><input name="deadline" type="date" value="<?= esc_attr( $editing_deadline ) ?>" min="<?= esc_attr( current_time( 'Y-m-d' ) ) ?>" required></label></div>
                    <div class="daw-vacancies__form-actions"><a href="<?= esc_url( $list_url ) ?>">Batal</a><button type="submit" name="status" value="draft" formnovalidate <?= $editing_has_approved_request && ! $department_lookup_error ? '' : 'disabled' ?>>Simpan Draft</button><button type="submit" name="status" value="published" <?= $editing_has_approved_request && ! $department_lookup_error ? '' : 'disabled' ?>>Publish Lowongan</button></div>
                </form>
            <?php else : ?>
                <?php
                $vacancy_popups = [];
                $published_count = count( array_filter( $vacancies, static fn( $item ) => 'published' === $item['status'] ) );
                $closed_count    = count( array_filter( $vacancies, static fn( $item ) => 'closed' === $item['status'] ) );
                $archived_count  = count( array_filter( $vacancies, static fn( $item ) => 'archived' === $item['status'] ) );
                if ( isset( $notice_messages[ $notice ] ) ) {
                    $is_err_notice = ! in_array( $notice, [ 'saved', 'status_updated', 'draft_deleted' ], true );
                    $vacancy_popups[] = [
                        'type'    => $is_err_notice ? 'error' : 'success',
                        'title'   => $is_err_notice ? 'Perhatian Lowongan' : 'Lowongan Diperbarui',
                        'message' => $notice_messages[ $notice ],
                    ];
                }
                if ( ! empty( $vacancy_popups ) ) {
                    echo recruitment_render_notice_popup( $vacancy_popups );
                }
                ?>
                <nav class="daw-vacancies__tabs" aria-label="Filter status lowongan" data-vacancy-tabs>
                    <?php foreach ( [ 'all' => 'Semua Aktif', 'draft' => 'Draft', 'published' => 'Published', 'filled' => 'Terpenuhi', 'closed' => 'Closed', 'archived' => 'Archived' ] as $key => $label ) : ?>
                        <button type="button" class="<?= 'all' === $key ? 'is-active' : '' ?>" data-vacancy-tab="<?= esc_attr( $key ) ?>" aria-pressed="<?= 'all' === $key ? 'true' : 'false' ?>"><?= esc_html( $label ) ?><span><?= esc_html( (string) ( 'all' === $key ? count( $active_vacancies ) : count( array_filter( $vacancies, static fn( $item ) => $item['status'] === $key ) ) ) ) ?></span></button>
                    <?php endforeach; ?>
                </nav>
                <p class="daw-vacancies__feedback" role="status" aria-live="polite" data-vacancy-feedback hidden></p>
                <div class="daw-vacancies__table-wrap"><table class="daw-vacancies__table"><caption class="screen-reader-text">Daftar lowongan</caption>
                    <thead><tr><th scope="col">Posisi</th><th scope="col">Lokasi</th><th scope="col">Departemen</th><th scope="col">Jenis</th><th scope="col">Kebutuhan</th><th scope="col">Deadline</th><th scope="col">Status &amp; KPI</th><th scope="col">Aksi</th></tr></thead>
                    <tbody data-vacancy-list><tr data-vacancy-empty <?= $active_vacancies ? 'hidden' : '' ?>><td colspan="8">Tidak ada lowongan pada kategori ini.</td></tr><?php foreach ( $vacancies as $vacancy ) : ?>
                        <tr data-vacancy-row data-vacancy-id="<?= esc_attr( (string) $vacancy['id'] ) ?>" data-status="<?= esc_attr( $vacancy['status'] ) ?>" <?= 'archived' === $vacancy['status'] ? 'hidden' : '' ?>>
                            <td class="daw-vacancies__position"><strong data-field="title"><?= esc_html( $vacancy['title'] ) ?></strong><small>Dibuat <?= esc_html( $vacancy['posted'] ) ?></small></td>
                            <td class="daw-vacancies__location"><strong data-field="dealer"><?= esc_html( $vacancy['dealer'] ?: 'Belum diatur' ) ?></strong><small data-field="region"><?= esc_html( $vacancy['region'] ?: 'Wilayah belum diatur' ) ?></small></td>
                            <td data-field="department"><?= esc_html( $vacancy['department'] ?: 'Belum diatur' ) ?></td>
                            <td data-field="type"><?= esc_html( $vacancy['type'] ) ?></td>
                            <td data-field="headcount"><?= esc_html( $vacancy['headcount'] ?: 'Belum diatur' ) ?></td>
                            <td data-field="deadline"><?= esc_html( $vacancy['deadline'] ) ?></td>
                            <td class="daw-vacancies__status-cell">
                                <span class="daw-vacancies__badge daw-vacancies__badge--<?= esc_attr( $vacancy['status'] ) ?>" data-vacancy-status><?= esc_html( $status_labels[ $vacancy['status'] ] ) ?></span>
                                <?php if ( 'filled' === $vacancy['status'] ) : ?>
                                    <span class="daw-vacancies__kpi" data-field="kpi"><strong class="daw-vacancies__kpi-value"><?= esc_html( $vacancy['kpi_text'] ) ?></strong><small class="daw-vacancies__kpi-note <?= $vacancy['kpi_overdue'] > 0 ? 'daw-vacancies__kpi-note--overdue' : 'daw-vacancies__kpi-note--ontime' ?>"><?= esc_html( $vacancy['kpi_detail'] ) ?></small></span>
                                <?php else : ?>
                                    <span class="daw-vacancies__kpi" data-field="kpi"><span class="daw-vacancies__kpi-empty">—</span></span>
                                <?php endif; ?>
                            </td>
                            <td><div class="daw-vacancies__actions">
                                <?php if ( $vacancy['has_approved_request'] ) : ?>
                                    <a class="daw-vacancies__icon-action" href="<?= esc_url( add_query_arg( [ 'view' => 'edit', 'edit_vacancy' => $vacancy['id'] ], $list_url ) ) ?>" aria-label="Edit lowongan" title="Edit lowongan"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>
                                <?php else : ?>
                                    <span class="daw-vacancies__icon-action daw-vacancies__icon-action--disabled" aria-label="FPTK disetujui diperlukan sebelum mengedit" title="FPTK disetujui diperlukan sebelum mengedit" aria-disabled="true"><span class="dashicons dashicons-edit" aria-hidden="true"></span></span>
                                <?php endif; ?>
                                <?php if ( 'archived' !== $vacancy['status'] ) : ?>
                                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                                        <input type="hidden" name="action" value="daw_set_vacancy_status"><input type="hidden" name="vacancy_id" value="<?= esc_attr( (string) $vacancy['id'] ) ?>">
                                        <?php wp_nonce_field( 'daw_set_vacancy_status_' . $vacancy['id'] ); ?>
                                        <?php if ( 'published' === $vacancy['status'] ) : ?><button class="daw-vacancies__icon-action" type="submit" name="status" value="closed" aria-label="Tutup lowongan" title="Tutup lowongan"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button><?php elseif ( 'draft' === $vacancy['status'] || 'closed' === $vacancy['status'] ) : ?><button class="daw-vacancies__icon-action daw-vacancies__icon-action--publish" type="submit" name="status" value="published" aria-label="Publish lowongan" title="<?= ! $vacancy['has_approved_request'] ? 'FPTK disetujui wajib tertaut sebelum publish' : ( $vacancy['has_valid_deadline'] ? 'Publish lowongan' : 'Isi deadline lamaran sebelum publish' ) ?>" <?= $vacancy['has_approved_request'] && $vacancy['has_valid_deadline'] ? '' : 'disabled' ?>><span class="dashicons dashicons-megaphone" aria-hidden="true"></span></button><?php endif; ?>
                                        <button class="daw-vacancies__icon-action" type="submit" name="status" value="archived" aria-label="Arsipkan lowongan" title="Arsipkan lowongan"><span class="dashicons dashicons-archive" aria-hidden="true"></span></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ( 'draft' === $vacancy['status'] ) : ?>
                                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" onsubmit="return confirm('Pindahkan draft ini ke Trash? Draft dapat dipulihkan.');">
                                        <input type="hidden" name="action" value="daw_delete_vacancy">
                                        <input type="hidden" name="vacancy_id" value="<?= esc_attr( (string) $vacancy['id'] ) ?>">
                                        <?php wp_nonce_field( 'daw_delete_vacancy_' . $vacancy['id'] ); ?>
                                        <button class="daw-vacancies__icon-action daw-vacancies__icon-action--danger" type="submit" aria-label="Hapus draft lowongan" title="Hapus draft"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                                    </form>
                                <?php endif; ?>
                            </div></td>
                        </tr><?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </main>
    </div>

</div>
<?php if ( defined( 'RECRUITMENT_SANDBOX' ) ) : ?>
    <?php require recruitment_get_plugin_path( 'public/components/screen-explorer.php' ); ?>
<?php endif; ?>
