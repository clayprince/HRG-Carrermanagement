<?php
$test_key = sanitize_key( wp_unslash( $_GET['test'] ?? 'iq' ) );
$test_labels = [
    'iq' => 'IQ',
    'pauli' => 'Pauli',
    'disc' => 'DISC',
    'papi' => 'PAPI Kostick',
];
$requested_application_id = isset( $_GET['application_id'] ) && is_scalar( $_GET['application_id'] )
    ? absint( wp_unslash( (string) $_GET['application_id'] ) )
    : 0;
if ( ! array_key_exists( $test_key, $test_labels ) || $requested_application_id < 1 ) {
    wp_safe_redirect( recruitment_get_public_url( 'psychotest' ) );
    exit;
}
$stage_status = recruitment_applicant_psychotest_stage_status( (string) $requested_application_id );
if ( null === $stage_status ) {
    wp_die( esc_html__( 'Status lamaran tidak dapat diverifikasi. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
}
if ( ! $stage_status ) {
    wp_die( esc_html__( 'Persetujuan hanya tersedia untuk lamaran yang sedang berada pada tahap psikotes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
}
$proctoring = new Recruitment_Psychotest_Proctoring();
if ( $proctoring->has_current_consent( $requested_application_id ) ) {
    wp_safe_redirect( recruitment_get_public_url( 'psychotest', [ 'application_id' => $requested_application_id ] ) );
    exit;
}
if ( $proctoring->get_current_session_error() ) {
    wp_die( esc_html__( 'Status persiapan tidak dapat dibaca dari Oracle. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
}
$consent_arguments = [ 'test' => $test_key ];
$consent_arguments['application_id'] = $requested_application_id;
$device_url = recruitment_get_public_url( 'psychotest-device', $consent_arguments );
?>
<div class="daw-recruitment daw-recruitment--psychotest-consent">
    <?php require recruitment_get_plugin_path( 'public/components/header.php' ); ?>
    <main class="daw-recruitment__psychotest-main">
        <div class="daw-recruitment__psychotest-shell daw-recruitment__psychotest-shell--narrow">
            <a class="daw-recruitment__back-link" href="<?= esc_url( $device_url ) ?>">&larr; Kembali ke pemeriksaan perangkat</a>
            <div class="daw-recruitment__psychotest-stepper" aria-label="Tahap persetujuan psikotes">
                <div class="daw-recruitment__psychotest-step"><span>1</span><small>Persiapan</small></div>
                <div class="daw-recruitment__psychotest-step"><span>2</span><small>Perangkat</small></div>
                <div class="daw-recruitment__psychotest-step"><span>3</span><small>Kamera</small></div>
                <div class="daw-recruitment__psychotest-step is-active"><span>4</span><small>Persetujuan</small></div>
                <div class="daw-recruitment__psychotest-step"><span>5</span><small>Foto &amp; KTP</small></div>
            </div>
            <section class="daw-recruitment__psychotest-card">
                <header class="daw-consent__header">
                    <span class="daw-consent__eyebrow">Persetujuan dan privasi</span>
                    <h1>Persetujuan Tes <?= esc_html( $test_labels[ $test_key ] ) ?></h1>
                    <p>Sebelum melanjutkan, tinjau informasi tentang data yang digunakan selama tes dan cara data tersebut dilindungi.</p>
                </header>

                <section class="daw-consent__section" aria-labelledby="daw-consent-data-title">
                    <h2 id="daw-consent-data-title">Informasi yang perlu Anda ketahui</h2>
                    <div class="daw-consent__facts">
                        <article class="daw-consent__fact">
                            <h3>Jawaban tes</h3>
                            <p>Jawaban dan waktu pengerjaan disimpan untuk keperluan seleksi.</p>
                        </article>
                        <article class="daw-consent__fact">
                            <h3>Foto identitas</h3>
                            <p>Foto selfie sambil memegang bagian depan KTP disimpan untuk memastikan identitas Anda.</p>
                        </article>
                        <article class="daw-consent__fact">
                            <h3>Log aktivitas</h3>
                            <p>Aktivitas selama tes, termasuk browser dan alamat IP, dicatat untuk laporan seleksi.</p>
                        </article>
                        <article class="daw-consent__fact">
                            <h3>Pemeriksaan kamera</h3>
                            <p>Kamera membantu memastikan tes berjalan sesuai aturan. Jika ada hal yang perlu diperiksa, foto sesaat dapat disimpan untuk ditinjau HR. Rekaman video tidak dikirim atau disimpan.</p>
                        </article>
                    </div>
                    <p class="daw-consent__note">Sistem bisa keliru. HR akan memeriksa peringatan; peringatan tidak otomatis berarti Anda curang atau gagal.</p>
                </section>

                <section class="daw-consent__section daw-consent__section--review" aria-labelledby="daw-consent-review-title">
                    <h2 id="daw-consent-review-title">Penggunaan dan perlindungan data</h2>
                    <ul class="daw-consent__list">
                        <li>Sistem dapat mencatat hal yang perlu diperiksa, seperti wajah tidak terlihat, lebih dari satu wajah, kamera terputus, atau halaman tes ditinggalkan. HR akan memeriksa catatan sebelum mengambil keputusan.</li>
                        <li>Jika kamera bermasalah, hubungi HR untuk pemeriksaan identitas secara manual.</li>
                        <li>Data hanya dapat diakses HR berwenang dan dihapus paling lambat satu tahun setelah tes selesai. Jika tes tidak selesai, masa penyimpanan dihitung sejak persetujuan diberikan.</li>
                    </ul>
                </section>

                <form class="daw-consent__form" method="post" action="<?= esc_url( recruitment_get_public_url( 'psychotest-consent', $consent_arguments ) ) ?>">
                    <?php wp_nonce_field( 'recruitment_psychotest_consent' ); ?>
                    <input type="hidden" name="test" value="<?= esc_attr( $test_key ) ?>">
                    <label class="daw-consent__checkbox">
                        <input type="checkbox" name="consent" value="1" required>
                        <span>Saya telah membaca dan memahami penggunaan data selama tes, serta menyetujuinya untuk keperluan seleksi.</span>
                    </label>
                    <button class="daw-recruitment__button" type="submit">Setuju dan lanjutkan</button>
                </form>
            </section>
        </div>
    </main>
    <?php require recruitment_get_plugin_path( 'public/components/footer.php' ); ?>
</div>
