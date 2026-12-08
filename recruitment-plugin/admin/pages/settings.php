<?php
/**
 * Admin Screen: Email Recruitment
 * Matches original UI layout with Recipient List, Compose Email, and Template Email.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$database = new Recruitment_Database();

// Retrieve applications from database to populate recipient list
$db_applications = $database->get_applications();
$candidates = [];

if ( ! empty( $db_applications ) ) {
    foreach ( $db_applications as $app ) {
        $email = sanitize_email( (string) ( $app['applicant_email'] ?? '' ) );
        if ( ! is_email( $email ) ) {
            continue;
        }

        $stage = (string) ( $app['stage'] ?? 'Administrasi' );
        $stage_labels = [
            'administration'     => 'Administrasi',
            'psychological_test' => 'Psikotes',
            'hr_interview'       => 'Wawancara HR',
            'user_interview'     => 'Wawancara User',
            'final_decision'     => 'Final',
        ];
        $stage_clean = $stage_labels[ $stage ] ?? ( '' !== $stage ? ucfirst( str_replace( '_', ' ', $stage ) ) : 'Administrasi' );

        $status = strtoupper( trim( (string) ( $app['status'] ?? 'DALAM PROSES' ) ) );
        $status_label = 'Berlangsung';
        $status_type  = 'ongoing'; // ongoing, success, danger, warning

        if ( in_array( $status, [ 'LOLOS', 'DITERIMA', 'PASSED', 'ACCEPTED' ], true ) ) {
            $status_label = 'Lolos';
            $status_type  = 'success';
        } elseif ( in_array( $status, [ 'TIDAK LOLOS', 'DITOLAK', 'FAILED', 'REJECTED' ], true ) ) {
            $status_label = 'Tidak Lolos';
            $status_type  = 'danger';
        } elseif ( in_array( $status, [ 'MENUNGGU', 'PENDING', 'WAITING' ], true ) ) {
            $status_label = 'Menunggu';
            $status_type  = 'warning';
        } else {
            $status_label = 'Berlangsung';
            $status_type  = 'ongoing';
        }

        $candidates[] = [
            'id'       => (int) ( $app['id'] ?? 0 ),
            'name'     => (string) ( $app['applicant_name'] ?? 'Pelamar' ),
            'position' => (string) ( $app['title'] ?? 'Posisi Rekrutmen' ),
            'dealer'   => (string) ( $app['branch_name'] ?? ( $app['location'] ?? 'DAW Manado' ) ),
            'email'    => $email,
            'stage'    => $stage_clean,
            'status'   => $status_label,
            'status_type' => $status_type,
        ];
    }
}

// Fallback sample candidates matching UI if database is fresh
if ( count( $candidates ) < 4 ) {
    $candidates = [
        [ 'id' => 101, 'name' => 'Gilang Permana', 'position' => 'Mekanik Senior', 'dealer' => 'DAW Bitung', 'email' => 'gilang@email.com', 'stage' => 'Wawancara HR', 'status' => 'Berlangsung', 'status_type' => 'ongoing' ],
        [ 'id' => 102, 'name' => 'Hana Wijaya', 'position' => 'Customer Service', 'dealer' => 'DAW Maumbi', 'email' => 'hana@email.com', 'stage' => 'Administrasi', 'status' => 'Tidak Lolos', 'status_type' => 'danger' ],
        [ 'id' => 103, 'name' => 'Ivan Kurniawan', 'position' => 'Finance Staff', 'dealer' => 'DAW Bitung', 'email' => 'ivan@email.com', 'stage' => 'Wawancara User', 'status' => 'Menunggu', 'status_type' => 'warning' ],
        [ 'id' => 104, 'name' => 'Julia Ramadhani', 'position' => 'Sales Executive', 'dealer' => 'DAW Maumbi', 'email' => 'julia@email.com', 'stage' => 'Final', 'status' => 'Lolos', 'status_type' => 'success' ],
        [ 'id' => 105, 'name' => 'Kevin Alexander', 'position' => 'Marketing Officer', 'dealer' => 'DAW Manado', 'email' => 'kevin@email.com', 'stage' => 'Psikotes', 'status' => 'Berlangsung', 'status_type' => 'ongoing' ],
        [ 'id' => 106, 'name' => 'Maria Natalia', 'position' => 'Staff Administrasi', 'dealer' => 'DAW Kotamobagu', 'email' => 'maria@email.com', 'stage' => 'Administrasi', 'status' => 'Lolos', 'status_type' => 'success' ],
        [ 'id' => 107, 'name' => 'Rafi Kurniawan', 'position' => 'Sales Consultant', 'dealer' => 'DAW Airmadidi', 'email' => 'rafi@email.com', 'stage' => 'Wawancara HR', 'status' => 'Berlangsung', 'status_type' => 'ongoing' ],
        [ 'id' => 108, 'name' => 'Sari Dewi Lestari', 'position' => 'Accounting Staff', 'dealer' => 'DAW Manado', 'email' => 'sari@email.com', 'stage' => 'Final', 'status' => 'Lolos', 'status_type' => 'success' ],
        [ 'id' => 109, 'name' => 'Budi Santoso', 'position' => 'Service Advisor', 'dealer' => 'DAW Bitung', 'email' => 'budi@email.com', 'stage' => 'Psikotes', 'status' => 'Menunggu', 'status_type' => 'warning' ],
        [ 'id' => 110, 'name' => 'Anisa Putri Rahma', 'position' => 'Staff HRD', 'dealer' => 'DAW Maumbi', 'email' => 'anisa@email.com', 'stage' => 'Wawancara User', 'status' => 'Berlangsung', 'status_type' => 'ongoing' ],
    ];
}

// Pre-extract unique filter options
$filter_stages    = array_unique( array_column( $candidates, 'stage' ) );
$filter_statuses  = array_unique( array_column( $candidates, 'status' ) );
$filter_positions = array_unique( array_column( $candidates, 'position' ) );
$filter_dealers   = array_unique( array_column( $candidates, 'dealer' ) );

// Display the same effective configuration used by wp_mail().
$email_settings   = ( new Recruitment_Plugin() )->get_email_settings();
$is_enabled       = $email_settings['is_enabled'];
$smtp_host        = $email_settings['smtp_host'];
$smtp_port        = $email_settings['smtp_port'];
$smtp_encryption  = $email_settings['smtp_encryption'];
$smtp_auth        = $email_settings['smtp_auth'];
$smtp_user        = $email_settings['smtp_user'];
$smtp_pass        = $email_settings['smtp_pass'];
$from_email       = $email_settings['from_email'];
$from_name        = $email_settings['from_name'];
$smtp_constants_defined = defined( 'DAW_SMTP_HOST' )
    || defined( 'DAW_SMTP_PORT' )
    || defined( 'DAW_SMTP_ENCRYPTION' )
    || defined( 'DAW_SMTP_USER' )
    || defined( 'DAW_SMTP_PASS' )
    || defined( 'DAW_SMTP_FROM_EMAIL' )
    || defined( 'DAW_SMTP_FROM_NAME' );
$smtp_error       = ( new Recruitment_Plugin() )->get_email_configuration_error();
$reset_diagnostic = get_transient( 'daw_hr_reset_email_diagnostic' );

$send_result = sanitize_key( $_GET['send_result'] ?? '' );
$sent_count  = absint( $_GET['sent_count'] ?? 0 );
$smtp_updated = '1' === (string) ( $_GET['updated'] ?? '' );
$smtp_save_result = sanitize_key( $_GET['save_result'] ?? '' );
$test_result = sanitize_key( $_GET['test_result'] ?? '' );
$smtp_test_error = 'failed' === $test_result
    ? sanitize_text_field( (string) get_transient( 'daw_last_mail_error' ) )
    : '';
$applicant_email_result = sanitize_key( $_GET['applicant_email_result'] ?? '' );
$tpl_result  = sanitize_key( $_GET['tpl_result'] ?? '' );
$email_templates = recruitment_get_email_templates();
$reset_diagnostic_messages = [
    'mailer_accepted' => 'Mailer menerima pesan untuk diteruskan. Ini bukan jaminan email sudah masuk ke inbox; periksa Spam/Junk dan log provider email.',
    'mail_failed' => 'Mailer menolak pesan reset. Lihat detail uji email di bawah dan periksa log SMTP/PHP.',
    'smtp_configuration' => 'Pengiriman reset dilewati karena konfigurasi SMTP aktif belum lengkap. Perbaiki pengaturan SMTP lalu ajukan reset baru.',
    'account_not_found' => 'Alamat yang dikirim tidak cocok dengan tepat satu akun Admin HR aktif di Oracle.',
    'account_lookup_failed' => 'Pencarian akun Admin HR gagal karena layanan database tidak tersedia. Periksa log koneksi Oracle.',
    'rate_limited' => 'Batas permintaan reset tercapai. Tunggu 15 menit sebelum mencoba kembali.',
    'invalid_email' => 'Permintaan reset berisi format email yang tidak valid.',
];
?>
<div class="wrap recruitment-admin daw-email-recruitment-page" style="max-width:1200px;margin:20px auto 40px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,Cantarell,sans-serif;">

    <!-- Top Breadcrumb & Actions -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
        <div>
            <p style="margin:0;font-size:13px;color:#6b7280;">DAW Admin &nbsp;/&nbsp; <span style="color:#111827;font-weight:600;">Email Recruitment</span></p>
        </div>
        <div>
            <button type="button" onclick="document.getElementById('daw-smtp-modal').showModal()" style="display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid #d1d5db;border-radius:6px;padding:6px 12px;font-size:12px;font-weight:600;color:#374151;cursor:pointer;box-shadow:0 1px 2px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-admin-generic" style="font-size:14px;line-height:1;margin-top:1px;"></span>
                <span>Pengaturan SMTP</span>
            </button>
        </div>
    </div>

    <!-- Template CRUD Feedback -->
    <?php if ( 'saved' === $tpl_result ) : ?>
        <div class="notice notice-success is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#065f46;"><strong>Berhasil:</strong> Template email berhasil disimpan dan siap digunakan.</p>
        </div>
    <?php elseif ( 'deleted' === $tpl_result ) : ?>
        <div class="notice notice-success is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#065f46;"><strong>Berhasil:</strong> Template email berhasil dihapus.</p>
        </div>
    <?php elseif ( 'empty_fields' === $tpl_result ) : ?>
        <div class="notice notice-warning is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#92400e;"><strong>Peringatan:</strong> Judul, subjek, dan isi pesan template tidak boleh kosong.</p>
        </div>
    <?php elseif ( 'error' === $tpl_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;"><strong>Gagal:</strong> Terjadi kesalahan saat memproses template email.</p>
        </div>
    <?php endif; ?>

    <!-- Feedback Notices -->
    <?php if ( 'success' === $send_result ) : ?>
        <div class="notice notice-success is-dismissible" style="border-radius:8px;margin-bottom:20px;border-left-color:#10b981;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#065f46;"><strong>Email berhasil dikirim!</strong> Pesan telah sukses dikirim ke <strong><?= esc_html( (string) $sent_count ) ?></strong> penerima.</p>
        </div>
    <?php elseif ( 'failed' === $send_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;border-left-color:#ef4444;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;"><strong>Gagal mengirim email.</strong> Periksa koneksi SMTP atau pastikan alamat email tujuan valid.</p>
        </div>
    <?php elseif ( 'no_recipients' === $send_result ) : ?>
        <div class="notice notice-warning is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#92400e;"><strong>Peringatan:</strong> Harap pilih setidaknya satu penerima dari daftar sebelum mengirim email.</p>
        </div>
    <?php elseif ( 'empty_fields' === $send_result ) : ?>
        <div class="notice notice-warning is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#92400e;"><strong>Peringatan:</strong> Subjek dan isi pesan email tidak boleh kosong.</p>
        </div>
    <?php endif; ?>

    <?php if ( $smtp_updated ) : ?>
        <div class="notice notice-success is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#065f46;">Pengaturan SMTP berhasil diperbarui.</p>
        </div>
    <?php elseif ( 'failed' === $smtp_save_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;">Pengaturan SMTP gagal disimpan. Periksa koneksi database WordPress, lalu coba lagi.</p>
        </div>
    <?php elseif ( 'invalid_host' === $smtp_save_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;">SMTP Host harus berupa alamat server, bukan alamat email. Untuk Gmail gunakan <code>smtp.gmail.com</code>; alamat email akun diisi pada Username.</p>
        </div>
    <?php endif; ?>

    <?php if ( 'success' === $test_result ) : ?>
        <div class="notice notice-success is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#065f46;"><strong>Mailer menerima email uji.</strong> Ini mengonfirmasi pesan diteruskan ke mailer, bukan bukti email sudah masuk ke inbox.</p>
        </div>
    <?php elseif ( 'failed' === $test_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;"><strong>Uji coba email gagal.</strong> Mailer menolak pesan. Periksa host, port, enkripsi, akun SMTP, lalu periksa log server.<?= '' !== $smtp_test_error ? ' Detail mailer: ' . esc_html( substr( $smtp_test_error, 0, 500 ) ) : '' ?></p>
        </div>
    <?php elseif ( 'configuration' === $test_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;"><strong>Konfigurasi SMTP belum lengkap.</strong> <?= esc_html( $smtp_error ) ?></p>
        </div>
    <?php elseif ( 'invalid_email' === $test_result ) : ?>
        <div class="notice notice-error is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#991b1b;">Masukkan alamat email penerima uji yang valid.</p>
        </div>
    <?php endif; ?>

    <?php if ( '' !== $smtp_error ) : ?>
        <div class="notice notice-warning" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#92400e;"><strong>SMTP aktif tetapi belum siap:</strong> <?= esc_html( $smtp_error ) ?> Email reset tidak akan dikirim melalui konfigurasi ini.</p>
        </div>
    <?php elseif ( empty( $is_enabled ) ) : ?>
        <div class="notice notice-info" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#374151;"><strong>SMTP sedang nonaktif.</strong> Email menggunakan transport bawaan WordPress/server. Di lingkungan lokal, transport tersebut harus dikonfigurasi agar email dapat terkirim.</p>
        </div>
    <?php endif; ?>

    <?php if ( $smtp_constants_defined ) : ?>
        <div class="notice notice-info" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;color:#374151;"><strong>Konfigurasi server terdeteksi.</strong> Nilai SMTP dari konfigurasi server dapat mengesampingkan nilai yang tersimpan di WordPress. Form ini menampilkan konfigurasi efektif yang digunakan saat mengirim.</p>
        </div>
    <?php endif; ?>

    <?php
    $reset_diagnostic_status = is_array( $reset_diagnostic )
        ? sanitize_key( (string) ( $reset_diagnostic['status'] ?? '' ) )
        : '';
    if ( isset( $reset_diagnostic_messages[ $reset_diagnostic_status ] ) ) :
        ?>
        <div class="notice <?= 'mailer_accepted' === $reset_diagnostic_status ? 'notice-info' : 'notice-warning' ?>" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;font-size:14px;"><strong>Diagnostik reset terakhir (<?= esc_html( (string) ( $reset_diagnostic['timestamp'] ?? '' ) ) ?>):</strong> <?= esc_html( $reset_diagnostic_messages[ $reset_diagnostic_status ] ) ?></p>
        </div>
    <?php endif; ?>

    <?php if ( '' !== $applicant_email_result ) :
        $applicant_email_messages = [
            'success' => [ 'class' => 'success', 'text' => 'Email login dan profil pelamar berhasil diperbarui di Oracle.' ],
            'invalid_email_change' => [ 'class' => 'error', 'text' => 'Data tidak valid atau konfirmasi perubahan belum dicentang.' ],
            'applicant_not_found' => [ 'class' => 'error', 'text' => 'Akun dengan nama dan email lama tersebut tidak ditemukan. Periksa kembali datanya.' ],
            'applicant_ambiguous' => [ 'class' => 'error', 'text' => 'Ditemukan lebih dari satu akun yang cocok. Email tidak diubah; hubungi administrator database.' ],
            'email_exists' => [ 'class' => 'error', 'text' => 'Email baru sudah digunakan akun pelamar lain.' ],
            'service_unavailable' => [ 'class' => 'error', 'text' => 'Perubahan gagal disimpan ke Oracle. Tidak ada perubahan yang diterapkan; periksa koneksi atau log server.' ],
        ];
        $applicant_email_message = $applicant_email_messages[ $applicant_email_result ] ?? [ 'class' => 'error', 'text' => 'Perubahan email gagal diproses.' ];
        ?>
        <div class="notice notice-<?= esc_attr( $applicant_email_message['class'] ) ?> is-dismissible" style="border-radius:8px;margin-bottom:20px;padding:12px 16px;">
            <p style="margin:0;"><?= esc_html( $applicant_email_message['text'] ) ?></p>
        </div>
    <?php endif; ?>

    <!-- Applicant account email maintenance -->
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
        <h2 style="margin:0 0 8px;font-size:16px;font-weight:700;color:#111827;">Ubah Email Akun Pelamar</h2>
        <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#6b7280;">Perubahan hanya dilakukan jika nama dan email lama cocok dengan tepat satu akun Oracle. Email login dan email profil diperbarui dalam satu transaksi; riwayat lamaran tidak diubah.</p>
        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="max-width:760px;">
            <input type="hidden" name="action" value="daw_update_applicant_email">
            <?php wp_nonce_field( 'daw_update_applicant_email' ); ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px;">
                <div>
                    <label for="applicant-full-name" style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Nama akun pelamar</label>
                    <input id="applicant-full-name" type="text" name="applicant_full_name" value="AIKO HAPPY" maxlength="255" autocomplete="off" required style="width:100%;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
                <div>
                    <label for="applicant-old-email" style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Email lama</label>
                    <input id="applicant-old-email" type="email" name="applicant_old_email" value="bem@unklab.ac.id" maxlength="254" autocomplete="off" required style="width:100%;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
                <div>
                    <label for="applicant-new-email" style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Email baru</label>
                    <input id="applicant-new-email" type="email" name="applicant_new_email" value="uforumorganization@student.unklab.ac.id" maxlength="50" autocomplete="off" required style="width:100%;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
            </div>
            <label style="display:flex;align-items:flex-start;gap:8px;margin-bottom:16px;font-size:13px;line-height:1.5;color:#374151;">
                <input type="checkbox" name="confirm_applicant_email_change" value="1" required style="margin-top:2px;">
                <span>Saya sudah memastikan identitas pelamar dan memahami email baru akan digunakan untuk login akun tersebut.</span>
            </label>
            <button type="submit" style="background:#c8102e;color:#fff;border:none;border-radius:6px;padding:9px 16px;font-size:13px;font-weight:600;cursor:pointer;">Perbarui Email di Oracle</button>
        </form>
    </div>

    <!-- CARD 1: DAFTAR PENERIMA -->
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
            <h2 style="margin:0;font-size:16px;font-weight:700;color:#111827;">Daftar Penerima</h2>
            <button type="button" id="btn-toggle-recipient-list" style="background:none;border:none;color:#6b7280;font-size:13px;font-weight:500;cursor:pointer;padding:0;">Sembunyikan</button>
        </div>

        <!-- Filters Row -->
        <div style="display:grid;grid-template-columns:repeat(4, minmax(0, 1fr));gap:16px;margin-bottom:18px;">
            <div>
                <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:6px;">Tahap Seleksi</label>
                <select id="filter-stage" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;background:#fff;">
                    <option value="">Semua</option>
                    <?php foreach ( $filter_stages as $stg ) : ?>
                        <option value="<?= esc_attr( $stg ) ?>"><?= esc_html( $stg ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:6px;">Status</label>
                <select id="filter-status" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;background:#fff;">
                    <option value="">Semua</option>
                    <?php foreach ( $filter_statuses as $sts ) : ?>
                        <option value="<?= esc_attr( $sts ) ?>"><?= esc_html( $sts ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:6px;">Posisi</label>
                <select id="filter-position" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;background:#fff;">
                    <option value="">Semua</option>
                    <?php foreach ( $filter_positions as $pos ) : ?>
                        <option value="<?= esc_attr( $pos ) ?>"><?= esc_html( $pos ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:6px;">Dealer</label>
                <select id="filter-dealer" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;color:#111827;background:#fff;">
                    <option value="">Semua</option>
                    <?php foreach ( $filter_dealers as $dlr ) : ?>
                        <option value="<?= esc_attr( $dlr ) ?>"><?= esc_html( $dlr ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="recipient-table-container">
            <!-- Count and Select All -->
            <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 0 10px;border-bottom:1px solid #f3f4f6;">
                <span id="recipient-summary-text" style="font-size:13px;color:#6b7280;"><?= esc_html( (string) count( $candidates ) ) ?> kandidat ditampilkan</span>
                <button type="button" id="btn-select-all" style="background:none;border:none;color:#c8102e;font-size:13px;font-weight:600;cursor:pointer;padding:0;">Pilih Semua</button>
            </div>

            <!-- Recipient List Rows -->
            <div id="recipient-list-body" style="max-height:360px;overflow-y:auto;">
                <?php foreach ( $candidates as $candidate ) : ?>
                    <div class="candidate-row"
                         data-stage="<?= esc_attr( $candidate['stage'] ) ?>"
                         data-status="<?= esc_attr( $candidate['status'] ) ?>"
                         data-position="<?= esc_attr( $candidate['position'] ) ?>"
                         data-dealer="<?= esc_attr( $candidate['dealer'] ) ?>"
                         data-email="<?= esc_attr( $candidate['email'] ) ?>"
                         style="display:flex;align-items:center;justify-content:space-between;padding:14px 4px;border-bottom:1px solid #f9fafb;">
                        <div style="display:flex;align-items:flex-start;gap:12px;">
                            <input type="checkbox" class="candidate-checkbox" value="<?= esc_attr( $candidate['email'] ) ?>" style="margin-top:3px;cursor:pointer;border-radius:4px;border-color:#d1d5db;width:16px;height:16px;">
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;line-height:1.3;">
                                    <strong style="font-size:14px;color:#111827;"><?= esc_html( $candidate['name'] ) ?></strong>
                                    <span style="font-size:13px;color:#4b5563;"><?= esc_html( $candidate['position'] ) ?></span>
                                    <span style="font-size:13px;color:#6b7280;"><?= esc_html( $candidate['dealer'] ) ?></span>
                                </div>
                                <span style="font-size:12px;color:#9ca3af;display:block;margin-top:2px;"><?= esc_html( $candidate['email'] ) ?></span>
                            </div>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span style="background:#f9fafb;border:1px solid #e5e7eb;color:#4b5563;font-size:11px;padding:3px 10px;border-radius:12px;font-weight:500;">
                                <?= esc_html( $candidate['stage'] ) ?>
                            </span>
                            <?php if ( 'ongoing' === $candidate['status_type'] ) : ?>
                                <span style="background:#eff6ff;color:#1d4ed8;font-size:11px;padding:3px 12px;border-radius:12px;font-weight:600;">
                                    <?= esc_html( $candidate['status'] ) ?>
                                </span>
                            <?php elseif ( 'danger' === $candidate['status_type'] ) : ?>
                                <span style="background:#fef2f2;color:#b91c1c;font-size:11px;padding:3px 12px;border-radius:12px;font-weight:600;">
                                    <?= esc_html( $candidate['status'] ) ?>
                                </span>
                            <?php elseif ( 'warning' === $candidate['status_type'] ) : ?>
                                <span style="background:#fefce8;color:#a16207;font-size:11px;padding:3px 12px;border-radius:12px;font-weight:600;">
                                    <?= esc_html( $candidate['status'] ) ?>
                                </span>
                            <?php else : ?>
                                <span style="background:#f0fdf4;color:#15803d;font-size:11px;padding:3px 12px;border-radius:12px;font-weight:600;">
                                    <?= esc_html( $candidate['status'] ) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- LOWER SECTION: 2 COLUMNS (COMPOSE EMAIL & TEMPLATE EMAIL) -->
    <div style="display:grid;grid-template-columns:minmax(0, 1.8fr) minmax(0, 1fr);gap:24px;align-items:start;">

        <!-- LEFT COLUMN: COMPOSE EMAIL -->
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
            <h2 style="margin:0 0 16px;font-size:16px;font-weight:700;color:#111827;">Compose Email</h2>

            <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" id="daw-compose-form">
                <input type="hidden" name="action" value="daw_send_composed_email">
                <input type="hidden" name="to_recipients" id="input-to-recipients" value="">
                <?php wp_nonce_field( 'daw_send_composed_email' ); ?>

                <!-- Field To -->
                <div style="display:flex;align-items:center;padding:10px 0;border-bottom:1px solid #f3f4f6;">
                    <span style="width:50px;font-size:13px;color:#6b7280;font-weight:500;">To:</span>
                    <span id="display-selected-recipients" style="font-size:13px;color:#9ca3af;font-style:italic;">Pilih penerima dari daftar di atas</span>
                </div>

                <!-- Field CC -->
                <div style="display:flex;align-items:center;padding:8px 0;border-bottom:1px solid #f3f4f6;">
                    <span style="width:50px;font-size:13px;color:#6b7280;font-weight:500;">CC:</span>
                    <input type="text" name="cc_email" placeholder="cc@email.com" style="flex:1;border:none;outline:none;font-size:13px;background:transparent;box-shadow:none;">
                </div>

                <!-- Field BCC -->
                <div style="display:flex;align-items:center;padding:8px 0;border-bottom:1px solid #f3f4f6;">
                    <span style="width:50px;font-size:13px;color:#6b7280;font-weight:500;">BCC:</span>
                    <input type="text" name="bcc_email" placeholder="bcc@email.com" style="flex:1;border:none;outline:none;font-size:13px;background:transparent;box-shadow:none;">
                </div>

                <!-- Field Subj -->
                <div style="display:flex;align-items:center;padding:8px 0;border-bottom:1px solid #f3f4f6;margin-bottom:14px;">
                    <span style="width:50px;font-size:13px;color:#6b7280;font-weight:500;">Subj:</span>
                    <input type="text" name="subject" id="input-subject" placeholder="Subjek email" style="flex:1;border:none;outline:none;font-size:13px;background:transparent;box-shadow:none;" required>
                </div>

                <!-- Textarea Message -->
                <div style="margin-bottom:20px;">
                    <textarea name="message" id="input-message" rows="8" placeholder="Tulis isi email di sini, atau pilih template dari panel kanan..." style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:12px;font-size:13px;color:#111827;line-height:1.6;resize:vertical;min-height:220px;" required></textarea>
                </div>

                <!-- Button Kirim -->
                <button type="submit" id="btn-submit-composed" style="width:100%;background:#e05368;color:#fff;border:none;border-radius:8px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;transition:background .2s;text-align:center;">
                    Kirim ke Penerima
                </button>
            </form>
        </div>

        <!-- RIGHT COLUMN: TEMPLATE EMAIL -->
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
            <h2 style="margin:0 0 16px;font-size:16px;font-weight:700;color:#111827;">Template Email</h2>

            <!-- Template Categories Pills -->
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;" id="template-categories-bar">
                <button type="button" class="template-filter-btn is-active" data-cat="all" style="background:#c8102e;color:#fff;border:none;border-radius:20px;padding:4px 12px;font-size:11px;font-weight:600;cursor:pointer;">Semua</button>
                <button type="button" class="template-filter-btn" data-cat="lamaran" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Lamaran</button>
                <button type="button" class="template-filter-btn" data-cat="administrasi" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Administrasi</button>
                <button type="button" class="template-filter-btn" data-cat="psikotes" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Psikotes</button>
                <button type="button" class="template-filter-btn" data-cat="wawancara" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Wawancara</button>
                <button type="button" class="template-filter-btn" data-cat="hasil" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Hasil</button>
                <button type="button" class="template-filter-btn" data-cat="reminder" style="background:#fff;border:1px solid #e5e7eb;color:#4b5563;border-radius:20px;padding:4px 12px;font-size:11px;cursor:pointer;">Reminder</button>
            </div>

            <!-- Templates List Cards -->
            <div style="display:flex;flex-direction:column;gap:10px;max-height:540px;overflow-y:auto;padding-right:4px;" id="template-cards-container">
                <?php foreach ( $email_templates as $tpl ) : ?>
                    <div class="template-card"
                         data-id="<?= esc_attr( $tpl['id'] ) ?>"
                         data-title="<?= esc_attr( $tpl['title'] ) ?>"
                         data-cat="<?= esc_attr( $tpl['category'] ) ?>"
                         data-stage="<?= esc_attr( $tpl['stage'] ?? '' ) ?>"
                         data-subject="<?= esc_attr( $tpl['subject'] ) ?>"
                         data-body="<?= esc_attr( $tpl['body'] ) ?>"
                         style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;cursor:pointer;transition:all .15s;position:relative;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:4px;">
                            <div>
                                <strong style="font-size:13px;color:#111827;display:block;"><?= esc_html( $tpl['title'] ) ?></strong>
                                <span style="font-size:10px;text-transform:uppercase;color:#c8102e;font-weight:700;letter-spacing:0.5px;"><?= esc_html( $tpl['category'] ) ?></span>
                            </div>
                            <div style="display:flex;gap:4px;" onclick="event.stopPropagation();">
                                <button type="button" class="btn-edit-tpl" data-tpl-id="<?= esc_attr( $tpl['id'] ) ?>" title="Edit template ini" style="background:#fff;border:1px solid #d1d5db;border-radius:4px;padding:2px 8px;font-size:11px;font-weight:600;color:#374151;cursor:pointer;">Edit</button>
                                <?php if ( empty( $tpl['is_default'] ) ) : ?>
                                    <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="display:inline;" onsubmit="return confirm('Hapus template ini?');">
                                        <input type="hidden" name="action" value="daw_delete_email_template">
                                        <input type="hidden" name="template_id" value="<?= esc_attr( $tpl['id'] ) ?>">
                                        <?php wp_nonce_field( 'daw_delete_email_template' ); ?>
                                        <button type="submit" style="background:#fff;border:1px solid #fecaca;border-radius:4px;padding:2px 8px;font-size:11px;font-weight:600;color:#dc2626;cursor:pointer;">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span style="display:block;font-size:12px;color:#6b7280;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= esc_html( $tpl['subject'] ) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Button + Buat Template -->
            <button type="button" id="btn-open-create-tpl" style="width:100%;margin-top:16px;background:#fff;border:1px solid #d1d5db;border-radius:8px;padding:10px;font-size:13px;font-weight:600;color:#c8102e;cursor:pointer;text-align:center;">
                + Buat Template
            </button>
        </div>

    </div>

    <!-- MODAL DIALOG BUAT / EDIT TEMPLATE -->
    <dialog id="daw-template-modal" style="border:none;border-radius:12px;padding:0;max-width:620px;width:92%;box-shadow:0 20px 25px -5px rgba(0,0,0,0.1),0 10px 10px -5px rgba(0,0,0,0.04);background:#fff;">
        <div style="padding:18px 24px;border-bottom:1px solid #e5e7eb;display:flex;justify-content:space-between;align-items:center;">
            <h3 id="daw-template-modal-title" style="margin:0;font-size:16px;font-weight:700;color:#111827;">Buat Template Email</h3>
            <button type="button" onclick="document.getElementById('daw-template-modal').close()" style="background:none;border:none;font-size:20px;color:#9ca3af;cursor:pointer;line-height:1;">&times;</button>
        </div>
        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="padding:22px 24px;">
            <input type="hidden" name="action" value="daw_save_email_template">
            <input type="hidden" name="template_id" id="tpl-modal-id" value="">
            <?php wp_nonce_field( 'daw_save_email_template' ); ?>

            <div style="margin-bottom:14px;">
                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Judul Template *</label>
                <input type="text" name="template_title" id="tpl-modal-title" required placeholder="Contoh: Undangan Wawancara Final" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Kategori *</label>
                    <select name="template_category" id="tpl-modal-category" style="width:100%;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="lamaran">Lamaran</option>
                        <option value="administrasi">Administrasi</option>
                        <option value="psikotes">Psikotes</option>
                        <option value="wawancara">Wawancara</option>
                        <option value="hasil">Hasil</option>
                        <option value="reminder">Reminder</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Tahap Terkait</label>
                    <select name="template_stage" id="tpl-modal-stage" style="width:100%;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="ADMINISTRASI">Seleksi Administrasi</option>
                        <option value="PSIKOTES">Psikotes</option>
                        <option value="INTERVIEW_HR">Wawancara HR</option>
                        <option value="INTERVIEW_USER">Wawancara User</option>
                        <option value="FINAL">Keputusan Akhir</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom:14px;">
                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Subjek Email *</label>
                <input type="text" name="template_subject" id="tpl-modal-subject" required placeholder="Contoh: Undangan Wawancara Final - {{posisi}} - PT Daya Adicipta Wisesa" style="width:100%;height:38px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
            </div>

            <div style="margin-bottom:14px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                    <label style="font-size:12px;font-weight:600;color:#374151;">Isi Pesan Email *</label>
                    <span style="font-size:11px;color:#6b7280;">Sisipkan: <code style="background:#f3f4f6;padding:1px 4px;border-radius:3px;cursor:pointer;" onclick="insertTplPlaceholder('{{nama}}')">{{nama}}</code> <code style="background:#f3f4f6;padding:1px 4px;border-radius:3px;cursor:pointer;" onclick="insertTplPlaceholder('{{posisi}}')">{{posisi}}</code> <code style="background:#f3f4f6;padding:1px 4px;border-radius:3px;cursor:pointer;" onclick="insertTplPlaceholder('{{dealer}}')">{{dealer}}</code></span>
                </div>
                <textarea name="template_body" id="tpl-modal-body" rows="7" required placeholder="Tulis isi pesan email..." style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;line-height:1.6;resize:vertical;"></textarea>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:12px;border-top:1px solid #f3f4f6;">
                <button type="button" onclick="document.getElementById('daw-template-modal').close()" style="background:#fff;border:1px solid #d1d5db;border-radius:6px;padding:8px 16px;font-size:13px;cursor:pointer;">Batal</button>
                <button type="submit" style="background:#c8102e;color:#fff;border:none;border-radius:6px;padding:8px 20px;font-size:13px;font-weight:600;cursor:pointer;">Simpan Template</button>
            </div>
        </form>
    </dialog>

    <!-- MODAL DIALOG PENGATURAN SMTP -->
    <dialog id="daw-smtp-modal" style="border:none;border-radius:12px;padding:0;max-width:620px;width:90%;box-shadow:0 20px 25px -5px rgba(0,0,0,0.1),0 10px 10px -5px rgba(0,0,0,0.04);background:#fff;">
        <div style="padding:20px 24px;border-bottom:1px solid #e5e7eb;display:flex;justify-content:space-between;align-items:center;">
            <h3 style="margin:0;font-size:16px;font-weight:700;color:#111827;">Konfigurasi SMTP Relay</h3>
            <button type="button" onclick="document.getElementById('daw-smtp-modal').close()" style="background:none;border:none;font-size:20px;color:#9ca3af;cursor:pointer;line-height:1;">&times;</button>
        </div>
        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="padding:24px;">
            <input type="hidden" name="action" value="daw_save_email_settings">
            <?php wp_nonce_field( 'daw_save_email_settings' ); ?>

            <div style="margin-bottom:16px;">
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;color:#111827;cursor:pointer;">
                    <input type="checkbox" name="is_enabled" value="1" <?= checked( $is_enabled, true, false ) ?>>
                    <span>Aktifkan Pengiriman Email via SMTP DAW</span>
                </label>
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;color:#111827;cursor:pointer;">
                    <input type="checkbox" name="smtp_auth" value="1" <?= checked( $smtp_auth, true, false ) ?>>
                    <span>Gunakan autentikasi SMTP</span>
                </label>
            </div>

            <div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">SMTP Host</label>
                    <input type="text" name="smtp_host" value="<?= esc_attr( $smtp_host ) ?>" required style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                    <small style="display:block;margin-top:5px;color:#6b7280;">Isi alamat server, bukan alamat email. Contoh Gmail: smtp.gmail.com.</small>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Port</label>
                    <input type="number" name="smtp_port" value="<?= esc_attr( (string) $smtp_port ) ?>" required style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Enkripsi</label>
                    <select name="smtp_encryption" style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                        <option value="tls" <?= selected( $smtp_encryption, 'tls', false ) ?>>TLS (Port 587)</option>
                        <option value="ssl" <?= selected( $smtp_encryption, 'ssl', false ) ?>>SSL (Port 465)</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Username / Email Akun</label>
                    <input type="text" name="smtp_user" value="<?= esc_attr( $smtp_user ) ?>" <?= $smtp_auth ? 'required' : '' ?> style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Password / App Password</label>
                <input type="password" name="smtp_pass" autocomplete="new-password" placeholder="<?= '' !== $smtp_pass ? '••••••••••••••••' : 'Masukkan password atau app password' ?>" style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                <small style="display:block;margin-top:5px;color:#6b7280;">Password tidak ditampilkan kembali. Kosongkan jika ingin mempertahankan password yang sudah tersimpan; isi password baru untuk menggantinya.</small>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Email Pengirim (From)</label>
                    <input type="email" name="from_email" value="<?= esc_attr( $from_email ) ?>" required style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:4px;">Nama Pengirim</label>
                    <input type="text" name="from_name" value="<?= esc_attr( $from_name ) ?>" required style="width:100%;height:36px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button type="button" onclick="document.getElementById('daw-smtp-modal').close()" style="background:#fff;border:1px solid #d1d5db;border-radius:6px;padding:8px 16px;font-size:13px;cursor:pointer;">Tutup</button>
                <button type="submit" style="background:#c8102e;color:#fff;border:none;border-radius:6px;padding:8px 16px;font-size:13px;font-weight:600;cursor:pointer;">Simpan Pengaturan</button>
            </div>
        </form>
        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" style="border-top:1px solid #e5e7eb;padding:18px 24px 22px;">
            <input type="hidden" name="action" value="daw_send_test_email">
            <?php wp_nonce_field( 'daw_send_test_email' ); ?>
            <label for="daw-test-email-recipient" style="display:block;font-size:12px;font-weight:600;color:#4b5563;margin-bottom:6px;">Kirim email uji ke</label>
            <div style="display:flex;gap:10px;">
                <input id="daw-test-email-recipient" name="test_email_recipient" type="email" required placeholder="alamat-email@contoh.com" style="flex:1;min-width:0;height:38px;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                <button type="submit" style="background:#374151;color:#fff;border:0;border-radius:6px;padding:8px 14px;font-size:13px;font-weight:600;cursor:pointer;">Kirim Uji</button>
            </div>
            <p style="color:#6b7280;font-size:11px;line-height:1.5;margin:8px 0 0;">Simpan pengaturan terlebih dahulu. Pesan sukses hanya berarti mailer menerima permintaan, bukan jaminan email masuk ke inbox.</p>
        </form>
    </dialog>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterStage = document.getElementById('filter-stage');
    const filterStatus = document.getElementById('filter-status');
    const filterPos = document.getElementById('filter-position');
    const filterDealer = document.getElementById('filter-dealer');
    const candidateRows = Array.from(document.querySelectorAll('.candidate-row'));
    const summaryText = document.getElementById('recipient-summary-text');
    const btnSelectAll = document.getElementById('btn-select-all');
    const displayTo = document.getElementById('display-selected-recipients');
    const inputToRecipients = document.getElementById('input-to-recipients');
    const btnToggleList = document.getElementById('btn-toggle-recipient-list');
    const tableContainer = document.getElementById('recipient-table-container');

    // Toggle collapse/expand recipient list
    if (btnToggleList && tableContainer) {
        btnToggleList.addEventListener('click', function() {
            if (tableContainer.style.display === 'none') {
                tableContainer.style.display = 'block';
                btnToggleList.textContent = 'Sembunyikan';
            } else {
                tableContainer.style.display = 'none';
                btnToggleList.textContent = 'Tampilkan';
            }
        });
    }

    // Dynamic Filter
    function applyFilters() {
        const stageVal = (filterStage.value || '').toLowerCase();
        const statusVal = (filterStatus.value || '').toLowerCase();
        const posVal = (filterPos.value || '').toLowerCase();
        const dealerVal = (filterDealer.value || '').toLowerCase();

        let visibleCount = 0;
        candidateRows.forEach(row => {
            const rStage = (row.dataset.stage || '').toLowerCase();
            const rStatus = (row.dataset.status || '').toLowerCase();
            const rPos = (row.dataset.position || '').toLowerCase();
            const rDealer = (row.dataset.dealer || '').toLowerCase();

            const matchStage = !stageVal || rStage === stageVal;
            const matchStatus = !statusVal || rStatus === statusVal;
            const matchPos = !posVal || rPos === posVal;
            const matchDealer = !dealerVal || rDealer === dealerVal;

            if (matchStage && matchStatus && matchPos && matchDealer) {
                row.style.display = 'flex';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (summaryText) {
            summaryText.textContent = visibleCount + ' kandidat ditampilkan';
        }
    }

    if (filterStage) filterStage.addEventListener('change', applyFilters);
    if (filterStatus) filterStatus.addEventListener('change', applyFilters);
    if (filterPos) filterPos.addEventListener('change', applyFilters);
    if (filterDealer) filterDealer.addEventListener('change', applyFilters);

    // Update To recipients in compose box
    function updateSelectedRecipients() {
        const checkedBoxes = Array.from(document.querySelectorAll('.candidate-checkbox:checked'));
        const emails = checkedBoxes.map(cb => cb.value.trim()).filter(Boolean);

        if (inputToRecipients) {
            inputToRecipients.value = emails.join(',');
        }

        if (displayTo) {
            if (emails.length === 0) {
                displayTo.textContent = 'Pilih penerima dari daftar di atas';
                displayTo.style.fontStyle = 'italic';
                displayTo.style.color = '#9ca3af';
            } else if (emails.length === 1) {
                displayTo.textContent = emails[0];
                displayTo.style.fontStyle = 'normal';
                displayTo.style.color = '#111827';
            } else {
                displayTo.textContent = emails.length + ' penerima dipilih (' + emails.slice(0, 2).join(', ') + (emails.length > 2 ? ', ...' : '') + ')';
                displayTo.style.fontStyle = 'normal';
                displayTo.style.color = '#111827';
            }
        }
    }

    // Checkbox changes
    document.querySelectorAll('.candidate-checkbox').forEach(cb => {
        cb.addEventListener('change', updateSelectedRecipients);
    });

    // Select All Toggle
    if (btnSelectAll) {
        btnSelectAll.addEventListener('click', function(e) {
            e.preventDefault();
            const visibleBoxes = candidateRows
                .filter(row => row.style.display !== 'none')
                .map(row => row.querySelector('.candidate-checkbox'))
                .filter(Boolean);

            const allChecked = visibleBoxes.every(cb => cb.checked);
            visibleBoxes.forEach(cb => { cb.checked = !allChecked; });
            btnSelectAll.textContent = allChecked ? 'Pilih Semua' : 'Batal Pilih Semua';
            updateSelectedRecipients();
        });
    }

    // Template selection
    const inputSubject = document.getElementById('input-subject');
    const inputMessage = document.getElementById('input-message');
    const templateCards = document.querySelectorAll('.template-card');

    templateCards.forEach(card => {
        card.addEventListener('mouseenter', () => { card.style.borderColor = '#c8102e'; });
        card.addEventListener('mouseleave', () => { card.style.borderColor = '#e5e7eb'; });
        card.addEventListener('click', () => {
            const subj = card.dataset.subject || '';
            let body = (card.dataset.body || '').replace(/\\n/g, '\n');

            if (inputSubject) inputSubject.value = subj;
            if (inputMessage) inputMessage.value = body;

            // Highlight chosen card
            templateCards.forEach(c => {
                c.style.background = '#f9fafb';
                c.style.boxShadow = 'none';
            });
            card.style.background = '#fef2f2';
            card.style.boxShadow = '0 0 0 1px #c8102e';
        });
    });

    // Template category filtering
    const catButtons = document.querySelectorAll('.template-filter-btn');
    catButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            catButtons.forEach(b => {
                b.style.background = '#fff';
                b.style.color = '#4b5563';
                b.style.border = '1px solid #e5e7eb';
                b.style.fontWeight = '400';
            });
            btn.style.background = '#c8102e';
            btn.style.color = '#fff';
            btn.style.border = 'none';
            btn.style.fontWeight = '600';

            const cat = btn.dataset.cat;
            templateCards.forEach(card => {
                const cardCats = (card.dataset.cat || '').split(' ');
                if (cat === 'all' || cardCats.includes(cat)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });

    // Validation on form submission
    const composeForm = document.getElementById('daw-compose-form');
    if (composeForm) {
        composeForm.addEventListener('submit', function(e) {
            const emails = (inputToRecipients.value || '').trim();
            if (!emails) {
                e.preventDefault();
                alert('Pilih setidaknya 1 penerima dari daftar penerima di atas.');
            }
        });
    }

    // Template creation & edit dialog handling
    const tplModal = document.getElementById('daw-template-modal');
    const btnCreateTpl = document.getElementById('btn-open-create-tpl');
    const tplModalTitle = document.getElementById('daw-template-modal-title');
    const tplModalId = document.getElementById('tpl-modal-id');
    const tplModalTitleInput = document.getElementById('tpl-modal-title');
    const tplModalCat = document.getElementById('tpl-modal-category');
    const tplModalStage = document.getElementById('tpl-modal-stage');
    const tplModalSubj = document.getElementById('tpl-modal-subject');
    const tplModalBody = document.getElementById('tpl-modal-body');

    if (btnCreateTpl && tplModal) {
        btnCreateTpl.addEventListener('click', function() {
            if (tplModalTitle) tplModalTitle.textContent = 'Buat Template Email Baru';
            if (tplModalId) tplModalId.value = '';
            if (tplModalTitleInput) tplModalTitleInput.value = '';
            if (tplModalCat) tplModalCat.value = 'lamaran';
            if (tplModalStage) tplModalStage.value = 'ADMINISTRASI';
            if (tplModalSubj) tplModalSubj.value = '';
            if (tplModalBody) tplModalBody.value = '';
            tplModal.showModal();
        });
    }

    document.querySelectorAll('.btn-edit-tpl').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const card = this.closest('.template-card');
            if (!card || !tplModal) return;

            if (tplModalTitle) tplModalTitle.textContent = 'Edit Template Email';
            if (tplModalId) tplModalId.value = card.dataset.id || '';
            if (tplModalTitleInput) tplModalTitleInput.value = card.dataset.title || '';
            if (tplModalCat) tplModalCat.value = (card.dataset.cat || '').split(' ')[0] || 'lamaran';
            if (tplModalStage) tplModalStage.value = card.dataset.stage || 'ADMINISTRASI';
            if (tplModalSubj) tplModalSubj.value = card.dataset.subject || '';
            if (tplModalBody) tplModalBody.value = (card.dataset.body || '').replace(/\\n/g, '\n');
            tplModal.showModal();
        });
    });

    window.insertTplPlaceholder = function(tag) {
        const area = document.getElementById('tpl-modal-body');
        if (!area) return;
        const start = area.selectionStart;
        const end = area.selectionEnd;
        area.value = area.value.substring(0, start) + tag + area.value.substring(end);
        area.focus();
        area.selectionStart = area.selectionEnd = start + tag.length;
    };
});
</script>
