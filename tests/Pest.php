<?php

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

uses(TestCase::class)->in('Feature', 'Unit', 'Integration');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeWordPressPlugin', function () {
    return $this->toBeArray()
        ->toHaveKeys(['Name', 'PluginURI', 'Version', 'Author']);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function conjurewp_test_get_plugin_path( string $file = '' ): string {
	$base = dirname( __DIR__ );
	return $file ? $base . '/' . ltrim( $file, '/' ) : $base;
}

// Mock WordPress functions globally for tests.
if ( ! function_exists( 'add_action' ) ) {
    function add_action() {}
}
if (!function_exists('do_action')) {
    function do_action() {}
}
if (!function_exists('did_action')) {
    function did_action($hook_name) { return 0; }
}
if (!function_exists('has_action')) {
    function has_action($hook_name, $callback = false) { return false; }
}
if (!function_exists('add_filter')) {
    function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
        $GLOBALS['conjurewp_test_filters'][ $tag ][ $priority ][] = $callback;
        return true;
    }
}
if (!function_exists('remove_filter')) {
    function remove_filter( $tag, $callback, $priority = 10 ) {
        if ( empty( $GLOBALS['conjurewp_test_filters'][ $tag ][ $priority ] ) ) {
            return false;
        }
        $GLOBALS['conjurewp_test_filters'][ $tag ][ $priority ] = array_values(
            array_filter(
                $GLOBALS['conjurewp_test_filters'][ $tag ][ $priority ],
                static function ( $fn ) use ( $callback ) {
                    return $fn !== $callback;
                }
            )
        );
        return true;
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters( $tag, $value, ...$args ) {
        if ( empty( $GLOBALS['conjurewp_test_filters'][ $tag ] ) ) {
            return $value;
        }
        ksort( $GLOBALS['conjurewp_test_filters'][ $tag ] );
        foreach ( $GLOBALS['conjurewp_test_filters'][ $tag ] as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $value = $callback( $value, ...$args );
            }
        }
        return $value;
    }
}
if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default') { return $text; }
}
if (!function_exists('esc_html')) {
    function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_html_e')) {
    function esc_html_e($text, $domain = 'default') { echo esc_html($text); }
}
if (!function_exists('__')) {
    function __($text, $domain = 'default') { return $text; }
}
if (!function_exists('_e')) {
    function _e($text, $domain = 'default') { echo esc_html($text); }
}
if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path($file) { return dirname($file) . '/'; }
}
if (!function_exists('plugin_dir_url')) {
    function plugin_dir_url($file) { return 'http://example.com/wp-content/plugins/' . basename(dirname($file)) . '/'; }
}

// Mock additional WordPress helper functions
if (!function_exists('absint')) {
    function absint($maybeint) { return abs(intval($maybeint)); }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        $key = strtolower((string) $key);
        return preg_replace('/[^a-z0-9_\-]/', '', $key);
    }
}
if (!function_exists('get_option')) {
    function get_option($option, $default = false) {
        return $GLOBALS['conjurewp_test_options'][ $option ] ?? $default;
    }
}
if (!function_exists('update_option')) {
    function update_option($option, $value) {
        $GLOBALS['conjurewp_test_options'][ $option ] = $value;
        return true;
    }
}
if (!function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = array()) {
        if (is_object($args)) {
            $parsed_args = get_object_vars($args);
        } elseif (is_array($args)) {
            $parsed_args =& $args;
        } else {
            parse_str($args, $parsed_args);
        }
        if (is_array($defaults) && $defaults) {
            return array_merge($defaults, $parsed_args);
        }
        return $parsed_args;
    }
}
if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir($time = null, $create_dir = true, $refresh_cache = false) {
        return [
            'path' => '/tmp/wordpress/wp-content/uploads',
            'url' => 'http://example.com/wp-content/uploads',
            'subdir' => '',
            'basedir' => '/tmp/wordpress/wp-content/uploads',
            'baseurl' => 'http://example.com/wp-content/uploads',
            'error' => false,
        ];
    }
}
if (!function_exists('wp_mkdir_p')) {
    function wp_mkdir_p($target) { return true; }
}
if (!function_exists('wp_get_theme')) {
    function wp_get_theme($stylesheet = null, $theme_root = null) {
        return new class() {
            public function get_stylesheet() { return 'test-theme'; }
            public function get_template() { return 'test-theme'; }
            public function get($key) { return $key === 'Name' ? 'Test Theme' : ''; }
            public function get_stylesheet_directory() { return get_stylesheet_directory(); }
        };
    }
}
if (!function_exists('get_stylesheet_directory')) {
    function get_stylesheet_directory() { return $GLOBALS['conjurewp_test_stylesheet_directory'] ?? '/tmp/wordpress/wp-content/themes/test-theme'; }
}
if (!function_exists('get_stylesheet_directory_uri')) {
    function get_stylesheet_directory_uri() { return $GLOBALS['conjurewp_test_stylesheet_directory_uri'] ?? 'http://example.com/wp-content/themes/test-theme'; }
}
if (!function_exists('get_theme_root')) {
    function get_theme_root() { return '/tmp/wordpress/wp-content/themes'; }
}
if (!function_exists('get_template_directory')) {
    function get_template_directory() { return $GLOBALS['conjurewp_test_template_directory'] ?? '/tmp/wordpress/wp-content/themes/test-theme'; }
}
if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri() { return $GLOBALS['conjurewp_test_template_directory_uri'] ?? 'http://example.com/wp-content/themes/test-theme'; }
}
if (!function_exists('get_parent_theme_file_path')) {
    function get_parent_theme_file_path($file = '') {
        $path = get_template_directory();
        return $file ? $path . '/' . ltrim($file, '/') : $path;
    }
}
if (!function_exists('get_parent_theme_file_uri')) {
    function get_parent_theme_file_uri($file = '') {
        $uri = get_template_directory_uri();
        return $file ? $uri . '/' . ltrim($file, '/') : $uri;
    }
}
if (!function_exists('is_child_theme')) {
    function is_child_theme() { return get_stylesheet_directory() !== get_template_directory(); }
}
if (!function_exists('trailingslashit')) {
    function trailingslashit($value) { return rtrim($value, '/\\') . '/'; }
}
if (!function_exists('admin_url')) {
    function admin_url($path = '', $scheme = 'admin') { return 'http://example.com/wp-admin/' . ltrim($path, '/'); }
}
if (!function_exists('plugin_basename')) {
    function plugin_basename($file) { return basename(dirname($file)) . '/' . basename($file); }
}
if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($text) { return preg_replace('/<[^>]*>/', '', (string) $text); }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str) { return wp_strip_all_tags((string) $str); }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str) { return wp_strip_all_tags((string) $str); }
}
if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name($name) {
        $name = basename((string) $name);
        return preg_replace('/[^A-Za-z0-9._-]/', '-', $name);
    }
}
if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value) {
        $GLOBALS['conjurewp_test_post_meta'][ (int) $post_id ][ $key ] = $value;
        return true;
    }
}
if (!function_exists('update_term_meta')) {
    function update_term_meta($term_id, $key, $value) {
        $GLOBALS['conjurewp_test_term_meta'][ (int) $term_id ][ $key ] = $value;
        return true;
    }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value) { return stripslashes($value); }
}
if (!function_exists('current_user_can')) {
    function current_user_can($capability, ...$args) {
        return $GLOBALS['conjurewp_test_current_user_can'] ?? true;
    }
}
if (!function_exists('register_rest_route')) {
    function register_rest_route($namespace, $route, $args = array(), $override = false) { return true; }
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

if ( ! function_exists( 'wp_http_validate_url' ) ) {
	function wp_http_validate_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $path ) {
		return str_replace( '\\', '/', (string) $path );
	}
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		if ( ! isset( $GLOBALS['conjurewp_test_transients'][ $key ] ) ) {
			return false;
		}
		$entry = $GLOBALS['conjurewp_test_transients'][ $key ];
		if ( ! empty( $entry['expires'] ) && time() > $entry['expires'] ) {
			unset( $GLOBALS['conjurewp_test_transients'][ $key ] );
			return false;
		}
		return $entry['value'];
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['conjurewp_test_transients'][ $key ] = array(
			'value'   => $value,
			'expires' => $expiration ? time() + (int) $expiration : 0,
		);
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		unset( $GLOBALS['conjurewp_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return isset( $GLOBALS['conjurewp_test_user_id'] ) ? (int) $GLOBALS['conjurewp_test_user_id'] : 1;
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		$title = strtolower( (string) $title );
		$title = preg_replace( '/[^a-z0-9]+/', '-', $title );
		return trim( $title, '-' );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

// Define WordPress constants if not already defined
if (!defined('WP_CONTENT_DIR')) {
    define('WP_CONTENT_DIR', '/tmp/wordpress/wp-content');
}
if (!defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', '/tmp/wordpress/wp-content/plugins');
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '', $scheme = null ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl() {
		return true;
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return filter_var( (string) $url, FILTER_SANITIZE_URL );
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $option ) {
		unset( $GLOBALS['conjurewp_test_options'][ $option ] );
		return true;
	}
}
if ( ! function_exists( 'wp_get_nav_menus' ) ) {
	function wp_get_nav_menus() {
		return array();
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $transient, $value, $expiration = 0 ) {
		$GLOBALS['conjurewp_test_transients'][ $transient ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0x0fff ) | 0x4000,
			mt_rand( 0, 0x3fff ) | 0x8000,
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0xffff ),
			mt_rand( 0, 0xffff )
		);
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return true;
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) {
		return 'Test Site';
	}
}
