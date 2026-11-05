<?php
/**
 * WP Rocket settings importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Rocket settings JSON.
 */
class Conjure_WP_Rocket_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'WP_ROCKET_VERSION' ) ) {
			return new WP_Error( 'wp_rocket_inactive', __( 'WP Rocket is not active. Settings import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'wp_rocket_missing', __( 'WP Rocket settings file was not found.', 'conjurewp' ) );
		}

		$data = Conjure_Import_Archive_Helper::read_json_file( $source );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$data = $data['settings'];
		}

		if ( empty( $data ) || ! is_array( $data ) ) {
			return new WP_Error( 'wp_rocket_invalid', __( 'The WP Rocket settings file is empty or invalid.', 'conjurewp' ) );
		}

		update_option( 'wp_rocket_settings', $data );

		if ( function_exists( 'rocket_generate_config_file' ) ) {
			rocket_generate_config_file();
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		return true;
	}
}
