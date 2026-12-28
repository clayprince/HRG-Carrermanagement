<?php

/**
 * Recruitment_Plugin — main plugin bootstrap / controller.
 *
 * Tanggung jawab:
 * - Initialize public module
 * - Initialize admin module
 * - Register hooks
 */
class Recruitment_Plugin {

    private ?Recruitment_Psychotest_Proctoring $proctoring = null;
    private bool $blocked_vacancy_publication = false;

    /**
     * Plugin info used across the system.
     *
     * @return array<string, string>
     */
    public function get_info(): array {
        return [
            'name'      => 'Recruitment Plugin',
            'status'    => 'Active',
            'version'   => RECRUITMENT_PLUGIN_VERSION,
            'site_url'  => recruitment_get_plugin_url(),
            'shortcode' => '[recruitment_careers]',
        ];
    }

    /**
     * Bootstrap the plugin (hooks, loaders, etc.).
     * Called from recruitment-plugin.php on init.
     */
    public function init(): void {
        $this->proctoring = new Recruitment_Psychotest_Proctoring();
        $this->proctoring->init();
        add_action( 'init', [ $this, 'register_content' ] );
        add_filter( 'wp_insert_post_data', [ $this, 'prevent_unapproved_vacancy_publication' ], 10, 2 );
        add_action( 'save_post_daw_vacancy', [ $this, 'enforce_vacancy_publication_source' ], 10, 2 );
        add_filter( 'redirect_post_location', [ $this, 'add_vacancy_publication_notice' ], 10, 2 );
        add_action( 'admin_notices', [ $this, 'render_vacancy_publication_notice' ] );
        add_action( 'template_redirect', [ $this, 'hide_unapproved_vacancy_page' ], 0 );
        add_action( 'init', [ $this, 'register_portal_pages' ] );
        add_action( 'init', [ $this, 'register_hr_role' ] );
        add_action( 'init', [ $this, 'register_user_department_role' ] );
        add_action( 'init', [ $this, 'register_applicant_role' ] );
        add_action( 'init', 'recruitment_ensure_psychotest_closing', 20 );
        add_action( 'recruitment_close_psychotest', 'recruitment_close_psychotest_if_due' );
        add_action( 'wp_login', [ $this, 'record_account_login' ], 10, 2 );
        add_filter( 'wp_authenticate_user', [ $this, 'reject_inactive_account' ] );
        add_filter( 'wp_authenticate_user', [ $this, 'reject_direct_applicant_login' ], 20 );
        add_filter( 'wp_authenticate_user', [ $this, 'reject_direct_employee_login' ], 20 );
        add_action( 'template_redirect', [ $this, 'handle_applicant_account' ] );
        add_action( 'template_redirect', [ $this, 'handle_portal_login' ] );
        add_action( 'template_redirect', [ $this, 'handle_psychotest_consent' ], 1 );
        add_action( 'template_redirect', [ $this, 'handle_psychotest_attendance' ], 1 );
        add_action( 'template_redirect', [ $this, 'handle_interview_booking' ], 1 );
        add_action( 'phpmailer_init', [ $this, 'configure_smtp' ] );
        add_filter( 'wp_mail_from', [ $this, 'filter_mail_from' ] );
        add_filter( 'wp_mail_from_name', [ $this, 'filter_mail_from_name' ] );
        add_action( 'wp_mail_failed', [ $this, 'log_mail_failed' ] );
        add_action( 'daw_daily_attendance_reminder_cron', [ $this, 'run_daily_attendance_reminder_cron' ] );
        add_action( 'daw_send_attendance_reminder_event', [ $this, 'send_attendance_reminder' ], 10, 2 );
        if ( ! wp_next_scheduled( 'daw_daily_attendance_reminder_cron' ) ) {
            wp_schedule_event( time(), 'hourly', 'daw_daily_attendance_reminder_cron' );
        }
        add_action( 'admin_init', [ $this, 'validate_oracle_portal_session' ] );
        add_action( 'admin_post_daw_logout', [ $this, 'handle_logout' ] );
        add_action( 'admin_post_nopriv_daw_logout', [ $this, 'handle_logout' ] );
        add_action( 'admin_post_daw_mark_interview_notifications_read', [ $this, 'handle_mark_interview_notifications_read' ] );
        add_action( 'admin_post_daw_applicant_logout', [ $this, 'handle_applicant_logout' ] );
        add_action( 'admin_post_nopriv_daw_applicant_logout', [ $this, 'handle_applicant_logout' ] );
        add_action( 'admin_post_daw_book_interview', [ $this, 'handle_applicant_interview_booking' ] );
        add_action( 'admin_post_nopriv_daw_book_interview', [ $this, 'handle_applicant_interview_booking' ] );
        $iq_assessment = new Recruitment_IQ_Assessment();
        add_action( 'template_redirect', [ $iq_assessment, 'handle_public_request' ], 2 );
        add_action( 'wp_ajax_recruitment_iq_save_answer', [ $iq_assessment, 'save_answer_ajax' ] );
        add_action( 'wp_ajax_nopriv_recruitment_iq_save_answer', [ $iq_assessment, 'save_answer_ajax' ] );
        $pauli_assessment = new Recruitment_Pauli_Assessment();
        add_action( 'template_redirect', [ $pauli_assessment, 'handle_public_request' ], 2 );
        add_action( 'admin_post_daw_reset_pauli_assessment', [ $pauli_assessment, 'handle_admin_reset' ] );
        add_action( 'wp_ajax_recruitment_pauli_save_column', [ $pauli_assessment, 'save_column_ajax' ] );
        add_action( 'wp_ajax_nopriv_recruitment_pauli_save_column', [ $pauli_assessment, 'save_column_ajax' ] );
        add_action( 'wp_ajax_recruitment_pauli_extend_column', [ $pauli_assessment, 'extend_column_ajax' ] );
        add_action( 'wp_ajax_nopriv_recruitment_pauli_extend_column', [ $pauli_assessment, 'extend_column_ajax' ] );
        add_action( 'wp_ajax_recruitment_pauli_load_column', [ $pauli_assessment, 'load_column_ajax' ] );
        add_action( 'wp_ajax_nopriv_recruitment_pauli_load_column', [ $pauli_assessment, 'load_column_ajax' ] );
        $personality_assessment = new Recruitment_Personality_Assessment();
        add_action( 'template_redirect', [ $personality_assessment, 'handle_public_request' ], 2 );
        add_action( 'wp_ajax_recruitment_personality_save_answer', [ $personality_assessment, 'save_answer_ajax' ] );
        add_action( 'wp_ajax_nopriv_recruitment_personality_save_answer', [ $personality_assessment, 'save_answer_ajax' ] );
        add_action( 'admin_post_daw_update_hr_profile', [ $this, 'handle_hr_profile_update' ] );
        add_action( 'admin_post_daw_request_hr_email_change', [ $this, 'handle_hr_email_change_request' ] );
        add_action( 'admin_post_daw_confirm_hr_email_old', [ $this, 'handle_hr_email_old_confirmation' ] );
        add_action( 'admin_post_daw_confirm_hr_email_new', [ $this, 'handle_hr_email_new_confirmation' ] );
        add_action( 'admin_post_daw_confirm_hr_email_change', [ $this, 'handle_hr_email_change_confirmation' ] );
        add_filter( 'logout_redirect', [ $this, 'redirect_portal_logout' ], 10, 3 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_public_assets' ] );
        add_filter( 'render_block', [ $this, 'remove_theme_chrome' ], 10, 2 );
        add_filter( 'the_content', [ $this, 'render_front_page' ] );
        add_filter( 'login_url', [ $this, 'filter_admin_login_url' ], 10, 3 );

        add_shortcode( 'recruitment_careers', [ $this, 'render_careers_shortcode' ] );

        ( new Recruitment_Admin() )->init();
    }

    public function register_user_department_role(): void {
        $department_role = get_role( 'daw_user_department' );
        if ( ! $department_role ) {
            $department_role = add_role( 'daw_user_department', 'User Department', [ 'read' => true ] );
        }

        if ( $department_role && ! $department_role->has_cap( 'manage_user_department' ) ) {
            $department_role->add_cap( 'manage_user_department' );
        }

        $administrator = get_role( 'administrator' );
        if ( $administrator && ! $administrator->has_cap( 'manage_user_department' ) ) {
            $administrator->add_cap( 'manage_user_department' );
        }
    }

    public function register_hr_role(): void {
        $hr_role = get_role( 'daw_hr' );
        if ( ! $hr_role ) {
            $hr_role = add_role( 'daw_hr', 'HR Recruitment', [ 'read' => true ] );
        }

        if ( $hr_role && ! $hr_role->has_cap( 'manage_recruitment' ) ) {
            $hr_role->add_cap( 'manage_recruitment' );
        }

        $administrator = get_role( 'administrator' );
        if ( $administrator && ! $administrator->has_cap( 'manage_recruitment' ) ) {
            $administrator->add_cap( 'manage_recruitment' );
        }
    }

    public function register_applicant_role(): void {
        if ( ! get_role( 'daw_applicant' ) ) {
            add_role( 'daw_applicant', 'Applicant', [ 'read' => true ] );
        }
    }

    public function handle_psychotest_consent(): void {
        if ( 'psychotest-consent' !== sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) ) ) {
            return;
        }

        if ( ! recruitment_is_applicant_user() ) {
            recruitment_abort_if_applicant_session_unavailable();
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login' ) );
            exit;
        }

        $requested_application_id = isset( $_GET['application_id'] ) && is_scalar( $_GET['application_id'] )
            ? absint( wp_unslash( (string) $_GET['application_id'] ) )
            : 0;
        if ( $requested_application_id < 1 ) {
            wp_die( esc_html__( 'Pilih lamaran psikotes yang aktif sebelum menyetujui persiapan tes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        $stage_status = recruitment_applicant_psychotest_stage_status(
            (string) $requested_application_id
        );
        if ( null === $stage_status ) {
            wp_die( esc_html__( 'Status lamaran tidak dapat diverifikasi. Silakan coba kembali nanti.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
        }
        if ( ! $stage_status ) {
            wp_die( esc_html__( 'Tes psikologi hanya tersedia untuk pelamar yang sedang berada pada tahap psikotes.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }

        if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            return;
        }

        check_admin_referer( 'recruitment_psychotest_consent' );
        $test_key = sanitize_key( wp_unslash( $_POST['test'] ?? '' ) );
        $test_routes = [
            'iq' => 'psych-iq',
            'pauli' => 'psych-pauli',
            'disc' => 'psych-personality',
            'papi' => 'psych-personality',
        ];
        if ( 'iq' !== $test_key || empty( $_POST['consent'] ) ) {
            wp_die( esc_html__( 'Persetujuan dan jenis tes harus dipilih sebelum tes dimulai.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
        }
        if ( ! recruitment_is_psychotest_test_enabled( $test_key ) ) {
            wp_die( esc_html__( 'Tes ini sedang tidak tersedia untuk sesi online. Silakan periksa status dan jadwal psikotes dengan tim HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }

        if ( null === $this->proctoring || ! $this->proctoring->is_secure_transport() ) {
            wp_die( esc_html__( 'Persetujuan kamera dan pengiriman bukti hanya diizinkan melalui HTTPS atau localhost.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        if ( null === $this->proctoring || ! $this->proctoring->save_consent( $requested_application_id ) ) {
            wp_die( esc_html__( 'Persetujuan pengawasan tidak dapat disimpan di Oracle. Muat ulang halaman dan coba kembali.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
        }

        wp_safe_redirect( recruitment_get_public_url( 'psychotest-identity', [ 'test' => $test_key, 'application_id' => $requested_application_id ] ) );
        exit;
    }

    public function handle_psychotest_attendance(): void {
        $attendance_action = sanitize_key( wp_unslash( $_POST['psychotest_attendance_action'] ?? '' ) );
        if (
            'application-process' !== sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) )
            || 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
            || ! in_array( $attendance_action, [ 'confirm_psychotest_attendance', 'update_psychotest_attendance_time' ], true )
        ) {
            return;
        }

        if ( ! recruitment_is_applicant_user() ) {
            recruitment_abort_if_applicant_session_unavailable();
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login' ) );
            exit;
        }

        $applicant = recruitment_get_current_applicant();
        $application_id = isset( $_POST['application_id'] ) && is_scalar( $_POST['application_id'] )
            ? absint( wp_unslash( (string) $_POST['application_id'] ) )
            : 0;
        if ( ! $applicant || 0 >= $application_id ) {
            recruitment_abort_if_applicant_session_unavailable();
            wp_die( esc_html__( 'Lamaran untuk konfirmasi kehadiran tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
        }

        $database = new Recruitment_Database();
        $application = $database->get_applicant_application( (string) $applicant['id'], (string) $application_id );
        if ( ! $application ) {
            wp_die( esc_html__( 'Lamaran tidak ditemukan atau bukan milik akun Anda.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
        }
        $timeline = $database->get_applicant_application_timeline( (string) $applicant['id'], (string) $application_id );
        $latest_stage = $timeline ? (string) $timeline[ count( $timeline ) - 1 ]['stage'] : (string) ( $application['latest_stage'] ?? $application['status'] ?? '' );
        $stage_key = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', $latest_stage ), '_' ) );
        $final_status = strtoupper( trim( (string) ( ( $application['final_status'] ?? '' ) ?: ( $application['status'] ?? '' ) ) ) );
        if ( in_array( $final_status, [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
            wp_die( esc_html__( 'Lamaran sudah mencapai keputusan akhir dan hanya dapat dilihat.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }
        $is_psychotest_stage = (
            false !== strpos( $stage_key, 'psikotes' )
            || false !== strpos( $stage_key, 'psycholog' )
            || 'tes_psikologi' === $stage_key
        );
        if ( ! $is_psychotest_stage ) {
            wp_die( esc_html__( 'Konfirmasi hanya tersedia saat tahap lamaran berada di psikotes.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
        }

        if ( 'update_psychotest_attendance_time' === $attendance_action ) {
            check_admin_referer( 'daw_edit_psychotest_attendance_' . $application_id );
            $confirmed_date = isset( $_POST['confirmed_date'] ) && is_scalar( $_POST['confirmed_date'] )
                ? sanitize_text_field( wp_unslash( (string) $_POST['confirmed_date'] ) )
                : '';
            $confirmed_time = isset( $_POST['confirmed_time'] ) && is_scalar( $_POST['confirmed_time'] )
                ? sanitize_text_field( wp_unslash( (string) $_POST['confirmed_time'] ) )
                : '';
            $settings = (array) get_option( 'recruitment_psychotest_settings', [] );
            $local_datetime = $confirmed_date . 'T' . $confirmed_time;
            $parsed_datetime = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $local_datetime, wp_timezone() );
            $valid_datetime = $parsed_datetime instanceof DateTimeImmutable
                && $parsed_datetime->format( 'Y-m-d\TH:i' ) === $local_datetime
                && recruitment_is_psychotest_attendance_time_in_window( $settings, $parsed_datetime );
            $return_args = [
                'application_id' => $application_id,
                'show_psychotest_info' => '1',
                'attendance_result' => 'invalid_time',
            ];
            if ( $valid_datetime ) {
                $result = $database->update_psychotest_attendance_time(
                    (string) $applicant['id'],
                    (string) $application_id,
                    $local_datetime
                );
                if ( ! empty( $result['success'] ) ) {
                    $this->schedule_attendance_reminders( $application_id, $local_datetime );
                    $this->send_attendance_confirmation_email( $application_id, $local_datetime );
                    $return_args['attendance_result'] = 'time_updated';
                } else {
                    $return_args['attendance_result'] = 'time_update_failed';
                }
            }
            wp_safe_redirect( recruitment_get_public_url( 'application-process', $return_args ) );
            exit;
        }

        check_admin_referer( 'daw_confirm_psychotest_attendance' );
        $settings = (array) get_option( 'recruitment_psychotest_settings', [] );
        $settings = recruitment_sync_psychotest_closing( $settings );
        $return_args = [
            'application_id' => $application_id,
            'show_psychotest_info' => '1',
        ];
        $psychotest_start = recruitment_psychotest_start_timestamp( $settings );
        $psychotest_closing = recruitment_psychotest_closing_timestamp( $settings );
        if (
            'online' === ( $settings['mode'] ?? '' )
            && 'active' === ( $settings['status'] ?? '' )
            && null !== $psychotest_start
            && $psychotest_start <= time()
            && null !== $psychotest_closing
            && $psychotest_closing > time()
        ) {
            $return_args['attendance_result'] = 'assessment_open';
            wp_safe_redirect( recruitment_get_public_url( 'application-process', $return_args ) );
            exit;
        }

        $attendance = $database->get_psychotest_attendance( (string) $applicant['id'], (string) $application_id );
        $confirmed = is_array( $attendance ) && ! empty( $attendance['confirmed'] );
        $retry_reminder = $confirmed
            && 'online' === ( $settings['mode'] ?? '' )
            && empty( $attendance['reminder_sent'] );
        if ( empty( $settings['attendance_confirmation'] ) && ! $retry_reminder ) {
            $return_args['attendance_result'] = 'disabled';
        } else {
            $deadline_raw = (string) ( $settings['confirmation_deadline'] ?? '' );
            $deadline = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $deadline_raw, wp_timezone() );
            if (
                ! $retry_reminder
                &&
                '' !== $deadline_raw
                && (
                    ! $deadline
                    || $deadline->format( 'Y-m-d\TH:i' ) !== $deadline_raw
                    || $deadline->getTimestamp() < time()
                )
            ) {
                $return_args['attendance_result'] = 'expired';
            } elseif (
                ! $retry_reminder
                && (
                    'active' !== ( $settings['status'] ?? '' )
                    || ( 'online' === ( $settings['mode'] ?? '' ) && null === recruitment_psychotest_closing_timestamp( $settings ) )
                )
            ) {
                $return_args['attendance_result'] = 'closed';
            } else {
                $save_result = $confirmed
                    ? [ 'success' => true ]
                    : $database->confirm_psychotest_attendance( (string) $applicant['id'], (string) $application_id );

                if ( empty( $save_result['success'] ) ) {
                    $return_args['attendance_result'] = 'save_failed';
                } else {
                    $confirmed_target = ! empty( $attendance['confirmed_at'] )
                        ? (string) $attendance['confirmed_at']
                        : ( (string) ( $settings['test_date'] ?? '' ) . 'T' . (string) ( $settings['start_time'] ?? '09:00' ) );
                    $this->schedule_attendance_reminders( $application_id, $confirmed_target );

                    $sent = $this->send_attendance_confirmation_email( $application_id, $confirmed_target );
                    if ( $sent ) {
                        $database->mark_psychotest_reminder_sent( (string) $applicant['id'], (string) $application_id );
                        $return_args['attendance_result'] = 'confirmed';
                    } else {
                        $return_args['attendance_result'] = 'confirmed';
                    }
                }
            }
        }

        wp_safe_redirect( recruitment_get_public_url( 'application-process', $return_args ) );
        exit;
    }

    public function record_account_login( string $user_login, WP_User $user ): void {
        update_user_meta( $user->ID, 'daw_last_login', current_time( 'mysql' ) );
    }

    public function validate_oracle_portal_session(): void {
        if ( ! is_user_logged_in() ) {
            return;
        }

        $raw_request_action = $_REQUEST['action'] ?? '';
        $request_action = is_scalar( $raw_request_action )
            ? sanitize_key( wp_unslash( (string) $raw_request_action ) )
            : '';
        $is_logout_post = in_array( $request_action, [ 'daw_logout', 'daw_applicant_logout' ], true )
            && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) )
            && 'admin-post.php' === basename( (string) ( $_SERVER['PHP_SELF'] ?? '' ) );
        if ( $is_logout_post ) {
            return;
        }

        if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && 'heartbeat' === $request_action ) {
            return;
        }

        $user = wp_get_current_user();
        $account_type = (string) get_user_meta( $user->ID, 'daw_oracle_account_type', true );
        $account_id = (string) get_user_meta( $user->ID, 'daw_oracle_account_id', true );
        if ( '' === $account_type || '' === $account_id ) {
            $portal_roles = [ 'daw_hr', 'daw_user_department' ];
            if ( array_intersect( $portal_roles, (array) $user->roles ) ) {
                wp_logout();
                wp_safe_redirect( recruitment_get_public_url( 'login', [ 'login_error' => 'no_access' ] ) );
                exit;
            }
            return;
        }

        $status = ( new Recruitment_Database() )->get_portal_account_status( $account_type, $account_id );
        if ( ! empty( $status['success'] ) ) {
            $expected_role = 'hr' === $account_type ? 'daw_hr' : ( 'user_department' === $account_type ? 'daw_user_department' : '' );
            $expected_capability = 'hr' === $account_type ? 'manage_recruitment' : ( 'user_department' === $account_type ? 'manage_user_department' : '' );
            $expected_oracle_role = 'hr' === $account_type ? 'ADMIN_HR' : 'KEPALA_DEPARTEMEN';
            $stored_department_id = (string) get_user_meta( $user->ID, 'daw_department_id', true );
            $role_matches = $expected_oracle_role === (string) ( $status['role'] ?? '' );
            $department_matches = 'user_department' !== $account_type || $stored_department_id === (string) ( $status['department_id'] ?? '' );
            if ( '' === $expected_role || ! in_array( $expected_role, (array) $user->roles, true ) || ! user_can( $user, $expected_capability ) || ! $role_matches || ! $department_matches ) {
                wp_logout();
                wp_safe_redirect( recruitment_get_public_url( 'login', [ 'login_error' => 'no_access' ] ) );
                exit;
            }
            $requested_page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
            $department_page = 'daw-user-department' === $requested_page;
            global $pagenow;
            $department_download_action = 'admin-post.php' === $pagenow
                && in_array(
                    sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ),
                    [ 'daw_download_department_profile', 'daw_download_department_document' ],
                    true
                );
            $requested_action = isset( $_POST['action'] ) && is_scalar( $_POST['action'] )
                ? sanitize_key( wp_unslash( (string) $_POST['action'] ) )
                : ( isset( $_POST['daw_ud_action'] ) && is_scalar( $_POST['daw_ud_action'] )
                    ? sanitize_key( wp_unslash( (string) $_POST['daw_ud_action'] ) )
                    : '' );
            $department_post_action = 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) )
                && in_array(
                    $requested_action,
                    [
                        'daw_save_interview_schedule',
                        'daw_delete_interview_slot',
                        'daw_change_department_password',
                        'daw_logout',
                        'save_user_interview',
                    ],
                    true
                );
            if ( ( 'user_department' === $account_type && ! $department_page && ! $department_download_action && ! $department_post_action ) || ( 'hr' === $account_type && $department_page ) ) {
                wp_logout();
                $redirect = 'user_department' === $account_type
                    ? recruitment_get_department_login_url( [ 'login_error' => 'no_access' ] )
                    : recruitment_get_public_url( 'login', [ 'target' => 'hr', 'login_error' => 'no_access' ] );
                wp_safe_redirect( $redirect );
                exit;
            }
            if ( 'ACTIVE' !== (string) $status['status'] ) {
                wp_logout();
                $login_url = 'user_department' === $account_type
                    ? recruitment_get_department_login_url( [ 'login_error' => 'inactive_account' ] )
                    : recruitment_get_public_url( 'login', [ 'target' => 'hr', 'login_error' => 'inactive_account' ] );
                wp_safe_redirect( $login_url );
                exit;
            }
            return;
        }

        $status_error = (string) ( $status['error'] ?? '' );
        if ( 'service_unavailable' === $status_error ) {
            $message = __( 'Status akun belum dapat diverifikasi karena layanan data sedang bermasalah. Sesi Anda tetap tersimpan; silakan coba lagi beberapa saat lagi.', 'recruitment-plugin' );
            if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
                wp_send_json_error( [ 'message' => $message ], 503 );
            }

            wp_die( esc_html( $message ), esc_html__( 'Layanan akun sementara tidak tersedia', 'recruitment-plugin' ), [ 'response' => 503 ] );
        }

        wp_logout();
        $login_error = 'account_not_found' === ( $status['error'] ?? '' ) || 'invalid_account' === ( $status['error'] ?? '' )
            ? 'no_access'
            : 'service_unavailable';
        $login_url = 'user_department' === $account_type
            ? recruitment_get_department_login_url( [ 'login_error' => $login_error ] )
            : recruitment_get_public_url( 'login', [ 'target' => 'hr', 'login_error' => $login_error ] );
        wp_safe_redirect( $login_url );
        exit;
    }

    public function handle_logout(): void {
        if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            wp_die( esc_html__( 'Permintaan logout tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 405 ] );
        }

        check_admin_referer( 'daw_logout' );
        $user = wp_get_current_user();
        $account_type = $user instanceof WP_User
            ? (string) get_user_meta( $user->ID, 'daw_oracle_account_type', true )
            : '';
        $redirect_to = ( 'hr' === $account_type || 'user_department' === $account_type )
            ? recruitment_get_public_url( 'login', [ 'target' => 'hr' ] )
            : wp_validate_redirect(
                esc_url_raw( wp_unslash( $_POST['redirect_to'] ?? '' ) ),
                recruitment_get_public_url( 'login', [ 'target' => 'hr' ] )
            );
        wp_logout();
        wp_safe_redirect( $redirect_to );
        exit;
    }

    public function handle_applicant_logout(): void {
        if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            wp_die( esc_html__( 'Permintaan logout tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 405 ] );
        }
        check_admin_referer( 'daw_applicant_logout' );
        recruitment_clear_applicant_session_cookie();
        $redirect_to = wp_validate_redirect(
            esc_url_raw( wp_unslash( $_POST['redirect_to'] ?? '' ) ),
            recruitment_get_public_url( 'careers' )
        );
        wp_safe_redirect( $redirect_to );
        exit;
    }

    public function handle_applicant_interview_booking(): void {
        if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            wp_die( esc_html__( 'Permintaan booking wawancara tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 405 ] );
        }
        $applicant = recruitment_get_current_applicant();
        if ( ! $applicant || empty( $applicant['id'] ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login' ) );
            exit;
        }
        $application_id = isset( $_POST['application_id'] ) && is_scalar( $_POST['application_id'] )
            ? sanitize_text_field( wp_unslash( (string) $_POST['application_id'] ) )
            : '';
        check_admin_referer( 'daw_book_interview_' . $application_id );

        $database = new Recruitment_Database();
        $applications = $database->get_applicant_interview_applications( (string) $applicant['id'] );
        $interview_type = '';
        foreach ( $applications as $application ) {
            if ( (string) $application_id === (string) ( $application['application_id'] ?? '' ) ) {
                $interview_type = (string) ( $application['interview_type'] ?? '' );
                break;
            }
        }
        if ( $database->has_error() ) {
            $result = [ 'success' => false, 'error' => 'Layanan jadwal wawancara Oracle belum tersedia. Pastikan migrasi scheduler telah diterapkan.' ];
        } elseif ( '' === $interview_type ) {
            $result = [ 'success' => false, 'error' => 'Lamaran belum berada pada tahap wawancara yang dapat dijadwalkan.' ];
        } else {
            $slot_id = isset( $_POST['slot_id'] ) && is_scalar( $_POST['slot_id'] )
                ? sanitize_text_field( wp_unslash( (string) $_POST['slot_id'] ) )
                : '';
            $result = $database->book_application_interview(
                (string) $applicant['id'],
                $application_id,
                $slot_id,
                $interview_type
            );
        }

        set_transient(
            'daw_interview_booking_notice_' . (string) $applicant['id'],
            [
                'success' => (bool) ( $result['success'] ?? false ),
                'message' => (string) ( $result['success'] ?? false )
                    ? 'Jadwal wawancara berhasil dipesan.'
                    : (string) ( $result['error'] ?? 'Booking wawancara gagal disimpan.' ),
            ],
            MINUTE_IN_SECONDS
        );
        wp_safe_redirect( recruitment_get_public_url( 'interview-booking' ) );
        exit;
    }

    public function handle_hr_profile_update(): void {
        $user = wp_get_current_user();
        if ( ! $user instanceof WP_User || 'hr' !== get_user_meta( $user->ID, 'daw_oracle_account_type', true ) ) {
            wp_die( esc_html__( 'Profil tidak dapat diubah.', 'recruitment-plugin' ) );
        }
        check_admin_referer( 'daw_update_hr_profile' );
        $account_id = (string) get_user_meta( $user->ID, 'daw_oracle_account_id', true );
        $username = trim( sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) ) );
        $identity = recruitment_get_current_hr_identity();
        $email = ! empty( $identity['email'] ) ? $identity['email'] : (string) get_user_meta( $user->ID, 'daw_oracle_email', true );
        if ( '' === $email && ! empty( $user->user_email ) && false === strpos( $user->user_email, '@oracle-bridge.invalid' ) ) {
            $email = $user->user_email;
        }
        $result = ( new Recruitment_Database() )->update_hr_profile( $account_id, $username, $email );
        $notice = ! empty( $result['success'] ) ? 'profile_updated' : ( 'duplicate_account' === ( $result['error'] ?? '' ) ? 'duplicate' : 'profile_failed' );
        if ( ! empty( $result['success'] ) ) {
            wp_update_user( [ 'ID' => $user->ID, 'display_name' => $username ] );
            update_user_meta( $user->ID, 'daw_oracle_username', $username );
        }
        wp_safe_redirect( add_query_arg( 'profile_notice', $notice, recruitment_get_admin_url( 'hr-profile' ) ) );
        exit;
    }

    public function handle_hr_email_change_request(): void {
        $user = wp_get_current_user();
        if ( ! $user instanceof WP_User || 'hr' !== get_user_meta( $user->ID, 'daw_oracle_account_type', true ) ) {
            wp_die( esc_html__( 'Profil tidak dapat diubah.', 'recruitment-plugin' ) );
        }
        check_admin_referer( 'daw_request_hr_email_change' );
        $new_email = strtolower( sanitize_email( wp_unslash( $_POST['new_email'] ?? '' ) ) );
        $password = (string) wp_unslash( $_POST['current_password'] ?? '' );
        $account_id = (string) get_user_meta( $user->ID, 'daw_oracle_account_id', true );
        $identity = recruitment_get_current_hr_identity();
        $email = ! empty( $identity['email'] ) ? $identity['email'] : (string) get_user_meta( $user->ID, 'daw_oracle_email', true );
        if ( '' === $email || ! is_email( $email ) ) {
            $email = (string) $user->user_email;
        }
        $verification = ( new Recruitment_Database() )->verify_portal_password( $account_id, 'ADMIN_HR', $password );
        if ( ! is_email( $new_email ) || empty( $verification['success'] ) ) {
            wp_safe_redirect( add_query_arg( 'profile_notice', 'email_invalid', recruitment_get_admin_url( 'hr-profile' ) ) );
            exit;
        }

        // Retrieve existing valid codes if any to avoid invalidating if user requested twice
        $existing = get_transient( 'daw_hr_email_pending_' . $user->ID );
        if ( ! is_array( $existing ) ) {
            $existing = get_transient( 'daw_hr_email_old_' . $user->ID );
        }
        $valid_codes = [];
        if ( is_array( $existing ) && ! empty( $existing['valid_codes'] ) && is_array( $existing['valid_codes'] ) ) {
            $valid_codes = array_map( 'strval', $existing['valid_codes'] );
        } elseif ( is_array( $existing ) && ! empty( $existing['raw_code'] ) ) {
            $valid_codes = [ (string) $existing['raw_code'] ];
        }

        $code = (string) random_int( 10000, 99999 );
        $valid_codes[] = $code;
        if ( count( $valid_codes ) > 4 ) {
            $valid_codes = array_slice( $valid_codes, -4 );
        }

        $pending_data = [
            'account_id'  => $account_id,
            'new_email'   => $new_email,
            'raw_code'    => $code,
            'valid_codes' => $valid_codes,
            'code'        => wp_hash( $code ),
            'time'        => time(),
        ];
        set_transient( 'daw_hr_email_pending_' . $user->ID, $pending_data, 30 * MINUTE_IN_SECONDS );
        set_transient( 'daw_hr_email_old_' . $user->ID, $pending_data, 30 * MINUTE_IN_SECONDS );
        set_transient( 'daw_hr_email_new_' . $user->ID, $pending_data, 30 * MINUTE_IN_SECONDS );
        
        $html_old = '<div style="font-family:Arial,sans-serif;max-width:540px;margin:0 auto;padding:24px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff;">'
            . '<div style="padding-bottom:16px;border-bottom:1px solid #f3f4f6;margin-bottom:20px;">'
            . '<span style="font-size:12px;font-weight:700;color:#c8102e;letter-spacing:.05em;">DAW REKRUTMEN | PORTAL ADMIN HR</span>'
            . '<h2 style="margin:8px 0 0;font-size:20px;color:#111827;">Kode Konfirmasi Perubahan Email</h2>'
            . '</div>'
            . '<p style="font-size:14px;color:#374151;line-height:1.6;">Kami menerima permintaan penggantian alamat email akun Admin HR DAW Anda ke: <strong>' . esc_html( $new_email ) . '</strong>.</p>'
            . '<p style="font-size:14px;color:#374151;line-height:1.6;">Masukkan kode verifikasi 5 angka berikut pada halaman profil Admin HR Anda untuk langsung mengonfirmasi penggantian email:</p>'
            . '<div style="margin:24px 0;padding:18px;background:#f9fafb;border:2px dashed #c8102e;border-radius:10px;text-align:center;">'
            . '<span style="font-size:11px;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:6px;">Kode Verifikasi 5 Angka</span>'
            . '<span style="font-size:32px;font-weight:800;color:#c8102e;letter-spacing:6px;font-family:monospace;">' . esc_html( $code ) . '</span>'
            . '</div>'
            . '<p style="font-size:12px;color:#6b7280;line-height:1.5;">Kode ini berlaku selama <strong>30 menit</strong>. Jika Anda tidak merasa melakukan permintaan ini, segera amankan akun Anda.</p>'
            . '</div>';

        $sent = wp_mail(
            $email,
            'Kode Konfirmasi Perubahan Email Admin HR: ' . $code,
            $html_old,
            [ 'Content-Type: text/html; charset=UTF-8' ]
        );
        wp_safe_redirect( add_query_arg( 'profile_notice', $sent ? 'old_code_sent' : 'email_failed', recruitment_get_admin_url( 'hr-profile' ) ) );
        exit;
    }

    public function handle_hr_email_old_confirmation(): void {
        $user = wp_get_current_user();
        if ( ! $user instanceof WP_User || 'hr' !== get_user_meta( $user->ID, 'daw_oracle_account_type', true ) ) {
            wp_die( esc_html__( 'Profil tidak dapat diubah.', 'recruitment-plugin' ) );
        }
        check_admin_referer( 'daw_confirm_hr_email_old' );
        
        $pending = get_transient( 'daw_hr_email_pending_' . $user->ID );
        if ( ! is_array( $pending ) ) {
            $pending = get_transient( 'daw_hr_email_old_' . $user->ID );
        }
        if ( ! is_array( $pending ) ) {
            $pending = get_transient( 'daw_hr_email_new_' . $user->ID );
        }

        $code = preg_replace( '/\D/', '', (string) wp_unslash( $_POST['verification_code'] ?? '' ) );
        
        $is_valid = false;
        if ( is_array( $pending ) && 5 === strlen( $code ) ) {
            if ( ! empty( $pending['valid_codes'] ) && in_array( $code, (array) $pending['valid_codes'], true ) ) {
                $is_valid = true;
            } elseif ( ! empty( $pending['raw_code'] ) && $code === (string) $pending['raw_code'] ) {
                $is_valid = true;
            } elseif ( ! empty( $pending['code'] ) && hash_equals( (string) $pending['code'], wp_hash( $code ) ) ) {
                $is_valid = true;
            }
        }

        if ( ! $is_valid ) {
            wp_safe_redirect( add_query_arg( 'profile_notice', 'code_invalid', recruitment_get_admin_url( 'hr-profile' ) ) );
            exit;
        }

        $new_email = strtolower( trim( (string) ( $pending['new_email'] ?? $pending['email'] ?? '' ) ) );
        $account_id = (string) ( $pending['account_id'] ?? get_user_meta( $user->ID, 'daw_oracle_account_id', true ) );

        $db = new Recruitment_Database();
        $result = $db->update_hr_email( $account_id, $new_email );

        delete_transient( 'daw_hr_email_pending_' . $user->ID );
        delete_transient( 'daw_hr_email_old_' . $user->ID );
        delete_transient( 'daw_hr_email_new_' . $user->ID );

        if ( ! empty( $result['success'] ) ) {
            update_user_meta( $user->ID, 'daw_oracle_email', $new_email );
            wp_update_user( [ 'ID' => $user->ID, 'user_email' => $new_email ] );
            $curr_display = (string) $user->display_name;
            if ( '' === $curr_display || false !== strpos( $curr_display, '@' ) ) {
                wp_update_user( [ 'ID' => $user->ID, 'display_name' => $new_email ] );
                update_user_meta( $user->ID, 'daw_oracle_username', $new_email );
            }
            wp_safe_redirect( add_query_arg( 'profile_notice', 'email_updated', recruitment_get_admin_url( 'hr-profile' ) ) );
            exit;
        }

        $notice = 'duplicate_email' === ( $result['error'] ?? '' ) ? 'duplicate' : 'profile_failed';
        wp_safe_redirect( add_query_arg( 'profile_notice', $notice, recruitment_get_admin_url( 'hr-profile' ) ) );
        exit;
    }

    /**
     * Alias untuk handle_hr_email_old_confirmation().
     *
     * Alur verifikasi email HR telah disederhanakan menjadi satu kode OTP
     * yang dikirim hanya ke email lama dan dapat dikonfirmasi dari form
     * yang sama. Method ini dipertahankan agar hook admin_post yang sudah
     * terdaftar (daw_confirm_hr_email_new) tetap berfungsi tanpa perubahan
     * routing di sisi WordPress.
     */
    public function handle_hr_email_new_confirmation(): void {
        $this->handle_hr_email_old_confirmation();
    }

    public function handle_hr_email_change_confirmation(): void {
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( recruitment_get_public_url( 'login', [ 'target' => 'hr' ] ) );
            exit;
        }
        $token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
        $pending = get_transient( 'daw_hr_email_change_' . hash( 'sha256', $token ) );
        $user = wp_get_current_user();
        if ( ! is_array( $pending ) || ! $user instanceof WP_User || (int) ( $pending['user_id'] ?? 0 ) !== $user->ID ) {
            wp_safe_redirect( add_query_arg( 'profile_notice', 'email_invalid', recruitment_get_admin_url( 'hr-profile' ) ) );
            exit;
        }
        $db = new Recruitment_Database();
        $new_email = strtolower( (string) $pending['email'] );
        $result = $db->update_hr_email( (string) $pending['account_id'], $new_email );
        delete_transient( 'daw_hr_email_change_' . hash( 'sha256', $token ) );
        if ( ! empty( $result['success'] ) ) {
            update_user_meta( $user->ID, 'daw_oracle_email', $new_email );
            wp_update_user( [ 'ID' => $user->ID, 'user_email' => $new_email ] );
            $curr_display = (string) $user->display_name;
            if ( '' === $curr_display || false !== strpos( $curr_display, '@' ) ) {
                wp_update_user( [ 'ID' => $user->ID, 'display_name' => $new_email ] );
                update_user_meta( $user->ID, 'daw_oracle_username', $new_email );
            }
        }
        wp_safe_redirect( add_query_arg( 'profile_notice', ! empty( $result['success'] ) ? 'email_updated' : 'profile_failed', recruitment_get_admin_url( 'hr-profile' ) ) );
        exit;
    }

    public function reject_inactive_account( $user ) {
        if ( $user instanceof WP_User && '1' === get_user_meta( $user->ID, 'daw_account_inactive', true ) ) {
            return new WP_Error( 'daw_account_inactive', __( 'Akun ini sedang dinonaktifkan. Hubungi administrator.', 'recruitment-plugin' ) );
        }

        return $user;
    }

    public function reject_direct_applicant_login( $user ) {
        if ( $user instanceof WP_User && in_array( 'daw_applicant', (array) $user->roles, true ) ) {
            return new WP_Error( 'daw_applicant_oracle_login_required', __( 'Pelamar harus masuk melalui portal rekrutmen.', 'recruitment-plugin' ) );
        }

        return $user;
    }

    public function reject_direct_employee_login( $user ) {
        if (
            $user instanceof WP_User
            && (
                in_array( 'daw_hr', (array) $user->roles, true )
                || in_array( 'daw_user_department', (array) $user->roles, true )
                || '1' === get_user_meta( $user->ID, 'daw_department_user', true )
                || '' !== (string) get_user_meta( $user->ID, 'daw_oracle_account_type', true )
            )
        ) {
            return new WP_Error( 'daw_oracle_employee_login_required', __( 'Akun karyawan harus masuk melalui portal rekrutmen.', 'recruitment-plugin' ) );
        }

        return $user;
    }

    public function handle_interview_booking(): void {
        $screen = sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) );
        if ( 'interview-booking' !== $screen || 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            return;
        }

        $raw_application_id = $_POST['application_id'] ?? '';
        $application_id = is_scalar( $raw_application_id )
            ? sanitize_text_field( wp_unslash( (string) $raw_application_id ) )
            : '';
        if ( recruitment_is_ui_preview() || '1' === sanitize_text_field( wp_unslash( $_POST['daw_ui_preview'] ?? '' ) ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'read_only' ] ) );
            exit;
        }

        $applicant = recruitment_get_current_applicant();
        if ( ! $applicant ) {
            recruitment_abort_if_applicant_session_unavailable();
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login', [ 'redirect_to' => 'applicant-dashboard' ] ) );
            exit;
        }

        $raw_nonce = $_POST['interview_booking_nonce'] ?? '';
        $nonce = is_scalar( $raw_nonce )
            ? sanitize_text_field( wp_unslash( (string) $raw_nonce ) )
            : '';
        if ( ! ctype_digit( $application_id ) || '0' === $application_id || ! wp_verify_nonce( $nonce, 'daw_book_interview_' . $application_id ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'invalid_request' ] ) );
            exit;
        }

        $database = new Recruitment_Database();
        $application = $database->get_applicant_application( (string) $applicant['id'], $application_id );
        if ( $database->has_error() ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'service_unavailable' ] ) );
            exit;
        }
        if ( ! $application ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'invalid_application' ] ) );
            exit;
        }
        $timeline = $database->get_applicant_application_timeline( (string) $applicant['id'], $application_id );
        if ( $database->has_error() ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'service_unavailable' ] ) );
            exit;
        }
        if ( recruitment_has_user_interview_result( $timeline ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'stage_not_eligible' ] ) );
            exit;
        }
        $final_status = strtoupper( trim( (string) ( ( $application['final_status'] ?? '' ) ?: ( $application['status'] ?? '' ) ) ) );
        if ( in_array( $final_status, [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'read_only' ] ) );
            exit;
        }
        $interview_type = [
            'INTERVIEW_HR' => 'HR',
            'INTERVIEW_USER' => 'USER',
        ][ strtoupper( trim( (string) ( $application['status'] ?? '' ) ) ) ] ?? '';
        if ( '' === $interview_type ) {
            wp_safe_redirect( recruitment_get_public_url( 'interview-booking', [ 'application_id' => $application_id, 'booking_result' => 'stage_not_eligible' ] ) );
            exit;
        }

        $raw_schedule_id = $_POST['schedule_id'] ?? '';
        $schedule_id = is_scalar( $raw_schedule_id ) ? absint( $raw_schedule_id ) : 0;
        $raw_reschedule = $_POST['reschedule'] ?? '';
        $reschedule = is_scalar( $raw_reschedule ) && '1' === sanitize_text_field( wp_unslash( (string) $raw_reschedule ) );
        $result = $database->book_applicant_interview_slot(
            (string) $applicant['id'],
            $application_id,
            $interview_type,
            $schedule_id,
            $reschedule
        );
        if ( ! empty( $result['success'] ) ) {
            $schedule_details = isset( $result['schedule'] ) && is_array( $result['schedule'] ) ? $result['schedule'] : [];
            $this->notify_interview_booking_staff( $applicant, $application, $interview_type, $reschedule, $schedule_details );
        }
        $notice = ! empty( $result['success'] )
            ? ( $reschedule ? 'rescheduled' : 'booked' )
            : (string) ( $result['error'] ?? 'service_unavailable' );
        $redirect_args = [
            'application_id' => $application_id,
            'booking_result' => sanitize_key( $notice ),
        ];
        if ( $reschedule && empty( $result['success'] ) ) {
            $redirect_args['change_schedule'] = '1';
        }
        wp_safe_redirect( recruitment_get_public_url( 'interview-booking', $redirect_args ) );
        exit;
    }

    public function handle_mark_interview_notifications_read(): void {
        if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_user_department' ) ) {
            wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengubah notifikasi.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( 'daw_mark_interview_notifications_read' );

        $user_id = get_current_user_id();
        $notifications = get_user_meta( $user_id, 'daw_interview_notifications', true );
        if ( is_array( $notifications ) ) {
            foreach ( $notifications as &$notification ) {
                if ( is_array( $notification ) ) {
                    $notification['unread'] = false;
                }
            }
            unset( $notification );
            update_user_meta( $user_id, 'daw_interview_notifications', $notifications );
        }

        $raw_redirect = isset( $_POST['redirect_to'] ) && is_scalar( $_POST['redirect_to'] )
            ? esc_url_raw( wp_unslash( (string) $_POST['redirect_to'] ) )
            : admin_url();
        wp_safe_redirect( wp_validate_redirect( $raw_redirect, admin_url() ) );
        exit;
    }

    /**
     * Notify the relevant staff after the booking transaction has committed.
     *
     * @param array<string, mixed> $applicant
     * @param array<string, mixed> $application
     */
    private function notify_interview_booking_staff(
        array $applicant,
        array $application,
        string $interview_type,
        bool $reschedule,
        array $booking
    ): void {
        if ( empty( $booking['schedule_date'] ) || empty( $booking['start_time'] ) ) {
            error_log( 'Interview booking was committed but its notification details could not be loaded.' );
            return;
        }

        $schedule_date = (string) ( $booking['schedule_date'] ?? '' );
        $schedule_time = substr( (string) ( $booking['start_time'] ?? '' ), 0, 5 );
        $schedule_start = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $schedule_date . ' ' . $schedule_time,
            wp_timezone()
        );
        if ( ! $schedule_start instanceof DateTimeImmutable ) {
            error_log( 'Interview booking was committed but its notification date was invalid.' );
            return;
        }

        $date_label = wp_date( 'j F Y, H:i', $schedule_start->getTimestamp() );
        $candidate_name = sanitize_text_field( (string) ( $applicant['name'] ?? 'Pelamar' ) );
        $position = sanitize_text_field( (string) ( $application['title'] ?? '' ) );
        $department = sanitize_text_field( (string) ( $application['department'] ?? '' ) );
        $department_id = absint( $application['department_id'] ?? 0 );
        $interview_label = 'HR' === $interview_type ? 'HR' : 'User Department';
        $title = $reschedule ? 'Jadwal wawancara diperbarui' : 'Booking wawancara baru';
        $message = $candidate_name . ( '' !== $position ? ' · ' . $position : '' )
            . ( '' !== $department ? ' · ' . $department : '' )
            . ' · ' . $date_label;
        $page = 'HR' === $interview_type ? 'recruitment-interview-schedule' : 'recruitment-interview-schedule-user';
        $notification_url = add_query_arg(
            [
                'page' => $page,
                'month' => substr( $schedule_date, 0, 7 ),
                'schedule_view' => 'agenda',
            ],
            admin_url( 'admin.php' )
        );

        $roles = 'HR' === $interview_type
            ? [ 'daw_hr', 'administrator' ]
            : [ 'daw_user_department', 'administrator' ];
        $recipients = get_users( [ 'role__in' => $roles, 'fields' => 'all' ] );
        if ( 'USER' === $interview_type ) {
            $recipients = array_merge(
                $recipients,
                get_users( [ 'meta_key' => 'daw_department_user', 'meta_value' => '1', 'fields' => 'all' ] )
            );
        }
        $unique_recipients = [];
        foreach ( $recipients as $recipient ) {
            if ( ! $recipient instanceof WP_User || isset( $unique_recipients[ $recipient->ID ] ) ) {
                continue;
            }
            $recipient_department_id = absint( get_user_meta( $recipient->ID, 'daw_department_id', true ) );
            if (
                'USER' === $interview_type
                && 0 !== $recipient_department_id
                && $department_id !== $recipient_department_id
            ) {
                continue;
            }
            if ( 'USER' === $interview_type && 0 === $recipient_department_id && ! in_array( 'administrator', (array) $recipient->roles, true ) ) {
                continue;
            }
            $unique_recipients[ $recipient->ID ] = $recipient;
        }

        if ( empty( $unique_recipients ) ) {
            error_log( 'Interview booking was committed but no matching staff notification recipients were found.' );
            return;
        }

        foreach ( $unique_recipients as $recipient ) {
            $items = get_user_meta( $recipient->ID, 'daw_interview_notifications', true );
            $items = is_array( $items ) ? $items : [];
            array_unshift(
                $items,
                [
                    'id' => wp_generate_uuid4(),
                    'title' => $title,
                    'message' => $message,
                    'url' => $notification_url,
                    'created_at' => current_time( 'timestamp', true ),
                    'unread' => true,
                ]
            );
            if ( ! update_user_meta( $recipient->ID, 'daw_interview_notifications', array_slice( $items, 0, 30 ) ) ) {
                error_log( 'Interview booking was committed but a staff notification could not be saved.' );
            }

            $email = sanitize_email( (string) get_user_meta( $recipient->ID, 'daw_oracle_email', true ) );
            if ( '' === $email ) {
                $email = sanitize_email( $recipient->user_email );
            }
            if ( '' !== $email ) {
                $subject = sprintf( '[Rekrutmen DAW] %s', $title );
                $body = sprintf(
                    "%s untuk wawancara %s.\n\nPelamar: %s\nPosisi: %s\nDepartemen: %s\nJadwal: %s\n\nBuka agenda: %s",
                    $reschedule ? 'Perubahan jadwal berhasil disimpan' : 'Pelamar berhasil melakukan booking',
                    $interview_label,
                    $candidate_name,
                    $position,
                    $department,
                    $date_label,
                    $notification_url
                );
                try {
                    $email_sent = wp_mail( $email, $subject, $body );
                } catch ( Throwable $exception ) {
                    error_log( 'Interview booking notification email could not be sent.' );
                    continue;
                }
                if ( ! $email_sent ) {
                    error_log( 'Interview booking notification email could not be sent.' );
                }
            }
        }
    }

    public function handle_applicant_account(): void {
        $screen = sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) );
        if ( 'applicant-file' === $screen && 'GET' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            $this->serve_applicant_file();
        }
        if ( ! in_array( $screen, [ 'applicant-login', 'applicant-register', 'account-profile', 'applicant-reset-password' ], true ) || 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            return;
        }

        $preview_submission = recruitment_is_ui_preview()
            || '1' === sanitize_text_field( wp_unslash( $_POST['daw_ui_preview'] ?? '' ) );
        if ( $preview_submission ) {
            wp_safe_redirect( recruitment_get_public_url( $screen, [ 'preview_notice' => 'read_only' ] ) );
            exit;
        }

        $auth_action = sanitize_key( wp_unslash( $_POST['applicant_auth_action'] ?? '' ) );
        if ( 'request_password_reset' === $auth_action ) {
            $this->handle_applicant_password_reset_request();
            return;
        }

        if ( 'execute_password_reset' === $auth_action || 'applicant-reset-password' === $screen ) {
            $this->handle_applicant_password_reset();
            return;
        }

        if ( 'account-profile' === $screen && isset( $_POST['applicant_password_nonce'] ) ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['applicant_password_nonce'] ) ), 'applicant_password_change' ) ) {
                $this->redirect_to_applicant_screen( 'account-profile', 'invalid_request' );
            }
            $applicant = recruitment_get_current_applicant();
            if ( ! $applicant ) {
                recruitment_abort_if_applicant_session_unavailable();
                $this->redirect_to_applicant_screen( 'applicant-login', '' );
            }
            $new_password = (string) wp_unslash( $_POST['new_password'] ?? '' );
            if ( $new_password !== (string) wp_unslash( $_POST['password_confirmation'] ?? '' ) ) {
                $this->redirect_to_applicant_screen( 'account-profile', 'password_mismatch' );
            }
            $result = ( new Recruitment_Database() )->change_applicant_password(
                (string) $applicant['id'],
                (string) wp_unslash( $_POST['current_password'] ?? '' ),
                $new_password
            );
            $notice = ! empty( $result['success'] )
                ? 'password_updated'
                : ( 'invalid_current_password' === ( $result['error'] ?? '' ) ? 'current_password' : 'profile_update_failed' );
            $this->redirect_to_applicant_screen( 'account-profile', $notice );
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['applicant_account_nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'applicant_account_' . $screen ) ) {
            $this->redirect_to_applicant_screen( 'applicant-register' === $screen ? 'applicant-register' : $screen, 'invalid_request' );
        }

        if ( 'applicant-register' === $screen ) {
            $password = (string) wp_unslash( $_POST['password'] ?? '' );
            $password_confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );

            $profile_service = new Recruitment_Applicant_Profile();
            $prepared_profile = $profile_service->prepare( $_POST, $_FILES, [], true );
            if ( empty( $prepared_profile['success'] ) ) {
                $this->keep_applicant_registration_input( (string) ( $prepared_profile['error'] ?? 'invalid_profile' ) );
                return;
            }
            if ( strlen( $password ) < 10 || $password !== $password_confirmation ) {
                $profile_service->delete_documents( $prepared_profile['new_documents'] ?? [] );
                $this->keep_applicant_registration_input( 'password_mismatch' );
                return;
            }

            $profile = $prepared_profile['profile'];
            $created = ( new Recruitment_Database() )->create_applicant_account( $profile['email'], $profile['full_name'], $password, $profile );
            if ( empty( $created['success'] ) ) {
                $profile_service->delete_documents( $prepared_profile['new_documents'] ?? [] );
                $error = (string) ( $created['error'] ?? 'registration_failed' );
                $notice = 'email_exists' === $error
                    ? 'email_exists'
                    : ( 'invalid_account_data' === $error
                        ? 'invalid_registration'
                        : ( 'schema_not_ready' === $error ? 'registration_setup_required' : 'registration_failed' ) );
                $this->keep_applicant_registration_input( $notice );
                return;
            }

            if ( ! recruitment_start_applicant_session( $created['account'] ) ) {
                $this->redirect_to_applicant_screen( 'applicant-register', 'registration_failed' );
            }
            wp_safe_redirect( $this->get_applicant_destination_from_post() );
            exit;
        }

        if ( 'applicant-login' === $screen ) {
            $login = sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) );
            $password = (string) wp_unslash( $_POST['password'] ?? '' );
            $throttle_key = 'daw_applicant_login_' . hash( 'sha256', strtolower( trim( $login ) ) . '|' . sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
            $throttle = get_transient( $throttle_key );
            if ( is_array( $throttle ) && (int) ( $throttle['blocked_until'] ?? 0 ) > time() ) {
                $this->redirect_to_applicant_screen( 'applicant-login', 'login_throttled' );
            }
            $result = ( new Recruitment_Database() )->authenticate_applicant_account( $login, $password );
            if ( empty( $result['success'] ) ) {
                $error = (string) ( $result['error'] ?? 'invalid_credentials' );
                if ( 'invalid_credentials' === $error ) {
                    $attempts = is_array( $throttle ) ? (int) ( $throttle['attempts'] ?? 0 ) + 1 : 1;
                    set_transient( $throttle_key, [ 'attempts' => $attempts, 'blocked_until' => $attempts >= 5 ? time() + 15 * MINUTE_IN_SECONDS : 0 ], 15 * MINUTE_IN_SECONDS );
                }
                $login_error = 'service_unavailable' === $error
                    ? 'account_unavailable'
                    : ( 'inactive_account' === $error ? 'account_inactive' : 'invalid_credentials' );
                $this->redirect_to_applicant_screen( 'applicant-login', $login_error );
            }
            delete_transient( $throttle_key );
            if ( ! recruitment_start_applicant_session( $result['account'], ! empty( $_POST['remember'] ) ) ) {
                $this->redirect_to_applicant_screen( 'applicant-login', 'invalid_credentials' );
            }

            wp_safe_redirect( $this->get_applicant_destination_from_post() );
            exit;
        }

        $applicant = recruitment_get_current_applicant();
        if ( ! $applicant ) {
            recruitment_abort_if_applicant_session_unavailable();
            $this->redirect_to_applicant_screen( 'applicant-login', '' );
        }

        $profile_service = new Recruitment_Applicant_Profile();
        $prepared_profile = $profile_service->prepare(
            $_POST,
            $_FILES,
            is_array( $applicant['profile_details'] ?? null ) ? $applicant['profile_details'] : []
        );
        if ( empty( $prepared_profile['success'] ) ) {
            $error = (string) ( $prepared_profile['error'] ?? 'invalid_profile' );
            $this->redirect_to_applicant_screen(
                'account-profile',
                in_array( $error, [ 'invalid_social_media', 'invalid_application_answers' ], true ) ? $error : 'invalid_profile'
            );
        }
        $profile = $prepared_profile['profile'];
        $profile['city'] = (string) ( $applicant['city'] ?? '' );
        $profile['province'] = (string) ( $applicant['province'] ?? '' );
        $updated = ( new Recruitment_Database() )->update_applicant_profile( (string) $applicant['id'], $profile );
        if ( empty( $updated['success'] ) ) {
            $profile_service->delete_documents( $prepared_profile['new_documents'] ?? [] );
            $error = (string) ( $updated['error'] ?? 'profile_update_failed' );
            $this->redirect_to_applicant_screen( 'account-profile', 'email_exists' === $error ? 'email_exists' : 'profile_update_failed' );
        }

        $profile_service->delete_documents( $prepared_profile['replaced_documents'] ?? [] );
        wp_safe_redirect( recruitment_get_public_url( 'account-profile', [ 'profile_saved' => '1' ] ) );
        exit;
    }

    public function serve_applicant_file(): void {
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        $applicant = recruitment_get_current_applicant();
        $candidate_id = isset( $_GET['candidate_id'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['candidate_id'] ) ) : '';
        $application_id = isset( $_GET['application_id'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['application_id'] ) ) : '';
        $document_type = sanitize_key( wp_unslash( $_GET['document'] ?? '' ) );

        $document_aliases = [
            'foto'         => 'profile_photo',
            'foto_terkini' => 'profile_photo',
            'cv'           => 'resume',
            'cv_resume'    => 'resume',
            'portofolio'   => 'portfolio',
        ];
        if ( isset( $document_aliases[ $document_type ] ) ) {
            $document_type = $document_aliases[ $document_type ];
        }

        $is_hr_admin = function_exists( 'current_user_can' ) && ( current_user_can( 'manage_recruitment' ) || current_user_can( 'manage_options' ) );
        $is_user_dept_only = function_exists( 'current_user_can' ) && current_user_can( 'manage_user_department' ) && ! $is_hr_admin;

        // 1. Prefer the application link for HR so overlapping login/profile IDs cannot select another candidate.
        if ( '' !== $application_id && $is_hr_admin ) {
            $application_report = ( new Recruitment_Database() )->get_admin_application_profile( $application_id );
            if (
                is_array( $application_report )
                && ( '' === $candidate_id || (string) ( $application_report['application']['candidate_id'] ?? '' ) === $candidate_id )
            ) {
                $applicant = [
                    'profile_details' => $application_report['profile']['profile_details'] ?? [],
                ];
            } else {
                $applicant = null;
            }
        }
        // 2. Legacy HR / Admin links use candidate_id.
        elseif ( '' !== $candidate_id && $is_hr_admin ) {
            $admin_applicant = ( new Recruitment_Database() )->get_admin_applicant( $candidate_id );
            if ( $admin_applicant ) {
                $applicant = $admin_applicant;
            }
        }
        // User Department documents are restricted to the assigned application.
        elseif ( '' !== $application_id && $is_user_dept_only ) {
            if ( ! in_array( $document_type, [ 'resume', 'profile_photo' ], true ) ) {
                status_header( 403 );
                exit;
            }
            $account_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
            $department_report = ( new Recruitment_Database() )->get_user_department_candidate_detail( $application_id, $account_id );
            if (
                $department_report
                && ( '' === $candidate_id || (string) ( $department_report['application']['candidate_id'] ?? '' ) === $candidate_id )
            ) {
                $applicant = [
                    'profile_details' => $department_report['profile']['profile_details'] ?? [],
                ];
            } else {
                $applicant = null;
            }
        }
        // Applicants can access their own documents through their authenticated session.
        elseif ( $applicant ) {
            // Use the applicant resolved from the authenticated session above.
        }
        // HR Admin without candidate_id (for example, an applicant profile preview).
        elseif ( $is_hr_admin ) {
            $applicant = recruitment_get_current_applicant();
        } else {
            recruitment_abort_if_applicant_session_unavailable();
            status_header( 403 );
            exit;
        }

        $allowed_document_types = [ 'profile_photo', 'resume', 'portfolio', 'ktp', 'ijazah', 'transkrip' ];
        if ( ! $applicant || ! in_array( $document_type, $allowed_document_types, true ) ) {
            status_header( 404 );
            exit;
        }

        $profile_details = is_array( $applicant['profile_details'] ?? null ) ? $applicant['profile_details'] : [];
        $document = $profile_details['documents'][ $document_type ] ?? null;
        if ( ! is_array( $document ) ) {
            status_header( 404 );
            exit;
        }

        $profile_service = new Recruitment_Applicant_Profile();
        $path = $profile_service->document_path( $document );
        $mime_type = (string) ( $document['mime_type'] ?? '' );
        $allowed_mime_types = [
            'profile_photo' => [ 'image/jpeg', 'image/png', 'image/jpg', 'image/pjpeg' ],
            'resume'        => [ 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ],
            'portfolio'     => [ 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png', 'image/jpg', 'image/pjpeg' ],
            'ktp'           => [ 'image/jpeg', 'image/png', 'image/jpg', 'application/pdf' ],
            'ijazah'        => [ 'image/jpeg', 'image/png', 'image/jpg', 'application/pdf' ],
            'transkrip'     => [ 'image/jpeg', 'image/png', 'image/jpg', 'application/pdf' ],
        ];
        $type_allowed_mimes = $allowed_mime_types[ $document_type ] ?? [ 'image/jpeg', 'image/png', 'application/pdf' ];
        if ( null === $path || ! is_file( $path ) || ! is_readable( $path ) || ! in_array( $mime_type, $type_allowed_mimes, true ) ) {
            status_header( 404 );
            exit;
        }

        $file_info = finfo_open( FILEINFO_MIME_TYPE );
        if ( false === $file_info ) {
            status_header( 500 );
            exit;
        }
        $actual_mime_type = finfo_file( $file_info, $path );
        finfo_close( $file_info );
        if ( ! in_array( $actual_mime_type, $type_allowed_mimes, true ) ) {
            status_header( 404 );
            exit;
        }

        $filename = sanitize_file_name( (string) ( $document['name'] ?? 'dokumen-pelamar' ) );
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: ' . $actual_mime_type );
        header( 'Content-Length: ' . (string) filesize( $path ) );
        header( 'Content-Disposition: ' . ( 'profile_photo' === $document_type ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $filename ) . '"' );
        header( 'Cache-Control: private, no-cache, no-store, must-revalidate' );
        readfile( $path );
        exit;
    }

    private function redirect_to_applicant_screen( string $screen, string $error = '' ): void {
        $arguments = [];
        if ( '' !== $error ) {
            $arguments['account_error'] = $error;
        }
        if ( 'account-profile' === $screen ) {
            $arguments['edit'] = '1';
        }
        wp_safe_redirect( recruitment_get_public_url( $screen, $arguments ) );
        exit;
    }

    private function keep_applicant_registration_input( string $error ): void {
        $input = wp_unslash( $_POST );
        $text = static function ( $value, int $limit = 10000 ): string {
            if ( ! is_scalar( $value ) ) {
                return '';
            }
            return substr( sanitize_textarea_field( (string) $value ), 0, $limit );
        };
        $rows = static function ( $value, array $fields, int $limit ) use ( $text ): array {
            if ( ! is_array( $value ) ) {
                return [];
            }
            $result = [];
            foreach ( array_slice( array_values( $value ), 0, $limit ) as $row ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }
                $safe_row = [];
                foreach ( $fields as $field ) {
                    $safe_row[ $field ] = $text( $row[ $field ] ?? '', 1000 );
                }
                $result[] = $safe_row;
            }
            return $result;
        };

        $answers = [];
        if ( is_array( $input['application_answers'] ?? null ) ) {
            foreach ( array_slice( $input['application_answers'], 0, 200, true ) as $key => $value ) {
                if ( is_string( $key ) && is_scalar( $value ) ) {
                    $answers[ sanitize_key( $key ) ] = $text( $value );
                }
            }
        }

        $details = [
            'education_level' => $text( $input['education_level'] ?? '' ),
            'institution' => $text( $input['institution'] ?? '' ),
            'major' => $text( $input['major'] ?? '' ),
            'gpa' => $text( $input['gpa'] ?? '' ),
            'graduation_year' => $text( $input['graduation_year'] ?? '' ),
            'work_experiences' => $rows( $input['work_experiences'] ?? [], [ 'company', 'position', 'period' ], 50 ),
            'social_media' => $rows( $input['social_media'] ?? [], [ 'platform', 'username' ], 10 ),
            'marital_status' => $text( $input['marital_status'] ?? '' ),
            'family_members' => $rows( $input['family_members'] ?? [], [ 'name', 'relationship', 'age', 'education' ], 50 ),
            'interests' => $text( $input['interests'] ?? '' ),
            'application_answers' => $answers,
            'documents' => [],
        ];

        $GLOBALS['daw_applicant_registration_form_state'] = [
            'error' => sanitize_key( $error ),
            'profile' => [
                'full_name' => $text( $input['full_name'] ?? '', 255 ),
                'email' => sanitize_email( $text( $input['email'] ?? '', 254 ) ),
                'gender' => $text( $input['gender'] ?? '', 100 ),
                'birth_place' => $text( $input['birth_place'] ?? '', 255 ),
                'birth_date' => $text( $input['birth_date'] ?? '', 10 ),
                'phone' => $text( $input['phone'] ?? '', 19 ),
                'address' => $text( $input['address'] ?? '', 100 ),
                'profile_details' => $details,
            ],
        ];
    }

    private function get_applicant_destination_from_post(): string {
        $screen = isset( $_POST['redirect_to'] ) && is_scalar( $_POST['redirect_to'] )
            ? sanitize_key( wp_unslash( (string) $_POST['redirect_to'] ) )
            : '';
        if ( 'application-form' === $screen ) {
            $job_id = isset( $_POST['job_id'] ) && is_scalar( $_POST['job_id'] )
                ? absint( wp_unslash( (string) $_POST['job_id'] ) )
                : 0;
            return $job_id
                ? recruitment_get_public_url( 'application-form', [ 'job_id' => $job_id ] )
                : recruitment_get_public_url( 'careers' );
        }
        return recruitment_get_public_url( 'careers' );
    }

    public function handle_portal_login(): void {
        $requested_screen = sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? '' ) );
        if ( ! in_array( $requested_screen, [ 'portal', 'login', 'forgot-password', 'reset-password' ], true ) ) {
            return;
        }

        $submitted_target = 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
            ? ( $_POST['target'] ?? '' )
            : ( $_GET['target'] ?? '' );
        $target = 'user_department' === sanitize_key( wp_unslash( $submitted_target ) ) ? 'user_department' : 'hr';
        $capability = 'user_department' === $target ? 'manage_user_department' : 'manage_recruitment';
        $dashboard_url = 'user_department' === $target
            ? admin_url( 'admin.php?page=daw-user-department' )
            : admin_url( 'admin.php?page=recruitment-dashboard' );

        $is_reset_or_forgot = in_array( $requested_screen, [ 'forgot-password', 'reset-password' ], true )
            || ! empty( $_GET['token'] )
            || ! empty( $_GET['forgot'] );

        if ( ! $is_reset_or_forgot && is_user_logged_in() ) {
            $current_user = wp_get_current_user();
            $expected_account_type = 'user_department' === $target ? 'user_department' : 'hr';
            $account_type = (string) get_user_meta( $current_user->ID, 'daw_oracle_account_type', true );
            if ( user_can( $current_user, $capability ) && $expected_account_type === $account_type ) {
                wp_safe_redirect( $dashboard_url );
                exit;
            }
        }

        if ( 'forgot-password' === $requested_screen && 'hr' === $target && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            $this->handle_hr_password_reset_request();
            return;
        }

        if ( 'reset-password' === $requested_screen && 'hr' === $target && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            $this->handle_hr_password_reset();
            return;
        }

        if ( 'login' !== $requested_screen || 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'daw_admin_portal_login' ) ) {
            $this->redirect_to_portal_login( $target, 'invalid_request' );
        }

        $identifier = sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) );
        $password = (string) wp_unslash( $_POST['password'] ?? '' );
        $throttle_key = $this->get_login_throttle_key( $target, $identifier );
        if ( $this->is_login_throttled( $throttle_key ) ) {
            $this->redirect_to_portal_login( $target, 'login_throttled' );
        }

        $authentication = ( new Recruitment_Database() )->authenticate_portal_account( $target, $identifier, $password );
        if ( empty( $authentication['success'] ) ) {
            $this->record_failed_login( $throttle_key );
            $error = (string) ( $authentication['error'] ?? 'invalid_credentials' );
            $login_error = in_array( $error, [ 'inactive_account', 'service_unavailable' ], true ) ? $error : 'invalid_credentials';
            $this->redirect_to_portal_login( $target, $login_error );
        }
        $expected_account_type = 'user_department' === $target ? 'user_department' : 'hr';
        if ( $expected_account_type !== (string) ( $authentication['account']['type'] ?? '' ) ) {
            $this->redirect_to_portal_login( $target, 'no_access' );
        }
        delete_transient( $throttle_key );

        if ( ! $this->establish_portal_session( $authentication['account'] ) ) {
            $this->redirect_to_portal_login( $target, 'no_access' );
        }
        if ( ! current_user_can( $capability ) ) {
            wp_logout();
            $this->redirect_to_portal_login( $target, 'no_access' );
        }

        wp_safe_redirect( $dashboard_url );
        exit;
    }

    private function get_login_throttle_key( string $target, string $identifier ): string {
        $ip_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        return 'daw_login_throttle_' . hash( 'sha256', $target . '|' . strtolower( trim( $identifier ) ) . '|' . $ip_address );
    }

    private function is_login_throttled( string $key ): bool {
        $state = get_transient( $key );
        return is_array( $state ) && ! empty( $state['blocked_until'] ) && time() < (int) $state['blocked_until'];
    }

    private function record_failed_login( string $key ): void {
        $state = get_transient( $key );
        $attempts = is_array( $state ) ? (int) ( $state['attempts'] ?? 0 ) : 0;
        ++$attempts;
        $blocked_until = $attempts >= 5 ? time() + ( 15 * MINUTE_IN_SECONDS ) : 0;
        set_transient( $key, [ 'attempts' => $attempts, 'blocked_until' => $blocked_until ], 15 * MINUTE_IN_SECONDS );
    }

    private function handle_hr_password_reset_request(): void {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'daw_hr_password_reset_request' ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'login', [ 'target' => 'hr', 'forgot_notice' => 'invalid_request' ] ) );
            exit;
        }

        $diagnostic = 'invalid_email';
        $email = strtolower( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
        if ( is_email( $email ) ) {
            $ip_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
            $rate_key = 'daw_hr_reset_rate_' . hash( 'sha256', $ip_address );
            $attempts = (int) get_transient( $rate_key );

            if ( 5 <= $attempts ) {
                $diagnostic = 'rate_limited';
            } else {
                set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
                $database = new Recruitment_Database();
                $account = $database->get_active_hr_account_by_email( $email );
                if ( ! empty( $account['success'] ) ) {
                    $configuration_error = $this->get_email_configuration_error();
                    if ( '' !== $configuration_error ) {
                        $diagnostic = 'smtp_configuration';
                        error_log( 'HR password reset email was not sent: SMTP configuration is incomplete.' );
                    } else {
                        $token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
                        $token_hash = hash( 'sha256', $token );
                        $token_key = 'daw_hr_reset_' . $token_hash;
                        $account_token_key = 'daw_hr_reset_account_' . (string) $account['account']['id'];
                        $previous_token_hash = (string) get_transient( $account_token_key );
                        if ( '' !== $previous_token_hash ) {
                            delete_transient( 'daw_hr_reset_' . $previous_token_hash );
                        }
                        set_transient( $token_key, (string) $account['account']['id'], 30 * MINUTE_IN_SECONDS );
                        set_transient( $account_token_key, $token_hash, 30 * MINUTE_IN_SECONDS );
                        $reset_url = recruitment_get_public_url(
                            'reset-password',
                            [ 'target' => 'hr', 'token' => $token ]
                        );
                        $display_name = (string) ( $account['account']['display_name'] ?? 'Admin HR' );
                        $expiry_minutes = 30;
                        ob_start();
                        require recruitment_get_plugin_path( 'templates/emails/hr-password-reset.php' );
                        $html_message = (string) ob_get_clean();

                        delete_transient( 'daw_last_mail_error' );
                        $sent = wp_mail(
                            $account['account']['email'],
                            'Permintaan Reset Password Admin HR DAW',
                            $html_message,
                            [ 'Content-Type: text/html; charset=UTF-8' ]
                        );
                        if ( $sent ) {
                            $diagnostic = 'mailer_accepted';
                        } else {
                            delete_transient( $token_key );
                            delete_transient( $account_token_key );
                            $diagnostic = 'mail_failed';
                            error_log( 'HR password reset email could not be sent.' );
                        }
                    }
                } else {
                    $diagnostic = 'service_unavailable' === ( $account['error'] ?? '' )
                        ? 'account_lookup_failed'
                        : 'account_not_found';
                }
            }
        }

        set_transient(
            'daw_hr_reset_email_diagnostic',
            [ 'status' => $diagnostic, 'timestamp' => current_time( 'mysql' ) ],
            DAY_IN_SECONDS
        );
        wp_safe_redirect( recruitment_get_public_url( 'login', [ 'target' => 'hr', 'forgot_notice' => 'submitted' ] ) );
        exit;
    }

    private function handle_hr_password_reset(): void {
        $token = trim( sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) ) );
        $notice = 'invalid_token';
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        $password = (string) wp_unslash( $_POST['new_password'] ?? '' );
        $confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );

        if ( wp_verify_nonce( $nonce, 'daw_hr_password_reset' ) && 8 <= strlen( $password ) && $password === $confirmation && 43 === strlen( $token ) ) {
            $token_hash = hash( 'sha256', $token );
            $token_key = 'daw_hr_reset_' . $token_hash;
            $account_id = get_transient( $token_key );
            $account_token_hash = false !== $account_id
                ? (string) get_transient( 'daw_hr_reset_account_' . (string) $account_id )
                : '';
            if ( false !== $account_id && '' !== $account_token_hash && hash_equals( $account_token_hash, $token_hash ) ) {
                $result = ( new Recruitment_Database() )->reset_hr_password( (string) $account_id, $password );
                if ( ! empty( $result['success'] ) ) {
                    delete_transient( $token_key );
                    delete_transient( 'daw_hr_reset_account_' . (string) $account_id );
                    $this->revoke_oracle_account_sessions( 'hr', (string) $account_id );
                    $wp_users = get_users( [
                        'meta_key'   => 'daw_oracle_account_id',
                        'meta_value' => (string) $account_id,
                        'number'     => 1,
                    ] );
                    if ( ! empty( $wp_users ) ) {
                        wp_set_password( $password, $wp_users[0]->ID );
                    }
                    $notice = 'password_updated';
                } elseif ( 'service_unavailable' === ( $result['error'] ?? '' ) ) {
                    $notice = 'service_unavailable';
                }
            }
        } elseif ( ! wp_verify_nonce( $nonce, 'daw_hr_password_reset' ) ) {
            $notice = 'invalid_request';
        } elseif ( 8 > strlen( $password ) || $password !== $confirmation ) {
            $notice = 'invalid_password';
        }

        if ( 'password_updated' === $notice ) {
            wp_safe_redirect( recruitment_get_public_url( 'login', [ 'target' => 'hr', 'reset_notice' => 'password_updated' ] ) );
        } else {
            wp_safe_redirect( recruitment_get_public_url( 'reset-password', [ 'target' => 'hr', 'token' => $token, 'reset_notice' => $notice ] ) );
        }
        exit;
    }

    public function redirect_portal_logout( string $redirect_to, string $requested_redirect_to, $user ): string {
        if ( ! $user instanceof WP_User ) {
            return $redirect_to;
        }

        $account_type = (string) get_user_meta( $user->ID, 'daw_oracle_account_type', true );
        if ( 'user_department' === $account_type ) {
            return recruitment_get_department_login_url();
        }
        if ( 'hr' === $account_type ) {
            return recruitment_get_public_url( 'login', [ 'target' => 'hr' ] );
        }

        return $redirect_to;
    }

    private function revoke_oracle_account_sessions( string $account_type, string $account_id ): void {
        $bridge_user_ids = get_users(
            [
                'fields' => 'ID',
                'meta_query' => [
                    [
                        'key' => 'daw_oracle_account_id',
                        'value' => $account_id,
                    ],
                    [
                        'key' => 'daw_oracle_account_type',
                        'value' => $account_type,
                    ],
                ],
            ]
        );

        foreach ( $bridge_user_ids as $bridge_user_id ) {
            WP_Session_Tokens::get_instance( absint( $bridge_user_id ) )->destroy_all();
        }
    }

    private function redirect_to_portal_login( string $target, string $error ): void {
        $login_url = 'user_department' === $target
            ? recruitment_get_department_login_url( [ 'login_error' => $error ] )
            : recruitment_get_public_url( 'login', [ 'target' => 'hr', 'login_error' => $error ] );

        wp_safe_redirect( $login_url );
        exit;
    }

    /**
     * Establish a restricted WordPress session for a verified Oracle employee.
     *
     * @param array{type: string, id: string, email: string, username: string, display_name: string, department_id: string, department: string} $account
     */
    private function establish_portal_session( array $account ): bool {
        $is_hr = 'hr' === $account['type'];
        $role = $is_hr ? 'daw_hr' : 'daw_user_department';
        $prefix = $is_hr ? 'hr' : 'department';
        $user_login = 'daw-oracle-' . $prefix . '-' . sanitize_key( $account['id'] );
        $bridge_email = $prefix . '-' . sanitize_key( $account['id'] ) . '@oracle-bridge.invalid';
        $user = get_user_by( 'login', $user_login );

        if ( $user ) {
            $mapped_type = (string) get_user_meta( $user->ID, 'daw_oracle_account_type', true );
            $mapped_id = (string) get_user_meta( $user->ID, 'daw_oracle_account_id', true );
            if ( $mapped_type !== $account['type'] || $mapped_id !== $account['id'] ) {
                error_log( 'Oracle portal account conflicts with an existing WordPress login.' );
                return false;
            }
            $user->set_role( $role );
        } else {
            $user_id = wp_insert_user(
                [
                    'user_login'   => $user_login,
                    'user_email'   => $bridge_email,
                    'user_pass'    => wp_generate_password( 64, true, true ),
                    'display_name' => $account['display_name'],
                    'role'         => $role,
                ]
            );
            if ( is_wp_error( $user_id ) ) {
                error_log( 'Oracle portal session account creation failed: ' . $user_id->get_error_message() );
                return false;
            }
            $user = get_user_by( 'id', $user_id );
        }

        if ( ! ( $user instanceof WP_User ) ) {
            error_log( 'Oracle portal session account could not be loaded.' );
            return false;
        }

        update_user_meta( $user->ID, 'daw_oracle_account_type', $account['type'] );
        update_user_meta( $user->ID, 'daw_oracle_account_id', $account['id'] );
        update_user_meta( $user->ID, 'daw_oracle_role', 'hr' === $account['type'] ? 'ADMIN_HR' : 'KEPALA_DEPARTEMEN' );
        update_user_meta( $user->ID, 'daw_oracle_status', 'ACTIVE' );
        update_user_meta( $user->ID, 'daw_oracle_email', $account['email'] );
        update_user_meta( $user->ID, 'daw_oracle_username', $account['username'] );
        if ( 'user_department' === $account['type'] ) {
            update_user_meta( $user->ID, 'daw_department_user', '1' );
            update_user_meta( $user->ID, 'daw_department', $account['department'] );
            update_user_meta( $user->ID, 'daw_department_id', $account['department_id'] );
        }

        wp_set_current_user( $user->ID );
        wp_set_auth_cookie( $user->ID, true, is_ssl() );
        do_action( 'wp_login', $user->user_login, $user );

        return true;
    }

    public function filter_admin_login_url( string $login_url, string $redirect = '', bool $force_reauth = false ): string {
        $redirect_query = (string) parse_url( $redirect, PHP_URL_QUERY );
        parse_str( $redirect_query, $query_args );
        $page = sanitize_key( $query_args['page'] ?? '' );
        $hr_pages = [ 'recruitment-dashboard', 'recruitment-vacancies', 'recruitment-applicants', 'recruitment-applications', 'recruitment-hr-interview', 'recruitment-final-decision', 'recruitment-user-interview', 'recruitment-interview-schedule', 'recruitment-interview-schedule-user', 'recruitment-user-management', 'recruitment-hr-profile', 'recruitment-psychotest-settings', 'recruitment-question-bank', 'recruitment-settings' ];

        if ( 'daw-user-department' === $page ) {
            return recruitment_get_department_login_url();
        }

        if ( in_array( $page, $hr_pages, true ) ) {
            return recruitment_get_public_url( 'portal', [ 'recruitment_page' => 'login', 'target' => 'hr' ] );
        }

        return $login_url;
    }

    public function remove_theme_chrome( string $block_content, array $block ): string {
        if ( is_admin() || ! is_page() ) {
            return $block_content;
        }

        if ( ! has_shortcode( get_post_field( 'post_content', get_queried_object_id() ), 'recruitment_careers' ) ) {
            return $block_content;
        }

        if (
            'core/paragraph' === ( $block['blockName'] ?? '' ) &&
            '' === trim( wp_strip_all_tags( $block_content ) )
        ) {
            return '';
        }

        if (
            'core/post-title' === ( $block['blockName'] ?? '' ) ||
            (
                'core/template-part' === ( $block['blockName'] ?? '' ) &&
                in_array( $block['attrs']['slug'] ?? '', [ 'header', 'footer' ], true )
            )
        ) {
            return '';
        }

        return $block_content;
    }

    public function render_front_page( string $content ): string {
        if ( is_admin() || ! is_front_page() || ! is_main_query() || ! in_the_loop() ) {
            return $content;
        }

        return do_shortcode( '[recruitment_careers]' );
    }

    public function register_content(): void {
        register_post_type(
            'daw_vacancy',
            [
                'labels'       => [ 'name' => 'Lowongan', 'singular_name' => 'Lowongan' ],
                'public'       => true,
                'show_in_rest' => true,
                'capabilities' => [ 'create_posts' => 'do_not_allow' ],
                'supports'     => [ 'title', 'editor', 'excerpt' ],
                'menu_icon'    => 'dashicons-businessperson',
                'show_in_menu' => 'recruitment-dashboard',
                'rewrite'      => [ 'slug' => 'lowongan' ],
            ]
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    public function prevent_unapproved_vacancy_publication( array $data, array $postarr ): array {
        if ( 'daw_vacancy' !== ( $data['post_type'] ?? '' ) || 'publish' !== ( $data['post_status'] ?? '' ) ) {
            return $data;
        }

        $post_id = absint( $postarr['ID'] ?? 0 );
        $deadline = $post_id ? (string) get_post_meta( $post_id, '_daw_deadline', true ) : '';
        if (
            ! $post_id
            || ! recruitment_has_approved_vacancy_request( $post_id )
            || ! recruitment_is_valid_vacancy_deadline( $deadline )
        ) {
            $data['post_status'] = 'draft';
            $this->blocked_vacancy_publication = true;
        }

        return $data;
    }

    public function enforce_vacancy_publication_source( int $post_id, WP_Post $post ): void {
        $has_approved_request = recruitment_has_approved_vacancy_request( $post_id );
        $has_valid_deadline = recruitment_is_valid_vacancy_deadline( (string) get_post_meta( $post_id, '_daw_deadline', true ) );
        if ( 'publish' === $post->post_status && ( ! $has_approved_request || ! $has_valid_deadline ) ) {
            $this->blocked_vacancy_publication = true;
            $updated = wp_update_post( [ 'ID' => $post_id, 'post_status' => 'draft' ], true );
            if ( is_wp_error( $updated ) || ! $updated ) {
                $error = is_wp_error( $updated ) ? $updated->get_error_message() : 'WordPress did not demote the invalid vacancy.';
                error_log( 'Recruitment vacancy publication was blocked but the post could not be set to draft: ' . $error );
                return;
            }
        }

        if (
            'draft' === get_post_status( $post_id )
            && 'published' === (string) get_post_meta( $post_id, '_daw_vacancy_status', true )
            && ( ! $has_approved_request || ! $has_valid_deadline )
        ) {
            update_post_meta( $post_id, '_daw_vacancy_status', 'draft' );
        }
    }

    public function add_vacancy_publication_notice( string $location, int $post_id ): string {
        if ( ! $this->blocked_vacancy_publication || 'daw_vacancy' !== get_post_type( $post_id ) ) {
            return $location;
        }

        $this->blocked_vacancy_publication = false;
        return add_query_arg( 'daw_vacancy_request_required', '1', $location );
    }

    public function render_vacancy_publication_notice(): void {
        $notice = isset( $_GET['daw_vacancy_request_required'] ) && is_scalar( $_GET['daw_vacancy_request_required'] )
            ? (string) wp_unslash( $_GET['daw_vacancy_request_required'] )
            : '';
        if ( '1' !== $notice ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'daw_vacancy' !== $screen->post_type ) {
            return;
        }

        echo '<div class="notice notice-error"><p>' . esc_html__( 'Lowongan tidak dipublikasikan. Pastikan lowongan tertaut ke FPTK yang disetujui dan memiliki deadline lamaran yang valid (hari ini atau sesudahnya).', 'recruitment-plugin' ) . '</p></div>';
    }

    public function hide_unapproved_vacancy_page(): void {
        if ( ! is_singular( 'daw_vacancy' ) ) {
            return;
        }

        $post_id = absint( get_queried_object_id() );
        if (
            $post_id
            && (
                ( recruitment_has_approved_vacancy_request( $post_id ) && recruitment_is_valid_vacancy_deadline( (string) get_post_meta( $post_id, '_daw_deadline', true ) ) )
                || ( is_preview() && current_user_can( 'edit_post', $post_id ) )
            )
        ) {
            return;
        }

        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        nocache_headers();
    }

    public function register_portal_pages(): void {
        $this->ensure_portal_page( 'recruitment_public_page_id', 'public-site', 'Public Site' );
        $this->ensure_portal_page( 'recruitment_admin_page_id', 'admin-site', 'Admin Site' );
		$this->ensure_portal_page( 'recruitment_department_login_page_id', 'user-department', 'User Department' );
    }

    private function ensure_portal_page( string $option_name, string $slug, string $title ): void {
        $page_id = absint( get_option( $option_name, 0 ) );
        $page = $page_id ? get_post( $page_id ) : null;

        if ( $page && 'page' === $page->post_type ) {
            return;
        }

        $page = get_page_by_path( $slug, OBJECT, 'page' );
        if ( $page ) {
            update_option( $option_name, absint( $page->ID ) );
            return;
        }

        $page_id = wp_insert_post(
            [
                'post_type' => 'page',
                'post_status' => 'publish',
                'post_title' => $title,
                'post_name' => $slug,
                'post_content' => '[recruitment_careers]',
            ],
            true
        );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_option( $option_name, absint( $page_id ) );
        }
    }

    public function enqueue_public_assets(): void {
        $public_css = recruitment_get_plugin_path( 'assets/css/public.css' );
        $public_js  = recruitment_get_plugin_path( 'assets/js/public.js' );
        wp_enqueue_style( 'recruitment-public', recruitment_get_plugin_url( 'assets/css/public.css' ), [], file_exists( $public_css ) ? filemtime( $public_css ) : RECRUITMENT_PLUGIN_VERSION );
        wp_enqueue_script( 'recruitment-public', recruitment_get_plugin_url( 'assets/js/public.js' ), [], file_exists( $public_js ) ? filemtime( $public_js ) : RECRUITMENT_PLUGIN_VERSION, true );

        $department_login_page_id = absint( get_option( 'recruitment_department_login_page_id', 0 ) );
        $is_department_login_page = $department_login_page_id && is_page( $department_login_page_id );
        if ( in_array( sanitize_key( $_GET['recruitment_page'] ?? '' ), [ 'login', 'portal', 'reset-password', 'forgot-password' ], true ) || $is_department_login_page ) {
            $admin_css = recruitment_get_plugin_path( 'assets/css/admin.css' );
            wp_enqueue_style( 'recruitment-admin-login', recruitment_get_plugin_url( 'assets/css/admin.css' ), [ 'recruitment-public' ], file_exists( $admin_css ) ? filemtime( $admin_css ) : RECRUITMENT_PLUGIN_VERSION );
            wp_enqueue_style( 'dashicons' );
        }
    }

    public function render_careers_shortcode(): string {
        $page_id = get_queried_object_id();
        $public_page_id = absint( get_option( 'recruitment_public_page_id', 0 ) );
        $admin_page_id = absint( get_option( 'recruitment_admin_page_id', 0 ) );
		$department_login_page_id = absint( get_option( 'recruitment_department_login_page_id', 0 ) );
        if ( $page_id && ! $public_page_id && $page_id !== $admin_page_id ) {
            update_option( 'recruitment_public_page_id', absint( $page_id ) );
        }

        $requested_screen = sanitize_key( $_GET['recruitment_page'] ?? 'careers' );
        if ( $page_id && $page_id === $admin_page_id && ! isset( $_GET['recruitment_page'] ) ) {
            $requested_screen = 'portal';
        }
		if ( $page_id && $page_id === $department_login_page_id && ! isset( $_GET['recruitment_page'] ) ) {
			$requested_screen = 'login';
		}
        $screen = [
            'application' => 'application-form',
            'tracking' => 'application-process',
        ][ $requested_screen ] ?? $requested_screen;
        if ( in_array( $screen, [ 'applicant-login', 'applicant-register', 'applicant-reset-password', 'account-confirmation', 'account-profile', 'applicant-file', 'application-confirmation', 'application-process', 'tracking-detail', 'interview-booking', 'login', 'forgot-password', 'reset-password' ], true ) && function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        $page_data = [];
        if ( in_array( $screen, [ 'login', 'forgot-password', 'reset-password' ], true ) ) {
            $error_messages = [
                'invalid_request' => 'Sesi login tidak valid. Silakan coba kembali.',
                'invalid_credentials' => 'Email/username atau password tidak sesuai.',
                'login_throttled' => 'Terlalu banyak percobaan login. Silakan coba kembali beberapa menit lagi.',
                'no_access' => 'Akun ini belum memiliki akses ke portal yang dipilih.',
                'inactive_account' => 'Akun Anda benar, tetapi akun telah dinonaktifkan atau dihapus. Silakan hubungi HR untuk mengaktifkannya kembali.',
                'service_unavailable' => 'Database akun belum tersedia. Silakan coba kembali nanti.',
            ];
            $error_key = sanitize_key( wp_unslash( $_GET['login_error'] ?? '' ) );
            $page_data['error'] = $error_messages[ $error_key ] ?? '';
            $default_target = $page_id && $page_id === $department_login_page_id ? 'user_department' : 'hr';
            $page_data['target'] = 'user_department' === sanitize_key( wp_unslash( $_GET['target'] ?? $default_target ) ) ? 'user_department' : 'hr';
            $page_data['forgot_notice'] = sanitize_key( wp_unslash( $_GET['forgot_notice'] ?? '' ) );
            $page_data['reset_notice'] = sanitize_key( wp_unslash( $_GET['reset_notice'] ?? '' ) );
        }
        if ( 'application-form' === $screen && function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }

        ob_start();
        ( new Recruitment_Router() )->render( $screen, $page_data );
        return ob_get_clean();
    }

    /**
     * Get email configuration with database and environment overrides.
     *
     * @return array{is_enabled: bool, smtp_host: string, smtp_port: int, smtp_encryption: string, smtp_auth: bool, smtp_user: string, smtp_pass: string, from_email: string, from_name: string}
     */
    public function get_email_settings(): array {
        $options = (array) get_option( 'recruitment_email_settings', [] );

        $is_enabled = ! empty( $options['is_enabled'] )
            || ( defined( 'DAW_SMTP_HOST' ) && '' !== DAW_SMTP_HOST );

        $smtp_host = defined( 'DAW_SMTP_HOST' ) && '' !== DAW_SMTP_HOST
            ? DAW_SMTP_HOST
            : (string) ( $options['smtp_host'] ?? 'smtp.gmail.com' );

        $smtp_port = defined( 'DAW_SMTP_PORT' ) && 0 < (int) DAW_SMTP_PORT
            ? (int) DAW_SMTP_PORT
            : (int) ( $options['smtp_port'] ?? 587 );

        $smtp_encryption = defined( 'DAW_SMTP_ENCRYPTION' ) && '' !== DAW_SMTP_ENCRYPTION
            ? DAW_SMTP_ENCRYPTION
            : (string) ( $options['smtp_encryption'] ?? 'tls' );

        $smtp_auth = ! isset( $options['smtp_auth'] ) || ! empty( $options['smtp_auth'] );

        $smtp_user = defined( 'DAW_SMTP_USER' ) && '' !== DAW_SMTP_USER
            ? DAW_SMTP_USER
            : (string) ( $options['smtp_user'] ?? '' );

        $smtp_pass = defined( 'DAW_SMTP_PASS' ) && '' !== DAW_SMTP_PASS
            ? DAW_SMTP_PASS
            : (string) ( $options['smtp_pass'] ?? '' );

        $from_email = defined( 'DAW_SMTP_FROM_EMAIL' ) && '' !== DAW_SMTP_FROM_EMAIL
            ? DAW_SMTP_FROM_EMAIL
            : (string) ( $options['from_email'] ?? get_option( 'admin_email' ) );

        $from_name = defined( 'DAW_SMTP_FROM_NAME' ) && '' !== DAW_SMTP_FROM_NAME
            ? DAW_SMTP_FROM_NAME
            : (string) ( $options['from_name'] ?? 'Rekrutmen PT Daya Adicipta Wisesa' );

        return [
            'is_enabled'      => $is_enabled,
            'smtp_host'       => $smtp_host,
            'smtp_port'       => $smtp_port,
            'smtp_encryption' => $smtp_encryption,
            'smtp_auth'       => $smtp_auth,
            'smtp_user'       => $smtp_user,
            'smtp_pass'       => $smtp_pass,
            'from_email'      => $from_email,
            'from_name'       => $from_name,
        ];
    }

    public function get_email_configuration_error(): string {
        $settings = $this->get_email_settings();
        if ( empty( $settings['is_enabled'] ) ) {
            return '';
        }
        if ( '' === trim( $settings['smtp_host'] ) || 0 >= (int) $settings['smtp_port'] ) {
            return 'Host SMTP atau port belum dikonfigurasi.';
        }
        if (
            ! empty( $settings['smtp_auth'] )
            && ( '' === trim( $settings['smtp_user'] ) || '' === $settings['smtp_pass'] )
        ) {
            return 'Username atau password SMTP belum dikonfigurasi.';
        }
        if ( ! is_email( $settings['from_email'] ) ) {
            return 'Alamat email pengirim belum valid.';
        }

        return '';
    }

    /**
     * Hook into phpmailer_init to route emails via configured SMTP Relay.
     *
     * @param object $phpmailer PHPMailer instance.
     */
    public function configure_smtp( $phpmailer ): void {
        $settings = $this->get_email_settings();

        if ( empty( $settings['is_enabled'] ) || '' === $settings['smtp_host'] ) {
            return;
        }

        try {
            $phpmailer->isSMTP();
            $phpmailer->Host = $settings['smtp_host'];
            $phpmailer->Port = (int) $settings['smtp_port'];
            $phpmailer->SMTPAuth = ! empty( $settings['smtp_auth'] );
            if ( $phpmailer->SMTPAuth ) {
                $phpmailer->Username = $settings['smtp_user'];
                $phpmailer->Password = $settings['smtp_pass'];
            }

            if ( 'tls' === $settings['smtp_encryption'] ) {
                $phpmailer->SMTPSecure = 'tls';
            } elseif ( 'ssl' === $settings['smtp_encryption'] ) {
                $phpmailer->SMTPSecure = 'ssl';
            } else {
                $phpmailer->SMTPSecure = '';
                $phpmailer->SMTPAutoTLS = false;
            }

            $phpmailer->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];

            if ( ! empty( $settings['from_email'] ) ) {
                $phpmailer->setFrom( $settings['from_email'], $settings['from_name'] );
            }

            $phpmailer->Timeout = 15;
        } catch ( Throwable $exception ) {
            error_log( 'PHPMailer SMTP Configuration failed: ' . $exception->getMessage() );
        }
    }

    public function filter_mail_from( string $from_email ): string {
        $settings = $this->get_email_settings();
        if ( ! empty( $settings['is_enabled'] ) && ! empty( $settings['from_email'] ) && is_email( $settings['from_email'] ) ) {
            return $settings['from_email'];
        }
        return $from_email;
    }

    public function filter_mail_from_name( string $from_name ): string {
        $settings = $this->get_email_settings();
        if ( ! empty( $settings['is_enabled'] ) && ! empty( $settings['from_name'] ) ) {
            return $settings['from_name'];
        }
        return $from_name;
    }

    public function log_mail_failed( $wp_error ): void {
        if ( is_wp_error( $wp_error ) ) {
            $message = $wp_error->get_error_message();
            error_log( 'Recruitment email dispatch failed: ' . $message );
            set_transient( 'daw_last_mail_error', $message, 15 * MINUTE_IN_SECONDS );
        }
    }

    private function handle_applicant_password_reset_request(): void {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'daw_applicant_password_reset_request' ) ) {
            wp_safe_redirect( recruitment_get_public_url( 'applicant-login', [ 'forgot_notice' => 'invalid_request' ] ) );
            exit;
        }

        $email = strtolower( sanitize_email( wp_unslash( $_POST['reset_email'] ?? '' ) ) );
        if ( is_email( $email ) ) {
            $ip_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
            $rate_key = 'daw_applicant_reset_rate_' . hash( 'sha256', $ip_address );
            $attempts = (int) get_transient( $rate_key );

            if ( $attempts < 5 ) {
                set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
                $database = new Recruitment_Database();
                $account_res = $database->get_active_applicant_by_email( $email );

                if ( ! empty( $account_res['success'] ) && ! empty( $account_res['account'] ) ) {
                    $account = $account_res['account'];
                    $token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
                    $token_hash = hash( 'sha256', $token );
                    $token_key = 'daw_applicant_reset_' . $token_hash;
                    $account_token_key = 'daw_applicant_reset_account_' . (string) $account['id'];

                    $previous_token_hash = (string) get_transient( $account_token_key );
                    if ( '' !== $previous_token_hash ) {
                        delete_transient( 'daw_applicant_reset_' . $previous_token_hash );
                    }

                    set_transient( $token_key, (string) $account['id'], 30 * MINUTE_IN_SECONDS );
                    set_transient( $account_token_key, $token_hash, 30 * MINUTE_IN_SECONDS );

                    $reset_url = recruitment_get_public_url(
                        'applicant-reset-password',
                        [ 'token' => $token ]
                    );

                    $applicant_name = (string) ( $account['full_name'] ?? 'Pelamar' );
                    $expiry_minutes = 30;
                    ob_start();
                    require recruitment_get_plugin_path( 'templates/emails/applicant-password-reset.php' );
                    $html_message = (string) ob_get_clean();

                    $sent = wp_mail(
                        $account['email'],
                        'Permintaan Reset Kata Sandi Akun Pelamar DAW',
                        $html_message,
                        [ 'Content-Type: text/html; charset=UTF-8' ]
                    );

                    if ( ! $sent ) {
                        delete_transient( $token_key );
                        delete_transient( $account_token_key );
                        error_log( 'Applicant password reset email could not be sent.' );
                    }
                }
            } else {
                wp_safe_redirect( recruitment_get_public_url( 'applicant-login', [ 'forgot_notice' => 'throttled' ] ) );
                exit;
            }
        }

        wp_safe_redirect( recruitment_get_public_url( 'applicant-login', [ 'forgot_notice' => 'submitted' ] ) );
        exit;
    }

    private function handle_applicant_password_reset(): void {
        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        $notice = 'invalid_token';
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        $password = (string) wp_unslash( $_POST['new_password'] ?? '' );
        $confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );

        if ( wp_verify_nonce( $nonce, 'daw_applicant_password_reset' ) && 8 <= strlen( $password ) && $password === $confirmation && 43 === strlen( $token ) ) {
            $token_hash = hash( 'sha256', $token );
            $token_key = 'daw_applicant_reset_' . $token_hash;
            $account_id = get_transient( $token_key );
            $account_token_hash = false !== $account_id
                ? (string) get_transient( 'daw_applicant_reset_account_' . (string) $account_id )
                : '';

            if ( false !== $account_id && '' !== $account_token_hash && hash_equals( $account_token_hash, $token_hash ) ) {
                $result = ( new Recruitment_Database() )->reset_applicant_password( (string) $account_id, $password );
                if ( ! empty( $result['success'] ) ) {
                    delete_transient( $token_key );
                    delete_transient( 'daw_applicant_reset_account_' . (string) $account_id );
                    if ( function_exists( 'recruitment_end_applicant_session' ) ) {
                        recruitment_end_applicant_session();
                    }
                    wp_safe_redirect( recruitment_get_public_url( 'applicant-login', [ 'reset_notice' => 'password_updated' ] ) );
                    exit;
                } elseif ( 'service_unavailable' === ( $result['error'] ?? '' ) ) {
                    $notice = 'service_unavailable';
                }
            }
        } elseif ( ! wp_verify_nonce( $nonce, 'daw_applicant_password_reset' ) ) {
            $notice = 'invalid_request';
        } elseif ( 8 > strlen( $password ) || $password !== $confirmation ) {
            $notice = 'invalid_password';
        }

        wp_safe_redirect( recruitment_get_public_url( 'applicant-reset-password', [ 'token' => $token, 'reset_notice' => $notice ] ) );
        exit;
    }

    /**
     * Schedule attendance reminder events (H-3 and H-1) for a confirmed attendance.
     *
     * @param int    $application_id
     * @param string $confirmed_datetime_str
     */
    public function schedule_attendance_reminders( int $application_id, string $confirmed_datetime_str ): void {
        if ( $application_id <= 0 || '' === $confirmed_datetime_str ) {
            return;
        }

        $timestamp = strtotime( $confirmed_datetime_str );
        if ( false === $timestamp || $timestamp <= time() ) {
            return;
        }

        $day_seconds = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;

        // Schedule H-3 (3 days before attendance)
        $h3_time = $timestamp - ( 3 * $day_seconds );
        if ( $h3_time > time() ) {
            wp_clear_scheduled_hook( 'daw_send_attendance_reminder_event', [ $application_id, 'h_3' ] );
            wp_schedule_single_event( $h3_time, 'daw_send_attendance_reminder_event', [ $application_id, 'h_3' ] );
        }

        // Schedule H-1 (1 day before attendance)
        $h1_time = $timestamp - ( 1 * $day_seconds );
        if ( $h1_time > time() ) {
            wp_clear_scheduled_hook( 'daw_send_attendance_reminder_event', [ $application_id, 'h_1' ] );
            wp_schedule_single_event( $h1_time, 'daw_send_attendance_reminder_event', [ $application_id, 'h_1' ] );
        }
    }

    /**
     * Send immediate attendance confirmation & reminder email to the applicant upon confirming or updating their schedule.
     *
     * @param int    $application_id
     * @param string $confirmed_datetime_str Format Y-m-d\TH:i or Y-m-d H:i:s
     * @return bool
     */
    public function send_attendance_confirmation_email( int $application_id, string $confirmed_datetime_str = '' ): bool {
        if ( $application_id <= 0 ) {
            return false;
        }

        $database = new Recruitment_Database();
        $details = $database->get_attendance_reminder_details( (string) $application_id );
        if ( ! $details || empty( $details['applicant_email'] ) ) {
            return false;
        }

        $raw_datetime = '' !== $confirmed_datetime_str ? $confirmed_datetime_str : (string) ( $details['confirmed_at'] ?? '' );
        $timestamp = strtotime( str_replace( 'T', ' ', $raw_datetime ) );
        $display_datetime = $timestamp ? wp_date( 'l, j F Y \p\u\k\u\l H:i', $timestamp ) . ' WIB' : $raw_datetime;

        $psychotest_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
        $mode = (string) ( $psychotest_settings['mode'] ?? 'online' );
        $instructions = (string) ( $psychotest_settings['instructions'] ?? '' );
        $contact_person = (string) ( $psychotest_settings['contact_person'] ?? 'Tim HR Rekrutmen DAW' );
        $location = (string) ( $details['location'] ?? 'Kantor DAW / Cabang Terkait' );

        $applicant_name = (string) $details['applicant_name'];
        $position = (string) $details['title'];
        $stage_label = 'Psikotes (Tes Psikologi)';
        $reminder_stage = 'KONFIRMASI';
        $confirmed_datetime_str = $display_datetime;
        $tracking_url = recruitment_get_public_url( 'application-process', [ 'application_id' => $application_id ] );

        ob_start();
        require recruitment_get_plugin_path( 'templates/emails/attendance-reminder.php' );
        $html_content = (string) ob_get_clean();

        $subject = sprintf( '[Konfirmasi Kehadiran] Jadwal %s - %s', $stage_label, $position );

        $email_settings = $this->get_email_settings();
        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        if ( ! empty( $email_settings['from_email'] ) && is_email( $email_settings['from_email'] ) ) {
            $from_name = ! empty( $email_settings['from_name'] ) ? $email_settings['from_name'] : 'Rekrutmen PT Daya Adicipta Wisesa';
            $headers[] = 'From: ' . $from_name . ' <' . $email_settings['from_email'] . '>';
            $headers[] = 'Reply-To: ' . $email_settings['from_email'];
        }

        return (bool) wp_mail(
            $details['applicant_email'],
            $subject,
            $html_content,
            $headers
        );
    }

    /**
     * Send attendance reminder email for H-3 or H-1.
     *
     * @param int    $application_id
     * @param string $stage 'h_3' or 'h_1'
     * @return bool
     */
    public function send_attendance_reminder( int $application_id, string $stage = 'h_1' ): bool {
        if ( $application_id <= 0 ) {
            return false;
        }

        $stage = strtolower( trim( $stage ) );
        $sent_option_key = 'daw_attendance_reminder_sent_' . $application_id . '_' . $stage;
        if ( get_option( $sent_option_key ) ) {
            return true;
        }

        $database = new Recruitment_Database();
        $details = $database->get_attendance_reminder_details( (string) $application_id );
        if ( ! $details || empty( $details['applicant_email'] ) ) {
            return false;
        }

        $confirmed_at_str = (string) ( $details['confirmed_at'] ?? '' );
        $confirmed_timestamp = strtotime( $confirmed_at_str );
        $display_datetime = $confirmed_timestamp ? wp_date( 'l, j F Y \p\u\k\u\l H:i', $confirmed_timestamp ) . ' WIB' : $confirmed_at_str;

        $psychotest_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
        $mode = (string) ( $psychotest_settings['mode'] ?? 'online' );
        $instructions = (string) ( $psychotest_settings['instructions'] ?? '' );
        $contact_person = (string) ( $psychotest_settings['contact_person'] ?? 'Tim HR Rekrutmen DAW' );
        $location = (string) ( $details['location'] ?? 'Kantor DAW / Cabang Terkait' );

        $applicant_name = (string) $details['applicant_name'];
        $position = (string) $details['title'];
        $stage_label = 'Psikotes';
        $reminder_stage = 'h_3' === $stage ? 'H-3' : 'H-1';
        $confirmed_datetime_str = $display_datetime;
        $tracking_url = recruitment_get_public_url( 'application-process', [ 'application_id' => $application_id ] );

        ob_start();
        require recruitment_get_plugin_path( 'templates/emails/attendance-reminder.php' );
        $html_content = (string) ob_get_clean();

        $subject = sprintf( '[Pengingat %s] Jadwal %s - %s', $reminder_stage, $stage_label, $position );

        $email_settings = $this->get_email_settings();
        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        if ( ! empty( $email_settings['from_email'] ) && is_email( $email_settings['from_email'] ) ) {
            $from_name = ! empty( $email_settings['from_name'] ) ? $email_settings['from_name'] : 'Rekrutmen PT Daya Adicipta Wisesa';
            $headers[] = 'From: ' . $from_name . ' <' . $email_settings['from_email'] . '>';
            $headers[] = 'Reply-To: ' . $email_settings['from_email'];
        }

        $sent = wp_mail(
            $details['applicant_email'],
            $subject,
            $html_content,
            $headers
        );

        if ( $sent ) {
            update_option( $sent_option_key, current_time( 'mysql' ), false );
        }

        return (bool) $sent;
    }

    /**
     * Daily / hourly WP-Cron job scanning confirmed attendances and sending H-3 or H-1 reminders if due.
     */
    public function run_daily_attendance_reminder_cron(): void {
        $database = new Recruitment_Database();
        $attendances = $database->get_confirmed_psychotest_attendances();
        if ( empty( $attendances ) ) {
            return;
        }

        $now = time();
        foreach ( $attendances as $row ) {
            $application_id = (int) ( $row['application_id'] ?? 0 );
            $confirmed_at = (string) ( $row['confirmed_at'] ?? '' );
            if ( $application_id <= 0 || '' === $confirmed_at ) {
                continue;
            }

            $confirmed_time = strtotime( $confirmed_at );
            if ( false === $confirmed_time || $confirmed_time <= $now ) {
                continue;
            }

            $day_seconds = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
            $diff_seconds = $confirmed_time - $now;
            $diff_days = $diff_seconds / $day_seconds;

            // H-3 window: between 2 and 3.5 days before test
            if ( $diff_days <= 3.5 && $diff_days >= 2.0 ) {
                $this->send_attendance_reminder( $application_id, 'h_3' );
            }

            // H-1 window: within 1.5 days (and still in future)
            if ( $diff_days <= 1.5 && $diff_seconds > 0 ) {
                $this->send_attendance_reminder( $application_id, 'h_1' );
            }
        }
    }

}
