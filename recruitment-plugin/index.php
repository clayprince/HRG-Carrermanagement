<?php
declare(strict_types=1);

$wordpress_bootstrap = dirname( __DIR__, 4 ) . DIRECTORY_SEPARATOR . 'wp-load.php';
if ( ! defined( 'ABSPATH' ) && is_file( $wordpress_bootstrap ) ) {
    require_once $wordpress_bootstrap;
}

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! defined( 'RECRUITMENT_PLUGIN_PATH' ) ) {
    define( 'RECRUITMENT_PLUGIN_PATH', __DIR__ . '/' );
}

if ( ! defined( 'RECRUITMENT_PLUGIN_URL' ) ) {
    $request_uri = $_SERVER['REQUEST_URI'] ?? '/';
    $base_path = preg_replace( '#/[^/]+$#', '', parse_url( $request_uri, PHP_URL_PATH ) ?: '/' );
    $base_path = '/' === $base_path ? '' : $base_path;
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base_url = 'http://' . $host . $base_path;
    define( 'RECRUITMENT_PLUGIN_URL', rtrim( $base_url, '/' ) . '/' );
}

if ( defined( 'WPINC' ) && ! defined( 'RECRUITMENT_STANDALONE_FRONT_CONTROLLER' ) ) {
    $script_path = parse_url( $_SERVER['SCRIPT_NAME'] ?? $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH );
    $plugin_path = rtrim( str_replace( '\\', '/', dirname( (string) $script_path ) ), '/' ) . '/';
    $scheme = ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) ? 'https' : 'http';
    $host = (string) ( $_SERVER['HTTP_HOST'] ?? 'localhost' );
    define( 'RECRUITMENT_STANDALONE_PLUGIN_URL', $scheme . '://' . $host . $plugin_path );
    define( 'RECRUITMENT_STANDALONE_FRONT_CONTROLLER', RECRUITMENT_STANDALONE_PLUGIN_URL . 'index.php' );
}

if ( ! defined( 'RECRUITMENT_SANDBOX' ) ) {
    define( 'RECRUITMENT_SANDBOX', '1' === getenv( 'RECRUITMENT_SANDBOX' ) );
}

if ( ! defined( 'WPINC' ) ) {
    ob_start();
    session_start();
    if ( empty( $_SESSION['recruitment_logout_nonce'] ) ) {
        $_SESSION['recruitment_logout_nonce'] = bin2hex( random_bytes( 32 ) );
    }
}

// Load core dependencies.
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/class-database.php';
require_once __DIR__ . '/includes/class-applicant-profile.php';
require_once __DIR__ . '/includes/class-application.php';
require_once __DIR__ . '/includes/class-auth.php';
require_once __DIR__ . '/includes/class-router.php';
require_once __DIR__ . '/includes/class-plugin.php';

if ( defined( 'WPINC' )
    && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
    && in_array( sanitize_key( wp_unslash( $_GET['recruitment_page'] ?? $_GET['page'] ?? '' ) ), [ 'applicant-login', 'applicant-register', 'account-profile' ], true )
) {
    ( new Recruitment_Plugin() )->handle_applicant_account();
}

$auth   = new Recruitment_Auth();
$requested_page = sanitize_key( $_GET['page'] ?? $_GET['recruitment_page'] ?? 'careers' );
$requested_path = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
if ( '/interview-booking' === rtrim( (string) $requested_path, '/' ) ) {
    $requested_page = 'interview-booking';
}
$page = [
    'application' => 'application-form',
    'tracking' => 'application-process',
][ $requested_page ] ?? $requested_page;

if (
    'logout' === $page
    && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
    && hash_equals(
        (string) $_SESSION['recruitment_logout_nonce'],
        (string) ( $_POST['logout_nonce'] ?? '' )
    )
) {
    $auth->logout();
    header( 'Location: ?page=login' );
    exit;
}
if ( 'logout' === $page ) {
    http_response_code( 405 );
    exit( 'Logout requires a valid POST request.' );
}

$error = null;
if ( $page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
    if ( $auth->login( $_POST['username'] ?? '', $_POST['password'] ?? '' ) ) {
        header( 'Location: ?page=dashboard' );
        exit;
    }
    $error = 'Username atau password salah. Silakan coba lagi.';
}

?><!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DAW Recruitment</title>
    <link rel="stylesheet" href="<?= esc_url( recruitment_get_plugin_url( 'assets/css/public.css?v=' . ( file_exists( recruitment_get_plugin_path( 'assets/css/public.css' ) ) ? filemtime( recruitment_get_plugin_path( 'assets/css/public.css' ) ) : '1.0' ) ) ) ?>">
    <script src="<?= esc_url( recruitment_get_plugin_url( 'assets/js/public.js' ) ) ?>" defer></script>
    <?php if ( in_array( $page, [ 'login', 'dashboard', 'vacancies', 'applicants', 'applications', 'user-interview', 'interview-schedule', 'interview-schedule-user', 'settings' ], true ) ) : ?>
        <link rel="stylesheet" href="<?= esc_url( recruitment_get_plugin_url( 'assets/css/admin.css' ) ) ?>">
    <?php endif; ?>
    <?php if ( in_array( $page, [ 'user-interview', 'vacancies', 'interview-schedule', 'interview-schedule-user' ], true ) ) : ?>
        <script src="<?= esc_url( recruitment_get_plugin_url( 'assets/js/admin.js' ) ) ?>" defer></script>
    <?php endif; ?>
</head>
<body>
<?php
$router = new Recruitment_Router();
$router->render( $page, [ 'error' => $error ] );
?>
</body>
</html>
