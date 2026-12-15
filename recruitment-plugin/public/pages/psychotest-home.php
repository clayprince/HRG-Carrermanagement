<?php
$application_id = recruitment_get_psychotest_application_id();
if ( $application_id < 1 ) {
    wp_safe_redirect( recruitment_get_public_url( 'application-process' ) );
    exit;
}
$stage_status = recruitment_applicant_psychotest_stage_status( (string) $application_id );
if ( null === $stage_status ) {
    wp_die( esc_html__( 'Status lamaran tidak dapat diverifikasi. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
}
if ( ! $stage_status ) {
    wp_die( esc_html__( 'Beranda psikotes hanya tersedia untuk lamaran yang sedang berada pada tahap psikotes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
}
$back_url = recruitment_get_public_url( 'application-process', [ 'application_id' => $application_id ] );
$user_id = recruitment_get_assessment_user_id();
$iq_state = recruitment_get_assessment_state( $user_id, 'recruitment_iq_assessment', $application_id );
$pauli_state = recruitment_get_assessment_state( $user_id, 'recruitment_pauli_assessment', $application_id );
$personality_state = recruitment_get_assessment_state( $user_id, 'recruitment_personality_assessment', $application_id );
$iq_state = recruitment_assessment_state_matches_candidate( $iq_state, $user_id, $application_id ) ? $iq_state : [];
$pauli_state = recruitment_assessment_state_matches_candidate( $pauli_state, $user_id, $application_id ) ? $pauli_state : [];
$personality_state = recruitment_assessment_state_matches_candidate( $personality_state, $user_id, $application_id ) ? $personality_state : [];

$proctoring = new Recruitment_Psychotest_Proctoring();
$preparation_complete = $proctoring->has_current_consent( $application_id );
if ( $proctoring->get_current_session_error() ) {
    wp_die( esc_html__( 'Status persiapan psikotes tidak dapat dibaca dari Oracle. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
}

if ( ! $preparation_complete ) {
    $iq_state = [];
    $pauli_state = [];
    $personality_state = [];
}

$personality_tests = is_array( $personality_state['tests'] ?? null ) ? $personality_state['tests'] : [];
$iq_complete = is_array( $iq_state ) && 'complete' === ( $iq_state['status'] ?? '' );
$pauli_complete = is_array( $pauli_state ) && 'complete' === ( $pauli_state['status'] ?? '' );
$disc_complete = 'complete' === ( $personality_tests['disc']['status'] ?? '' );
$papi_complete = 'complete' === ( $personality_tests['papi']['status'] ?? '' );
$personality_complete = $disc_complete && $papi_complete;
$personality_active_test = is_array( $personality_state ) ? sanitize_key( (string) ( $personality_state['active_test'] ?? '' ) ) : '';
$personality_next_test = 'papi' === $personality_active_test || $disc_complete ? 'papi' : 'disc';
$personality_active = in_array( $personality_active_test, [ 'disc', 'papi' ], true )
    && 'active' === ( $personality_tests[ $personality_active_test ]['status'] ?? '' );
$psychotest_settings = recruitment_sync_psychotest_closing( (array) get_option( 'recruitment_psychotest_settings', [] ) );
$iq_enabled = recruitment_is_psychotest_test_enabled( 'iq' );
$pauli_enabled = recruitment_is_psychotest_test_enabled( 'pauli' );
$personality_enabled = recruitment_is_psychotest_test_enabled( 'disc' ) && recruitment_is_psychotest_test_enabled( 'papi' );
$assessment_database = new Recruitment_Database();
$pauli_assessments = $assessment_database->get_pauli_assessment();
$pauli_question_count = count( (array) ( $pauli_assessments[0]['questions'] ?? [] ) );
$pauli_config = recruitment_get_pauli_config();
$configured_pauli_duration = max( 5, absint( $pauli_config['duration_minutes'] ?? 60 ) );
$pauli_duration = $assessment_database->has_error() || $pauli_question_count < 20
    ? 0
    : $configured_pauli_duration;
$pauli_duration_label = $pauli_duration > 0
    ? $pauli_duration . ' menit'
    : 'Belum tersedia';
$personality_assessments = $assessment_database->get_personality_assessments();
$disc_assessment = $personality_assessments['disc'] ?? [];
$papi_assessment = $personality_assessments['papi'] ?? [];
$disc_questions = (array) ( $disc_assessment['questions'] ?? [] );
$papi_questions = (array) ( $papi_assessment['questions'] ?? [] );
$personality_ready = ! $assessment_database->has_error()
    && 24 <= count( $disc_questions )
    && 90 <= count( $papi_questions )
    && count( $disc_questions ) === count( array_filter( $disc_questions, static fn ( array $question ): bool => 4 === count( (array) ( $question['items'] ?? [] ) ) ) )
    && count( $papi_questions ) === count( array_filter( $papi_questions, static fn ( array $question ): bool => 2 === count( (array) ( $question['items'] ?? [] ) ) ) );
$tests = [
    [
        'number' => '01',
        'title' => 'IQ',
        'description' => 'Tes Kemampuan Intelektual',
        'duration' => '4 subtes dengan batas waktu masing-masing',
        'complete' => $iq_complete,
        'active' => is_array( $iq_state ) && 'active' === ( $iq_state['status'] ?? '' ),
        'unlocked' => true,
        'screen' => 'psych-iq',
        'test' => 'iq',
    ],
    [
        'number' => '02',
        'title' => 'PAULI',
        'description' => 'Tes Ketelitian dan Konsentrasi Kerja',
        'duration' => $pauli_duration > 0
            ? $pauli_duration . ' menit · ' . absint( $pauli_config['columns'] ?? 10 ) . ' kolom'
            : $pauli_duration_label,
        'complete' => $pauli_complete,
        'active' => is_array( $pauli_state ) && 'active' === ( $pauli_state['status'] ?? '' ),
        'unlocked' => $iq_complete && $pauli_duration > 0,
        'screen' => 'psych-pauli',
        'test' => 'pauli',
    ],
    [
        'number' => '03',
        'title' => 'KEPRIBADIAN',
        'description' => 'DISC, lalu PAPI Kostick',
        'duration' => $personality_ready
            ? sprintf( 'DISC %d nomor · PAPI Kostick %d pasang · tanpa batas waktu', count( $disc_questions ), count( $papi_questions ) )
            : 'Bank soal DISC/PAPI belum memenuhi format PDF',
        'complete' => $personality_complete,
        'active' => $personality_active,
        'unlocked' => $personality_active || ( $pauli_complete && $personality_ready ),
        'screen' => 'psych-personality',
        'test' => $personality_active ? $personality_active_test : $personality_next_test,
    ],
];
$tests = array_values(
    array_filter(
        $tests,
        static function ( array $test ) use ( $iq_enabled, $pauli_enabled, $personality_enabled ): bool {
            return match ( $test['test'] ) {
                'iq' => $iq_enabled,
                'pauli' => $pauli_enabled,
                'disc', 'papi' => $personality_enabled,
                default => false,
            };
        }
    )
);
$completed_count = count( array_filter( $tests, static fn ( array $test ): bool => $test['complete'] ) );
$test_count = count( $tests );
$progress = 0 < $test_count ? (int) round( $completed_count / $test_count * 100 ) : 0;
$first_available_test = (string) ( $tests[0]['test'] ?? 'iq' );
?>
<div class="daw-recruitment daw-recruitment--psychotest-home">
    <?php require recruitment_get_plugin_path( 'public/components/header.php' ); ?>
    <main class="daw-recruitment__psychotest-main">
        <div class="daw-recruitment__psychotest-shell">
            <a class="daw-recruitment__back-link" href="<?= esc_url( $back_url ) ?>">&larr; Kembali ke Proses Lamaran</a>

            <header class="daw-recruitment__psychotest-header">
                <div class="daw-recruitment__psychotest-header-copy">
                    <span class="daw-recruitment__eyebrow daw-recruitment__eyebrow--red">TES PSIKOLOGI ONLINE</span>
                    <h1>Tes Psikologi</h1>
                    <p>Kerjakan tes yang diaktifkan oleh HR. Label status pada setiap tes menunjukkan apakah tes sudah selesai, siap dimulai, atau masih menunggu tahap sebelumnya. Tahap Kepribadian terdiri dari DISC dan PAPI Kostick.</p>
                </div>
                <div class="daw-recruitment__psychotest-counter" aria-label="Progress tes psikologi">
                    <span class="daw-recruitment__muted-small"><?= esc_html( (string) $completed_count ) ?> / <?= esc_html( (string) $test_count ) ?></span>
                    <strong>Tahap Selesai</strong>
                </div>
            </header>

            <section class="daw-recruitment__psychotest-card daw-recruitment__psychotest-summary">
                <div class="daw-recruitment__psychotest-summary-row">
                    <span class="daw-recruitment__progress-label">Progress</span>
                    <span class="daw-recruitment__count-badge"><?= esc_html( (string) $progress ) ?>%</span>
                </div>
                <div class="daw-recruitment__progress-bar" aria-label="Progress tes psikologi">
                    <span style="width: <?= esc_attr( (string) $progress ) ?>%"></span>
                </div>
                <div class="daw-recruitment__psychotest-summary-meta">
                    <span><?= esc_html( (string) $completed_count ) ?> dari <?= esc_html( (string) $test_count ) ?> tahap selesai</span>
                    <span><?= esc_html( (string) $progress ) ?>%</span>
                </div>
            </section>

            <section class="daw-recruitment__psychotest-card daw-recruitment__psychotest-alert">
                <div class="daw-recruitment__info-box">
                    <div class="daw-recruitment__info-box-icon" aria-hidden="true">i</div>
                    <div>
                        <strong>Sebelum memulai</strong>
                        <p><?= 0 < $test_count ? 'Gunakan perangkat yang nyaman, koneksi internet stabil, dan tempat yang tenang. Tes Pauli berdurasi ' . esc_html( $pauli_duration_label ) . '; DISC dan PAPI tidak dibatasi waktu dan hanya menampilkan pengingat.' : 'Tes online sedang tidak tersedia atau belum diaktifkan oleh HR. Silakan periksa kembali jadwal di Tracking Lamaran atau hubungi HR.' ?></p>
                    </div>
                </div>
            </section>

            <section class="daw-recruitment__psychotest-list" aria-label="Daftar tes psikologi">
                <?php foreach ( $tests as $test ) :
                    $complete = $test['complete'];
                    $active = $test['active'];
                    $unlocked = $test['unlocked'];
                    if ( $complete ) {
                        $status = 'Selesai';
                        $status_class = 'complete';
                        $status_detail = 'Tes ini sudah selesai dan tidak perlu dikerjakan kembali.';
                    } elseif ( $active ) {
                        $status = 'Sedang dikerjakan';
                        $status_class = 'active';
                        $status_detail = 'Pengerjaan sudah dimulai. Pilih Lanjutkan Tes untuk meneruskan.';
                    } elseif ( ! $preparation_complete ) {
                        $status = 'Persiapan diperlukan';
                        $status_class = 'preparation';
                        $status_detail = 'Selesaikan persiapan perangkat dan verifikasi identitas sebelum memulai tes.';
                    } elseif ( $unlocked ) {
                        $status = 'Siap dimulai';
                        $status_class = 'available';
                        $status_detail = 'Tes ini dapat dikerjakan sekarang. Pilih Mulai Tes untuk memulai.';
                    } elseif ( 'pauli' === $test['test'] && 0 === $pauli_duration ) {
                        $status = 'Belum tersedia';
                        $status_class = 'locked';
                        $status_detail = 'Bank soal Pauli belum siap. Hubungi HR untuk informasi lebih lanjut.';
                    } elseif ( in_array( $test['test'], [ 'disc', 'papi' ], true ) && ! $personality_ready ) {
                        $status = 'Belum tersedia';
                        $status_class = 'locked';
                        $status_detail = 'Bank soal kepribadian belum siap. Hubungi HR untuk informasi lebih lanjut.';
                    } else {
                        $status = 'Menunggu tahap sebelumnya';
                        $status_class = 'locked';
                        $status_detail = 'Selesaikan tes ' . ( 'pauli' === $test['test'] ? 'IQ' : 'Pauli' ) . ' terlebih dahulu untuk membuka tahap ini.';
                    }
                    $test_arguments = 'psych-personality' === $test['screen'] ? [ 'test' => $test['test'] ] : [];
                    $test_arguments['application_id'] = $application_id;
                    if ( $preparation_complete ) {
                        if ( ! $active ) {
                            $test_arguments['start'] = '1';
                        }
                        $test_url = recruitment_get_public_url( $test['screen'], $test_arguments );
                    } else {
                        $test_url = '';
                    }
                    ?>
                    <article class="daw-recruitment__psychotest-item <?= esc_attr( 'is-' . $status_class ) ?>">
                        <div class="daw-recruitment__psychotest-index"><?= esc_html( $test['number'] ) ?></div>
                        <div class="daw-recruitment__psychotest-body">
                            <div class="daw-recruitment__psychotest-row">
                                <h2><?= esc_html( $test['title'] ) ?></h2>
                                <span class="daw-recruitment__tag daw-recruitment__psychotest-tag--<?= esc_attr( $status_class ) ?>" aria-label="<?= esc_attr( 'Status tes: ' . $status ) ?>"><?= esc_html( $status ) ?></span>
                            </div>
                            <p class="daw-recruitment__psychotest-description"><?= esc_html( $test['description'] ) ?></p>
                            <p class="daw-recruitment__psychotest-status-detail"><?= esc_html( $status_detail ) ?></p>
                            <small><?= esc_html( $test['duration'] ) ?></small>
                        </div>
                        <?php if ( ! $complete && $unlocked && '' !== $test_url ) : ?>
                            <a class="daw-recruitment__button daw-recruitment__button--small" href="<?= esc_url( $test_url ) ?>"><?= esc_html( $active ? 'Lanjutkan Tes' : 'Mulai Tes' ) ?></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>

            <?php if ( ! $preparation_complete && 0 < $test_count ) : ?>
                <section class="daw-recruitment__psychotest-card daw-recruitment__psychotest-preparation-cta">
                    <div class="daw-recruitment__psychotest-preparation-content">
                        <strong class="daw-recruitment__psychotest-preparation-title">Persiapan Awal Diperlukan</strong>
                        <p class="daw-recruitment__psychotest-preparation-desc">Lengkapi pemeriksaan perangkat, kamera, persetujuan, dan verifikasi identitas sebelum memulai tes psikologi online.</p>
                    </div>
                    <div class="daw-recruitment__psychotest-preparation-action">
                        <a class="daw-recruitment__button" href="<?= esc_url( recruitment_get_public_url( 'psychotest-preparation', [ 'application_id' => $application_id, 'test' => $first_available_test ] ) ) ?>">Persiapan Assesment</a>
                    </div>
                </section>
            <?php endif; ?>

            <div class="daw-recruitment__psychotest-footer">
            </div>
        </div>
    </main>
    <?php require recruitment_get_plugin_path( 'public/components/footer.php' ); ?>
</div>
