<?php
/**
 * WooCommerce product CSV importer.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce product CSV (requires WooCommerce).
 */
class Conjure_WooCommerce_Importer {

	/**
	 * Import connector data.
	 *
	 * @param string $source CSV file path.
	 * @return bool|WP_Error
	 */
	public static function import( $source ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'woocommerce_inactive', __( 'WooCommerce is not active. Product import was skipped.', 'conjurewp' ) );
		}

		if ( empty( $source ) || ! file_exists( $source ) ) {
			return new WP_Error( 'woocommerce_missing', __( 'WooCommerce product file was not found.', 'conjurewp' ) );
		}

		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

		if ( 'zip' === $extension ) {
			$extract_to = Conjure_Import_Archive_Helper::extract_zip( $source, 'conjure-woocommerce-' );
			if ( is_wp_error( $extract_to ) ) {
				return $extract_to;
			}
			foreach ( Conjure_Import_Archive_Helper::collect_files( $extract_to, array( 'csv' ) ) as $file ) {
				$result = self::import_csv( $file );
				if ( is_wp_error( $result ) ) {
					Conjure_Import_Archive_Helper::remove_directory( $extract_to );
					return $result;
				}
			}
			Conjure_Import_Archive_Helper::remove_directory( $extract_to );
			return true;
		}

		if ( 'csv' !== $extension ) {
			return new WP_Error( 'woocommerce_invalid_type', __( 'WooCommerce product import requires a .csv or .zip file.', 'conjurewp' ) );
		}

		return self::import_csv( $source );
	}

	/**
	 * Import connector data.
	 *
	 * @param string $csv_path CSV path.
	 * @return bool|WP_Error
	 */
	protected static function import_csv( $csv_path ) {
		if ( ! class_exists( 'WC_Product_CSV_Importer' ) ) {
			require_once WC_ABSPATH . 'includes/import/class-wc-product-csv-importer.php';
		}

		if ( ! class_exists( 'WC_Product_CSV_Importer' ) ) {
			return new WP_Error( 'woocommerce_importer_unavailable', __( 'WooCommerce CSV importer is not available.', 'conjurewp' ) );
		}

		$importer = new WC_Product_CSV_Importer(
			$csv_path,
			array(
				'parse'   => true,
				'mapping' => self::get_default_mapping(),
			)
		);

		$importer->import();
		$errors = $importer->get_error_messages();

		if ( ! empty( $errors ) ) {
			return new WP_Error( 'woocommerce_import_failed', implode( ' ', $errors ) );
		}

		return true;
	}

	/**
	 * Import connector data.
	 *
	 * @return array
	 */
	protected static function get_default_mapping() {
		return array(
			'id'         => 'id',
			'type'       => 'type',
			'sku'        => 'sku',
			'name'       => 'post_title',
			'published'  => 'post_status',
			'categories' => 'tax:product_cat',
		);
	}
}
