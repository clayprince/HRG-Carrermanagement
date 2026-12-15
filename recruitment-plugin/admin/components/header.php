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
?>
<header class="recruitment-dashboard__topbar">
	<p class="recruitment-dashboard__breadcrumb">DAW Admin <span>/</span> <?= esc_html( $admin_topbar_label ) ?></p>
	<div class="recruitment-dashboard__profile">
		<span class="recruitment-dashboard__profile-avatar" aria-hidden="true"><?= esc_html( $admin_topbar_identity['avatar'] ) ?></span>
		<span class="recruitment-dashboard__profile-copy"><strong><?= esc_html( $admin_topbar_identity['name'] ) ?></strong><small><?= esc_html( $admin_topbar_identity['email'] ) ?></small></span>
		<?= recruitment_logout_form( 'Keluar', $admin_topbar_logout_url, 'recruitment-dashboard__logout' ) ?>
	</div>
</header>
