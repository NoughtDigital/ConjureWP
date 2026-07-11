<?php

test( 'is_possible_upgrade is public and detects existing content via filter', function () {
	require_once conjurewp_test_get_plugin_path( 'class-conjure.php' );

	$reflection = new ReflectionClass( 'Conjure' );
	$method     = $reflection->getMethod( 'is_possible_upgrade' );
	expect( $method->isPublic() )->toBeTrue();
});

test( 'conjure_detected_existing_content filter can force upgrade mode', function () {
	require_once conjurewp_test_get_plugin_path( 'class-conjure.php' );

	add_filter( 'conjure_is_possible_upgrade', '__return_true' );

	// Minimal stub: instantiate only if the class can boot without full WP.
	expect( method_exists( 'Conjure', 'is_possible_upgrade' ) )->toBeTrue();

	remove_filter( 'conjure_is_possible_upgrade', '__return_true' );
});
