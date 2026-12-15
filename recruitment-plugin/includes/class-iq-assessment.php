<?php

/**
 * Candidate-facing IQ assessment session controller.
 */
class Recruitment_IQ_Assessment {

    private const USER_META_KEY = 'recruitment_iq_assessment';
    private const SUBTEST_DURATIONS = [ 7, 7, 5, 12 ];

    private Recruitment_Database $database;

    public function __construct() {
        $this->database = new Recruitment_Database();
    }

    public function handle_public_request(): void {
        if ( 'psych-iq' !== sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) ) ) {
            return;
        }

        $candidate_id = $this->get_current_candidate_id();
        if ( $candidate_id < 1 ) {
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login' ) );
            exit;
        }

        $user_id = recruitment_get_assessment_user_id();
        $state = recruitment_get_assessment_state( $user_id, self::USER_META_KEY );
        if ( 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            $this->handle_advance_request( $user_id, $candidate_id, is_array( $state ) ? $state : [] );
        }

        if ( '1' === sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) ) ) {
            $application_id = recruitment_get_psychotest_application_id();
            if ( ! is_array( $state ) || empty( $state['status'] ) ) {
                if ( ! recruitment_is_psychotest_test_enabled( 'iq' ) ) {
                    wp_die( esc_html__( 'Tes IQ sedang tidak tersedia untuk sesi online. Silakan periksa jadwal dengan tim HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
                }
                recruitment_require_psychotest_preparation( $application_id );
                $this->start_session( $user_id, $candidate_id, $application_id );
            } elseif ( absint( $state['application_id'] ?? 0 ) > 0 && absint( $state['application_id'] ) !== $application_id ) {
                wp_die( esc_html__( 'Sesi Tes IQ ini terhubung ke lamaran lain.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
            }
            $arguments = $application_id > 0 ? [ 'application_id' => $application_id ] : [];
            wp_safe_redirect( recruitment_get_public_url( 'psych-iq', $arguments ) );
            exit;
        }

        if ( is_array( $state ) && 'active' === ( $state['status'] ?? '' ) ) {
            $index = absint( $state['subtest_index'] ?? 0 );
            $deadline = absint( $state['tests'][ $index ]['deadline'] ?? 0 );
            if ( $deadline > 0 && time() >= $deadline ) {
                $this->advance_subtest( $user_id, $candidate_id, $state );
                wp_safe_redirect( recruitment_get_public_url( 'psych-iq' ) );
                exit;
            }
        }
    }

    public function save_answer_ajax(): void {
        check_ajax_referer( 'recruitment_iq_save_answer', 'nonce' );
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
            wp_send_json_error( [ 'message' => 'Sesi tes tidak aktif.' ], 409 );
        }

        $index = absint( $state['subtest_index'] ?? 0 );
        $test = $state['tests'][ $index ] ?? null;
        if ( ! is_array( $test ) ) {
            wp_send_json_error( [ 'message' => 'Subtes aktif tidak ditemukan.' ], 409 );
        }
        $question_id = absint( $_POST['question_id'] ?? 0 );
        $allowed_questions = array_map( 'absint', (array) ( $test['question_order'] ?? [] ) );
        if ( ! in_array( $question_id, $allowed_questions, true ) ) {
            wp_send_json_error( [ 'message' => 'Soal tidak termasuk dalam subtes yang sedang dikerjakan.' ], 400 );
        }
        if ( time() >= absint( $test['deadline'] ?? 0 ) ) {
            wp_send_json_error( [ 'message' => 'Waktu subtes habis. Jawaban kosong akan dihitung sebagai tidak dijawab.' ], 409 );
        }
        $raw_answers = wp_unslash( $_POST['selected_answers'] ?? [] );
        if ( ! is_array( $raw_answers ) ) {
            wp_send_json_error( [ 'message' => 'Format jawaban tes IQ tidak valid.' ], 400 );
        }
        $selected_answers = array_values( array_unique( array_filter( array_map( 'absint', $raw_answers ) ) ) );
        if ( empty( $selected_answers ) ) {
            $response_id = absint( $test['response_ids'][ $question_id ] ?? 0 );
            if ( $response_id > 0 ) {
                $deleted = $this->database->delete_iq_response( $candidate_id, $question_id, $response_id );
                if ( empty( $deleted['success'] ) ) {
                    wp_send_json_error( [ 'message' => (string) ( $deleted['error'] ?? 'Jawaban kosong gagal dihapus.' ) ], 500 );
                }
            }
            unset(
                $state['tests'][ $index ]['response_ids'][ $question_id ],
                $state['tests'][ $index ]['answers'][ $question_id ]
            );
            recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
            wp_send_json_success( [ 'saved' => true ] );
        }
        $saved = $this->save_answer( $state, $index, $question_id, $selected_answers );
        if ( empty( $saved['success'] ) ) {
            wp_send_json_error( [ 'message' => (string) ( $saved['error'] ?? 'Jawaban belum tersimpan.' ) ], 400 );
        }

        recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
        wp_send_json_success( [ 'saved' => true ] );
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
        if ( 'complete' === ( $state['status'] ?? '' ) ) {
            return [ 'complete' => true ];
        }
        if ( 'active' !== ( $state['status'] ?? '' ) ) {
            return [ 'ready' => false ];
        }

        $index = absint( $state['subtest_index'] ?? 0 );
        $test_state = $state['tests'][ $index ] ?? null;
        $catalog = $this->database->get_iq_assessment( true );
        if ( $this->database->has_error() ) {
            return [ 'error' => 'Koneksi Oracle belum tersedia. Silakan coba kembali nanti.' ];
        }
        $test = $catalog[ $index ] ?? null;
        if ( ! is_array( $test_state ) || ! is_array( $test ) || (int) $test['ID'] !== (int) $test_state['id'] ) {
            return [ 'error' => 'Konfigurasi tes IQ tidak lengkap. Silakan hubungi tim HR.' ];
        }

        $questions_by_id = [];
        foreach ( $test['questions'] as $question ) {
            $questions_by_id[ (int) $question['id'] ] = $question;
        }

        // Use only the questions assigned to this candidate's session.
        $stored_order = array_map( 'absint', (array) ( $test_state['question_order'] ?? [] ) );
        $question_order = [];
        foreach ( $stored_order as $qid ) {
            if ( isset( $questions_by_id[ $qid ] ) ) {
                $question_order[] = $qid;
            }
        }
        $question_order = array_values( array_unique( $question_order ) );
        if ( empty( $question_order ) ) {
            return [ 'error' => 'Soal untuk sesi IQ ini tidak lagi tersedia. Silakan hubungi tim HR.' ];
        }

        $questions = [];
        foreach ( $question_order as $order => $question_id ) {
            $question = $questions_by_id[ $question_id ];
            $stored_choice_order = array_map( 'absint', (array) ( $test_state['choice_order'][ $question_id ] ?? [] ) );
            $choices_by_id = [];
            foreach ( $question['choices'] as $choice ) {
                $choices_by_id[ (int) $choice['id'] ] = [
                    'id' => (int) $choice['id'],
                    'text' => (string) $choice['text'],
                ];
            }
            $final_choices = [];
            foreach ( $stored_choice_order as $choice_id ) {
                if ( isset( $choices_by_id[ $choice_id ] ) ) {
                    $final_choices[] = $choices_by_id[ $choice_id ];
                    unset( $choices_by_id[ $choice_id ] );
                }
            }
            foreach ( $choices_by_id as $remaining_choice ) {
                $final_choices[] = $remaining_choice;
            }
            $question['choices'] = $final_choices;
            $question['number'] = $order + 1;
            $question['selected_answers'] = array_map(
                'absint',
                (array) ( $test_state['answers'][ $question_id ] ?? [] )
            );
            $questions[] = $question;
        }

        $deadline_expired = time() >= absint( $test_state['deadline'] ?? 0 );
        $validation = $_GET['validation'] ?? '';
        $validation_notice = '';
        if ( $deadline_expired ) {
            foreach ( $questions as $question ) {
                if ( empty( $question['selected_answers'] ) ) {
                    $validation_notice = 'Waktu subtes habis. Jawaban yang kosong dihitung sebagai tidak dijawab.';
                    break;
                }
            }
        }
        if ( '' === $validation_notice && is_string( $validation )
            && 'incomplete' === sanitize_key( wp_unslash( $validation ) ) ) {
            $validation_notice = 'Masih ada soal yang belum terjawab. Lengkapi semua soal sebelum melanjutkan.';
        }

        return [
            'ready' => true,
            'test' => [
                'title' => (string) $test['TITLE'],
                'duration' => (int) $test['DURATION'],
                'deadline' => (int) $test_state['deadline'],
                'index' => $index,
                'count' => count( $state['tests'] ),
                'deadline_expired' => $deadline_expired,
                'instructions' => 'Baca setiap soal dengan teliti dan pilih jawaban sesuai petunjuk pada soal. Jawaban disimpan otomatis. Waktu subtes: ' . (int) $test['DURATION'] . ' menit.',
            ],
            'questions' => $questions,
            'validation_notice' => $validation_notice,
            'nonce' => wp_create_nonce( 'recruitment_iq_save_answer' ),
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'advance_nonce' => wp_create_nonce( 'recruitment_iq_advance' ),
        ];
    }

    private function get_current_candidate_id(): int {
        return recruitment_get_assessment_user_id();
    }

    private function start_session( int $user_id, int $candidate_id, int $application_id ): void {
        $global_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
        $test_settings = (array) get_option( 'recruitment_psychotest_tests', [] );
        if ( isset( $global_settings['status'] ) && 'active' !== $global_settings['status'] ) {
            wp_die( esc_html__( 'Tes psikologi sedang dinonaktifkan oleh tim HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        if ( empty( $test_settings['iq']['active'] ) && isset( $test_settings['iq']['active'] ) ) {
            wp_die( esc_html__( 'Tes IQ sedang dinonaktifkan oleh tim HR.', 'recruitment-plugin' ) );
        }
        $catalog = $this->database->get_iq_assessment();
        if ( $this->database->has_error() ) {
            wp_die( esc_html__( 'Koneksi Oracle belum tersedia. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
        }
        if ( 4 !== count( $catalog ) ) {
            wp_die( esc_html__( 'Bank soal IQ belum tersedia atau belum lengkap. Silakan hubungi tim HR.', 'recruitment-plugin' ) );
        }

        $session_question_count = 0;
        $tests = [];
        foreach ( $catalog as $index => $test ) {
            if ( empty( $test['questions'] ) ) {
                wp_die( esc_html__( 'Setiap subtes IQ harus memiliki bank soal yang valid. Silakan hubungi tim HR.', 'recruitment-plugin' ) );
            }
            $selected_question = $this->select_random_iq_question( (array) $test['questions'] );
            if ( null === $selected_question ) {
                wp_die( esc_html__( 'Ada soal IQ yang belum memiliki pilihan jawaban lengkap.', 'recruitment-plugin' ) );
            }
            $question_id = $selected_question['question_id'];
            $session_question_count++;
            $tests[] = [
                'id' => (int) $test['ID'],
                'duration' => (int) ( $test['DURATION'] ?: 5 ),
                'started_at' => 0,
                'deadline' => 0,
                'question_order' => [ $question_id ],
                'choice_order' => [ $question_id => $selected_question['choice_order'] ],
                'answers' => [],
                'response_ids' => [],
                'result_id' => 0,
            ];
        }

        // Keep the configured count aligned with the questions presented per session.
        $iq_cfg = (array) get_option( 'recruitment_psychotest_tests', [] );
        if ( isset( $iq_cfg['iq'] ) && is_array( $iq_cfg['iq'] ) ) {
            $iq_cfg['iq']['question_count'] = $session_question_count;
            update_option( 'recruitment_psychotest_tests', $iq_cfg );
        }

        $now = time();
        $tests[0]['started_at'] = $now;
        $tests[0]['deadline'] = $now + ( $tests[0]['duration'] * MINUTE_IN_SECONDS );
        if ( ! recruitment_consume_psychotest_consent( 'iq', $application_id ) ) {
            wp_die( esc_html__( 'Berikan persetujuan tes terlebih dahulu.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        recruitment_update_assessment_state(
            $user_id,
            self::USER_META_KEY,
            [
                'version' => 1,
                'candidate_id' => $candidate_id,
                'application_id' => $application_id,
                'status' => 'active',
                'subtest_index' => 0,
                'tests' => $tests,
                'results' => [],
            ]
        );
    }

    /**
     * @param array<string, mixed> $state
     */
    private function handle_advance_request( int $user_id, int $candidate_id, array $state ): void {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'recruitment_iq_advance' ) ) {
            wp_die( esc_html__( 'Permintaan tes tidak valid. Muat ulang halaman dan coba kembali.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        if ( 'advance' !== sanitize_key( wp_unslash( $_POST['iq_action'] ?? '' ) )
            || 'active' !== ( $state['status'] ?? '' )
            || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_die( esc_html__( 'Sesi tes tidak aktif atau tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }

        $index = absint( $state['subtest_index'] ?? 0 );
        $test = $state['tests'][ $index ] ?? null;
        if ( ! is_array( $test ) ) {
            wp_die( esc_html__( 'Tahap tes tidak ditemukan.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }
        $deadline_expired = time() >= absint( $test['deadline'] ?? 0 );
        $posted_answers = wp_unslash( $_POST['answers'] ?? [] );
        $answer_markers = wp_unslash( $_POST['answer_present'] ?? [] );
        if ( ! is_array( $posted_answers ) || ! is_array( $answer_markers ) ) {
            wp_die( esc_html__( 'Jawaban tes tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
        }
        $question_ids = array_map( 'absint', (array) ( $test['question_order'] ?? [] ) );
        $allowed_questions = $question_ids;
        foreach ( array_keys( $answer_markers ) as $question_id ) {
            if ( ! in_array( absint( $question_id ), $allowed_questions, true ) ) {
                wp_die( esc_html__( 'Jawaban tes tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
            }
        }
        if ( ! $deadline_expired ) {
            foreach ( $question_ids as $question_id ) {
                if ( array_key_exists( $question_id, $answer_markers ) ) {
                    $answer_ids = $posted_answers[ $question_id ] ?? [];
                } else {
                    $answer_ids = $test['answers'][ $question_id ] ?? [];
                }
                if ( ! is_array( $answer_ids ) ) {
                    wp_die( esc_html__( 'Jawaban tes tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
                }
                $answer_ids = array_values( array_filter( array_map( 'absint', $answer_ids ) ) );
                if ( empty( $answer_ids ) ) {
                    $redirect_args = [ 'validation' => 'incomplete' ];
                    $application_id = absint( $state['application_id'] ?? 0 );
                    if ( $application_id > 0 ) {
                        $redirect_args['application_id'] = $application_id;
                    }
                    wp_safe_redirect( recruitment_get_public_url( 'psych-iq', $redirect_args ) );
                    exit;
                }
            }
        }

        if ( ! $deadline_expired ) {
            foreach ( array_keys( $answer_markers ) as $question_id ) {
                $question_id = absint( $question_id );
                $answer_ids = $posted_answers[ $question_id ] ?? [];
                if ( ! is_array( $answer_ids ) ) {
                    wp_die( esc_html__( 'Jawaban tes tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
                }
                $answer_ids = array_values( array_filter( array_map( 'absint', $answer_ids ) ) );
                $saved = $this->save_answer( $state, $index, $question_id, $answer_ids );
                if ( empty( $saved['success'] ) ) {
                    wp_die( esc_html( $saved['error'] ?? 'Jawaban belum berhasil tersimpan.' ), '', [ 'response' => 500 ] );
                }
                recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
            }
        }

        $this->advance_subtest( $user_id, $candidate_id, $state );
        wp_safe_redirect( recruitment_get_public_url( 'psych-iq' ) );
        exit;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function save_answer( array &$state, int $index, int $question_id, array $selected_answers ): array {
        $selected_answers = array_values( array_unique( array_map( 'absint', $selected_answers ) ) );
        if ( count( $selected_answers ) > 2 ) {
            return [ 'success' => false, 'error' => 'Pilih paling banyak dua jawaban untuk soal ini.' ];
        }
        $test = $state['tests'][ $index ] ?? null;
        if ( ! is_array( $test ) ) {
            return [ 'success' => false, 'error' => 'Subtes aktif tidak ditemukan.' ];
        }
        $response_id = absint( $test['response_ids'][ $question_id ] ?? 0 );
        $result = $this->database->save_iq_response( $state['candidate_id'], $question_id, $selected_answers, $response_id );
        if ( empty( $result['success'] ) || empty( $result['response_id'] ) ) {
            return [ 'success' => false, 'error' => (string) ( $result['error'] ?? 'Jawaban belum tersimpan.' ) ];
        }
        $state['tests'][ $index ]['response_ids'][ $question_id ] = (int) $result['response_id'];
        $state['tests'][ $index ]['answers'][ $question_id ] = $selected_answers;
        return [ 'success' => true ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function advance_subtest( int $user_id, int $candidate_id, array $state ): void {
        $index = absint( $state['subtest_index'] ?? 0 );
        $test = $state['tests'][ $index ] ?? null;
        if ( ! is_array( $test ) || (int) ( $state['candidate_id'] ?? 0 ) !== $candidate_id ) {
            wp_die( esc_html__( 'Sesi tes tidak dapat dilanjutkan.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }
        $next_index = $index + 1;
        $next_questions = [];
        $next_choice_order = [];
        if ( $next_index < count( $state['tests'] ) ) {
            $catalog = $this->database->get_iq_assessment();
            if ( $this->database->has_error() ) {
                wp_die( esc_html__( 'Koneksi Oracle belum tersedia. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
            }
            $next_test = $catalog[ $next_index ] ?? null;
            if ( ! is_array( $next_test )
                || (int) $next_test['ID'] !== (int) ( $state['tests'][ $next_index ]['id'] ?? 0 )
                || empty( $next_test['questions'] ) ) {
                wp_die( esc_html__( 'Bank soal subtes IQ berikutnya belum tersedia atau berubah. Silakan hubungi tim HR.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
            }
            $selected_question = $this->select_random_iq_question( (array) $next_test['questions'] );
            if ( null === $selected_question ) {
                wp_die( esc_html__( 'Ada soal IQ yang belum memiliki pilihan jawaban lengkap.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
            }
            $selected_question_id = $selected_question['question_id'];
            $next_questions = [ $selected_question_id ];
            $next_choice_order[ $selected_question_id ] = $selected_question['choice_order'];
        }

        $response_ids = [];
        foreach ( (array) ( $test['response_ids'] ?? [] ) as $question_id => $response_id ) {
            $question_id = absint( $question_id );
            $response_id = absint( $response_id );
            if ( empty( $test['answers'][ $question_id ] ) ) {
                if ( $response_id > 0 ) {
                    $deleted = $this->database->delete_iq_response( $candidate_id, $question_id, $response_id );
                    if ( empty( $deleted['success'] ) ) {
                        wp_die( esc_html( $deleted['error'] ?? 'Jawaban kosong gagal dibersihkan.' ), '', [ 'response' => 500 ] );
                    }
                }
                unset(
                    $state['tests'][ $index ]['response_ids'][ $question_id ],
                    $state['tests'][ $index ]['answers'][ $question_id ]
                );
                continue;
            }
            if ( $response_id > 0 ) {
                $response_ids[] = $response_id;
            }
        }

        $result = $this->database->complete_iq_subtest(
            $candidate_id,
            absint( $state['application_id'] ?? 0 ),
            (int) $test['id'],
            gmdate( 'Y-m-d H:i:s', (int) $test['started_at'] ),
            $response_ids
        );
        if ( empty( $result['success'] ) || empty( $result['result_id'] ) ) {
            wp_die( esc_html( $result['error'] ?? 'Hasil subtes gagal disimpan.' ), '', [ 'response' => 500 ] );
        }

        $state['tests'][ $index ]['result_id'] = (int) $result['result_id'];
        $state['results'][] = (int) $result['result_id'];
        if ( $next_index >= count( $state['tests'] ) ) {
            $state['status'] = 'complete';
            $state['completed_at'] = time();

            // Automatically score test and synchronize across candidate profile, HR list, and User Department
            $application_id = absint( $state['application_id'] ?? 0 );
            $breakdown = $this->database->get_candidate_psychotest_score_breakdown( $candidate_id, $application_id );
            $this->database->save_online_psychotest_summary( $candidate_id, $application_id, $breakdown );
        } else {
            $state['subtest_index'] = $next_index;
            $now = time();
            $state['tests'][ $next_index ]['question_order'] = $next_questions;
            $state['tests'][ $next_index ]['choice_order'] = $next_choice_order;
            $state['tests'][ $next_index ]['answers'] = [];
            $state['tests'][ $next_index ]['response_ids'] = [];
            $state['tests'][ $next_index ]['result_id'] = 0;
            $state['tests'][ $next_index ]['started_at'] = $now;
            $state['tests'][ $next_index ]['deadline'] = $now + ( (int) $state['tests'][ $next_index ]['duration'] * MINUTE_IN_SECONDS );
        }
        recruitment_update_assessment_state( $user_id, self::USER_META_KEY, $state );
    }

    /**
     * @param array<int, array<string, mixed>> $questions
     * @return array{question_id: int, choice_order: array<int, int>}|null
     */
    private function select_random_iq_question( array $questions ): ?array {
        $valid_questions = [];
        foreach ( $questions as $question ) {
            $question_id = absint( $question['id'] ?? 0 );
            $choices = (array) ( $question['choices'] ?? [] );
            if ( $question_id > 0 && count( $choices ) >= 2 ) {
                $valid_questions[] = [
                    'question_id' => $question_id,
                    'choice_order' => array_map( 'intval', array_column( $choices, 'id' ) ),
                ];
            }
        }
        if ( empty( $valid_questions ) ) {
            return null;
        }
        shuffle( $valid_questions );
        $selected = $valid_questions[0];
        shuffle( $selected['choice_order'] );
        return $selected;
    }
}
