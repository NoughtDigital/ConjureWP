<?php
/**
 * Contact Form 7 forms importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Form 7 forms.
 */
class Conjure_CF7_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File or directory.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7' ) ) ) {
			return new WP_Error( 'cf7_inactive', __( 'Contact Form 7 is not active. Form import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ( ! is_dir( $source ) && ! file_exists( $source ) ) ) {
			return new WP_Error( 'cf7_missing', __( 'Contact Form 7 import file was not found.', 'conjurewp' ) );
		}

		if ( is_dir( $source ) ) {
			$imported = 0;
			foreach ( Conjure_Import_Archive_Helper::collect_files( $source, array( 'txt', 'json' ) ) as $file ) {
				$result = self::import_file( $file );
				if ( true === $result ) {
					++$imported;
				}
			}
			return $imported > 0 ? true : new WP_Error( 'cf7_empty', __( 'No Contact Form 7 files were found.', 'conjurewp' ) );
		}

		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

		if ( 'zip' === $extension ) {
			$extract_to = Conjure_Import_Archive_Helper::extract_zip( $source, 'conjure-cf7-' );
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
	 * @param string $file_path File path.
	 * @return bool|WP_Error
	 */
	protected static function import_file( $file_path ) {
		$extension = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );

		if ( 'json' === $extension ) {
			$data = Conjure_Import_Archive_Helper::read_json_file( $file_path );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			return self::import_properties( $data );
		}

		$raw = file_get_contents( $file_path );

		if ( false === $raw ) {
			return new WP_Error( 'cf7_read_failed', __( 'Could not read the Contact Form 7 export file.', 'conjurewp' ) );
		}

		return self::import_export_text( $raw, basename( $file_path, '.txt' ) );
	}

	/**
	 * Import connector data.
	 *
	 * @param string $raw   Export text.
	 * @param string $title Form title fallback.
	 * @return bool|WP_Error
	 */
	protected static function import_export_text( $raw, $title = '' ) {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return new WP_Error( 'cf7_unavailable', __( 'Contact Form 7 is not available.', 'conjurewp' ) );
		}

		$contact_form = WPCF7_ContactForm::get_template(
			array(
				'title' => $title ? $title : __( 'Imported form', 'conjurewp' ),
			)
		);

		$properties         = $contact_form->get_properties();
		$properties['form'] = trim( $raw );
		$contact_form->set_properties( $properties );
		$result = $contact_form->save();

		if ( ! $result ) {
			return new WP_Error( 'cf7_save_failed', __( 'Could not save the Contact Form 7 form.', 'conjurewp' ) );
		}

		return true;
	}

	/**
	 * Import connector data.
	 *
	 * @param array $data Form properties.
	 * @return bool|WP_Error
	 */
	protected static function import_properties( $data ) {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return new WP_Error( 'cf7_unavailable', __( 'Contact Form 7 is not available.', 'conjurewp' ) );
		}

		$title        = ! empty( $data['title'] ) ? $data['title'] : __( 'Imported form', 'conjurewp' );
		$contact_form = WPCF7_ContactForm::get_template( array( 'title' => $title ) );
		$properties   = $contact_form->get_properties();

		foreach ( array( 'form', 'mail', 'mail_2', 'messages', 'additional_settings' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$properties[ $key ] = $data[ $key ];
			}
		}

		$contact_form->set_properties( $properties );

		if ( ! $contact_form->save() ) {
			return new WP_Error( 'cf7_save_failed', __( 'Could not save the Contact Form 7 form.', 'conjurewp' ) );
		}

		return true;
	}
}
