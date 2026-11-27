<?php
/**
 * Settings helper for ForgeHub Bulk Price Editor.
 *
 * @package ForgeHub_Bulk_Price_Editor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_BPE_Settings
 */
class WPFH_BPE_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'wpfh_bpe_settings';

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'per_page'            => 50,
			'prevent_negative'    => 1,
			'sale_below_regular'  => 1,
			'default_rounding'    => 'none',
			'auto_snapshot'       => 1,
		);
	}

	/**
	 * Retrieve merged plugin settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize and save settings.
	 *
	 * @param array $raw Raw input array.
	 * @return array Sanitized settings.
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$allowed_rounding = array( 'none', '99', '95', '90', '50', 'whole' );
		$rounding         = isset( $raw['default_rounding'] ) ? sanitize_key( $raw['default_rounding'] ) : 'none';
		if ( ! in_array( $rounding, $allowed_rounding, true ) ) {
			$rounding = 'none';
		}

		$per_page = isset( $raw['per_page'] ) ? absint( $raw['per_page'] ) : 50;
		$per_page = max( 10, min( 200, $per_page ) );

		return array(
			'per_page'           => $per_page,
			'prevent_negative'   => ! empty( $raw['prevent_negative'] ) ? 1 : 0,
			'sale_below_regular' => ! empty( $raw['sale_below_regular'] ) ? 1 : 0,
			'default_rounding'   => $rounding,
			'auto_snapshot'      => ! empty( $raw['auto_snapshot'] ) ? 1 : 0,
		);
	}
}
