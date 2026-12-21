<?php

if ( ! function_exists( 'recruitment_get_pauli_config' ) ) {
    function recruitment_get_pauli_config(): array {
        $defaults = [
            'duration_minutes' => 60,
            'columns' => 10,
            'numbers_per_column' => 50,
            'interval_seconds' => 60,
            'randomize' => true,
        ];
        $saved = (array) get_option( 'recruitment_psychotest_pauli_config', [] );
        $config = wp_parse_args( $saved, $defaults );
        $config['duration_minutes'] = max( 5, absint( $config['duration_minutes'] ) );
        $config['columns'] = intdiv( $config['duration_minutes'] + 2, 3 );
        $config['numbers_per_column'] = min( 60, max( 10, absint( $config['numbers_per_column'] ) ) );
        $config['interval_seconds'] = 180;
        return $config;
    }
}

/**
 * Candidate-facing Pauli assessment session controller.
 */
class Recruitment_Pauli_Assessment {

    private const USER_META_KEY = 'recruitment_pauli_assessment';
    private const IQ_USER_META_KEY = 'recruitment_iq_assessment';
    private const COLUMN_DURATION = 180;
    private const SEGMENT_COUNT = 20;
    private const ANSWER_WIDTH = 3;
    private const GRID_COLUMN_COUNT = 20;
    private const GRID_ROWS_PER_COLUMN = 100;
    private const GRID_BATCH_PAIRS = self::GRID_COLUMN_COUNT * self::GRID_ROWS_PER_COLUMN;

    private Recruitment_Database $database;

    public function __construct() {
        $this->database = new Recruitment_Database();
    }

    public function handle_admin_reset(): void {
        if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Anda tidak memiliki izin untuk mereset tes Pauli.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }

        $candidate_id = isset( $_POST['candidate_id'] ) && is_scalar( $_POST['candidate_id'] )
            ? absint( wp_unslash( (string) $_POST['candidate_id'] ) )
            : 0;
        $application_id = isset( $_POST['application_id'] ) && is_scalar( $_POST['application_id'] )
            ? absint( wp_unslash( (string) $_POST['application_id'] ) )
            : 0;
        if ( $candidate_id < 1 || $application_id < 1 ) {
            wp_die( esc_html__( 'Kandidat atau lamaran untuk reset Pauli tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
        }
        check_admin_referer( 'daw_reset_pauli_assessment_' . $candidate_id . '_' . $application_id );

        $scoped_option = recruitment_assessment_option_name( $candidate_id, self::USER_META_KEY, $application_id );
        $legacy_option = recruitment_assessment_option_name( $candidate_id, self::USER_META_KEY );
        $state_stores = [
            [ 'option', $scoped_option, 0, get_option( $scoped_option, null ) ],
            [ 'option', $legacy_option, 0, get_option( $legacy_option, null ) ],
            [ 'meta', self::USER_META_KEY . '_' . $application_id, $candidate_id, get_user_meta( $candidate_id, self::USER_META_KEY . '_' . $application_id, true ) ],
            [ 'meta', self::USER_META_KEY, $candidate_id, get_user_meta( $candidate_id, self::USER_META_KEY, true ) ],
        ];
        $reset_state = null;
        foreach ( $state_stores as $store ) {
            if ( recruitment_assessment_state_matches_candidate( $store[3], $candidate_id, $application_id ) ) {
                $reset_state = $store[3];
                break;
            }
        }
        $response_ids = is_array( $reset_state )
            ? array_values( array_filter( array_map( 'absint', array_column( (array) ( $reset_state['columns'] ?? [] ), 'response_id' ) ) ) )
            : [];

        $pauli_tests = $this->database->get_pauli_assessment( true );
        $test_id = absint( $pauli_tests[0]['ID'] ?? 0 );
        if ( $this->database->has_error() || $test_id < 1 ) {
            wp_die( esc_html__( 'Tes Pauli tidak dapat diverifikasi. Tidak ada perubahan yang dilakukan.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
        }

        $result = $this->database->reset_pauli_assessment( $candidate_id, $application_id, $test_id, $response_ids );
        if ( empty( $result['success'] ) ) {
            wp_die( esc_html( $result['error'] ?? 'Reset tes Pauli gagal.' ), '', [ 'response' => 500 ] );
        }

        foreach ( $state_stores as $store ) {
            if ( ! recruitment_assessment_state_matches_candidate( $store[3], $candidate_id, $application_id ) ) {
                continue;
            }
            if ( 'option' === $store[0] ) {
                delete_option( $store[1] );
                if ( recruitment_assessment_state_matches_candidate( get_option( $store[1], null ), $candidate_id, $application_id ) ) {
                    update_option( $store[1], [], false );
                }
            } else {
                delete_user_meta( $store[2], $store[1] );
                if ( recruitment_assessment_state_matches_candidate( get_user_meta( $store[2], $store[1], true ), $candidate_id, $application_id ) ) {
                    update_user_meta( $store[2], $store[1], [] );
                }
            }
        }

        $redirect_url = add_query_arg(
            [
                'page' => 'recruitment-applicants',
                'candidate_id' => $candidate_id,
                'application_id' => $application_id,
                'pauli_reset' => 'success',
            ],
            admin_url( 'admin.php' )
        );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    public function handle_public_request(): void {
        if ( 'psych-pauli' !== sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) ) ) {
            return;
        }

        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login' ) );
            exit;
        }

        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        $state = is_array( $state ) ? $state : [];
        $expired_legacy_session = (int) ( $state['candidate_id'] ?? 0 ) === $candidate_id
            && $this->is_expired_legacy_session( $state );
        if ( 'active' === ( $state['status'] ?? '' )
            && (int) ( $state['candidate_id'] ?? 0 ) === $candidate_id
            && ! $expired_legacy_session ) {
            $this->upgrade_session( $user_id, $state );
        }
        if ( 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            if ( $expired_legacy_session ) {
                wp_die( esc_html__( 'Sesi Pauli lama telah melewati batas waktu dan perlu ditinjau tim HR sebelum diselesaikan.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
            }
            $this->handle_advance_request( $user_id, $candidate_id, $state );
        }

        if ( '1' === sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) ) ) {
            $application_id = recruitment_get_psychotest_application_id();
            if ( ! in_array( $state['status'] ?? '', [ 'active', 'complete' ], true )
                || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
                if ( ! recruitment_is_psychotest_test_enabled( 'pauli' ) ) {
                    wp_die( esc_html__( 'Tes PAULI sedang tidak tersedia untuk sesi online. Silakan periksa jadwal dengan tim HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
                }
                recruitment_require_psychotest_preparation( $application_id );
                $this->start_session( $user_id, $candidate_id, $application_id );
            } elseif ( absint( $state['application_id'] ?? 0 ) > 0 && absint( $state['application_id'] ) !== $application_id ) {
                wp_die( esc_html__( 'Sesi Tes Pauli ini terhubung ke lamaran lain.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
            }
            $arguments = $application_id > 0 ? [ 'application_id' => $application_id ] : [];
            wp_safe_redirect( recruitment_get_public_url( 'psych-pauli', $arguments ) );
            exit;
        }

        if ( 'active' === ( $state['status'] ?? '' )
            && (int) ( $state['candidate_id'] ?? 0 ) === $candidate_id
            && ! $expired_legacy_session ) {
            $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
        }
    }

    public function save_column_ajax(): void {
        check_ajax_referer( 'recruitment_pauli_save_column', 'nonce' );
        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            $database_error = $this->database->has_error();
            wp_send_json_error(
                [ 'message' => $database_error ? 'Koneksi Oracle belum tersedia.' : 'Profil kandidat tidak valid.' ],
                $database_error ? 503 : 403
            );
        }

        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        if ( ! is_array( $state ) || 'active' !== ( $state['status'] ?? '' ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_send_json_error( [ 'message' => 'Sesi tes Pauli tidak aktif.' ], 409 );
        }

        $segment = absint( wp_unslash( $_POST['segment'] ?? 0 ) );
        $current_segment = absint( $state['current_segment'] ?? 0 );
        $column_count = count( (array) ( $state['columns'] ?? [] ) );
        $session_deadline = absint( $state['deadline'] ?? 0 );
        $session_expired = $session_deadline > 0 && time() >= $session_deadline;
        if ( $segment >= $column_count || ( $session_expired && $segment !== $column_count - 1 ) ) {
            wp_send_json_error( [ 'message' => 'Kolom ini sudah berakhir. Halaman akan beralih ke kolom berikutnya.' ], 409 );
        }
        if ( $segment > $current_segment && ! $session_expired ) {
            $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
            if ( 'active' !== ( $state['status'] ?? '' ) ) {
                wp_send_json_error( [ 'message' => 'Sesi tes Pauli tidak aktif.' ], 409 );
            }
            if ( $segment > absint( $state['current_segment'] ?? 0 ) ) {
                wp_send_json_error( [ 'message' => 'Periode berikutnya belum dimulai.' ], 409 );
            }
        }

        $answers = wp_unslash( $_POST['answers'] ?? '' );
        $column = $state['columns'][ $segment ] ?? [];
        $answer_count = max( 0, count( (array) ( $column['numbers'] ?? [] ) ) - 1 );
        $answer_width = absint( $state['answer_width'] ?? 1 );
        if ( ! is_string( $answers ) || ! $this->is_valid_answers( $answers, $answer_width, $answer_count ) ) {
            wp_send_json_error( [ 'message' => 'Jawaban kolom Pauli tidak valid.' ], 400 );
        }
        if ( 'grid' === ( $state['interface'] ?? '' ) ) {
            $existing_answers = (string) ( $column['answers'] ?? '' );
            $existing_count = $this->count_answered_answers( $existing_answers, $answer_width );
            $submitted_count = $this->count_answered_answers( $answers, $answer_width );
            if ( $segment < absint( $state['current_segment'] ?? 0 ) && $submitted_count !== $existing_count ) {
                wp_send_json_error( [ 'message' => 'Jawaban periode lama hanya dapat dikoreksi, bukan ditambah.' ], 409 );
            }
            if ( ! $this->answers_are_sequential( $answers, $answer_width ) ) {
                wp_send_json_error( [ 'message' => 'Jawaban Pauli harus diisi berurutan.' ], 400 );
            }
        }

        $saved = $this->save_column( $state, $segment, $answers );
        if ( empty( $saved['success'] ) ) {
            wp_send_json_error( [ 'message' => (string) ( $saved['error'] ?? 'Jawaban belum tersimpan.' ) ], 500 );
        }
        if ( $session_expired ) {
            $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
        } else {
            recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        }
        wp_send_json_success( [ 'saved' => true ] );
    }

    public function extend_column_ajax(): void {
        check_ajax_referer( 'recruitment_pauli_extend_column', 'nonce' );
        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            $database_error = $this->database->has_error();
            wp_send_json_error(
                [ 'message' => $database_error ? 'Koneksi Oracle belum tersedia.' : 'Profil kandidat tidak valid.' ],
                $database_error ? 503 : 403
            );
        }

        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        if ( ! is_array( $state ) || 'active' !== ( $state['status'] ?? '' ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_send_json_error( [ 'message' => 'Sesi tes Pauli tidak aktif.' ], 409 );
        }

        $segment = absint( wp_unslash( $_POST['segment'] ?? 0 ) );
        $columns = (array) ( $state['columns'] ?? [] );
        if ( ! isset( $columns[ $segment ] ) ) {
            wp_send_json_error( [ 'message' => 'Periode Pauli tidak ditemukan.' ], 400 );
        }

        $current_segment = absint( $state['current_segment'] ?? 0 );
        if ( $segment > $current_segment || time() >= $this->get_segment_deadline( $state, $segment ) ) {
            $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
            if ( 'active' !== ( $state['status'] ?? '' ) || $segment !== absint( $state['current_segment'] ?? 0 ) ) {
                wp_send_json_error( [ 'message' => 'Periode Pauli sudah berganti.' ], 409 );
            }
        }
        if ( $segment !== absint( $state['current_segment'] ?? 0 )
            || time() >= absint( $state['deadline'] ?? 0 ) ) {
            wp_send_json_error( [ 'message' => 'Periode Pauli sudah berakhir.' ], 409 );
        }

        $expected_count = absint( wp_unslash( $_POST['answer_count'] ?? 0 ) );
        $column = $state['columns'][ $segment ];
        $answer_count = max( 0, count( (array) ( $column['numbers'] ?? [] ) ) - 1 );
        if ( $expected_count > $answer_count ) {
            wp_send_json_error( [ 'message' => 'Jumlah soal Pauli tidak sesuai dengan sesi.' ], 409 );
        }
        if ( $expected_count < $answer_count ) {
            wp_send_json_success(
                [
                    'numbers' => array_slice( (array) $column['numbers'], $expected_count + 1 ),
                    'answer_count' => $answer_count,
                ]
            );
        }

        $extension = $this->extend_column( $state, $segment );
        if ( empty( $extension['success'] ) ) {
            wp_send_json_error( [ 'message' => (string) ( $extension['error'] ?? 'Soal Pauli gagal ditambahkan.' ) ], 500 );
        }
        recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        wp_send_json_success(
            [
                'numbers' => $extension['numbers'],
                'answer_count' => $extension['answer_count'],
            ]
        );
    }

    public function load_column_ajax(): void {
        check_ajax_referer( 'recruitment_pauli_load_column', 'nonce' );
        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            $database_error = $this->database->has_error();
            wp_send_json_error(
                [ 'message' => $database_error ? 'Koneksi Oracle belum tersedia.' : 'Profil kandidat tidak valid.' ],
                $database_error ? 503 : 403
            );
        }

        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        if ( ! is_array( $state ) || 'active' !== ( $state['status'] ?? '' ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_send_json_error( [ 'message' => 'Sesi tes Pauli tidak aktif.' ], 409 );
        }

        $segment = absint( wp_unslash( $_POST['segment'] ?? 0 ) );
        $columns = (array) ( $state['columns'] ?? [] );
        $column_count = count( $columns );
        if ( ! isset( $columns[ $segment ] ) ) {
            wp_send_json_error( [ 'message' => 'Periode Pauli tidak ditemukan.' ], 400 );
        }

        $session_deadline = absint( $state['deadline'] ?? 0 );
        $session_expired = $session_deadline > 0 && time() >= $session_deadline;
        if ( $session_expired ) {
            if ( $segment !== $column_count - 1 ) {
                wp_send_json_error( [ 'message' => 'Waktu tes Pauli telah habis.' ], 409 );
            }
        } else {
            if ( $segment > absint( $state['current_segment'] ?? 0 ) ) {
                $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
            }
            if ( 'active' !== ( $state['status'] ?? '' )
                || $segment > absint( $state['current_segment'] ?? 0 ) ) {
                wp_send_json_error( [ 'message' => 'Periode Pauli belum dimulai atau sudah berganti.' ], 409 );
            }
        }

        $column = $state['columns'][ $segment ];
        $numbers = array_map( 'absint', (array) ( $column['numbers'] ?? [] ) );
        $answer_count = count( $numbers ) - 1;
        $answers = (string) ( $column['answers'] ?? '' );
        $answer_width = absint( $state['answer_width'] ?? 1 );
        if ( 1 > $answer_count || ! $this->is_valid_answers( $answers, $answer_width, $answer_count ) ) {
            wp_send_json_error( [ 'message' => 'Data periode Pauli tidak valid.' ], 500 );
        }

        $cursor_offset = strpos( $answers, str_repeat( '-', $answer_width ) );
        $cursor = false === $cursor_offset ? $answer_count : intdiv( $cursor_offset, $answer_width );
        $answered_total = 0;
        $correct_count = 0;
        foreach ( $columns as $column_index => $session_column ) {
            if ( $column_index > $segment ) {
                break;
            }
            $answered_total += $this->count_answered_answers(
                (string) ( $session_column['answers'] ?? '' ),
                absint( $session_column['answer_width'] ?? $answer_width )
            );
            $correct_count += $this->count_correct_answers( $session_column );
        }

        wp_send_json_success(
            [
                'segment' => $segment,
                'deadline' => $this->get_segment_deadline( $state, $segment ),
                'numbers' => $numbers,
                'answers' => $answers,
                'cursor' => $cursor,
                'answered' => $answered_total,
                'correct' => $correct_count,
                'incorrect' => $answered_total - $correct_count,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function get_page_view(): array {
        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            return [ 'login_required' => true ];
        }
        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        if ( $candidate_id < 1 || ! is_array( $state ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            return [ 'ready' => false ];
        }
        if ( $this->is_expired_legacy_session( $state ) ) {
            return [
                'error' => 'Sesi Pauli lama telah melewati batas waktu dan perlu ditinjau tim HR sebelum diselesaikan.',
                'needs_hr_review' => true,
            ];
        }
        if ( 'complete' === ( $state['status'] ?? '' ) ) {
            $total_answered = 0;
            foreach ( (array) ( $state['columns'] ?? [] ) as $completed_column ) {
                $total_answered += $this->count_answered_answers(
                    (string) ( $completed_column['answers'] ?? '' ),
                    absint( $completed_column['answer_width'] ?? 1 )
                );
            }
            return [
                'complete' => true,
                'score' => absint( $state['score'] ?? 0 ),
                'column_count' => count( (array) ( $state['columns'] ?? [] ) ),
                'total_answered' => $total_answered,
                'duration_minutes' => $this->get_session_duration_minutes( $state ),
            ];
        }
        if ( 'active' !== ( $state['status'] ?? '' ) ) {
            return [ 'ready' => false ];
        }

        $segment = absint( $state['current_segment'] ?? 0 );
        $column = $state['columns'][ $segment ] ?? null;
        $catalog = $this->database->get_pauli_assessment( true );
        if ( $this->database->has_error() ) {
            return [ 'error' => 'Koneksi Oracle belum tersedia. Silakan coba kembali nanti.' ];
        }
        $test = $catalog[0] ?? [ 'ID' => (int) ( $state['test_id'] ?? 1 ), 'TITLE' => 'Tes Pauli' ];
        $column_count = count( (array) ( $state['columns'] ?? [] ) );
        $total_duration = $this->get_session_duration_seconds( $state );
        if ( ! is_array( $column ) || $segment >= $column_count ) {
            return [ 'error' => 'Konfigurasi tes Pauli tidak lengkap. Silakan hubungi tim HR.' ];
        }

        $numbers = array_map( 'absint', (array) ( $column['numbers'] ?? [] ) );
        $answer_count = max( 1, count( $numbers ) - 1 );
        $answer_width = absint( $state['answer_width'] ?? 1 );

        $started_at = absint( $state['started_at'] ?? 0 );
        $deadline = $started_at + $total_duration;
        $column_deadline = $this->get_segment_deadline( $state, $segment );
        $answers = (string) ( $column['answers'] ?? str_repeat( '-', $answer_count * $answer_width ) );
        $cursor_offset = strpos( $answers, str_repeat( '-', $answer_width ) );
        $cursor = false === $cursor_offset ? $answer_count : intdiv( $cursor_offset, $answer_width );
        $periods = [];
        $is_grid = 'grid' === ( $state['interface'] ?? '' );
        foreach ( (array) ( $state['columns'] ?? [] ) as $period_index => $period ) {
            if ( ! is_array( $period ) ) {
                continue;
            }
            $include_period = $is_grid
                ? (int) $period_index <= $segment
                : (int) $period_index === $segment;
            $periods[] = [
                'segment' => (int) $period_index,
                'deadline' => $this->get_segment_deadline( $state, (int) $period_index ),
                'numbers' => $include_period ? array_map( 'absint', (array) ( $period['numbers'] ?? [] ) ) : [],
                'answers' => $include_period ? (string) ( $period['answers'] ?? '' ) : '',
            ];
        }
        $answered_total = 0;
        $correct_count = 0;
        foreach ( (array) $state['columns'] as $column_index => $session_column ) {
            if ( $column_index > $segment ) {
                break;
            }
            $session_answers = (string) ( $session_column['answers'] ?? '' );
            $answered_total += $this->count_answered_answers( $session_answers, absint( $session_column['answer_width'] ?? 1 ) );
            $correct_count += $this->count_correct_answers( $session_column );
        }

        return [
            'ready' => true,
            'test' => [
                'title' => (string) $test['TITLE'],
                'interface' => $is_grid ? 'grid' : 'sequential',
                'segment' => $segment,
                'segment_count' => $column_count,
                'duration_minutes' => $this->get_session_duration_minutes( $state ),
                'segment_deadline' => $column_deadline,
                'deadline' => $deadline,
                'numbers' => $numbers,
                'number_minimum' => absint( $column['number_minimum'] ?? min( $numbers ) ),
                'number_maximum' => absint( $column['number_maximum'] ?? max( $numbers ) ),
                'answers' => $answers,
                'answer_width' => $answer_width,
                'cursor' => $cursor,
                'answered' => $answered_total,
                'correct' => $correct_count,
                'incorrect' => $answered_total - $correct_count,
            ],
            'periods' => $periods,
            'nonce' => wp_create_nonce( 'recruitment_pauli_save_column' ),
            'extend_nonce' => wp_create_nonce( 'recruitment_pauli_extend_column' ),
            'load_nonce' => wp_create_nonce( 'recruitment_pauli_load_column' ),
            'advance_nonce' => wp_create_nonce( 'recruitment_pauli_advance' ),
            'ajax_url' => admin_url( 'admin-ajax.php' ),
        ];
    }

    private function get_current_candidate_id(): int {
        return recruitment_get_assessment_user_id();
    }

    private function start_session( int $user_id, int $candidate_id, int $application_id ): void {
        if ( ! recruitment_consume_psychotest_consent( 'pauli', $application_id ) ) {
            wp_die( esc_html__( 'Berikan persetujuan tes terlebih dahulu.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        $iq_enabled = recruitment_is_psychotest_test_enabled( 'iq' );
        if ( $iq_enabled ) {
            $iq_state = recruitment_get_assessment_state( $user_id, self::IQ_USER_META_KEY );
            if ( ! is_array( $iq_state ) || 'complete' !== ( $iq_state['status'] ?? '' )
                || (int) ( $iq_state['candidate_id'] ?? 0 ) !== $candidate_id ) {
                wp_die( esc_html__( 'Tes Pauli dapat dimulai setelah Tes IQ kandidat selesai.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
            }
        }

        $global_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
        $test_settings = (array) get_option( 'recruitment_psychotest_tests', [] );
        if ( ( isset( $global_settings['status'] ) && 'active' !== $global_settings['status'] )
            || ( isset( $test_settings['pauli']['active'] ) && empty( $test_settings['pauli']['active'] ) ) ) {
            wp_die( esc_html__( 'Tes Pauli sedang dinonaktifkan oleh tim HR.', 'recruitment-plugin' ) );
        }

        $pauli_cfg = recruitment_get_pauli_config();
        $duration_minutes = max( 5, absint( $pauli_cfg['duration_minutes'] ?? 60 ) );
        $column_count = intdiv( $duration_minutes + 2, 3 );
        $total_duration = $duration_minutes * 60;
        $interval_sec = self::COLUMN_DURATION;
        $should_randomize = ! empty( $pauli_cfg['randomize'] );

        $catalog = $this->database->get_pauli_assessment();
        $test = ! empty( $catalog[0] ) ? $catalog[0] : [ 'ID' => 1 ];
        $raw_questions = is_array( $test['questions'] ?? null ) ? $test['questions'] : [];

        $columns = [];
        for ( $seg = 0; $seg < $column_count; $seg++ ) {
            $q_id = isset( $raw_questions[ $seg ]['id'] ) ? (int) $raw_questions[ $seg ]['id'] : ( $seg + 1 );
            $numbers = 0 === $seg
                ? $this->generate_number_sequence( self::GRID_BATCH_PAIRS, $should_randomize, $seg )
                : [];
            $ans_count = count( $numbers ) - 1;
            $columns[] = [
                'question_id' => $q_id,
                'numbers' => $numbers,
                'number_minimum' => 0,
                'number_maximum' => 9,
                'answers' => 0 < $ans_count ? str_repeat( '-', $ans_count * self::ANSWER_WIDTH ) : '',
                'answer_width' => self::ANSWER_WIDTH,
                'response_id' => 0,
                'score' => 0,
            ];
        }

        $now = time();
        recruitment_update_assessment_state(
            $user_id,
            self::USER_META_KEY,
            [
                'version' => 7,
                'interface' => 'grid',
                'candidate_id' => $candidate_id,
                'application_id' => $application_id,
                'test_id' => (int) $test['ID'],
                'answer_width' => self::ANSWER_WIDTH,
                'status' => 'active',
                'started_at' => $now,
                'deadline' => $now + $total_duration,
                'duration_minutes' => $duration_minutes,
                'initial_pairs' => self::GRID_BATCH_PAIRS,
                'randomize' => $should_randomize,
                'current_segment' => 0,
                'column_count' => $column_count,
                'interval_seconds' => $interval_sec,
                'columns' => $columns,
                'result_id' => 0,
                'score' => 0,
            ]
        );
    }

    /**
     * @return array<int, int>
     */
    private function generate_number_sequence( int $answer_count, bool $randomize, int $segment ): array {
        $numbers = [];
        for ( $index = 0; $index <= $answer_count; $index++ ) {
            $numbers[] = $randomize ? random_int( 0, 9 ) : ( ( $segment + $index ) % 10 );
        }
        return $numbers;
    }

    /**
     * Infer the legacy session's sequence mode before generating more pairs.
     *
     * @param array<int, array<string, mixed>> $columns
     */
    private function infer_sequence_randomization( array $columns, int $pair_count ): bool {
        foreach ( $columns as $segment => $column ) {
            $numbers = array_values( array_map( 'absint', (array) ( $column['numbers'] ?? [] ) ) );
            $sample_count = min( max( 1, $pair_count - 1 ), count( $numbers ) - 1 );
            if ( $sample_count < 1 ) {
                continue;
            }
            if ( array_slice( $numbers, 0, $sample_count + 1 ) !== $this->generate_number_sequence( $sample_count, false, (int) $segment ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Append another batch of answer pairs to an active period.
     *
     * @param array<string, mixed> $state
     * @return array{success: bool, numbers?: array<int, int>, answer_count?: int, error?: string}
     */
    private function extend_column( array &$state, int $segment ): array {
        $column = $state['columns'][ $segment ] ?? null;
        $answer_width = absint( $state['answer_width'] ?? self::ANSWER_WIDTH );
        if ( ! is_array( $column ) || self::ANSWER_WIDTH !== $answer_width ) {
            return [ 'success' => false, 'error' => 'Periode Pauli tidak dapat ditambah.' ];
        }

        $numbers = array_values( array_map( 'absint', (array) ( $column['numbers'] ?? [] ) ) );
        $answers = (string) ( $column['answers'] ?? '' );
        $answer_count = count( $numbers ) - 1;
        if ( 1 > $answer_count || ! $this->is_valid_answers( $answers, $answer_width, $answer_count ) ) {
            return [ 'success' => false, 'error' => 'Data soal Pauli pada periode ini tidak valid.' ];
        }

        $pair_count = max( 10, min( self::GRID_BATCH_PAIRS, absint( $state['initial_pairs'] ?? 50 ) ) );
        $new_numbers = [];
        $last_number = (int) end( $numbers );
        for ( $index = 0; $index < $pair_count; $index++ ) {
            $sequence_index = count( $numbers ) + $index;
            $new_numbers[] = ! empty( $state['randomize'] )
                ? random_int( 0, 9 )
                : ( 'grid' === ( $state['interface'] ?? '' )
                    ? ( ( $last_number + $index + 1 ) % 10 )
                    : ( ( $segment + $sequence_index ) % 10 ) );
        }

        $state['columns'][ $segment ]['numbers'] = array_merge( $numbers, $new_numbers );
        $state['columns'][ $segment ]['answers'] = $answers . str_repeat( str_repeat( '-', $answer_width ), $pair_count );
        $state['columns'][ $segment ]['answer_width'] = $answer_width;

        return [
            'success' => true,
            'numbers' => $new_numbers,
            'answer_count' => $answer_count + $pair_count,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function number_range_for_segment( int $segment ): array {
        $minimum = min( 95, max( 0, $segment * 5 ) );
        return [ $minimum, min( 99, $minimum + 9 ) ];
    }

    /** @param array<string, mixed> $state */
    private function upgrade_session( int $user_id, array &$state ): void {
        $changed = false;
        $original_version = absint( $state['version'] ?? 0 );
        $fixed_length_legacy = $original_version < 5;
        $columns = $state['columns'] ?? [];
        if ( ! is_array( $columns ) ) {
            return;
        }
        foreach ( $columns as &$column ) {
            if ( ! is_array( $column ) ) {
                continue;
            }
            $numbers = array_map( 'absint', (array) ( $column['numbers'] ?? [] ) );
            $answers = (string) ( $column['answers'] ?? '' );
            $answer_width = absint( $column['answer_width'] ?? $state['answer_width'] ?? 1 );
            if ( $fixed_length_legacy && count( $numbers ) < 901 ) {
                for ( $index = count( $numbers ); $index < 901; $index++ ) {
                    $numbers[] = random_int( 0, 9 );
                }
                $column['numbers'] = $numbers;
                $changed = true;
            }
            if ( 1 === $answer_width ) {
                $column['answers'] = self::expand_legacy_answers( $answers, max( 0, count( $numbers ) - 1 ) );
                $column['answer_width'] = self::ANSWER_WIDTH;
                $changed = true;
            } elseif ( self::ANSWER_WIDTH === $answer_width ) {
                $answer_count = max( 0, count( $numbers ) - 1 );
                $expected_length = $answer_count * self::ANSWER_WIDTH;
                $normalized_answers = substr( $answers, 0, $expected_length );
                $missing_answers = $answer_count - intdiv( strlen( $normalized_answers ), self::ANSWER_WIDTH );
                if ( 0 < $missing_answers ) {
                    $normalized_answers .= str_repeat( str_repeat( '-', self::ANSWER_WIDTH ), $missing_answers );
                }
                if ( $normalized_answers !== $answers ) {
                    $column['answers'] = $normalized_answers;
                    $changed = true;
                }
            }
            $column['answer_width'] = self::ANSWER_WIDTH;
            $column['score'] = $this->count_correct_answers( $column );
        }
        unset( $column );
        if ( self::ANSWER_WIDTH !== absint( $state['answer_width'] ?? 0 ) ) {
            $state['answer_width'] = self::ANSWER_WIDTH;
            $state['version'] = 2;
            $changed = true;
        }
        if ( ! in_array( $state['interface'] ?? '', [ 'sequential', 'grid' ], true ) ) {
            $state['interface'] = 'sequential';
            $changed = true;
        }
        if ( ! isset( $state['initial_pairs'] ) ) {
            $pauli_config = recruitment_get_pauli_config();
            $configured_batch = max( 10, min( 60, absint( $pauli_config['numbers_per_column'] ?? 50 ) ) );
            $existing_pairs = max( 0, count( (array) ( $columns[0]['numbers'] ?? [] ) ) - 1 );
            $state['initial_pairs'] = ! $fixed_length_legacy && $existing_pairs >= 10 && $existing_pairs <= 60
                ? $existing_pairs
                : $configured_batch;
            $changed = true;
        }
        if ( ! array_key_exists( 'randomize', $state ) ) {
            $state['randomize'] = $this->infer_sequence_randomization( $columns, absint( $state['initial_pairs'] ?? 50 ) );
            $changed = true;
        }
        if ( $original_version >= 4 && $original_version < 6 ) {
            $state['version'] = 6;
            $changed = true;
        }
        if ( $changed ) {
            $state['columns'] = $columns;
            recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        }
    }

    private static function expand_legacy_answers( string $answers, int $answer_count ): string {
        $legacy_answers = str_pad( substr( $answers, 0, $answer_count ), $answer_count, '-' );
        $expanded_answers = [];
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = $legacy_answers[ $index ];
            $expanded_answers[] = ctype_digit( $answer )
                ? str_pad( $answer, self::ANSWER_WIDTH, '0', STR_PAD_LEFT )
                : str_repeat( '-', self::ANSWER_WIDTH );
        }
        return implode( '', $expanded_answers );
    }

    /**
     * Keep an expired session in the legacy format available for HR review.
     *
     * @param array<string, mixed> $state
     */
    private function is_expired_legacy_session( array $state ): bool {
        if ( 'active' !== ( $state['status'] ?? '' ) || time() < absint( $state['deadline'] ?? 0 ) ) {
            return false;
        }

        $columns = $state['columns'] ?? [];
        if ( ! is_array( $columns ) ) {
            return true;
        }
        $version = absint( $state['version'] ?? 0 );
        foreach ( $columns as $index => $column ) {
            if ( ! is_array( $column ) ) {
                return true;
            }
            $numbers = (array) ( $column['numbers'] ?? [] );
            if ( $version < 5 ) {
                if ( count( $numbers ) < 901 ) {
                    return true;
                }
                continue;
            }
            $answer_width = absint( $column['answer_width'] ?? $state['answer_width'] ?? 0 );
            if ( 7 <= $version && 'grid' === ( $state['interface'] ?? '' ) ) {
                $current_segment = absint( $state['current_segment'] ?? 0 );
                if ( $index > $current_segment && empty( $numbers ) && '' === (string) ( $column['answers'] ?? '' ) ) {
                    continue;
                }
            }
            if (
                2 > count( $numbers )
                || ! in_array( $answer_width, [ 1, self::ANSWER_WIDTH ], true )
                || ( count( $numbers ) - 1 ) * $answer_width !== strlen( (string) ( $column['answers'] ?? '' ) )
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function handle_advance_request( int $user_id, int $candidate_id, array $state ): void {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'recruitment_pauli_advance' ) ) {
            wp_die( esc_html__( 'Permintaan tes tidak valid. Muat ulang halaman dan coba kembali.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        if ( 'advance' !== sanitize_key( wp_unslash( $_POST['pauli_action'] ?? '' ) )
            || 'active' !== ( $state['status'] ?? '' )
            || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_die( esc_html__( 'Sesi tes Pauli tidak aktif atau tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }
        if ( 'grid' === ( $state['interface'] ?? '' ) ) {
            wp_die( esc_html__( 'Periode grid Pauli berganti otomatis sesuai timer.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }

        $segment = absint( wp_unslash( $_POST['segment'] ?? 0 ) );
        $current_segment = absint( $state['current_segment'] ?? 0 );
        if ( $segment !== $current_segment || $current_segment >= count( (array) ( $state['columns'] ?? [] ) )
            || time() < $this->get_segment_deadline( $state, $current_segment ) ) {
            wp_die( esc_html__( 'Kolom Pauli hanya dapat ditutup setelah aba-aba selesai interval.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }

        $answers = wp_unslash( $_POST['answers'] ?? '' );
        $column = $state['columns'][ $current_segment ] ?? [];
        $answer_count = max( 0, count( (array) ( $column['numbers'] ?? [] ) ) - 1 );
        $answer_width = absint( $state['answer_width'] ?? 1 );
        if ( ! is_string( $answers ) || ! $this->is_valid_answers( $answers, $answer_width, $answer_count ) ) {
            wp_die( esc_html__( 'Jawaban kolom Pauli tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
        }
        $saved = $this->save_column( $state, $current_segment, $answers );
        if ( empty( $saved['success'] ) ) {
            wp_die( esc_html( $saved['error'] ?? 'Jawaban kolom Pauli gagal disimpan.' ), '', [ 'response' => 500 ] );
        }

        $state['current_segment'] = $current_segment + 1;
        recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        $this->sync_elapsed_columns( $user_id, $candidate_id, $state );
        wp_safe_redirect( recruitment_get_public_url( 'psych-pauli' ) );
        exit;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function sync_elapsed_columns( int $user_id, int $candidate_id, array &$state ): void {
        if ( (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id || 'active' !== ( $state['status'] ?? '' ) ) {
            return;
        }

        $column_count = count( (array) ( $state['columns'] ?? [] ) );
        $target_segment = $this->get_target_segment( $state, time() );
        while ( absint( $state['current_segment'] ?? 0 ) < $target_segment ) {
            $segment = absint( $state['current_segment'] );
            $column = $state['columns'][ $segment ] ?? [];
            $answer_width = absint( $state['answer_width'] ?? 1 );
            $answers = (string) ( $column['answers'] ?? str_repeat( '-', max( 0, count( (array) ( $column['numbers'] ?? [] ) ) - 1 ) * $answer_width ) );
            if ( 'grid' === ( $state['interface'] ?? '' ) ) {
                $this->advance_grid_period( $state, $segment, $answers );
                $state['current_segment'] = $segment + 1;
                recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
                continue;
            }
            $saved = $this->save_column( $state, $segment, $answers );
            if ( empty( $saved['success'] ) ) {
                wp_die( esc_html( $saved['error'] ?? 'Jawaban kolom Pauli gagal disimpan.' ), '', [ 'response' => 500 ] );
            }
            $state['current_segment'] = $segment + 1;
            recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        }

        if ( absint( $state['current_segment'] ?? 0 ) >= $column_count && 'active' === ( $state['status'] ?? '' ) ) {
            $this->complete_session( $user_id, $candidate_id, $state );
        }
    }

    /**
     * @param array<string, mixed> $state
     * @return array{success: bool, error?: string}
     */
    private function save_column( array &$state, int $segment, string $answers ): array {
        $column = $state['columns'][ $segment ] ?? null;
        $numbers = is_array( $column ) ? array_map( 'absint', (array) ( $column['numbers'] ?? [] ) ) : [];
        $answer_count = count( $numbers ) - 1;
        $answer_width = absint( $state['answer_width'] ?? 1 );
        if ( ! is_array( $column ) || 1 > $answer_count
            || ! $this->is_valid_answers( $answers, $answer_width, $answer_count ) ) {
            return [ 'success' => false, 'error' => 'Kolom Pauli tidak ditemukan.' ];
        }

        $saved = $this->database->save_pauli_column_response(
            $state['candidate_id'],
            absint( $state['test_id'] ?? 0 ),
            absint( $column['question_id'] ?? 0 ),
            absint( $column['response_id'] ?? 0 ),
            $answers,
            $numbers,
            $answer_width,
            4 <= absint( $state['version'] ?? 0 ) ? self::COLUMN_DURATION : 0
        );
        if ( empty( $saved['success'] ) || empty( $saved['response_id'] ) ) {
            return [ 'success' => false, 'error' => (string) ( $saved['error'] ?? 'Jawaban kolom Pauli gagal disimpan.' ) ];
        }
        $state['columns'][ $segment ]['answers'] = $answers;
        $state['columns'][ $segment ]['response_id'] = (int) $saved['response_id'];
        $state['columns'][ $segment ]['score'] = $this->count_correct_answers( $state['columns'][ $segment ] );
        return [ 'success' => true ];
    }

    /**
     * Move the unworked tail forward while keeping each saved response inside its timed period.
     *
     * @param array<string, mixed> $state
     */
    private function advance_grid_period( array &$state, int $segment, string $answers ): void {
        $column = $state['columns'][ $segment ] ?? [];
        $numbers = array_values( array_map( 'absint', (array) ( $column['numbers'] ?? [] ) ) );
        $answer_width = absint( $state['answer_width'] ?? self::ANSWER_WIDTH );
        $pair_count = max( 0, count( $numbers ) - 1 );
        if ( 1 > $pair_count || ! $this->is_valid_answers( $answers, $answer_width, $pair_count ) ) {
            wp_die( esc_html__( 'Data periode Pauli tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
        }

        $answered_count = $this->count_answered_answers( $answers, $answer_width );
        if ( ! $this->answers_are_sequential( $answers, $answer_width ) ) {
            wp_die( esc_html__( 'Jawaban periode Pauli tidak berurutan.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
        }

        $pending_numbers = array_slice( $numbers, $answered_count );
        if ( 2 > count( $pending_numbers ) ) {
            $pending_numbers = $this->generate_number_sequence(
                self::GRID_BATCH_PAIRS,
                ! empty( $state['randomize'] ),
                $segment + 1
            );
        }

        $saved_pair_count = max( 1, $answered_count );
        $state['columns'][ $segment ]['numbers'] = array_slice( $numbers, 0, $saved_pair_count + 1 );
        $state['columns'][ $segment ]['answers'] = 0 < $answered_count
            ? substr( $answers, 0, $answered_count * $answer_width )
            : str_repeat( '-', $answer_width );

        $saved = $this->save_column( $state, $segment, $state['columns'][ $segment ]['answers'] );
        if ( empty( $saved['success'] ) ) {
            wp_die( esc_html( $saved['error'] ?? 'Jawaban kolom Pauli gagal disimpan.' ), '', [ 'response' => 500 ] );
        }

        $next_segment = $segment + 1;
        if ( isset( $state['columns'][ $next_segment ] ) ) {
            $state['columns'][ $next_segment ]['numbers'] = $pending_numbers;
            $state['columns'][ $next_segment ]['answers'] = str_repeat(
                str_repeat( '-', $answer_width ),
                max( 0, count( $pending_numbers ) - 1 )
            );
            $state['columns'][ $next_segment ]['answer_width'] = $answer_width;
        }
    }

    private function answers_are_sequential( string $answers, int $answer_width ): bool {
        $answer_count = intdiv( strlen( $answers ), $answer_width );
        $unanswered_seen = false;
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = substr( $answers, $index * $answer_width, $answer_width );
            if ( str_repeat( '-', $answer_width ) === $answer ) {
                $unanswered_seen = true;
            } elseif ( $unanswered_seen ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function get_session_duration_seconds( array $state ): int {
        $started_at = absint( $state['started_at'] ?? 0 );
        $deadline = absint( $state['deadline'] ?? 0 );
        $duration = $deadline - $started_at;
        if ( $duration > 0 ) {
            return $duration;
        }

        return max( 1, absint( $state['duration_minutes'] ?? 60 ) ) * 60;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function get_session_duration_minutes( array $state ): int {
        $configured_duration = absint( $state['duration_minutes'] ?? 0 );
        if ( $configured_duration > 0 ) {
            return $configured_duration;
        }

        return max( 1, intdiv( $this->get_session_duration_seconds( $state ) + 59, 60 ) );
    }

    /**
     * @param array<string, mixed> $state
     */
    private function get_segment_deadline( array $state, int $segment ): int {
        $started_at = absint( $state['started_at'] ?? 0 );
        $column_count = count( (array) ( $state['columns'] ?? [] ) );
        $deadline = absint( $state['deadline'] ?? 0 );
        if ( $column_count < 1 ) {
            return $deadline;
        }

        if ( 4 <= absint( $state['version'] ?? 0 ) ) {
            return min( $deadline, $started_at + ( ( $segment + 1 ) * self::COLUMN_DURATION ) );
        }

        if ( 3 === absint( $state['version'] ?? 0 ) ) {
            $duration = $this->get_session_duration_seconds( $state );
            $offset = intdiv( ( ( $segment + 1 ) * $duration ) + $column_count - 1, $column_count );
            return min( $deadline, $started_at + $offset );
        }

        $interval = max( 1, absint( $state['interval_seconds'] ?? self::COLUMN_DURATION ) );
        return min( $deadline, $started_at + ( ( $segment + 1 ) * $interval ) );
    }

    /**
     * @param array<string, mixed> $state
     */
    private function get_target_segment( array $state, int $now ): int {
        $started_at = absint( $state['started_at'] ?? 0 );
        $column_count = count( (array) ( $state['columns'] ?? [] ) );
        if ( $column_count < 1 ) {
            return 0;
        }

        if ( 4 <= absint( $state['version'] ?? 0 ) ) {
            $duration = $this->get_session_duration_seconds( $state );
            $elapsed = min( max( 0, $now - $started_at ), $duration );
            if ( $elapsed >= $duration ) {
                return $column_count;
            }
            return min( $column_count, intdiv( $elapsed, self::COLUMN_DURATION ) );
        }

        if ( 3 === absint( $state['version'] ?? 0 ) ) {
            $duration = $this->get_session_duration_seconds( $state );
            $elapsed = min( max( 0, $now - $started_at ), $duration );
            return min( intdiv( $elapsed * $column_count, $duration ), $column_count );
        }

        $interval = max( 1, absint( $state['interval_seconds'] ?? self::COLUMN_DURATION ) );
        return min( intdiv( max( 0, $now - $started_at ), $interval ), $column_count );
    }

    /**
     * @param array<string, mixed> $column
     */
    private function count_correct_answers( array $column ): int {
        $numbers = array_map( 'absint', (array) ( $column['numbers'] ?? [] ) );
        $answers = (string) ( $column['answers'] ?? '' );
        $answer_width = absint( $column['answer_width'] ?? 1 );
        if ( ! in_array( $answer_width, [ 1, self::ANSWER_WIDTH ], true ) ) {
            return 0;
        }
        $limit = min( intdiv( strlen( $answers ), $answer_width ), max( 0, count( $numbers ) - 1 ) );
        $correct = 0;
        for ( $index = 0; $index < $limit; $index++ ) {
            $answer = substr( $answers, $index * $answer_width, $answer_width );
            $expected = $numbers[ $index ] + $numbers[ $index + 1 ];
            if ( 1 === $answer_width ) {
                $expected %= 10;
            }
            $answer_value = ctype_digit( $answer ) ? (int) $answer : -1;
            if ( $answer_value === $expected
                || ( self::ANSWER_WIDTH === $answer_width && $answer_value === $expected % 10 ) ) {
                $correct++;
            }
        }
        return $correct;
    }

    private function is_valid_answers( string $answers, int $answer_width, int $answer_count ): bool {
        if ( ! in_array( $answer_width, [ 1, self::ANSWER_WIDTH ], true )
            || 1 > $answer_count
            || $answer_count * $answer_width !== strlen( $answers )
            || 1 !== preg_match( '/\A[0-9-]+\z/', $answers ) ) {
            return false;
        }
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = substr( $answers, $index * $answer_width, $answer_width );
            if ( str_repeat( '-', $answer_width ) !== $answer && ! ctype_digit( $answer ) ) {
                return false;
            }
        }
        return true;
    }

    private function count_answered_answers( string $answers, int $answer_width ): int {
        if ( ! in_array( $answer_width, [ 1, self::ANSWER_WIDTH ], true ) ) {
            return 0;
        }
        $answered = 0;
        $count = intdiv( strlen( $answers ), $answer_width );
        for ( $index = 0; $index < $count; $index++ ) {
            if ( str_repeat( '-', $answer_width ) !== substr( $answers, $index * $answer_width, $answer_width ) ) {
                $answered++;
            }
        }
        return $answered;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function complete_session( int $user_id, int $candidate_id, array &$state ): void {
        $result = $this->database->complete_pauli_assessment(
            $candidate_id,
            absint( $state['application_id'] ?? 0 ),
            absint( $state['test_id'] ?? 0 ),
            gmdate( 'Y-m-d H:i:s', absint( $state['started_at'] ?? 0 ) ),
            array_column( (array) ( $state['columns'] ?? [] ), 'response_id' )
        );
        if ( empty( $result['success'] ) || empty( $result['result_id'] ) ) {
            wp_die( esc_html( $result['error'] ?? 'Hasil tes Pauli gagal disimpan.' ), '', [ 'response' => 500 ] );
        }
        $state['status'] = 'complete';
        $state['result_id'] = (int) $result['result_id'];
        $state['score'] = (int) $result['score'];
        $state['completed_at'] = time();
        recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
    }
}
