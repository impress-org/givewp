<?php
/**
 * Core Settings Export Class
 *
 * This class handles the export of Give's core settings
 *
 * @package     Give
 * @subpackage  Admin/Reports
 * @copyright   Copyright (c) 2016, GiveWP
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @since       1.8.17
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Give_Core_Settings_Export Class
 *
 * @since 1.8.17
 */
class Give_Core_Settings_Export extends Give_Export {

	/**
	 * Our export type. Used for export-type specific filters/actions
	 *
	 * @var string
	 * @since 1.8.17
	 */
	public $export_type = 'settings';

	/**
	 * Set the export headers
	 *
	 * @access public
	 * @since 4.19.1 Use gmdate() and wp_date() instead of date().
	 * @since  1.8.17
	 * @return void
	 */
	public function headers() {
		give_ignore_user_abort();

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . apply_filters( 'give_core_settings_export_filename', 'give-export-' . $this->export_type . '-' . wp_date( 'n', null, new DateTimeZone( 'UTC' ) ) . '-' . wp_date( 'Y', null, new DateTimeZone( 'UTC' ) ) ) . '.json' );
		header( 'Expires: 0' );
	}

	/**
	 * Include a nonce check when authenticating
	 *
	 * @since 4.19.1
	 *
	 * @return bool
	 */
	public function can_export() {
		$nonce = isset( $_POST['give-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['give-nonce'] ) ) : '';

		return parent::can_export() && wp_verify_nonce( $nonce, 'give_core_settings_export' );
	}

	/**
	 * Prints Give's core settings in JSON format
	 *
	 * @access public
	 * @since 4.21.0.1 Leave out the Stripe secret keys.
	 * @since 4.19.1 Sanitize the excluded settings; export() verifies the nonce before this runs.
	 * @since 1.8.17
	 */
	public function json_core_settings_export() {
		$settings_excludes = isset( $_POST['settings_export_excludes'] ) ? give_clean( $_POST['settings_export_excludes'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by Give_Core_Settings_Export::can_export() in export() before this runs. give_clean() unslashes and sanitizes with sanitize_text_field(), and drops serialized data.
		$give_settings     = give( \Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage::class )->removeKeys( Give_Cache_Setting::get_settings() );

		if ( is_array( $settings_excludes ) && ! empty( $settings_excludes ) ) {
			foreach ( $settings_excludes as $key => $value ) {
				if ( give_is_setting_enabled( $value ) ) {
					unset( $give_settings[ $key ] );
				}
			}
		}

		echo wp_json_encode( $give_settings );
	}

	/**
	 * Get the Export Data
	 *
	 * @access public
	 * @since  1.8.17
	 */
	public function export() {
		if ( ! $this->can_export() ) {
			wp_die(
				esc_html__( 'You do not have permission to export data.', 'give' ),
				esc_html__( 'Error', 'give' ),
				array( 'response' => 403 )
			);
		}

		// Set headers.
		$this->headers();

		$this->json_core_settings_export();

		give_die();
	}
}
