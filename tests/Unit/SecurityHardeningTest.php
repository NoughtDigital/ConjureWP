<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

beforeEach( function () {
	require_once conjurewp_test_get_plugin_path( 'includes/conjurewp-runtime.php' );
	$GLOBALS['conjurewp_test_transients'] = array();
	$GLOBALS['conjurewp_test_user_id']    = 1;
} );

test( 'conjurewp_validate_remote_url rejects private IPs', function () {
	$result = conjurewp_validate_remote_url( 'https://127.0.0.1/secret' );

	expect( is_wp_error( $result ) )->toBeTrue();
} );

test( 'conjurewp_validate_remote_url rejects http by default', function () {
	$result = conjurewp_validate_remote_url( 'http://example.com/demo.xml' );

	expect( is_wp_error( $result ) )->toBeTrue();
	expect( $result->get_error_code() )->toBe( 'conjurewp_unsafe_scheme' );
} );

test( 'conjurewp_validate_remote_url rejects localhost hostnames', function () {
	$result = conjurewp_validate_remote_url( 'https://localhost/meta' );

	expect( is_wp_error( $result ) )->toBeTrue();
} );

test( 'conjurewp_validate_remote_url accepts public https hosts', function () {
	$result = conjurewp_validate_remote_url( 'https://example.com/demo/content.xml' );

	expect( $result )->toBeTrue();
} );

test( 'conjurewp_resolve_remote_ips returns literal IPs unchanged', function () {
	expect( conjurewp_resolve_remote_ips( '8.8.8.8' ) )->toBe( array( '8.8.8.8' ) );
} );

test( 'conjurewp_is_private_or_reserved_ip detects link-local and loopback', function () {
	expect( conjurewp_is_private_or_reserved_ip( '127.0.0.1' ) )->toBeTrue();
	expect( conjurewp_is_private_or_reserved_ip( '10.0.0.5' ) )->toBeTrue();
	expect( conjurewp_is_private_or_reserved_ip( '169.254.169.254' ) )->toBeTrue();
	expect( conjurewp_is_private_or_reserved_ip( '8.8.8.8' ) )->toBeFalse();
} );

test( 'import lock can be acquired and released', function () {
	delete_transient( conjurewp_import_lock_key() );

	$acquired = conjurewp_acquire_import_lock( 60 );
	expect( $acquired )->toBeTrue();

	$second = conjurewp_acquire_import_lock( 60 );
	expect( $second )->toBeTrue();

	conjurewp_release_import_lock( true );
	expect( get_transient( conjurewp_import_lock_key() ) )->toBeFalse();
} );

test( 'uploaded files helpers key by user id', function () {
	$key = conjurewp_uploaded_files_key( 42 );
	expect( $key )->toBe( 'conjure_uploaded_files_42' );

	conjurewp_set_uploaded_files( array( 'content' => array( 'path' => '/tmp/a.xml' ) ), 42 );
	$files = conjurewp_get_uploaded_files( 42 );
	expect( $files )->toHaveKey( 'content' );

	conjurewp_delete_uploaded_files_transient( 42 );
	expect( conjurewp_get_uploaded_files( 42 ) )->toBeArray();
} );

test( 'selected demo transient is scoped per user', function () {
	$GLOBALS['conjurewp_test_transients'] = array();

	conjurewp_set_selected_demo_index( 2, 42 );
	expect( conjurewp_get_selected_demo_index( 42 ) )->toBe( 2 );
	expect( conjurewp_get_selected_demo_index( 43 ) )->toBeFalse();

	conjurewp_delete_selected_demo_index( 42 );
	expect( conjurewp_get_selected_demo_index( 42 ) )->toBeFalse();
} );

test( 'import base name transient is scoped per user and demo', function () {
	$GLOBALS['conjurewp_test_transients'] = array();

	conjurewp_set_import_base_name( '2026-01-01__10-00-00', 42, 1 );
	expect( conjurewp_get_import_base_name( 42, 1 ) )->toBe( '2026-01-01__10-00-00' );
	expect( conjurewp_get_import_base_name( 42, 2 ) )->toBe( '' );
	expect( conjurewp_get_import_base_name( 43, 1 ) )->toBe( '' );

	conjurewp_delete_import_base_name( 42, 1 );
	expect( conjurewp_get_import_base_name( 42, 1 ) )->toBe( '' );
} );

test( 'maybe unserialize safe blocks object instantiation', function () {
	$payload = 'O:8:"stdClass":1:{s:1:"a";s:1:"b";}';
	$result  = conjurewp_maybe_unserialize_safe( $payload );

	expect( is_object( $result ) )->toBeFalse();
	expect( $result )->toBe( $payload );
} );

test( 'import ajax content handler requires manage_options capability check', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-import-ajax-handler.php' ) );

	expect( $source )->toContain( "current_user_can( 'manage_options' )" );
	expect( $source )->toContain( 'conjurewp_acquire_import_lock' );
	expect( $source )->toContain( 'can_auto_install_plugins' );
} );

test( 'license manager enables sslverify and capability checks', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-license-manager.php' ) );

	expect( $source )->toContain( "'sslverify' => true" );
	expect( $source )->toContain( "current_user_can( 'manage_options' )" );
} );

test( 'wizard access respects the configured capability', function () {
	require_once conjurewp_test_get_plugin_path( 'class-conjure.php' );

	$reflection = new ReflectionClass( 'Conjure' );
	$conjure    = $reflection->newInstanceWithoutConstructor();
	$capability = $reflection->getProperty( 'capability' );
	if ( PHP_VERSION_ID < 80100 ) {
		$capability->setAccessible( true );
	}
	$capability->setValue( $conjure, 'manage_options' );

	$GLOBALS['conjurewp_test_current_user_can'] = false;
	expect( $conjure->can_access_wizard() )->toBeFalse();

	$GLOBALS['conjurewp_test_current_user_can'] = true;
	expect( $conjure->can_access_wizard() )->toBeTrue();

	unset( $GLOBALS['conjurewp_test_current_user_can'] );
} );

test( 'wizard controller enforces access before rendering', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-wizard-controller.php' ) );

	expect( $source )->toContain( 'can_access_wizard()' );
	expect( $source )->toContain( '403' );
} );

test( 'import ajax releases a leaked lock on shutdown', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-import-ajax-handler.php' ) );

	expect( $source )->toContain( "add_action(\n\t\t\t\t'shutdown'" );
	expect( $source )->toContain( 'conjurewp_release_import_lock()' );
} );

test( 'upload validation uses an explicit import MIME map', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-file-upload-handler.php' ) );

	expect( $source )->toContain( 'get_import_mime_map' );
	expect( $source )->toContain( 'wp_check_filetype_and_ext( $file[\'tmp_name\'], $file[\'name\'], $this->get_import_mime_map() )' );
	expect( $source )->toContain( "current_user_can( 'manage_options' )" );
} );

test( 'bundled theme plugin paths cannot escape the plugin directory', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-theme-plugins.php' ) );

	expect( $source )->toContain( 'wp_basename( (string) $plugin[\'file\'] )' );
	expect( $source )->toContain( 'conjurewp_path_is_inside( $plugin_file, $plugin_dir )' );
} );

test( 'customizer import blocks sensitive core options', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-customizer-importer.php' ) );

	expect( $source )->toContain( "'active_plugins'" );
	expect( $source )->toContain( "'default_role'" );
	expect( $source )->toContain( 'conjure_customizer_option_allowed' );
} );

test( 'whippet importer only writes whippet-prefixed options', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/importers/class-conjure-whippet-importer.php' ) );

	expect( $source )->toContain( "strpos( \$option_name, 'whippet' )" );
	expect( $source )->toContain( 'conjurewp_whippet_option_allowed' );
} );

test( 'dev_mode defaults to false in config', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'conjurewp-config.php' ) );

	expect( $source )->toMatch( "/'dev_mode'\\s*=>\\s*defined\\(\\s*'CONJUREWP_DEV_MODE'/" );
} );

test( 'safe remote get validates each redirect hop', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/conjurewp-runtime.php' ) );

	expect( $source )->toContain( "\$args['redirection'] = 0" );
	expect( $source )->toContain( 'WP_Http::make_absolute_url' );
	expect( $source )->toContain( 'conjurewp_validate_remote_url( $location )' );
} );

test( 'logger does not depend on a colliding third-party logger', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-logger.php' ) );
	$composer = json_decode( file_get_contents( conjurewp_test_get_plugin_path( 'composer.json' ) ), true );

	expect( $source )->not->toContain( 'use Monolog' );
	expect( $source )->not->toContain( 'new MonologLogger' );
	expect( $composer['require'] )->not->toHaveKey( 'monolog/monolog' );
} );

test( 'remote download paths avoid unvalidated redirects', function () {
	expect( function_exists( 'conjurewp_safe_remote_get' ) )->toBeTrue();
	expect( function_exists( 'conjurewp_safe_remote_head' ) )->toBeTrue();
	expect( function_exists( 'conjurewp_safe_remote_post' ) )->toBeTrue();

	$customizer = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-customizer-importer.php' ) );
	$installer  = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-plugin-installer.php' ) );
	$webhooks   = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-webhooks.php' ) );

	expect( $customizer )->not->toContain( 'download_url( $file )' );
	expect( $customizer )->toContain( 'conjurewp_safe_remote_get' );
	expect( $installer )->toContain( 'private function download_package' );
	expect( $installer )->toContain( 'wp_delete_file( $package )' );
	expect( $webhooks )->toContain( 'conjurewp_safe_remote_post' );
} );

test( 'connector importers are split into one class per file', function () {
	require_once conjurewp_test_get_plugin_path( 'includes/class-conjure-connector-importers.php' );

	$classes = array(
		'Conjure_Elementor_Importer',
		'Conjure_CF7_Importer',
		'Conjure_WP_Rocket_Importer',
		'Conjure_Whippet_Importer',
		'Conjure_WPForms_Importer',
		'Conjure_Bricks_Importer',
		'Conjure_LiteSpeed_Importer',
		'Conjure_Yoast_SEO_Importer',
		'Conjure_Rank_Math_Importer',
		'Conjure_WooCommerce_Importer',
	);

	foreach ( $classes as $class ) {
		expect( class_exists( $class ) )->toBeTrue();
	}

	$files = glob( conjurewp_test_get_plugin_path( 'includes/importers/*.php' ) );
	expect( $files )->toHaveCount( 10 );
} );

test( 'wxr importer responsibilities live in traits', function () {
	if ( ! class_exists( 'WP_Importer' ) ) {
		class WP_Importer {} // phpcs:ignore
	}

	require_once conjurewp_test_get_plugin_path( 'includes/class-conjure-wxr-importer.php' );

	$reflection = new ReflectionClass( 'ConjureWP\\Importer\\WXRImporter' );

	foreach ( array( 'parse_post_node', 'process_post', 'process_attachment', 'post_process', 'prefill_existing_posts' ) as $method ) {
		expect( $reflection->hasMethod( $method ) )->toBeTrue();
	}

	expect( file_exists( conjurewp_test_get_plugin_path( 'includes/traits/trait-conjure-wxr-importer-content.php' ) ) )->toBeTrue();
} );

test( 'uninstall uses narrowed plugin option patterns', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'uninstall.php' ) );

	expect( $source )->toContain( '$conjurewp_option_patterns' );
	expect( $source )->toContain( 'conjure_acf_' );
	expect( $source )->toContain( 'conjurewp_' );

	// The old blanket `conjure_` option deletion must not return.
	expect( $source )->not->toMatch( "/esc_like\\( 'conjure_' \\) \\. '%'\\s*\\n\\s*\\)/" );
	expect( $source )->not->toContain( 'wp_cache_flush' );
	expect( $source )->toContain( "wp_cache_delete( 'alloptions', 'options' )" );
} );

test( 'downloader uses safe remote get helper', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-downloader.php' ) );

	expect( $source )->toContain( 'conjurewp_safe_remote_get' );
	expect( $source )->toContain( 'conjurewp_validate_remote_url' );
} );
