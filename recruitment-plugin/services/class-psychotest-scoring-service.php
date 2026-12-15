<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Scoring, chart calculation, and dynamic interpretation service for
 * TIKI (IQ), WPA (DISC), and WBA (PAPI Kostick) assessment reports.
 */
class Recruitment_Psychotest_Scoring_Service {
    private const PAULI_GROUP_SIZE = 50;

    /**
     * Standard 24-item Indonesian DISC scoring key.
     * Index 0..23 => 4 items (0..3) => ['most' => 'D'|'I'|'S'|'C'|'*', 'least' => 'D'|'I'|'S'|'C'|'*']
     *
     * @var array<int, array<int, array{most: string, least: string}>>
     */
    private const DISC_KEY = [
        // 1: Gampangan, Percaya, Petualang, Toleran
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 2: Lembut suara, Optimistik, Pusat Perhatian, Pendamai
        [ [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ] ],
        // 3: Menyemangati, Berusaha sempurna, Bagian dari kelompok, Ingin membuat tujuan
        [ [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 4: Menjadi frustrasi, Menyimpan perasaan, Menceritakan sisi saya, Non-konfrontasi
        [ [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 5: Hidup, Gerak cepat, Usaha menjaga keseimbangan, Usaha mengikuti aturan
        [ [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 6: Kelola waktu efisien, Sering terburu-buru, Masalah sosial penting, Suka selesaikan apa yang dimulai
        [ [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ] ],
        // 7: Tolak perubahan mendadak, Janji berlebihan, Tarik diri di tengah tekanan, Tidak takut bertempur
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 8: Penyemangat yang baik, Pendengar yang baik, Penganalisa yang baik, Delegator yang baik
        [ [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 9: Hasil adalah penting, Lakukan dengan benar, Dibuat menyenangkan, Mari kerjakan bersama
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ] ],
        // 10: Berjalan terus tanpa kontrol, Membeli sesuai dorongan hati, Menunggu tanpa tekanan, Mengusahakan yang diinginkan
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 11: Ramah, Unik/bosan rutinitas, Aktif mengubah sesuatu, Ingin hal-hal pasti
        [ [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 12: Non-konfrontasi, Dipenuhi hal detail, Perubahan menit terakhir, Menuntut/kasar
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 13: Ingin kemajuan, Puas dengan segalanya, Terbuka memperlihatkan perasaan, Rendah hati
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 14: Tenang/pendiam, Bahagia/tanpa beban, Menyenangkan/baik hati, Tak gentar/berani
        [ [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 15: Waktu berkualitas dengan teman, Rencanakan masa depan, Bepergian petualangan baru, Menerima ganjaran
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ] ],
        // 16: Aturan perlu dipertanyakan, Aturan membuat adil, Aturan membuat bosan, Aturan membuat aman
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ] ],
        // 17: Pendidikan/kebudayaan, Prestasi/ganjaran, Keselamatan/keamanan, Sosial/perkumpulan
        [ [ 'most' => 'C', 'least' => 'C' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ] ],
        // 18: Memimpin langsung, Suka bergaul, Dapat diramal/konsisten, Waspada/hati-hati
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 19: Tidak mudah dikalahkan, Kerjakan sesuai perintah, Mudah terangsang/riang, Ingin segalanya teratur
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 20: Saya akan pimpin mereka, Saya akan melaksanakan, Saya akan meyakinkan mereka, Saya dapatkan fakta
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 21: Memikirkan orang dahulu, Kompetitif/suka tantangan, Optimis/positif, Pemikir logis/sistematik
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 22: Menyenangkan orang, Tertawa lepas/hidup, Berani/tak gentar, Tenang/pendiam
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 23: Ingin otoritas lebih, Ingin kesempatan baru, Menghindari konflik, Ingin petunjuk jelas
        [ [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'C', 'least' => 'C' ] ],
        // 24: Dapat diandalkan, Kreatif/unik, Garis dasar/orientasi hasil, Jalankan standar tinggi
        [ [ 'most' => 'S', 'least' => 'S' ], [ 'most' => 'I', 'least' => 'I' ], [ 'most' => 'D', 'least' => 'D' ], [ 'most' => 'C', 'least' => 'C' ] ],
    ];

    /**
     * Standard 90-item PAPI-I Kostick scoring key.
     * Index 0..89 => [choice 0 dimension, choice 1 dimension].
     * Follows the classic Kostick 9x10 circular matrix (each of 20 dimensions appears 9 times).
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const PAPI_KEY = [
        // 1..10
        [ 'G', 'E' ], [ 'A', 'N' ], [ 'P', 'A' ], [ 'X', 'P' ], [ 'B', 'X' ],
        [ 'O', 'B' ], [ 'Z', 'O' ], [ 'K', 'Z' ], [ 'F', 'K' ], [ 'W', 'F' ],
        // 11..20
        [ 'G', 'C' ], [ 'P', 'E' ], [ 'L', 'N' ], [ 'X', 'A' ], [ 'B', 'P' ],
        [ 'O', 'X' ], [ 'Z', 'B' ], [ 'K', 'O' ], [ 'F', 'Z' ], [ 'W', 'K' ],
        // 21..30
        [ 'G', 'D' ], [ 'L', 'C' ], [ 'K', 'I' ], [ 'T', 'X' ], [ 'B', 'A' ],
        [ 'O', 'P' ], [ 'Z', 'X' ], [ 'K', 'B' ], [ 'F', 'O' ], [ 'W', 'Z' ],
        // 31..40
        [ 'G', 'R' ], [ 'L', 'D' ], [ 'I', 'C' ], [ 'T', 'E' ], [ 'B', 'N' ],
        [ 'O', 'A' ], [ 'Z', 'P' ], [ 'K', 'X' ], [ 'F', 'B' ], [ 'W', 'O' ],
        // 41..50
        [ 'G', 'S' ], [ 'L', 'R' ], [ 'I', 'D' ], [ 'T', 'C' ], [ 'V', 'N' ],
        [ 'O', 'E' ], [ 'Z', 'A' ], [ 'K', 'P' ], [ 'F', 'X' ], [ 'W', 'B' ],
        // 51..60
        [ 'G', 'V' ], [ 'L', 'S' ], [ 'I', 'R' ], [ 'T', 'D' ], [ 'V', 'C' ],
        [ 'S', 'E' ], [ 'Z', 'N' ], [ 'K', 'A' ], [ 'F', 'P' ], [ 'W', 'X' ],
        // 61..70
        [ 'G', 'T' ], [ 'L', 'V' ], [ 'I', 'S' ], [ 'T', 'R' ], [ 'V', 'D' ],
        [ 'S', 'C' ], [ 'R', 'E' ], [ 'K', 'N' ], [ 'F', 'A' ], [ 'W', 'P' ],
        // 71..80
        [ 'G', 'I' ], [ 'L', 'T' ], [ 'I', 'V' ], [ 'T', 'S' ], [ 'V', 'R' ],
        [ 'S', 'D' ], [ 'R', 'C' ], [ 'D', 'E' ], [ 'F', 'N' ], [ 'W', 'A' ],
        // 81..90
        [ 'G', 'L' ], [ 'L', 'I' ], [ 'I', 'T' ], [ 'T', 'V' ], [ 'V', 'S' ],
        [ 'S', 'R' ], [ 'R', 'D' ], [ 'D', 'C' ], [ 'C', 'E' ], [ 'W', 'N' ],
    ];

    /**
     * Ordered 20 PAPI Kostick dimensions matching Report Page 14.
     *
     * @var string[]
     */
    public const PAPI_DIMENSIONS = [
        'N', 'G', 'A', 'L', 'P', 'I', 'T', 'V', 'X', 'S',
        'B', 'O', 'R', 'D', 'C', 'Z', 'E', 'K', 'F', 'W',
    ];

    /**
     * Compute DISC profile, normalized graph values (-8 to +8), flags, and narrative.
     *
     * @param array<int, array<string, mixed>> $responses Ordered rows from HRS_RESPON_PSIKOTES
     * @param string $candidate_name
     * @param string $fallback_disc_type
     * @return array<string, mixed>
     */
    public function evaluate_disc( array $responses, string $candidate_name, string $fallback_disc_type = '' ): array {
        $most_raw  = [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ];
        $least_raw = [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ];
        $answered  = 0;

        foreach ( $responses as $idx => $row ) {
            $order = isset( $row['display_order'] ) ? max( 1, (int) $row['display_order'] ) - 1 : $idx;
            if ( ! isset( self::DISC_KEY[ $order ] ) ) {
                continue;
            }
            $decoded = json_decode( (string) ( $row['answer'] ?? '' ), true );
            if ( ! is_array( $decoded ) ) {
                continue;
            }
            $m = isset( $decoded['most'] ) ? (int) $decoded['most'] : -1;
            $l = isset( $decoded['least'] ) ? (int) $decoded['least'] : -1;
            if ( isset( self::DISC_KEY[ $order ][ $m ] ) ) {
                $dim = self::DISC_KEY[ $order ][ $m ]['most'];
                if ( isset( $most_raw[ $dim ] ) ) {
                    $most_raw[ $dim ]++;
                }
            }
            if ( isset( self::DISC_KEY[ $order ][ $l ] ) ) {
                $dim = self::DISC_KEY[ $order ][ $l ]['least'];
                if ( isset( $least_raw[ $dim ] ) ) {
                    $least_raw[ $dim ]++;
                }
            }
            if ( $m >= 0 && $l >= 0 ) {
                $answered++;
            }
        }

        if ( 0 === $answered ) {
            return [
                'has_data'      => false,
                'answered'      => 0,
                'type_label'    => '' !== $fallback_disc_type ? $fallback_disc_type : 'Belum Ada Data',
                'primary_code'  => '',
                'flags'         => [],
                'most_raw'      => $most_raw,
                'least_raw'     => $least_raw,
                'change_raw'    => [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ],
                'most_graph'    => [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ],
                'least_graph'   => [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ],
                'change_graph'  => [ 'D' => 0, 'I' => 0, 'S' => 0, 'C' => 0 ],
                'narrative'     => [],
            ];
        }

        $change_raw = [];
        foreach ( [ 'D', 'I', 'S', 'C' ] as $d ) {
            $change_raw[ $d ] = $most_raw[ $d ] - $least_raw[ $d ];
        }

        // Convert raw counts into -8..+8 graph scale using standard 24-item DISC Classic norm tables (MOST, LEAST, CHANGE)
        $most_graph   = [];
        $least_graph  = [];
        $change_graph = [];
        foreach ( [ 'D', 'I', 'S', 'C' ] as $d ) {
            $most_graph[ $d ]   = $this->map_disc_raw_to_graph( 'most', $d, $most_raw[ $d ] );
            $least_graph[ $d ]  = $this->map_disc_raw_to_graph( 'least', $d, $least_raw[ $d ] );
            $change_graph[ $d ] = $this->map_disc_raw_to_graph( 'change', $d, $change_raw[ $d ] );
        }

        // Detect profile flags on CHANGE graph
        $flags = [];
        $vals = array_values( $change_graph );
        if ( min( $vals ) > 0 ) {
            $flags[] = 'uppershift';
        } elseif ( max( $vals ) < 0 ) {
            $flags[] = 'undershift';
        }
        if ( max( $vals ) <= 2 && min( $vals ) >= -2 ) {
            $flags[] = 'tight';
        }
        if ( max( $vals ) >= 6 && min( $vals ) <= -6 ) {
            $flags[] = 'overshift';
        }

        // Determine dominant DISC code (1, 2, or 3 letters above 0 line) from CHANGE
        $sorted = $change_graph;
        arsort( $sorted );
        $positive_dims = [];
        foreach ( $sorted as $dim => $val ) {
            if ( $val > 0 ) {
                $positive_dims[] = $dim;
            }
        }
        if ( empty( $positive_dims ) ) {
            $keys = array_keys( $sorted );
            $primary_code = $keys[0];
        } else {
            $candidate_3 = implode( '', array_slice( $positive_dims, 0, 3 ) );
            $candidate_2 = implode( '', array_slice( $positive_dims, 0, 2 ) );
            $archetypes  = $this->get_disc_archetype_map();
            if ( count( $positive_dims ) >= 3 && isset( $archetypes[ $candidate_3 ] ) ) {
                $primary_code = $candidate_3;
            } elseif ( count( $positive_dims ) >= 2 && isset( $archetypes[ $candidate_2 ] ) ) {
                $primary_code = $candidate_2;
            } else {
                $primary_code = $positive_dims[0];
            }
        }

        $type_label = $primary_code;
        if ( ! empty( $flags ) ) {
            $type_label .= ' (' . implode( ', ', $flags ) . ')';
        }

        return [
            'has_data'      => true,
            'answered'      => $answered,
            'type_label'    => $type_label,
            'primary_code'  => $primary_code,
            'flags'         => $flags,
            'most_raw'      => $most_raw,
            'least_raw'     => $least_raw,
            'change_raw'    => $change_raw,
            'most_graph'    => $most_graph,
            'least_graph'   => $least_graph,
            'change_graph'  => $change_graph,
            'narrative'     => $this->get_disc_narrative( $primary_code, $candidate_name, $flags ),
        ];
    }

    /**
     * Evaluate 90-item PAPI Kostick responses into 20 dimension scores (0..9)
     * and dynamic PT DAW Master Interpretations.
     *
     * @param array<int, array<string, mixed>> $responses
     * @return array<string, mixed>
     */
    public function evaluate_papi( array $responses ): array {
        $scores = array_fill_keys( self::PAPI_DIMENSIONS, 0 );
        $answered = 0;

        foreach ( $responses as $idx => $row ) {
            $order = isset( $row['display_order'] ) ? max( 1, (int) $row['display_order'] ) - 1 : $idx;
            if ( ! isset( self::PAPI_KEY[ $order ] ) ) {
                continue;
            }
            $decoded = json_decode( (string) ( $row['answer'] ?? '' ), true );
            if ( ! is_array( $decoded ) || ! isset( $decoded['choice'] ) ) {
                continue;
            }
            $choice = (int) $decoded['choice'];
            if ( 0 !== $choice && 1 !== $choice ) {
                continue;
            }
            $dim = self::PAPI_KEY[ $order ][ $choice ];
            if ( isset( $scores[ $dim ] ) ) {
                $scores[ $dim ] = min( 9, $scores[ $dim ] + 1 );
                $answered++;
            }
        }

        if ( 0 === $answered ) {
            return [
                'has_data'        => false,
                'answered'        => 0,
                'scores'          => $scores,
                'interpretations' => [],
                'summary_text'    => '',
            ];
        }

        $master = $this->get_papi_master_interpretations();
        $interpretations = [];
        foreach ( self::PAPI_DIMENSIONS as $dim ) {
            $val = $scores[ $dim ];
            $band = $val <= 3 ? 'low' : ( $val <= 5 ? 'mid' : 'high' );
            $meta = $master[ $dim ];
            $interpretations[ $dim ] = [
                'code'     => $dim,
                'name'     => $meta['name'],
                'group'    => $meta['group'],
                'score'    => $val,
                'band'     => $band,
                'extreme'  => $val >= 8 || $val <= 1,
                'text'     => $meta[ $band ],
                'strength' => $meta['strength'],
                'risk'     => $meta['risk'],
            ];
        }

        // Build concise summary string for breakdown
        $top = $scores;
        arsort( $top );
        $top_codes = array_slice( array_keys( $top ), 0, 4 );
        $summary_parts = [];
        foreach ( $top_codes as $c ) {
            $summary_parts[] = $c . ':' . $scores[ $c ];
        }

        return [
            'has_data'        => true,
            'answered'        => $answered,
            'scores'          => $scores,
            'interpretations' => $interpretations,
            'summary_text'    => implode( ', ', $summary_parts ),
        ];
    }

    /**
     * Build dynamic Kelebihan and Kekurangan lists for TIKI (Page 9).
     *
     * @param array<int, array<string, mixed>> $subtests
     * @return array{kelebihan: string[], kekurangan: string[]}
     */
    public function evaluate_tiki_strengths_weaknesses( array $subtests ): array {
        $kelebihan = [];
        $kekurangan = [];

        $strength_map = [
            'Berhitung Angka'    => 'Memproses informasi numerik dengan cepat dan akurat',
            'Gabungan Bagian'    => 'Mampu memusatkan perhatian dan melakukan analisis-sintesis informasi dengan baik',
            'Hubungan Kata'      => 'Memiliki pemahaman verbal dan penilaian realitas yang praktis-konkrit',
            'Abstraksi Nonverbal' => 'Mampu mengidentifikasi pola hubungan dan berpikir abstrak secara sistematis',
        ];
        $weakness_map = [
            'Berhitung Angka'    => 'Ketangkasan dan ketelitian dalam pemrosesan angka masih perlu ditingkatkan',
            'Gabungan Bagian'    => 'Sulit memusatkan perhatian dan mengaitkan antar informasi secara menyeluruh',
            'Hubungan Kata'      => 'Terbatas dalam mengidentifikasi pola hubungan verbal yang bersifat konkrit',
            'Abstraksi Nonverbal' => 'Terbatas dalam mengidentifikasi pola hubungan yang bersifat abstrak',
        ];

        foreach ( $subtests as $sub ) {
            $name = (string) ( $sub['name'] ?? '' );
            $correct = (int) ( $sub['correct'] ?? 0 );
            $total = max( 1, (int) ( $sub['total'] ?? 1 ) );
            $pct = ( $correct / $total ) * 100;

            if ( $pct >= 55 ) {
                $kelebihan[] = $strength_map[ $name ] ?? ( 'Menunjukkan performa baik pada aspek ' . $name );
            } else {
                $kekurangan[] = $weakness_map[ $name ] ?? ( 'Perlu pengembangan pada aspek ' . $name );
            }
        }

        if ( empty( $kelebihan ) ) {
            $kelebihan[] = 'Menunjukkan ketekunan dalam menyelesaikan seluruh rangkaian subtes TIKI';
        }
        if ( empty( $kekurangan ) ) {
            $kekurangan[] = 'Tidak ditemukan kelemahan kognitif yang signifikan pada seluruh subtes TIKI';
        }

        return [
            'kelebihan'  => $kelebihan,
            'kekurangan' => $kekurangan,
        ];
    }

    /**
     * Evaluate 13-aspect Psychograph (Pages 5-7) and 5-criteria Learning Agility Index (Page 8)
     * from real TIKI, DISC, PAPI Kostick, and Pauli candidate scores.
     *
     * @param array<int, array<string, mixed>> $subtests
     * @param int $score_iq
     * @param array<string, mixed> $disc_eval
     * @param array<string, mixed> $papi_eval
     * @param string $candidate_name
     * @param float $fallback_total_score
     * @return array<string, mixed>
     */
    public function evaluate_psychograph_and_lai(
        array $subtests,
        int $score_iq,
        array $disc_eval,
        array $papi_eval,
        string $candidate_name,
        float $fallback_total_score = 0.0
    ): array {
        // Extract TIKI subtest percentages (0..100)
        $sub_pct = [
            'berhitung'  => 50.0,
            'gabungan'   => 50.0,
            'hubungan'   => 50.0,
            'abstraksi'  => 50.0,
        ];
        foreach ( $subtests as $sub ) {
            $name = strtolower( (string) ( $sub['name'] ?? '' ) );
            $pct = ( (int) ( $sub['correct'] ?? 0 ) / max( 1, (int) ( $sub['total'] ?? 1 ) ) ) * 100.0;
            if ( false !== strpos( $name, 'berhitung' ) ) {
                $sub_pct['berhitung'] = $pct;
            } elseif ( false !== strpos( $name, 'gabungan' ) ) {
                $sub_pct['gabungan'] = $pct;
            } elseif ( false !== strpos( $name, 'hubungan' ) ) {
                $sub_pct['hubungan'] = $pct;
            } elseif ( false !== strpos( $name, 'abstraksi' ) ) {
                $sub_pct['abstraksi'] = $pct;
            }
        }

        $pscores = is_array( $papi_eval['scores'] ?? null ) ? $papi_eval['scores'] : [];
        $has_papi = ! empty( $papi_eval['has_data'] );
        $papi = static fn ( string $dim, int $default = 5 ): int => $has_papi && isset( $pscores[ $dim ] ) ? (int) $pscores[ $dim ] : $default;

        $disc_chg = is_array( $disc_eval['change_graph'] ?? null ) ? $disc_eval['change_graph'] : [];
        $has_disc = ! empty( $disc_eval['has_data'] );
        $disc = static fn ( string $dim ): float => $has_disc && isset( $disc_chg[ $dim ] ) ? (float) $disc_chg[ $dim ] : 0.0;

        $to_scale_5 = static function ( float $pct ): int {
            if ( $pct >= 82 ) {
                return 5;
            }
            if ( $pct >= 62 ) {
                return 4;
            }
            if ( $pct >= 42 ) {
                return 3;
            }
            if ( $pct >= 22 ) {
                return 2;
            }
            return 1;
        };

        $papi_to_5 = static function ( float $avg_0_9 ): int {
            if ( $avg_0_9 >= 7.5 ) {
                return 5;
            }
            if ( $avg_0_9 >= 5.5 ) {
                return 4;
            }
            if ( $avg_0_9 >= 3.5 ) {
                return 3;
            }
            if ( $avg_0_9 >= 1.8 ) {
                return 2;
            }
            return 1;
        };

        $iq_pct = max( 0.0, min( 100.0, ( ( $score_iq - 70 ) / 65.0 ) * 100.0 ) );

        $groups = [
            'Kemampuan Intelektual' => [
                [
                    'key'          => 'logika_berpikir',
                    'label'        => 'Logika Berpikir',
                    'score'        => $to_scale_5( ( $sub_pct['gabungan'] + $sub_pct['abstraksi'] + $iq_pct ) / 3.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Menerapkan prinsip logika sederhana dalam mengambil kesimpulan, terbatas pada hal yang sifatnya konkret dan praktis.',
                    'high_desc'    => 'Menerapkan prinsip logika dalam mengambil keputusan yang bersifat kompleks.',
                    'strength'     => 'Mampu menerapkan prinsip logika secara runtut untuk menarik kesimpulan yang tepat.',
                    'weakness'     => 'Kesulitan dalam melakukan penalaran logis terhadap informasi kompleks dari suatu permasalahan',
                    'dev_company'  => 'Memasangkan kandidat dengan rekan yang memiliki daya analisa tinggi untuk melatih pola pikir logis.',
                    'dev_personal' => 'Melatih diri mengidentifikasi dan memetakan sebab-akibat dari setiap persoalan kerja.',
                ],
                [
                    'key'          => 'kemampuan_numerikal',
                    'label'        => 'Kemampuan Numerikal',
                    'score'        => $to_scale_5( $sub_pct['berhitung'] ),
                    'target'       => 3,
                    'low_desc'     => 'Terbatas dalam memproses informasi numerik bahkan yang sederhana.',
                    'high_desc'    => 'Cepat dan tepat dalam memproses informasi numerik sederhana maupun kompleks.',
                    'strength'     => 'Cepat, teliti, dan tangkas dalam mengolah data numerik serta angka operasional.',
                    'weakness'     => 'Memerlukan ketelitian lebih saat memproses data dan perhitungan numerik',
                    'dev_company'  => 'Memberikan panduan pengecekan ganda (double-check) pada pekerjaan berbasis angka.',
                    'dev_personal' => 'Membiasakan diri melakukan verifikasi ulang angka dan latihan kalkulasi praktis.',
                ],
                [
                    'key'          => 'daya_analisa',
                    'label'        => 'Daya Analisa',
                    'score'        => $to_scale_5( ( $sub_pct['abstraksi'] * 0.6 ) + ( $iq_pct * 0.4 ) ),
                    'target'       => 3,
                    'low_desc'     => 'Mengenali berbagai informasi namun belum mengaitkannya satu sama lain untuk menghasilkan kesimpulan.',
                    'high_desc'    => 'Mengintegrasikan informasi, mengenali pola, inti permasalahan kompleks, serta hubungan sebab akibat.',
                    'strength'     => 'Mampu mengintegrasikan berbagai data dan mengenali pola masalah secara menyeluruh.',
                    'weakness'     => 'Kesulitan dalam mengaitkan berbagai informasi untuk menghasilkan kesimpulan analitis',
                    'dev_company'  => 'Melibatkan kandidat dalam sesi bedah kasus operasional bersama supervisor.',
                    'dev_personal' => 'Melatih diri merangkum inti permasalahan dari berbagai sumber data sebelum mengambil kesimpulan.',
                ],
                [
                    'key'          => 'kemampuan_verbal',
                    'label'        => 'Kemampuan Verbal',
                    'score'        => $to_scale_5( $sub_pct['hubungan'] ),
                    'target'       => 3,
                    'low_desc'     => 'Mengenali informasi verbal sederhana, cenderung terbatas dalam merumuskan ide secara utuh dan sistematis.',
                    'high_desc'    => 'Memahami persoalan verbal yang kompleks serta merumuskan ide secara utuh dan sistematis.',
                    'strength'     => 'Mampu memahami instruksi verbal dan merumuskan ide secara jelas serta sistematis.',
                    'weakness'     => 'Terbatas dalam merumuskan ide verbal secara utuh dan terstruktur',
                    'dev_company'  => 'Memberikan kesempatan menyusun ringkasan laporan tertulis secara berkala.',
                    'dev_personal' => 'Memperbanyak latihan menyusun poin komunikasi tertulis secara ringkas dan runtut.',
                ],
            ],
            'Sikap Dan Cara Kerja' => [
                [
                    'key'          => 'orientasi_hasil',
                    'label'        => 'Orientasi Hasil',
                    'score'        => $papi_to_5( ( $papi( 'N' ) + $papi( 'G' ) ) / 2.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung santai dalam bekerja dan kurang terdorong mengejar standar hasil tinggi.',
                    'high_desc'    => 'Berorientasi pada ketekunan, kualitas hasil, dan produktivitas kerja.',
                    'strength'     => 'Tekun, berkomitmen menuntaskan tugas, dan berorientasi pada kualitas hasil kerja.',
                    'weakness'     => 'Perlu meningkatkan konsistensi dorongan untuk menuntaskan target hingga selesai',
                    'dev_company'  => 'Menetapkan target mingguan yang terukur dengan evaluasi progres berkala.',
                    'dev_personal' => 'Menyusun daftar prioritas harian dan memastikan setiap tugas tuntas sebelum berpindah.',
                ],
                [
                    'key'          => 'flexibilitas',
                    'label'        => 'Flexibilitas',
                    'score'        => $papi_to_5( ( $papi( 'Z' ) + ( 9 - $papi( 'C' ) ) * 0.4 + 3.0 ) / 1.4 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung menyukai situasi yang stabil dan sedikit perubahan di lingkungannya.',
                    'high_desc'    => 'Cenderung nyaman dan cepat menyesuaikan diri dalam menghadapi perubahan di lingkungannya.',
                    'strength'     => 'Adaptif dan mampu menyesuaikan diri dengan cepat terhadap perubahan situasi kerja.',
                    'weakness'     => 'Memerlukan waktu lebih lama untuk menyesuaikan diri dengan situasi yang berbeda',
                    'dev_company'  => 'Membantu kandidat meningkatkan penerimaan dan adaptasi terhadap perubahan melalui sesi coaching.',
                    'dev_personal' => 'Memperluas perspektif dan wawasan akan hal-hal di luar kebiasaan situasi kerja terkini.',
                ],
                [
                    'key'          => 'sistematika_kerja',
                    'label'        => 'Sistematika Kerja',
                    'score'        => $papi_to_5( ( $papi( 'C' ) + $papi( 'D' ) ) / 2.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung bekerja sesuai kehendak sendiri dengan gambaran umum sebagai acuan.',
                    'high_desc'    => 'Memiliki perencanaan kerja yang detail, rapi, dan terorganisir.',
                    'strength'     => 'Bekerja secara terstruktur, rapi, detail, dan patuh pada alur SOP.',
                    'weakness'     => 'Perlu memperkuat kerapian perencanaan kerja dan perhatian terhadap detail prosedur',
                    'dev_company'  => 'Menyediakan template alur kerja dan checklist standar untuk aktivitas rutin.',
                    'dev_personal' => 'Membiasakan pencatatan langkah kerja dan pengecekan detail sebelum penyelesaian tugas.',
                ],
            ],
            'Kepribadian' => [
                [
                    'key'          => 'motivasi_berprestasi',
                    'label'        => 'Motivasi Berprestasi',
                    'score'        => $papi_to_5( ( $papi( 'A' ) + $papi( 'G' ) ) / 2.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung mudah berpuas diri dengan apa yang sudah dikerjakan.',
                    'high_desc'    => 'Memiliki kebutuhan menghasilkan prestasi terbaik dan ingin tampil lebih baik dari orang lain.',
                    'strength'     => 'Memiliki dorongan berprestasi tinggi dan semangat mencapai target unggul.',
                    'weakness'     => 'Dorongan untuk melampaui target standar masih perlu ditingkatkan',
                    'dev_company'  => 'Memberikan tantangan proyek bertahap disertai umpan balik pencapaian.',
                    'dev_personal' => 'Menetapkan target peningkatan kinerja pribadi di atas standar minimal pekerjaan.',
                ],
                [
                    'key'          => 'kerjasama',
                    'label'        => 'Kerjasama',
                    'score'        => $papi_to_5( ( $papi( 'B' ) + $papi( 'F' ) + max( 0.0, $disc( 'S' ) ) * 0.5 ) / 2.2 ),
                    'target'       => 3,
                    'low_desc'     => 'Lebih menyukai bekerja sendiri dalam menyelesaikan tugas.',
                    'high_desc'    => 'Berorientasi pada pencapaian hasil kelompok dan kooperatif dalam tim.',
                    'strength'     => 'Kooperatif, menghargai kebersamaan, dan berorientasi pada pencapaian hasil tim.',
                    'weakness'     => 'Cenderung lebih nyaman bekerja sendiri dibandingkan berkolaborasi aktif dalam tim',
                    'dev_company'  => 'Melibatkan kandidat dalam tugas lintas fungsi untuk membangun kebiasaan kolaborasi.',
                    'dev_personal' => 'Lebih proaktif berkoordinasi dan berbagi progres pekerjaan dengan rekan satu tim.',
                ],
                [
                    'key'          => 'keterampilan_interpersonal',
                    'label'        => 'Keterampilan Interpersonal',
                    'score'        => $papi_to_5( ( $papi( 'S' ) + $papi( 'O' ) + max( 0.0, $disc( 'I' ) ) * 0.5 ) / 2.2 ),
                    'target'       => 3,
                    'low_desc'     => 'Lebih berfokus pada tugas ataupun objek daripada membangun relasi dengan orang lain.',
                    'high_desc'    => 'Minat sosial tinggi, percaya diri menghadapi berbagai kelompok, dan menyukai interaksi.',
                    'strength'     => 'Komunikatif, hangat, dan percaya diri dalam menjalin relasi interpersonal.',
                    'weakness'     => 'Perlu lebih aktif membangun interaksi dan komunikasi sosial dengan lingkungan kerja',
                    'dev_company'  => 'Memberikan ruang interaksi dengan pelanggan atau rekan lintas departemen secara bertahap.',
                    'dev_personal' => 'Melatih komunikasi asertif dan kepekaan dalam membangun hubungan kerja yang hangat.',
                ],
            ],
            'Leadership' => [
                [
                    'key'          => 'kemampuan_memimpin',
                    'label'        => 'Kemampuan Memimpin',
                    'score'        => $papi_to_5( ( $papi( 'L' ) + $papi( 'P' ) + max( 0.0, $disc( 'D' ) ) * 0.5 ) / 2.2 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung untuk mengikuti dibandingkan mengambil peran memberikan arahan.',
                    'high_desc'    => 'Bersedia mengambil peran sebagai pemimpin dan mengarahkan orang lain.',
                    'strength'     => 'Memiliki kepercayaan diri dan kesediaan mengambil peran memimpin serta mengarahkan tim.',
                    'weakness'     => 'Cenderung lebih nyaman menjadi pelaksana dibandingkan mengambil peran memimpin tim',
                    'dev_company'  => 'Memberikan kesempatan memimpin rapat kecil atau koordinasi tugas kelompok.',
                    'dev_personal' => 'Melatih keberanian mengambil inisiatif dan mengarahkan rekan saat bekerja bersama.',
                ],
                [
                    'key'          => 'kemampuan_perencanaan',
                    'label'        => 'Kemampuan Perencanaan',
                    'score'        => $papi_to_5( ( $papi( 'R' ) + $papi( 'C' ) + $papi( 'N' ) ) / 3.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Menentukan perencanaan untuk pekerjaan pribadi, belum mengaitkannya dengan strategi organisasi.',
                    'high_desc'    => 'Menentukan perencanaan berorientasi sasaran dan strategi organisasi serta mengelola sumber daya.',
                    'strength'     => 'Mampu menyusun perencanaan kerja yang selaras dengan sasaran strategis organisasi.',
                    'weakness'     => 'Kesulitan untuk melakukan penyelarasan rencana kerja yang sejalan dengan sasaran organisasi',
                    'dev_company'  => 'Berdiskusi mengenai penyelarasan rencana kerja kandidat dengan target strategis departemen.',
                    'dev_personal' => 'Menyelaraskan rencana kerja harian dengan target jangka menengah organisasi.',
                ],
                [
                    'key'          => 'penyelesaian_masalah',
                    'label'        => 'Penyelesaian Masalah',
                    'score'        => $papi_to_5( ( $papi( 'I' ) + $papi( 'K' ) + ( $iq_pct / 11.1 ) ) / 3.0 ),
                    'target'       => 3,
                    'low_desc'     => 'Cenderung menunda pengambilan keputusan karena pertimbangan berbagai hal.',
                    'high_desc'    => 'Berani mengambil keputusan dengan mempertimbangkan alternatif pemecahan masalah terbaik.',
                    'strength'     => 'Tegas dan berani mengambil keputusan dengan mempertimbangkan alternatif solusi terbaik.',
                    'weakness'     => 'Cenderung berhati-hati atau menunda pengambilan keputusan saat menghadapi kendala baru',
                    'dev_company'  => 'Memberikan wewenang pengambilan keputusan operasional secara bertahap dengan pendampingan.',
                    'dev_personal' => 'Melatih ketegasan dalam memilih solusi praktis berdasarkan analisis risiko terukur.',
                ],
            ],
        ];

        // Calculate Match Percentage (rasio capaian vs standar target, capped 100% per aspek)
        $all_aspects = [];
        $ratio_sum = 0.0;
        foreach ( $groups as $items ) {
            foreach ( $items as $item ) {
                $all_aspects[] = $item;
                $ratio_sum += min( 1.0, $item['score'] / max( 1, $item['target'] ) );
            }
        }
        $aspect_count = max( 1, count( $all_aspects ) );
        $match_pct = round( ( $ratio_sum / $aspect_count ) * 100.0, 2 );
        if ( $fallback_total_score > 0 && empty( $subtests ) && ! $has_papi ) {
            $match_pct = round( min( 100.0, $fallback_total_score ), 2 );
        }

        $recommendation = $match_pct >= 80.0 ? 'Disarankan' : ( $match_pct >= 65.0 ? 'Dipertimbangkan' : 'Tidak Disarankan' );

        // Strengths (score >= 4)
        $strength_candidates = array_filter( $all_aspects, static fn ( array $a ): bool => $a['score'] >= 4 );
        usort( $strength_candidates, static fn ( array $a, array $b ): int => $b['score'] <=> $a['score'] );
        $strengths = array_map( static fn ( array $a ): string => $a['strength'], array_slice( $strength_candidates, 0, 4 ) );
        if ( empty( $strengths ) ) {
            $strengths[] = 'Belum ada aspek yang menonjol di atas standar jabatan yang ditetapkan; kandidat menunjukkan capaian yang merata pada taraf dasar.';
        }

        // Areas for improvement (3 lowest aspects)
        $sorted_low = $all_aspects;
        usort( $sorted_low, static fn ( array $a, array $b ): int => $a['score'] <=> $b['score'] );
        $bottom_three = array_slice( $sorted_low, 0, 3 );
        $areas_for_improvement = array_map( static fn ( array $a ): string => $a['weakness'], $bottom_three );
        $dev_company = array_map( static fn ( array $a ): string => $a['dev_company'], $bottom_three );
        $dev_personal = array_map( static fn ( array $a ): string => $a['dev_personal'], $bottom_three );

        // Dynamic 4-paragraph Uraian Kepribadian (Page 5)
        $intel_avg = array_sum( array_column( $groups['Kemampuan Intelektual'], 'score' ) ) / 4.0;
        $work_avg  = array_sum( array_column( $groups['Sikap Dan Cara Kerja'], 'score' ) ) / 3.0;
        $pers_avg  = array_sum( array_column( $groups['Kepribadian'], 'score' ) ) / 3.0;
        $lead_avg  = array_sum( array_column( $groups['Leadership'], 'score' ) ) / 3.0;

        $p1 = "Sdr. {$candidate_name} memiliki kapasitas logika berpikir dan penalaran yang " . ( $intel_avg >= 3.5 ? 'baik' : 'cukup memadai' ) . " dalam mengolah informasi konkret maupun abstrak. Kemampuannya dalam memproses data numerik tergolong " . ( $sub_pct['berhitung'] >= 60 ? 'cepat dan akurat' : 'cukup' ) . ", serta memiliki pemahaman verbal untuk menangkap instruksi kerja lisan maupun tulisan.";
        $p2 = "Dalam aspek sikap dan cara kerja, kandidat menunjukkan komitmen penyelesaian tugas yang " . ( $work_avg >= 3.5 ? 'tinggi dan terorganisir' : 'cukup stabil' ) . ". Ia " . ( $papi( 'Z' ) >= 5 ? 'cukup terbuka terhadap perubahan alur kerja baru' : 'lebih nyaman bekerja dengan prosedur dan pola kerja yang terstruktur jelas' ) . ", serta menjaga keteraturan dalam menjalankan tugas operasional.";
        $p3 = "Ia merupakan pribadi dengan dorongan berprestasi yang " . ( $papi( 'A' ) >= 5 ? 'kuat' : 'moderat' ) . " dan memiliki minat untuk bekerja secara kooperatif bersama rekan kerja. Dalam lingkungan sosial, kandidat " . ( $pers_avg >= 3.5 ? 'mudah berinteraksi, komunikatif, dan mampu menjaga hubungan tim yang harmonis' : 'cenderung lebih fokus pada penyelesaian tugas individual namun tetap bersedia berkoordinasi' ) . ".";
        $p4 = "Pada aspek potensi kepemimpinan, kandidat " . ( $lead_avg >= 3.5 ? 'cukup percaya diri mengambil peran mengarahkan tim dan berani mengambil keputusan' : 'lebih nyaman menjalankan tanggung jawab sesuai arahan prosedur yang jelas dan membutuhkan pendampingan dalam perencanaan strategis' ) . ".";

        // Learning Agility Index (Page 8, scale 55..145)
        $to_lai = static fn ( float $pct ): int => (int) round( max( 55, min( 145, 65 + ( $pct * 0.72 ) ) ) );
        $lai_criteria = [
            [
                'name'  => 'Speed & Accuracy',
                'sub'   => 'Kecepatan & Ketelitian',
                'score' => $to_lai( ( $sub_pct['berhitung'] * 0.65 ) + ( $papi( 'D' ) * 3.8 ) ),
            ],
            [
                'name'  => 'Reasoning',
                'sub'   => 'Penalaran Logis',
                'score' => $to_lai( ( $sub_pct['abstraksi'] + $sub_pct['gabungan'] ) / 2.0 ),
            ],
            [
                'name'  => 'Focus & Attention',
                'sub'   => 'Fokus & Daya Konsentrasi',
                'score' => $to_lai( ( $sub_pct['gabungan'] + $sub_pct['hubungan'] ) / 2.0 ),
            ],
            [
                'name'  => 'Numerical Ability',
                'sub'   => 'Kecakapan Numerik',
                'score' => $to_lai( $sub_pct['berhitung'] ),
            ],
            [
                'name'  => 'Technical Problem Solving',
                'sub'   => 'Pemecahan Masalah Teknis',
                'score' => $to_lai( ( $sub_pct['abstraksi'] * 0.6 ) + ( $iq_pct * 0.4 ) ),
            ],
        ];

        $gtq = (int) round( array_sum( array_column( $lai_criteria, 'score' ) ) / count( $lai_criteria ) );
        $gtq_label = $gtq >= 123 ? 'Tinggi' : ( $gtq >= 93 ? 'Rata-Rata / Sedang' : 'Rendah' );

        $lai_sorted = $lai_criteria;
        usort( $lai_sorted, static fn ( array $a, array $b ): int => $b['score'] <=> $a['score'] );
        $lai_strengths = [];
        $lai_weaknesses = [];
        foreach ( $lai_sorted as $lc ) {
            if ( $lc['score'] >= 93 ) {
                $lai_strengths[] = $lc['name'] . ' (' . $lc['score'] . ') — ' . $lc['sub'];
            } else {
                $lai_weaknesses[] = $lc['name'] . ' (' . $lc['score'] . ') — ' . $lc['sub'];
            }
        }
        if ( empty( $lai_strengths ) ) {
            $lai_strengths[] = 'Menunjukkan ketekunan dasar dalam menyelesaikan rangkaian tugas adaptif.';
        }
        if ( empty( $lai_weaknesses ) ) {
            $lai_weaknesses[] = 'Seluruh dimensi ketangkasan belajar berada pada taraf rata-rata hingga tinggi.';
        }

        // Dynamic SWOT (Strengths, Weaknesses, Opportunities, Threats)
        $swot_strengths = array_slice( $strengths, 0, 3 );
        $swot_weaknesses = array_slice( $areas_for_improvement, 0, 3 );
        $swot_opportunities = array_slice( $dev_company, 0, 2 );
        $swot_opportunities[] = $gtq >= 93
            ? "Kapasitas belajar (GTQ {$gtq}) mendukung penugasan pada proyek lintas fungsi dan pelatihan lanjutan."
            : 'Berpotensi berkembang optimal melalui pelatihan terstruktur dengan SOP dan target bertahap.';

        $swot_threats = [];
        if ( ! empty( $disc_eval['narrative']['is_advance'] ) ) {
            $swot_threats[] = 'Profil DISC menunjukkan indikasi kondisi khusus (Advance/Invalid) sehingga berisiko mengalami ketegangan peran jika ekspektasi jabatan tidak dikomunikasikan dengan jelas.';
        }
        if ( $has_papi && ( (int) ( $pscores['Z'] ?? 5 ) <= 3 ) ) {
            $swot_threats[] = 'Perubahan mendadak tanpa sosialisasi awal berpotensi menurunkan kenyamanan dan kecepatan adaptasi kerja.';
        }
        if ( $has_papi && ( (int) ( $pscores['K'] ?? 5 ) >= 8 || (int) ( $pscores['I'] ?? 5 ) <= 2 ) ) {
            $swot_threats[] = 'Perlu pengelolaan komunikasi dan pengambilan keputusan di situasi krisis agar tidak menimbulkan gesekan atau penundaan eksekusi.';
        }
        if ( empty( $swot_threats ) ) {
            $swot_threats[] = 'Beban kerja mendadak dengan target ambigu tanpa arahan prioritas yang jelas dapat memengaruhi konsistensi performa.';
            $swot_threats[] = 'Kurangnya umpan balik berkala dapat memperlambat akselerasi kompetensi pada area pengembangan.';
        }

        return [
            'groups'                => $groups,
            'match_pct'             => $match_pct,
            'recommendation'        => $recommendation,
            'narrative_paragraphs'  => [ $p1, $p2, $p3, $p4 ],
            'strengths'             => $strengths,
            'areas_for_improvement' => $areas_for_improvement,
            'dev_company'           => $dev_company,
            'dev_personal'          => $dev_personal,
            'swot'                  => [
                'strengths'     => $swot_strengths,
                'weaknesses'    => $swot_weaknesses,
                'opportunities' => $swot_opportunities,
                'threats'       => array_slice( $swot_threats, 0, 3 ),
            ],
            'lai_criteria'          => $lai_criteria,
            'gtq'                   => $gtq,
            'gtq_label'             => $gtq_label,
            'lai_strengths'         => array_slice( $lai_strengths, 0, 3 ),
            'lai_weaknesses'        => array_slice( $lai_weaknesses, 0, 3 ),
        ];
    }

    /**
     * Build dynamic Indonesian DISC personality narrative matching Page 12 of report assesment.pdf.
     *
     * @param string $code
     * @param string $candidate_name
     * @param string[] $flags
     * @return array<string, mixed>
     */
    private function get_disc_narrative( string $code, string $candidate_name, array $flags ): array {
        $primary = substr( $code, 0, 1 );
        $secondary = strlen( $code ) > 1 ? substr( $code, 1, 1 ) : '';

        $profiles = [
            'D' => [
                'general'     => "{$candidate_name} merupakan pribadi yang berorientasi pada hasil, tegas, dan berani mengambil tantangan baru. Ia menyukai kemandirian dalam bekerja, bergerak cepat menuju target, serta mampu mengambil keputusan secara langsung ketika menghadapi persoalan operasional.",
                'communication' => 'Gaya komunikasinya lugas, langsung pada inti persoalan, dan berfokus pada pencapaian target. Ia lebih menghargai efisiensi waktu daripada diskusi yang terlalu bertele-tele.',
                'environment' => 'Lingkungan kerja yang dinamis, memiliki target pencapaian yang menantang, otonomi pengambilan keputusan, dan penghargaan berbasis kinerja.',
                'pressure'    => 'Di bawah tekanan tinggi, kandidat cenderung mengambil alih kendali dan bertindak lebih tegas, namun perlu menjaga kesabaran agar tidak terkesan terlalu mendominasi atau kurang mendengarkan masukan tim.',
            ],
            'I' => [
                'general'     => "{$candidate_name} senang menghadapi hal-hal baru dan menjalin relasi dengan orang lain. Ia memiliki antusiasme tinggi, karisma, dan berbakat memotivasi rekan kerja. Sebagai pribadi yang hangat dan ekspresif, ia mudah berbaur serta menjadi pendengar yang baik dalam kelompoknya.",
                'communication' => 'Dalam berkomunikasi, kandidat menyampaikan pandangan secara persuasif, optimis, dan ekspresif. Ia mampu mencairkan suasana kerja serta membangun jejaring interpersonal dengan cepat.',
                'environment' => 'Lingkungan kerja yang kolaboratif, ramah, minim konflik kaku, dan memberikan ruang untuk berinteraksi aktif dengan tim, pelanggan, maupun mitra.',
                'pressure'    => 'Dalam situasi menekan, ia cenderung menghindari konfrontasi langsung karena ingin menjaga hubungan tetap harmonis, sehingga terkadang terlalu toleran terhadap ketidakefisienan.',
            ],
            'S' => [
                'general'     => "{$candidate_name} merupakan pribadi yang tenang, sabar, loyal, dan dapat diandalkan dalam tim. Ia menyukai stabilitas, konsistensi prosedur, serta bersedia membantu rekan kerja demi menjaga keharmonisan dan keberlangsungan tugas kelompok.",
                'communication' => 'Gaya komunikasinya sopan, penuh empati, dan mengutamakan musyawarah untuk mencapai titik temu bersama tanpa menimbulkan gesekan sosial.',
                'environment' => 'Lingkungan kerja yang suportif, terstruktur dengan jelas, stabil, dan mengedepankan kerja sama tim jangka panjang.',
                'pressure'    => 'Saat menghadapi tekanan mendadak atau perubahan cepat, kandidat membutuhkan kejelasan arahan dan waktu adaptasi agar tetap merasa aman dalam menjaga kualitas kerjanya.',
            ],
            'C' => [
                'general'     => "{$candidate_name} memiliki ketelitian tinggi, pemikiran analitis, dan komitmen kuat terhadap standar kualitas serta prosedur. Ia terbiasa memeriksa data dan fakta secara cermat sebelum mengambil kesimpulan atau tindakan.",
                'communication' => 'Gaya komunikasinya terstruktur, objektif, berbasis data, dan hati-hati. Ia menghargai kejelasan instruksi dan argumentasi yang logis.',
                'environment' => 'Lingkungan kerja yang tertib, memiliki SOP yang jelas, menghargai akurasi, dan memberi waktu memadai untuk analisis mendalam.',
                'pressure'    => 'Di bawah tekanan, kandidat cenderung menarik diri untuk menganalisis situasi atau menjadi sangat perfeksionis, sehingga terkadang memperlambat pengambilan keputusan cepat.',
            ],
        ];

        $base = $profiles[ $primary ] ?? $profiles['S'];
        $archetypes = $this->get_disc_archetype_map();
        $archetype_info = $archetypes[ $code ] ?? ( $archetypes[ $primary . $secondary ] ?? ( $archetypes[ $primary ] ?? null ) );
        if ( is_array( $archetype_info ) ) {
            $base['archetype'] = $archetype_info['title'];
            $base['general']   = "{$candidate_name} ({$code} — {$archetype_info['title']}): {$archetype_info['desc']}";
        } elseif ( '' !== $secondary && isset( $profiles[ $secondary ] ) ) {
            $blend_notes = [
                'D' => 'Kombinasi dengan dimensi Dominance memperkuat keberaniannya dalam mendorong penyelesaian target.',
                'I' => 'Kombinasi dengan dimensi Influence memperkuat keluwesan komunikasi dan kemampuan persuasinya.',
                'S' => 'Kombinasi dengan dimensi Steadiness memperkuat kesabaran, ketekunan, dan loyalitas dalam kerja tim.',
                'C' => 'Kombinasi dengan dimensi Compliance memperkuat ketelitian, kepatuhan prosedur, dan pemikiran analitisnya.',
            ];
            $base['archetype'] = $code;
            $base['general'] .= ' ' . ( $blend_notes[ $secondary ] ?? '' );
        } else {
            $base['archetype'] = $code;
        }

        $advance_notes = [];
        if ( in_array( 'uppershift', $flags, true ) ) {
            $advance_notes[] = 'Profil Change berada di atas garis 0 (Uppershift): mengindikasikan peserta berusaha menampilkan kapasitas maksimal untuk menyesuaikan diri dengan tuntutan peran baru.';
        }
        if ( in_array( 'undershift', $flags, true ) ) {
            $advance_notes[] = 'Profil Change berada di bawah garis 0 (Undershift): mengindikasikan adanya beban ekspektasi atau tekanan psikologis yang membuat peserta merasa perlu dukungan lebih lanjut.';
        }
        if ( in_array( 'tight', $flags, true ) ) {
            $advance_notes[] = 'Profil Change berada pada rentang sempit -2 sampai 2 (Tight): mengindikasikan peserta cenderung menahan ekspresi diri yang sebenarnya akibat kehati-hatian terhadap aturan atau struktur otoritas.';
        }
        if ( in_array( 'overshift', $flags, true ) ) {
            $advance_notes[] = 'Profil Change menunjukkan fluktuasi ekstrem (Overshift): mengindikasikan ketegangan antara perilaku alami dengan tuntutan lingkungan kerja saat ini.';
        }

        $base['is_advance']    = ! empty( $flags );
        $base['advance_notes'] = $advance_notes;
        return $base;
    }

    /**
     * Master 20-dimension PAPI Kostick Classic interpretations (PT Daya Adicipta Wisesa).
     *
     * @return array<string, array<string, string>>
     */
    private function get_papi_master_interpretations(): array {
        return [
            'N' => [
                'group'    => 'Arah Kerja',
                'name'     => 'Need to Finish Task (Kebutuhan Menyelesaikan Tugas)',
                'low'      => 'Cenderung fleksibel dalam menyelesaikan tugas; dapat berpindah ke pekerjaan lain sebelum tugas sebelumnya benar-benar selesai.',
                'mid'      => 'Memiliki dorongan penyelesaian tugas yang cukup; umumnya mampu menyelesaikan pekerjaan sesuai prioritas.',
                'high'     => 'Sangat berorientasi pada penyelesaian tugas; cenderung ingin menuntaskan pekerjaan satu per satu dan menjaga komitmen terhadap hasil.',
                'strength' => 'Persisten, bertanggung jawab terhadap penyelesaian pekerjaan, dan berorientasi pada hasil.',
                'risk'     => 'Dapat terlalu terpaku menyelesaikan pekerjaan sendiri, sulit melepas tugas, atau kurang fleksibel ketika prioritas berubah.',
            ],
            'G' => [
                'group'    => 'Arah Kerja',
                'name'     => 'Hard Intense Worker (Peran Pekerja Keras)',
                'low'      => 'Cenderung memilih ritme kerja yang lebih terukur; tidak selalu terdorong untuk mengerahkan usaha secara intens.',
                'mid'      => 'Memiliki intensitas kerja yang cukup dan dapat menyesuaikan usaha dengan tuntutan pekerjaan.',
                'high'     => 'Cenderung memiliki dorongan kerja yang tinggi, tekun, dan bersedia mengerahkan usaha besar untuk menyelesaikan tanggung jawab.',
                'strength' => 'Tekun, memiliki daya juang, dan bersedia bekerja keras.',
                'risk'     => 'Berpotensi memaksakan diri atau kurang memperhatikan keseimbangan kerja.',
            ],
            'A' => [
                'group'    => 'Arah Kerja',
                'name'     => 'Need to Achieve (Kebutuhan Berprestasi)',
                'low'      => 'Cenderung tidak terlalu menonjolkan pencapaian pribadi; lebih nyaman bekerja dengan target yang realistis dan stabil.',
                'mid'      => 'Memiliki motivasi pencapaian yang cukup; mampu bekerja berdasarkan target dan standar yang ditetapkan.',
                'high'     => 'Memiliki dorongan berprestasi yang kuat; cenderung menyukai tantangan, target, dan pencapaian yang lebih tinggi.',
                'strength' => 'Ambisius, berorientasi pada hasil, dan termotivasi mencapai target.',
                'risk'     => 'Dapat terlalu kompetitif atau menetapkan standar terlalu tinggi.',
            ],
            'L' => [
                'group'    => 'Kepemimpinan',
                'name'     => 'Leadership Role (Peran Kepemimpinan)',
                'low'      => 'Cenderung tidak mencari posisi memimpin; lebih nyaman menjalankan tanggung jawab individual atau menjadi bagian dari tim.',
                'mid'      => 'Dapat mengambil peran kepemimpinan ketika diperlukan, meskipun tidak selalu menjadi inisiator.',
                'high'     => 'Cenderung aktif mengambil peran memimpin, mengarahkan orang lain, dan bertanggung jawab terhadap aktivitas kelompok.',
                'strength' => 'Inisiatif kepemimpinan, keberanian mengambil tanggung jawab, dan kemampuan mengarahkan.',
                'risk'     => 'Dapat terlalu dominan atau kurang memberi ruang kepada anggota tim.',
            ],
            'P' => [
                'group'    => 'Kepemimpinan',
                'name'     => 'Need to Control Others (Kebutuhan Mengendalikan Orang Lain)',
                'low'      => 'Cenderung tidak terlalu membutuhkan kontrol terhadap orang lain; memberikan ruang kemandirian dan menghindari pengaturan berlebihan.',
                'mid'      => 'Memiliki kebutuhan pengendalian yang cukup; dapat mengarahkan orang lain sesuai tanggung jawabnya.',
                'high'     => 'Memiliki kebutuhan tinggi untuk mengendalikan, mengarahkan, dan memastikan orang lain menjalankan tugas sesuai harapan.',
                'strength' => 'Tegas, mampu mengarahkan, dan memiliki orientasi pengawasan.',
                'risk'     => 'Cenderung micromanaging atau kurang memberikan kepercayaan.',
            ],
            'I' => [
                'group'    => 'Kepemimpinan',
                'name'     => 'Ease in Decision Making (Kemudahan Mengambil Keputusan)',
                'low'      => 'Cenderung berhati-hati atau membutuhkan pertimbangan lebih sebelum memutuskan sesuatu.',
                'mid'      => 'Memiliki kecenderungan pengambilan keputusan yang cukup seimbang; mempertimbangkan situasi sebelum bertindak.',
                'high'     => 'Cenderung cepat menentukan keputusan dan mengambil tindakan ketika menghadapi persoalan.',
                'strength' => 'Tegas, responsif, dan tidak mudah terhambat oleh keraguan.',
                'risk'     => 'Dapat terburu-buru mengambil keputusan atau kurang mempertimbangkan konsekuensi.',
            ],
            'T' => [
                'group'    => 'Aktivitas / Tempo Kerja',
                'name'     => 'Pace (Tempo Aktivitas Kerja)',
                'low'      => 'Cenderung menyukai ritme kerja yang lebih tenang, stabil, dan tidak terlalu banyak aktivitas bersamaan.',
                'mid'      => 'Memiliki tempo kerja yang cukup; mampu menyesuaikan kecepatan dengan tuntutan pekerjaan.',
                'high'     => 'Cenderung menyukai aktivitas yang padat, ritme kerja cepat, dan pekerjaan dengan variasi kegiatan.',
                'strength' => 'Aktif, responsif, dan mampu menghadapi pekerjaan dengan tempo tinggi.',
                'risk'     => 'Terburu-buru, mudah bosan saat monoton, atau kurang memberi waktu untuk pemeriksaan ulang.',
            ],
            'V' => [
                'group'    => 'Aktivitas / Tempo Kerja',
                'name'     => 'Vigorous Type (Energi Fisik & Semangat)',
                'low'      => 'Cenderung menunjukkan gaya kerja yang lebih tenang dan tidak terlalu ekspresif dalam aktivitas fisik.',
                'mid'      => 'Memiliki tingkat energi dan semangat yang cukup untuk memenuhi tuntutan aktivitas kerja maupun lapangan.',
                'high'     => 'Cenderung aktif, energik, dan menunjukkan antusiasme tinggi dalam menjalankan pekerjaan.',
                'strength' => 'Antusias, aktif, dan memiliki semangat kerja.',
                'risk'     => 'Dapat kurang sabar menghadapi ritme lambat.',
            ],
            'X' => [
                'group'    => 'Sikap Sosial',
                'name'     => 'Need to be Noticed (Kebutuhan Diperhatikan)',
                'low'      => 'Sederhana, cenderung bersahaja, tidak membutuhkan perhatian terbuka dan nyaman bekerja tanpa menjadi pusat perhatian.',
                'mid'      => 'Memiliki kebutuhan pengakuan yang cukup; dapat menerima apresiasi tanpa harus selalu menjadi pusat perhatian.',
                'high'     => 'Memiliki kebutuhan tinggi untuk diperhatikan, dikenal, dan memperoleh pengakuan atas kontribusinya.',
                'strength' => 'Percaya diri, ekspresif, dan mampu tampil di hadapan orang lain.',
                'risk'     => 'Terlalu mencari pengakuan atau sensitif terhadap kurangnya apresiasi.',
            ],
            'S' => [
                'group'    => 'Sikap Sosial',
                'name'     => 'Social Extension (Peran Hubungan Sosial)',
                'low'      => 'Cenderung lebih selektif dalam berinteraksi dan nyaman dengan komunikasi yang terarah serta seperlunya.',
                'mid'      => 'Memiliki kecenderungan interaksi sosial yang cukup dan dapat menyesuaikan diri dengan kebutuhan komunikasi.',
                'high'     => 'Percaya diri dalam pergaulan, mudah berinteraksi, membangun relasi, dan aktif menjalin komunikasi dengan berbagai pihak.',
                'strength' => 'Komunikatif, mudah membangun jaringan, dan adaptif dalam lingkungan sosial.',
                'risk'     => 'Dapat terlalu banyak menghabiskan waktu untuk interaksi sosial.',
            ],
            'B' => [
                'group'    => 'Sikap Sosial',
                'name'     => 'Need to Belong to Groups (Kebutuhan Bagian Kelompok)',
                'low'      => 'Cenderung mandiri dan tidak terlalu membutuhkan keterikatan kelompok untuk merasa nyaman bekerja.',
                'mid'      => 'Memiliki kebutuhan sosial yang cukup; dapat bekerja secara individual maupun dalam kelompok.',
                'high'     => 'Suka bergabung dengan kelompok, memiliki kebutuhan tinggi untuk bekerja bersama tim dan memperoleh penerimaan sosial.',
                'strength' => 'Kooperatif, mudah membangun kebersamaan, dan memperhatikan hubungan tim.',
                'risk'     => 'Dapat terlalu bergantung pada penerimaan kelompok atau menghindari keputusan tidak populer.',
            ],
            'O' => [
                'group'    => 'Sikap Sosial',
                'name'     => 'Need for Closeness and Affection (Kedekatan Interpersonal)',
                'low'      => 'Cenderung menjaga jarak profesional dan tidak terlalu membutuhkan kedekatan personal dalam pekerjaan.',
                'mid'      => 'Memiliki kebutuhan kedekatan interpersonal yang cukup; dapat menjaga hubungan profesional sekaligus membangun keakraban.',
                'high'     => 'Peka akan kebutuhan orang lain, membutuhkan hubungan yang dekat, hangat, dan suportif dengan rekan kerja.',
                'strength' => 'Empatik, suportif, dan mampu membangun hubungan interpersonal yang baik.',
                'risk'     => 'Dapat terlalu melibatkan perasaan dalam hubungan kerja atau sensitif terhadap penolakan.',
            ],
            'R' => [
                'group'    => 'Gaya Kerja',
                'name'     => 'Theoretical Type (Berpikir Teoretis)',
                'low'      => 'Tipe pelaksana yang praktis dan pragmatis; lebih menyukai penerapan langsung daripada pembahasan konseptual.',
                'mid'      => 'Memiliki ketertarikan yang cukup terhadap konsep dan analisis, namun tetap mempertimbangkan penerapan praktis.',
                'high'     => 'Cenderung tertarik pada teori, analisis, pemahaman konsep, dan pendekatan sistematis dalam memecahkan masalah.',
                'strength' => 'Analitis, konseptual, dan tertarik memahami alasan di balik suatu proses.',
                'risk'     => 'Dapat terlalu lama menganalisis atau kurang cepat menerapkan solusi praktis.',
            ],
            'D' => [
                'group'    => 'Gaya Kerja',
                'name'     => 'Interest in Working with Details (Minat Detail)',
                'low'      => 'Cenderung melihat pekerjaan secara garis besar dan tidak terlalu tertarik pada detail kecil.',
                'mid'      => 'Memiliki perhatian terhadap detail yang cukup dan mampu menyesuaikan tingkat ketelitian dengan kebutuhan pekerjaan.',
                'high'     => 'Tertarik menangani sendiri pekerjaan detail, memperhatikan ketepatan informasi, dan cermat memeriksa akurasi.',
                'strength' => 'Teliti, cermat, dan memperhatikan akurasi.',
                'risk'     => 'Dapat terlalu fokus pada detail hingga memperlambat penyelesaian pekerjaan.',
            ],
            'C' => [
                'group'    => 'Gaya Kerja',
                'name'     => 'Organized Type (Keteraturan Kerja)',
                'low'      => 'Cenderung fleksibel dan tidak terlalu bergantung pada struktur atau perencanaan yang kaku.',
                'mid'      => 'Memiliki kecenderungan keteraturan yang cukup; dapat mengikuti sistem dan menyesuaikan diri terhadap perubahan.',
                'high'     => 'Cenderung menyukai keteraturan, perencanaan, sistem kerja, dan pengorganisasian aktivitas secara terstruktur.',
                'strength' => 'Terorganisasi, sistematis, dan mampu menjaga keteraturan pekerjaan.',
                'risk'     => 'Dapat terlalu kaku atau sulit menghadapi perubahan mendadak.',
            ],
            'Z' => [
                'group'    => 'Tempramen',
                'name'     => 'Need for Change (Kebutuhan Perubahan)',
                'low'      => 'Cenderung menyukai stabilitas, rutinitas, dan pola kerja yang sudah dikenal; hanya menerima perubahan jika alasannya jelas.',
                'mid'      => 'Memiliki kebutuhan perubahan yang moderat; dapat menerima perubahan jika alasan dan tujuannya jelas.',
                'high'     => 'Cenderung menyukai variasi, pembaruan, dan perubahan dalam pekerjaan; pada skor ekstrem dapat mudah bosan pada rutinitas.',
                'strength' => 'Adaptif, terbuka terhadap pembaruan, dan tertarik pada inovasi.',
                'risk'     => 'Tidak sabar terhadap rutinitas atau kurang konsisten mempertahankan proses berjalan.',
            ],
            'E' => [
                'group'    => 'Tempramen',
                'name'     => 'Emotional Resistant (Pengendalian Emosi)',
                'low'      => 'Cenderung lebih ekspresif dalam menunjukkan respons emosional dan lebih mudah terpengaruh oleh situasi.',
                'mid'      => 'Memiliki pengendalian respons emosional yang cukup; dapat menyesuaikan respons dengan situasi.',
                'high'     => 'Cenderung mampu menjaga ekspresi dan respons emosional serta tetap tenang dan terkendali dalam situasi menekan.',
                'strength' => 'Tenang, mampu menjaga profesionalitas, dan terkendali.',
                'risk'     => 'Dapat terlalu menahan emosi atau terlihat tertutup.',
            ],
            'K' => [
                'group'    => 'Tempramen',
                'name'     => 'Need to be Forceful (Ketegasan / Agresivitas)',
                'low'      => 'Cenderung menghindari konfrontasi dan lebih memilih pendekatan yang damai serta diplomasi.',
                'mid'      => 'Cenderung menjaga keharmonisan, namun tetap mampu mempertahankan pendapat saat diperlukan.',
                'high'     => 'Cenderung tegas, kompetitif, dan berani menghadapi perbedaan pendapat; pada skor ekstrem perlu diperhatikan kecenderungan defensif/agresif.',
                'strength' => 'Tegas, berani menyampaikan pendapat, dan berprinsip kuat.',
                'risk'     => 'Dapat konfrontatif, defensif terhadap kritik, atau terlalu memaksakan kehendak.',
            ],
            'F' => [
                'group'    => 'Keikutsertaan / Sikap Sebagai Bawahan',
                'name'     => 'Need to Support Authority (Dukungan terhadap Atasan)',
                'low'      => 'Cenderung mandiri dan tidak terlalu membutuhkan keterikatan atau kedekatan dengan figur otoritas.',
                'mid'      => 'Loyal dan dapat bekerja sama dengan atasan serta memberikan dukungan sesuai kebutuhan pekerjaan.',
                'high'     => 'Cenderung memiliki kebutuhan tinggi untuk mendukung atasan, memperoleh arahan, dan menjaga hubungan kerja dengan otoritas.',
                'strength' => 'Kooperatif, suportif, dan mampu bekerja dalam struktur organisasi.',
                'risk'     => 'Dapat terlalu bergantung pada arahan atasan.',
            ],
            'W' => [
                'group'    => 'Keikutsertaan / Sikap Sebagai Bawahan',
                'name'     => 'Need for Rules and Supervision (Kebutuhan Aturan & Pengawasan)',
                'low'      => 'Cenderung mandiri dan tidak terlalu membutuhkan pengawasan atau instruksi yang terperinci.',
                'mid'      => 'Memiliki kebutuhan terhadap aturan dan pengawasan yang cukup; dapat bekerja mandiri dalam batas prosedur yang jelas.',
                'high'     => 'Cenderung membutuhkan aturan, pengarahan awal, tolok ukur keberhasilan, dan pengawasan yang jelas.',
                'strength' => 'Patuh terhadap prosedur dan nyaman bekerja dengan pedoman yang jelas.',
                'risk'     => 'Dapat terlalu bergantung pada instruksi atau kesulitan dalam kondisi tidak terstruktur.',
            ],
        ];
    }

    /**
     * Evaluate Pauli / Kraepelin test column responses using the HR workbook metrics.
     *
     * @param array<int, array<string, mixed>> $columns
     * @param string $completed_at
     * @return array<string, mixed>
     */
    public function evaluate_pauli( array $columns, string $completed_at = '' ): array {
        if ( empty( $columns ) ) {
            return [
                'has_data'         => false,
                'completed_at'     => $completed_at,
                'column_count'     => 0,
                'column_totals'    => [],
                'pauli_matrix'     => [],
                'trend_values'     => [],
                'period_deviations' => [],
                'jumlah'           => 0,
                'raw_total'        => 0,
                'carryover_enabled' => false,
                'total_correct'    => 0,
                'rata_rata'        => 0.0,
                'tinggi'           => 0,
                'tempat_puncak'    => [ 'column' => 0, 'value' => 0 ],
                'terendah'         => [ 'column' => 0, 'value' => 0 ],
                'total_simpangan'  => 0.0,
                'simpangan'        => 0.0,
                'salah_count'      => 0,
                'salah_pct'        => 0.0,
                'corrections_known' => false,
                'dibetulkan_count' => 0,
                'dibetulkan_pct'   => 0.0,
                'trend_slope'      => 0.0,
                'trend_label'      => 'Belum Ada Data',
                'categories'       => [
                    'kecepatan'  => 'Belum Ada Data',
                    'ketelitian' => 'Belum Ada Data',
                    'kestabilan' => 'Belum Ada Data',
                    'daya_tahan' => 'Belum Ada Data',
                ],
                'summary'          => 'Data pengerjaan tes Pauli belum tersedia.',
            ];
        }

        usort(
            $columns,
            static fn ( array $a, array $b ): int => (int) ( $a['column'] ?? 0 ) <=> (int) ( $b['column'] ?? 0 )
        );

        $column_totals = [];
        $pauli_matrix = [
            [ 'label' => '1', 'values' => [] ],
            [ 'label' => '2', 'values' => [] ],
            [ 'label' => '3', 'values' => [] ],
            [ 'label' => 'Total', 'values' => [] ],
        ];
        $jumlah        = 0;
        $raw_total     = 0;
        $total_correct = 0;
        $salah_count   = 0;
        $carryover     = 0;
        $corrections_known = ! empty( $columns );
        $dibetulkan_count = 0;
        $carry_enabled = ! empty( $columns )
            && count(
                array_filter(
                    $columns,
                    static fn ( array $column ): bool => 180 === (int) ( $column['period_seconds'] ?? 0 )
                )
            ) === count( $columns );
        $peak_col      = 1;
        $peak_val      = -1;
        $min_col       = 1;
        $min_val       = PHP_INT_MAX;

        foreach ( $columns as $idx => $col ) {
            $col_num  = (int) ( $col['column'] ?? ( $idx + 1 ) );
            $answered = (int) ( $col['total_answered'] ?? 0 );
            $correct  = (int) ( $col['total_correct'] ?? (int) round( (float) ( $col['score'] ?? 0 ) ) );
            $wrong    = (int) ( $col['total_wrong'] ?? max( 0, $answered - $correct ) );
            $raw_worked = $answered > 0 ? $answered : $correct;
            $carry_in = $carryover;
            $kurun1 = $carry_in > 0
                ? min( $raw_worked, self::PAULI_GROUP_SIZE - $carry_in )
                : 0;
            $remaining = $raw_worked - $kurun1;
            $kurun3 = $remaining > 0
                ? ( ( $remaining % self::PAULI_GROUP_SIZE ) ?: self::PAULI_GROUP_SIZE )
                : 0;
            $kurun2 = $remaining - $kurun3;
            $carryover = ( $carry_in + $raw_worked ) % self::PAULI_GROUP_SIZE;

            $column_totals[] = [
                'column'   => $col_num,
                'worked'   => $raw_worked,
                'actual'   => $raw_worked,
                'carryover' => $carry_in,
                'kurun1'   => $kurun1,
                'kurun2'   => $kurun2,
                'kurun3'   => $kurun3,
                'correct'  => $correct,
                'wrong'    => $wrong,
            ];
            $pauli_matrix[0]['values'][] = $kurun1;
            $pauli_matrix[1]['values'][] = $kurun2;
            $pauli_matrix[2]['values'][] = $kurun3;
            $pauli_matrix[3]['values'][] = $raw_worked;

            $jumlah        += $raw_worked;
            $raw_total     += $raw_worked;
            $total_correct += $correct;
            $salah_count   += $wrong;
            $corrections_known = $corrections_known
                && true === ( $col['corrections_known'] ?? false );
            $dibetulkan_count += max( 0, (int) ( $col['corrected_count'] ?? 0 ) );

            if ( $raw_worked > $peak_val ) {
                $peak_val = $raw_worked;
                $peak_col = $col_num;
            }
            if ( $raw_worked < $min_val ) {
                $min_val = $raw_worked;
                $min_col = $col_num;
            }
        }

        $col_count = count( $column_totals );
        $rata_rata = $col_count > 0 ? round( $jumlah / $col_count, 2 ) : 0.0;
        $tinggi    = $col_count > 0 ? max( 0, $peak_val - $min_val ) : 0;
        $salah_pct = round( $salah_count * 0.25, 2 );
        $dibetulkan_pct = $corrections_known ? round( $dibetulkan_count * 0.25, 2 ) : 0.0;

        $worked_vals = array_column( $column_totals, 'worked' );
        $trend_anchors = [];
        foreach ( array_chunk( $column_totals, 4 ) as $period_group ) {
            $group_values = array_column( $period_group, 'worked' );
            $first_period = (float) ( $period_group[0]['column'] ?? 0 );
            $last_period = (float) ( $period_group[ count( $period_group ) - 1 ]['column'] ?? $first_period );
            $trend_anchors[] = [
                'column' => ( $first_period + $last_period ) / 2,
                'value' => array_sum( $group_values ) / count( $group_values ),
            ];
        }
        $trend_at = static function ( float $period ) use ( $trend_anchors ): float {
            $anchor_count = count( $trend_anchors );
            if ( 1 >= $anchor_count ) {
                return (float) ( $trend_anchors[0]['value'] ?? 0 );
            }

            if ( $period <= (float) $trend_anchors[0]['column'] ) {
                $left = $trend_anchors[0];
                $right = $trend_anchors[1];
            } elseif ( $period >= (float) $trend_anchors[ $anchor_count - 1 ]['column'] ) {
                $left = $trend_anchors[ $anchor_count - 2 ];
                $right = $trend_anchors[ $anchor_count - 1 ];
            } else {
                $left = $trend_anchors[0];
                $right = $trend_anchors[1];
                for ( $anchor_index = 1; $anchor_index < $anchor_count; $anchor_index++ ) {
                    if ( $period <= (float) $trend_anchors[ $anchor_index ]['column'] ) {
                        $left = $trend_anchors[ $anchor_index - 1 ];
                        $right = $trend_anchors[ $anchor_index ];
                        break;
                    }
                }
            }

            $span = (float) $right['column'] - (float) $left['column'];
            if ( 0.0 === $span ) {
                return (float) $right['value'];
            }
            $ratio = ( $period - (float) $left['column'] ) / $span;
            return (float) $left['value'] + ( $ratio * ( (float) $right['value'] - (float) $left['value'] ) );
        };
        $trend_values = [];
        $period_deviations = [];
        $total_simpangan = 0.0;
        $deviation_start = $col_count >= 5 ? 2 : 0;
        $deviation_end = $col_count >= 5 ? $col_count - 2 : $col_count;
        foreach ( $column_totals as $index => $period ) {
            $trend_value = $trend_at( (float) $period['column'] );
            $trend_values[] = [
                'column' => (int) $period['column'],
                'value'  => $trend_value,
            ];
            if ( $index >= $deviation_start && $index < $deviation_end ) {
                $deviation = abs( (float) $worked_vals[ $index ] - $trend_value );
                $total_simpangan += $deviation;
                $period_deviations[] = [
                    'column' => (int) $period['column'],
                    'value' => $deviation,
                ];
            }
        }
        $total_simpangan = round( $total_simpangan, 4 );
        $simpangan = $jumlah > 0 ? ( 125 / $jumlah ) * $total_simpangan : 0.0;

        // Trend comparison: first half vs second half
        $half        = max( 1, (int) floor( $col_count / 2 ) );
        $first_half  = array_slice( $worked_vals, 0, $half );
        $second_half = array_slice( $worked_vals, $half );
        $avg_first   = ! empty( $first_half ) ? array_sum( $first_half ) / count( $first_half ) : $rata_rata;
        $avg_second  = ! empty( $second_half ) ? array_sum( $second_half ) / count( $second_half ) : $rata_rata;
        $trend_delta = round( $avg_second - $avg_first, 2 );

        if ( $trend_delta >= 2.0 ) {
            $trend_label = 'Meningkat (Energi Kerja Positif)';
        } elseif ( $trend_delta <= -2.0 ) {
            $trend_label = 'Menurun (Cenderung Mengalami Kelelahan)';
        } else {
            $trend_label = 'Stabil / Konsisten';
        }

        $kecepatan = $rata_rata >= 45
            ? 'Baik Sekali'
            : ( $rata_rata >= 32 ? 'Baik' : ( $rata_rata >= 20 ? 'Sedang' : 'Kurang' ) );

        $ketelitian = $salah_pct <= 1.0
            ? 'Sangat Teliti'
            : ( $salah_pct <= 2.5 ? 'Teliti' : ( $salah_pct <= 5.0 ? 'Cukup Teliti' : 'Kurang Teliti' ) );

        $rel_range = $rata_rata > 0 ? ( $tinggi / $rata_rata ) : 0.0;
        $kestabilan = ( $simpangan <= 3.0 && $rel_range <= 0.35 )
            ? 'Stabil'
            : ( ( $simpangan <= 6.0 && $rel_range <= 0.6 ) ? 'Cukup Stabil' : 'Fluktuatif' );

        $daya_tahan = $trend_delta >= -1.5 && $col_count >= 2
            ? ( $trend_delta >= 1.5 ? 'Tinggi' : 'Baik / Konsisten' )
            : 'Perlu Peningkatan Daya Tahan';

        $summary = sprintf(
            'Jumlah %d pada %d periode (LQ %.2f, puncak periode %d = %d, tinggi %d, total simpangan %.4f, simpangan %.7f). Terdapat %d kesalahan (%.2f%%).',
            $jumlah,
            $col_count,
            $rata_rata,
            $peak_col,
            $peak_val,
            $tinggi,
            $total_simpangan,
            $simpangan,
            $salah_count,
            $salah_pct
        );

        return [
            'has_data'         => $jumlah > 0,
            'completed_at'     => $completed_at,
            'column_count'     => $col_count,
            'column_totals'    => $column_totals,
            'pauli_matrix'     => $pauli_matrix,
            'trend_values'     => $trend_values,
            'period_deviations' => $period_deviations,
            'jumlah'           => $jumlah,
            'raw_total'        => $raw_total,
            'carryover_enabled' => $carry_enabled,
            'total_correct'    => $total_correct,
            'rata_rata'        => $rata_rata,
            'tinggi'           => $tinggi,
            'tempat_puncak'    => [ 'column' => $peak_col, 'value' => $peak_val ],
            'terendah'         => [ 'column' => $min_col, 'value' => $min_val ],
            'total_simpangan'  => $total_simpangan,
            'simpangan'        => $simpangan,
            'salah_count'      => $salah_count,
            'salah_pct'        => $salah_pct,
            'corrections_known' => $corrections_known,
            'dibetulkan_count' => $corrections_known ? $dibetulkan_count : 0,
            'dibetulkan_pct'   => $dibetulkan_pct,
            'trend_slope'      => $trend_delta,
            'trend_label'      => $trend_label,
            'categories'       => [
                'kecepatan'  => $kecepatan,
                'ketelitian' => $ketelitian,
                'kestabilan' => $kestabilan,
                'daya_tahan' => $daya_tahan,
            ],
            'summary'          => $summary,
        ];
    }

    /**
     * Convert IST / TIKI Standard Weight (SW 58..140) to IQ (37..160)
     * matching the HR workbook Gesamt SW -> IQ norm table (SW 100 = IQ 100, step 1.5).
     */
    public function calculate_iq_from_sw( int $sw ): int {
        $clamped_sw = max( 58, min( 140, $sw ) );
        return max( 37, min( 160, (int) round( 100 + ( ( $clamped_sw - 100 ) * 1.5 ) ) ) );
    }

    /**
     * Convert raw cognitive score & candidate age into Standard Weight (SW) using age-band norms.
     */
    public function calculate_sw_from_raw( int $raw, int $max_raw, int $age = 25 ): int {
        if ( $max_raw <= 0 ) {
            return 100;
        }
        $pct = max( 0.0, min( 1.0, $raw / $max_raw ) );
        // Base SW from percentage (center 55% -> SW 100, range 58..140)
        $base_sw = 58 + ( $pct * 82.0 );
        // Age adjustment matching IST adult age brackets (peak 21-25, slight positive allowance >=31)
        $age_offset = 0.0;
        if ( $age > 0 && $age <= 20 ) {
            $age_offset = 1.5;
        } elseif ( $age >= 26 && $age <= 30 ) {
            $age_offset = 1.0;
        } elseif ( $age >= 31 && $age <= 35 ) {
            $age_offset = 2.5;
        } elseif ( $age >= 36 && $age <= 40 ) {
            $age_offset = 4.0;
        } elseif ( $age > 40 ) {
            $age_offset = 5.5;
        }
        return max( 58, min( 140, (int) round( $base_sw + $age_offset ) ) );
    }

    /**
     * Map raw DISC counts to -8..+8 graph scale using standard 24-item DISC Classic norm tables.
     */
    private function map_disc_raw_to_graph( string $graph_type, string $dim, int $raw ): float {
        $most_tables = [
            'D' => [ 0 => -8, 1 => -6, 2 => -5, 3 => -4, 4 => -3, 5 => -2, 6 => -1, 7 => 0, 8 => 1, 9 => 2, 10 => 3, 11 => 4, 12 => 5, 13 => 5.5, 14 => 6, 15 => 6.5, 16 => 7, 17 => 7.5, 18 => 8 ],
            'I' => [ 0 => -8, 1 => -6, 2 => -4.5, 3 => -3, 4 => -1.5, 5 => 0, 6 => 1.5, 7 => 3, 8 => 4.5, 9 => 5.5, 10 => 6.5, 11 => 7, 12 => 7.5, 13 => 8 ],
            'S' => [ 0 => -8, 1 => -6.5, 2 => -5, 3 => -3.5, 4 => -2, 5 => -0.5, 6 => 1, 7 => 2.5, 8 => 4, 9 => 5, 10 => 6, 11 => 7, 12 => 7.5, 13 => 8 ],
            'C' => [ 0 => -8, 1 => -6, 2 => -4.5, 3 => -3, 4 => -1, 5 => 1, 6 => 3, 7 => 4.5, 8 => 6, 9 => 7, 10 => 7.5, 11 => 8 ],
        ];
        $least_tables = [
            'D' => [ 0 => 8, 1 => 6.5, 2 => 5, 3 => 3.5, 4 => 2, 5 => 0.5, 6 => -1, 7 => -2, 8 => -3, 9 => -4, 10 => -5, 11 => -6, 12 => -6.5, 13 => -7, 14 => -7.5, 15 => -8 ],
            'I' => [ 0 => 8, 1 => 6, 2 => 4.5, 3 => 3, 4 => 1.5, 5 => 0, 6 => -1.5, 7 => -3, 8 => -4.5, 9 => -5.5, 10 => -6.5, 11 => -7.5, 12 => -8 ],
            'S' => [ 0 => 8, 1 => 6.5, 2 => 5, 3 => 3.5, 4 => 2, 5 => 0.5, 6 => -1, 7 => -2.5, 8 => -4, 9 => -5, 10 => -6, 11 => -7, 12 => -7.5, 13 => -8 ],
            'C' => [ 0 => 8, 1 => 6.5, 2 => 5, 3 => 3.5, 4 => 2, 5 => 0, 6 => -1.5, 7 => -3, 8 => -4.5, 9 => -6, 10 => -7, 11 => -7.5, 12 => -8 ],
        ];

        if ( 'most' === $graph_type && isset( $most_tables[ $dim ] ) ) {
            $tbl = $most_tables[ $dim ];
            $clamped = max( 0, min( max( array_keys( $tbl ) ), $raw ) );
            return (float) ( $tbl[ $clamped ] ?? 8.0 );
        }
        if ( 'least' === $graph_type && isset( $least_tables[ $dim ] ) ) {
            $tbl = $least_tables[ $dim ];
            $clamped = max( 0, min( max( array_keys( $tbl ) ), $raw ) );
            return (float) ( $tbl[ $clamped ] ?? -8.0 );
        }

        // CHANGE / Perceived Self (-24..+24 -> -8..+8)
        $clamped_chg = max( -16, min( 16, $raw ) );
        return max( -8.0, min( 8.0, round( $clamped_chg * 0.65, 1 ) ) );
    }

    /**
     * 28 Indonesian DISC Profile Archetypes matching the HR workbook.
     *
     * @return array<string, array{title: string, desc: string}>
     */
    private function get_disc_archetype_map(): array {
        return [
            'D'   => [ 'title' => 'Director / Pengarah', 'desc' => 'Tegas, berorientasi hasil, berani mengambil keputusan cepat, serta menyukai tantangan dan otonomi kerja.' ],
            'DI'  => [ 'title' => 'Inspirational / Penggerak', 'desc' => 'Proaktif dan persuasif; mampu memotivasi orang lain untuk bergerak menuju target ambisius dengan energi tinggi.' ],
            'DIC' => [ 'title' => 'Result-Driven Communicator', 'desc' => 'Memadukan ketegasan, kemampuan persuasi, dan ketelitian analisis dalam mengeksekusi target strategis.' ],
            'DIS' => [ 'title' => 'Achiever / Pencapai', 'desc' => 'Berfokus pada penyelesaian tugas nyata melalui kerja sama aktif, ketekunan, dan dorongan pencapaian.' ],
            'DC'  => [ 'title' => 'Creative / Kreator', 'desc' => 'Berpikir kritis, berorientasi standar tinggi, cepat menemukan solusi inovatif, dan tidak mudah puas dengan hasil biasa.' ],
            'DS'  => [ 'title' => 'Attainer / Penuntas', 'desc' => 'Determinasi kuat dalam menyelesaikan pekerjaan hingga tuntas dengan ketekunan dan fokus tinggi pada sasaran.' ],
            'I'   => [ 'title' => 'Promoter / Promotor', 'desc' => 'Antusias, ekspresif, hangat, dan mudah membangun relasi sosial serta suasana tim yang positif.' ],
            'ID'  => [ 'title' => 'Persuader / Persuasif', 'desc' => 'Meyakinkan, optimis, dan berorientasi target; unggul dalam memengaruhi pihak lain dan membuka peluang baru.' ],
            'IDC' => [ 'title' => 'Adaptive Influencer', 'desc' => 'Luas dalam komunikasi, cepat mengambil inisiatif, namun tetap mempertimbangkan kualitas dan detail rencana.' ],
            'IDS' => [ 'title' => 'Relational Driver', 'desc' => 'Mendorong pencapaian tim lewat pendekatan interpersonal yang hangat, suportif, dan penuh semangat.' ],
            'IC'  => [ 'title' => 'Appraiser / Penilai', 'desc' => 'Kreatif dan analitis; mampu mengomunikasikan ide secara terstruktur dengan memperhatikan standar kualitas.' ],
            'ICS' => [ 'title' => 'Collaborative Analyst', 'desc' => 'Menjaga hubungan baik sambil memastikan pekerjaan berjalan tertib sesuai prosedur dan data.' ],
            'IS'  => [ 'title' => 'Counselor / Konselor', 'desc' => 'Ramah, empatik, pendengar yang baik, dan mampu menciptakan keharmonisan dalam kerja sama tim.' ],
            'ISC' => [ 'title' => 'Supportive Coordinator', 'desc' => 'Kooperatif, komunikatif, dan rapi dalam mengelola proses kerja bersama lintas bagian.' ],
            'ISD' => [ 'title' => 'Harmonious Achiever', 'desc' => 'Mengutamakan relasi yang solid namun tetap memiliki inisiatif untuk menuntaskan tanggung jawab.' ],
            'S'   => [ 'title' => 'Specialist / Spesialis', 'desc' => 'Tenang, sabar, konsisten, loyal, dan dapat diandalkan dalam menjalankan tugas rutin maupun prosedur baku.' ],
            'SI'  => [ 'title' => 'Agent / Agen', 'desc' => 'Penuh empati, komunikatif, sabar, dan membangun kepercayaan tim melalui pendekatan yang bersahabat.' ],
            'SIC' => [ 'title' => 'Methodical Supporter', 'desc' => 'Tekun, kooperatif, dan teliti dalam menindaklanjuti detail operasional secara konsisten.' ],
            'SC'  => [ 'title' => 'Perfectionist / Perfeksionis', 'desc' => 'Cermat, sistematis, sabar, dan berkomitmen menjaga akurasi serta kepatuhan terhadap SOP.' ],
            'SCI' => [ 'title' => 'Structured Collaborator', 'desc' => 'Teratur, berorientasi kualitas, sekaligus mampu berkomunikasi secara santun dengan tim.' ],
            'SD'  => [ 'title' => 'Persistent Finisher', 'desc' => 'Stabil dan gigih; bekerja tekun mengikuti jalur yang jelas hingga target operasional tercapai.' ],
            'SDC' => [ 'title' => 'Steady Executor', 'desc' => 'Konsisten, terukur, dan disiplin menjaga mutu penyelesaian pekerjaan di bawah tenggat.' ],
            'C'   => [ 'title' => 'Objective Thinker / Pemikir Objektif', 'desc' => 'Analitis, berbasis fakta, teliti, dan mengutamakan logika serta ketepatan standar kerja.' ],
            'CD'  => [ 'title' => 'Developer / Pengembang', 'desc' => 'Kritis, mandiri, dan perfeksionis dalam merancang sistem atau solusi kerja yang efisien.' ],
            'CDS' => [ 'title' => 'Systematic Planner', 'desc' => 'Terencana, tegas dalam standar mutu, dan konsisten mengawal pelaksanaan hingga tuntas.' ],
            'CI'  => [ 'title' => 'Articulate Analyst', 'desc' => 'Mampu menerjemahkan analisis data yang kompleks menjadi komunikasi yang jelas dan persuasif.' ],
            'CIS' => [ 'title' => 'Quality Mediator', 'desc' => 'Menjaga akurasi teknis sekaligus memperhatikan keseimbangan komunikasi dan kestabilan tim.' ],
            'CS'  => [ 'title' => 'Investigator / Peneliti', 'desc' => 'Sabar, objektif, dan tekun menelusuri data secara mendalam sebelum mengambil kesimpulan.' ],
            'CSI' => [ 'title' => 'Detail-Oriented Advisor', 'desc' => 'Teliti, stabil, dan komunikatif dalam memberikan masukan berbasis data yang akurat.' ],
        ];
    }
}
