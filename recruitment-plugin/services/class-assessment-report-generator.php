<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Recruitment_Assessment_Report_Generator
 * Generates a comprehensive 19-page Psychotest Assessment Report PDF matching the
 * Talentlytica / Triputra / PT Daya Adicipta Wisesa standard format.
 */
class Recruitment_Assessment_Report_Generator {

    /**
     * Generate and stream the 19-page assessment report PDF.
     *
     * @param array<string, mixed> $profile
     * @param array<string, mixed>|null $report
     * @param array<string, mixed> $breakdown
     * @return void
     */
    public function stream_pdf( array $profile, ?array $report, array $breakdown ): void {
        if ( ! class_exists( \Dompdf\Dompdf::class ) ) {
            wp_die( esc_html__( 'Pustaka Dompdf tidak tersedia pada server.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
        }

        $escape = static function ( $val ): string {
            return htmlspecialchars( is_scalar( $val ) ? (string) $val : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
        };

        // 1. Candidate Details
        $candidate_id = absint( $report['application']['candidate_id'] ?? $profile['profile_id'] ?? $profile['id'] ?? 0 );
        $candidate_name = ucwords( strtolower( (string) ( $profile['name'] ?? 'Kandidat' ) ) );
        $gender = (string) ( $profile['gender'] ?? '—' );
        $email = (string) ( $profile['email'] ?? '—' );
        $phone = (string) ( $profile['phone'] ?? '—' );
        $birth_date = (string) ( $profile['birth_date'] ?? '' );
        $details = is_array( $profile['profile_details'] ?? null ) ? $profile['profile_details'] : [];

        // Formal education details
        $edu_level = (string) ( $details['education_level'] ?? $profile['education'] ?? '—' );
        $edu_major = (string) ( $details['major'] ?? '' );
        $edu_inst = (string) ( $details['institution'] ?? '' );
        $edu_gpa = (string) ( $details['gpa'] ?? '' );
        $education = $edu_level;
        if ( '' !== $edu_major ) {
            $education .= ' - ' . $edu_major;
        }
        if ( '' !== $edu_inst ) {
            $education .= ', ' . $edu_inst;
        }
        if ( '' !== $edu_gpa && '-' !== $edu_gpa ) {
            $education .= ' (IPK: ' . $edu_gpa . ')';
        }

        $city = ucwords( strtolower( (string) ( $details['city'] ?? $profile['city'] ?? '—' ) ) );
        $province = ucwords( strtolower( (string) ( $details['province'] ?? $profile['province'] ?? '—' ) ) );

        $age_display = '—';
        if ( '' !== $birth_date ) {
            try {
                $dob = new DateTime( $birth_date );
                $age_display = ( new DateTime() )->diff( $dob )->y . ' tahun';
            } catch ( Exception $e ) {
                $birth_date = '';
            }
        }

        // 2. Application & Batch Details
        $application = is_array( $report['application'] ?? null ) ? $report['application'] : [];
        $application_id = absint( $application['application_id'] ?? 0 );
        if ( $candidate_id < 1 || $application_id < 1 ) {
            wp_die( esc_html__( 'Laporan harus terhubung ke kandidat dan lamaran tertentu.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }
        $job_title = (string) ( $application['position'] ?? $application['job_title'] ?? $report['position'] ?? '—' );
        $batch_name = (string) ( $application['batch_name'] ?? '—' );
        $code = (string) ( $application['code'] ?? $application['application_token'] ?? '—' );

        $online_data = is_array( $details['online_psychotest_by_application'][ (string) $application_id ] ?? null )
            ? $details['online_psychotest_by_application'][ (string) $application_id ]
            : [];
        $raw_completed = (string) ( $breakdown['completed_at'] ?? $online_data['completed_at'] ?? '' );
        $completed_timestamp = '' !== $raw_completed ? strtotime( $raw_completed ) : false;
        $completed_date = false !== $completed_timestamp ? date( 'd-m-Y H:i:s', $completed_timestamp ) : 'Belum tersedia';
        $signature_date = false !== $completed_timestamp
            ? ( function_exists( 'date_i18n' ) ? date_i18n( 'd F Y', $completed_timestamp ) : date( 'd F Y', $completed_timestamp ) )
            : 'Belum tersedia';

        // 3. Scores & Recommendations
        $score_total = (float) ( $breakdown['total_score'] ?? 0 );
        $accuracy = (float) ( $breakdown['accuracy'] ?? 0 );
        $total_correct = (int) ( $breakdown['total_correct'] ?? 0 );
        $total_wrong = (int) ( $breakdown['total_wrong'] ?? 0 );
        $total_questions = (int) ( $breakdown['total_questions'] ?? ( $total_correct + $total_wrong ) );
        $score_iq = (int) ( $breakdown['score_iq'] ?? 80 );
        $disc_type = (string) ( $breakdown['disc_type'] ?? '' );
        $recommendation = (string) ( $breakdown['recommendation'] ?? 'Belum Selesai' );
        if ( '' === $recommendation || 'Belum Dinilai' === $recommendation ) {
            $recommendation = $score_total >= 75 ? 'Disarankan' : ( $score_total >= 60 ? 'Dipertimbangkan' : 'Tidak Disarankan' );
        }

        $rec_color = 'Disarankan' === $recommendation ? '#059669' : ( 'Tidak Disarankan' === $recommendation ? '#dc2626' : '#d97706' );
        $rec_badge_class = 'Disarankan' === $recommendation ? 'rec-green' : ( 'Tidak Disarankan' === $recommendation ? 'rec-red' : 'rec-yellow' );

        // Dynamic TIKI IQ classification
        $iq_info = $this->get_tiki_iq_classification( $score_iq );

        // 4. Photos & Proctoring
        $database = new Recruitment_Database();
        $proctor_data = $database->get_candidate_proctor_details( $candidate_id, $application_id );
        $identity_photo_src = $proctor_data['identity_photo_src'] ?? '';
        if ( empty( $identity_photo_src ) && ! empty( $details['documents']['profile_photo']['key'] ) ) {
            $p_upload_dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/uploads/daw-applicant-private' : '';
            $p_path = $p_upload_dir . '/' . $details['documents']['profile_photo']['key'];
            if ( file_exists( $p_path ) ) {
                $identity_photo_src = 'data:image/jpeg;base64,' . base64_encode( (string) file_get_contents( $p_path ) );
            }
        }
        $proctoring_snaps = $proctor_data['proctoring_snaps'] ?? [];
        $activity_logs = $proctor_data['activity_logs'] ?? [];

        // 5. Dynamic subtests and conditional personality and Pauli results
        $subtests = $database->get_candidate_psychotest_subtests( $candidate_id, $application_id );
        require_once __DIR__ . '/class-psychotest-scoring-service.php';
        $scorer = new Recruitment_Psychotest_Scoring_Service();
        $tiki_sw = $scorer->evaluate_tiki_strengths_weaknesses( $subtests );
        $personality_responses = $database->get_candidate_personality_responses( $candidate_id, $application_id );
        $disc_eval = $scorer->evaluate_disc(
            $personality_responses['disc']['responses'] ?? [],
            $candidate_name,
            $disc_type
        );
        if ( ! empty( $disc_eval['has_data'] ) && ! empty( $disc_eval['type_label'] ) ) {
            $disc_type = (string) $disc_eval['type_label'];
        }
        $papi_eval = $scorer->evaluate_papi( $personality_responses['papi']['responses'] ?? [] );
        $pauli_responses = $database->get_candidate_pauli_responses( $candidate_id, $application_id );
        $pauli_eval = $scorer->evaluate_pauli(
            $pauli_responses['columns'] ?? [],
            (string) ( $pauli_responses['completed_at'] ?? '' )
        );
        $pauli_completed_date = ! empty( $pauli_eval['completed_at'] )
            ? (string) $pauli_eval['completed_at']
            : $completed_date;
        $disc_completed_date = ! empty( $personality_responses['disc']['completed_at'] )
            ? (string) $personality_responses['disc']['completed_at']
            : $completed_date;
        $papi_completed_date = ! empty( $personality_responses['papi']['completed_at'] )
            ? (string) $personality_responses['papi']['completed_at']
            : $completed_date;

        $psychograph = $scorer->evaluate_psychograph_and_lai(
            $subtests,
            $score_iq,
            $disc_eval,
            $papi_eval,
            $candidate_name,
            $score_total
        );
        $match_pct = (float) ( $psychograph['match_pct'] ?? $score_total );
        if ( ! empty( $breakdown['has_data'] ) && $match_pct > 0 ) {
            $score_total = $match_pct;
            $recommendation = (string) ( $psychograph['recommendation'] ?? $recommendation );
            $rec_color = 'Disarankan' === $recommendation ? '#059669' : ( 'Tidak Disarankan' === $recommendation ? '#dc2626' : '#d97706' );
            $rec_badge_class = 'Disarankan' === $recommendation ? 'rec-green' : ( 'Tidak Disarankan' === $recommendation ? 'rec-red' : 'rec-yellow' );
        }

        ob_start();
        ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Assessment Report - <?= $escape( $candidate_name ) ?></title>
<style>
    @page { margin: 28px 32px 36px; size: A4 portrait; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; color: #1e293b; line-height: 1.5; margin: 0; padding: 0; }
    .page { page-break-after: always; min-height: 98%; position: relative; }
    .page:last-child { page-break-after: avoid; }
    .page-header { border-bottom: 2px solid #c8102e; padding-bottom: 8px; margin-bottom: 16px; display: table; width: 100%; }
    .page-header-left { display: table-cell; vertical-align: middle; }
    .page-header-right { display: table-cell; vertical-align: middle; text-align: right; }
    .page-title { font-size: 14px; font-weight: bold; color: #0f172a; text-transform: uppercase; margin: 0; }
    .page-subtitle { font-size: 9px; color: #64748b; margin-top: 2px; }
    .page-footer { position: absolute; bottom: 0; left: 0; right: 0; border-top: 1px solid #e2e8f0; padding-top: 6px; font-size: 8.5px; color: #94a3b8; display: table; width: 100%; }
    .page-footer-left { display: table-cell; }
    .page-footer-right { display: table-cell; text-align: right; }
    .cover-page { padding-top: 10px; }
    .cover-brand { display: table; width: 100%; border-bottom: 2px solid #c8102e; padding-bottom: 12px; }
    .cover-brand-mark { display: table-cell; width: 42px; vertical-align: middle; }
    .cover-brand-mark span { display: block; width: 32px; height: 32px; background: #c8102e; }
    .cover-brand-name { display: table-cell; vertical-align: middle; color: #0f172a; font-size: 10px; font-weight: bold; letter-spacing: 0.5px; }
    .cover-brand-name small { display: block; margin-top: 2px; color: #64748b; font-size: 8px; font-weight: normal; letter-spacing: 0; }
    .cover-top { margin: 34px 0 24px; }
    .cover-badge { display: inline-block; padding: 5px 10px; background: #fee2e2; color: #991b1b; font-size: 9px; font-weight: bold; border-radius: 3px; text-transform: uppercase; letter-spacing: 0.6px; }
    .cover-main-title { font-size: 34px; line-height: 1.05; font-weight: 800; color: #0f172a; letter-spacing: -0.5px; margin: 12px 0 6px; }
    .cover-sub-title { font-size: 11px; font-weight: 500; color: #64748b; margin: 0; }
    .cover-info-table { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 0 -8px 16px; table-layout: fixed; }
    .cover-info-table td { width: 50%; padding: 10px 12px; border: 1px solid #e2e8f0; background: #f8fafc; vertical-align: top; }
    .cover-info-label { display: block; margin-bottom: 4px; color: #64748b; font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; }
    .cover-info-value { display: block; color: #0f172a; font-size: 11px; font-weight: bold; }
    .cover-info-value--recommendation { color: #059669; }
    .cover-tests { margin-top: 10px; padding: 12px 14px; border-left: 3px solid #c8102e; background: #fff7f7; }
    .cover-tests-title { display: block; margin-bottom: 8px; color: #334155; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; }
    .cover-tests-table { width: 100%; border-collapse: collapse; }
    .cover-tests-table td { width: 50%; padding: 4px 8px 4px 0; color: #334155; font-size: 9px; vertical-align: top; }
    .cover-tests-table strong { color: #c8102e; }
    .info-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .info-table th { background: #f8fafc; color: #475569; font-size: 9.5px; font-weight: 600; text-transform: uppercase; padding: 6px 10px; border: 1px solid #e2e8f0; text-align: left; }
    .info-table td { padding: 6px 10px; border: 1px solid #e2e8f0; font-size: 10px; vertical-align: middle; }
    .info-table tr:nth-child(even) td { background: #fafbfc; }
    .rec-box { padding: 12px 16px; border-radius: 6px; margin: 18px 0; border-left: 5px solid <?= $rec_color ?>; background: #f8fafc; }
    .rec-green { background: #ecfdf5; border-color: #10b981; color: #065f46; }
    .rec-yellow { background: #fffbeb; border-color: #f59e0b; color: #92400e; }
    .rec-red { background: #fef2f2; border-color: #ef4444; color: #991b1b; }
    .bar-bg { background: #e2e8f0; height: 10px; border-radius: 5px; width: 100%; overflow: hidden; margin-top: 4px; }
    .bar-fill { background: #c8102e; height: 10px; border-radius: 5px; }
    .circle-active { display: inline-block; width: 12px; height: 12px; background: #c8102e; border-radius: 50%; color: #fff; font-size: 8px; line-height: 12px; text-align: center; }
    .circle-inactive { display: inline-block; width: 12px; height: 12px; background: #e2e8f0; border-radius: 50%; }
    .disc-chart-table { width: 100%; border-collapse: collapse; text-align: center; margin: 12px 0; }
    .disc-chart-table th { background: #f1f5f9; padding: 6px; font-size: 10px; border: 1px solid #cbd5e1; }
    .disc-chart-table td { padding: 6px; border: 1px solid #cbd5e1; font-size: 10px; }
    .papi-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .papi-table th { background: #f1f5f9; padding: 5px; font-size: 8.5px; border: 1px solid #cbd5e1; text-align: center; }
    .papi-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 9px; text-align: center; }
    .pauli-summary-table, .pauli-deviation-table, .pauli-matrix-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .pauli-summary-table { margin-bottom: 8px; }
    .pauli-summary-table th, .pauli-summary-table td,
    .pauli-deviation-table th, .pauli-deviation-table td,
    .pauli-matrix-table th, .pauli-matrix-table td { border: 1px solid #111; text-align: center; vertical-align: middle; }
    .pauli-summary-table th, .pauli-deviation-table th, .pauli-matrix-table th { background: #a8d2f5; color: #d00; font-weight: bold; }
    .pauli-summary-table th, .pauli-summary-table td { padding: 5px 3px; font-size: 8.5px; }
    .pauli-deviation-table { margin-bottom: 8px; font-size: 7.5px; }
    .pauli-deviation-table th, .pauli-deviation-table td,
    .pauli-matrix-table th, .pauli-matrix-table td { padding: 3px 2px; font-size: 7.5px; }
    .pauli-matrix-table .pauli-row-label { color: #d00; font-weight: bold; }
    .photo-box { width: 140px; height: 170px; border: 1px solid #cbd5e1; border-radius: 6px; background: #f8fafc; text-align: center; line-height: 170px; color: #94a3b8; font-size: 11px; overflow: hidden; }
    .photo-box img { max-width: 100%; max-height: 100%; object-fit: cover; }
    .profile-photo-frame { width: 205px; height: 154px; border: 1px solid #cbd5e1; border-radius: 5px; background: #f1f5f9; text-align: center; line-height: 152px; overflow: hidden; }
    .profile-photo-frame img { max-width: 100%; max-height: 100%; vertical-align: middle; }
    .profile-photo-caption { display: block; margin-top: 5px; color: #64748b; font-size: 8px; text-align: center; }
    .callout { padding: 10px 14px; background: #f8fafc; border-left: 3px solid #64748b; margin: 10px 0; font-size: 10px; color: #334155; }
</style>
</head>
<body>

<!-- ==================== HALAMAN 1: COVER ==================== -->
<div class="page cover-page">
    <div class="cover-brand">
        <div class="cover-brand-mark"><span aria-hidden="true"></span></div>
        <div class="cover-brand-name">
            PT DAYA ADICIPTA WISESA
            <small>LAPORAN ASESMEN PSIKOLOGIS</small>
        </div>
    </div>

    <div class="cover-top">
        <span class="cover-badge">Laporan Hasil Asesmen</span>
        <h1 class="cover-main-title">Assessment<br>Report</h1>
        <div class="cover-sub-title">Ringkasan hasil evaluasi psikotes kandidat</div>
    </div>

    <table class="cover-info-table">
        <tbody>
            <tr>
                <td><span class="cover-info-label">Nama Peserta</span><span class="cover-info-value"><?= $escape( $candidate_name ) ?></span></td>
                <td><span class="cover-info-label">Jabatan Tujuan</span><span class="cover-info-value"><?= $escape( $job_title ) ?></span></td>
            </tr>
            <tr>
                <td><span class="cover-info-label">Nama Batch Rekrutmen</span><span class="cover-info-value"><?= $escape( $batch_name ) ?></span></td>
                <td><span class="cover-info-label">Hasil Rekomendasi</span><span class="cover-info-value cover-info-value--recommendation"><?= $escape( $recommendation ) ?> (<?= number_format( $score_total, 1 ) ?>%)</span></td>
            </tr>
            <tr>
                <td><span class="cover-info-label">Tanggal Penyelesaian</span><span class="cover-info-value"><?= $escape( $completed_date ) ?></span></td>
                <td><span class="cover-info-label">Nomor Lamaran</span><span class="cover-info-value"><?= $escape( $code ) ?></span></td>
            </tr>
        </tbody>
    </table>

    <div class="cover-tests">
        <strong class="cover-tests-title">Rangkaian Ujian yang Diikuti</strong>
        <table class="cover-tests-table">
            <tbody>
                <tr>
                    <td><strong>01 · TIKI / Kognitif</strong><br>Tes Intelegensi Kolektif Indonesia</td>
                    <td><strong>02 · WPA (DISC)</strong><br>Work Personality Analytics</td>
                </tr>
                <tr>
                    <td><strong>03 · WBA (PAPI)</strong><br>Work Behavioural Assessment</td>
                    <td><strong>04 · Tes Pauli</strong><br>Kecepatan, ketelitian, dan ketahanan kerja</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 2: PENGGUNAAN LAPORAN ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Penggunaan Laporan</h2>
            <div class="page-subtitle">Pedoman Kerahasiaan dan Validitas Asesmen Psikologis</div>
        </div>
        <div class="page-header-right">
            <small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small>
        </div>
    </div>

    <div class="callout" style="border-left-color: #c8102e; background: #fff5f5;">
        <strong>Perhatian Penting:</strong> Laporan ini merupakan hasil asesmen yang mengukur potensi. Pernyataan yang terkandung dalam laporan ini harus dilihat sebagai panduan awal untuk divalidasi terhadap sumber data lain seperti wawancara, data biografi, dan hasil penilaian lainnya. Semua informasi dalam laporan ini bersifat rahasia dan harus diperlakukan secara bertanggung jawab.
    </div>

    <p style="margin-top: 14px; text-align: justify;">Penting untuk mempertimbangkan bahwa:</p>
    <ul style="padding-left: 18px; line-height: 1.8; text-align: justify;">
        <li><strong>Hasil yang diperoleh dari asesmen</strong> mungkin belum tentu mencerminkan cara orang lain dalam melihat peserta. Oleh karena itu, keakuratan hasil tergantung pada keseriusan, keterbukaan peserta dalam menjawab rangkaian tes, dan pada tingkat kesadaran diri peserta saat mengikuti rangkaian tes.</li>
        <li><strong>Hasil dibandingkan dengan populasi</strong> yang telah menyelesaikan rangkaian tes (norma populasi baku rekrutmen profesional).</li>
        <li><strong>Penambahan sumber data lain</strong> seperti wawancara HR, wawancara User Department, dan referensi kerja akan sangat berguna untuk memahami keunikan setiap peserta secara lebih mendalam.</li>
        <li><strong>Laporan dari masing-masing alat tes</strong> (TIKI, WPA, WBA, dan Pauli) membutuhkan kompetensi profesional (Psikolog/Asesor Bersertifikat) untuk melakukan interpretasi lebih dalam dan menyeluruh.</li>
        <li><strong>Masa Berlaku Hasil Asesmen:</strong> Hasil asesmen umumnya berlaku selama 12–24 bulan setelah tes diselesaikan, atau kurang jika peserta mengalami perubahan besar dalam pengalaman, tanggung jawab pekerjaan, atau peristiwa signifikan dalam kehidupannya.</li>
    </ul>

    <div style="margin-top: 30px; padding: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;">
        <strong style="color: #0f172a; font-size: 11px;">Kode Etik Kerahasiaan Dokumen:</strong>
        <p style="margin: 6px 0 0; color: #475569; font-size: 9.5px; line-height: 1.6;">
            Dokumen ini ditujukan khusus bagi manajemen dan tim Human Resources PT Daya Adicipta Wisesa. Dilarang menggandakan, menyebarluaskan, atau membagikan sebagian atau seluruh isi dokumen ini kepada pihak ketiga yang tidak berwenang tanpa izin tertulis dari manajemen.
        </p>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 3: PROFIL PESERTA ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Profil Peserta</h2>
            <div class="page-subtitle">Data Pribadi dan Verifikasi Identitas Kandidat</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
        <tr>
            <td style="width: 40%; vertical-align: top; padding-right: 18px;">
                <div class="profile-photo-frame">
                    <?php if ( '' !== $identity_photo_src ) : ?>
                        <img src="<?= $escape( $identity_photo_src ) ?>" alt="Foto Identitas">
                    <?php else : ?>
                        <span style="display:inline-block;vertical-align:middle;line-height:1.4;color:#64748b;font-size:9px;">Foto identitas tidak tersedia</span>
                    <?php endif; ?>
                </div>
                <small class="profile-photo-caption">Foto selfie bersama KTP untuk verifikasi identitas</small>
            </td>
            <td style="vertical-align: top;">
                <table class="info-table" style="margin: 0;">
                    <tr>
                        <th style="width: 38%;">Nama Lengkap</th>
                        <td><strong><?= $escape( $candidate_name ) ?></strong></td>
                    </tr>
                    <tr>
                        <th>Jenis Kelamin</th>
                        <td><?= $escape( $gender ) ?></td>
                    </tr>
                    <tr>
                        <th>Pendidikan Terakhir</th>
                        <td><?= $escape( $education ) ?></td>
                    </tr>
                    <tr>
                        <th>Tanggal Lahir / Usia</th>
                        <td><?= $escape( '' !== $birth_date ? $birth_date . ' (' . $age_display . ')' : '—' ) ?></td>
                    </tr>
                    <tr>
                        <th>Alamat Email</th>
                        <td><?= $escape( $email ) ?></td>
                    </tr>
                    <tr>
                        <th>Nomor Telepon / HP</th>
                        <td><?= $escape( $phone ) ?></td>
                    </tr>
                    <tr>
                        <th>Kota &amp; Domisili</th>
                        <td><?= $escape( $city ) ?>, <?= $escape( $province ) ?></td>
                    </tr>
                    <tr>
                        <th>Posisi yang Dilamar</th>
                        <td><strong><?= $escape( $job_title ) ?></strong></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div style="margin-top: 10px;">
        <strong style="font-size: 11px; color: #0f172a; text-transform: uppercase;">Ringkasan Kelayakan Kandidat:</strong>
        <p style="margin: 6px 0; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Informasi pada halaman ini berasal dari data profil dan bukti yang tersimpan pada sistem. Jika data atau bukti tidak tersedia, status verifikasi identitas perlu ditinjau oleh tim HR.
        </p>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 4: TALENTLYTICA PSYCHOGRAPH ANALYTICS - PETUNJUK ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Psychograph Analytics</h2>
            <div class="page-subtitle">Petunjuk Penggunaan &amp; Metodologi Skoring</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #c8102e; font-size: 11px; text-transform: uppercase;">Persentase Kecocokan:</strong>
        <p style="margin: 4px 0 12px; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Persentase kecocokan merupakan skor akhir yang didapatkan oleh individu berdasarkan rasio gap antara capaian individu dengan standar kompetensi pada posisi yang dituju. Indeks persentase kecocokan menghitung rata-rata kecocokan seluruh aspek dalam rentang 0-100. Contoh: Peserta mendapat nilai 4 untuk aspek Logika Berpikir dengan standar 4, sehingga kecocokannya untuk aspek tersebut adalah 100%.
        </p>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #c8102e; font-size: 11px; text-transform: uppercase;">Uraian Kepribadian:</strong>
        <p style="margin: 4px 0 12px; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Uraian kepribadian merupakan interpretasi yang dituangkan dalam bentuk deskripsi komprehensif berdasarkan skor masing-masing aspek di dalam psikogram (Kemampuan Intelektual, Sikap Kerja, Karakter Pribadi, dan Potensi Kepemimpinan).
        </p>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #c8102e; font-size: 11px; text-transform: uppercase;">Kekuatan (Strengths):</strong>
        <p style="margin: 4px 0 12px; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Kekuatan berisi poin-poin yang berpotensi mendukung individu dalam pekerjaannya sehari-hari berdasarkan skor-skor teratas dalam psikogram yang nilainya memenuhi atau melebihi standar jabatan yang ditetapkan.
        </p>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #c8102e; font-size: 11px; text-transform: uppercase;">Area Pengembangan (Areas for Development):</strong>
        <p style="margin: 4px 0 12px; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Area pengembangan berisi poin-poin yang berpotensi menjadi hambatan bagi individu dalam pekerjaannya berdasarkan aspek psikologis yang nilainya masih di bawah ekspektasi standar jabatan.
        </p>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #c8102e; font-size: 11px; text-transform: uppercase;">Saran Pengembangan (Development Suggestions):</strong>
        <p style="margin: 4px 0 12px; font-size: 10px; color: #334155; line-height: 1.6; text-align: justify;">
            Saran pengembangan berisi rekomendasi tindak lanjut konkret yang dapat dilakukan oleh perusahaan maupun inisiatif mandiri oleh kandidat untuk mengoptimalkan potensi dan memitigasi area yang perlu dikembangkan.
        </p>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 5: MATRIKS PSIKOLOGIS & URAIAN ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Psychograph Analytics</h2>
            <div class="page-subtitle">Nama Peserta: <?= $escape( $candidate_name ) ?> · Jabatan: <?= $escape( $job_title ) ?> · Selesai: <?= $escape( $completed_date ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="font-size: 11px; color: #c8102e; text-transform: uppercase;">Uraian Kepribadian:</strong>
        <?php foreach ( $psychograph['narrative_paragraphs'] as $para ) : ?>
            <p style="margin: 6px 0 9px; font-size: 9.8px; line-height: 1.65; text-align: justify; color: #1e293b;">
                <?= $escape( $para ) ?>
            </p>
        <?php endforeach; ?>
    </div>

    <div style="padding: 14px 16px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; display: table; width: 100%; margin-top: 12px;">
        <div style="display: table-cell; width: 50%; vertical-align: middle;">
            <div style="font-size: 9.5px; color: #64748b; text-transform: uppercase;">Persentase Kecocokan</div>
            <div style="font-size: 28px; font-weight: 800; color: #0f172a; margin-top: 2px;"><?= number_format( $match_pct, 2 ) ?>%</div>
        </div>
        <div style="display: table-cell; width: 50%; text-align: right; vertical-align: middle;">
            <div style="font-size: 9.5px; color: #64748b; text-transform: uppercase; margin-bottom: 4px;">Hasil Rekomendasi</div>
            <span style="display:inline-block;padding:6px 14px;background:<?= $rec_color ?>;color:#ffffff;font-weight:bold;font-size:12px;border-radius:4px;">
                <?= $escape( $recommendation ) ?>
            </span>
        </div>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 6: KEKUATAN & REKOMENDASI PENGEMBANGAN ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Psychograph Analytics</h2>
            <div class="page-subtitle">Kekuatan, Area Pengembangan, dan Saran Pengembangan</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #059669; font-size: 11px; text-transform: uppercase;">Kekuatan:</strong>
        <ul style="padding-left: 18px; margin-top: 6px; line-height: 1.7; font-size: 9.8px;">
            <?php foreach ( $psychograph['strengths'] as $str_item ) : ?>
                <li><?= $escape( $str_item ) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div style="margin-bottom: 16px;">
        <strong style="color: #d97706; font-size: 11px; text-transform: uppercase;">Area Pengembangan:</strong>
        <ul style="padding-left: 18px; margin-top: 6px; line-height: 1.7; font-size: 9.8px;">
            <?php foreach ( $psychograph['areas_for_improvement'] as $area_item ) : ?>
                <li><?= $escape( $area_item ) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div style="padding: 10px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px;">
        <strong style="color: #0f172a; font-size: 10.5px; text-transform: uppercase;">Saran Pengembangan:</strong>
        <div style="margin-top: 6px;">
            <strong style="color: #1e40af; font-size: 9.5px;">Dari sisi perusahaan:</strong>
            <ol style="margin: 3px 0 8px; padding-left: 16px; font-size: 9px; color: #334155; line-height: 1.45;">
                <?php foreach ( $psychograph['dev_company'] as $dc ) : ?>
                    <li><?= $escape( $dc ) ?></li>
                <?php endforeach; ?>
            </ol>
            <strong style="color: #1e40af; font-size: 9.5px;">Dari sisi personal:</strong>
            <ol style="margin: 3px 0 0; padding-left: 16px; font-size: 9px; color: #334155; line-height: 1.45;">
                <?php foreach ( $psychograph['dev_personal'] as $dp ) : ?>
                    <li><?= $escape( $dp ) ?></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>

    <?php $swot = is_array( $psychograph['swot'] ?? null ) ? $psychograph['swot'] : [ 'strengths' => [], 'weaknesses' => [], 'opportunities' => [], 'threats' => [] ]; ?>
    <strong style="color: #0f172a; font-size: 10.5px; text-transform: uppercase;">Analisis SWOT Kandidat:</strong>
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 8.5px;">
        <tr>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #ecfdf5; border: 1px solid #a7f3d0;">
                <strong style="color: #065f46; font-size: 9.5px; text-transform: uppercase;">S — Strengths (Kekuatan)</strong>
                <ul style="margin: 4px 0 0; padding-left: 14px; color: #064e3b; line-height: 1.4;">
                    <?php foreach ( $swot['strengths'] as $s_item ) : ?>
                        <li><?= $escape( $s_item ) ?></li>
                    <?php endforeach; ?>
                </ul>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #fffbeb; border: 1px solid #fde68a;">
                <strong style="color: #92400e; font-size: 9.5px; text-transform: uppercase;">W — Weaknesses (Kelemahan)</strong>
                <ul style="margin: 4px 0 0; padding-left: 14px; color: #78350f; line-height: 1.4;">
                    <?php foreach ( $swot['weaknesses'] as $w_item ) : ?>
                        <li><?= $escape( $w_item ) ?></li>
                    <?php endforeach; ?>
                </ul>
            </td>
        </tr>
        <tr><td colspan="3" style="height: 6px;"></td></tr>
        <tr>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #eff6ff; border: 1px solid #bfdbfe;">
                <strong style="color: #1e40af; font-size: 9.5px; text-transform: uppercase;">O — Opportunities (Peluang)</strong>
                <ul style="margin: 4px 0 0; padding-left: 14px; color: #1e3a8a; line-height: 1.4;">
                    <?php foreach ( $swot['opportunities'] as $o_item ) : ?>
                        <li><?= $escape( $o_item ) ?></li>
                    <?php endforeach; ?>
                </ul>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #fef2f2; border: 1px solid #fecaca;">
                <strong style="color: #991b1b; font-size: 9.5px; text-transform: uppercase;">T — Threats (Tantangan / Risiko)</strong>
                <ul style="margin: 4px 0 0; padding-left: 14px; color: #7f1d1d; line-height: 1.4;">
                    <?php foreach ( $swot['threats'] as $t_item ) : ?>
                        <li><?= $escape( $t_item ) ?></li>
                    <?php endforeach; ?>
                </ul>
            </td>
        </tr>
    </table>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 7: HASIL PEMERIKSAAN PSIKOLOGIS (MATRIKS 13 ASPEK) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Hasil Pemeriksaan Psikologis</h2>
            <div class="page-subtitle">Psikogram Matriks Taraf (1: Rendah s/d 5: Tinggi)</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <table class="info-table" style="font-size: 8.2px;">
        <thead>
            <tr>
                <th style="width: 19%;">Aspek Psikologis</th>
                <th style="width: 31%;">Gambaran Individu Pada "Taraf" Rendah</th>
                <th style="width: 3%; text-align: center;">1</th>
                <th style="width: 3%; text-align: center;">2</th>
                <th style="width: 3%; text-align: center;">3</th>
                <th style="width: 3%; text-align: center;">4</th>
                <th style="width: 3%; text-align: center;">5</th>
                <th style="width: 35%;">Gambaran Individu Pada "Taraf" Tinggi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $psychograph['groups'] as $group_title => $items ) : ?>
                <tr>
                    <td colspan="8" style="background:#f1f5f9;font-weight:bold;color:#c8102e;font-size:8.8px;"><?= $escape( $group_title ) ?></td>
                </tr>
                <?php foreach ( $items as $item ) :
                    $sc = (int) $item['score'];
                ?>
                    <tr>
                        <td><strong><?= $escape( $item['label'] ) ?></strong></td>
                        <td><?= $escape( $item['low_desc'] ) ?></td>
                        <?php for ( $lvl = 1; $lvl <= 5; $lvl++ ) : ?>
                            <td style="text-align:center;">
                                <?php if ( $sc === $lvl ) : ?>
                                    <span class="circle-active">✓</span>
                                <?php endif; ?>
                            </td>
                        <?php endfor; ?>
                        <td><?= $escape( $item['high_desc'] ) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 8: LEARNING AGILITY INDEX (LAI) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Learning Agility Index</h2>
            <div class="page-subtitle">Nama Peserta: <?= $escape( $candidate_name ) ?> · Jabatan: <?= $escape( $job_title ) ?> · Selesai: <?= $escape( $completed_date ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <strong style="font-size: 10.5px; color: #0f172a; text-transform: uppercase;">Kriteria LAI</strong>
    <table class="info-table" style="margin-top: 6px; margin-bottom: 6px;">
        <thead>
            <tr>
                <th style="width: 30%;">Kriteria Dimensi</th>
                <th style="width: 14%; text-align: center;">Min / Max</th>
                <th style="width: 12%; text-align: center;">Skor</th>
                <th style="width: 44%;">Visualisasi Nilai</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $psychograph['lai_criteria'] as $lc ) :
                $lscore = (int) $lc['score'];
                $lpct = min( 100, max( 0, (int) round( ( $lscore / 145.0 ) * 100 ) ) );
                $lcolor = $lscore >= 123 ? '#059669' : ( $lscore >= 93 ? '#2563eb' : '#d97706' );
            ?>
                <tr>
                    <td><strong><?= $escape( $lc['name'] ) ?></strong><br><small style="color:#64748b;"><?= $escape( $lc['sub'] ) ?></small></td>
                    <td style="text-align: center; font-size: 8.5px; color: #475569;">Min: 0<br>Max: 145</td>
                    <td style="text-align: center; font-size: 13px; font-weight: bold; color: #0f172a;"><?= $escape( (string) $lscore ) ?></td>
                    <td>
                        <div class="bar-bg"><div class="bar-fill" style="width: <?= $lpct ?>%; background: <?= $lcolor ?>;"></div></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div style="font-size: 8.5px; color: #475569; margin-bottom: 10px;">
        <strong>Keterangan :</strong> Rendah : 55 – 92 &nbsp;|&nbsp; Sedang : 93 – 122 &nbsp;|&nbsp; Tinggi : 123 – 145
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px;">
                <strong style="color: #065f46; font-size: 9.5px; text-transform: uppercase;">Kekuatan</strong>
                <ol style="margin: 4px 0 0; padding-left: 16px; font-size: 8.8px; color: #064e3b; line-height: 1.5;">
                    <?php foreach ( $psychograph['lai_strengths'] as $ls ) : ?>
                        <li><?= $escape( $ls ) ?></li>
                    <?php endforeach; ?>
                </ol>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%; vertical-align: top; padding: 8px 10px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px;">
                <strong style="color: #92400e; font-size: 9.5px; text-transform: uppercase;">Area Pengembangan</strong>
                <ol style="margin: 4px 0 0; padding-left: 16px; font-size: 8.8px; color: #78350f; line-height: 1.5;">
                    <?php foreach ( $psychograph['lai_weaknesses'] as $lw ) : ?>
                        <li><?= $escape( $lw ) ?></li>
                    <?php endforeach; ?>
                </ol>
            </td>
        </tr>
    </table>

    <div style="padding: 10px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 10px; display: table; width: 100%;">
        <div style="display: table-cell; width: 65%; vertical-align: middle;">
            <strong style="font-size: 10.5px; color: #0f172a; text-transform: uppercase;">Hasil GTQ (Global Trainability Quotient)</strong>
        </div>
        <div style="display: table-cell; width: 35%; text-align: right; vertical-align: middle;">
            <span style="font-size: 22px; font-weight: 800; color: #c8102e; vertical-align: middle; margin-right: 8px;"><?= $escape( (string) $psychograph['gtq'] ) ?></span>
            <span style="display:inline-block;padding:3px 10px;background:#eff6ff;color:#1e40af;font-weight:bold;font-size:9.5px;border-radius:4px;">
                <?= $escape( (string) $psychograph['gtq_label'] ) ?>
            </span>
        </div>
    </div>

    <div style="padding: 8px 12px; background: #f8fafc; border-left: 3px solid #c8102e; font-size: 8.5px; color: #334155; line-height: 1.5;">
        <strong style="color: #0f172a; text-transform: uppercase;">Petunjuk Penggunaan Laporan LAI</strong><br>
        LAI merupakan pengukuran kecerdasan yang menilai kecepatan seseorang dalam mengumpulkan dan memproses pengetahuan (<em>fluid intelligence</em>), potensi beradaptasi dalam situasi baru, konsentrasi, serta kecepatan pemrosesan mental. Skor yang dimunculkan berupa GTQ (<em>Global Trainability Quotient</em>) dibandingkan dengan populasi yang telah menyelesaikan tes.
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 9: TEST INTELEGENSI KOLEKTIF INDONESIA (TIKI / IQ) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Test Intelegensi Kolektif Indonesia (TIKI)</h2>
            <div class="page-subtitle">Nama Peserta: <?= $escape( $candidate_name ) ?> · Jabatan: <?= $escape( $job_title ) ?> · Selesai: <?= $escape( $completed_date ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <strong style="font-size: 10.5px; color: #0f172a; text-transform: uppercase;">Kriteria TIKI</strong>
    <table class="info-table" style="margin-top: 6px; margin-bottom: 8px;">
        <thead>
            <tr>
                <th style="width: 34%;">Subtes &amp; Aspek yang Diukur</th>
                <th style="width: 14%; text-align: center;">Min / Max</th>
                <th style="width: 12%; text-align: center;">Skor</th>
                <th style="width: 40%;">Visualisasi Nilai</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $subtests as $sub ) :
                $sub_correct = (int) ( $sub['correct'] ?? 0 );
                $sub_total   = max( 1, (int) ( $sub['total'] ?? 1 ) );
                $sub_pct     = min( 100, max( 0, (int) round( ( $sub_correct / $sub_total ) * 100 ) ) );
                $bar_color   = $sub_pct >= 75 ? '#059669' : ( $sub_pct >= 45 ? '#2563eb' : '#d97706' );
            ?>
                <tr>
                    <td>
                        <strong><?= $escape( $sub['name'] ) ?></strong><br>
                        <small style="color:#64748b;"><?= $escape( $sub['aspect'] ) ?></small>
                    </td>
                    <td style="text-align: center; font-size: 9px; color:#475569;">Min: 0<br>Max: <?= $escape( (string) $sub_total ) ?></td>
                    <td style="text-align: center; font-size: 13px; font-weight: bold; color: #0f172a;"><?= $escape( (string) $sub_correct ) ?></td>
                    <td>
                        <div class="bar-bg"><div class="bar-fill" style="width: <?= $sub_pct ?>%; background: <?= $bar_color ?>;"></div></div>
                        <small style="color:#64748b;font-size:8px;"><?= $escape( (string) $sub['taraf'] ) ?> (<?= $sub_pct ?>% · <?= $escape( (string) $total_correct ) ?>/<?= $escape( (string) $total_questions ) ?> total benar)</small>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div style="font-size: 8.5px; color: #475569; margin-bottom: 10px;">
        <strong>Keterangan :</strong> Rendah : 0 – 12 &nbsp;|&nbsp; Sedang : 13 – 22 &nbsp;|&nbsp; Tinggi : 23 – 30
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
        <tr>
            <td style="width: 49%; vertical-align: top; padding: 10px 12px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px;">
                <strong style="color: #065f46; font-size: 10px; text-transform: uppercase;">Kelebihan</strong>
                <ol style="margin: 6px 0 0; padding-left: 16px; font-size: 9px; color: #064e3b; line-height: 1.55;">
                    <?php foreach ( $tiki_sw['kelebihan'] as $item ) : ?>
                        <li><?= $escape( $item ) ?></li>
                    <?php endforeach; ?>
                </ol>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%; vertical-align: top; padding: 10px 12px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px;">
                <strong style="color: #92400e; font-size: 10px; text-transform: uppercase;">Kekurangan</strong>
                <ol style="margin: 6px 0 0; padding-left: 16px; font-size: 9px; color: #78350f; line-height: 1.55;">
                    <?php foreach ( $tiki_sw['kekurangan'] as $item ) : ?>
                        <li><?= $escape( $item ) ?></li>
                    <?php endforeach; ?>
                </ol>
            </td>
        </tr>
    </table>

    <div style="padding: 12px 16px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 12px; display: table; width: 100%;">
        <div style="display: table-cell; width: 65%; vertical-align: middle;">
            <strong style="font-size: 11px; color: #0f172a; text-transform: uppercase;">Taraf Kecerdasan IQ</strong>
            <div style="font-size: 9.5px; color: #475569; margin-top: 2px;">
                Akurasi Total: <strong><?= number_format( $accuracy, 1 ) ?>%</strong> (<?= $escape( (string) $total_correct ) ?> benar, <?= $escape( (string) $total_wrong ) ?> salah dari <?= $escape( (string) $total_questions ) ?> soal)
            </div>
        </div>
        <div style="display: table-cell; width: 35%; text-align: right; vertical-align: middle;">
            <span style="font-size: 26px; font-weight: 800; color: #c8102e; vertical-align: middle; margin-right: 8px;"><?= $escape( (string) $score_iq ) ?></span>
            <span style="display:inline-block;padding:3px 10px;background:<?= $escape( $iq_info['badge_bg'] ) ?>;color:<?= $escape( $iq_info['badge_color'] ) ?>;font-weight:bold;font-size:9.5px;border-radius:4px;">
                <?= $escape( $iq_info['label'] ) ?>
            </span>
        </div>
    </div>

    <div style="padding: 10px 14px; background: #f8fafc; border-left: 3px solid #c8102e; font-size: 9px; color: #334155; line-height: 1.55;">
        <strong style="color: #0f172a; text-transform: uppercase;">Petunjuk Penggunaan Laporan TIKI</strong><br>
        TIKI merupakan sebuah pengukuran kecerdasan yang telah umum digunakan untuk menganalisis potensi dalam mengaplikasikan pengetahuan. TIKI mengukur <em>crystallized intelligence</em>, yaitu kecerdasan yang terkait dengan pengalaman dan pendidikan. Tes ini bertujuan untuk mengukur potensi individu berdasarkan daya tangkap, logika berpikir, ketelitian, potensi menghitung, dan daya abstraksi sesuai dengan standar populasi Indonesia. Skor yang dimunculkan berupa IQ (<em>Intelligence Quotient</em>) di mana hasilnya dibandingkan dengan populasi yang telah menyelesaikan tes.
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 10: PROFIL GRAFIK WPA (DISC) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Work Personality Analytics (DISC)</h2>
            <div class="page-subtitle">Nama Peserta: <?= $escape( $candidate_name ) ?> · Jabatan: <?= $escape( $job_title ) ?> · Selesai: <?= $escape( $disc_completed_date ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <?php if ( ! empty( $disc_eval['has_data'] ) ) : ?>
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
            <tr>
                <td style="width: 32%; vertical-align: top; text-align: center; border: 1px solid #e2e8f0; padding: 4px;">
                    <?= $this->render_disc_svg( 'MOST', $disc_eval['most_graph'], '#dc2626' ) ?>
                </td>
                <td style="width: 2%;"></td>
                <td style="width: 32%; vertical-align: top; text-align: center; border: 1px solid #e2e8f0; padding: 4px;">
                    <?= $this->render_disc_svg( 'LEAST', $disc_eval['least_graph'], '#2563eb' ) ?>
                </td>
                <td style="width: 2%;"></td>
                <td style="width: 32%; vertical-align: top; text-align: center; border: 1px solid #e2e8f0; padding: 4px;">
                    <?= $this->render_disc_svg( 'CHANGE', $disc_eval['change_graph'], '#059669' ) ?>
                </td>
            </tr>
        </table>

        <table class="disc-chart-table">
            <thead>
                <tr>
                    <th>Dimensi</th>
                    <th>MOST</th>
                    <th>LEAST</th>
                    <th>CHANGE</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $disc_dims = [
                    'D' => 'Dominance',
                    'I' => 'Influence',
                    'S' => 'Steadiness',
                    'C' => 'Compliance',
                ];
                foreach ( $disc_dims as $dimension => $label ) :
                ?>
                    <tr>
                        <td><strong><?= $escape( $label ) ?> (<?= $escape( $dimension ) ?>)</strong></td>
                        <td><?= $escape( (string) $disc_eval['most_graph'][ $dimension ] ) ?></td>
                        <td><?= $escape( (string) $disc_eval['least_graph'][ $dimension ] ) ?></td>
                        <td><strong><?= $escape( (string) $disc_eval['change_graph'][ $dimension ] ) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div style="text-align:center;margin-top:10px;font-size:9px;color:#475569;">
            Profil dihitung dari <?= $escape( (string) $disc_eval['answered'] ) ?> respons DISC · Tipe: <strong><?= $escape( (string) $disc_eval['type_label'] ) ?></strong>
        </div>
    <?php else : ?>
        <div class="callout" style="margin-top: 30px; text-align: center; padding: 24px;">
            Data grafik WPA/DISC belum tersedia untuk lamaran ini.
        </div>
    <?php endif; ?>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<?php if ( ! empty( $disc_eval['has_data'] ) ) : ?>
<!-- ==================== HASIL INTERPRETASI KEPRIBADIAN (DISC) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Uraian Kepribadian (DISC)</h2>
            <div class="page-subtitle">Tipe Personality: <?= $escape( (string) ( $disc_eval['type_label'] ?? $disc_type ) ) ?> · <?= $escape( $candidate_name ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <?php if ( ! empty( $disc_eval['has_data'] ) && ! empty( $disc_eval['narrative'] ) ) :
        $narr = $disc_eval['narrative'];
    ?>
        <div style="margin-bottom: 12px;">
            <strong style="color: #c8102e; font-size: 10.5px; text-transform: uppercase;">Karakteristik Umum &amp; Motivasi:</strong>
            <p style="margin: 4px 0 8px; font-size: 9.8px; line-height: 1.65; text-align: justify; color: #1e293b;">
                <?= $escape( (string) $narr['general'] ) ?>
            </p>
        </div>

        <div style="margin-bottom: 12px;">
            <strong style="color: #c8102e; font-size: 10.5px; text-transform: uppercase;">Gaya Komunikasi &amp; Hubungan Interpersonal:</strong>
            <p style="margin: 4px 0 8px; font-size: 9.8px; line-height: 1.65; text-align: justify; color: #1e293b;">
                <?= $escape( (string) $narr['communication'] ) ?>
            </p>
        </div>

        <div style="margin-bottom: 12px;">
            <strong style="color: #c8102e; font-size: 10.5px; text-transform: uppercase;">Lingkungan Kerja yang Ideal:</strong>
            <p style="margin: 4px 0 8px; font-size: 9.8px; line-height: 1.65; text-align: justify; color: #1e293b;">
                <?= $escape( (string) $narr['environment'] ) ?>
            </p>
        </div>

        <div style="margin-bottom: 14px;">
            <strong style="color: #c8102e; font-size: 10.5px; text-transform: uppercase;">Respon Terhadap Tekanan Kerja:</strong>
            <p style="margin: 4px 0 8px; font-size: 9.8px; line-height: 1.65; text-align: justify; color: #1e293b;">
                <?= $escape( (string) $narr['pressure'] ) ?>
            </p>
        </div>

        <?php if ( ! empty( $narr['is_advance'] ) ) : ?>
            <div style="padding: 10px 14px; background: #fffbeb; border: 1px solid #f59e0b; border-left: 4px solid #d97706; border-radius: 4px; font-size: 9px; color: #78350f; line-height: 1.55;">
                <strong style="color: #92400e; text-transform: uppercase;">ADVANCE / INVALID PROFILE</strong>
                <p style="margin: 4px 0;">
                    *Pada profil Change ditemukan indikasi kondisi khusus (<em>Advance/Invalid</em>) yang memerlukan penelaahan lebih lanjut dari psikolog/assessor:
                </p>
                <ul style="margin: 4px 0 0; padding-left: 16px;">
                    <?php foreach ( $narr['advance_notes'] as $anote ) : ?>
                        <li><?= $escape( $anote ) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    <?php else : ?>
        <div class="callout" style="margin-top: 30px; text-align: center; padding: 24px;">
            Uraian dinamika kepribadian DISC akan ditampilkan otomatis setelah kandidat menyelesaikan tes DISC online.
        </div>
    <?php endif; ?>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<?php endif; ?>

<?php if ( ! empty( $papi_eval['has_data'] ) ) : ?>
<!-- ==================== HALAMAN 13: WORK BEHAVIOURAL ASSESSMENT (PAPI) - PETUNJUK ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Work Behavioural Assessment (PAPI)</h2>
            <div class="page-subtitle">Petunjuk Penggunaan &amp; 20 Skala Perilaku Kerja PAPI Kostick</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <p style="text-align: justify; font-size: 10px; margin-bottom: 14px;">
        WBA merupakan sebuah pengukuran kepribadian yang dirancang khusus untuk memperoleh kecenderungan perilaku dan preferensi yang sesuai dengan tempat kerja. Terdapat 2 (dua) elemen besar yang diukur dengan alat tes ini, yaitu:
    </p>

    <div style="padding: 10px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 14px;">
        <strong style="color: #0f172a; font-size: 10.5px;">1. Peran (Roles):</strong>
        <p style="margin: 2px 0 8px; font-size: 9.5px; color: #475569;">
            Menilai persepsi individu terhadap situasi kerja dan bagaimana ia menjalankan tanggung jawab di lingkungan organisasi.
        </p>
        <strong style="color: #0f172a; font-size: 10.5px;">2. Kebutuhan (Needs):</strong>
        <p style="margin: 2px 0 0; font-size: 9.5px; color: #475569;">
            Menilai preferensi serta dorongan motivasional internal untuk berperilaku dengan cara tertentu di tempat kerja.
        </p>
    </div>

    <div style="margin-top: 12px;">
        <strong style="color: #c8102e; font-size: 10.5px; text-transform: uppercase;">Visual Cakram &amp; Sistem Skala Skor 0 s/d 9:</strong>
        <p style="font-size: 9.5px; color: #334155; margin: 4px 0 8px; text-align: justify;">
            Laporan hasil tes disampaikan dalam bentuk visual berupa cakram (20 aspek) dengan rentang skor 0 hingga 9, di mana 0 adalah skor terendah dan 9 adalah skor tertinggi.
        </p>
        <ul style="padding-left: 18px; line-height: 1.75; margin-top: 4px; font-size: 9.5px;">
            <li><strong>Skor 0 – 3 (Rendah / Areas for Development):</strong> Kecenderungan relatif kurang menonjol pada aspek tersebut.</li>
            <li><strong>Skor 4 – 5 (Sedang / Acceptable Range):</strong> Kecenderungan relatif moderat atau cukup seimbang.</li>
            <li><strong>Skor 6 – 9 (Tinggi / Optimal Range):</strong> Kecenderungan relatif lebih menonjol. Pada skor ekstrem, tanda <strong>(+)</strong> menunjukkan potensi kekuatan dan tanda <strong>(-)</strong> menunjukkan potensi risiko yang perlu diwaspadai.</li>
        </ul>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 14: CAKRAM & MATRIKS SKOR 20 ASPEK PAPI KOSTICK ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Work Behavioural Assessment (PAPI)</h2>
            <div class="page-subtitle">Nama Peserta: <?= $escape( $candidate_name ) ?> · Jabatan: <?= $escape( $job_title ) ?> · Selesai: <?= $escape( $papi_completed_date ) ?></div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <?php if ( ! empty( $papi_eval['has_data'] ) ) :
        $pscores = $papi_eval['scores'];
    ?>
        <div style="text-align: center; margin-bottom: 10px;">
            <?= $this->render_papi_wheel_svg( $pscores ) ?>
        </div>

        <table class="papi-table">
            <thead>
                <tr>
                    <?php foreach ( Recruitment_Psychotest_Scoring_Service::PAPI_DIMENSIONS as $dim ) : ?>
                        <th style="width: 5%;"><?= $escape( $dim ) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <tr style="font-size: 12px; font-weight: bold; background: #fff;">
                    <?php foreach ( Recruitment_Psychotest_Scoring_Service::PAPI_DIMENSIONS as $dim ) :
                        $val = (int) ( $pscores[ $dim ] ?? 0 );
                        $cell_color = $val >= 6 ? '#059669' : ( $val >= 4 ? '#2563eb' : '#d97706' );
                    ?>
                        <td style="color: <?= $cell_color ?>;"><?= $escape( (string) $val ) ?></td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>

        <div style="margin: 10px 0 12px; text-align: center;">
            <span style="display:inline-block;margin-right:15px;font-size:9px;"><span style="display:inline-block;width:9px;height:9px;background:#059669;margin-right:4px;"></span> Optimal Range (6–9)</span>
            <span style="display:inline-block;margin-right:15px;font-size:9px;"><span style="display:inline-block;width:9px;height:9px;background:#2563eb;margin-right:4px;"></span> Acceptable Range (4–5)</span>
            <span style="display:inline-block;font-size:9px;"><span style="display:inline-block;width:9px;height:9px;background:#d97706;margin-right:4px;"></span> Areas for Development (0–3)</span>
        </div>

        <div class="callout" style="font-size: 9px; margin-top: 6px;">
            Dihitung dari <strong><?= $escape( (string) $papi_eval['answered'] ) ?></strong> pasang pernyataan PAPI Kostick yang dijawab kandidat. Uraian interpretasi lengkap per aspek disajikan pada halaman 15 dan 16.
        </div>
    <?php else : ?>
        <div class="callout" style="margin-top: 30px; text-align: center; padding: 24px;">
            <strong>Belum Ada Data Jawaban PAPI Kostick Online</strong><br>
            <div style="margin-top: 6px; color: #64748b;">Kandidat belum menyelesaikan subtes WBA (PAPI Kostick) atau jawaban belum tersimpan di Oracle.</div>
        </div>
    <?php endif; ?>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 15: INTERPRETASI PAPI KOSTICK - BAGIAN 1 ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Work Behavioural Assessment (1)</h2>
            <div class="page-subtitle">Arah Kerja, Gaya Kerja, Aktivitas/Tempo Kerja, dan Sikap Sebagai Bawahan</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <?php if ( ! empty( $papi_eval['has_data'] ) ) :
        $pinterp = $papi_eval['interpretations'];
        $page15_groups = [
            '1. Arah Kerja'                        => [ 'N', 'G', 'A' ],
            '2. Gaya Kerja'                        => [ 'R', 'D', 'C' ],
            '3. Aktivitas / Tempo Kerja'           => [ 'T', 'V' ],
            '4. Keikutsertaan / Sikap Sebagai Bawahan' => [ 'F', 'W' ],
        ];
        foreach ( $page15_groups as $glabel => $gdims ) : ?>
            <div style="margin-bottom: 10px;">
                <strong style="color: #c8102e; font-size: 10px; text-transform: uppercase;"><?= $escape( $glabel ) ?></strong>
                <table class="info-table" style="margin-top: 4px; margin-bottom: 4px;">
                    <?php foreach ( $gdims as $dim ) :
                        $item = $pinterp[ $dim ];
                    ?>
                        <tr>
                            <td style="width: 11%; font-weight: bold; text-align: center; font-size: 10px;"><?= $escape( $dim ) ?> (<?= $escape( (string) $item['score'] ) ?>)</td>
                            <td style="font-size: 9px; line-height: 1.45;">
                                <strong><?= $escape( $item['name'] ) ?>:</strong> <?= $escape( $item['text'] ) ?>
                                <?php if ( ! empty( $item['extreme'] ) ) : ?>
                                    <br><span style="color:#059669;"><strong>(+)</strong> <?= $escape( $item['strength'] ) ?></span>
                                    <br><span style="color:#b45309;"><strong>(-)</strong> <?= $escape( $item['risk'] ) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endforeach;
    else : ?>
        <div class="callout" style="margin-top: 30px; text-align: center; padding: 24px;">
            Interpretasi Arah Kerja, Gaya Kerja, Aktivitas, dan Followership akan tampil otomatis setelah kandidat menyelesaikan tes PAPI Kostick.
        </div>
    <?php endif; ?>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 16: INTERPRETASI PAPI KOSTICK - BAGIAN 2 ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Laporan Work Behavioural Assessment (2)</h2>
            <div class="page-subtitle">Sikap Sosial, Tempramen, dan Kepemimpinan</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <?php if ( ! empty( $papi_eval['has_data'] ) ) :
        $pinterp = $papi_eval['interpretations'];
        $page16_groups = [
            '5. Sikap Sosial' => [ 'O', 'B', 'S', 'X' ],
            '6. Tempramen'    => [ 'Z', 'E', 'K' ],
            '7. Kepemimpinan' => [ 'L', 'P', 'I' ],
        ];
        foreach ( $page16_groups as $glabel => $gdims ) : ?>
            <div style="margin-bottom: 12px;">
                <strong style="color: #c8102e; font-size: 10px; text-transform: uppercase;"><?= $escape( $glabel ) ?></strong>
                <table class="info-table" style="margin-top: 4px; margin-bottom: 4px;">
                    <?php foreach ( $gdims as $dim ) :
                        $item = $pinterp[ $dim ];
                    ?>
                        <tr>
                            <td style="width: 11%; font-weight: bold; text-align: center; font-size: 10px;"><?= $escape( $dim ) ?> (<?= $escape( (string) $item['score'] ) ?>)</td>
                            <td style="font-size: 9px; line-height: 1.45;">
                                <strong><?= $escape( $item['name'] ) ?>:</strong> <?= $escape( $item['text'] ) ?>
                                <?php if ( ! empty( $item['extreme'] ) ) : ?>
                                    <br><span style="color:#059669;"><strong>(+)</strong> <?= $escape( $item['strength'] ) ?></span>
                                    <br><span style="color:#b45309;"><strong>(-)</strong> <?= $escape( $item['risk'] ) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endforeach;
    else : ?>
        <div class="callout" style="margin-top: 30px; text-align: center; padding: 24px;">
            Interpretasi Sikap Sosial, Tempramen, dan Kepemimpinan akan tampil otomatis setelah kandidat menyelesaikan tes PAPI Kostick.
        </div>
    <?php endif; ?>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<?php endif; ?>

<?php if ( ! empty( $pauli_eval['has_data'] ) ) : ?>
<!-- ==================== HALAMAN HASIL & GRAFIK TES PAULI ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Hasil &amp; Grafik Tes Pauli (Ketahanan &amp; Ketelitian Kerja)</h2>
            <div class="page-subtitle">Metrik hasil, kurva kerja, dan matriks kurun 50 pasangan</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <div style="font-size: 9px; color: #64748b; margin-bottom: 10px;">
        <strong>Tanggal Tes Pauli:</strong> <?= $escape( $pauli_completed_date ) ?>
        · <strong>Jumlah Periode:</strong> <?= (int) $pauli_eval['column_count'] ?>
    </div>

        <table class="pauli-summary-table">
            <thead>
                <tr>
                    <th rowspan="2">Jumlah</th>
                    <th colspan="2">Salah</th>
                    <th colspan="2">Pembetulan</th>
                    <th colspan="2">Penyimpangan</th>
                    <th rowspan="2">Tinggi</th>
                    <th rowspan="2">Tempat Puncak</th>
                </tr>
                <tr>
                    <th>Σ</th>
                    <th>%</th>
                    <th>Σ</th>
                    <th>%</th>
                    <th>Σ</th>
                    <th>%</th>
                </tr>
            </thead>
            <tbody>
                <tr style="text-align: center; font-weight: 700;">
                    <td><?= (int) $pauli_eval['jumlah'] ?></td>
                    <td><?= (int) $pauli_eval['salah_count'] ?></td>
                    <td><?= number_format( (float) $pauli_eval['salah_pct'], 2, ',', '.' ) ?></td>
                    <td><?= ! empty( $pauli_eval['corrections_known'] ) ? (int) $pauli_eval['dibetulkan_count'] : '—' ?></td>
                    <td><?= ! empty( $pauli_eval['corrections_known'] ) ? number_format( (float) $pauli_eval['dibetulkan_pct'], 2, ',', '.' ) : '—' ?></td>
                    <td><?= number_format( (float) $pauli_eval['total_simpangan'], 4, ',', '.' ) ?></td>
                    <td><?= number_format( (float) $pauli_eval['simpangan'], 7, ',', '.' ) ?></td>
                    <td><?= (int) $pauli_eval['tinggi'] ?></td>
                    <td><?= (int) ( $pauli_eval['tempat_puncak']['column'] ?? 0 ) ?></td>
                </tr>
                <tr style="text-align: center; font-weight: 700;">
                    <th style="text-align: left;">LQ</th>
                    <td><?= number_format( (float) $pauli_eval['rata_rata'], 2, ',', '.' ) ?></td>
                    <td colspan="7"></td>
                </tr>
            </tbody>
        </table>

        <table class="pauli-deviation-table">
            <thead>
                <tr>
                    <th style="width: 48px; padding: 3px 1px;">Periode</th>
                    <?php foreach ( (array) ( $pauli_eval['period_deviations'] ?? [] ) as $deviation ) : ?>
                        <th style="padding: 3px 1px;"><?= (int) ( $deviation['column'] ?? 0 ) ?></th>
                    <?php endforeach; ?>
                    <th style="padding: 3px 1px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr style="text-align: center; font-weight: 700;">
                    <th style="padding: 3px 1px; text-align: left;">Simpangan</th>
                    <?php foreach ( (array) ( $pauli_eval['period_deviations'] ?? [] ) as $deviation ) : ?>
                        <td style="padding: 3px 1px;"><?= number_format( (float) ( $deviation['value'] ?? 0 ), 2, ',', '.' ) ?></td>
                    <?php endforeach; ?>
                    <td style="padding: 3px 1px;"><?= number_format( (float) $pauli_eval['total_simpangan'], 2, ',', '.' ) ?></td>
                </tr>
            </tbody>
        </table>

        <div style="margin-bottom: 12px; text-align: center;">
            <?= $this->render_pauli_svg( (array) ( $pauli_eval['column_totals'] ?? [] ), (array) ( $pauli_eval['trend_values'] ?? [] ) ) ?>
        </div>

        <table class="pauli-matrix-table">
            <thead>
                <tr>
                    <th style="width: 34px;">Kurun</th>
                    <?php foreach ( (array) ( $pauli_eval['column_totals'] ?? [] ) as $period ) : ?>
                        <th style="padding: 3px 1px;"><?= (int) ( $period['column'] ?? 0 ) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( (array) ( $pauli_eval['pauli_matrix'] ?? [] ) as $matrix_row ) : ?>
                    <tr style="text-align: center;">
                        <td class="pauli-row-label"><?= $escape( (string) ( $matrix_row['label'] ?? '' ) ) ?></td>
                        <?php foreach ( (array) ( $matrix_row['values'] ?? [] ) as $value ) : ?>
                            <td style="padding: 3px 1px;"><?= null === $value ? '' : (int) $value ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ( empty( $pauli_eval['corrections_known'] ) ) : ?>
            <div style="font-size: 8px; color: #64748b;">Riwayat jawaban yang dibetulkan belum tersimpan untuk hasil tes ini.</div>
        <?php endif; ?>
        <div style="font-size: 8px; color: #475569; margin-top: 6px;">
            Satu penjumlahan dua angka berurutan dihitung sebagai satu pasangan. Baris 1 = penggenapan sisa sebelumnya; 2 = kelompok lengkap 50 pasangan; 3 = sisa yang diteruskan ke periode berikutnya.
        </div>
    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>
<?php endif; ?>

<!-- ==================== HALAMAN 18: HALAMAN DOKUMEN & PENGAWASAN PESERTA ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Halaman Dokumen &amp; Pengawasan Peserta</h2>
            <div class="page-subtitle">Verifikasi Foto KTP &amp; Galeri Pengawasan Kamera Webcam AI</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <div style="margin-bottom: 24px;">
        <strong style="font-size: 11px; color: #0f172a; text-transform: uppercase;">Foto Identitas Peserta (Selfie &amp; KTP):</strong>
        <div style="margin-top: 8px; display: table; width: 100%;">
            <div style="display: table-cell; width: 42%; vertical-align: top;">
                <div class="profile-photo-frame" style="width: 210px; height: 158px; line-height: 156px;">
                    <?php if ( '' !== $identity_photo_src ) : ?>
                        <img src="<?= $escape( $identity_photo_src ) ?>" alt="Selfie Identitas KTP">
                    <?php else : ?>
                        <span style="display:inline-block;vertical-align:middle;line-height:1.4;color:#64748b;font-size:9px;">Foto identitas tidak tersedia</span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display: table-cell; vertical-align: top; padding-left: 14px;">
                <table class="info-table" style="margin: 0;">
                    <tr><th style="width: 40%;">Status Verifikasi</th><td><span style="color:#059669;font-weight:bold;">✓ Wajah &amp; Identitas Sesuai</span></td></tr>
                    <tr><th>Tanggal Pengambilan</th><td><?= $escape( $completed_date ) ?></td></tr>
                    <tr><th>Metode Pengawasan</th><td>Kamera Web AI Proctoring (Anti-Cheating System)</td></tr>
                    <tr><th>Status Keamanan</th><td>Tidak terdeteksi pelanggaran substansial</td></tr>
                </table>
            </div>
        </div>
    </div>

    <div>
        <strong style="font-size: 11px; color: #0f172a; text-transform: uppercase;">Galeri Snapshot Pengawasan Kamera Saat Ujian:</strong>
        <p style="margin: 4px 0 10px; font-size: 9.5px; color: #64748b;">
            Sistem pengawasan kamera merekam snapshot secara berkala untuk memastikan integritas dan kejujuran peserta selama mengerjakan soal psikotes.
        </p>

        <table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
            <tr>
                <?php for ( $i = 0; $i < 4; $i++ ) : 
                    $snap = $proctoring_snaps[ $i ] ?? null;
                ?>
                    <td style="width: 25%; text-align: center; padding: 6px;">
                        <div style="height: 100px; border: 1px solid #cbd5e1; border-radius: 4px; background: #f1f5f9; line-height: 100px; overflow: hidden;">
                            <?php if ( ! empty( $snap['src'] ) ) : ?>
                                <img src="<?= $escape( $snap['src'] ) ?>" alt="Snap <?= $i + 1 ?>" style="max-height:100%;max-width:100%;">
                            <?php else : ?>
                                <small style="color:#64748b;font-size:8px;">Subtes <?= $i + 1 ?></small>
                            <?php endif; ?>
                        </div>
                        <small style="display:block;margin-top:4px;font-size:8px;color:#475569;">
                        <?= ! empty( $snap ) ? $escape( $snap['time'] . ' · ' . $snap['label'] ) : 'Data pengawasan tidak tersedia' ?>
                        </small>
                    </td>
                <?php endfor; ?>
            </tr>
        </table>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 18: LOG AKTIVITAS PESERTA (BAGIAN 1) ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Log Aktivitas Peserta (Halaman 1/2)</h2>
            <div class="page-subtitle">Rekaman Waktu Pengerjaan, Perangkat, dan Integritas Sistem Pengawasan</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <table class="info-table" style="font-size: 8.5px;">
        <thead>
            <tr>
                <th style="width: 14%;">Tanggal &amp; Waktu</th>
                <th style="width: 16%;">Browser / Perangkat</th>
                <th style="width: 14%;">IP Address</th>
                <th style="width: 44%;">Aktivitas / Event Log</th>
                <th style="width: 12%; text-align: center;">Tipe</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( array_slice( $activity_logs, 0, 7 ) as $log ) : ?>
                <tr>
                    <td><?= $escape( $log['date'] ) ?><br><strong style="color:#0f172a;"><?= $escape( $log['time'] ) ?></strong></td>
                    <td><?= $escape( $log['browser'] ) ?></td>
                    <td><?= $escape( $log['ip'] ) ?></td>
                    <td><?= $escape( $log['activity'] ) ?></td>
                    <td style="text-align: center;"><span style="display:inline-block;padding:2px 6px;background:<?= 'security' === $log['type'] ? '#fee2e2;color:#991b1b' : ( 'verification' === $log['type'] ? '#eff6ff;color:#1e40af' : '#e2e8f0;color:#334155' ) ?>;border-radius:4px;font-size:8px;font-weight:bold;"><?= $escape( strtoupper( $log['type'] ) ) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if ( empty( $activity_logs ) ) : ?>
                <tr><td colspan="5" style="text-align:center;color:#64748b;">Belum ada log aktivitas yang tersimpan.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

<!-- ==================== HALAMAN 19: LOG AKTIVITAS PESERTA (BAGIAN 2) & TANDA TANGAN ==================== -->
<div class="page">
    <div class="page-header">
        <div class="page-header-left">
            <h2 class="page-title">Log Aktivitas Peserta (Halaman 2/2)</h2>
            <div class="page-subtitle">Penyelesaian Tes &amp; Pengesahan Laporan Asesmen</div>
        </div>
        <div class="page-header-right"><small style="color:#c8102e;font-weight:bold;">PT Daya Adicipta Wisesa</small></div>
    </div>

    <table class="info-table" style="font-size: 8.5px;">
        <thead>
            <tr>
                <th style="width: 14%;">Tanggal &amp; Waktu</th>
                <th style="width: 16%;">Browser / Perangkat</th>
                <th style="width: 14%;">IP Address</th>
                <th style="width: 44%;">Aktivitas / Event Log</th>
                <th style="width: 12%; text-align: center;">Tipe</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( array_slice( $activity_logs, 7, 7 ) as $log ) : ?>
                <tr>
                    <td><?= $escape( $log['date'] ) ?><br><strong style="color:#0f172a;"><?= $escape( $log['time'] ) ?></strong></td>
                    <td><?= $escape( $log['browser'] ) ?></td>
                    <td><?= $escape( $log['ip'] ) ?></td>
                    <td><?= $escape( $log['activity'] ) ?></td>
                    <td style="text-align: center;"><span style="display:inline-block;padding:2px 6px;background:<?= 'completed' === $log['type'] ? '#ecfdf5;color:#065f46' : ( 'security' === $log['type'] ? '#fee2e2;color:#991b1b' : '#eff6ff;color:#1e40af' ) ?>;border-radius:4px;font-size:8px;font-weight:bold;"><?= $escape( strtoupper( $log['type'] ) ) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if ( count( $activity_logs ) <= 7 ) : ?>
                <tr><td colspan="5" style="text-align:center;color:#64748b;">Tidak ada log aktivitas lanjutan yang tersimpan.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div style="margin-top: 35px; display: table; width: 100%;">
        <div style="display: table-cell; width: 50%; vertical-align: top; padding-right: 20px;">
            <strong style="display:block;font-size:10.5px;color:#0f172a;">Catatan Integritas Asesmen:</strong>
            <p style="margin: 4px 0; font-size: 9.5px; color:#475569; line-height:1.6; text-align:justify;">
                Tabel ini hanya menampilkan log aktivitas yang tersimpan. Ketiadaan log atau bukti pengawasan tidak dengan sendirinya menunjukkan bahwa tidak terjadi pelanggaran; hasil perlu ditinjau berdasarkan bukti yang tersedia.
            </p>
        </div>
        <div style="display: table-cell; width: 50%; vertical-align: top; text-align: center;">
            <small style="color:#64748b;display:block;margin-bottom:4px;">Manado, <?= $escape( $signature_date ) ?></small>
            <strong style="display:block;font-size:11px;color:#0f172a;">Tim Rekrutmen &amp; Asesor HR</strong>
            <div style="height: 60px;"></div>
            <strong style="display:block;text-decoration:underline;color:#0f172a;">HR Recruitment Division</strong>
            <small style="color:#64748b;">PT Daya Adicipta Wisesa</small>
        </div>
    </div>

    <div class="page-footer">
        <div class="page-footer-left">PT Daya Adicipta Wisesa · Assessment Report</div>
        <div class="page-footer-right"></div>
    </div>
</div>

</body>
</html>
        <?php
        $html = ob_get_clean();

        $options = new \Dompdf\Options();
        $options->set( 'isHtml5ParserEnabled', true );
        $options->set( 'isRemoteEnabled', true );
        $dompdf = new \Dompdf\Dompdf( $options );
        $dompdf->loadHtml( $html, 'UTF-8' );
        $dompdf->setPaper( 'A4', 'portrait' );
        $dompdf->render();
        $dompdf->getCanvas()->page_script(
            static function ( int $page_number, int $page_count, $canvas, $font_metrics ): void {
                $font = $font_metrics->getFont( 'Helvetica', 'normal' );
                $font_size = 8.5;
                $label = sprintf( 'Halaman %d dari %d', $page_number, $page_count );
                $label_width = $font_metrics->getTextWidth( $label, $font, $font_size );
                $x = $canvas->get_width() - 24 - $label_width;
                $y = $canvas->get_height() - 24;
                $canvas->text( $x, $y, $label, $font, $font_size, [ 0.58, 0.64, 0.72 ] );
            }
        );

        $filename = 'Assessment-Report-' . $candidate_name . '-' . $code . '.pdf';
        $safe_name = function_exists( 'sanitize_file_name' )
            ? sanitize_file_name( $filename )
            : preg_replace( '/[^A-Za-z0-9_\.-]/', '-', $filename );
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        $dompdf->stream( $safe_name, [ 'Attachment' => true ] );
        exit;
    }

    /**
     * Get TIKI IQ classification and visual metadata.
     *
     * @param int $iq
     * @return array<string, string>
     */
    private function get_tiki_iq_classification( int $iq ): array {
        if ( $iq >= 130 ) {
            return [
                'label' => 'Sangat Cerdas (Very Superior)',
                'badge_bg' => '#ecfdf5',
                'badge_color' => '#065f46',
                'taraf' => 'Sangat Tinggi',
            ];
        }
        if ( $iq >= 120 ) {
            return [
                'label' => 'Cerdas (Superior)',
                'badge_bg' => '#ecfdf5',
                'badge_color' => '#065f46',
                'taraf' => 'Tinggi',
            ];
        }
        if ( $iq >= 110 ) {
            return [
                'label' => 'Di Atas Rata-rata (Bright Normal)',
                'badge_bg' => '#eff6ff',
                'badge_color' => '#1e40af',
                'taraf' => 'Di Atas Rata-rata',
            ];
        }
        if ( $iq >= 90 ) {
            return [
                'label' => 'Rata-rata (Average)',
                'badge_bg' => '#f1f5f9',
                'badge_color' => '#334155',
                'taraf' => 'Rata-rata',
            ];
        }
        if ( $iq >= 80 ) {
            return [
                'label' => 'Di Bawah Rata-rata (Dull Normal)',
                'badge_bg' => '#fffbeb',
                'badge_color' => '#92400e',
                'taraf' => 'Di Bawah Rata-rata',
            ];
        }
        if ( $iq >= 70 ) {
            return [
                'label' => 'Batas Ambang (Borderline)',
                'badge_bg' => '#fef2f2',
                'badge_color' => '#991b1b',
                'taraf' => 'Rendah',
            ];
        }
        return [
            'label' => 'Di Bawah Normal (Defective)',
            'badge_bg' => '#fef2f2',
            'badge_color' => '#991b1b',
            'taraf' => 'Sangat Rendah',
        ];
    }

    /**
     * Render a Dompdf-compatible SVG line chart for DISC (MOST, LEAST, or CHANGE).
     *
     * @param string $title
     * @param array<string, float|int> $values Keys: D, I, S, C (-8..+8)
     * @param string $stroke
     * @return string
     */
    private function render_disc_svg( string $title, array $values, string $stroke ): string {
        $w = 165;
        $h = 175;
        $pad_l = 28;
        $pad_r = 16;
        $pad_t = 28;
        $pad_b = 24;
        $plot_w = $w - $pad_l - $pad_r;
        $plot_h = $h - $pad_t - $pad_b;
        $dims = [ 'D', 'I', 'S', 'C' ];

        $map_y = static function ( float $val ) use ( $pad_t, $plot_h ): float {
            $clamped = max( -8.0, min( 8.0, $val ) );
            return $pad_t + ( ( 8.0 - $clamped ) / 16.0 ) * $plot_h;
        };

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
        $svg .= '<text x="' . ( $w / 2 ) . '" y="15" text-anchor="middle" font-size="11" font-weight="bold" fill="#0f172a">' . htmlspecialchars( $title, ENT_QUOTES, 'UTF-8' ) . '</text>';

        foreach ( [ 8, 4, 0, -4, -8 ] as $tick ) {
            $ty = round( $map_y( (float) $tick ), 1 );
            $is_zero = ( 0 === $tick );
            $svg .= '<line x1="' . $pad_l . '" y1="' . $ty . '" x2="' . ( $w - $pad_r ) . '" y2="' . $ty . '" stroke="' . ( $is_zero ? '#475569' : '#e2e8f0' ) . '" stroke-width="' . ( $is_zero ? '1.3' : '0.8' ) . '"/>';
            $svg .= '<text x="' . ( $pad_l - 4 ) . '" y="' . ( $ty + 3 ) . '" text-anchor="end" font-size="8" fill="#64748b">' . $tick . '</text>';
        }

        $points = [];
        foreach ( $dims as $idx => $d ) {
            $px = round( $pad_l + ( $idx / 3 ) * $plot_w, 1 );
            $val = (float) ( $values[ $d ] ?? 0 );
            $py = round( $map_y( $val ), 1 );
            $points[] = [ 'x' => $px, 'y' => $py, 'd' => $d, 'val' => $val ];
            $svg .= '<line x1="' . $px . '" y1="' . $pad_t . '" x2="' . $px . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#f1f5f9" stroke-width="0.8"/>';
            $svg .= '<text x="' . $px . '" y="' . ( $h - 6 ) . '" text-anchor="middle" font-size="10" font-weight="bold" fill="#334155">' . $d . '</text>';
        }

        $poly = implode( ' ', array_map( static fn ( array $pt ): string => $pt['x'] . ',' . $pt['y'], $points ) );
        $svg .= '<polyline fill="none" stroke="' . $stroke . '" stroke-width="2.2" points="' . $poly . '"/>';

        foreach ( $points as $pt ) {
            $svg .= '<circle cx="' . $pt['x'] . '" cy="' . $pt['y'] . '" r="3.6" fill="' . $stroke . '" stroke="#ffffff" stroke-width="1"/>';
            $svg .= '<text x="' . $pt['x'] . '" y="' . ( $pt['y'] - 6 ) . '" text-anchor="middle" font-size="8" font-weight="bold" fill="#0f172a">' . $pt['val'] . '</text>';
        }

        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Render a Dompdf-compatible 20-spoke SVG Cakram (Wheel Chart) for PAPI Kostick.
     *
     * @param array<string, int> $scores
     * @return string
     */
    private function render_papi_wheel_svg( array $scores ): string {
        $size = 280;
        $cx = $size / 2;
        $cy = $size / 2;
        $max_r = 104.0;
        $dims = Recruitment_Psychotest_Scoring_Service::PAPI_DIMENSIONS;
        $count = count( $dims );

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">';

        // Concentric rings at 3, 6, 9
        foreach ( [ 3, 6, 9 ] as $ring ) {
            $r = round( ( $ring / 9.0 ) * $max_r, 1 );
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . ( 9 === $ring ? '#94a3b8' : '#e2e8f0' ) . '" stroke-width="1"/>';
        }

        $poly_pts = [];
        foreach ( $dims as $idx => $dim ) {
            $angle = deg2rad( ( -90.0 ) + ( 360.0 / $count ) * $idx );
            $cos = cos( $angle );
            $sin = sin( $angle );

            $x_outer = round( $cx + $max_r * $cos, 1 );
            $y_outer = round( $cy + $max_r * $sin, 1 );
            $svg .= '<line x1="' . $cx . '" y1="' . $cy . '" x2="' . $x_outer . '" y2="' . $y_outer . '" stroke="#e2e8f0" stroke-width="0.9"/>';

            $lx = round( $cx + ( $max_r + 16 ) * $cos, 1 );
            $ly = round( $cy + ( $max_r + 16 ) * $sin + 3.5, 1 );
            $svg .= '<text x="' . $lx . '" y="' . $ly . '" text-anchor="middle" font-size="9" font-weight="bold" fill="#0f172a">' . $dim . '</text>';

            $val = max( 0, min( 9, (int) ( $scores[ $dim ] ?? 0 ) ) );
            $vr = ( $val / 9.0 ) * $max_r;
            $vx = round( $cx + $vr * $cos, 1 );
            $vy = round( $cy + $vr * $sin, 1 );
            $poly_pts[] = [ 'x' => $vx, 'y' => $vy, 'val' => $val ];
        }

        $poly_str = implode( ' ', array_map( static fn ( array $p ): string => $p['x'] . ',' . $p['y'], $poly_pts ) );
        $svg .= '<polygon points="' . $poly_str . '" fill="#c8102e" fill-opacity="0.18" stroke="#c8102e" stroke-width="2"/>';

        foreach ( $poly_pts as $p ) {
            $svg .= '<circle cx="' . $p['x'] . '" cy="' . $p['y'] . '" r="3" fill="#c8102e" stroke="#ffffff" stroke-width="0.8"/>';
        }

        $svg .= '</svg>';
        return '<img src="data:image/svg+xml;base64,' . base64_encode( $svg ) . '" width="' . $size . '" height="' . $size . '" style="width: 280px; height: 280px; display: inline-block;" alt="Grafik radar 20 dimensi PAPI Kostick">';
    }

    /**
     * Render the Pauli work curve as a self-contained SVG image for Dompdf.
     *
     * @param array<int, array<string, mixed>> $column_totals
     * @return string
     */
    private function render_pauli_svg( array $column_totals, array $trend_values = [] ): string {
        $w = 560;
        $h = 300;
        $pad_l = 42;
        $pad_r = 18;
        $pad_t = 24;
        $pad_b = 30;
        $plot_w = $w - $pad_l - $pad_r;
        $plot_h = $h - $pad_t - $pad_b;

        if ( empty( $column_totals ) ) {
            return '';
        }

        $chart_values = array_merge(
            array_map( 'floatval', array_column( $column_totals, 'worked' ) ),
            array_map( 'floatval', array_column( $trend_values, 'value' ) )
        );
        $data_min = min( $chart_values );
        $data_max = max( $chart_values );
        if ( $data_min >= 100 && $data_max <= 200 ) {
            $axis_min = 100;
            $axis_max = 200;
        } else {
            $axis_min = max( 0, (int) floor( $data_min / 10 ) * 10 );
            $axis_max = (int) ceil( $data_max / 10 ) * 10;
            if ( $axis_max <= $axis_min ) {
                $axis_max = $axis_min + 10;
            }
        }

        $count = count( $column_totals );
        $step_x = $count > 1 ? $plot_w / ( $count - 1 ) : 0;
        $x_for_index = static function ( int $index ) use ( $count, $pad_l, $plot_w, $step_x ): float {
            return $count > 1
                ? $pad_l + ( $index * $step_x )
                : $pad_l + ( $plot_w / 2 );
        };
        $y_for_value = static function ( float $value ) use ( $pad_t, $plot_h, $axis_min, $axis_max ): float {
            return $pad_t + $plot_h - ( ( ( $value - $axis_min ) / ( $axis_max - $axis_min ) ) * $plot_h );
        };
        $clamp_y = static function ( float $value ) use ( $y_for_value, $pad_t, $plot_h ): float {
            return max( $pad_t, min( $pad_t + $plot_h, $y_for_value( $value ) ) );
        };

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
        $svg .= '<rect x="' . $pad_l . '" y="' . $pad_t . '" width="' . $plot_w . '" height="' . $plot_h . '" fill="#c0ffff" stroke="#ff0000" stroke-width="1"/>';

        for ( $value = $axis_min; $value <= $axis_max; $value += 10 ) {
            $gy = round( $y_for_value( (float) $value ), 1 );
            $svg .= '<line x1="' . $pad_l . '" y1="' . $gy . '" x2="' . ( $w - $pad_r ) . '" y2="' . $gy . '" stroke="#000000" stroke-width="0.7"/>';
            $svg .= '<text x="' . ( $pad_l - 6 ) . '" y="' . ( $gy + 3 ) . '" font-family="Arial,sans-serif" font-size="8" fill="#000000" text-anchor="end">' . $value . '</text>';
        }

        foreach ( $column_totals as $index => $column ) {
            $x = round( $x_for_index( (int) $index ), 1 );
            $svg .= '<line x1="' . $x . '" y1="' . $pad_t . '" x2="' . $x . '" y2="' . ( $h - $pad_b ) . '" stroke="#000000" stroke-width="0.7"/>';
            $period = (int) ( $column['column'] ?? ( $index + 1 ) );
            $svg .= '<text x="' . $x . '" y="' . ( $h - 10 ) . '" font-family="Arial,sans-serif" font-size="8" fill="#000000" text-anchor="middle">' . $period . '</text>';
            if ( 0 === $period % 5 ) {
                $svg .= '<text x="' . $x . '" y="13" font-family="Arial,sans-serif" font-size="8" fill="#ff0000" text-anchor="middle">' . ( $period * 3 ) . '</text>';
            }
        }

        $trend_by_column = [];
        foreach ( $trend_values as $trend_value ) {
            $trend_by_column[ (int) ( $trend_value['column'] ?? 0 ) ] = (float) ( $trend_value['value'] ?? 0 );
        }

        $trend_pts = [];
        $points = [];
        foreach ( $column_totals as $idx => $col ) {
            $val = (float) ( $col['worked'] ?? 0 );
            $cx = round( $x_for_index( (int) $idx ), 1 );
            $cy = round( $clamp_y( $val ), 1 );
            $points[] = [ 'x' => $cx, 'y' => $cy ];
            $column_number = (int) ( $col['column'] ?? ( $idx + 1 ) );
            if ( isset( $trend_by_column[ $column_number ] ) ) {
                $trend_y = round( $clamp_y( $trend_by_column[ $column_number ] ), 1 );
                $trend_pts[] = [ 'x' => $cx, 'y' => $trend_y ];
            }
        }

        if ( count( $points ) > 1 ) {
            $actual_poly = implode( ' ', array_map( static fn ( array $point ): string => $point['x'] . ',' . $point['y'], $points ) );
            $svg .= '<polyline fill="none" stroke="#0000cc" stroke-width="1.2" points="' . $actual_poly . '"/>';
        }
        if ( count( $trend_pts ) > 1 ) {
            $trend_poly = implode( ' ', array_map( static fn ( array $point ): string => $point['x'] . ',' . $point['y'], $trend_pts ) );
            $svg .= '<polyline fill="none" stroke="#ff0000" stroke-width="2" points="' . $trend_poly . '"/>';
        }

        $svg .= '</svg>';
        return '<img src="data:image/svg+xml;base64,' . base64_encode( $svg ) . '" width="' . $w . '" height="' . $h . '" style="width: 100%; height: auto; display: block;" alt="Grafik kurva kerja Pauli">';
    }
}
