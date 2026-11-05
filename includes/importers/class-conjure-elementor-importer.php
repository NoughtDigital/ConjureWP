<?php
/**
 * Elementor templates and kits importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor templates and kits.
 */
class Conjure_Elementor_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File or directory path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) ) ) {
			return new WP_Error( 'elementor_inactive', __( 'Elementor is not active. Template import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) ) {
			return new WP_Error( 'elementor_missing', __( 'Elementor import file was not found.', 'conjurewp' ) );
		}

		if ( is_dir( $source ) ) {
			return self::import_directory( $source );
		}

		if ( ! file_exists( $source ) ) {
			return new WP_Error( 'elementor_missing', __( 'Elementor import file was not found.', 'conjurewp' ) );
		}

		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

		if ( 'zip' === $extension ) {
			return self::import_zip( $source );
		}

		if ( 'json' === $extension ) {
			return self::import_json_file( $source );
		}

		return new WP_Error( 'elementor_invalid_type', __( 'Elementor import requires a .json or .zip file.', 'conjurewp' ) );
	}

	/**
	 * Import connector data.
	 *
	 * @param string $file_path JSON path.
	 * @return bool|WP_Error
	 */
	protected static function import_json_file( $file_path ) {
		$data = Conjure_Import_Archive_Helper::read_json_file( $file_path );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$imported = self::import_template_data( $data );

		return $imported > 0 ? true : new WP_Error( 'elementor_empty', __( 'No Elementor templates could be imported.', 'conjurewp' ) );
	}

	/**
	 * Import connector data.
	 *
	 * @param string $directory Directory.
	 * @return bool|WP_Error
	 */
	protected static function import_directory( $directory ) {
		$imported = 0;

		foreach ( Conjure_Import_Archive_Helper::collect_files( $directory, array( 'json' ) ) as $file ) {
			$result = self::import_json_file( $file );

			if ( true === $result ) {
				++$imported;
			}
		}

		if ( $imported < 1 ) {
			return new WP_Error( 'elementor_empty', __( 'No Elementor template JSON files were found.', 'conjurewp' ) );
		}

		return true;
	}

	/**
	 * Import connector data.
	 *
	 * @param string $zip_path Zip path.
	 * @return bool|WP_Error
	 */
	protected static function import_zip( $zip_path ) {
		$extract_to = Conjure_Import_Archive_Helper::extract_zip( $zip_path, 'conjure-elementor-' );

		if ( is_wp_error( $extract_to ) ) {
			return $extract_to;
		}

		$result = self::import_directory( $extract_to );
		Conjure_Import_Archive_Helper::remove_directory( $extract_to );

		return $result;
	}

	/**
	 * Import connector data.
	 *
	 * @param array $data Template payload.
	 * @return int
	 */
	protected static function import_template_data( $data ) {
		if ( empty( $data ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return 0;
		}

		$manager = \Elementor\Plugin::$instance->templates_manager;
		$items   = array();

		if ( isset( $data['content'] ) || isset( $data['title'] ) ) {
			$items[] = $data;
		} else {
			foreach ( $data as $key => $item ) {
				if ( 'version' === $key || ! is_array( $item ) ) {
					continue;
				}
				$items[] = $item;
			}
		}

		$imported = 0;

		foreach ( $items as $item ) {
			$result = $manager->import_template(
				array(
					'fileData' => $item,
					'fileName' => sanitize_file_name( ( isset( $item['title'] ) ? $item['title'] : 'template' ) . '.json' ),
				)
			);

			if ( ! is_wp_error( $result ) && ! empty( $result ) ) {
				++$imported;
			}
		}

		return $imported;
	}
}
