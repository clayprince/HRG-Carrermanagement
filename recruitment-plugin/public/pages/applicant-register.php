<?php
$errors = [
    'invalid_request' => 'Sesi tidak valid. Muat ulang halaman lalu coba kembali.',
    'invalid_registration' => 'Pastikan nama lengkap, email aktif, dan semua data wajib sudah benar.',
    'invalid_profile' => 'Lengkapi semua data profil yang wajib diisi dan periksa kembali nilai yang dimasukkan.',
    'invalid_personal_data' => 'Periksa kembali data pribadi: nama, email, gender, tempat dan tanggal lahir, nomor telepon, serta alamat.',
    'invalid_education_data' => 'Periksa kembali data pendidikan, IPK (0-4), tahun lulus, status pernikahan, dan minat/bakat.',
    'invalid_work_experiences' => 'Lengkapi semua kolom pengalaman kerja yang sudah mulai diisi, atau hapus baris pengalaman yang kosong.',
    'invalid_family_members' => 'Isi minimal satu anggota keluarga dan lengkapi semua kolom pada setiap anggota keluarga.',
    'missing_profile_photo' => 'Foto profil wajib diunggah.',
    'missing_resume' => 'CV wajib diunggah.',
    'upload_failed_profile_photo' => 'Unggahan foto profil tidak diterima server. Pilih ulang file JPG atau PNG maksimal 5 MB. Jika tetap gagal, minta administrator memeriksa batas unggahan server.',
    'upload_failed_resume' => 'Unggahan CV tidak diterima server. Pilih ulang file PDF, DOC, atau DOCX maksimal 10 MB. Jika tetap gagal, minta administrator memeriksa batas unggahan server.',
    'upload_failed_portfolio' => 'Unggahan portofolio tidak diterima server. Pilih ulang file dengan format yang didukung maksimal 10 MB.',
    'invalid_profile_photo' => 'Foto profil ditolak. Pastikan isi file benar-benar JPG atau PNG dan ukurannya maksimal 5 MB.',
    'invalid_resume' => 'CV ditolak. Pastikan formatnya PDF, DOC, atau DOCX dan ukurannya maksimal 10 MB.',
    'invalid_portfolio' => 'Portofolio ditolak. Pastikan formatnya PDF, DOC, DOCX, JPG, atau PNG dan ukurannya maksimal 10 MB.',
    'upload_total_too_large' => 'Total ukuran foto profil, CV, dan portofolio melebihi 25 MB. Kurangi ukuran file lalu pilih ulang dokumennya.',
    'invalid_upload' => 'Periksa unggahan dokumen. Foto profil maksimal 5 MB; CV dan portofolio maksimal 10 MB per file; total unggahan maksimal 25 MB.',
    'upload_storage_failed' => 'Dokumen belum dapat disimpan dengan aman. Silakan coba kembali.',
    'email_exists' => 'Email ini sudah terdaftar. Silakan masuk ke akun Anda.',
    'password_mismatch' => 'Kata sandi harus minimal 10 karakter dan kedua isian harus sama.',
    'registration_setup_required' => 'Akun belum tersimpan karena schema Oracle belum lengkap. Minta administrator database meninjau dan menerapkan migrasi 009_candidate_account_auth.sql serta 010_applicant_profile_details.sql, lalu coba kembali.',
    'registration_failed' => 'Akun belum dapat dibuat. Pastikan migrasi Oracle profil pelamar sudah diterapkan atau coba kembali nanti.',
];
$registration_state = is_array( $GLOBALS['daw_applicant_registration_form_state'] ?? null )
    ? $GLOBALS['daw_applicant_registration_form_state']
    : [];
$error_code = (string) ( $registration_state['error'] ?? sanitize_key( wp_unslash( $_GET['account_error'] ?? '' ) ) );
$error = $errors[ $error_code ] ?? '';
$preview = recruitment_is_ui_preview();
$redirect_to = isset( $_GET['redirect_to'] ) && is_scalar( $_GET['redirect_to'] )
    ? sanitize_key( wp_unslash( (string) $_GET['redirect_to'] ) )
    : '';
$redirect_job_id = isset( $_GET['job_id'] ) && is_scalar( $_GET['job_id'] )
    ? absint( wp_unslash( (string) $_GET['job_id'] ) )
    : 0;
$redirect_args = 'application-form' === $redirect_to && $redirect_job_id
    ? [ 'redirect_to' => $redirect_to, 'job_id' => $redirect_job_id ]
    : [];
$applicant_profile = is_array( $registration_state['profile'] ?? null )
    ? $registration_state['profile']
    : [];
$applicant_profile_registration = true;
?>
<div class="daw-recruitment daw-account-auth">
    <?php require recruitment_get_plugin_path( 'public/components/header.php' ); ?>
    <main class="daw-account-auth__main daw-account-auth__main--center daw-account-auth__main--registration">
        <section class="daw-account-auth__card daw-account-auth__card--registration">
            <span class="daw-recruitment__eyebrow">MEMULAI</span><h2>Buat akun pelamar</h2><p>Lengkapi profil agar data siap digunakan saat melamar pekerjaan.</p>
            <?php if ( $preview ) : ?><div class="daw-account__preview-note">Mode preview: pengiriman formulir dinonaktifkan.</div><?php endif; ?>
            <?php
            $reg_popups = [];
            if ( $error ) {
                $reg_popups[] = [ 'type' => 'error', 'title' => 'Pendaftaran Belum Berhasil', 'message' => $error ];
            }
            if ( $registration_state ) {
                $reg_popups[] = [ 'type' => 'warning', 'title' => 'Periksa Kembali Data Anda', 'message' => 'Data yang sudah diisi tetap ditampilkan. Kata sandi tidak disimpan; silakan masukkan kembali. File yang dipilih juga perlu dipilih ulang.' ];
            }
            if ( ! empty( $reg_popups ) ) {
                echo recruitment_render_notice_popup( $reg_popups );
            }
            ?>
            <form method="post" enctype="multipart/form-data" action="<?= esc_url( recruitment_get_public_url( 'applicant-register', $redirect_args ) ) ?>">
                <?php wp_nonce_field( 'applicant_account_applicant-register', 'applicant_account_nonce' ); ?>
                <?php if ( $redirect_args ) : ?><input type="hidden" name="redirect_to" value="<?= esc_attr( $redirect_to ) ?>"><?php if ( $redirect_job_id ) : ?><input type="hidden" name="job_id" value="<?= esc_attr( $redirect_job_id ) ?>"><?php endif; ?><?php endif; ?>
                <?php if ( $preview ) : ?><input type="hidden" name="daw_ui_preview" value="1"><?php endif; ?>
                <?php require recruitment_get_plugin_path( 'public/components/applicant-profile-fields.php' ); ?>
                <section class="daw-account__card daw-profile__section daw-registration__password">
                    <h2>Keamanan Akun</h2>
                    <div class="daw-profile__grid">
                        <label class="daw-profile__value"><span>EMAIL AKTIF</span><input type="email" name="email" value="<?= esc_attr( $applicant_profile['email'] ?? '' ) ?>" maxlength="50" autocomplete="email" required <?= $preview ? 'disabled' : '' ?>><small>Email ini juga digunakan untuk masuk ke akun.</small></label>
                        <label class="daw-profile__value">
                            <span>KATA SANDI</span>
                            <div class="daw-applicant-login__password-wrap">
                                <input id="daw-applicant-register-password" type="password" name="password" autocomplete="new-password" minlength="10" required <?= $preview ? 'disabled' : '' ?>>
                                <button class="daw-applicant-login__toggle" type="button" data-password-toggle="daw-applicant-register-password" aria-label="Tampilkan kata sandi" aria-pressed="false" aria-controls="daw-applicant-register-password" hidden>
                                    <svg class="daw-applicant-login__eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    <svg class="daw-applicant-login__eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" hidden><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"></path><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1 0 1.9-.2 2.8-.5"></path></svg>
                                </button>
                            </div>
                            <small>Gunakan minimal 10 karakter.</small>
                        </label>
                        <label class="daw-profile__value">
                            <span>KONFIRMASI KATA SANDI</span>
                            <div class="daw-applicant-login__password-wrap">
                                <input id="daw-applicant-register-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required <?= $preview ? 'disabled' : '' ?>>
                                <button class="daw-applicant-login__toggle" type="button" data-password-toggle="daw-applicant-register-password-confirmation" aria-label="Tampilkan kata sandi" aria-pressed="false" aria-controls="daw-applicant-register-password-confirmation" hidden>
                                    <svg class="daw-applicant-login__eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    <svg class="daw-applicant-login__eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" hidden><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"></path><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1 0 1.9-.2 2.8-.5"></path></svg>
                                </button>
                            </div>
                        </label>
                    </div>
                </section>
                <button class="daw-recruitment__button" type="submit" <?= $preview ? 'disabled' : '' ?>>Buat Akun</button>
            </form>
            <p class="daw-account-auth__switch">Sudah punya akun? <a href="<?= esc_url( recruitment_get_public_url( 'applicant-login', $redirect_args ) ) ?>">Masuk</a></p>
        </section>
    </main>
    <?php require recruitment_get_plugin_path( 'public/components/footer.php' ); ?>
</div>
