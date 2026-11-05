<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * This file performs a complete cleanup of all ConjureWP data:
 * - Database options and transients
 * - Log files and directories
 * - Uploaded files and directories
 * - All plugin-created data
 *
 * @package ConjureWP
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Check user capabilities.
if ( ! current_user_can( 'activate_plugins' ) ) {
	return;
}

global $wpdb;

// ============================================================================
// DATABASE CLEANUP
// ============================================================================

/*
 * Only delete option patterns that belong to this plugin. A blanket
 * `conjure_` prefix could remove options owned by another plugin.
 *
 * Prefix patterns cover connector options, while suffix patterns cover
 * per-theme wizard state (conjure_{theme}_completed, _child, etc.).
 */
$conjurewp_option_patterns = array(
	$wpdb->esc_like( 'conjurewp_' ) . '%',
	$wpdb->esc_like( 'conjure_acf_' ) . '%',
	$wpdb->esc_like( 'conjure_bricks_' ) . '%',
	$wpdb->esc_like( 'conjure_cf7_' ) . '%',
	$wpdb->esc_like( 'conjure_connector_' ) . '%',
	$wpdb->esc_like( 'conjure_elementor_' ) . '%',
	$wpdb->esc_like( 'conjure_gf_' ) . '%',
	$wpdb->esc_like( 'conjure_gutenberg_' ) . '%',
	$wpdb->esc_like( 'conjure_import_' ) . '%',
	$wpdb->esc_like( 'conjure_jetpack_' ) . '%',
	$wpdb->esc_like( 'conjure_latest_ver_' ) . '%',
	$wpdb->esc_like( 'conjure_lscache_' ) . '%',
	$wpdb->esc_like( 'conjure_rm_' ) . '%',
	$wpdb->esc_like( 'conjure_selected_demo_index' ) . '%',
	$wpdb->esc_like( 'conjure_uploaded_files' ) . '%',
	$wpdb->esc_like( 'conjure_wf_' ) . '%',
	$wpdb->esc_like( 'conjure_whippet_' ) . '%',
	$wpdb->esc_like( 'conjure_woo_' ) . '%',
	$wpdb->esc_like( 'conjure_wpforms_' ) . '%',
	$wpdb->esc_like( 'conjure_wprocket_' ) . '%',
	$wpdb->esc_like( 'conjure_yoast_' ) . '%',
	$wpdb->esc_like( 'conjure_admin_notice' ),
	$wpdb->esc_like( 'conjure_reset_success' ),
	$wpdb->esc_like( 'conjure_available_widgets' ),
	$wpdb->esc_like( 'conjure_acf_json_save_path' ),
	// Per-theme wizard state, matched by suffix rather than a broad prefix.
	$wpdb->esc_like( 'conjure_' ) . '%' . $wpdb->esc_like( '_completed' ),
	$wpdb->esc_like( 'conjure_' ) . '%' . $wpdb->esc_like( '_child' ),
	$wpdb->esc_like( 'conjure_' ) . '%' . $wpdb->esc_like( '_step_completion' ),
	$wpdb->esc_like( 'conjure_' ) . '%' . $wpdb->esc_like( '_connector_settings' ),
	$wpdb->esc_like( 'conjure_' ) . '%' . $wpdb->esc_like( '_step_order' ),
);

$conjurewp_forget_option_cache = static function ( $pattern ) use ( $wpdb ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$pattern
		)
	);

	foreach ( (array) $names as $name ) {
		$transient_key = $name;

		if ( 0 === strpos( $name, '_transient_timeout_' ) ) {
			$transient_key = substr( $name, strlen( '_transient_timeout_' ) );
		} elseif ( 0 === strpos( $name, '_transient_' ) ) {
			$transient_key = substr( $name, strlen( '_transient_' ) );
		}

		if ( $transient_key !== $name ) {
			wp_cache_delete( $transient_key, 'transient' );
		}

		wp_cache_delete( $name, 'options' );
	}
};

foreach ( $conjurewp_option_patterns as $conjurewp_pattern ) {
	$conjurewp_forget_option_cache( $conjurewp_pattern );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$conjurewp_pattern
		)
	);

	foreach ( array( '_transient_', '_transient_timeout_' ) as $conjurewp_transient_prefix ) {
		$conjurewp_forget_option_cache( $conjurewp_transient_prefix . $conjurewp_pattern );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$conjurewp_transient_prefix . $conjurewp_pattern
			)
		);
	}
}

// Legacy mixed-case transients from older builds.
foreach ( array( '_transient_ConjureWP_', '_transient_timeout_ConjureWP_' ) as $conjurewp_legacy_prefix ) {
	$conjurewp_pattern = $wpdb->esc_like( $conjurewp_legacy_prefix ) . '%';
	$conjurewp_forget_option_cache( $conjurewp_pattern );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$conjurewp_pattern
		)
	);
}

// Theme-specific redirect transients: {theme}_conjure_redirect.
foreach ( array( '_transient_', '_transient_timeout_' ) as $conjurewp_redirect_prefix ) {
	$conjurewp_pattern = $wpdb->esc_like( $conjurewp_redirect_prefix ) . '%' . $wpdb->esc_like( '_conjure_redirect' );
	$conjurewp_forget_option_cache( $conjurewp_pattern );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$conjurewp_pattern
		)
	);
}

// Delete pt_importer_data transient (used by the importer).
delete_transient( 'pt_importer_data' );

// ============================================================================
// FILE SYSTEM CLEANUP
// ============================================================================

// Initialize WP_Filesystem.
require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();
global $wp_filesystem;

if ( ! $wp_filesystem ) {
	return; // Cannot proceed without filesystem access.
}

$conjurewp_upload_dir = wp_upload_dir();

// Delete log directory: /wp-content/uploads/conjure-wp/.
$conjurewp_log_dir = trailingslashit( $conjurewp_upload_dir['basedir'] ) . 'conjure-wp';
if ( $wp_filesystem->exists( $conjurewp_log_dir ) ) {
	$wp_filesystem->rmdir( $conjurewp_log_dir, true );
}

// Delete uploads directory: /wp-content/uploads/conjure-uploads/
// This contains files uploaded through the wizard (XML, JSON, etc.).
$conjurewp_uploads_dir = trailingslashit( $conjurewp_upload_dir['basedir'] ) . 'conjure-uploads';
if ( $wp_filesystem->exists( $conjurewp_uploads_dir ) ) {
	$wp_filesystem->rmdir( $conjurewp_uploads_dir, true );
}

// Note: We do NOT delete /wp-content/uploads/ConjureWP-demos/ as this may
// contain user-provided demo content that should persist even after plugin removal.

// Delete post/term meta used for tagged import batches.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
		'_conjure_import_batch_id'
	)
);
if ( ! empty( $wpdb->termmeta ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->termmeta} WHERE meta_key = %s",
			'_conjure_import_batch_id'
		)
	);
}

// ============================================================================
// CLEAR OBJECT CACHE
// ============================================================================

// Clear only the option caches touched by the deletion loops above.
wp_cache_delete( 'alloptions', 'options' );
wp_cache_delete( 'notoptions', 'options' );

// ============================================================================
// CLEANUP COMPLETE
// ============================================================================

// Log the uninstall (if possible, but don't fail if logger doesn't exist).
if ( class_exists( 'Conjure_Logger' ) ) {
	try {
		$conjurewp_logger = Conjure_Logger::get_instance();
		$conjurewp_logger->info( 'ConjureWP plugin uninstalled - all data cleaned up' );
	} catch ( Exception $e ) {
		// Silently fail - we're uninstalling anyway.
	}
}
