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
