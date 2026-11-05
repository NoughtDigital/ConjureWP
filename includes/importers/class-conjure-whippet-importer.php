<?php
/**
 * Whippet performance settings importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whippet performance settings JSON.
 */
class Conjure_Whippet_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'WHIPPET_VERSION' ) ) {
			return new WP_Error( 'whippet_inactive', __( 'Whippet is not active. Settings import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'whippet_missing', __( 'Whippet settings file was not found.', 'conjurewp' ) );
		}

		$data = Conjure_Import_Archive_Helper::read_json_file( $source );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$updated = 0;
		$options = isset( $data['options'] ) && is_array( $data['options'] ) ? $data['options'] : $data;

		foreach ( $options as $option_name => $value ) {
			if ( ! is_string( $option_name ) ) {
				continue;
			}

			// Never allow an imported demo to write arbitrary options.
			$allowed = 0 === strpos( $option_name, 'whippet' );
			$allowed = (bool) apply_filters( 'conjurewp_whippet_option_allowed', $allowed, $option_name, $value );

			if ( ! $allowed ) {
				continue;
			}

			update_option( $option_name, $value );
			++$updated;
		}

		if ( $updated < 1 && ! empty( $data ) ) {
			update_option( 'whippet_settings', $data );
			$updated = 1;
		}

		return $updated > 0 ? true : new WP_Error( 'whippet_invalid', __( 'No Whippet settings could be applied from the file.', 'conjurewp' ) );
	}
}
