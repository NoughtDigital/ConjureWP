<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

test('conjurewp_safe_error_message hides details in production mode', function () {
	require_once conjurewp_test_get_plugin_path('includes/conjurewp-runtime.php');

	$error = new Exception('internal database path leak');

	expect(conjurewp_safe_error_message($error))->not->toContain('database');
});

test('conjurewp_should_boot_core skips ordinary frontend requests', function () {
	require_once conjurewp_test_get_plugin_path('includes/conjurewp-runtime.php');

	expect( conjurewp_should_boot_core() )->toBeFalse();

	$_GET['rest_route'] = '/conjurewp/v1/demos';
	expect( conjurewp_should_boot_core() )->toBeTrue();
	unset( $_GET['rest_route'] );
});

test('frontend boot detection avoids rest_url before rewrite initialization', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/conjurewp-runtime.php' ) );

	expect( $source )->not->toContain( 'rest_url()' );
	expect( $source )->toContain( 'rest_get_url_prefix()' );
});

test('conjurewp_safe_import_message hides wp error details in production mode', function () {
	require_once conjurewp_test_get_plugin_path('includes/conjurewp-runtime.php');

	$error = new WP_Error( 'test', '/var/www/secret/path failed' );

	expect( conjurewp_safe_import_message( $error, 'Import failed.' ) )->toBe( 'Import failed.' );
});
