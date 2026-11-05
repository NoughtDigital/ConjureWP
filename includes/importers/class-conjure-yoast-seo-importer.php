<?php
/**
 * Yoast SEO settings importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast SEO settings export.
 */
class Conjure_Yoast_SEO_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return new WP_Error( 'yoast_inactive', __( 'Yoast SEO is not active. Settings import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'yoast_missing', __( 'Yoast SEO settings file was not found.', 'conjurewp' ) );
		}

		$data = Conjure_Import_Archive_Helper::read_json_file( $source );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( class_exists( 'WPSEO_Options' ) ) {
			if ( method_exists( 'WPSEO_Options', 'import' ) ) {
				WPSEO_Options::import( $data );
				return true;
			}

			if ( method_exists( 'WPSEO_Options', 'initialize' ) ) {
				WPSEO_Options::initialize();
			}
		}

		foreach ( $data as $option_name => $value ) {
			if ( is_string( $option_name ) && 0 === strpos( $option_name, 'wpseo' ) ) {
				update_option( $option_name, $value );
			}
		}

		return true;
	}
}
