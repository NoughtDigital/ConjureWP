<?php
/**
 * Bootstrap Phase 2–5 product modules.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads and initialises extended ConjureWP product modules.
 */
class Conjure_Product_Modules {

	/**
	 * Require and init all modules once.
	 *
	 * @return void
	 */
	public static function boot() {
		static $booted = false;
		if ( $booted && class_exists( 'Conjure_Import_Batch' ) ) {
			return;
		}

		$base = function_exists( 'conjurewp_get_runtime_path' )
			? rtrim( (string) conjurewp_get_runtime_path( '' ), '/\\' )
			: dirname( __DIR__ );

		// Unit tests may call boot before runtime constants exist.
		if ( ! is_dir( $base . '/includes' ) ) {
			$base = dirname( __DIR__ );
		}

		$files = array(
			'includes/class-conjure-import-batch.php',
			'includes/class-conjure-setup-scorecard.php',
			'includes/class-conjure-demo-packager.php',
			'includes/class-conjure-staging.php',
			'includes/class-conjure-webhooks.php',
			'includes/class-conjure-import-diagnostics.php',
			'includes/class-conjure-agency.php',
			'includes/class-conjure-partner.php',
		);

		foreach ( $files as $file ) {
			$path = trailingslashit( $base ) . ltrim( $file, '/\\' );
			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		$booted = class_exists( 'Conjure_Import_Batch' );

		if ( class_exists( 'Conjure_Import_Batch' ) ) {
			Conjure_Import_Batch::init();
		}
		if ( class_exists( 'Conjure_Setup_Scorecard' ) ) {
			Conjure_Setup_Scorecard::init();
		}
		if ( class_exists( 'Conjure_Webhooks' ) ) {
			Conjure_Webhooks::init();
		}
		if ( class_exists( 'Conjure_Agency' ) ) {
			Conjure_Agency::init();
		}
		if ( class_exists( 'Conjure_Partner' ) ) {
			Conjure_Partner::init();
		}
	}
}
