<?php
/**
 * WPForms form exports importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPForms form exports.
 */
class Conjure_WPForms_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File or directory.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! defined( 'WPFORMS_VERSION' ) ) {
			return new WP_Error( 'wpforms_inactive', __( 'WPForms is not active. Form import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ( ! is_dir( $source ) && ! file_exists( $source ) ) ) {
			return new WP_Error( 'wpforms_missing', __( 'WPForms import file was not found.', 'conjurewp' ) );
		}

		if ( is_dir( $source ) ) {
			$imported = 0;
			foreach ( Conjure_Import_Archive_Helper::collect_files( $source, array( 'json' ) ) as $file ) {
				if ( true === self::import_file( $file ) ) {
					++$imported;
				}
			}
			return $imported > 0 ? true : new WP_Error( 'wpforms_empty', __( 'No WPForms JSON files were found.', 'conjurewp' ) );
		}

		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

		if ( 'zip' === $extension ) {
			$extract_to = Conjure_Import_Archive_Helper::extract_zip( $source, 'conjure-wpforms-' );
			if ( is_wp_error( $extract_to ) ) {
				return $extract_to;
			}
			$result = self::import( $extract_to );
			Conjure_Import_Archive_Helper::remove_directory( $extract_to );
			return $result;
		}

		return self::import_file( $source );
	}

	/**
	 * Import connector data.
	 *
	 * @param string $file_path JSON path.
	 * @return bool|WP_Error
	 */
	protected static function import_file( $file_path ) {
		$data = Conjure_Import_Archive_Helper::read_json_file( $file_path );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! function_exists( 'wpforms' ) ) {
			return new WP_Error( 'wpforms_unavailable', __( 'WPForms is not available.', 'conjurewp' ) );
		}

		$forms    = isset( $data['forms'] ) && is_array( $data['forms'] ) ? $data['forms'] : array( $data );
		$imported = 0;

		foreach ( $forms as $form ) {
			if ( ! is_array( $form ) ) {
				continue;
			}

			$title    = ! empty( $form['settings']['form_title'] ) ? $form['settings']['form_title'] : __( 'Imported form', 'conjurewp' );
			$fields   = isset( $form['fields'] ) ? $form['fields'] : array();
			$settings = isset( $form['settings'] ) ? $form['settings'] : array();

			$form_id = wpforms()->form->add( $title, array(), array( 'status' => 'publish' ) );

			if ( ! $form_id ) {
				continue;
			}

			$save = array(
				'fields'   => $fields,
				'settings' => $settings,
			);

			wpforms()->form->update( $form_id, $save );
			++$imported;
		}

		return $imported > 0 ? true : new WP_Error( 'wpforms_empty', __( 'No WPForms could be imported.', 'conjurewp' ) );
	}
}
