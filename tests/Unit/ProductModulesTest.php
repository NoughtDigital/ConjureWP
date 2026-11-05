<?php

beforeEach( function () {
	require_once conjurewp_test_get_plugin_path( 'includes/class-conjure-product-modules.php' );
	Conjure_Product_Modules::boot();
	$GLOBALS['conjurewp_test_options'] = array();
} );

test( 'product modules boot all phase classes', function () {
	expect( class_exists( 'Conjure_Import_Batch' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Setup_Scorecard' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Demo_Packager' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Staging' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Webhooks' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Import_Diagnostics' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Agency' ) )->toBeTrue();
	expect( class_exists( 'Conjure_Partner' ) )->toBeTrue();
} );

test( 'import batch start and finish stores registry', function () {
	$id = Conjure_Import_Batch::start( 'Test demo' );
	expect( $id )->not->toBeEmpty();
	expect( Conjure_Import_Batch::get_current_id() )->toBe( $id );

	Conjure_Import_Batch::finish_current_batch();
	expect( Conjure_Import_Batch::get_current_id() )->toBe( '' );

	$batches = Conjure_Import_Batch::get_batches();
	expect( $batches )->toHaveKey( $id );
	expect( $batches[ $id ]['status'] )->toBe( 'completed' );
} );

test( 'import batch buffers post and term counts until finish', function () {
	$id = Conjure_Import_Batch::start( 'Count demo' );

	Conjure_Import_Batch::tag_post( 101 );
	Conjure_Import_Batch::tag_post( 102 );
	Conjure_Import_Batch::tag_term( 201 );
	Conjure_Import_Batch::finish_current_batch();

	$batches = Conjure_Import_Batch::get_batches();

	expect( $batches[ $id ]['post_count'] )->toBe( 2 );
	expect( $batches[ $id ]['term_count'] )->toBe( 1 );
} );

test( 'import batch does not reuse a completed batch', function () {
	$first = Conjure_Import_Batch::start( 'First demo' );
	Conjure_Import_Batch::finish_current_batch();

	Conjure_Import_Batch::maybe_start_batch();
	$second = Conjure_Import_Batch::get_current_id();

	expect( $second )->not->toBeEmpty();
	expect( $second )->not->toBe( $first );
} );

test( 'import diagnostics matches memory exhaustion rule', function () {
	$diagnosis = Conjure_Import_Diagnostics::diagnose( 'Allowed memory size of 134217728 bytes exhausted' );
	expect( $diagnosis['code'] )->toBe( 'memory_exhausted' );
	expect( $diagnosis['source'] )->toBe( 'rules' );
	expect( $diagnosis['steps'] )->not->toBeEmpty();
} );

test( 'staging detect returns structured payload', function () {
	$result = Conjure_Staging::detect();
	expect( $result )->toHaveKeys( array( 'is_staging', 'reason', 'provider', 'home_url' ) );
} );

test( 'agency white label defaults and update', function () {
	Conjure_Agency::update_white_label(
		array(
			'enabled'    => true,
			'brand_name' => 'Agency Brand',
			'menu_label' => 'Site Setup',
		)
	);
	$wl = Conjure_Agency::get_white_label();
	expect( $wl['enabled'] )->toBeTrue();
	expect( $wl['brand_name'] )->toBe( 'Agency Brand' );
} );

test( 'partner telemetry defaults off', function () {
	$settings = Conjure_Partner::get_settings();
	expect( $settings['telemetry_opt_in'] )->toBeFalse();
} );

test( 'webhook settings round-trip', function () {
	Conjure_Webhooks::update_settings(
		array(
			'enabled' => true,
			'url'     => 'https://example.com/hooks/conjure',
			'secret'  => 'test-secret',
		)
	);
	$settings = Conjure_Webhooks::get_settings();
	expect( $settings['enabled'] )->toBeTrue();
	expect( $settings['url'] )->toBe( 'https://example.com/hooks/conjure' );
} );

test( 'scorecard evaluate returns percentage and checks', function () {
	$card = Conjure_Setup_Scorecard::evaluate();
	expect( $card )->toHaveKeys( array( 'score', 'max', 'percentage', 'checks', 'drift' ) );
	expect( $card['checks'] )->not->toBeEmpty();
} );
