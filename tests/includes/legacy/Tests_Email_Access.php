<?php

use Give\DonorDashboards\Helpers;

/**
 * @group give_email_access
 */
class Tests_Email_Access extends Give_Unit_Test_Case {

	/**
	 * Set up tests.
	 */
	public function setUp(): void {

		parent::setUp();

		wp_set_current_user( 0 );

		unset( $_GET['give_nl'], $_COOKIE['give_nl'], $_POST['give_email'], $_POST['_wpnonce'] );

	}

	/**
	 * A crafted give_nl[]= parameter arrives as an array; get_token() must coerce it to an empty string.
	 *
	 * @since 4.16.7
	 */
	public function test_get_token_coerces_array_input_to_empty_string() {

		$_GET['give_nl'] = [ '' ];

		$this->assertSame( '', Give()->email_access->get_token() );

	}

	/**
	 * A missing token must return an empty string.
	 *
	 * @since 4.16.7
	 */
	public function test_get_token_returns_empty_string_when_token_is_missing() {

		$this->assertSame( '', Give()->email_access->get_token() );

	}

	/**
	 * is_valid_token() must reject an array token (give_nl[]=) without querying the database.
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_token_rejects_array_token() {

		$this->assertFalse( Give()->email_access->is_valid_token( [ '' ] ) );
		$this->assertFalse( Give()->email_access->is_valid_token( [ 'any-token' ] ) );

	}

	/**
	 * is_valid_token() must reject an empty string token (give_nl=).
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_token_rejects_empty_string_token() {

		$this->assertFalse( Give()->email_access->is_valid_token( '' ) );

	}

	/**
	 * is_valid_token() must still accept a real, non-empty string token.
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_token_accepts_valid_token() {

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Email Access Donor',
				'email'   => 'email-access-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'email-access-donor@example.org', 'abcdefghijklmnopqrst' );

		$this->assertTrue( Give()->email_access->is_valid_token( 'abcdefghijklmnopqrst' ) );
		$this->assertSame( 'email-access-donor@example.org', Give()->email_access->token_email );

	}

	/**
	 * is_valid_verify_key() must reject an array token (give_nl[]=).
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_verify_key_rejects_array_token() {

		$this->assertFalse( Give()->email_access->is_valid_verify_key( [ '' ] ) );
		$this->assertFalse( Give()->email_access->is_valid_verify_key( [ 'any-token' ] ) );

	}

	/**
	 * is_valid_verify_key() must reject an empty string token (give_nl=).
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_verify_key_rejects_empty_string_token() {

		$this->assertFalse( Give()->email_access->is_valid_verify_key( '' ) );

	}

	/**
	 * is_valid_token() must reject tokens outside the generated format.
	 *
	 * @since 4.20.0.1
	 */
	public function test_is_valid_token_rejects_invisible_character_token() {

		Give()->email_access->init();

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Invisible Token Donor',
				'email'   => 'invisible-token-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'invisible-token-donor@example.org', "\xC2\xAD" );

		$this->assertFalse( Give()->email_access->is_valid_token( "\xC2\xAD" ) );

	}

	/**
	 * is_valid_verify_key() must reject tokens outside the generated format.
	 *
	 * @since 4.20.0.1
	 */
	public function test_is_valid_verify_key_rejects_invisible_character_token() {

		Give()->email_access->init();

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Invisible Verify Key Donor',
				'email'   => 'invisible-verify-key-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'invisible-verify-key-donor@example.org', "\xE2\x80\x8B" );

		$this->assertFalse( Give()->email_access->is_valid_verify_key( "\xE2\x80\x8B" ) );

	}

	/**
	 * is_valid_verify_key() must still accept and consume a real, non-empty string key.
	 *
	 * @since 4.16.7
	 */
	public function test_is_valid_verify_key_accepts_valid_key() {

		global $wpdb;

		Give()->email_access->init();

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Verify Key Donor',
				'email'   => 'verify-key-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'verify-key-donor@example.org', 'abcdefghijklmnopqrst' );

		$this->assertTrue( Give()->email_access->is_valid_verify_key( 'abcdefghijklmnopqrst' ) );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT verify_key, token FROM {$wpdb->donors} WHERE id = %d", $donor_id ) );
		$this->assertSame( '', $row->verify_key );
		$this->assertSame( 'abcdefghijklmnopqrst', $row->token );

	}

	/**
	 * is_valid_verify_key() must reject a verify key older than the token expiration window,
	 * and must not consume it.
	 *
	 * @since 4.18.0
	 */
	public function test_is_valid_verify_key_rejects_expired_key() {

		global $wpdb;

		Give()->email_access->init();

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Expired Key Donor',
				'email'   => 'expired-key-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'expired-key-donor@example.org', 'expiredtokenabcdefgh' );

		// Backdate the key beyond the token expiration window.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->donors} SET verify_throttle = %s WHERE id = %d",
				date( 'Y-m-d H:i:s', time() - 7200 - 60 ),
				$donor_id
			)
		);

		$this->assertFalse( Give()->email_access->is_valid_verify_key( 'expiredtokenabcdefgh' ) );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT verify_key, token FROM {$wpdb->donors} WHERE id = %d", $donor_id ) );
		$this->assertSame( 'expiredtokenabcdefgh', $row->verify_key );
		$this->assertSame( '', $row->token );

	}

	/**
	 * The donor-dashboard permission callback must deny a crafted give_nl[]= array token.
	 *
	 * @since 4.16.7
	 */
	public function test_is_donor_logged_in_rejects_array_token() {

		give_update_option( 'email_access', 'enabled' );

		$_GET['give_nl'] = [ '' ];

		$this->assertFalse( Helpers::isDonorLoggedIn() );

	}

	/**
	 * The donor-dashboard permission callback must deny an empty give_nl= token.
	 *
	 * @since 4.16.7
	 */
	public function test_is_donor_logged_in_rejects_empty_string_token() {

		give_update_option( 'email_access', 'enabled' );

		$_GET['give_nl'] = '';

		$this->assertFalse( Helpers::isDonorLoggedIn() );

	}

	/**
	 * The donor-dashboard permission callback must still grant access to a real token.
	 *
	 * @since 4.16.7
	 */
	public function test_is_donor_logged_in_accepts_valid_token() {

		give_update_option( 'email_access', 'enabled' );

		$donor_id = Give()->donors->add(
			[
				'name'    => 'Dashboard Donor',
				'email'   => 'dashboard-donor@example.org',
				'user_id' => 0,
			]
		);

		Give()->email_access->set_verify_key( $donor_id, 'dashboard-donor@example.org', 'abcdefghijklmnopqrst' );

		$_GET['give_nl'] = 'abcdefghijklmnopqrst';

		$this->assertTrue( Helpers::isDonorLoggedIn() );

	}

}
