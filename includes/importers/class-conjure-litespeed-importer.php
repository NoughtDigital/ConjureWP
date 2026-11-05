<?php
/**
 * LiteSpeed Cache configuration importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LiteSpeed Cache configuration.
 */
class Conjure_LiteSpeed_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'LSCWP_V' ) ) {
			return new WP_Error( 'litespeed_inactive', __( 'LiteSpeed Cache is not active. Config import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'litespeed_missing', __( 'LiteSpeed Cache config file was not found.', 'conjurewp' ) );
		}

		if ( class_exists( 'LiteSpeed\Import' ) && method_exists( 'LiteSpeed\Import', 'import' ) ) {
			$result = \LiteSpeed\Import::import( $source );
			return $result ? true : new WP_Error( 'litespeed_failed', __( 'LiteSpeed Cache could not import the configuration file.', 'conjurewp' ) );
		}

		$raw  = file_get_contents( $source );
		$data = function_exists( 'conjurewp_json_decode' ) ? conjurewp_json_decode( $raw, true ) : json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'litespeed_invalid', __( 'LiteSpeed Cache config file is not valid JSON.', 'conjurewp' ) );
		}

		update_option( 'litespeed.conf', $data );

		return true;
	}
}
