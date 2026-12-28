<?php
$admin_page = isset( $_GET['page'] ) && is_string( $_GET['page'] )
	? sanitize_key( wp_unslash( $_GET['page'] ) )
	: '';
$admin_page_labels = [
	'recruitment-dashboard' => 'Dashboard',
	'recruitment-vacancies' => 'Lowongan',
	'recruitment-applicants' => 'Database Pelamar',
	'recruitment-applications' => 'Pengajuan Lowongan',
	'recruitment-hr-interview' => 'Wawancara HR',
	'recruitment-final-decision' => 'Final Decision',
	'recruitment-user-interview' => 'Wawancara User',
	'recruitment-interview-schedule' => 'Jadwal Wawancara HR',
	'recruitment-interview-schedule-user' => 'Jadwal Wawancara User',
	'recruitment-user-management' => 'Akun Admin User',
	'recruitment-hr-profile' => 'Profil Admin HR',
	'recruitment-psychotest-settings' => 'Setting Psikotes',
	'recruitment-psychotest-results' => 'Hasil Psikotes',
	'recruitment-question-bank' => 'Bank Soal',
	'recruitment-settings' => 'Pengaturan Email',
	'daw-user-department' => 'User Department',
];
$admin_topbar_label = isset( $daw_admin_topbar_label ) && is_string( $daw_admin_topbar_label )
	? $daw_admin_topbar_label
	: ( $admin_page_labels[ $admin_page ] ?? 'DAW Admin' );
$admin_topbar_identity = isset( $daw_admin_topbar_identity ) && is_array( $daw_admin_topbar_identity )
	? $daw_admin_topbar_identity
	: ( isset( $hr_identity ) && is_array( $hr_identity ) ? $hr_identity : recruitment_get_current_hr_identity() );
$admin_topbar_identity = wp_parse_args(
	$admin_topbar_identity,
	[
		'name' => 'Admin HR',
		'email' => '',
		'avatar' => 'HR',
	]
);
$admin_topbar_logout_url = isset( $daw_admin_topbar_logout_url ) && is_string( $daw_admin_topbar_logout_url )
	? $daw_admin_topbar_logout_url
	: home_url( '/' );
$admin_topbar_user = wp_get_current_user();
$admin_topbar_notifications = get_user_meta( $admin_topbar_user->ID, 'daw_interview_notifications', true );
$admin_topbar_notifications = is_array( $admin_topbar_notifications ) ? $admin_topbar_notifications : [];
$admin_topbar_unread_count = count(
	array_filter(
		$admin_topbar_notifications,
		static fn ( $notification ): bool => is_array( $notification ) && ! empty( $notification['unread'] )
	)
);
$admin_topbar_notifications = array_slice( $admin_topbar_notifications, 0, 8 );
$admin_topbar_can_view_notifications = current_user_can( 'manage_recruitment' ) || current_user_can( 'manage_user_department' );
$admin_topbar_return_url = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] )
	? wp_validate_redirect( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), admin_url() )
	: admin_url();
?>
<header class="recruitment-dashboard__topbar">
	<p class="recruitment-dashboard__breadcrumb">DAW Admin <span>/</span> <?= esc_html( $admin_topbar_label ) ?></p>
	<div class="recruitment-dashboard__profile">
		<?php if ( $admin_topbar_can_view_notifications ) : ?>
			<details class="recruitment-dashboard__notifications">
				<summary aria-label="<?= esc_attr( sprintf( 'Notifikasi wawancara, %d belum dibaca', $admin_topbar_unread_count ) ) ?>">
					<span aria-hidden="true">🔔</span>
					<?php if ( 0 < $admin_topbar_unread_count ) : ?><span class="recruitment-dashboard__notification-count"><?= esc_html( (string) $admin_topbar_unread_count ) ?></span><?php endif; ?>
				</summary>
				<div class="recruitment-dashboard__notification-panel">
					<div class="recruitment-dashboard__notification-heading">
						<strong>Notifikasi wawancara</strong>
						<?php if ( 0 < $admin_topbar_unread_count ) : ?>
							<form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
								<input type="hidden" name="action" value="daw_mark_interview_notifications_read">
								<input type="hidden" name="redirect_to" value="<?= esc_url( $admin_topbar_return_url ) ?>">
								<?php wp_nonce_field( 'daw_mark_interview_notifications_read' ); ?>
								<button type="submit">Tandai dibaca</button>
							</form>
						<?php endif; ?>
					</div>
					<?php if ( empty( $admin_topbar_notifications ) ) : ?>
						<p class="recruitment-dashboard__notification-empty">Belum ada notifikasi wawancara.</p>
					<?php else : ?>
						<ul>
							<?php foreach ( $admin_topbar_notifications as $notification ) :
								if ( ! is_array( $notification ) ) {
									continue;
								}
								$notification_title = sanitize_text_field( (string) ( $notification['title'] ?? '' ) );
								$notification_message = sanitize_text_field( (string) ( $notification['message'] ?? '' ) );
								$notification_url = esc_url( (string) ( $notification['url'] ?? admin_url() ) );
								$notification_created_at = absint( $notification['created_at'] ?? 0 );
								?>
								<li class="<?= ! empty( $notification['unread'] ) ? 'is-unread' : '' ?>">
									<a href="<?= $notification_url ?>">
										<strong><?= esc_html( $notification_title ) ?></strong>
										<span><?= esc_html( $notification_message ) ?></span>
										<small><?= esc_html( 0 < $notification_created_at ? wp_date( 'j M, H:i', $notification_created_at ) : '' ) ?></small>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</details>
		<?php endif; ?>
		<span class="recruitment-dashboard__profile-avatar" aria-hidden="true"><?= esc_html( $admin_topbar_identity['avatar'] ) ?></span>
		<span class="recruitment-dashboard__profile-copy"><strong><?= esc_html( $admin_topbar_identity['name'] ) ?></strong><small><?= esc_html( $admin_topbar_identity['email'] ) ?></small></span>
		<?= recruitment_logout_form( 'Keluar', $admin_topbar_logout_url, 'recruitment-dashboard__logout' ) ?>
	</div>
</header>
