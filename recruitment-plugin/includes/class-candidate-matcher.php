<?php

/**
 * Compares submitted application answers with structured vacancy requirements.
 */
class Recruitment_Candidate_Matcher {

    /**
     * @param array<string, mixed> $requirements
     * @param array<int, array<string, mixed>> $answers
     * @return array{status: string, label: string, summary: string}
     */
    public static function match( array $requirements, array $answers, string $profile_education = '' ): array {
        $records = [];
        foreach ( $answers as $answer ) {
            if ( ! is_array( $answer ) ) {
                continue;
            }
            $value = self::scalar_string( $answer['answer_value'] ?? '' );
            if ( '' === trim( $value ) ) {
                continue;
            }
            $records[] = [
                'key' => strtolower( self::scalar_string( $answer['field_key'] ?? '' ) ),
                'title' => strtolower( self::scalar_string( $answer['field_title'] ?? '' ) ),
                'value' => $value,
            ];
        }

        $checks = [];
        $has_mismatch = false;
        $has_review = false;
        $education_requirement = self::scalar_string( $requirements['minimum_education'] ?? '' );
        if ( '' !== trim( $education_requirement ) ) {
            $has_education_criterion = true;
            $required_rank = self::education_rank( $education_requirement );
            $candidate_education = self::matching_values( $records, '/pendidikan|education/' );
            if ( '' !== trim( $profile_education ) ) {
                array_unshift( $candidate_education, $profile_education );
            }
            $candidate_rank = 0;
            foreach ( $candidate_education as $education ) {
                $candidate_rank = max( $candidate_rank, self::education_rank( $education ) );
            }
            if ( 0 === $required_rank || 0 === $candidate_rank ) {
                $checks[] = 'Pendidikan: perlu ditinjau';
                $has_review = true;
            } elseif ( $candidate_rank < $required_rank ) {
                $checks[] = 'Pendidikan: belum memenuhi minimum';
                $has_mismatch = true;
            } else {
                $checks[] = 'Pendidikan: memenuhi minimum';
            }
        } else {
            $has_education_criterion = false;
        }

        $major_requirement = self::scalar_string( $requirements['major'] ?? '' );
        if ( '' !== trim( $major_requirement ) && ! self::is_any_major( $major_requirement ) ) {
            $has_major_criterion = true;
            $candidate_majors = self::matching_values( $records, '/jurusan|program.?studi|fakultas|major/' );
            if ( ! $candidate_majors ) {
                $checks[] = 'Jurusan: belum ada data untuk dicocokkan';
                $has_review = true;
            } elseif ( self::contains_any( $candidate_majors, $major_requirement ) ) {
                $checks[] = 'Jurusan: sesuai';
            } else {
                $checks[] = 'Jurusan: perlu diverifikasi manual';
                $has_review = true;
            }
        } else {
            $has_major_criterion = false;
        }

        $skills_requirement = self::scalar_string( $requirements['required_skills'] ?? '' );
        if ( '' !== trim( $skills_requirement ) ) {
            $has_skills_criterion = true;
            $candidate_skills = self::matching_values( $records, '/skill|keahlian|kemampuan/' );
            self::evaluate_terms( $skills_requirement, $candidate_skills, 'Keahlian wajib', $checks, $has_review );
        } else {
            $has_skills_criterion = false;
        }

        $certification_requirement = self::scalar_string( $requirements['certifications'] ?? '' );
        if ( '' !== trim( $certification_requirement ) ) {
            $has_certification_criterion = true;
            $candidate_certifications = self::matching_values( $records, '/sertifikat|sertifikasi|certif|lisensi|jenis_sim|(^|_)sim($|_)/' );
            self::evaluate_terms( $certification_requirement, $candidate_certifications, 'Sertifikasi/SIM', $checks, $has_review );
        } else {
            $has_certification_criterion = false;
        }

        $experience_requirement = self::scalar_string( $requirements['minimum_experience'] ?? '' );
        if ( '' !== trim( $experience_requirement ) ) {
            $has_experience_criterion = true;
            $required_months = self::required_experience_months( $experience_requirement );
            $experience_values = self::matching_values( $records, '/periode_kerja|pengalaman_kerja/' );
            $experience_months = self::experience_months( $experience_values );
            if ( null === $required_months || null === $experience_months ) {
                $checks[] = 'Pengalaman: perlu diverifikasi manual';
                $has_review = true;
            } elseif ( $experience_months < $required_months ) {
                $checks[] = 'Pengalaman: perkiraan di bawah minimum, perlu diverifikasi';
                $has_review = true;
            } else {
                $checks[] = 'Pengalaman: memenuhi minimum';
            }
        } else {
            $has_experience_criterion = false;
        }

        $industry_requirement = self::scalar_string( $requirements['industry_experience'] ?? '' );
        if ( '' !== trim( $industry_requirement ) ) {
            $has_industry_criterion = true;
            $work_history = self::matching_values( $records, '/riwayat_pekerjaan|nama_perusahaan|jabatan|posisi_kerja/' );
            if ( ! $work_history ) {
                $checks[] = 'Pengalaman industri: belum ada data';
                $has_review = true;
            } elseif ( self::contains_any( $work_history, $industry_requirement ) ) {
                $checks[] = 'Pengalaman industri: ada indikasi sesuai';
            } else {
                $checks[] = 'Pengalaman industri: perlu diverifikasi manual';
                $has_review = true;
            }
        } else {
            $has_industry_criterion = false;
        }

        if ( '' !== trim( self::scalar_string( $requirements['age_range'] ?? '' ) ) ) {
            $checks[] = 'Rentang usia: perlu ditinjau HR secara manual';
            $has_review = true;
            $has_age_criterion = true;
        } else {
            $has_age_criterion = false;
        }

        $has_criteria = $has_education_criterion
            || $has_major_criterion
            || $has_skills_criterion
            || $has_certification_criterion
            || $has_experience_criterion
            || $has_industry_criterion
            || $has_age_criterion;

        if ( ! $has_criteria ) {
            return self::review( 'Kriteria lowongan belum tersedia untuk dicocokkan.' );
        }
        if ( $has_mismatch ) {
            return [
                'status' => 'not-recommended',
                'label' => 'Tidak Sesuai',
                'summary' => implode( ' · ', $checks ),
            ];
        }
        if ( $has_review ) {
            return [
                'status' => 'review',
                'label' => 'Perlu Review',
                'summary' => implode( ' · ', $checks ),
            ];
        }

        return [
            'status' => 'recommended',
            'label' => 'Sesuai Kualifikasi',
            'summary' => implode( ' · ', $checks ),
        ];
    }

    /**
     * @return array{status: string, label: string, summary: string}
     */
    public static function review( string $summary ): array {
        return [
            'status' => 'review',
            'label' => 'Perlu Review',
            'summary' => $summary,
        ];
    }

    private static function scalar_string( $value ): string {
        return is_scalar( $value ) ? trim( (string) $value ) : '';
    }

    private static function education_rank( string $education ): int {
        $value = strtolower( preg_replace( '/[^a-z0-9]+/i', '', $education ) ?? '' );
        if ( '' === $value || false !== strpos( $value, 'd1d2d3' ) ) {
            return 0;
        }
        if ( false !== strpos( $value, 's3' ) || false !== strpos( $value, 'doktor' ) ) {
            return 9;
        }
        if ( false !== strpos( $value, 's2' ) || false !== strpos( $value, 'magister' ) ) {
            return 8;
        }
        if ( false !== strpos( $value, 'd4' ) || false !== strpos( $value, 's1' ) || false !== strpos( $value, 'sarjana' ) ) {
            return 7;
        }
        if ( false !== strpos( $value, 'd3' ) ) {
            return 6;
        }
        if ( false !== strpos( $value, 'd2' ) ) {
            return 5;
        }
        if ( false !== strpos( $value, 'd1' ) ) {
            return 4;
        }
        if ( false !== strpos( $value, 'sma' ) || false !== strpos( $value, 'smk' ) ) {
            return 3;
        }
        if ( false !== strpos( $value, 'smp' ) ) {
            return 2;
        }
        if ( false !== strpos( $value, 'sd' ) ) {
            return 1;
        }
        return 0;
    }

    private static function is_any_major( string $major ): bool {
        $value = self::normalize( $major );
        return in_array( $value, [ 'semua jurusan', 'semua bidang', 'all majors', 'any major' ], true );
    }

    /**
     * @param array<int, array{key: string, title: string, value: string}> $records
     * @return array<int, string>
     */
    private static function matching_values( array $records, string $pattern ): array {
        $values = [];
        foreach ( $records as $record ) {
            if ( preg_match( $pattern, $record['key'] ) || preg_match( $pattern, $record['title'] ) ) {
                $values[] = $record['value'];
            }
        }
        return $values;
    }

    /**
     * @param array<int, string> $values
     */
    private static function contains_any( array $values, string $term ): bool {
        $needle = self::normalize( $term );
        if ( '' === $needle ) {
            return false;
        }
        foreach ( $values as $value ) {
            if ( false !== strpos( self::normalize( $value ), $needle ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, string> $evidence
     * @param array<int, string> $checks
     */
    private static function evaluate_terms( string $requirement, array $evidence, string $label, array &$checks, bool &$has_review ): void {
        $terms = self::split_terms( $requirement );
        if ( ! $terms ) {
            return;
        }
        if ( ! $evidence ) {
            $checks[] = $label . ': belum ada data';
            $has_review = true;
            return;
        }
        $matched = 0;
        foreach ( $terms as $term ) {
            if ( self::contains_any( $evidence, $term ) ) {
                $matched++;
            }
        }
        if ( $matched === count( $terms ) ) {
            $checks[] = $label . ': sesuai';
        } else {
            $checks[] = $label . ': ' . $matched . '/' . count( $terms ) . ' cocok, perlu review';
            $has_review = true;
        }
    }

    /**
     * @return array<int, string>
     */
    private static function split_terms( string $value ): array {
        $terms = preg_split( '/[,;\r\n]+|\s+\bdan\b\s+/iu', $value ) ?: [];
        return array_values(
            array_filter(
                array_map( 'trim', $terms ),
                static fn ( string $term ): bool => '' !== $term
            )
        );
    }

    private static function normalize( string $value ): string {
        $value = strtolower( $value );
        $value = preg_replace( '/[^a-z0-9]+/i', ' ', $value ) ?? '';
        return trim( preg_replace( '/\s+/', ' ', $value ) ?? '' );
    }

    private static function required_experience_months( string $value ): ?int {
        if ( ! preg_match( '/(\d+(?:[,.]\d+)?)\s*(tahun|thn|years?|bulan|bln|months?)/iu', $value, $matches ) ) {
            return null;
        }
        $amount = (float) str_replace( ',', '.', $matches[1] );
        $unit = strtolower( $matches[2] );
        return (int) ceil( $amount * ( false !== strpos( $unit, 'bulan' ) || 'bln' === $unit || false !== strpos( $unit, 'month' ) ? 1 : 12 ) );
    }

    /**
     * @param array<int, string> $periods
     */
    private static function experience_months( array $periods ): ?int {
        if ( ! $periods ) {
            return null;
        }
        $intervals = [];
        foreach ( $periods as $period ) {
            preg_match_all( '/(?<!\d)(?:19|20)\d{2}(?!\d)/', $period, $matches );
            $years = array_map( 'intval', $matches[0] ?? [] );
            if ( 1 === count( $years ) && preg_match( '/sekarang|saat ini|present|current|sekarang/i', $period ) ) {
                $years[] = (int) gmdate( 'Y' );
            }
            if ( 2 > count( $years ) ) {
                return null;
            }
            $start = min( $years );
            $end = max( $years );
            if ( $end <= $start ) {
                return null;
            }
            $intervals[] = [ $start, $end ];
        }

        usort( $intervals, static fn ( array $left, array $right ): int => $left[0] <=> $right[0] );
        $total_years = 0;
        $current = null;
        foreach ( $intervals as $interval ) {
            if ( null === $current ) {
                $current = $interval;
            } elseif ( $interval[0] <= $current[1] ) {
                $current[1] = max( $current[1], $interval[1] );
            } else {
                $total_years += $current[1] - $current[0];
                $current = $interval;
            }
        }
        if ( null !== $current ) {
            $total_years += $current[1] - $current[0];
        }
        return $total_years * 12;
    }
}
