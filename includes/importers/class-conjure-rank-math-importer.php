<?php
/**
 * Rank Math SEO settings importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rank Math SEO settings export.
 */
class Conjure_Rank_Math_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'RANK_MATH_VERSION' ) ) {
			return new WP_Error( 'rank_math_inactive', __( 'Rank Math is not active. Settings import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'rank_math_missing', __( 'Rank Math settings file was not found.', 'conjurewp' ) );
		}

		$data = Conjure_Import_Archive_Helper::read_json_file( $source );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$data = $data['settings'];
		}

		if ( isset( $data['general'] ) ) {
			update_option( 'rank-math-options-general', $data['general'] );
		}

		if ( isset( $data['modules'] ) ) {
			update_option( 'rank_math_modules', $data['modules'] );
		}

		if ( ! isset( $data['general'] ) ) {
			update_option( 'rank_math_options', $data );
		}

		if ( class_exists( 'RankMath\Helper' ) && method_exists( 'RankMath\Helper', 'clear_cache' ) ) {
			\RankMath\Helper::clear_cache();
		}

		return true;
	}
}
