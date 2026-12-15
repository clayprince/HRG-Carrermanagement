<?php

require_once dirname( __DIR__ ) . '/includes/class-candidate-matcher.php';

$matching_answers = [
    [ 'field_key' => 'pendidikan_formal_1_tingkat', 'field_title' => 'Tingkat Pendidikan', 'answer_value' => 'D4/S1' ],
    [ 'field_key' => 'pendidikan_formal_1_program_studi', 'field_title' => 'Program Studi', 'answer_value' => 'Manajemen' ],
    [ 'field_key' => 'keahlian_bahasa_sertifikasi_skill', 'field_title' => 'Keahlian dan Sertifikasi', 'answer_value' => 'Komunikasi, Microsoft Office' ],
];
$matching_requirements = [
    'minimum_education' => 'D3',
    'major' => 'Manajemen',
    'required_skills' => 'Komunikasi, Microsoft Office',
];

$match = Recruitment_Candidate_Matcher::match( $matching_requirements, $matching_answers );
if ( 'recommended' !== $match['status'] ) {
    throw new RuntimeException( 'Candidates meeting the available education, major, and skill criteria should be marked as a match.' );
}

$below_education = $matching_answers;
$below_education[0]['answer_value'] = 'SMA/SMK';
$match = Recruitment_Candidate_Matcher::match( $matching_requirements, $below_education );
if ( 'not-recommended' !== $match['status'] || false === strpos( $match['summary'], 'Pendidikan' ) ) {
    throw new RuntimeException( 'A candidate below the explicit minimum education should be flagged with the mismatched criterion.' );
}

$match = Recruitment_Candidate_Matcher::match( $matching_requirements, [] );
if ( 'review' !== $match['status'] ) {
    throw new RuntimeException( 'Missing application answers must be sent for human review, not treated as a mismatch.' );
}

$experience_match = Recruitment_Candidate_Matcher::match(
    [ 'minimum_experience' => '2 tahun di bidang sales' ],
    [
        [ 'field_key' => 'riwayat_pekerjaan_1_periode_kerja', 'field_title' => 'Tahun Kerja', 'answer_value' => '2019–2022' ],
    ]
);
if ( 'recommended' !== $experience_match['status'] ) {
    throw new RuntimeException( 'A parsed work period meeting the stated minimum should match.' );
}

$experience_review = Recruitment_Candidate_Matcher::match(
    [ 'minimum_experience' => '2 tahun' ],
    [
        [ 'field_key' => 'riwayat_pekerjaan_1_periode_kerja', 'field_title' => 'Tahun Kerja', 'answer_value' => '2022–2023' ],
    ]
);
if ( 'review' !== $experience_review['status'] || false === strpos( $experience_review['summary'], 'di bawah minimum' ) ) {
    throw new RuntimeException( 'An approximate experience period below the stated minimum should be sent for human review.' );
}

$skill_review = Recruitment_Candidate_Matcher::match(
    [ 'required_skills' => 'Komunikasi' ],
    [
        [ 'field_key' => 'keahlian_bahasa_sertifikasi_skill', 'field_title' => 'Keahlian', 'answer_value' => 'Microsoft Office' ],
    ]
);
if ( 'review' !== $skill_review['status'] ) {
    throw new RuntimeException( 'Keyword mismatches in free-text skills must remain a human review item.' );
}

$age_only = Recruitment_Candidate_Matcher::match( [ 'age_range' => '22–35 tahun' ], [] );
if ( 'review' !== $age_only['status'] || false === strpos( $age_only['summary'], 'manual' ) ) {
    throw new RuntimeException( 'Age criteria should remain a manual review item.' );
}

echo "Candidate matcher checks passed.\n";
