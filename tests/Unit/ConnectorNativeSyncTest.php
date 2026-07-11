<?php

beforeEach(function () {
	require_once conjurewp_test_get_plugin_path( 'includes/class-conjure-connector-catalog.php' );
	require_once conjurewp_test_get_plugin_path( 'includes/class-conjure-connector-native-sync.php' );

	$GLOBALS['conjurewp_test_options'] = array();
});

test('yoast native sync maps conjure preferences into wpseo options', function () {
	$GLOBALS['conjurewp_test_options']['conjure_yoast_title_separator']     = '|';
	$GLOBALS['conjurewp_test_options']['conjure_yoast_post_title_template'] = '%%title%%';
	$GLOBALS['conjurewp_test_options']['conjure_yoast_enable_sitemap']      = true;
	$GLOBALS['conjurewp_test_options']['conjure_yoast_enable_opengraph']    = true;
	$GLOBALS['conjurewp_test_options']['conjure_yoast_sitemap_entries_per_page'] = 500;
	$GLOBALS['conjurewp_test_options']['conjure_yoast_breadcrumb_show_home'] = true;

	if ( ! defined( 'WPSEO_VERSION' ) ) {
		define( 'WPSEO_VERSION', '23.0' );
	}

	Conjure_Connector_Native_Sync::apply( 'yoast-seo', array( 'search_appearance', 'xml_sitemap', 'social_metadata' ) );

	$titles = get_option( 'wpseo_titles', array() );
	$xml    = get_option( 'wpseo_xml', array() );
	$social = get_option( 'wpseo_social', array() );
	$intern = get_option( 'wpseo_internallinks', array() );

	expect( $titles['separator'] )->toBe( '|' );
	expect( $titles['title-post'] )->toBe( '%%title%%' );
	expect( $xml['enable_xml_sitemap'] )->toBeTrue();
	expect( $xml['entries-per-page'] )->toBe( 500 );
	expect( $social['opengraph'] )->toBeTrue();
	expect( $intern['breadcrumbs-home'] )->toBeTrue();
});

test('wp rocket native sync merges into wp_rocket_settings', function () {
	if ( ! function_exists( 'conjurewp_is_wp_rocket_active' ) ) {
		function conjurewp_is_wp_rocket_active() {
			return true;
		}
	}

	$GLOBALS['conjurewp_test_options']['conjure_wprocket_minify_css'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_wprocket_lazy_images'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_wprocket_cache_logged_in'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_wprocket_lazy_css_bg'] = true;

	Conjure_Connector_Native_Sync::apply( 'wp-rocket', array( 'file_optimisation', 'lazy_loading' ) );

	$settings = get_option( 'wp_rocket_settings', array() );

	expect( $settings['minify_css'] )->toBe( 1 );
	expect( $settings['lazyload'] )->toBe( 1 );
	expect( $settings['cache_logged_user'] )->toBe( 1 );
	expect( $settings['lazyload_css_bg_img'] )->toBe( 1 );
});

test('whippet native sync maps all optimisation flags', function () {
	$GLOBALS['conjurewp_test_options']['conjure_whippet_disable_emoji_scripts'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_whippet_disable_xmlrpc'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_whippet_defer_scripts'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_whippet_remove_shortlink'] = true;
	$GLOBALS['conjurewp_test_options']['conjure_whippet_heartbeat_admin_frequency'] = '120';

	Conjure_Connector_Native_Sync::apply( 'whippet', array( 'disable_emoji', 'script_optimisation' ) );

	$opts = get_option( 'whippet_optimisations', array() );

	expect( $opts['disable_emojis'] )->toBe( 1 );
	expect( $opts['disable_xmlrpc'] )->toBe( 1 );
	expect( $opts['defer_scripts'] )->toBe( 1 );
	expect( $opts['remove_shortlink'] )->toBe( 1 );
	expect( $opts['heartbeat_admin_frequency'] )->toBe( 120 );
});

test('sync verify marks search console as manual for rank math', function () {
	$GLOBALS['conjurewp_test_options']['conjure_rm_connect_search_console'] = true;

	$report = Conjure_Connector_Native_Sync::verify( 'rank-math' );

	expect( $report['summary']['manual_count'] )->toBeGreaterThan( 0 );
	$manual_keys = array_column( $report['manual'], 'key' );
	expect( $manual_keys )->toContain( 'conjure_rm_connect_search_console' );
});

test('field registry covers yoast syncable keys without silent gaps', function () {
	$registry = Conjure_Connector_Native_Sync::get_field_registry( 'yoast-seo' );
	$statuses = array_unique( array_column( $registry, 'status' ) );

	expect( $registry )->not->toBeEmpty();
	expect( $statuses )->toContain( 'syncable' );
	expect( count( $registry ) )->toBe( 18 );
});

test('import report helpers persist last reports', function () {
	require_once conjurewp_test_get_plugin_path( 'includes/conjurewp-runtime.php' );

	$GLOBALS['conjurewp_test_options'] = array();

	conjurewp_store_import_report(
		array(
			'status'       => 'completed',
			'has_failures' => false,
			'message'      => 'Import finished successfully.',
		)
	);

	$reports = conjurewp_get_import_reports( 5 );

	expect( $reports )->toHaveCount( 1 );
	expect( $reports[0]['status'] )->toBe( 'completed' );
});
