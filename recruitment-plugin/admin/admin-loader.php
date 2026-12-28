<?php
/** Register and render the WordPress-native Recruitment admin screens. */
class Recruitment_Admin {

	public function init(): void {
		add_action( 'admin_menu', [ $this, 'register_admin_menu' ], 9 );
		add_action( 'admin_page_access_denied', [ $this, 'redirect_department_users_from_hr_interview' ], 0 );
		add_action( 'admin_init', [ $this, 'handle_user_interview_post' ], 1 );
		add_action( 'admin_init', [ $this, 'handle_final_decision_post' ], 1 );
		add_action( 'admin_init', [ $this, 'handle_user_interview_transfer_post' ], 1 );
		add_action( 'admin_post_daw_save_department_request', [ $this, 'handle_department_request_post' ] );
		add_action( 'admin_post_daw_review_department_request', [ $this, 'handle_department_request_review' ] );
		add_action( 'admin_post_daw_create_department_account', [ $this, 'handle_department_account_creation' ] );
		add_action( 'admin_post_daw_set_department_account_status', [ $this, 'handle_department_account_status' ] );
		add_action( 'admin_post_daw_update_department_account', [ $this, 'handle_department_account_update' ] );
		add_action( 'admin_post_daw_delete_department_account', [ $this, 'handle_department_account_delete' ] );
		add_action( 'admin_post_daw_delete_hr_account', [ $this, 'handle_hr_account_delete' ] );
		add_action( 'admin_post_daw_create_hr_account', [ $this, 'handle_hr_account_creation' ] );
		add_action( 'admin_post_daw_change_hr_password', [ $this, 'handle_hr_password_change' ] );
		add_action( 'admin_post_daw_change_department_password', [ $this, 'handle_department_password_change' ] );
		add_action( 'admin_post_daw_save_vacancy', [ $this, 'handle_vacancy_save' ] );
		add_action( 'admin_post_daw_set_vacancy_status', [ $this, 'handle_vacancy_status' ] );
		add_action( 'admin_post_daw_delete_vacancy', [ $this, 'handle_vacancy_delete' ] );
		add_action( 'admin_post_daw_update_application_status', [ $this, 'handle_application_status' ] );
		add_action( 'admin_post_daw_assign_user_department', [ $this, 'handle_user_department_assignment' ] );
		add_action( 'admin_post_daw_save_hr_interview', [ $this, 'handle_hr_interview_save' ] );
		add_action( 'wp_ajax_daw_autosave_hr_interview_draft', [ $this, 'handle_hr_interview_draft_autosave' ] );
		add_action( 'wp_ajax_daw_save_interview_schedule', [ $this, 'handle_interview_schedule_save_ajax' ] );
		add_action( 'wp_ajax_daw_delete_interview_schedule', [ $this, 'handle_interview_schedule_delete_ajax' ] );
		add_action( 'admin_post_daw_send_application_status_email', [ $this, 'handle_application_status_email' ] );
		add_action( 'admin_post_daw_send_final_decision_email', [ $this, 'handle_final_decision_email' ] );
		add_action( 'admin_post_daw_update_psychotest_attendance_time', [ $this, 'handle_psychotest_attendance_time_update' ] );
		add_action( 'admin_post_daw_save_offline_psychotest', [ $this, 'handle_save_offline_psychotest' ] );
		add_action( 'admin_post_daw_update_applicant_email', [ $this, 'handle_applicant_email_update' ] );
		add_action( 'admin_post_daw_save_email_settings', [ $this, 'handle_save_email_settings' ] );
		add_action( 'admin_post_daw_save_email_template', [ $this, 'handle_save_email_template' ] );
		add_action( 'admin_post_daw_delete_email_template', [ $this, 'handle_delete_email_template' ] );
		add_action( 'admin_post_daw_send_test_email', [ $this, 'handle_send_test_email' ] );
		add_action( 'admin_post_daw_send_composed_email', [ $this, 'handle_send_composed_email' ] );
		add_action( 'admin_post_daw_download_applicant_profile', [ $this, 'handle_applicant_profile_download' ] );
		add_action( 'admin_post_daw_download_offline_psychotest_analysis', [ $this, 'handle_download_offline_psychotest_analysis' ] );
		add_action( 'admin_post_daw_download_assessment_report', [ $this, 'handle_download_assessment_report' ] );
		add_action( 'admin_post_daw_download_department_profile', [ $this, 'handle_department_profile_download' ] );
		add_action( 'admin_post_daw_download_department_document', [ $this, 'handle_department_document_download' ] );
		add_action( 'admin_post_daw_download_hr_interview_evidence', [ $this, 'handle_hr_interview_evidence_download' ] );
		add_action( 'admin_post_daw_download_user_interview_evidence', [ $this, 'handle_user_interview_evidence_download' ] );
		add_action( 'admin_post_daw_save_interview_schedule', [ $this, 'handle_interview_schedule_save' ] );
		add_action( 'admin_post_daw_delete_interview_slot', [ $this, 'handle_interview_slot_delete' ] );
		add_action( 'admin_menu', [ $this, 'remove_vacancy_post_type_submenu' ], 99 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_action( 'in_admin_header', [ $this, 'render_admin_sidebar' ] );
		add_action( 'admin_notices', [ $this, 'render_vacancy_overview' ] );
		add_action( 'admin_footer', [ $this, 'render_screen_explorer' ] );
		add_filter( 'admin_body_class', [ $this, 'add_admin_body_class' ] );
	}

	public function redirect_department_users_from_hr_interview(): void {
		if (
			! is_admin()
			|| ! is_user_logged_in()
			|| ! current_user_can( 'manage_user_department' )
			|| current_user_can( 'manage_recruitment' )
		) {
			return;
		}

		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] )
			? sanitize_key( wp_unslash( (string) $_GET['page'] ) )
			: '';
		if ( 'recruitment-hr-interview' !== $page ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=daw-user-department&view=dashboard' ) );
		exit;
	}

	public function handle_interview_schedule_save(): void {
		$context = $this->get_interview_schedule_context();
		check_admin_referer( 'daw_save_interview_schedule' );
		$database = new Recruitment_Database();
		$slot_id = isset( $_POST['slot_id'] ) && is_scalar( $_POST['slot_id'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['slot_id'] ) )
			: '';
		if ( '' !== $slot_id ) {
			$slot = [];
			foreach ( [ 'date', 'start', 'end', 'mode', 'capacity', 'platform', 'meeting_url', 'location', 'interviewer' ] as $key ) {
				$slot[ $key ] = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] )
					? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) )
					: '';
			}
			$result = $database->update_interview_slot( $slot_id, $context['type'], $context['department_id'], $slot );
			$success_message = 'Jadwal berhasil diperbarui.';
		} else {
			$dates_json = isset( $_POST['dates_json'] ) && is_string( $_POST['dates_json'] )
				? wp_unslash( $_POST['dates_json'] )
				: '';
			$slots_json = isset( $_POST['slots_json'] ) && is_string( $_POST['slots_json'] )
				? wp_unslash( $_POST['slots_json'] )
				: '';
			$dates = json_decode( $dates_json, true );
			$slots = json_decode( $slots_json, true );
			if ( ! is_array( $dates ) || ! is_array( $slots ) ) {
				$result = [ 'success' => false, 'error' => 'Tanggal atau data slot tidak valid.' ];
			} else {
				$dates = array_values( array_filter( $dates, 'is_string' ) );
				$slots = array_values( array_filter( $slots, 'is_array' ) );
				$result = $database->create_interview_slots( $context['type'], $context['department_id'], $dates, $slots, wp_timezone_string() );
			}
			$success_message = 'Jadwal berhasil disimpan.';
		}

		$this->store_interview_schedule_notice(
			(bool) ( $result['success'] ?? false ),
			(bool) ( $result['success'] ?? false ) ? $success_message : (string) ( $result['error'] ?? 'Jadwal gagal disimpan.' )
		);
		$this->redirect_to_interview_schedule( $context['return_url'], $this->get_interview_schedule_month() );
	}

	public function handle_interview_slot_delete(): void {
		$context = $this->get_interview_schedule_context();
		$slot_id = isset( $_POST['slot_id'] ) && is_scalar( $_POST['slot_id'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['slot_id'] ) )
			: '';
		check_admin_referer( 'daw_delete_interview_slot_' . $slot_id );
		$result = ( new Recruitment_Database() )->delete_interview_slot( $slot_id, $context['type'], $context['department_id'] );
		$this->store_interview_schedule_notice(
			(bool) ( $result['success'] ?? false ),
			(bool) ( $result['success'] ?? false ) ? 'Jadwal berhasil dihapus.' : (string) ( $result['error'] ?? 'Jadwal gagal dihapus.' )
		);
		$this->redirect_to_interview_schedule( $context['return_url'], $this->get_interview_schedule_month() );
	}

	/**
	 * @return array{type: string, department_id: int|null, return_url: string}
	 */
	private function get_interview_schedule_context(): array {
		$type = isset( $_POST['schedule_type'] ) && is_scalar( $_POST['schedule_type'] )
			? strtoupper( sanitize_key( wp_unslash( (string) $_POST['schedule_type'] ) ) )
			: '';
		if ( 'INTERVIEW_HR' === $type && current_user_can( 'manage_recruitment' ) ) {
			return [
				'type' => 'INTERVIEW_HR',
				'department_id' => null,
				'return_url' => add_query_arg( 'page', 'recruitment-interview-schedule', admin_url( 'admin.php' ) ),
			];
		}
		if ( 'INTERVIEW_USER' === $type && current_user_can( 'manage_user_department' ) ) {
			$department_id = absint( get_user_meta( get_current_user_id(), 'daw_department_id', true ) );
			if ( 0 >= $department_id ) {
				wp_die( esc_html__( 'Akun User Department belum terhubung ke ID departemen Oracle.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
			}
			return [
				'type' => 'INTERVIEW_USER',
				'department_id' => $department_id,
				'return_url' => add_query_arg(
					[ 'page' => 'daw-user-department', 'view' => 'interviews' ],
					admin_url( 'admin.php' )
				),
			];
		}

		wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengelola jenis jadwal wawancara ini.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
	}

	private function get_interview_schedule_month(): string {
		$month = isset( $_POST['month'] ) && is_scalar( $_POST['month'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['month'] ) )
			: wp_date( 'Y-m' );
		return preg_match( '/\A\d{4}-(0[1-9]|1[0-2])\z/', $month ) ? $month : wp_date( 'Y-m' );
	}

	private function store_interview_schedule_notice( bool $success, string $message ): void {
		set_transient(
			'daw_interview_schedule_notice_' . get_current_user_id(),
			[ 'success' => $success, 'message' => $message ],
			MINUTE_IN_SECONDS
		);
	}

	private function redirect_to_interview_schedule( string $return_url, string $month ): void {
		wp_safe_redirect( add_query_arg( 'month', $month, $return_url ) );
		exit;
	}

	public function add_admin_body_class( string $classes ): string {
		$page = sanitize_key( $_GET['page'] ?? '' );
		$can_access_screen = 'daw-user-department' === $page
			? current_user_can( 'manage_user_department' )
			: current_user_can( 'manage_recruitment' );
		if ( $this->is_recruitment_screen() && $can_access_screen ) {
			$classes .= ' daw-recruitment-admin';
		}

		return $classes;
	}

	public function render_admin_sidebar(): void {
		if ( 'daw-user-department' === sanitize_key( $_GET['page'] ?? '' ) || ! $this->is_recruitment_screen() || ! current_user_can( 'manage_recruitment' ) ) {
			return;
		}

		require recruitment_get_plugin_path( 'admin/components/sidebar.php' );
	}

	public function render_vacancy_overview(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || 'daw_vacancy' !== $screen->post_type || ! current_user_can( 'manage_recruitment' ) ) {
			return;
		}

		$counts = wp_count_posts( 'daw_vacancy' );
		$published = (int) ( $counts->publish ?? 0 );
		$draft = (int) ( $counts->draft ?? 0 ) + (int) ( $counts->pending ?? 0 ) + (int) ( $counts->future ?? 0 );
		$archived = (int) ( $counts->trash ?? 0 );
		$total = $published + $draft + (int) ( $counts->private ?? 0 );
		?>
		<section class="daw-vacancy-overview" aria-labelledby="daw-vacancy-overview-title">
			<div class="daw-vacancy-overview__heading">
				<div>
					<p class="daw-vacancy-overview__breadcrumb">DAW Admin <span>/</span> Recruitment</p>
					<h1 id="daw-vacancy-overview-title">Lowongan</h1>
					<p class="daw-vacancy-overview__description">Kelola posisi dan publikasi lowongan kerja.</p>
				</div>
				<a class="daw-vacancy-overview__requests" href="<?= esc_url( recruitment_get_admin_url( 'applications' ) ) ?>">Lihat Pengajuan FPTK</a>
			</div>
			<div class="daw-vacancy-overview__stats" aria-label="Ringkasan lowongan">
				<div class="daw-vacancy-overview__stat daw-vacancy-overview__stat--total"><span>Total Lowongan</span><strong><?= esc_html( number_format_i18n( $total ) ) ?></strong></div>
				<div class="daw-vacancy-overview__stat daw-vacancy-overview__stat--published"><span>Dipublikasikan</span><strong><?= esc_html( number_format_i18n( $published ) ) ?></strong></div>
				<div class="daw-vacancy-overview__stat daw-vacancy-overview__stat--draft"><span>Draft / Terjadwal</span><strong><?= esc_html( number_format_i18n( $draft ) ) ?></strong></div>
				<div class="daw-vacancy-overview__stat daw-vacancy-overview__stat--archived"><span>Arsip</span><strong><?= esc_html( number_format_i18n( $archived ) ) ?></strong></div>
			</div>
		</section>
		<?php
	}

	public function register_admin_menu(): void {
		add_menu_page(
			'Recruitment',
			'Recruitment',
			'manage_recruitment',
			'recruitment-dashboard',
			[ $this, 'render_dashboard' ],
			'dashicons-groups',
			26
		);

		add_menu_page(
			'Admin User Department',
			'User Department',
			'manage_user_department',
			'daw-user-department',
			[ $this, 'render_user_department' ],
			'dashicons-groups',
			27
		);

		remove_submenu_page( 'recruitment-dashboard', 'recruitment-dashboard' );
		add_submenu_page( 'recruitment-dashboard', 'Dashboard', 'Dashboard', 'manage_recruitment', 'recruitment-dashboard', [ $this, 'render_dashboard' ] );
		add_submenu_page( 'recruitment-dashboard', 'Lowongan', 'Lowongan', 'manage_recruitment', 'recruitment-vacancies', [ $this, 'render_vacancies' ] );
		add_submenu_page( 'recruitment-dashboard', 'Pelamar', 'Pelamar', 'manage_recruitment', 'recruitment-applicants', [ $this, 'render_applicants' ] );
		add_submenu_page( 'recruitment-dashboard', 'Pengajuan Lowongan', 'Pengajuan Lowongan', 'manage_recruitment', 'recruitment-applications', [ $this, 'render_applications' ] );
		add_submenu_page( 'recruitment-dashboard', 'Wawancara HR', 'Wawancara HR', 'manage_recruitment', 'recruitment-hr-interview', [ $this, 'render_hr_interview' ] );
		add_submenu_page( 'recruitment-dashboard', 'Final Decision', 'Final Decision', 'manage_recruitment', 'recruitment-final-decision', [ $this, 'render_final_decision' ] );
		add_submenu_page( 'recruitment-dashboard', 'Wawancara User', 'Wawancara User', 'manage_recruitment', 'recruitment-user-interview', [ $this, 'render_user_interview' ] );
		add_submenu_page( 'recruitment-dashboard', 'Jadwal Wawancara HR', 'Jadwal Wawancara HR', 'manage_recruitment', 'recruitment-interview-schedule', [ $this, 'render_interview_schedule' ] );
		add_submenu_page( 'recruitment-dashboard', 'Jadwal Wawancara User', 'Jadwal Wawancara User', 'manage_recruitment', 'recruitment-interview-schedule-user', [ $this, 'render_user_interview_schedule' ] );
		add_submenu_page( 'recruitment-dashboard', 'Akun Admin User', 'Akun Admin User', 'manage_recruitment', 'recruitment-user-management', [ $this, 'render_user_management' ] );
		add_submenu_page( 'recruitment-dashboard', 'Profil Admin HR', 'Profil Admin HR', 'manage_recruitment', 'recruitment-hr-profile', [ $this, 'render_hr_profile' ] );
		add_submenu_page( 'recruitment-dashboard', 'Setting Psikotes', 'Setting Psikotes', 'manage_recruitment', 'recruitment-psychotest-settings', [ $this, 'render_psychotest_settings' ] );
		add_submenu_page( 'recruitment-dashboard', 'Hasil Psikotes', 'Hasil Psikotes', 'manage_recruitment', 'recruitment-psychotest-results', [ $this, 'render_psychotest_results' ] );
		add_submenu_page( 'recruitment-dashboard', 'Bank Soal', 'Bank Soal', 'manage_recruitment', 'recruitment-question-bank', [ $this, 'render_question_bank' ] );
		add_submenu_page( 'recruitment-dashboard', 'Pengaturan Email', 'Pengaturan Email', 'manage_recruitment', 'recruitment-settings', [ $this, 'render_settings' ] );
		add_options_page( 'Email Recruitment DAW', 'Email Recruitment', 'manage_recruitment', 'recruitment-settings', [ $this, 'render_settings' ] );
	}

	public function remove_vacancy_post_type_submenu(): void {
		remove_submenu_page( 'recruitment-dashboard', 'edit.php?post_type=daw_vacancy' );
	}

	public function enqueue_admin_assets(): void {
		if ( ! $this->is_recruitment_screen() ) {
			return;
		}

		$css_path = recruitment_get_plugin_path( 'assets/css/admin.css' );
		$js_path  = recruitment_get_plugin_path( 'assets/js/admin.js' );
		$public_css_path = recruitment_get_plugin_path( 'assets/css/public.css' );
		$public_js_path  = recruitment_get_plugin_path( 'assets/js/public.js' );
		wp_enqueue_style( 'recruitment-public', recruitment_get_plugin_url( 'assets/css/public.css' ), [], file_exists( $public_css_path ) ? filemtime( $public_css_path ) : RECRUITMENT_PLUGIN_VERSION );
		wp_enqueue_script( 'recruitment-public', recruitment_get_plugin_url( 'assets/js/public.js' ), [], file_exists( $public_js_path ) ? filemtime( $public_js_path ) : RECRUITMENT_PLUGIN_VERSION, true );
		wp_enqueue_style( 'recruitment-admin', recruitment_get_plugin_url( 'assets/css/admin.css' ), [], file_exists( $css_path ) ? filemtime( $css_path ) : RECRUITMENT_PLUGIN_VERSION );
		wp_enqueue_script( 'recruitment-admin', recruitment_get_plugin_url( 'assets/js/admin.js' ), [], file_exists( $js_path ) ? filemtime( $js_path ) : RECRUITMENT_PLUGIN_VERSION, true );
	}

	public function render_screen_explorer(): void {
		$page = sanitize_key( $_GET['page'] ?? '' );
		$is_department_screen = 'daw-user-department' === $page;
		$can_access_explorer = $is_department_screen
			? current_user_can( 'manage_user_department' )
			: current_user_can( 'manage_recruitment' );
		if ( ! $can_access_explorer ) {
			return;
		}

		if ( ! $this->is_recruitment_screen() ) {
			return;
		}

		require recruitment_get_plugin_path( 'public/components/screen-explorer.php' );
	}

	public function render_dashboard(): void {
		$this->render_page( 'dashboard' );
	}

	public function render_vacancies(): void {
		$this->render_page( 'vacancies' );
	}

	public function handle_vacancy_save(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengelola lowongan.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_save_vacancy' );

		$vacancy_id = absint( $_POST['vacancy_id'] ?? 0 );
		if ( ! $vacancy_id || ! $this->can_manage_vacancy( $vacancy_id ) ) {
			wp_die( esc_html__( 'Lowongan baru hanya dapat dibuat melalui pengajuan FPTK dari akun User Department.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$approved_request = recruitment_get_approved_vacancy_request( $vacancy_id );
		$headcount = is_array( $approved_request ) ? $approved_request['headcount'] : null;
		$department_id = is_array( $approved_request )
			? absint( $approved_request['fields']['department_id'] ?? get_user_meta( $approved_request['owner_id'], 'daw_department_id', true ) )
			: 0;
		if ( ! is_int( $headcount ) || 1 > $headcount || $department_id < 1 ) {
			$this->redirect_to_vacancies( 'request_required', $vacancy_id );
		}
		$deadline = recruitment_get_vacancy_deadline_seed(
			$approved_request['fields'],
			sanitize_text_field( wp_unslash( $_POST['deadline'] ?? '' ) )
		);

		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$description = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
		$responsibilities = sanitize_textarea_field( wp_unslash( $_POST['responsibilities'] ?? '' ) );
		$requirements = sanitize_textarea_field( wp_unslash( $_POST['requirements'] ?? '' ) );
		$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) );
		$region = sanitize_text_field( wp_unslash( $_POST['region'] ?? '' ) );
		$dealer = sanitize_text_field( wp_unslash( $_POST['dealer'] ?? '' ) );
		$location = sanitize_text_field( wp_unslash( $_POST['location'] ?? '' ) );
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? 'draft' ) );
		$posted_department_id = absint( $_POST['department_id'] ?? 0 );
		$posted_headcount = isset( $_POST['headcount'] ) && is_scalar( $_POST['headcount'] )
			? filter_var( wp_unslash( (string) $_POST['headcount'] ), FILTER_VALIDATE_INT )
			: null;
		if (
			( $posted_department_id && $posted_department_id !== $department_id )
			|| ( is_int( $posted_headcount ) && $posted_headcount !== $headcount )
		) {
			$this->redirect_to_vacancies( 'request_mismatch', $vacancy_id );
		}

		$database = new Recruitment_Database();
		$departments = $database->get_departments();
		if ( $database->has_error() ) {
			$this->redirect_to_vacancies( 'department_unavailable', $vacancy_id );
		}
		$department_name = '';
		foreach ( $departments as $department ) {
			if ( (int) $department['id'] === $department_id ) {
				$department_name = (string) $department['name'];
				break;
			}
		}
		if (
			'' === $title
			|| ( 'published' === $status && ( '' === $dealer || ! recruitment_is_valid_vacancy_deadline( $deadline ) ) )
			|| '' === $department_name
			|| ! in_array( $status, [ 'draft', 'published' ], true )
		) {
			$this->redirect_to_vacancies( 'invalid_data', $vacancy_id );
		}
		$is_filled = '1' === (string) get_post_meta( $vacancy_id, '_daw_vacancy_filled', true );
		if ( $is_filled && 'published' === $status ) {
			$this->redirect_to_vacancies( 'already_filled', $vacancy_id );
		}

		$post_data = [
			'ID' => $vacancy_id,
			'post_title' => $title,
			'post_content' => $description,
			'post_excerpt' => wp_trim_words( $description, 24 ),
		];
		$updated_post = wp_update_post( $post_data, true );
		if ( is_wp_error( $updated_post ) || ! $updated_post ) {
			$error = is_wp_error( $updated_post ) ? $updated_post->get_error_message() : 'WordPress did not update the post.';
			error_log( 'Recruitment vacancy could not be saved: ' . $error );
			$this->redirect_to_vacancies( 'save_failed', $vacancy_id );
		}

		foreach (
			[
				'_daw_responsibilities' => $responsibilities,
				'_daw_requirements' => $requirements,
				'_daw_type' => $type,
				'_daw_region' => $region,
				'_daw_department_id' => $department_id,
				'_daw_department' => $department_name,
				'_daw_dealer' => $dealer,
				'_daw_location' => $location,
				'_daw_deadline' => $deadline,
				'_daw_headcount' => $headcount,
				'_daw_vacancy_status' => $is_filled ? 'closed' : $status,
			] as $meta_key => $meta_value
		) {
			update_post_meta( $vacancy_id, $meta_key, $meta_value );
		}

		$post_status = $is_filled ? 'private' : ( 'published' === $status ? 'publish' : 'draft' );
		$status_update = wp_update_post( [ 'ID' => $vacancy_id, 'post_status' => $post_status ], true );
		if ( is_wp_error( $status_update ) || get_post_status( $vacancy_id ) !== $post_status ) {
			if ( 'publish' === $post_status ) {
				$error = is_wp_error( $status_update ) ? $status_update->get_error_message() : 'WordPress did not publish the linked vacancy.';
				error_log( 'Recruitment vacancy could not be published: ' . $error );
				$this->redirect_to_vacancies( 'publish_failed', $vacancy_id );
			}
			$error = is_wp_error( $status_update ) ? $status_update->get_error_message() : 'WordPress did not update the vacancy status.';
			error_log( 'Recruitment vacancy status could not be updated: ' . $error );
			$this->redirect_to_vacancies( 'save_failed', $vacancy_id );
		}
		$headcount_sync = $database->sync_wordpress_vacancy_headcount( $vacancy_id, $headcount );
		if ( empty( $headcount_sync['success'] ) ) {
			$this->redirect_to_vacancies( 'headcount_sync_failed', $vacancy_id );
		}
		if ( ! empty( $headcount_sync['warning'] ) ) {
			$this->redirect_to_vacancies( 'close_warning', $vacancy_id );
		}

		$this->redirect_to_vacancies( 'saved' );
	}

	public function handle_vacancy_status(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengelola lowongan.', 'recruitment-plugin' ) );
		}

		$vacancy_id = absint( $_POST['vacancy_id'] ?? 0 );
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		check_admin_referer( 'daw_set_vacancy_status_' . $vacancy_id );
		if ( ! $this->can_manage_vacancy( $vacancy_id ) || ! in_array( $status, [ 'published', 'draft', 'closed', 'filled', 'archived' ], true ) ) {
			wp_die( esc_html__( 'Data status lowongan tidak valid.', 'recruitment-plugin' ) );
		}
		if ( 'published' === $status && '1' === (string) get_post_meta( $vacancy_id, '_daw_vacancy_filled', true ) ) {
			$this->redirect_to_vacancies( 'already_filled' );
		}
		if ( 'published' === $status && ! recruitment_has_approved_vacancy_request( $vacancy_id ) ) {
			$this->redirect_to_vacancies( 'request_required', $vacancy_id );
		}
		if ( 'published' === $status ) {
			$deadline = (string) get_post_meta( $vacancy_id, '_daw_deadline', true );
			if ( ! recruitment_is_valid_vacancy_deadline( $deadline ) ) {
				$this->redirect_to_vacancies( 'deadline_required', $vacancy_id );
			}
			$headcount = filter_var( get_post_meta( $vacancy_id, '_daw_headcount', true ), FILTER_VALIDATE_INT );
			if ( ! is_int( $headcount ) || 1 > $headcount ) {
				$notice = recruitment_get_vacancy_requested_headcount( $vacancy_id ) ? 'headcount_save_first' : 'headcount_required';
				$this->redirect_to_vacancies( $notice, $vacancy_id );
			}
		}

		$post_status = in_array( $status, [ 'published', 'draft' ], true ) ? ( 'published' === $status ? 'publish' : 'draft' ) : 'private';
		$updated = wp_update_post( [ 'ID' => $vacancy_id, 'post_status' => $post_status ], true );
		if ( is_wp_error( $updated ) || ! $updated ) {
			$error = is_wp_error( $updated ) ? $updated->get_error_message() : 'WordPress did not update the post.';
			error_log( 'Recruitment vacancy status could not be updated: ' . $error );
			$this->redirect_to_vacancies( 'save_failed' );
		}
		update_post_meta( $vacancy_id, '_daw_vacancy_status', $status );
		$this->redirect_to_vacancies( 'status_updated' );
	}

	public function handle_vacancy_delete(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menghapus draft lowongan.', 'recruitment-plugin' ) );
		}

		$vacancy_id = absint( $_POST['vacancy_id'] ?? 0 );
		check_admin_referer( 'daw_delete_vacancy_' . $vacancy_id );
		if (
			! $this->can_manage_vacancy( $vacancy_id )
			|| 'draft' !== get_post_status( $vacancy_id )
			|| 'draft' !== recruitment_get_vacancy_effective_status( $vacancy_id )
		) {
			wp_die( esc_html__( 'Hanya draft lowongan yang dapat dipindahkan ke Trash.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$approved_request = recruitment_get_approved_vacancy_request( $vacancy_id );
		wp_trash_post( $vacancy_id );
		if ( 'trash' !== get_post_status( $vacancy_id ) ) {
			error_log( 'Recruitment draft vacancy could not be moved to Trash: ' . $vacancy_id );
			$this->redirect_to_vacancies( 'draft_delete_failed' );
		}

		if ( is_array( $approved_request ) ) {
			$owner_id = absint( $approved_request['owner_id'] );
			$request_code = (string) $approved_request['request_code'];
			$owner_requests = get_user_meta( $owner_id, 'daw_department_job_requests', true );
			if ( is_array( $owner_requests ) && isset( $owner_requests[ $request_code ] ) && is_array( $owner_requests[ $request_code ] ) ) {
				unset( $owner_requests[ $request_code ]['vacancy_id'] );
				$owner_requests[ $request_code ]['updated_at'] = current_time( 'mysql' );
				update_user_meta( $owner_id, 'daw_department_job_requests', $owner_requests );
				$verified_requests = get_user_meta( $owner_id, 'daw_department_job_requests', true );
				if ( is_array( $verified_requests ) && empty( $verified_requests[ $request_code ]['vacancy_id'] ) ) {
					delete_post_meta( $vacancy_id, '_daw_fptk_code' );
				} else {
					error_log( 'Recruitment FPTK link could not be removed from trashed vacancy: ' . $vacancy_id );
					$this->redirect_to_vacancies( 'draft_deleted_fptk_unlink_failed' );
				}
			} else {
				error_log( 'Recruitment FPTK owner record was not found for trashed vacancy: ' . $vacancy_id );
				$this->redirect_to_vacancies( 'draft_deleted_fptk_unlink_failed' );
			}
		}

		$this->redirect_to_vacancies( 'draft_deleted' );
	}

	private function redirect_to_vacancies( string $notice, int $edit_id = 0 ): void {
		$args = [ 'page' => 'recruitment-vacancies', 'vacancy_notice' => $notice ];
		if ( $edit_id ) {
			$args['view'] = 'edit';
			$args['edit_vacancy'] = $edit_id;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private function can_manage_vacancy( int $vacancy_id ): bool {
		return $vacancy_id > 0
			&& 'daw_vacancy' === get_post_type( $vacancy_id )
			&& current_user_can( 'manage_recruitment' );
	}

	public function render_applicants(): void {
		$this->render_page( 'applicants' );
	}

	public function render_applications(): void {
		$this->render_page( 'applications' );
	}

	public function render_final_decision(): void {
		$this->render_page( 'final-decision' );
	}

	public function render_hr_interview(): void {
		$this->render_page( 'hr-interview' );
	}

	public function render_user_department(): void {
		$this->render_page( 'user-department' );
	}

	public function handle_final_decision_post(): void {
		$action = isset( $_POST['daw_final_decision_action'] ) && is_scalar( $_POST['daw_final_decision_action'] )
			? sanitize_key( wp_unslash( (string) $_POST['daw_final_decision_action'] ) )
			: '';
		if (
			'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
			|| 'recruitment-final-decision' !== sanitize_key( $_GET['page'] ?? '' )
			|| 'save_final_decision' !== $action
		) {
			return;
		}

		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menyimpan keputusan akhir.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_save_final_decision' );

		$application_id = absint( $_POST['application_id'] ?? 0 );
		$posted_decision = isset( $_POST['decision'] ) && is_scalar( $_POST['decision'] )
			? sanitize_key( wp_unslash( (string) $_POST['decision'] ) )
			: '';
		$decision = 'accept' === $posted_decision ? 'DITERIMA' : ( 'reject' === $posted_decision ? 'DITOLAK' : '' );
		$role_access_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
		$save_result = '' !== $decision
			? ( new Recruitment_Database() )->save_final_decision(
				(string) $application_id,
				$decision,
				$role_access_id > 0 ? $role_access_id : null
			)
			: [ 'success' => false, 'error' => 'Pilihan keputusan tidak valid.' ];

		if ( ! empty( $save_result['success'] ) ) {
			$redirect_args = [
				'page' => 'recruitment-final-decision',
				'section' => 'email',
				'application_id' => $application_id,
				'decision_saved' => '1',
			];
			if ( ! empty( $save_result['warning'] ) ) {
				$redirect_args['vacancy_close_warning'] = '1';
			}
			wp_safe_redirect(
				add_query_arg(
					$redirect_args,
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$GLOBALS['daw_final_decision_error'] = 'Gagal menyimpan keputusan: ' . ( $save_result['error'] ?? 'Terjadi kesalahan.' );
	}

	public function handle_final_decision_email(): void {
		if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			wp_die( esc_html__( 'Metode permintaan tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 405 ] );
		}
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengirim email keputusan akhir.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_send_final_decision_email_' . $application_id );

		$redirect = static function ( string $result ): void {
			wp_safe_redirect(
				add_query_arg(
					[
						'page' => 'recruitment-final-decision',
						'section' => 'email',
						'email_result' => $result,
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		};

		if ( $application_id < 1 ) {
			$redirect( 'invalid' );
		}

		$database = new Recruitment_Database();
		$application = null;
		foreach ( $database->get_applications() as $row ) {
			if ( (int) ( $row['id'] ?? 0 ) === $application_id ) {
				$application = $row;
				break;
			}
		}
		if ( ! $application || $database->has_error() ) {
			$redirect( 'lookup_failed' );
		}

		$raw_decision = strtoupper( trim( (string) ( $application['hr_final_decision'] ?? $application['final_status'] ?? '' ) ) );
		$decision = in_array( $raw_decision, [ 'DITERIMA', 'ACCEPTED', 'LOLOS' ], true )
			? 'DITERIMA'
			: ( in_array( $raw_decision, [ 'DITOLAK', 'REJECTED', 'TIDAK_LOLOS', 'TIDAK DITERIMA' ], true ) ? 'DITOLAK' : '' );
		if ( '' === $decision ) {
			$redirect( 'decision_missing' );
		}
		$user_status = strtoupper( trim( (string) ( $application['user_selection_status'] ?? '' ) ) );
		$user_passed = in_array(
			$user_status,
			[ strtoupper( Recruitment_Database::USER_INTERVIEW_COMPLETED_STATUS ), 'LOLOS WAWANCARA USER', 'LOLOS' ],
			true
		);
		if ( 'LOLOS' !== strtoupper( trim( (string) ( $application['hr_result'] ?? '' ) ) ) || ! $user_passed ) {
			$redirect( 'decision_ineligible' );
		}

		$recipient = sanitize_email( (string) ( $application['applicant_email'] ?? '' ) );
		if ( ! is_email( $recipient ) ) {
			$redirect( 'invalid_recipient' );
		}

		$timeline = $database->get_applicant_application_timeline(
			(string) ( $application['applicant_id'] ?? '' ),
			(string) $application_id
		);
		$latest_event = $timeline ? $timeline[ count( $timeline ) - 1 ] : null;
		$announcement = is_array( $latest_event ) ? recruitment_get_application_stage_announcement( $latest_event ) : null;
		$expected_outcome = 'DITERIMA' === $decision ? 'passed' : 'failed';
		if (
			$database->has_error()
			|| ! is_array( $latest_event )
			|| ! is_array( $announcement )
			|| empty( $announcement['is_final'] )
			|| $expected_outcome !== $announcement['outcome']
		) {
			$redirect( 'final_event_missing' );
		}

		$event_key = recruitment_application_result_event_key( $latest_event );
		$posted_event_key = isset( $_POST['event_key'] ) && is_scalar( $_POST['event_key'] )
			? strtolower( sanitize_text_field( wp_unslash( (string) $_POST['event_key'] ) ) )
			: '';
		if ( ! hash_equals( $event_key, $posted_event_key ) ) {
			$redirect( 'stale_preview' );
		}

		$recipient = isset( $_POST['recipient_email'] ) && is_scalar( $_POST['recipient_email'] )
			? sanitize_email( wp_unslash( (string) $_POST['recipient_email'] ) )
			: '';
		if ( ! is_email( $recipient ) ) {
			$redirect( 'invalid_recipient' );
		}

		$subject = isset( $_POST['email_subject'] ) && is_scalar( $_POST['email_subject'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['email_subject'] ) )
			: '';
		$body = isset( $_POST['email_body'] ) && is_scalar( $_POST['email_body'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['email_body'] ) )
			: '';
		if ( '' === trim( $subject ) || '' === trim( $body ) ) {
			$redirect( 'empty_fields' );
		}

		$existing_record = recruitment_get_final_decision_email_record( (string) $application_id, $decision, $event_key );
		if ( is_array( $existing_record ) && 'sending' === $existing_record['status'] ) {
			$last_attempt = absint( $existing_record['attempted_at'] );
			if ( 0 === $last_attempt || time() - $last_attempt < 15 * MINUTE_IN_SECONDS ) {
				$redirect( 'sending' );
			}
		}
		$candidate_id = absint( $application['applicant_id'] ?? 0 );
		$current_recipient = sanitize_email( (string) ( $application['applicant_email'] ?? '' ) );
		if ( $recipient !== $current_recipient ) {
			$email_update = $database->update_candidate_email( $candidate_id, $recipient );
			if ( empty( $email_update['success'] ) ) {
				$redirect( 'recipient_update_failed' );
			}
		}

		$was_sent = recruitment_final_decision_email_is_sent( (string) $application_id, $event_key, $decision );
		$previous_sent_at = $was_sent && is_array( $existing_record ) ? $existing_record['sent_at'] : '';
		$attempted_at = (string) time();
		if (
			! recruitment_save_final_decision_email_record(
				(string) $application_id,
				[
					'status' => 'sending',
					'decision' => $decision,
					'event_key' => $event_key,
					'sent_at' => $previous_sent_at,
					'attempted_at' => $attempted_at,
				]
			)
		) {
			$redirect( 'tracking_error' );
		}

		$name = trim( (string) ( $application['applicant_name'] ?? '' ) ) ?: 'Pelamar';
		$position = trim( (string) ( $application['title'] ?? '' ) ) ?: 'lowongan yang Anda lamar';
		$email_vars = [
			'nama' => $name,
			'posisi' => $position,
			'dealer' => (string) ( $application['dealer'] ?? $application['location'] ?? 'PT Daya Adicipta Wisesa' ),
			'tahap' => 'Final Decision',
			'tanggal' => wp_date( 'j F Y' ),
		];
		$subject = recruitment_replace_template_placeholders( $subject, $email_vars );
		$body = recruitment_replace_template_placeholders( $body, $email_vars );
		$email_content = recruitment_build_final_decision_email( $name, $position, $decision, $subject, $body );
		$subject = $email_content['subject'];
		$message = $email_content['html'];
		$email_settings = ( new Recruitment_Plugin() )->get_email_settings();
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( ! empty( $email_settings['from_email'] ) && is_email( $email_settings['from_email'] ) ) {
			$from_name = ! empty( $email_settings['from_name'] ) ? $email_settings['from_name'] : 'Rekrutmen PT Daya Adicipta Wisesa';
			$headers[] = 'From: ' . $from_name . ' <' . $email_settings['from_email'] . '>';
			$headers[] = 'Reply-To: ' . $email_settings['from_email'];
		}
		$mail_error = '';
		$error_catcher = static function ( $error ) use ( &$mail_error ): void {
			if ( is_wp_error( $error ) ) {
				$mail_error = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $error_catcher );
		$sent = wp_mail( $recipient, $subject, $message, $headers );
		remove_action( 'wp_mail_failed', $error_catcher );

		$record_saved = recruitment_save_final_decision_email_record(
			(string) $application_id,
			[
				'status' => $sent || $was_sent ? 'sent' : 'failed',
				'decision' => $decision,
				'event_key' => $event_key,
				'sent_at' => $sent ? (string) time() : $previous_sent_at,
				'attempted_at' => $attempted_at,
				'error' => $sent ? '' : $mail_error,
			]
		);
		if ( ! $record_saved ) {
			error_log( 'Final-decision email status could not be saved for application ' . $application_id . '.' );
			$redirect( $sent ? 'tracking_error' : 'failed_storage' );
		}

		if ( ! $sent ) {
			error_log( 'Final-decision email failed for application ' . $application_id . ': ' . $mail_error );
			$redirect( 'failed' );
		}

		if ( ! $was_sent ) {
			$viewed_option = recruitment_application_result_viewed_option_name(
				(string) ( $application['applicant_id'] ?? '' ),
				(string) $application_id,
				$event_key
			);
			if ( null !== $viewed_option ) {
				delete_option( $viewed_option );
			}
		}

		$redirect( 'sent' );
	}

	public function handle_user_interview_transfer_post(): void {
		$action = isset( $_POST['daw_user_interview_transfer_action'] ) && is_scalar( $_POST['daw_user_interview_transfer_action'] )
			? sanitize_key( wp_unslash( (string) $_POST['daw_user_interview_transfer_action'] ) )
			: '';
		if (
			'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
			|| 'recruitment-user-interview' !== sanitize_key( $_GET['page'] ?? '' )
			|| 'transfer_department' !== $action
		) {
			return;
		}

		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk memindahkan kandidat.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		if ( $application_id < 1 ) {
			wp_die( esc_html__( 'Lamaran tidak valid untuk dipindahkan.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
		}
		check_admin_referer( 'daw_transfer_user_interview_department_' . $application_id );

		$actor = wp_get_current_user();
		$changed_by = (string) ( $actor->display_name ?: $actor->user_login );
		$target_account_id = absint( $_POST['department_account_id'] ?? 0 );
		$reason = isset( $_POST['transfer_reason'] ) && is_scalar( $_POST['transfer_reason'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['transfer_reason'] ) )
			: '';
		if ( '' === trim( $reason ) ) {
			$GLOBALS['daw_user_interview_transfer_error'] = 'Tuliskan alasan pemindahan ke departemen tujuan.';
			return;
		}

		$transfer_result = ( new Recruitment_Database() )->transfer_completed_user_interview_to_department(
			(string) $application_id,
			$target_account_id,
			$changed_by,
			$reason
		);
		if ( empty( $transfer_result['success'] ) ) {
			$GLOBALS['daw_user_interview_transfer_error'] = (string) ( $transfer_result['error'] ?? 'Pemindahan departemen gagal disimpan.' );
			return;
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'recruitment-user-interview',
					'view' => 'notes',
					'application_id' => $application_id,
					'candidate_id' => absint( $_POST['candidate_id'] ?? 0 ),
					'transferred' => '1',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_user_interview_post(): void {
		$page = sanitize_key( $_GET['page'] ?? '' );
		$action = isset( $_POST['daw_ud_action'] ) && is_scalar( $_POST['daw_ud_action'] )
			? sanitize_key( wp_unslash( (string) $_POST['daw_ud_action'] ) )
			: '';
		if (
			'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
			|| ! in_array( $page, [ 'daw-user-department', 'recruitment-user-interview' ], true )
			|| 'save_user_interview' !== $action
		) {
			return;
		}

		$is_hr_interview = 'recruitment-user-interview' === $page;
		$account_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
		$has_permission = $is_hr_interview
			? current_user_can( 'manage_recruitment' )
			: current_user_can( 'manage_user_department' );
		if ( ! $has_permission || $account_id < 1 ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menyimpan hasil wawancara.', 'recruitment-plugin' ) );
		}

		$nonce = isset( $_POST['daw_user_interview_nonce'] ) && is_scalar( $_POST['daw_user_interview_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['daw_user_interview_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'daw_save_user_interview' ) ) {
			wp_die( esc_html__( 'Sesi penilaian tidak valid. Muat ulang halaman dan coba lagi.', 'recruitment-plugin' ) );
		}

		$application_id = isset( $_POST['candidate_code'] ) && is_scalar( $_POST['candidate_code'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['candidate_code'] ) )
			: '';
		$raw_ratings = isset( $_POST['aspect_ratings'] ) && is_array( $_POST['aspect_ratings'] ) ? wp_unslash( $_POST['aspect_ratings'] ) : [];
		$aspect_ratings = [];
		foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) {
			unset( $label );
			$value = $raw_ratings[ $key ] ?? '';
			$aspect_ratings[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		}
		$recommendation = isset( $_POST['recommendation'] ) && is_scalar( $_POST['recommendation'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['recommendation'] ) )
			: '';
		$interviewer = isset( $_POST['interviewer'] ) && is_scalar( $_POST['interviewer'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['interviewer'] ) )
			: '';
		$notes = isset( $_POST['interview_notes'] ) && is_scalar( $_POST['interview_notes'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['interview_notes'] ) )
			: '';
		$valid_recommendations = [ 'Diterima', 'Dipertimbangkan', 'Tidak Diterima' ];
		$error = '';

		if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
			$error = 'Kandidat ini tidak sedang dalam status wawancara terjadwal.';
		} elseif (
			null === Recruitment_Database::normalize_interview_aspect_ratings( $aspect_ratings )
			|| '' === trim( $interviewer )
			|| ! in_array( $recommendation, $valid_recommendations, true )
		) {
			$error = 'Lengkapi nama pewawancara, seluruh penilaian aspek, dan rekomendasi sebelum menyimpan.';
		} else {
			$save_result = ( new Recruitment_Database() )->save_user_interview_result(
				(int) $application_id,
				$account_id,
				[
					'aspect_ratings' => $aspect_ratings,
					'recommendation' => $recommendation,
					'notes' => $notes,
					'interviewer' => $interviewer,
					'department' => (string) get_user_meta( get_current_user_id(), 'daw_department', true ),
					'actor_role' => $is_hr_interview ? 'ADMIN_HR' : 'USER_DEPARTMENT',
				]
			);
			if ( empty( $save_result['success'] ) ) {
				$error = (string) ( $save_result['error'] ?? 'Hasil wawancara gagal disimpan. Silakan coba lagi.' );
			} else {
				$redirect_args = $is_hr_interview
					? [
						'page' => 'recruitment-user-interview',
						'view' => 'notes',
						'application_id' => $application_id,
						'saved' => '1',
					]
					: [
						'page' => 'daw-user-department',
						'view' => 'interview-detail',
						'candidate_code' => $application_id,
						'saved' => '1',
					];
				wp_safe_redirect(
					add_query_arg( $redirect_args, admin_url( 'admin.php' ) )
				);
				exit;
			}
		}

		$GLOBALS['daw_user_interview_submission'] = [
			'aspect_ratings' => $aspect_ratings,
			'recommendation' => $recommendation,
			'interviewer' => $interviewer,
			'notes' => $notes,
			'error' => $error,
		];
	}

	public function handle_department_request_post(): void {
		if ( ! current_user_can( 'manage_user_department' ) || 'daw-user-department' !== sanitize_key( $_GET['page'] ?? '' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengirim request ini.', 'recruitment-plugin' ) );
		}

		require recruitment_get_plugin_path( 'admin/pages/user-department.php' );
	}

	public function handle_department_request_review(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk meninjau pengajuan lowongan.', 'recruitment-plugin' ) );
		}

		check_admin_referer( 'daw_review_department_request' );
		$request_code = sanitize_text_field( wp_unslash( $_POST['request_code'] ?? '' ) );
		$owner_id = absint( $_POST['owner_id'] ?? 0 );
		$decision = sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) );
		$note = sanitize_textarea_field( wp_unslash( $_POST['hr_note'] ?? '' ) );
		$decisions = [
			'approve' => 'Disetujui',
			'revise' => 'Perlu Revisi',
			'reject' => 'Ditolak',
		];

		if ( '' === $request_code || ! isset( $decisions[ $decision ] ) ) {
			wp_die( esc_html__( 'Data keputusan pengajuan tidak valid.', 'recruitment-plugin' ) );
		}

		if ( 'approve' !== $decision && '' === $note ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page' => 'recruitment-applications',
						'request_code' => $request_code,
						'review_error' => 'note_required',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$status = $decisions[ $decision ];
		if ( $owner_id ) {
			$requests = get_user_meta( $owner_id, 'daw_department_job_requests', true );
			if ( ! is_array( $requests ) || ! isset( $requests[ $request_code ] ) ) {
				wp_die( esc_html__( 'Pengajuan tidak ditemukan.', 'recruitment-plugin' ) );
			}

			$request = $requests[ $request_code ];
			$can_create_approved_draft = 'approve' === $decision
				&& 'Disetujui' === ( $request['status'] ?? '' )
				&& empty( $request['vacancy_id'] );
			if ( ! in_array( $request['status'] ?? '', [ 'Review HR', 'Menunggu Review HR' ], true ) && ! $can_create_approved_draft ) {
				wp_die( esc_html__( 'Pengajuan ini sudah tidak menunggu review.', 'recruitment-plugin' ) );
			}
			$fields = is_array( $request['fields'] ?? null ) ? $request['fields'] : [];
			if ( 'approve' === $decision ) {
				$publication_location = sanitize_text_field(
					'' !== trim( (string) ( $request['publication_location'] ?? '' ) )
						? (string) $request['publication_location']
						: (string) ( $fields['location'] ?? '' )
				);
				$publication_dealer = sanitize_text_field(
					(string) ( $request['dealer'] ?? $fields['dealer'] ?? '' )
				);
				$publication_deadline = recruitment_get_vacancy_deadline_seed(
					$fields,
					(string) ( $request['deadline'] ?? '' )
				);
			}
			if ( 'approve' === $decision && empty( $request['vacancy_id'] ) ) {
				$headcount = filter_var( $fields['headcount'] ?? null, FILTER_VALIDATE_INT );
				if ( ! is_int( $headcount ) || 1 > $headcount ) {
					wp_die( esc_html__( 'Jumlah kebutuhan harus berupa bilangan bulat positif sebelum pengajuan dapat disetujui.', 'recruitment-plugin' ) );
				}
				$department_name = '';
				$department_id = absint( $fields['department_id'] ?? get_user_meta( $owner_id, 'daw_department_id', true ) );
				$database = new Recruitment_Database();
				$departments = $database->get_departments();
				if ( $database->has_error() ) {
					wp_die( esc_html__( 'Daftar departemen Oracle tidak tersedia. Lowongan belum dapat dibuat.', 'recruitment-plugin' ) );
				}
				foreach ( $departments as $department ) {
					if ( (int) $department['id'] === $department_id ) {
						$department_name = (string) $department['name'];
						break;
					}
				}
				if ( ! $department_id ) {
					wp_die( esc_html__( 'Departemen pada pengajuan tidak cocok dengan daftar departemen Oracle. Perbarui data departemen sebelum menyetujui.', 'recruitment-plugin' ) );
				}
				$vacancy_id = wp_insert_post(
					[
						'post_type' => 'daw_vacancy',
						'post_status' => 'draft',
						'post_title' => sanitize_text_field( $fields['position'] ?? $request_code ),
						'post_content' => sanitize_textarea_field( $fields['role_summary'] ?? '' ),
						'meta_input' => [
							'_daw_dealer' => $publication_dealer,
							'_daw_region' => sanitize_text_field( $fields['region'] ?? '' ),
							'_daw_department_id' => $department_id,
							'_daw_department' => $department_name,
							'_daw_type' => sanitize_text_field( $fields['employment_type'] ?? '' ),
							'_daw_location' => $publication_location,
							'_daw_deadline' => $publication_deadline,
							'_daw_headcount' => $headcount,
							'_daw_fptk_code' => $request_code,
						],
					],
					true
				);
				if ( is_wp_error( $vacancy_id ) || ! $vacancy_id ) {
					$error_message = is_wp_error( $vacancy_id ) ? $vacancy_id->get_error_message() : 'WordPress tidak mengembalikan ID draft.';
					wp_die( esc_html__( 'Lowongan belum dapat dibuat: ', 'recruitment-plugin' ) . esc_html( $error_message ) );
				}
				$request['vacancy_id'] = $vacancy_id;
			}

			if ( 'approve' === $decision ) {
				$request['publication_location'] = $publication_location;
				$request['dealer'] = $publication_dealer;
				$request['deadline'] = $publication_deadline;
			}
			$request['status'] = $status;
			$request['hr_note'] = $note;
			$request['updated_at'] = current_time( 'mysql' );
			$requests[ $request_code ] = $request;
			update_user_meta( $owner_id, 'daw_department_job_requests', $requests );
			try {
				( new Recruitment_Database() )->update_job_request_status( $request_code, $status, $note );
			} catch ( Throwable $t ) {}
		} else {
			$demo_statuses = get_option( 'daw_demo_department_request_statuses', [] );
			$demo_statuses = is_array( $demo_statuses ) ? $demo_statuses : [];
			$demo_status = $demo_statuses[ $request_code ] ?? [];
			$demo_status = is_array( $demo_status ) ? $demo_status : [];
			$demo_pending_codes = [ 'FPTK-2026-032', 'FPTK-2026-030' ];
			$can_create_approved_demo_draft = 'approve' === $decision
				&& 'Disetujui' === ( $demo_status['status'] ?? '' )
				&& empty( $demo_status['vacancy_id'] );
			if ( ! in_array( $request_code, $demo_pending_codes, true ) || ( isset( $demo_status['status'] ) && ! in_array( $demo_status['status'], [ 'Review HR', 'Menunggu Review HR' ], true ) && ! $can_create_approved_demo_draft ) ) {
				wp_die( esc_html__( 'Pengajuan contoh ini sudah tidak menunggu review.', 'recruitment-plugin' ) );
			}
			$demo_fields = is_array( $demo_status['fields'] ?? null ) ? $demo_status['fields'] : [];
			if ( 'approve' === $decision ) {
				$publication_location = sanitize_text_field(
					(string) ( $demo_status['publication_location'] ?? $demo_fields['location'] ?? '' )
				);
				$publication_dealer = sanitize_text_field(
					(string) ( $demo_status['dealer'] ?? $demo_fields['dealer'] ?? '' )
				);
				$publication_deadline = recruitment_get_vacancy_deadline_seed(
					$demo_fields,
					(string) ( $demo_status['deadline'] ?? '' )
				);
			}
			if ( 'approve' === $decision && empty( $demo_status['vacancy_id'] ) ) {
				$vacancy_id = wp_insert_post(
					[
						'post_type' => 'daw_vacancy',
						'post_status' => 'draft',
						'post_title' => sanitize_text_field( $demo_fields['position'] ?? $request_code ),
						'post_content' => sanitize_textarea_field( wp_unslash( $_POST['vacancy_content'] ?? '' ) ),
						'meta_input' => [
							'_daw_dealer' => $publication_dealer,
							'_daw_location' => $publication_location,
							'_daw_deadline' => $publication_deadline,
							'_daw_type' => sanitize_text_field( wp_unslash( $_POST['vacancy_type'] ?? '' ) ),
							'_daw_fptk_code' => $request_code,
						],
					],
					true
				);
				if ( is_wp_error( $vacancy_id ) || ! $vacancy_id ) {
					$error_message = is_wp_error( $vacancy_id ) ? $vacancy_id->get_error_message() : 'WordPress tidak mengembalikan ID draft.';
					wp_die( esc_html__( 'Lowongan belum dapat dibuat: ', 'recruitment-plugin' ) . esc_html( $error_message ) );
				}
				$demo_status['vacancy_id'] = $vacancy_id;
			}
			$demo_statuses[ $request_code ] = [
				'status' => $status,
				'hr_note' => $note,
				'publication_location' => 'approve' === $decision ? $publication_location : (string) ( $demo_status['publication_location'] ?? '' ),
				'dealer' => 'approve' === $decision ? $publication_dealer : (string) ( $demo_status['dealer'] ?? '' ),
				'deadline' => 'approve' === $decision ? $publication_deadline : (string) ( $demo_status['deadline'] ?? '' ),
				'updated_at' => current_time( 'mysql' ),
				'vacancy_id' => absint( $demo_status['vacancy_id'] ?? 0 ),
			];
			update_option( 'daw_demo_department_request_statuses', $demo_statuses, false );
		}

		if ( $owner_id && 'approve' === $decision && ! empty( $request['vacancy_id'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page' => 'recruitment-vacancies',
						'view' => 'edit',
						'edit_vacancy' => absint( $request['vacancy_id'] ),
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'recruitment-applications',
					'request_code' => $request_code,
					'reviewed' => '1',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function render_user_interview(): void {
		$this->render_page( 'user-interview' );
	}

	public function handle_application_status(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk memperbarui status lamaran.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_update_application_status_' . $application_id );
		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$current_stage = strtoupper( sanitize_key( wp_unslash( $_POST['current_stage'] ?? '' ) ) );
		$decision = sanitize_key( wp_unslash( $_POST['selection_decision'] ?? $_POST['administrative_result'] ?? '' ) );
		$next_stage = strtoupper( sanitize_key( wp_unslash( $_POST['next_stage'] ?? '' ) ) );
		$note = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$template_id = sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) );

		if ( 'FINAL' === $current_stage || 'DITERIMA' === $next_stage ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page'    => 'recruitment-final-decision',
						'section' => 'decision',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		if ( in_array( $decision, [ 'failed', 'rejected', 'ditolak', 'tidak_lolos' ], true ) ) {
			$status = 'DITOLAK';
			$stage = ! empty( $current_stage ) ? $current_stage : 'ADMINISTRASI';
			$note = trim( 'Hasil seleksi: tidak lolos. ' . $note );
		} elseif ( in_array( $decision, [ 'passed', 'accepted', 'lolos', 'diterima' ], true ) ) {
			$stage_transitions = [
				'ADMINISTRASI'   => 'PSIKOTES',
				'SCREENING'      => 'PSIKOTES',
				'SUBMITTED'      => 'PSIKOTES',
				'PSIKOTES'       => 'INTERVIEW_HR',
				'INTERVIEW_HR'   => 'INTERVIEW_USER',
				'INTERVIEW_USER' => 'FINAL',
				'FINAL'          => 'DITERIMA',
			];
			$target = $stage_transitions[ $current_stage ] ?? ( '' !== $next_stage ? $next_stage : 'PSIKOTES' );
			$status = $target;
			$stage = $target;
			$note = trim( 'Lolos ke tahap ' . $target . '. ' . $note );
		} else {
			wp_die( esc_html__( 'Pilih hasil keputusan seleksi yang valid.', 'recruitment-plugin' ) );
		}

		$database = new Recruitment_Database();
		$result = $database->update_application_status( (string) $application_id, $status, $stage, $note );
		if ( empty( $result['success'] ) ) {
			wp_die( esc_html( $result['error'] ?? 'Status lamaran gagal disimpan.' ) );
		}

		$pending_key = $this->application_status_email_pending_key( get_current_user_id(), $application_id );
		set_transient( $pending_key, $status, 30 * MINUTE_IN_SECONDS );
		if ( '' !== $template_id ) {
			set_transient( $pending_key . '_tpl', $template_id, 30 * MINUTE_IN_SECONDS );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'           => 'recruitment-applicants',
					'candidate_id'   => $candidate_id,
					'application_id' => $application_id,
					'status_updated' => '1',
					'email_preview'  => '1',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_user_department_assignment(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menugaskan kandidat ke User Department.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_assign_user_department_' . $application_id );
		$department_id = absint( $_POST['department_id'] ?? 0 );
		$department_account_id = absint( $_POST['department_account_id'] ?? 0 );
		$reason = isset( $_POST['reason'] ) && is_scalar( $_POST['reason'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['reason'] ) )
			: '';
		$user = wp_get_current_user();
		$interviewer = sanitize_text_field( (string) ( $user->display_name ?: $user->user_login ) );
		$assignment = ( new Recruitment_Database() )->assign_application_to_user_department(
			(string) $application_id,
			$department_id,
			$department_account_id,
			$interviewer,
			$reason
		);
		if ( empty( $assignment['success'] ) ) {
			wp_die( esc_html( $assignment['error'] ?? 'Penugasan Wawancara User gagal disimpan.' ) );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'recruitment-applicants',
					'candidate_id' => absint( $_POST['candidate_id'] ?? 0 ),
					'application_id' => $application_id,
					'assignment_updated' => '1',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_hr_interview_save(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menyimpan hasil wawancara HR.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_save_hr_interview_' . $application_id );
		$database = new Recruitment_Database();
		if ( $application_id < 1 || ! $database->application_has_confirmed_interview_booking( (string) $application_id, 'HR' ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page' => 'recruitment-hr-interview',
						'application_id' => $application_id,
						'hr_interview' => 'save_error',
						'error' => 'Pelamar belum memesan jadwal wawancara HR. Keputusan belum dapat disimpan.',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}
		$intent = isset( $_POST['intent'] ) && is_scalar( $_POST['intent'] )
			? sanitize_key( wp_unslash( (string) $_POST['intent'] ) )
			: '';
		$result = isset( $_POST['result'] ) && is_scalar( $_POST['result'] )
			? strtoupper( sanitize_key( wp_unslash( (string) $_POST['result'] ) ) )
			: '';
		if ( 'pass' === $intent ) {
			$result = 'LOLOS';
		} elseif ( 'fail' === $intent ) {
			$result = 'TIDAK_LOLOS';
		}
		$department_account_id = isset( $_POST['department_account_id'] ) && is_scalar( $_POST['department_account_id'] )
			? absint( wp_unslash( (string) $_POST['department_account_id'] ) )
			: 0;
		if ( 'fail' === $intent ) {
			$department_account_id = 0;
		}
		$interview_date = isset( $_POST['interview_date'] ) && is_scalar( $_POST['interview_date'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['interview_date'] ) )
			: '';
		$raw_aspect_ratings = isset( $_POST['aspect_ratings'] ) && is_array( $_POST['aspect_ratings'] ) ? wp_unslash( $_POST['aspect_ratings'] ) : [];
		$aspect_ratings = [];
		foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) {
			$value = $raw_aspect_ratings[ $key ] ?? '';
			$aspect_ratings[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		}
		$normalized_ratings = Recruitment_Database::normalize_interview_aspect_ratings( $aspect_ratings );
		$rating = is_array( $normalized_ratings ) ? $normalized_ratings['rating'] : '';
		$raw_offline_checklist = isset( $_POST['psychotest_checklist'] ) && is_array( $_POST['psychotest_checklist'] )
			? wp_unslash( $_POST['psychotest_checklist'] )
			: [];
		$database = new Recruitment_Database();
		$application_candidate_id = 0;
		foreach ( $database->get_applications() as $application ) {
			if ( $application_id === absint( $application['id'] ?? 0 ) ) {
				$application_candidate_id = absint( $application['candidate_id'] ?? 0 );
				break;
			}
		}
		$psychotest_checklist = $application_candidate_id > 0
			? recruitment_get_online_psychotest_completion_statuses( $application_candidate_id, $application_id )
			: array_fill_keys( array_keys( Recruitment_Database::ONLINE_PSYCHOTESTS ), 'not_completed' );
		foreach ( Recruitment_Database::OFFLINE_PSYCHOTESTS as $key => $label ) {
			$psychotest_checklist[ $key ] = isset( $raw_offline_checklist[ $key ] )
				&& is_scalar( $raw_offline_checklist[ $key ] )
				&& '1' === (string) $raw_offline_checklist[ $key ]
					? 'completed'
					: 'not_completed';
		}
		$department_id = isset( $_POST['target_department_id'] ) && is_scalar( $_POST['target_department_id'] )
			? absint( wp_unslash( (string) $_POST['target_department_id'] ) )
			: 0;
		$user_interview_mode = isset( $_POST['user_interview_mode'] ) && is_scalar( $_POST['user_interview_mode'] )
			? strtoupper( sanitize_key( wp_unslash( (string) $_POST['user_interview_mode'] ) ) )
			: 'DEPARTMENT';
		$notes = isset( $_POST['notes'] ) && is_scalar( $_POST['notes'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['notes'] ) )
			: '';
		$department_notes = isset( $_POST['department_notes'] ) && is_scalar( $_POST['department_notes'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['department_notes'] ) )
			: '';
		if ( 'fail' === $intent ) {
			$department_id = 0;
			$department_notes = '';
		}
		$interviewer = isset( $_POST['interviewer'] ) && is_scalar( $_POST['interviewer'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['interviewer'] ) )
			: '';
		if ( in_array( $intent, [ 'pass', 'fail' ], true ) ) {
			$current_user = wp_get_current_user();
			$changed_by = sanitize_text_field( (string) ( $current_user->display_name ?: $current_user->user_login ) );
			$save_result = $database->save_hr_interview_result(
				(string) $application_id,
				$result,
				$department_id,
				$department_account_id,
				$user_interview_mode,
				$interviewer,
				$notes,
				$interview_date,
				$rating,
				$department_notes,
				$changed_by,
				$aspect_ratings,
				$psychotest_checklist
			);
		} else {
			wp_die( esc_html__( 'Aksi wawancara HR tidak valid.', 'recruitment-plugin' ) );
		}
		if ( empty( $save_result['success'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					[
						'page' => 'recruitment-hr-interview',
						'application_id' => $application_id,
						'hr_interview' => 'save_error',
						'error' => (string) ( $save_result['error'] ?? 'Hasil wawancara HR gagal disimpan.' ),
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$redirect_args = [ 'page' => 'recruitment-hr-interview' ];
		$redirect_args['hr_interview'] = 'LOLOS' === $result ? 'saved' : 'failed';
		if ( 'LOLOS' === $result ) {
			$redirect_args['user_interview_mode'] = $user_interview_mode;
		}
		wp_safe_redirect(
			add_query_arg( $redirect_args, admin_url( 'admin.php' ) )
		);
		exit;
	}

	public function handle_hr_interview_draft_autosave(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_send_json_error( [ 'message' => 'Anda tidak memiliki izin untuk menyimpan draft wawancara HR.' ], 403 );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_ajax_referer( 'daw_autosave_hr_interview_draft_' . $application_id, 'nonce' );
		$notes = isset( $_POST['notes'] ) && is_scalar( $_POST['notes'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['notes'] ) )
			: null;
		if ( $application_id < 1 || null === $notes ) {
			wp_send_json_error( [ 'message' => 'Data draft catatan wawancara tidak valid.' ], 400 );
		}

		$current_user = wp_get_current_user();
		$updated_by = sanitize_text_field( (string) ( $current_user->display_name ?: $current_user->user_login ) );
		$database = new Recruitment_Database();
		if ( ! $database->application_has_confirmed_interview_booking( (string) $application_id, 'HR' ) ) {
			wp_send_json_error( [ 'message' => 'Pelamar belum memesan jadwal wawancara HR. Draft tidak dapat disimpan.' ], 409 );
		}
		if ( ! $database->is_hr_interview_draft_schema_available() ) {
			$message = $database->has_error()
				? 'Schema Oracle untuk simpan otomatis belum dapat diperiksa. Coba kembali setelah koneksi pulih.'
				: 'Simpan otomatis belum tersedia. Minta pemilik Oracle meninjau dan menerapkan migrasi 026.';
			wp_send_json_error( [ 'message' => $message ], 503 );
		}

		$result = $database->save_hr_interview_draft( (string) $application_id, $notes, $updated_by );
		if ( empty( $result['success'] ) ) {
			wp_send_json_error( [ 'message' => (string) ( $result['error'] ?? 'Draft catatan belum tersimpan.' ) ], 400 );
		}

		wp_send_json_success( [ 'message' => 'Draft catatan tersimpan otomatis.' ] );
	}

	public function handle_psychotest_attendance_time_update(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk memperbarui waktu konfirmasi psikotes.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		check_admin_referer( 'daw_update_psychotest_attendance_time_' . $application_id . '_' . $candidate_id );
		$confirmed_date = isset( $_POST['confirmed_date'] ) && is_scalar( $_POST['confirmed_date'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['confirmed_date'] ) )
			: '';
		$confirmed_time = isset( $_POST['confirmed_time'] ) && is_scalar( $_POST['confirmed_time'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['confirmed_time'] ) )
			: '';
		$local_datetime = $confirmed_date . 'T' . $confirmed_time;
		$parsed_datetime = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $local_datetime, wp_timezone() );
		if (
			0 >= $application_id
			|| 0 >= $candidate_id
			|| ! ( $parsed_datetime instanceof DateTimeImmutable )
			|| $parsed_datetime->format( 'Y-m-d\TH:i' ) !== $local_datetime
			|| ! recruitment_is_psychotest_attendance_time_in_window(
				(array) get_option( 'recruitment_psychotest_settings', [] ),
				$parsed_datetime
			)
		) {
			$result = [ 'success' => false, 'error' => 'invalid_time' ];
		} else {
			$result = ( new Recruitment_Database() )->update_psychotest_attendance_time(
				(string) $candidate_id,
				(string) $application_id,
				$local_datetime
			);
			if ( ! empty( $result['success'] ) ) {
				$plugin = new Recruitment_Plugin();
				$plugin->schedule_attendance_reminders( $application_id, $local_datetime );
				$plugin->send_attendance_confirmation_email( $application_id, $local_datetime );
			}
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'recruitment-applicants',
					'candidate_id' => $candidate_id,
					'application_id' => $application_id,
					'attendance_time_result' => ! empty( $result['success'] ) ? 'updated' : ( 'invalid_time' === ( $result['error'] ?? '' ) ? 'invalid' : 'error' ),
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_save_offline_psychotest(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menyimpan nilai psikotes.', 'recruitment-plugin' ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_save_offline_psychotest_' . $candidate_id );

		$total_score = isset( $_POST['total_score'] ) ? (float) sanitize_text_field( wp_unslash( (string) $_POST['total_score'] ) ) : 0.0;
		$score_iq = sanitize_text_field( wp_unslash( (string) ( $_POST['score_iq'] ?? '' ) ) );
		$score_pauli = sanitize_text_field( wp_unslash( (string) ( $_POST['score_pauli'] ?? '' ) ) );
		$score_disc = sanitize_text_field( wp_unslash( (string) ( $_POST['score_disc'] ?? '' ) ) );
		$score_papi = sanitize_text_field( wp_unslash( (string) ( $_POST['score_papi'] ?? '' ) ) );
		$recommendation = sanitize_text_field( wp_unslash( (string) ( $_POST['recommendation'] ?? '' ) ) );
		$test_date = sanitize_text_field( wp_unslash( (string) ( $_POST['test_date'] ?? '' ) ) );
		$notes = sanitize_textarea_field( wp_unslash( (string) ( $_POST['notes'] ?? '' ) ) );

		$current_user = wp_get_current_user();
		$evaluator = ! empty( $current_user->display_name ) ? $current_user->display_name : 'HR Recruitment';

		$subtests = [
			'iq'    => $score_iq,
			'pauli' => $score_pauli,
			'disc'  => $score_disc,
			'papi'  => $score_papi,
		];

		$database = new Recruitment_Database();
		$application_profile = $database->get_admin_application_profile( (string) $application_id );
		$application = is_array( $application_profile['application'] ?? null ) ? $application_profile['application'] : [];
		if ( ! $application_profile || absint( $application['applicant_id'] ?? 0 ) !== $candidate_id ) {
			$result = [ 'success' => false, 'error' => 'Lamaran tidak dapat diverifikasi untuk kandidat ini.' ];
		} else {
			$profile_details = is_array( $application_profile['profile']['profile_details'] ?? null )
				? $application_profile['profile']['profile_details']
				: [];
			$candidate_profile_id = absint( $application['candidate_id'] ?? 0 );
			$offline_data = $profile_details['offline_psychotest_by_application'][ (string) $application_id ] ?? null;
			if ( empty( $offline_data ) && $candidate_profile_id > 0 ) {
				$offline_data = $database->get_offline_psychotest_score( $candidate_profile_id, $application_id );
			}
			$attendance = $database->get_psychotest_attendance( (string) $candidate_id, (string) $application_id );
			$breakdown = $candidate_profile_id > 0
				? $database->get_candidate_psychotest_score_breakdown( $candidate_profile_id, $application_id )
				: [];
			$online_summary = $profile_details['online_psychotest_by_application'][ (string) $application_id ] ?? null;
			$has_online_evidence = ! empty( recruitment_get_psychotest_result_ids_for_application( $candidate_profile_id, $application_id ) )
				|| ( is_array( $online_summary ) && ! empty( $online_summary ) )
				|| ( ! empty( $breakdown['has_data'] ) && empty( $breakdown['is_offline'] ) );
			$has_offline_evidence = is_array( $offline_data ) && ! empty( $offline_data );
			$has_offline_attendance = ! empty( $attendance['confirmed'] );
			$psychotest_settings = (array) get_option( 'recruitment_psychotest_settings', [] );
			$saved_mode = strtolower( trim( (string) ( $profile_details['psychotest_mode_by_application'][ (string) $application_id ] ?? '' ) ) );
			$mode_fallback = in_array( $saved_mode, [ 'online', 'offline' ], true )
				? $saved_mode
				: (string) ( $psychotest_settings['mode'] ?? 'offline' );
			$psychotest_mode = recruitment_resolve_psychotest_mode(
				$mode_fallback,
				$has_online_evidence,
				$has_offline_evidence || $has_offline_attendance
			);

			if ( 'offline' !== $psychotest_mode ) {
				$error = 'online' === $psychotest_mode
					? 'Lamaran ini terdeteksi mengikuti psikotes online. Input nilai manual ditolak.'
					: ( 'conflict' === $psychotest_mode
						? 'Data psikotes online dan offline bertentangan. Periksa data lamaran sebelum menyimpan nilai.'
						: 'Metode psikotes belum dapat dipastikan. Periksa pengaturan dan kehadiran terlebih dahulu.' );
				$result = [ 'success' => false, 'error' => $error ];
			} else {
				$result = $database->save_offline_psychotest_score(
					$candidate_id,
					$application_id,
					$total_score,
					$subtests,
					$recommendation,
					$notes,
					$test_date,
					$evaluator
				);
			}
		}

		$redirect_args = [
			'page' => 'recruitment-applicants',
			'candidate_id' => $candidate_id,
		];
		if ( $application_id > 0 ) {
			$redirect_args['application_id'] = $application_id;
		}

		if ( ! empty( $result['success'] ) ) {
			$redirect_args['offline_psychotest_saved'] = '1';
		} else {
			$redirect_args['offline_psychotest_error'] = urlencode( (string) ( $result['error'] ?? 'Gagal menyimpan nilai' ) );
		}

		wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_application_status_email(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengirim pembaruan status lamaran.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_POST['application_id'] ?? 0 );
		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		check_admin_referer( 'daw_send_application_status_email_' . $application_id . '_' . $candidate_id );

		$pending_key = $this->application_status_email_pending_key( get_current_user_id(), $application_id );
		$pending_status = get_transient( $pending_key );
		$database = new Recruitment_Database();

		$application = null;
		foreach ( $database->get_applications() as $row ) {
			if ( (int) ( $row['id'] ?? 0 ) === $application_id ) {
				$application = $row;
				break;
			}
		}

		$current_status = strtoupper( trim( (string) ( $application['status'] ?? ( is_string( $pending_status ) ? $pending_status : '' ) ) ) );

		$posted_recipient = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
		if ( is_email( $posted_recipient ) ) {
			$recipient = $posted_recipient;
			if ( $candidate_id > 0 ) {
				$database->update_candidate_email( $candidate_id, $recipient );
			}
		} else {
			$recipient = sanitize_email( (string) ( $application['applicant_email'] ?? '' ) );
			if ( ! is_email( $recipient ) && $candidate_id > 0 ) {
				$profile = $database->get_admin_applicant( (string) $candidate_id );
				if ( ! empty( $profile['email'] ) && is_email( $profile['email'] ) ) {
					$recipient = sanitize_email( $profile['email'] );
				}
			}
		}

		if ( ! is_email( $recipient ) ) {
			wp_safe_redirect( add_query_arg( [
				'page'               => 'recruitment-applicants',
				'candidate_id'       => $candidate_id,
				'application_id'     => $application_id,
				'status_email_error' => '1',
				'mail_error_msg'     => rawurlencode( 'Alamat email pelamar tidak valid atau tidak ditemukan.' ),
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		$applicant_name = (string) ( $application['applicant_name'] ?? 'Pelamar' );
		$position       = (string) ( $application['title'] ?? 'Posisi yang Dilamar' );
		$dealer         = (string) ( $application['dealer'] ?? $application['location'] ?? 'PT Daya Adicipta Wisesa' );

		$subject = sanitize_text_field( wp_unslash( $_POST['email_subject'] ?? '' ) );
		$body = sanitize_textarea_field( wp_unslash( $_POST['email_body'] ?? '' ) );

		$placeholders = [
			'nama'    => $applicant_name,
			'posisi'  => $position,
			'dealer'  => $dealer,
			'tahap'   => $current_status,
			'tanggal' => wp_date( 'j F Y' ),
		];

		if ( '' === $subject || '' === $body ) {
			$saved_tpl = get_transient( $pending_key . '_tpl' );
			$template_id = sanitize_key( wp_unslash( $_POST['selected_template_id'] ?? ( is_string( $saved_tpl ) ? $saved_tpl : '' ) ) );
			$templates = recruitment_get_email_templates();
			$template = $templates[ $template_id ] ?? null;

			if ( ! $template ) {
				if ( 'DITOLAK' === $current_status ) {
					$template = $templates['tidak_lolos_administrasi'] ?? $templates['pengumuman_ditolak'] ?? null;
				} elseif ( 'DITERIMA' === $current_status ) {
					$template = $templates['pengumuman_diterima'] ?? null;
				} elseif ( 'PSIKOTES' === $current_status ) {
					$template = $templates['undangan_psikotes'] ?? $templates['lolos_administrasi'] ?? null;
				} elseif ( 'INTERVIEW_HR' === $current_status ) {
					$template = $templates['undangan_wawancara_hr'] ?? $templates['lolos_psikotes'] ?? null;
				} elseif ( 'INTERVIEW_USER' === $current_status ) {
					$template = $templates['undangan_wawancara_user'] ?? $templates['lolos_wawancara_hr'] ?? null;
				}
			}

			if ( '' === $subject ) {
				$subject = $template ? $template['subject'] : ( 'Pembaruan Status Lamaran: ' . $position . ' - PT Daya Adicipta Wisesa' );
			}
			if ( '' === $body ) {
				$body = $template ? $template['body'] : ( "Halo {{nama}},\n\nStatus lamaran Anda untuk posisi {{posisi}} telah diperbarui menjadi: " . $current_status . ".\n\nSilakan cek portal rekrutmen DAW untuk melihat informasi terkini.\n\nSalam,\nTim Rekrutmen DAW" );
			}
		}

		$subject = recruitment_replace_template_placeholders( $subject, $placeholders );
		$body = recruitment_replace_template_placeholders( $body, $placeholders );
		$html_message = recruitment_build_status_email_html( $subject, $body, $current_status );

		$email_settings = ( new Recruitment_Plugin() )->get_email_settings();
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( ! empty( $email_settings['from_email'] ) && is_email( $email_settings['from_email'] ) ) {
			$from_name = ! empty( $email_settings['from_name'] ) ? $email_settings['from_name'] : 'Rekrutmen PT Daya Adicipta Wisesa';
			$headers[] = 'From: ' . $from_name . ' <' . $email_settings['from_email'] . '>';
			$headers[] = 'Reply-To: ' . $email_settings['from_email'];
		}

		$mail_error_msg = '';
		$error_catcher = static function( $wp_error ) use ( &$mail_error_msg ) {
			if ( is_wp_error( $wp_error ) ) {
				$mail_error_msg = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $error_catcher );

		$sent = wp_mail(
			$recipient,
			$subject,
			$html_message,
			$headers
		);

		remove_action( 'wp_mail_failed', $error_catcher );

		$redirect_args = [
			'page'           => 'recruitment-applicants',
			'candidate_id'   => $candidate_id,
			'application_id' => $application_id,
		];
		if ( $sent ) {
			delete_transient( $pending_key );
			delete_transient( $pending_key . '_tpl' );
			$redirect_args['status_email_sent'] = '1';
			$redirect_args['sent_to'] = rawurlencode( $recipient );
		} else {
			$redirect_args['status_email_error'] = '1';
			if ( '' !== $mail_error_msg ) {
				$redirect_args['mail_error_msg'] = rawurlencode( $mail_error_msg );
			}
		}
		wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_save_email_template(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengelola template email.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_save_email_template' );

		$id = sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) );
		$title = sanitize_text_field( wp_unslash( $_POST['template_title'] ?? '' ) );
		$category = sanitize_text_field( wp_unslash( $_POST['template_category'] ?? 'lamaran' ) );
		$stage = strtoupper( sanitize_key( wp_unslash( $_POST['template_stage'] ?? 'ADMINISTRASI' ) ) );
		$subject = sanitize_text_field( wp_unslash( $_POST['template_subject'] ?? '' ) );
		$body = sanitize_textarea_field( wp_unslash( $_POST['template_body'] ?? '' ) );

		if ( '' === $title || '' === $subject || '' === $body ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'tpl_result' => 'empty_fields' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		$saved = recruitment_save_email_template( [
			'id'       => $id,
			'title'    => $title,
			'category' => $category,
			'stage'    => $stage,
			'subject'  => $subject,
			'body'     => $body,
		] );

		wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'tpl_result' => $saved ? 'saved' : 'error' ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_delete_email_template(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menghapus template email.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_delete_email_template' );

		$id = sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) );
		$deleted = recruitment_delete_email_template( $id );

		wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'tpl_result' => $deleted ? 'deleted' : 'error' ], admin_url( 'admin.php' ) ) );
		exit;
	}

	private function application_status_email_pending_key( int $user_id, int $application_id ): string {
		return 'daw_app_status_email_' . $user_id . '_' . $application_id;
	}

	public function handle_applicant_email_update(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengubah email akun pelamar.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_update_applicant_email' );

		$full_name = sanitize_text_field( wp_unslash( $_POST['applicant_full_name'] ?? '' ) );
		$old_email = sanitize_email( wp_unslash( $_POST['applicant_old_email'] ?? '' ) );
		$new_email = sanitize_email( wp_unslash( $_POST['applicant_new_email'] ?? '' ) );
		$result = [ 'success' => false, 'error' => 'invalid_email_change' ];

		if ( ! empty( $_POST['confirm_applicant_email_change'] ) && is_email( $old_email ) && is_email( $new_email ) ) {
			$result = ( new Recruitment_Database() )->update_applicant_account_email( $full_name, $old_email, $new_email );
		}

		$result_code = ! empty( $result['success'] )
			? 'success'
			: sanitize_key( (string) ( $result['error'] ?? 'service_unavailable' ) );
		wp_safe_redirect(
			add_query_arg(
				[
					'page' => 'recruitment-settings',
					'applicant_email_result' => $result_code,
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_save_email_settings(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengelola pengaturan email.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_save_email_settings' );

		$smtp_host = sanitize_text_field( wp_unslash( $_POST['smtp_host'] ?? 'smtp.gmail.com' ) );
		if ( is_email( $smtp_host ) ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'section' => 'email', 'save_result' => 'invalid_host' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		$settings = [
			'is_enabled'      => ! empty( $_POST['is_enabled'] ) ? '1' : '0',
			'smtp_host'       => $smtp_host,
			'smtp_port'       => absint( $_POST['smtp_port'] ?? 587 ),
			'smtp_encryption' => sanitize_key( wp_unslash( $_POST['smtp_encryption'] ?? 'tls' ) ),
			'smtp_auth'       => ! empty( $_POST['smtp_auth'] ) ? '1' : '0',
			'smtp_user'       => sanitize_text_field( wp_unslash( $_POST['smtp_user'] ?? '' ) ),
			'smtp_pass'       => (string) wp_unslash( $_POST['smtp_pass'] ?? '' ),
			'from_email'      => sanitize_email( wp_unslash( $_POST['from_email'] ?? '' ) ),
			'from_name'       => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? 'Rekrutmen PT Daya Adicipta Wisesa' ) ),
		];

		if ( '' === $settings['smtp_pass'] ) {
			$existing = (array) get_option( 'recruitment_email_settings', [] );
			$settings['smtp_pass'] = (string) ( $existing['smtp_pass'] ?? '' );
		}

		update_option( 'recruitment_email_settings', $settings, false );
		$saved_settings = (array) get_option( 'recruitment_email_settings', [] );
		$settings_saved = true;
		foreach ( $settings as $key => $value ) {
			if ( ! array_key_exists( $key, $saved_settings ) || (string) $saved_settings[ $key ] !== (string) $value ) {
				$settings_saved = false;
				break;
			}
		}

		$result = $settings_saved ? [ 'updated' => '1' ] : [ 'save_result' => 'failed' ];
		wp_safe_redirect( add_query_arg( array_merge( [ 'page' => 'recruitment-settings', 'section' => 'email' ], $result ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_send_test_email(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengirim email uji coba.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_send_test_email' );

		$recipient = sanitize_email( wp_unslash( $_POST['test_email_recipient'] ?? '' ) );
		if ( ! is_email( $recipient ) ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'section' => 'email', 'test_result' => 'invalid_email' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( '' !== ( new Recruitment_Plugin() )->get_email_configuration_error() ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'section' => 'email', 'test_result' => 'configuration' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		delete_transient( 'daw_last_mail_error' );

		$subject = 'Uji Coba Pengiriman Email Recruitment DAW - Berhasil';
		$message = '<div style="font-family:Arial,sans-serif;padding:24px;border:1px solid #e5e7eb;border-radius:10px;max-width:560px;">'
			. '<h2 style="color:#065f46;margin-top:0;">Konfigurasi Email Berhasil!</h2>'
			. '<p style="color:#374151;line-height:1.6;">Email ini dikirim dari portal <strong>Rekrutmen PT Daya Adicipta Wisesa</strong> untuk memverifikasi bahwa konfigurasi SMTP/API email sistem rekrutmen Anda telah terhubung dan aktif dengan sukses.</p>'
			. '<hr style="border:none;border-top:1px solid #e5e7eb;margin:16px 0;">'
			. '<p style="color:#6b7280;font-size:12px;">Waktu pengiriman: ' . esc_html( current_time( 'mysql' ) ) . ' WIB</p>'
			. '</div>';

		$sent = wp_mail(
			$recipient,
			$subject,
			$message,
			[ 'Content-Type: text/html; charset=UTF-8' ]
		);

		if ( $sent ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'section' => 'email', 'test_result' => 'success' ], admin_url( 'admin.php' ) ) );
		} else {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'section' => 'email', 'test_result' => 'failed' ], admin_url( 'admin.php' ) ) );
		}
		exit;
	}

	public function handle_send_composed_email(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengirim email recruitment.', 'recruitment-plugin' ) );
		}
		check_admin_referer( 'daw_send_composed_email' );

		$recipients_str = sanitize_text_field( wp_unslash( $_POST['to_recipients'] ?? '' ) );
		$cc_email = sanitize_email( wp_unslash( $_POST['cc_email'] ?? '' ) );
		$bcc_email = sanitize_email( wp_unslash( $_POST['bcc_email'] ?? '' ) );
		$subject = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) );
		$message = wp_kses_post( wp_unslash( $_POST['message'] ?? '' ) );

		if ( '' === $subject || '' === $message ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'send_result' => 'empty_fields' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		$recipients = array_filter( array_map( 'trim', explode( ',', $recipients_str ) ) );
		if ( empty( $recipients ) && ! empty( $_POST['selected_recipients'] ) && is_array( $_POST['selected_recipients'] ) ) {
			$recipients = array_filter( array_map( 'sanitize_email', $_POST['selected_recipients'] ) );
		}

		if ( empty( $recipients ) ) {
			wp_safe_redirect( add_query_arg( [ 'page' => 'recruitment-settings', 'send_result' => 'no_recipients' ], admin_url( 'admin.php' ) ) );
			exit;
		}

		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( is_email( $cc_email ) ) {
			$headers[] = 'Cc: ' . $cc_email;
		}
		if ( is_email( $bcc_email ) ) {
			$headers[] = 'Bcc: ' . $bcc_email;
		}

		$html_body = recruitment_build_status_email_html(
			$subject,
			$message,
			'',
			'Status Lamaran',
			'Email ini dikirim oleh Tim Rekrutmen DAW terkait proses seleksi Anda.'
		);

		$sent_count = 0;
		foreach ( $recipients as $recipient ) {
			if ( is_email( $recipient ) ) {
				$sent = wp_mail( $recipient, $subject, $html_body, $headers );
				if ( $sent ) {
					$sent_count++;
				}
			}
		}

		wp_safe_redirect( add_query_arg( [
			'page' => 'recruitment-settings',
			'send_result' => $sent_count > 0 ? 'success' : 'failed',
			'sent_count' => $sent_count,
		], admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_applicant_profile_download(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh profil pelamar.', 'recruitment-plugin' ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$application_id = absint( $_POST['application_id'] ?? 0 );
		check_admin_referer( 'daw_download_applicant_profile_' . $candidate_id );
		$database = new Recruitment_Database();
		$report = $database->get_admin_application_profile( (string) $application_id );
		if ( ! $report || (int) ( $report['application']['applicant_id'] ?? 0 ) !== $candidate_id ) {
			wp_die( esc_html__( 'Lamaran tidak ditemukan atau tidak sesuai dengan pelamar.', 'recruitment-plugin' ) );
		}

		$this->stream_applicant_profile_pdf( $report, 'profil-pelamar-' . $application_id . '.pdf' );
	}

	public function handle_hr_interview_evidence_download(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh bukti wawancara HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$application_id = absint( $_GET['application_id'] ?? 0 );
		if ( $application_id < 1 ) {
			wp_die( esc_html__( 'Lamaran tidak valid untuk diunduh.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
		}
		check_admin_referer( 'daw_download_hr_interview_evidence_' . $application_id );

		$database = new Recruitment_Database();
		$application = null;
		foreach ( $database->get_hr_interview_results() as $row ) {
			if ( (int) ( $row['application_id'] ?? 0 ) === $application_id ) {
				$application = $row;
				break;
			}
		}
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Data wawancara HR tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}
		if ( ! is_array( $application ) ) {
			wp_die( esc_html__( 'Hasil wawancara HR belum tersedia untuk lamaran ini.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$report = $database->get_admin_application_profile( (string) $application_id );
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Profil kandidat tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}
		if ( ! is_array( $report ) ) {
			wp_die( esc_html__( 'Profil kandidat tidak ditemukan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$this->stream_hr_interview_evidence_pdf(
			$application,
			is_array( $report['profile'] ?? null ) ? $report['profile'] : []
		);
	}

	public function handle_user_interview_evidence_download(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh bukti wawancara User.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$application_id = absint( $_GET['application_id'] ?? 0 );
		if ( $application_id < 1 ) {
			wp_die( esc_html__( 'Lamaran tidak valid untuk diunduh.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
		}
		check_admin_referer( 'daw_download_user_interview_evidence_' . $application_id );

		$database = new Recruitment_Database();
		$applications = $database->get_applications();
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Data wawancara User tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}

		$application = null;
		foreach ( $applications as $row ) {
			if ( (int) ( $row['id'] ?? 0 ) === $application_id ) {
				$application = $row;
				break;
			}
		}
		if ( ! is_array( $application ) || '' === trim( (string) ( $application['user_selection_status'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Hasil wawancara User belum tersedia untuk lamaran ini.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$report = $database->get_admin_application_profile( (string) $application_id );
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Profil kandidat tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}
		if ( ! is_array( $report ) ) {
			wp_die( esc_html__( 'Profil kandidat tidak ditemukan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$this->stream_user_interview_evidence_pdf(
			$application,
			is_array( $report['profile'] ?? null ) ? $report['profile'] : []
		);
	}

	private function interview_evidence_photo_data_uri( array $profile ): ?string {
		$profile_details = is_array( $profile['profile_details'] ?? null ) ? $profile['profile_details'] : [];
		$documents = is_array( $profile_details['documents'] ?? null ) ? $profile_details['documents'] : [];
		$profile_photo = $documents['profile_photo'] ?? null;
		if ( ! is_array( $profile_photo ) ) {
			return null;
		}

		$stored_photo = ( new Recruitment_Applicant_Profile() )->get_stored_profile_photo_for_application( $profile_photo );
		if ( ! is_array( $stored_photo ) ) {
			wp_die( esc_html__( 'Foto profil pelamar tidak dapat dibaca atau diverifikasi.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
		}
		$photo_contents = file_get_contents( $stored_photo['tmp_name'] );
		if ( false === $photo_contents || '' === $photo_contents ) {
			wp_die( esc_html__( 'Foto profil pelamar gagal dibaca untuk PDF.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
		}

		return 'data:' . $stored_photo['mime_type'] . ';base64,' . base64_encode( $photo_contents );
	}

	private function stream_user_interview_evidence_pdf( array $application, array $profile ): void {
		if ( ! class_exists( \Dompdf\Dompdf::class ) ) {
			wp_die( esc_html__( 'Pustaka PDF (Dompdf) tidak tersedia.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
		}

		$escape = static function ( $value ): string {
			return htmlspecialchars( is_scalar( $value ) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$display = static function ( $value ) use ( $escape ): string {
			$text = trim( is_scalar( $value ) ? (string) $value : '' );
			return '' !== $text ? $escape( $text ) : '—';
		};

		$application_id = (int) ( $application['id'] ?? 0 );
		$candidate_name = trim( (string) ( $application['applicant_name'] ?? '' ) ) ?: 'Kandidat';
		$photo_data_uri = $this->interview_evidence_photo_data_uri( $profile );
		$initials = function_exists( 'mb_substr' ) ? mb_substr( $candidate_name, 0, 2, 'UTF-8' ) : substr( $candidate_name, 0, 2 );
		$photo_html = null !== $photo_data_uri
			? '<img class="profile-photo" src="' . $photo_data_uri . '" alt="' . $escape( $candidate_name ) . '">'
			: '<span class="profile-photo-fallback">' . $escape( strtoupper( $initials ) ) . '</span>';
		$position = (string) ( $application['title'] ?? '' );
		$department = trim( (string) ( $application['assigned_department'] ?? '' ) );
		if ( '' === $department ) {
			$department = (string) ( $application['department'] ?? '' );
		}
		$date = (string) ( $application['user_interview_date'] ?? '' );
		$scheduled_date = (string) ( $application['user_scheduled_interview_date'] ?? '' );
		if ( '' !== $scheduled_date ) {
			$date = $scheduled_date;
		}
		$time = trim( (string) ( $application['user_scheduled_interview_time'] ?? '' ) );
		$end_time = trim( (string) ( $application['user_scheduled_interview_end_time'] ?? '' ) );
		if ( '' !== $end_time ) {
			$time .= ( '' !== $time ? '–' : '' ) . $end_time;
		}
		$method = strtoupper( trim( (string) ( $application['user_scheduled_interview_method'] ?? '' ) ) );
		$method = 'ONLINE' === $method ? 'Online' : ( 'OFFLINE' === $method ? 'Tatap muka' : '' );
		$interview_location = trim( (string) ( $application['user_scheduled_interview_location'] ?? '' ) );
		$interviewer = trim( (string) ( $application['user_interviewer'] ?? '' ) );
		if ( '' === $interviewer ) {
			$interviewer = trim( (string) ( $application['user_scheduled_interviewer'] ?? '' ) );
		}

		$aspect_ratings = json_decode( (string) ( $application['user_aspect_ratings_json'] ?? '' ), true );
		$aspect_ratings = is_array( $aspect_ratings ) ? $aspect_ratings : [];
		$aspect_rows = '';
		$aspect_entries = [];
		foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) {
			$aspect_entries[] = [
				'label' => $label,
				'rating' => $aspect_ratings[ $key ] ?? '—',
			];
		}
		foreach ( array_chunk( $aspect_entries, 2 ) as $pair ) {
			$first = $pair[0] ?? [];
			$second = $pair[1] ?? [];
			$aspect_rows .= '<tr><th>' . $escape( $first['label'] ?? '' ) . '</th><td>' . $display( $first['rating'] ?? '' ) . '</td>'
				. '<th>' . $escape( $second['label'] ?? '' ) . '</th><td>' . $display( $second['rating'] ?? '' ) . '</td></tr>';
		}

		$hr_result = strtoupper( trim( (string) ( $application['hr_result'] ?? $application['hr_interview_result'] ?? '' ) ) );
		$hr_result = 'LOLOS' === $hr_result ? 'Lolos' : ( 'TIDAK_LOLOS' === $hr_result ? 'Tidak Lolos' : $hr_result );
		$hr_rating = (string) ( $application['hr_interview_rating'] ?? '' );
		$final_decision = strtoupper( trim( (string) ( $application['hr_final_decision'] ?? $application['final_status'] ?? '' ) ) );
		$final_decision = in_array( $final_decision, [ 'DITERIMA', 'ACCEPTED', 'LOLOS' ], true )
			? 'Diterima'
			: ( in_array( $final_decision, [ 'DITOLAK', 'REJECTED', 'TIDAK_LOLOS', 'TIDAK DITERIMA' ], true ) ? 'Tidak Diterima' : 'Menunggu Keputusan' );
		$notes = (string) ( $application['user_interview_notes'] ?? '' );
		$notes_html = '' !== trim( $notes ) ? nl2br( $escape( $notes ) ) : 'Tidak ada catatan wawancara.';
		$score = $application['user_score'] ?? '';
		$score_display = is_numeric( $score ) ? $escape( rtrim( rtrim( number_format( (float) $score, 2, '.', '' ), '0' ), '.' ) . '/100' ) : '—';

		$html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
			@page { size: A4 portrait; margin: 22px 26px; }
			body { color: #1e293b; font-family: Helvetica, Arial, sans-serif; font-size: 9px; line-height: 1.35; margin: 0; }
			.header { border-bottom: 2px solid #c8102e; margin-bottom: 10px; padding-bottom: 7px; }
			.header-table, .data, .score { border-collapse: collapse; width: 100%; }
			.header-table td { vertical-align: middle; }
			.company { color: #c8102e; font-size: 13px; font-weight: bold; }
			.subtitle { color: #64748b; font-size: 8px; margin-top: 2px; }
			.title { color: #0f172a; font-size: 12px; font-weight: bold; text-align: right; text-transform: uppercase; }
			.section { border-left: 3px solid #c8102e; color: #0f172a; font-size: 9px; font-weight: bold; margin: 9px 0 5px; padding-left: 6px; text-transform: uppercase; }
			.data { margin-bottom: 6px; }
			.data th, .data td { border: 1px solid #d7dce3; padding: 4px 5px; text-align: left; vertical-align: top; }
			.data th { background: #f1f5f9; color: #475569; font-size: 8px; width: 17%; }
			.data td { width: 33%; }
			.profile-photo { border: 1px solid #d7dce3; height: 42px; margin-right: 5px; object-fit: cover; vertical-align: middle; width: 34px; }
			.profile-photo-fallback { background: #f1f5f9; border: 1px solid #d7dce3; color: #64748b; display: inline-block; font-size: 8px; font-weight: bold; height: 42px; line-height: 42px; margin-right: 5px; text-align: center; vertical-align: middle; width: 34px; }
			.score { margin: 5px 0 7px; }
			.score td { background: #f8fafc; border: 1px solid #d7dce3; padding: 6px; text-align: center; }
			.score-label { color: #64748b; display: block; font-size: 7px; margin-bottom: 2px; text-transform: uppercase; }
			.score-value { color: #0f172a; font-size: 11px; font-weight: bold; }
			.notes { border: 1px solid #d7dce3; min-height: 28px; padding: 6px; white-space: normal; }
			.signatures { border-collapse: collapse; margin-top: 18px; width: 100%; }
			.signatures td { padding: 0 10px; text-align: center; width: 50%; }
			.signature-space { height: 34px; }
			.footer { border-top: 1px solid #d7dce3; color: #64748b; font-size: 7px; margin-top: 10px; padding-top: 5px; text-align: center; }
		</style></head><body>
			<div class="header"><table class="header-table"><tr>
				<td><div class="company">PT DAYA ADICIPTA WISESA</div><div class="subtitle">Human Resources · Talent Acquisition &amp; Recruitment</div></td>
				<td class="title">Bukti Hasil Wawancara User</td>
			</tr></table></div>
			<div class="section">Identitas Kandidat</div>
			<table class="data"><tr><th>Nama</th><td>' . $photo_html . '<strong>' . $escape( $candidate_name ) . '</strong></td><th>No. Lamaran</th><td>' . $escape( (string) $application_id ) . '</td></tr>
				<tr><th>Posisi</th><td>' . $display( $position ) . '</td><th>Departemen</th><td>' . $display( $department ) . '</td></tr>
				<tr><th>Dealer / Lokasi</th><td>' . $display( (string) ( $application['dealer'] ?? '' ) . ( '' !== trim( (string) ( $application['location'] ?? '' ) ) ? ' / ' . (string) $application['location'] : '' ) ) . '</td><th>Hasil HR</th><td>' . $display( $hr_result ) . ( '' !== trim( $hr_rating ) ? ' · ' . $display( $hr_rating ) : '' ) . '</td></tr></table>
			<div class="section">Ringkasan Wawancara User</div>
			<table class="data"><tr><th>Tanggal</th><td>' . $display( $date ) . '</td><th>Waktu</th><td>' . $display( $time ) . '</td></tr>
				<tr><th>Pewawancara</th><td>' . $display( $interviewer ) . '</td><th>Metode</th><td>' . $display( $method ) . '</td></tr>
				<tr><th>Lokasi / Platform</th><td>' . $display( $interview_location ) . '</td><th>Status</th><td>' . $display( $application['user_selection_status'] ?? '' ) . '</td></tr></table>
			<table class="score"><tr><td><span class="score-label">Skor Wawancara</span><span class="score-value">' . $score_display . '</span></td>
				<td><span class="score-label">Rekomendasi User</span><span class="score-value">' . $display( $application['user_recommendation'] ?? '' ) . '</span></td>
				<td><span class="score-label">Keputusan Final HR</span><span class="score-value">' . $escape( $final_decision ) . '</span></td></tr></table>
			<div class="section">Penilaian Aspek</div>
			<table class="data">' . $aspect_rows . '</table>
			<div class="section">Catatan Wawancara</div><div class="notes">' . $notes_html . '</div>
			<table class="signatures"><tr><td><div>Perwakilan User / Departemen</div><div class="signature-space"></div><strong>' . $display( $interviewer ) . '</strong></td>
				<td><div>HR Recruitment</div><div class="signature-space"></div><strong>PT Daya Adicipta Wisesa</strong></td></tr></table>
			<div class="footer">Dokumen otomatis dari Sistem Career DAW · Bersifat rahasia (Confidential) · Dicetak ' . $escape( date_i18n( 'd-m-Y' ) ) . '</div>
		</body></html>';

		$options = new \Dompdf\Options();
		$options->set( 'isHtml5ParserEnabled', true );
		$options->set( 'isRemoteEnabled', false );
		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();
		$filename = sanitize_file_name( 'bukti-wawancara-user-' . $application_id . '-' . $candidate_name . '.pdf' );
		nocache_headers();
		$dompdf->stream( $filename, [ 'Attachment' => true ] );
		exit;
	}

	private function stream_hr_interview_evidence_pdf( array $application, array $profile ): void {
		if ( ! class_exists( \Dompdf\Dompdf::class ) ) {
			wp_die( esc_html__( 'Pustaka PDF (Dompdf) tidak tersedia.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
		}

		$escape = static function ( $value ): string {
			return htmlspecialchars( is_scalar( $value ) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$display = static function ( $value ) use ( $escape ): string {
			$text = trim( is_scalar( $value ) ? (string) $value : '' );
			return '' !== $text ? $escape( $text ) : '—';
		};

		$application_id = absint( $application['application_id'] ?? 0 );
		$candidate_name = trim( (string) ( $application['candidate_name'] ?? $profile['name'] ?? '' ) ) ?: 'Kandidat';
		$photo_data_uri = $this->interview_evidence_photo_data_uri( $profile );
		$initials = function_exists( 'mb_substr' ) ? mb_substr( $candidate_name, 0, 2, 'UTF-8' ) : substr( $candidate_name, 0, 2 );
		$photo_html = null !== $photo_data_uri
			? '<img class="profile-photo" src="' . $photo_data_uri . '" alt="' . $escape( $candidate_name ) . '">'
			: '<span class="profile-photo-fallback">' . $escape( strtoupper( $initials ) ) . '</span>';

		$ratings = json_decode( (string) ( $application['hr_aspect_ratings_json'] ?? '' ), true );
		$ratings = is_array( $ratings ) ? $ratings : [];
		$normalized_ratings = Recruitment_Database::normalize_interview_aspect_ratings( $ratings );
		$aspect_rows = '';
		$aspect_entries = [];
		foreach ( Recruitment_Database::INTERVIEW_ASPECTS as $key => $label ) {
			$aspect_entries[] = [ 'label' => $label, 'rating' => $ratings[ $key ] ?? '—' ];
		}
		foreach ( array_chunk( $aspect_entries, 2 ) as $pair ) {
			$first = $pair[0] ?? [];
			$second = $pair[1] ?? [];
			$aspect_rows .= '<tr><th>' . $escape( $first['label'] ?? '' ) . '</th><td>' . $display( $first['rating'] ?? '' ) . '</td>'
				. '<th>' . $escape( $second['label'] ?? '' ) . '</th><td>' . $display( $second['rating'] ?? '' ) . '</td></tr>';
		}

		$result = strtoupper( trim( (string) ( $application['hr_interview_result'] ?? '' ) ) );
		$result = 'LOLOS' === $result ? 'Lolos' : ( 'TIDAK_LOLOS' === $result ? 'Tidak Lolos' : $result );
		$score = is_array( $normalized_ratings ) ? $escape( (string) $normalized_ratings['total_score'] . '/100' ) : '—';
		$position = (string) ( $application['position'] ?? '' );
		$department = trim( (string) ( $application['assigned_department'] ?? '' ) );
		if ( '' === $department ) {
			$department = (string) ( $application['department'] ?? '' );
		}
		$interviewer = trim( (string) ( $application['hr_interviewer'] ?? '' ) );
		$date = (string) ( $application['hr_interview_date'] ?? '' );
		$notes = (string) ( $application['hr_interview_notes'] ?? '' );
		$department_notes = (string) ( $application['hr_department_notes'] ?? '' );
		$notes_html = '' !== trim( $notes ) ? nl2br( $escape( $notes ) ) : 'Tidak ada catatan wawancara.';
		$department_notes_html = '' !== trim( $department_notes ) ? nl2br( $escape( $department_notes ) ) : '—';
		$filename = sanitize_file_name( 'bukti-wawancara-hr-' . $application_id . '-' . $candidate_name . '.pdf' );

		$html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
			@page { size: A4 portrait; margin: 22px 26px; }
			body { color: #1e293b; font-family: Helvetica, Arial, sans-serif; font-size: 9px; line-height: 1.35; margin: 0; }
			.header { border-bottom: 2px solid #c8102e; margin-bottom: 10px; padding-bottom: 7px; }
			.header-table, .data, .score, .signatures { border-collapse: collapse; width: 100%; }
			.header-table td { vertical-align: middle; }
			.company { color: #c8102e; font-size: 13px; font-weight: bold; }
			.subtitle { color: #64748b; font-size: 8px; margin-top: 2px; }
			.title { color: #0f172a; font-size: 12px; font-weight: bold; text-align: right; text-transform: uppercase; }
			.section { border-left: 3px solid #c8102e; color: #0f172a; font-size: 9px; font-weight: bold; margin: 9px 0 5px; padding-left: 6px; text-transform: uppercase; }
			.data { margin-bottom: 6px; }
			.data th, .data td { border: 1px solid #d7dce3; padding: 4px 5px; text-align: left; vertical-align: middle; }
			.data th { background: #f1f5f9; color: #475569; font-size: 8px; width: 17%; }
			.data td { width: 33%; }
			.profile-photo { border: 1px solid #d7dce3; height: 42px; margin-right: 5px; object-fit: cover; vertical-align: middle; width: 34px; }
			.profile-photo-fallback { background: #f1f5f9; border: 1px solid #d7dce3; color: #64748b; display: inline-block; font-size: 8px; font-weight: bold; height: 42px; line-height: 42px; margin-right: 5px; text-align: center; vertical-align: middle; width: 34px; }
			.score { margin: 5px 0 7px; }
			.score td { background: #f8fafc; border: 1px solid #d7dce3; padding: 6px; text-align: center; }
			.score-label { color: #64748b; display: block; font-size: 7px; margin-bottom: 2px; text-transform: uppercase; }
			.score-value { color: #0f172a; font-size: 11px; font-weight: bold; }
			.notes { border: 1px solid #d7dce3; min-height: 28px; padding: 6px; white-space: normal; }
			.signatures { margin-top: 16px; }
			.signatures td { padding: 0 10px; text-align: center; width: 50%; }
			.signature-space { height: 30px; }
			.footer { border-top: 1px solid #d7dce3; color: #64748b; font-size: 7px; margin-top: 10px; padding-top: 5px; text-align: center; }
		</style></head><body>
			<div class="header"><table class="header-table"><tr>
				<td><div class="company">PT DAYA ADICIPTA WISESA</div><div class="subtitle">Human Resources · Talent Acquisition &amp; Recruitment</div></td>
				<td class="title">Bukti Hasil Wawancara HR</td>
			</tr></table></div>
			<div class="section">Identitas Kandidat</div>
			<table class="data"><tr><th>Nama</th><td>' . $photo_html . '<strong>' . $escape( $candidate_name ) . '</strong></td><th>No. Lamaran</th><td>' . $escape( (string) $application_id ) . '</td></tr>
				<tr><th>Posisi</th><td>' . $display( $position ) . '</td><th>Departemen</th><td>' . $display( $department ) . '</td></tr>
				<tr><th>Dealer / Lokasi</th><td>' . $display( (string) ( $application['dealer'] ?? '' ) . ( '' !== trim( (string) ( $application['location'] ?? '' ) ) ? ' / ' . (string) $application['location'] : '' ) ) . '</td><th>Tanggal</th><td>' . $display( $date ) . '</td></tr></table>
			<div class="section">Ringkasan Wawancara HR</div>
			<table class="data"><tr><th>Pewawancara</th><td>' . $display( $interviewer ) . '</td><th>Keputusan HR</th><td>' . $display( $result ) . '</td></tr>
				<tr><th>Penilaian</th><td>' . $display( $application['hr_interview_rating'] ?? '' ) . '</td><th>Departemen Tujuan</th><td>' . $display( $department ) . '</td></tr></table>
			<table class="score"><tr><td><span class="score-label">Skor Wawancara HR</span><span class="score-value">' . $score . '</span></td>
				<td><span class="score-label">Rekomendasi HR</span><span class="score-value">' . $display( $application['hr_interview_recommendation'] ?? '' ) . '</span></td></tr></table>
			<div class="section">Penilaian Aspek</div><table class="data">' . $aspect_rows . '</table>
			<div class="section">Catatan Wawancara</div><div class="notes">' . $notes_html . '</div>
			<div class="section">Catatan Penempatan</div><div class="notes">' . $department_notes_html . '</div>
			<table class="signatures"><tr><td><div>HR Recruitment</div><div class="signature-space"></div><strong>' . $display( $interviewer ) . '</strong></td>
				<td><div>PT Daya Adicipta Wisesa</div><div class="signature-space"></div><strong>Human Resources</strong></td></tr></table>
			<div class="footer">Dokumen otomatis dari Sistem Career DAW · Bersifat rahasia (Confidential) · Dicetak ' . $escape( date_i18n( 'd-m-Y' ) ) . '</div>
		</body></html>';

		$options = new \Dompdf\Options();
		$options->set( 'isHtml5ParserEnabled', true );
		$options->set( 'isRemoteEnabled', false );
		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();
		nocache_headers();
		$dompdf->stream( $filename, [ 'Attachment' => true ] );
		exit;
	}

	public function handle_download_offline_psychotest_analysis(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh laporan psikotes offline.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? $_GET['candidate_id'] ?? 0 );
		$application_id = absint( $_POST['application_id'] ?? $_GET['application_id'] ?? 0 );
		check_admin_referer( 'daw_download_offline_psychotest_analysis_' . $candidate_id );

		$database = new Recruitment_Database();
		if ( $application_id < 1 ) {
			wp_die( esc_html__( 'Pilih lamaran tertentu sebelum mengunduh laporan psikotes offline.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
		}
		$report = $database->get_admin_application_profile( (string) $application_id );
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Data lamaran tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}
		$profile = $database->get_admin_applicant( (string) $candidate_id );
		$resolved_candidate_id = absint( $profile['profile_id'] ?? 0 );
		if (
			! is_array( $report )
			|| ! is_array( $profile )
			|| $resolved_candidate_id < 1
			|| $resolved_candidate_id !== absint( $report['application']['candidate_id'] ?? 0 )
		) {
			wp_die( esc_html__( 'Kandidat tidak cocok dengan lamaran laporan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		if ( ! is_array( $profile ) || empty( $profile['name'] ) ) {
			wp_die( esc_html__( 'Data kandidat tidak ditemukan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$offline_score = $database->get_offline_psychotest_score( $resolved_candidate_id, $application_id );
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Nilai psikotes offline tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}

		if ( empty( $offline_score ) || empty( $offline_score['score_total'] ) ) {
			wp_die( esc_html__( 'Nilai psikotes offline belum lengkap untuk di-generate.', 'recruitment-plugin' ), '', [ 'response' => 400 ] );
		}

		$this->stream_offline_psychotest_analysis_pdf( $profile, $report, $offline_score );
	}

	private function stream_offline_psychotest_analysis_pdf( array $profile, ?array $report, array $score ): void {
		if ( ! class_exists( \Dompdf\Dompdf::class ) ) {
			wp_die( esc_html__( 'Pustaka PDF (Dompdf) tidak tersedia.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
		}

		$escape = static function ( $val ): string {
			return htmlspecialchars( is_scalar( $val ) ? (string) $val : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};

		$candidate_name = (string) ( $profile['name'] ?? 'Kandidat' );
		$application = is_array( $report['application'] ?? null ) ? $report['application'] : [];
		$job_title = (string) ( $application['position'] ?? $application['job_title'] ?? 'Posisi Rekrutmen' );
		$department = (string) ( $application['department'] ?? 'PT Daya Adicipta Wisesa' );
		$code = (string) ( $application['code'] ?? ( 'DAW-' . date( 'Y' ) . '-' . str_pad( (string) ( $profile['profile_id'] ?? 1 ), 3, '0', STR_PAD_LEFT ) ) );
		$test_date = (string) ( $score['test_date'] ?: date( 'd-m-Y' ) );
		$evaluator = (string) ( $score['evaluator'] ?: 'HR Recruitment DAW' );
		$rec = (string) ( $score['recommendation'] ?: 'Dipertimbangkan' );
		$rec_bg = 'Disarankan' === $rec ? '#059669' : ( 'Tidak Disarankan' === $rec ? '#dc2626' : '#d97706' );
		$notes = (string) ( $score['notes'] ?: 'Kandidat telah menyelesaikan seluruh rangkaian tes psikotes offline sesuai dengan standar evaluasi rekrutmen PT Daya Adicipta Wisesa.' );

		$html = '<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
	@page { margin: 28px 32px 32px; size: A4 portrait; }
	body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.5; margin: 0; padding: 0; }
	.header-table { width: 100%; border-bottom: 2px solid #c8102e; padding-bottom: 12px; margin-bottom: 18px; }
	.company-title { font-size: 17px; font-weight: bold; color: #c8102e; letter-spacing: 0.5px; }
	.company-subtitle { font-size: 10px; color: #64748b; margin-top: 2px; }
	.doc-title { font-size: 14px; font-weight: bold; color: #0f172a; text-align: right; text-transform: uppercase; }
	.doc-sub { font-size: 10px; color: #64748b; text-align: right; }
	.section-title { font-size: 12px; font-weight: bold; color: #0f172a; border-left: 4px solid #c8102e; padding-left: 8px; margin: 16px 0 10px; text-transform: uppercase; }
	.info-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 11px; }
	.info-table td { padding: 5px 8px; border: 1px solid #e2e8f0; }
	.info-table td.label { width: 25%; background: #f8fafc; font-weight: bold; color: #475569; }
	.score-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 14px; margin-bottom: 16px; }
	.score-grid { width: 100%; border-collapse: collapse; }
	.score-grid td { text-align: center; padding: 8px 4px; }
	.score-label { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: bold; display: block; margin-bottom: 4px; }
	.score-val { font-size: 20px; font-weight: bold; color: #0f172a; }
	.score-total { color: #c8102e; font-size: 24px; font-weight: bold; }
	.rec-badge { display: inline-block; padding: 4px 12px; border-radius: 12px; color: #fff; font-weight: bold; font-size: 11px; }
	.notes-box { background: #fdfdfd; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; font-size: 11px; color: #334155; line-height: 1.6; margin-bottom: 20px; }
	.signature-table { width: 100%; margin-top: 30px; }
	.footer { margin-top: 30px; border-top: 1px solid #e2e8f0; padding-top: 8px; font-size: 9px; color: #94a3b8; text-align: center; }
</style>
</head>
<body>
	<table class="header-table">
		<tr>
			<td style="vertical-align: middle;">
				<div class="company-title">PT DAYA ADICIPTA WISESA</div>
				<div class="company-subtitle">Divisi Human Resources &bull; Talent Acquisition &amp; Recruitment Management</div>
			</td>
			<td style="vertical-align: middle;">
				<div class="doc-title">Hasil Analisa Psikotes</div>
				<div class="doc-sub">Pelaksanaan Tes Offline / Evaluasi Tatap Muka</div>
			</td>
		</tr>
	</table>

	<div class="section-title">I. Identitas Kandidat</div>
	<table class="info-table">
		<tr>
			<td class="label">Nama Lengkap</td>
			<td><strong>\' . $escape( $candidate_name ) . \'</strong></td>
			<td class="label">Kode Kandidat</td>
			<td>\' . $escape( $code ) . \'</td>
		</tr>
		<tr>
			<td class="label">Posisi yang Dilamar</td>
			<td>\' . $escape( $job_title ) . \'</td>
			<td class="label">Departemen</td>
			<td>\' . $escape( $department ) . \'</td>
		</tr>
		<tr>
			<td class="label">Tanggal Pelaksanaan</td>
			<td>\' . $escape( $test_date ) . \'</td>
			<td class="label">Evaluator HR</td>
			<td>\' . $escape( $evaluator ) . \'</td>
		</tr>
	</table>

	<div class="section-title">II. Ringkasan Skor &amp; Rekomendasi HR</div>
	<div class="score-card">
		<table class="score-grid">
			<tr>
				<td style="width: 25%; border-right: 1px solid #cbd5e1;">
					<span class="score-label">Skor Total Psikotes</span>
					<span class="score-total">\' . $escape( (string) $score[\'score_total\'] ) . \'</span>
				</td>
				<td style="width: 20%; border-right: 1px solid #cbd5e1;">
					<span class="score-label">Nilai IQ (TIKI)</span>
					<span class="score-val">\' . $escape( (string) ( $score[\'score_iq\'] ?: \'—\' ) ) . \'</span>
				</td>
				<td style="width: 20%; border-right: 1px solid #cbd5e1;">
					<span class="score-label">Nilai Pauli</span>
					<span class="score-val">\' . $escape( (string) ( $score[\'score_pauli\'] ?: \'—\' ) ) . \'</span>
				</td>
				<td style="width: 15%; border-right: 1px solid #cbd5e1;">
					<span class="score-label">Tipe DISC</span>
					<span class="score-val" style="font-size: 14px;">\' . $escape( (string) ( $score[\'score_disc\'] ?: \'—\' ) ) . \'</span>
				</td>
				<td style="width: 20%;">
					<span class="score-label">Rekomendasi</span>
					<div class="rec-badge" style="background: \' . $rec_bg . \';">\' . $escape( $rec ) . \'</div>
				</td>
			</tr>
		</table>
	</div>

	<div class="section-title">III. Detail Evaluasi Subtes Psikotes</div>
	<table class="info-table">
		<tr>
			<td class="label" style="width: 30%;">Tes IQ / TIKI</td>
			<td>Kemampuan intelektual umum, penalaran analitis, logika berhitung, dan pemahaman abstraksi spasial. Hasil: <strong>\' . $escape( (string) ( $score[\'score_iq\'] ?: \'Tercapai\' ) ) . \'</strong>.</td>
		</tr>
		<tr>
			<td class="label">Tes Ketelitian Pauli</td>
			<td>Ketahanan kerja di bawah tekanan, kestabilan grafik konsentrasi, ketelitian, dan kecepatan kalkulasi ritmik. Hasil: <strong>\' . $escape( (string) ( $score[\'score_pauli\'] ?: \'Memenuhi standar\' ) ) . \'</strong>.</td>
		</tr>
		<tr>
			<td class="label">Profil Perilaku DISC</td>
			<td>Pola komunikasi dan respon kerja dalam lingkungan organisasi: <strong>\' . $escape( (string) ( $score[\'score_disc\'] ?: \'Tidak ada\' ) ) . \'</strong>.</td>
		</tr>
		<tr>
			<td class="label">PAPI Kostick (Karakter Kerja)</td>
			<td>\' . $escape( (string) ( $score[\'score_papi\'] ?: \'Preferensi peran dan dinamika kepemimpinan kerja selaras dengan kriteria posisi yang dilamar.\' ) ) . \'</td>
		</tr>
	</table>

	<div class="section-title">IV. Catatan &amp; Evaluasi Kualitatif HR</div>
	<div class="notes-box">\' . nl2br( $escape( $notes ) ) . \'</div>

	<table class="signature-table">
		<tr>
			<td style="width: 50%;"></td>
			<td style="width: 50%; text-align: center;">
				<div>Manado, \' . $escape( $test_date ) . \'</div>
				<div style="margin-top: 4px; font-weight: bold;">Tim Rekrutmen PT Daya Adicipta Wisesa</div>
				<div style="height: 60px;"></div>
				<div style="font-weight: bold; text-decoration: underline;">\' . $escape( $evaluator ) . \'</div>
				<div style="color: #64748b; font-size: 10px;">HR Recruitment Specialist</div>
			</td>
		</tr>
	</table>

	<div class="footer">
		Dokumen ini dibuat otomatis melalui Sistem Career DAW &bull; PT Daya Adicipta Wisesa &bull; Bersifat Rahasia (Confidential)
	</div>
</body>
</html>';

		$options = new \Dompdf\Options();
		$options->set( 'isHtml5ParserEnabled', true );
		$options->set( 'isRemoteEnabled', false );
		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();

		$safe_name = sanitize_file_name( 'analisa-psikotes-offline-' . $candidate_name . '-' . $code . '.pdf' );
		$dompdf->stream( $safe_name, [ 'Attachment' => true ] );
		exit;
	}

	public function handle_download_assessment_report(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh laporan asesmen. Fitur ini hanya dapat diakses oleh HR.', 'recruitment-plugin' ), '', [ 'response' => 403 ] );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? $_GET['candidate_id'] ?? 0 );
		$application_id = absint( $_POST['application_id'] ?? $_GET['application_id'] ?? 0 );
		check_admin_referer( 'daw_download_assessment_report_' . $candidate_id );

		$database = new Recruitment_Database();
		if ( $application_id < 1 ) {
			$candidate_apps = $database->get_applicant_applications( (string) $candidate_id );
			if ( $database->has_error() ) {
				wp_die( esc_html__( 'Daftar lamaran kandidat tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
			}
			$psychotest_apps = array_values(
				array_filter(
					$candidate_apps,
					static fn ( array $application ): bool => 'PSIKOTES' === strtoupper( (string) ( $application['status'] ?? '' ) )
				)
			);
			$candidate_apps = 1 === count( $psychotest_apps ) ? $psychotest_apps : $candidate_apps;
			if ( 1 !== count( $candidate_apps ) ) {
				wp_die( esc_html__( 'Pilih lamaran tertentu sebelum mengunduh laporan asesmen.', 'recruitment-plugin' ), '', [ 'response' => 409 ] );
			}
			$application_id = absint( $candidate_apps[0]['id'] ?? 0 );
			if ( $application_id < 1 ) {
				wp_die( esc_html__( 'Lamaran untuk laporan asesmen tidak valid.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
			}
		}
		$report = $application_id > 0 ? $database->get_admin_application_profile( (string) $application_id ) : null;
		if ( $database->has_error() ) {
			wp_die( esc_html__( 'Data lamaran tidak dapat dibaca dari Oracle.', 'recruitment-plugin' ), '', [ 'response' => 503 ] );
		}
		$resolved_kandidat_id = absint( $report['application']['candidate_id'] ?? 0 );
		if ( ! is_array( $report ) || $resolved_kandidat_id < 1 || $resolved_kandidat_id !== $candidate_id ) {
			wp_die( esc_html__( 'Kandidat tidak cocok dengan lamaran laporan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}
		$profile = $database->get_admin_applicant( (string) ( $resolved_kandidat_id > 0 ? $resolved_kandidat_id : $candidate_id ) );

		if ( ( ! is_array( $profile ) || empty( $profile['name'] ) ) && ! empty( $report['profile']['name'] ) ) {
			$profile = $report['profile'];
			$profile['profile_id'] = $resolved_kandidat_id > 0 ? $resolved_kandidat_id : $candidate_id;
		}

		if ( ! is_array( $profile ) || empty( $profile['name'] ) ) {
			wp_die( esc_html__( 'Data kandidat tidak ditemukan.', 'recruitment-plugin' ), '', [ 'response' => 404 ] );
		}

		$score_target_id = absint( $profile['profile_id'] ?? $resolved_kandidat_id ?: $candidate_id );
		$breakdown = $database->get_candidate_psychotest_score_breakdown( $score_target_id, $application_id );
		if ( empty( $breakdown['has_data'] ) ) {
			wp_die(
				esc_html__( 'Belum ada hasil psikotes yang terhubung ke lamaran ini. Data lama tanpa ID lamaran tidak dapat dimasukkan karena pemiliknya tidak bisa dipastikan.', 'recruitment-plugin' ),
				'',
				[ 'response' => 409 ]
			);
		}

		require_once __DIR__ . '/../services/class-assessment-report-generator.php';
		$generator = new Recruitment_Assessment_Report_Generator();
		$generator->stream_pdf( $profile, $report, $breakdown );
	}

	public function handle_department_profile_download(): void {
		if ( ! current_user_can( 'manage_user_department' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh profil pelamar.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_GET['application_id'] ?? 0 );
		$account_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
		check_admin_referer( 'daw_download_department_profile_' . $application_id );
		$report = ( new Recruitment_Database() )->get_user_department_candidate_detail( (string) $application_id, $account_id );
		if ( ! $report ) {
			wp_die( esc_html__( 'Profil tidak ditemukan atau lamaran ini tidak ditugaskan kepada akun Anda.', 'recruitment-plugin' ) );
		}

		$this->stream_applicant_profile_pdf( $report, 'profil-pelamar-' . $application_id . '.pdf', true );
	}

	public function handle_department_document_download(): void {
		if ( ! current_user_can( 'manage_user_department' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengunduh dokumen pelamar.', 'recruitment-plugin' ) );
		}

		$application_id = absint( $_GET['application_id'] ?? 0 );
		$field_key = isset( $_GET['field_key'] ) && is_scalar( $_GET['field_key'] )
			? sanitize_text_field( wp_unslash( (string) $_GET['field_key'] ) )
			: '';
		check_admin_referer( 'daw_download_department_document_' . $application_id . '_' . $field_key );
		$account_id = absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) );
		$document = ( new Recruitment_Database() )->get_user_department_application_document( (string) $application_id, $account_id, $field_key );
		if ( ! $document || '' === $document['file_content'] ) {
			wp_die( esc_html__( 'Dokumen tidak ditemukan atau lamaran ini tidak ditugaskan kepada akun Anda.', 'recruitment-plugin' ) );
		}

		$allowed_mime_types = [
			'application/pdf',
			'application/msword',
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'image/jpeg',
			'image/png',
		];
		$content = $document['file_content'];
		$mime_type = (string) $document['mime_type'];
		$file_info = finfo_open( FILEINFO_MIME_TYPE );
		if (
			! $file_info
			|| ! in_array( $mime_type, $allowed_mime_types, true )
			|| finfo_buffer( $file_info, $content ) !== $mime_type
			|| 0 === strlen( $content )
			|| 5242880 < strlen( $content )
		) {
			if ( $file_info ) {
				finfo_close( $file_info );
			}
			wp_die( esc_html__( 'Format atau ukuran dokumen tidak valid.', 'recruitment-plugin' ) );
		}
		finfo_close( $file_info );

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $mime_type );
		header( 'Content-Length: ' . strlen( $content ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', sanitize_file_name( $document['file_name'] ) ) . '"' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		echo $content;
		exit;
	}

	/**
	 * @param array<string, mixed> $report
	 */
	private function stream_applicant_profile_pdf( array $report, string $filename, bool $department_scope = false ): void {
		if ( ! class_exists( \Dompdf\Dompdf::class ) ) {
			wp_die( esc_html__( 'PDF belum dapat dibuat karena pustaka PDF tidak tersedia.', 'recruitment-plugin' ) );
		}

		$application = is_array( $report['application'] ?? null ) ? $report['application'] : [];
		$profile = is_array( $report['profile'] ?? null ) ? $report['profile'] : [];
		$details = is_array( $profile['profile_details'] ?? null ) ? $profile['profile_details'] : [];
		$profile_documents = is_array( $details['documents'] ?? null ) ? $details['documents'] : [];
		$escape = static function ( $value ): string {
			return htmlspecialchars( is_scalar( $value ) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$photo_html = '';
		$profile_photo = $profile_documents['profile_photo'] ?? null;
		if ( is_array( $profile_photo ) ) {
			$photo_path = ( new Recruitment_Applicant_Profile() )->document_path( $profile_photo );
			$photo_mime = (string) ( $profile_photo['mime_type'] ?? '' );
			if ( null === $photo_path || ! is_file( $photo_path ) || ! is_readable( $photo_path )
				|| ! in_array( $photo_mime, [ 'image/jpeg', 'image/png' ], true ) ) {
				wp_die( esc_html__( 'Foto profil pelamar tidak dapat dibaca untuk dimasukkan ke PDF.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
			}

			$file_info = finfo_open( FILEINFO_MIME_TYPE );
			if ( false === $file_info ) {
				wp_die( esc_html__( 'Foto profil pelamar tidak dapat diverifikasi.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
			}
			$actual_mime = finfo_file( $file_info, $photo_path );
			finfo_close( $file_info );
			$photo_contents = file_get_contents( $photo_path );
			if ( $actual_mime !== $photo_mime || false === $photo_contents || '' === $photo_contents ) {
				wp_die( esc_html__( 'Foto profil pelamar tidak valid atau gagal dibaca.', 'recruitment-plugin' ), '', [ 'response' => 500 ] );
			}

			$photo_data = base64_encode( $photo_contents );
			$photo_html = '<div class="profile-photo"><img src="data:' . $photo_mime . ';base64,' . $photo_data . '" alt="' . $escape( $profile['name'] ?? 'Foto Profil' ) . '"></div>';
		}
		$rows = static function ( array $values ) use ( $escape ): string {
			$html = '';
			foreach ( $values as $label => $value ) {
				$html .= '<tr><th>' . $escape( $label ) . '</th><td>' . ( '' !== (string) $value ? nl2br( $escape( $value ) ) : '—' ) . '</td></tr>';
			}
			return $html;
		};
		$identity = [
			'Nama Lengkap' => $profile['name'] ?? '',
			'Email' => $profile['email'] ?? '',
			'Nomor Telepon' => $profile['phone'] ?? '',
			'Jenis Kelamin' => $profile['gender'] ?? '',
			'Tempat Lahir' => $profile['birth_place'] ?? '',
			'Tanggal Lahir' => $profile['birth_date'] ?? '',
			'Alamat' => $profile['address'] ?? '',
			'Kota' => $profile['city'] ?? '',
			'Provinsi' => $profile['province'] ?? '',
		];
		$education_answers = [];
		foreach ( (array) ( $report['answers'] ?? [] ) as $answer ) {
			$field_key = (string) ( $answer['field_key'] ?? '' );
			if ( preg_match( '/\Apendidikan_formal_(\d+)_(tingkat|nama_sekolah|program_studi|ipk|tahun_lulus)\z/i', $field_key, $matches ) ) {
				$value = trim( (string) ( $answer['answer_value'] ?? '' ) );
				if ( '' !== $value ) {
					$education_answers[ (int) $matches[1] ][ strtolower( $matches[2] ) ] = $value;
				}
			}
		}
		ksort( $education_answers );
		$first_education = reset( $education_answers );
		$first_education = is_array( $first_education ) ? $first_education : [];
		$education_value = static function ( string $detail_key, string $answer_key, string $fallback = '' ) use ( $details, $first_education ): string {
			foreach ( [ $details[ $detail_key ] ?? '', $first_education[ $answer_key ] ?? '', $fallback ] as $value ) {
				if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					return trim( (string) $value );
				}
			}
			return '';
		};
		$education = [
			'Jenjang' => $education_value( 'education_level', 'tingkat', (string) ( $profile['education'] ?? '' ) ),
			'Institusi' => $education_value( 'institution', 'nama_sekolah' ),
			'Jurusan' => $education_value( 'major', 'program_studi' ),
			'IPK / Nilai' => $education_value( 'gpa', 'ipk' ),
			'Tahun Lulus' => $education_value( 'graduation_year', 'tahun_lulus' ),
		];

		$html = '<!doctype html><html lang="id"><meta charset="utf-8"><style>
			body{font:11px/1.5 "DejaVu Sans";color:#172033}
			h1{font-size:20px;margin:0 0 4px}h2{font-size:14px;color:#17416b;margin:22px 0 8px}
			p.meta{color:#56657a;margin:0 0 16px}
			.profile-photo{margin:0 0 16px}.profile-photo img{width:110px;height:140px;object-fit:cover;border:1px solid #d5dde7}
			table{border-collapse:collapse;width:100%;margin:8px 0 18px;page-break-inside:auto}
			tr{page-break-inside:avoid}th,td{border:1px solid #d5dde7;padding:7px;text-align:left;vertical-align:top}
			th{width:28%;background:#f2f5f9}
			</style><body><h1>Profil Pelamar</h1><p class="meta">Lamaran #' . $escape( $application['application_id'] ?? '' ) . ' · ' . $escape( $application['position'] ?? '' ) . ' · ' . $escape( $application['department'] ?? '' ) . '</p>';
		$html .= $photo_html;
		$html .= '<h2>Identitas / Data Diri</h2><table>' . $rows( $identity ) . '</table>';
		$html .= '<h2>Data Lamaran</h2><table>' . $rows(
			[
				'Tanggal Lamaran' => $application['application_date'] ?? '',
				'Posisi' => $application['position'] ?? '',
				'Cabang / Lokasi' => $application['vacancy_location'] ?? '',
				'Dealer' => $application['dealer'] ?? '',
				'Departemen' => $application['department'] ?? '',
				'Status' => $application['application_status'] ?? '',
			]
		) . '</table>';
		$html .= '<h2>Pendidikan</h2><table>' . $rows( $education ) . '</table>';

		$experiences = is_array( $details['work_experiences'] ?? null ) ? $details['work_experiences'] : [];
		$html .= '<h2>Pengalaman Kerja</h2><table><thead><tr><th>Perusahaan</th><th>Posisi</th><th>Periode</th><th>Deskripsi</th></tr></thead><tbody>';
		if ( empty( $experiences ) ) {
			$html .= '<tr><td colspan="4">Belum ada data pengalaman kerja.</td></tr>';
		} else {
			foreach ( $experiences as $experience ) {
				if ( is_array( $experience ) ) {
					$html .= '<tr><td>' . $escape( $experience['company'] ?? '' ) . '</td><td>' . $escape( $experience['position'] ?? '' ) . '</td><td>' . $escape( $experience['period'] ?? '' ) . '</td><td>' . $escape( $experience['description'] ?? '' ) . '</td></tr>';
				}
			}
		}
		$html .= '</tbody></table>';
		$stage_results = [
			'Nilai Psikotes' => $application['psychotest_score'] ?? '',
			'Keputusan Wawancara HR' => $application['hr_interview_result'] ?? '',
			'Catatan HR' => $application['hr_interview_notes'] ?? '',
			'Hasil Wawancara User' => $application['user_interview_result'] ?? '',
			'Nilai Wawancara User' => $application['user_interview_score'] ?? '',
			'Rekomendasi User' => $application['user_recommendation'] ?? '',
			'Catatan User' => $application['user_interview_notes'] ?? '',
		];
		$application_id = absint( $application['application_id'] ?? $application['id'] ?? 0 );
		$offline_psiko = $application_id > 0 && is_array( $details['offline_psychotest_by_application'][ (string) $application_id ] ?? null )
			? $details['offline_psychotest_by_application'][ (string) $application_id ]
			: [];
		if ( ! empty( $offline_psiko ) ) {
			if ( ! empty( $offline_psiko['score_iq'] ) ) {
				$stage_results['Nilai IQ (Offline)'] = $offline_psiko['score_iq'];
			}
			if ( ! empty( $offline_psiko['score_pauli'] ) ) {
				$stage_results['Nilai Pauli (Offline)'] = $offline_psiko['score_pauli'];
			}
			if ( ! empty( $offline_psiko['score_disc'] ) ) {
				$stage_results['Tipe DISC (Offline)'] = $offline_psiko['score_disc'];
			}
			if ( ! empty( $offline_psiko['score_papi'] ) ) {
				$stage_results['PAPI Kostick (Offline)'] = $offline_psiko['score_papi'];
			}
			if ( ! empty( $offline_psiko['recommendation'] ) ) {
				$stage_results['Rekomendasi Psikotes'] = $offline_psiko['recommendation'];
			}
			if ( ! empty( $offline_psiko['notes'] ) ) {
				$stage_results['Catatan Psikotes'] = $offline_psiko['notes'];
			}
		}
		$html .= '<h2>Hasil Tahapan</h2><table>' . $rows( $stage_results ) . '</table>';

		$answer_rows = '';
		$document_rows = '';
		foreach ( $profile_documents as $document_key => $document ) {
			if ( ! is_array( $document ) || '' === (string) ( $document['name'] ?? '' ) || ( $department_scope && 'resume' !== $document_key ) ) {
				continue;
			}
			$document_label = [ 'resume' => 'CV / Resume', 'portfolio' => 'Portofolio', 'profile_photo' => 'Foto Profil' ][ $document_key ] ?? $document_key;
			$document_rows .= '<tr><th>' . $escape( $document_label ) . '</th><td>' . $escape( $document['name'] ) . '</td></tr>';
		}
		foreach ( (array) ( $report['answers'] ?? [] ) as $answer ) {
			if ( is_array( $answer ) ) {
				$value = trim( (string) ( $answer['file_name'] ?? '' ) ) ?: (string) ( $answer['answer_value'] ?? '' );
				$title = (string) ( $answer['field_title'] ?? $answer['field_key'] ?? '' );
				if ( $department_scope && 'file' === strtolower( trim( (string) ( $answer['field_type'] ?? '' ) ) ) ) {
					$document_rows .= '<tr><th>' . $escape( $title ) . '</th><td>' . $escape( $value ) . '</td></tr>';
				} elseif ( ! $department_scope ) {
					$answer_rows .= '<tr><th>' . $escape( $title ) . '</th><td>' . ( '' !== $value ? nl2br( $escape( $value ) ) : '—' ) . '</td></tr>';
				}
			}
		}
		$html .= '<h2>Dokumen Lamaran</h2><table>' . ( '' !== $document_rows ? $document_rows : '<tr><td>Dokumen belum tersedia.</td></tr>' ) . '</table>';
		if ( ! $department_scope ) {
			$html .= '<h2>Jawaban Formulir Lamaran</h2><table>' . ( '' !== $answer_rows ? $answer_rows : '<tr><td>Belum ada jawaban tambahan.</td></tr>' ) . '</table>';
		}
		$html .= '<h2>Riwayat Seleksi</h2><table><thead><tr><th>Tanggal</th><th>Tahap</th><th>Status</th><th>Catatan</th></tr></thead><tbody>';
		$history = (array) ( $report['history'] ?? [] );
		if ( empty( $history ) ) {
			$html .= '<tr><td colspan="4">Riwayat seleksi belum tersedia.</td></tr>';
		} else {
			foreach ( array_reverse( $history ) as $event ) {
				if ( is_array( $event ) ) {
					$html .= '<tr><td>' . $escape( $event['date'] ?? '' ) . '</td><td>' . $escape( $event['stage'] ?? '' ) . '</td><td>' . $escape( $event['status'] ?? '' ) . '</td><td>' . $escape( $event['note'] ?? '' ) . '</td></tr>';
				}
			}
		}
		$html .= '</tbody></table></body></html>';

		$options = new \Dompdf\Options();
		$options->setIsRemoteEnabled( false );
		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();
		nocache_headers();
		$dompdf->stream( sanitize_file_name( $filename ), [ 'Attachment' => true ] );
		exit;
	}

	public function render_interview_schedule(): void {
		$this->render_page( 'interview-schedule' );
	}

	public function render_user_interview_schedule(): void {
		$this->render_page( 'interview-schedule-user' );
	}

	public function handle_interview_schedule_save_ajax(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Anda tidak memiliki izin untuk mengelola jadwal wawancara.' ], 403 );
		}
		check_ajax_referer( 'daw_save_interview_schedule', 'nonce' );

		$dates_json = $_POST['dates'] ?? '';
		$slots_json = $_POST['slots'] ?? '';
		if ( ! is_string( $dates_json ) || ! is_string( $slots_json ) ) {
			wp_send_json_error( [ 'message' => 'Data jadwal tidak valid. Muat ulang halaman dan coba kembali.' ], 400 );
		}
		try {
			$dates = json_decode( wp_unslash( $dates_json ), true, 512, JSON_THROW_ON_ERROR );
			$raw_slots = json_decode( wp_unslash( $slots_json ), true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $exception ) {
			wp_send_json_error( [ 'message' => 'Data jadwal tidak valid. Muat ulang halaman dan coba kembali.' ], 400 );
		}

		if ( ! is_array( $dates ) || ! is_array( $raw_slots ) ) {
			wp_send_json_error( [ 'message' => 'Pilih tanggal dan slot waktu yang valid.' ], 400 );
		}

		$slots = [];
		foreach ( $raw_slots as $raw_slot ) {
			if ( ! is_array( $raw_slot ) ) {
				wp_send_json_error( [ 'message' => 'Data slot jadwal tidak valid.' ], 400 );
			}
			$slot_text = static function ( string $key ) use ( $raw_slot ): string {
				$value = $raw_slot[ $key ] ?? '';
				return is_string( $value ) || is_numeric( $value ) ? sanitize_text_field( (string) $value ) : '';
			};
			$slots[] = [
				'schedule_id' => $raw_slot['schedule_id'] ?? null,
				'start' => $slot_text( 'start' ),
				'end' => $slot_text( 'end' ),
				'method' => strtoupper( sanitize_key( $slot_text( 'method' ) ) ),
				'platform' => $slot_text( 'platform' ),
				'meeting_link' => esc_url_raw( $slot_text( 'meeting_link' ) ),
				'location' => $slot_text( 'location' ),
				'interviewer_name' => $slot_text( 'interviewer_name' ),
				'capacity' => $raw_slot['capacity'] ?? null,
			];
		}

		$interview_type = $_POST['interview_type'] ?? '';
		if ( ! is_string( $interview_type ) ) {
			wp_send_json_error( [ 'message' => 'Jenis wawancara tidak valid.' ], 400 );
		}
		$result = ( new Recruitment_Database() )->save_interview_schedules(
			strtoupper( sanitize_key( $interview_type ) ),
			$dates,
			$slots
		);
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( [ 'message' => 'Jadwal berhasil disimpan.' ] );
		}

		$error = (string) ( $result['error'] ?? '' );
		$message = [
			'invalid_schedule_data' => 'Periksa kembali tanggal, kapasitas, dan detail setiap slot.',
			'past_schedule_archived' => 'Waktu yang sudah lewat tersimpan sebagai riwayat dan tidak dapat diubah.',
			'overlapping_slots' => 'Waktu antar-slot tidak boleh saling tumpang tindih.',
			'schedule_already_exists' => 'Tanggal tersebut sudah memiliki jadwal. Gunakan tombol Edit jadwal pada daftar jadwal tersimpan.',
			'booked_slot_cannot_remove' => 'Slot yang memiliki riwayat booking tidak dapat dihapus.',
			'booked_slot_time_locked' => 'Waktu slot yang sudah dipesan tidak dapat diubah.',
			'capacity_below_bookings' => 'Kapasitas slot tidak boleh lebih kecil dari jumlah peserta yang sudah memesan.',
			'schedule_interviewer_schema_unavailable' => 'Jalankan migrasi 020 untuk menambahkan nama pewawancara sebelum menyimpan jadwal.',
			'service_unavailable' => 'Jadwal gagal disimpan ke Oracle. Pastikan migrasi 018, 019, dan 020 telah diterapkan dan koneksi tersedia.',
		][ $error ] ?? 'Jadwal gagal disimpan. Silakan coba kembali.';
		wp_send_json_error( [ 'message' => $message ], in_array( $error, [ 'service_unavailable', 'schedule_interviewer_schema_unavailable' ], true ) ? 503 : 400 );
	}

	public function handle_interview_schedule_delete_ajax(): void {
		if ( ! current_user_can( 'manage_recruitment' ) && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_user_department' ) ) {
			wp_send_json_error( [ 'message' => 'Anda tidak memiliki izin untuk mengelola jadwal wawancara.' ], 403 );
		}
		check_ajax_referer( 'daw_save_interview_schedule', 'nonce' );

		$interview_type = isset( $_POST['interview_type'] ) && is_scalar( $_POST['interview_type'] )
			? strtoupper( sanitize_key( wp_unslash( (string) $_POST['interview_type'] ) ) )
			: '';
		$date = isset( $_POST['date'] ) && is_scalar( $_POST['date'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['date'] ) )
			: '';

		if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) || ! preg_match( '/\A\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])\z/', $date ) ) {
			wp_send_json_error( [ 'message' => 'Data jadwal yang akan dihapus tidak valid.' ], 400 );
		}

		$result = ( new Recruitment_Database() )->delete_interview_schedule( $interview_type, $date );
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( [ 'message' => 'Jadwal berhasil dihapus.' ] );
		}

		$message = $result['message'] ?? 'Jadwal gagal dihapus dari database.';
		wp_send_json_error( [ 'message' => $message ], 400 );
	}

	public function render_user_management(): void {
		$this->render_page( 'user-management' );
	}

	public function render_hr_profile(): void {
		$this->render_page( 'hr-profile' );
	}

	public function handle_department_account_creation(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk membuat akun department.', 'recruitment-plugin' ) );
		}

		check_admin_referer( 'daw_create_department_account' );
		$username = sanitize_user( wp_unslash( $_POST['username'] ?? '' ), true );
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$department_id = absint( $_POST['department_id'] ?? 0 );
		$password = (string) wp_unslash( $_POST['password'] ?? '' );
		$password_confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );
		$notice = 'invalid';

		if ( strlen( $password ) >= 8 && $password === $password_confirmation ) {
			$result = ( new Recruitment_Database() )->create_department_account( $username, $email, $department_id, $password );
			if ( ! empty( $result['success'] ) ) {
				$notice = 'created';
				$mail_sent = wp_mail(
					$email,
					'Undangan akun Recruitment DAW',
					"Akun User Department Anda telah dibuat.\n\n"
						. "Username: " . $username . "\n"
						. "Login: " . recruitment_get_department_login_url() . "\n\n"
						. "Password telah ditetapkan oleh Admin HR. Hubungi Admin HR melalui jalur yang aman untuk mendapatkannya."
				);
				if ( ! $mail_sent ) {
					$notice = 'created_mail_failed';
				}
			} else {
				$error = (string) ( $result['error'] ?? '' );
				$notice = [
					'duplicate_account' => 'duplicate',
					'department_not_found' => 'department',
					'service_unavailable' => 'unavailable',
				][ $error ] ?? 'invalid';
			}
		}

		wp_safe_redirect( add_query_arg( 'notice', $notice, admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_department_account_status(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengubah status akun department.', 'recruitment-plugin' ) );
		}

		$account_id = absint( $_POST['account_id'] ?? 0 );
		check_admin_referer( 'daw_set_department_account_status_' . $account_id );
		$status = strtoupper( sanitize_key( wp_unslash( $_POST['status'] ?? '' ) ) );
		$notice = 'invalid';

		if ( $account_id > 0 && in_array( $status, [ 'ACTIVE', 'INACTIVE' ], true ) ) {
			$result = ( new Recruitment_Database() )->set_department_account_status( $account_id, $status );
			if ( ! empty( $result['success'] ) ) {
				if ( 'INACTIVE' === $status ) {
					$this->revoke_department_account_sessions( $account_id );
				}
				$notice = 'status_updated';
			} else {
				$error = (string) ( $result['error'] ?? '' );
				$notice = [
					'account_not_found' => 'not_found',
					'service_unavailable' => 'unavailable',
				][ $error ] ?? 'invalid';
			}
		}

		wp_safe_redirect( add_query_arg( 'notice', $notice, admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_department_account_update(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengubah akun department.', 'recruitment-plugin' ) );
		}
		$account_id = absint( $_POST['account_id'] ?? 0 );
		check_admin_referer( 'daw_update_department_account' );
		$password = (string) wp_unslash( $_POST['password'] ?? '' );
		$result = ( new Recruitment_Database() )->update_department_account(
			$account_id,
			sanitize_user( wp_unslash( $_POST['username'] ?? '' ), true ),
			sanitize_text_field( wp_unslash( $_POST['full_name'] ?? '' ) ),
			sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			absint( $_POST['department_id'] ?? 0 ),
			'' === $password ? null : $password
		);
		if ( ! empty( $result['success'] ) ) {
			( new Recruitment_Database() )->save_account_permissions( $account_id, array_map( 'sanitize_key', (array) ( $_POST['permissions'] ?? [] ) ) );
		}
		$notice = ! empty( $result['success'] ) ? 'updated' : ( 'department_not_found' === ( $result['error'] ?? '' ) ? 'department' : 'invalid' );
		wp_safe_redirect( add_query_arg( 'notice', $notice, admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_department_account_delete(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk menghapus akun department.', 'recruitment-plugin' ) );
		}
		$account_id = absint( $_POST['account_id'] ?? 0 );
		check_admin_referer( 'daw_delete_department_account_' . $account_id );
		$result = ( new Recruitment_Database() )->delete_department_account( $account_id );
		wp_safe_redirect( add_query_arg( 'notice', ! empty( $result['success'] ) ? 'deleted' : 'not_found', admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_hr_account_creation(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Hanya Admin HR yang dapat membuat akun HR.', 'recruitment-plugin' ) );
		}

		check_admin_referer( 'daw_create_hr_account' );
		$username = sanitize_user( wp_unslash( $_POST['username'] ?? '' ), true );
		$full_name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$department = sanitize_text_field( wp_unslash( $_POST['hr_department'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['password'] ?? '' );
		$password_confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );
		$notice = 'invalid';

		if ( '' !== $username && '' !== $full_name && is_email( $email ) && '' !== $department && strlen( $password ) >= 8 && $password === $password_confirmation ) {
			$result = ( new Recruitment_Database() )->create_hr_account( $username, $full_name, $email, $department, $password );
			if ( ! empty( $result['success'] ) ) {
				$notice = 'created';
			} else {
				$error = (string) ( $result['error'] ?? '' );
				$notice = [
					'email_exists' => 'duplicate',
					'schema_not_ready' => 'schema',
					'service_unavailable' => 'unavailable',
				][ $error ] ?? 'invalid';
			}
		}

		wp_safe_redirect( add_query_arg( 'hr_account_notice', $notice, admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_hr_account_delete(): void {
		if ( ! current_user_can( 'manage_recruitment' ) ) {
			wp_die( esc_html__( 'Hanya Admin HR yang dapat menghapus akun HR.', 'recruitment-plugin' ) );
		}
		$account_id = absint( $_POST['account_id'] ?? 0 );
		check_admin_referer( 'daw_delete_hr_account_' . $account_id );
		$result = ( new Recruitment_Database() )->delete_hr_account( $account_id );
		wp_safe_redirect( add_query_arg( 'notice', ! empty( $result['success'] ) ? 'deleted_hr' : 'not_found', admin_url( 'admin.php?page=recruitment-user-management' ) ) );
		exit;
	}

	public function handle_hr_password_change(): void {
		if ( ! current_user_can( 'manage_recruitment' ) || ! $this->is_hr_portal_user() ) {
			wp_die( esc_html__( 'Hanya Admin HR yang dapat mengubah password ini.', 'recruitment-plugin' ) );
		}

		check_admin_referer( 'daw_change_hr_password' );
		$current_password = (string) wp_unslash( $_POST['current_password'] ?? '' );
		$new_password = (string) wp_unslash( $_POST['new_password'] ?? '' );
		$password_confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );
		$notice = 'invalid';

		if ( '' !== $current_password && strlen( $new_password ) >= 8 && $new_password === $password_confirmation ) {
			$result = ( new Recruitment_Database() )->change_hr_password(
				(string) get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ),
				$current_password,
				$new_password
			);
			if ( ! empty( $result['success'] ) ) {
				WP_Session_Tokens::get_instance( get_current_user_id() )->destroy_others( wp_get_session_token() );
				wp_set_password( $new_password, get_current_user_id() );
				wp_set_current_user( get_current_user_id() );
				wp_set_auth_cookie( get_current_user_id(), true );
				$notice = 'password_updated';
			} else {
				$error = (string) ( $result['error'] ?? '' );
				$notice = [
					'invalid_current_password' => 'current_password',
					'service_unavailable' => 'unavailable',
				][ $error ] ?? 'invalid';
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=recruitment-hr-profile&password_notice=' . urlencode( $notice ) . '#ganti-password' ) );
		exit;
	}

	public function handle_department_password_change(): void {
		if ( ! current_user_can( 'manage_user_department' ) || ! $this->is_department_portal_user() ) {
			wp_die( esc_html__( 'Hanya Admin Department yang dapat mengubah password ini.', 'recruitment-plugin' ) );
		}

		check_admin_referer( 'daw_change_department_password' );
		$current_password = (string) wp_unslash( $_POST['current_password'] ?? '' );
		$new_password = (string) wp_unslash( $_POST['new_password'] ?? '' );
		$password_confirmation = (string) wp_unslash( $_POST['password_confirmation'] ?? '' );
		$notice = 'invalid';

		if ( $new_password !== $password_confirmation ) {
			$notice = 'password_mismatch';
		} elseif ( '' !== $current_password && strlen( $new_password ) >= 8 ) {
			$result = ( new Recruitment_Database() )->change_department_password(
				(string) get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ),
				$current_password,
				$new_password
			);
			if ( ! empty( $result['success'] ) ) {
				$this->revoke_department_account_sessions(
					absint( get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true ) ),
					get_current_user_id()
				);
				$notice = 'password_updated';
			} else {
				$error = (string) ( $result['error'] ?? '' );
				$notice = [
					'invalid_current_password' => 'current_password',
					'service_unavailable' => 'unavailable',
				][ $error ] ?? 'invalid';
			}
		}

		wp_safe_redirect( add_query_arg( [ 'view' => 'account-settings', 'password_notice' => $notice ], admin_url( 'admin.php?page=daw-user-department' ) ) );
		exit;
	}

	public function render_psychotest_settings(): void {
		$this->render_page( 'psychotest-settings' );
	}

	public function render_psychotest_results(): void {
		$this->render_page( 'psychotest-results' );
	}

	public function render_question_bank(): void {
		$this->render_page( 'question-bank' );
	}

	public function render_settings(): void {
		$this->render_page( 'settings' );
	}

	private function render_page( string $page ): void {
		$capability = 'user-department' === $page ? 'manage_user_department' : 'manage_recruitment';
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengakses halaman ini.', 'recruitment-plugin' ) );
		}

		( new Recruitment_Router() )->render( $page );
	}

	private function is_recruitment_screen(): bool {
		$page = sanitize_key( $_GET['page'] ?? '' );
		$admin_pages = [
			'recruitment-dashboard',
			'recruitment-vacancies',
			'recruitment-applicants',
			'recruitment-applications',
			'recruitment-hr-interview',
			'recruitment-final-decision',
			'recruitment-user-interview',
			'recruitment-interview-schedule',
			'recruitment-interview-schedule-user',
			'recruitment-user-management',
			'recruitment-hr-profile',
			'recruitment-psychotest-settings',
			'recruitment-psychotest-results',
			'recruitment-question-bank',
			'recruitment-settings',
			'daw-user-department',
		];

		if ( in_array( $page, $admin_pages, true ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = sanitize_key( $_GET['post_type'] ?? ( $screen->post_type ?? '' ) );
		if ( 'daw_vacancy' === $post_type ) {
			return true;
		}

		return $screen
			&& in_array( $screen->id, [ 'users', 'users-network' ], true )
			&& current_user_can( 'manage_recruitment' )
			&& current_user_can( 'list_users' );
	}

	private function is_hr_portal_user(): bool {
		$user = wp_get_current_user();
		$account_id = (string) get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true );

		return $user instanceof WP_User
			&& in_array( 'daw_hr', (array) $user->roles, true )
			&& 'hr' === get_user_meta( $user->ID, 'daw_oracle_account_type', true )
			&& ctype_digit( $account_id )
			&& '0' !== $account_id;
	}

	private function is_department_portal_user(): bool {
		$user = wp_get_current_user();
		$account_id = (string) get_user_meta( get_current_user_id(), 'daw_oracle_account_id', true );

		return $user instanceof WP_User
			&& in_array( 'daw_user_department', (array) $user->roles, true )
			&& 'user_department' === get_user_meta( $user->ID, 'daw_oracle_account_type', true )
			&& ctype_digit( $account_id )
			&& '0' !== $account_id;
	}

	private function revoke_department_account_sessions( int $account_id, int $except_user_id = 0 ): void {
		$bridge_user_ids = get_users(
			[
				'fields' => 'ID',
				'meta_query' => [
					[
						'key' => 'daw_oracle_account_id',
						'value' => (string) $account_id,
					],
					[
						'key' => 'daw_oracle_account_type',
						'value' => 'user_department',
					],
				],
			]
		);

		foreach ( $bridge_user_ids as $bridge_user_id ) {
			$bridge_user_id = absint( $bridge_user_id );
			if ( $except_user_id === $bridge_user_id ) {
				WP_Session_Tokens::get_instance( $bridge_user_id )->destroy_others( wp_get_session_token() );
				continue;
			}
			WP_Session_Tokens::get_instance( $bridge_user_id )->destroy_all();
		}
	}
}
