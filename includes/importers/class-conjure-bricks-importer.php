<?php
/**
 * Bricks templates importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bricks builder templates.
 */
class Conjure_Bricks_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source File or directory.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! ( defined( 'BRICKS_VERSION' ) || class_exists( 'Bricks\Theme' ) ) ) {
			return new WP_Error( 'bricks_inactive', __( 'Bricks is not active. Template import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ( ! is_dir( $source ) && ! file_exists( $source ) ) ) {
			return new WP_Error( 'bricks_missing', __( 'Bricks import file was not found.', 'conjurewp' ) );
		}

		if ( is_dir( $source ) ) {
			$imported = 0;
			foreach ( Conjure_Import_Archive_Helper::collect_files( $source, array( 'json' ) ) as $file ) {
				if ( true === self::import_file( $file ) ) {
					++$imported;
				}
			}
			return $imported > 0 ? true : new WP_Error( 'bricks_empty', __( 'No Bricks template JSON files were found.', 'conjurewp' ) );
		}

		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

		if ( 'zip' === $extension ) {
			$extract_to = Conjure_Import_Archive_Helper::extract_zip( $source, 'conjure-bricks-' );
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

		$title   = ! empty( $data['title'] ) ? $data['title'] : basename( $file_path, '.json' );
		$content = isset( $data['content'] ) ? $data['content'] : $data;

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => 'bricks_template',
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$meta_key = defined( 'BRICKS_DB_PAGE_CONTENT' ) ? BRICKS_DB_PAGE_CONTENT : '_bricks_page_content_2';
		update_post_meta( $post_id, $meta_key, $content );

		if ( ! empty( $data['globalClasses'] ) ) {
			update_post_meta( $post_id, '_bricks_global_classes', $data['globalClasses'] );
		}

		return true;
	}
}
