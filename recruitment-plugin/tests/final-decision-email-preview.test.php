<?php

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$email = recruitment_build_final_decision_email( 'Ayu Kandidat', 'Staff Administrasi', 'DITERIMA' );
if ( 'Hasil Akhir Rekrutmen - Staff Administrasi' !== $email['subject'] ) {
    throw new RuntimeException( 'The preview subject must match the final decision email subject.' );
}
foreach ( [ 'DAW', 'Keputusan Akhir:', 'Diterima', 'Ayu Kandidat', 'Staff Administrasi', 'Masuk ke Tracking Lamaran' ] as $expected_text ) {
    if ( false === strpos( $email['html'], $expected_text ) ) {
        throw new RuntimeException( 'The branded final decision email is missing expected content: ' . $expected_text );
    }
}

$stage_email_html = recruitment_build_status_email_html(
    'Pembaruan Tahap Rekrutmen',
    'Informasi tahap seleksi.',
    'INTERVIEW HR'
);
$composed_email_html = recruitment_build_status_email_html(
    'Informasi Rekrutmen',
    'Informasi untuk pelamar.',
    '',
    'Status Lamaran',
    'Email ini dikirim oleh Tim Rekrutmen DAW terkait proses seleksi Anda.'
);
$shared_layout_markers = [
    'background:#f3f4f6',
    'max-width:620px',
    'background:#c8102e;color:#fff;',
    '<strong>PT Daya Adicipta Wisesa</strong>',
];
foreach ( [ $email['html'], $stage_email_html, $composed_email_html ] as $rendered_email ) {
    foreach ( $shared_layout_markers as $marker ) {
        if ( false === strpos( $rendered_email, $marker ) ) {
            throw new RuntimeException( 'Recruitment emails must use the same branded layout.' );
        }
    }
}
if (
    false === strpos( $email['html'], 'Masuk ke Tracking Lamaran' )
    || false === strpos( $stage_email_html, 'Masuk ke Tracking Lamaran' )
    || false === strpos( $composed_email_html, 'Masuk ke Tracking Lamaran' )
) {
    throw new RuntimeException( 'Decision, stage, and composed emails must include the tracking call to action.' );
}
if (
    false === strpos( $composed_email_html, 'Email ini dikirim oleh Tim Rekrutmen DAW' )
    || false !== strpos( $composed_email_html, 'Email ini dikirim otomatis' )
) {
    throw new RuntimeException( 'Manually composed email must use an accurate footer note.' );
}

$applicant_name = 'Ayu Kandidat';
$position = 'Staff Administrasi';
$stage_label = 'Psikotes';
$reminder_stage = 'H-1';
$confirmed_datetime_str = 'Senin, 1 Januari 2025 pukul 09:00 WIB';
$mode = 'Online';
$location = 'https://example.com/test';
$instructions = '';
$contact_person = 'Tim Rekrutmen DAW';
$tracking_url = 'https://example.com/tracking';
ob_start();
require dirname( __DIR__ ) . '/templates/emails/attendance-reminder.php';
$attendance_email_html = (string) ob_get_clean();
foreach ( $shared_layout_markers as $marker ) {
    if ( false === strpos( $attendance_email_html, $marker ) ) {
        throw new RuntimeException( 'Attendance emails must use the shared DAW branding.' );
    }
}
if ( false === strpos( $attendance_email_html, 'Buka Portal Pelamar &amp; Tracking' ) ) {
    throw new RuntimeException( 'Attendance emails must retain their applicant portal call to action.' );
}

$escaped_email = recruitment_build_final_decision_email( '<script>alert(1)</script>', '<img src=x>', 'DITOLAK' );
if ( false !== strpos( $escaped_email['html'], '<script>' ) || false !== strpos( $escaped_email['html'], '<img src=x>' ) ) {
    throw new RuntimeException( 'Final decision email content must be escaped before rendering.' );
}

$custom_email = recruitment_build_final_decision_email(
    'Ayu Kandidat',
    'Staff Administrasi',
    'DITERIMA',
    'Subjek yang diedit',
    "Isi pesan yang diedit\n<script>alert(1)</script>"
);
if ( 'Subjek yang diedit' !== $custom_email['subject'] || false === strpos( $custom_email['body'], '<script>' ) ) {
    throw new RuntimeException( 'Edited subject and plain-text content must be preserved for the composer.' );
}
if ( false !== strpos( $custom_email['html'], '<script>' ) || false === strpos( $custom_email['html'], '&lt;script&gt;' ) ) {
    throw new RuntimeException( 'Edited email content must remain escaped in the generated HTML.' );
}

echo "Final decision email preview checks passed.\n";
