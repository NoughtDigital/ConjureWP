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

test( 'dev_mode defaults to false in config', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'conjurewp-config.php' ) );

	expect( $source )->toMatch( "/'dev_mode'\\s*=>\\s*defined\\(\\s*'CONJUREWP_DEV_MODE'/" );
} );

test( 'downloader uses safe remote get helper', function () {
	$source = file_get_contents( conjurewp_test_get_plugin_path( 'includes/class-conjure-downloader.php' ) );

	expect( $source )->toContain( 'conjurewp_safe_remote_get' );
	expect( $source )->toContain( 'conjurewp_validate_remote_url' );
} );
