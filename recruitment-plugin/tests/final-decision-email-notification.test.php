<?php

$GLOBALS['daw_test_options'] = [];

function get_option( string $name, $default = false ) {
	return $GLOBALS['daw_test_options'][ $name ] ?? $default;
}

function update_option( string $name, $value, $autoload = null ): bool {
	if ( isset( $GLOBALS['daw_test_options'][ $name ] ) && $GLOBALS['daw_test_options'][ $name ] === $value ) {
		return false;
	}
	$GLOBALS['daw_test_options'][ $name ] = $value;
	return true;
}

function add_option( string $name, $value, string $deprecated = '', $autoload = 'yes' ): bool {
	if ( array_key_exists( $name, $GLOBALS['daw_test_options'] ) ) {
		return false;
	}
	$GLOBALS['daw_test_options'][ $name ] = $value;
	return true;
}

require_once dirname( __DIR__ ) . '/includes/helpers.php';

$application_id = '501';
$event_key = str_repeat( 'a', 64 );
$record = [
	'status' => 'sent',
	'decision' => 'DITERIMA',
	'event_key' => $event_key,
	'sent_at' => (string) time(),
];

if ( ! recruitment_save_final_decision_email_record( $application_id, $record ) ) {
	throw new RuntimeException( 'A valid final decision email record should be saved.' );
}
if ( ! recruitment_final_decision_email_is_sent( $application_id, $event_key, 'DITERIMA' ) ) {
	throw new RuntimeException( 'A sent email must unlock only its matching final decision event.' );
}
if (
	! recruitment_save_final_decision_email_record(
		$application_id,
		[
			'status' => 'sending',
			'decision' => 'DITERIMA',
			'event_key' => $event_key,
			'sent_at' => (string) time(),
			'attempted_at' => (string) time(),
		]
	)
	|| ! recruitment_final_decision_email_is_sent( $application_id, $event_key, 'DITERIMA' )
) {
	throw new RuntimeException( 'A retry must not hide a previously delivered result while in progress.' );
}
if ( recruitment_final_decision_email_is_sent( $application_id, str_repeat( 'b', 64 ), 'DITERIMA' ) ) {
	throw new RuntimeException( 'An email for a different final event must not unlock the result.' );
}
if ( recruitment_final_decision_email_is_sent( $application_id, $event_key, 'DITOLAK' ) ) {
	throw new RuntimeException( 'An email for a different decision must not unlock the result.' );
}
if ( recruitment_save_final_decision_email_record( '0', $record ) ) {
	throw new RuntimeException( 'An invalid application identifier must not be stored.' );
}
if ( ! recruitment_mark_application_result_viewed( '32', $application_id, $event_key, 100 ) ) {
	throw new RuntimeException( 'A first result view must be saved.' );
}
if (
	! recruitment_mark_application_result_viewed( '32', $application_id, $event_key, 101 )
	|| 101 !== recruitment_get_application_result_viewed_at( '32', $application_id, $event_key )
) {
	throw new RuntimeException( 'An old pre-notification view must be advanced to the current notification view.' );
}

echo "Final decision email notification checks passed.\n";
