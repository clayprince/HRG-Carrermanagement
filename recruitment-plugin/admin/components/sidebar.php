<?php
$current_page = sanitize_key( $_GET['page'] ?? '' );
$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
$current_post_type = sanitize_key( $_GET['post_type'] ?? ( $screen->post_type ?? '' ) );
$current_stage = sanitize_key( $_GET['stage'] ?? '' );
$active_candidate_detail = 'recruitment-applicants' === $current_page
    && 'active' === ( isset( $_GET['from'] ) && is_scalar( $_GET['from'] ) ? sanitize_key( (string) $_GET['from'] ) : '' );
$settings_section = sanitize_key( $_GET['section'] ?? 'email' );
$dashboard_url = recruitment_get_admin_url( 'dashboard' );
$settings_url = recruitment_get_admin_url( 'settings' );
$hr_identity = recruitment_get_current_hr_identity();
$vacancy_view = 'recruitment-applications' === $current_page ? 'requests' : 'list';
$sidebar_database = new Recruitment_Database();
$active_candidate_count = $sidebar_database->get_active_application_count();
$application_stage_counts = $sidebar_database->get_active_application_stage_counts();
$active_vacancy_count = recruitment_get_non_archived_vacancy_count();
$pending_department_request_count = recruitment_get_pending_department_request_count();
$stage_url = static function ( string $stage ) use ( $dashboard_url ): string {
    return add_query_arg( 'stage', $stage, $dashboard_url );
};
$stage_links = [
    [ 'label' => 'Semua Kandidat Aktif', 'stage' => 'all', 'count_key' => 'all' ],
    [ 'label' => 'Seleksi Administrasi', 'stage' => 'administration', 'count_key' => 'administration' ],
    [ 'label' => 'Tahap Psikotes', 'stage' => 'psychological_test', 'count_key' => 'psychological_test' ],
    [ 'label' => 'Wawancara HR', 'page' => 'recruitment-hr-interview', 'url' => admin_url( 'admin.php?page=recruitment-hr-interview' ), 'count_key' => 'hr_interview' ],
    [ 'label' => 'Wawancara User', 'page' => 'recruitment-user-interview', 'url' => admin_url( 'admin.php?page=recruitment-user-interview' ), 'count_key' => 'user_interview' ],
    [ 'label' => 'Final Decision', 'page' => 'recruitment-final-decision', 'url' => admin_url( 'admin.php?page=recruitment-final-decision' ), 'count_key' => 'final' ],
];
$is_recruitment_group_active = in_array( $current_page, [
    'recruitment-dashboard',
    'recruitment-applicants',
    'recruitment-hr-interview',
    'recruitment-user-interview',
    'recruitment-final-decision',
], true ) || $active_candidate_detail;
$is_psychotest_group_active = in_array( $current_page, [
    'recruitment-psychotest-settings',
    'recruitment-psychotest-results',
    'recruitment-question-bank',
], true );
$is_schedule_group_active = in_array( $current_page, [
    'recruitment-interview-schedule',
    'recruitment-interview-schedule-user',
], true );
$is_management_group_active = in_array( $current_page, [
    'recruitment-user-management',
    'recruitment-hr-profile',
    'recruitment-settings',
], true );
$root_links = [
    [ 'label' => 'Lowongan', 'icon' => 'dashicons-portfolio', 'page' => 'recruitment-vacancies', 'post_type' => 'daw_vacancy', 'url' => recruitment_get_admin_url( 'vacancies' ), 'children' => [
        [ 'label' => 'Semua Lowongan', 'view' => 'list', 'url' => recruitment_get_admin_url( 'vacancies' ) ],
        [ 'label' => 'Pengajuan Lowongan', 'view' => 'requests', 'url' => recruitment_get_admin_url( 'applications' ) ],
    ] ],
];
?>
<aside class="recruitment-dashboard__sidebar daw-recruitment-sidebar" data-recruitment-sidebar aria-label="Navigasi Recruitment">
    <a class="recruitment-dashboard__brand" href="<?= esc_url( $dashboard_url ) ?>" aria-label="DAW Admin, Dashboard">
        <img class="recruitment-dashboard__brand-logo" src="<?= esc_url( recruitment_get_plugin_url( 'assets/images/logo-wisesa.png' ) ) ?>" alt="Logo PT. Daya Adicipta Wisesa">
    </a>
    <div class="recruitment-dashboard__sidebar-user daw-sidebar-user-card" style="border-bottom:1px solid rgba(255,255,255,0.08);padding:10px 12px 12px;">
        <a href="<?= esc_url( admin_url( 'admin.php?page=recruitment-hr-profile' ) ) ?>" class="daw-sidebar-user-link" title="Buka Profil Admin HR" style="display:flex;align-items:center;gap:10px;text-decoration:none;padding:6px 8px;border-radius:8px;transition:background 0.15s ease;">
            <span class="recruitment-dashboard__sidebar-avatar" style="width:32px;height:32px;border-radius:50%;background:#c8102e;color:#fff;font-size:11px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;"><?= esc_html( $hr_identity['avatar'] ) ?></span>
            <div class="recruitment-dashboard__sidebar-user-info" style="min-width:0;flex:1;overflow:hidden;">
                <strong class="recruitment-dashboard__sidebar-user-name" style="display:block;font-size:12px;font-weight:700;color:#f3f4f6;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= esc_html( $hr_identity['name'] ) ?></strong>
                <span class="recruitment-dashboard__sidebar-user-email" style="display:block;font-size:11px;color:#9ca3af;line-height:1.3;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= esc_html( $hr_identity['email'] ?: $hr_identity['role'] ) ?></span>
            </div>
        </a>
    </div>
    <nav class="recruitment-dashboard__navigation" aria-label="Menu Recruitment">
        <a href="<?= esc_url( $dashboard_url ) ?>" class="<?= 'recruitment-dashboard' === $current_page && '' === $current_stage ? 'is-active' : '' ?>" title="Dashboard" <?= 'recruitment-dashboard' === $current_page && '' === $current_stage ? 'aria-current="page"' : '' ?>>
            <span class="dashicons dashicons-dashboard" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label">Dashboard</span>
        </a>

        <div class="recruitment-dashboard__nav-group">
            <button type="button" class="recruitment-dashboard__nav-group-toggle <?= $is_recruitment_group_active ? 'is-active' : '' ?>" data-nav-group-toggle aria-expanded="<?= $is_recruitment_group_active ? 'true' : 'false' ?>" aria-controls="recruitment-stage-links">
                <span class="dashicons dashicons-groups" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label">Recruitment</span><span class="dashicons dashicons-arrow-down-alt2 recruitment-dashboard__nav-chevron" aria-hidden="true"></span>
            </button>
            <div class="recruitment-dashboard__nav-group-items" id="recruitment-stage-links" data-nav-group-panel <?= $is_recruitment_group_active ? '' : 'hidden' ?>>
                <?php $database_applicants_active = 'recruitment-applicants' === $current_page && ! $active_candidate_detail; ?>
                <a href="<?= esc_url( recruitment_get_admin_url( 'applicants' ) ) ?>" class="<?= $database_applicants_active ? 'is-active' : '' ?>" <?= $database_applicants_active ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Database Pelamar</span></a>
                <?php foreach ( $stage_links as $item ) :
                    $is_active = isset( $item['stage'] )
                        ? ( 'recruitment-dashboard' === $current_page && $current_stage === $item['stage'] )
                            || ( $active_candidate_detail && 'all' === $item['stage'] )
                        : $current_page === $item['page'];
                    $url = $item['url'] ?? $stage_url( $item['stage'] );
                    $count = 'all' === $item['count_key']
                        ? $active_candidate_count
                        : ( is_array( $application_stage_counts ) ? ( $application_stage_counts[ $item['count_key'] ] ?? null ) : null );
                    ?>
                    <a href="<?= esc_url( $url ) ?>" class="<?= $is_active ? 'is-active' : '' ?>" <?= $is_active ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label"><?= esc_html( $item['label'] ) ?></span><?php if ( null !== $count && ( 'all' === $item['count_key'] || $count > 0 ) ) : ?><span class="recruitment-dashboard__nav-count" aria-label="<?= esc_attr( sprintf( '%s: %s kandidat', $item['label'], number_format_i18n( $count ) ) ) ?>"><?= esc_html( number_format_i18n( $count ) ) ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php foreach ( $root_links as $item ) :
            $is_active = ( isset( $item['page'] ) && $current_page === $item['page'] )
                || ( isset( $item['post_type'] ) && $current_post_type === $item['post_type'] )
                || ( 'Lowongan' === $item['label'] && 'recruitment-applications' === $current_page );
            ?>
            <?php if ( ! empty( $item['children'] ) ) : ?>
                <div class="recruitment-dashboard__nav-group">
                    <button type="button" class="recruitment-dashboard__nav-group-toggle <?= $is_active ? 'is-active' : '' ?>" data-nav-group-toggle aria-expanded="<?= $is_active ? 'true' : 'false' ?>" aria-controls="recruitment-vacancy-links">
                        <span class="dashicons <?= esc_attr( $item['icon'] ) ?>" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label"><?= esc_html( $item['label'] ) ?></span><span class="dashicons dashicons-arrow-down-alt2 recruitment-dashboard__nav-chevron" aria-hidden="true"></span>
                    </button>
                    <div class="recruitment-dashboard__nav-group-items" id="recruitment-vacancy-links" data-nav-group-panel <?= $is_active ? '' : 'hidden' ?>>
                        <?php foreach ( $item['children'] as $child ) :
                            $child_is_active = ( $is_active && $vacancy_view === $child['view'] )
                                || ( 'requests' === $child['view'] && 'recruitment-applications' === $current_page );
                            ?>
                            <a href="<?= esc_url( $child['url'] ) ?>" class="<?= $child_is_active ? 'is-active' : '' ?>" <?= $child_is_active ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label"><?= esc_html( $child['label'] ) ?></span><?php if ( 'list' === $child['view'] && $active_vacancy_count > 0 ) : ?><span class="recruitment-dashboard__nav-count" aria-label="<?= esc_attr( sprintf( '%d lowongan dalam daftar', $active_vacancy_count ) ) ?>"><?= esc_html( number_format_i18n( $active_vacancy_count ) ) ?></span><?php elseif ( 'requests' === $child['view'] && $pending_department_request_count > 0 ) : ?><span class="recruitment-dashboard__nav-count" aria-label="<?= esc_attr( sprintf( '%d pengajuan menunggu review HR', $pending_department_request_count ) ) ?>"><?= esc_html( number_format_i18n( $pending_department_request_count ) ) ?></span><?php endif; ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else : ?>
                <a href="<?= esc_url( $item['url'] ) ?>" class="<?= $is_active ? 'is-active' : '' ?>" title="<?= esc_attr( $item['label'] ) ?>" <?= $is_active ? 'aria-current="page"' : '' ?>><span class="dashicons <?= esc_attr( $item['icon'] ) ?>" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label"><?= esc_html( $item['label'] ) ?></span></a>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="recruitment-dashboard__nav-group">
            <button type="button" class="recruitment-dashboard__nav-group-toggle <?= $is_psychotest_group_active ? 'is-active' : '' ?>" data-nav-group-toggle aria-expanded="<?= $is_psychotest_group_active ? 'true' : 'false' ?>" aria-controls="recruitment-psychotest-links">
                <span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label">Psikotes</span><span class="dashicons dashicons-arrow-down-alt2 recruitment-dashboard__nav-chevron" aria-hidden="true"></span>
            </button>
            <div class="recruitment-dashboard__nav-group-items" id="recruitment-psychotest-links" data-nav-group-panel <?= $is_psychotest_group_active ? '' : 'hidden' ?>>
                <a href="<?= esc_url( recruitment_get_admin_url( 'psychotest-settings' ) ) ?>" class="<?= 'recruitment-psychotest-settings' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-psychotest-settings' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Setting Psikotes</span></a>
                <a href="<?= esc_url( recruitment_get_admin_url( 'psychotest-results' ) ) ?>" class="<?= 'recruitment-psychotest-results' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-psychotest-results' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Hasil Psikotes</span></a>
                <a href="<?= esc_url( recruitment_get_admin_url( 'question-bank' ) ) ?>" class="<?= 'recruitment-question-bank' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-question-bank' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Bank Soal</span></a>
            </div>
        </div>

        <div class="recruitment-dashboard__nav-group">
            <button type="button" class="recruitment-dashboard__nav-group-toggle <?= $is_schedule_group_active ? 'is-active' : '' ?>" data-nav-group-toggle aria-expanded="<?= $is_schedule_group_active ? 'true' : 'false' ?>" aria-controls="recruitment-schedule-links">
                <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label">Jadwal Wawancara</span><span class="dashicons dashicons-arrow-down-alt2 recruitment-dashboard__nav-chevron" aria-hidden="true"></span>
            </button>
            <div class="recruitment-dashboard__nav-group-items" id="recruitment-schedule-links" data-nav-group-panel <?= $is_schedule_group_active ? '' : 'hidden' ?>>
                <a href="<?= esc_url( recruitment_get_admin_url( 'interview-schedule' ) ) ?>" class="<?= 'recruitment-interview-schedule' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-interview-schedule' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Jadwal HR</span></a>
                <a href="<?= esc_url( recruitment_get_admin_url( 'interview-schedule-user' ) ) ?>" class="<?= 'recruitment-interview-schedule-user' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-interview-schedule-user' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Jadwal User</span></a>
            </div>
        </div>

        <div class="recruitment-dashboard__nav-group">
            <button type="button" class="recruitment-dashboard__nav-group-toggle <?= $is_management_group_active ? 'is-active' : '' ?>" data-nav-group-toggle aria-expanded="<?= $is_management_group_active ? 'true' : 'false' ?>" aria-controls="recruitment-management-links">
                <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><span class="recruitment-dashboard__nav-label">Pengaturan &amp; Akun</span><span class="dashicons dashicons-arrow-down-alt2 recruitment-dashboard__nav-chevron" aria-hidden="true"></span>
            </button>
            <div class="recruitment-dashboard__nav-group-items" id="recruitment-management-links" data-nav-group-panel <?= $is_management_group_active ? '' : 'hidden' ?>>
                <a href="<?= esc_url( admin_url( 'admin.php?page=recruitment-user-management' ) ) ?>" class="<?= 'recruitment-user-management' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-user-management' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Akun Admin User</span></a>
                <a href="<?= esc_url( admin_url( 'admin.php?page=recruitment-hr-profile' ) ) ?>" class="<?= 'recruitment-hr-profile' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-hr-profile' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Profil Admin HR</span></a>
                <a href="<?= esc_url( recruitment_get_admin_url( 'settings' ) ) ?>" class="<?= 'recruitment-settings' === $current_page ? 'is-active' : '' ?>" <?= 'recruitment-settings' === $current_page ? 'aria-current="page"' : '' ?>><span class="recruitment-dashboard__nav-label">Email Recruitment</span></a>
            </div>
        </div>
    </nav>
    <div class="recruitment-dashboard__sidebar-footer">
        <button type="button" data-sidebar-collapse aria-expanded="true" title="Ciutkan navigasi">
            <span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
            <span class="recruitment-dashboard__nav-label">Ciutkan</span>
        </button>
    </div>
</aside>
