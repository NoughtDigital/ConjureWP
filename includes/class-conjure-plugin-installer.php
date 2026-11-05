<?php
/**
 * ConjureWP Plugin Installer
 *
 * A lightweight plugin installer that replaces TGMPA dependency.
 * Handles installation and activation of plugins from WordPress.org or custom sources.
 *
 * @package   ConjureWP
 * @version   2.0.0
 * @link      https://ConjureWP.com/
 * @author    Jake Henshall
 * @copyright Copyright (c) 2024, ConjureWP
 * @license   GPL-3.0-or-later
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-conjure-plugin-installer-skin.php';

/**
 * Conjure_Plugin_Installer class.
 *
 * Handles plugin installation, activation, and status checking.
 */
class Conjure_Plugin_Installer {

	/**
	 * Logger instance.
	 *
	 * @var Conjure_Logger
	 */
	private $logger;

	/**
	 * Registered plugins.
	 *
	 * @var array
	 */
	private $plugins = array();

	/**
	 * Cached WordPress.org plugin list for this request.
	 *
	 * @var array|null
	 */
	private $installed_plugins_cache = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->logger = Conjure_Logger::get_instance();

		// Load required WordPress files.
		$this->load_dependencies();
	}

	/**
	 * Load required WordPress dependencies.
	 */
	private function load_dependencies() {
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Register plugins that can be installed.
	 *
	 * @param array $plugins Array of plugin configurations.
	 */
	public function register_plugins( $plugins ) {
		foreach ( $plugins as $slug => $plugin ) {
			// Normalize plugin data.
			if ( is_string( $plugin ) ) {
				// Simple format: array( 'plugin-slug' ).
				$slug   = $plugin;
				$plugin = array( 'slug' => $slug );
			} elseif ( is_array( $plugin ) && ! isset( $plugin['slug'] ) ) {
				// Format with slug as key: array( 'slug' => array() ).
				$plugin['slug'] = $slug;
			}

			// Set defaults.
			$plugin = wp_parse_args(
				$plugin,
				array(
					'name'     => ucwords( str_replace( array( '-', '_' ), ' ', $slug ) ),
					'slug'     => $slug,
					'source'   => '', // URL or file path for custom plugins.
					'required' => false,
					'version'  => '',
				)
			);

			$this->plugins[ $slug ] = $plugin;
		}

		$this->logger->info( 'Registered ' . count( $plugins ) . ' plugins' );
	}

	/**
	 * Get all registered plugins.
	 *
	 * @return array
	 */
	public function get_plugins() {
		return $this->plugins;
	}

	/**
	 * Get a specific plugin configuration.
	 *
	 * @param string $slug Plugin slug.
	 * @return array|false Plugin data or false if not found.
	 */
	public function get_plugin( $slug ) {
		return isset( $this->plugins[ $slug ] ) ? $this->plugins[ $slug ] : false;
	}

	/**
	 * Check if a plugin is installed.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	public function is_plugin_installed( $slug ) {
		$plugin_file = $this->get_plugin_file( $slug );
		return ! empty( $plugin_file );
	}

	/**
	 * Check if a plugin is active.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	public function is_plugin_active( $slug ) {
		$plugin_file = $this->get_plugin_file( $slug );

		if ( empty( $plugin_file ) ) {
			return false;
		}

		return is_plugin_active( $plugin_file );
	}

	/**
	 * Resolve install/active status for multiple plugin slugs in one pass.
	 *
	 * @param array $slugs Plugin slugs.
	 * @return array<string, array{file:string|false, installed:bool, active:bool}>
	 */
	public function get_slug_status_map( array $slugs ) {
		$all_plugins = $this->get_installed_plugins();
		$status_map  = array();

		foreach ( $slugs as $slug ) {
			$plugin_file         = $this->find_plugin_file_in_list( $slug, $all_plugins );
			$status_map[ $slug ] = array(
				'file'      => $plugin_file,
				'installed' => ! empty( $plugin_file ),
				'active'    => ! empty( $plugin_file ) && is_plugin_active( $plugin_file ),
			);
		}

		return $status_map;
	}

	/**
	 * Find plugin file within a preloaded plugin list.
	 *
	 * @param string $slug        Plugin slug.
	 * @param array  $all_plugins Plugins from get_plugins().
	 * @return string|false
	 */
	private function find_plugin_file_in_list( $slug, $all_plugins ) {
		$possible_files = array(
			$slug . '/' . $slug . '.php',
			$slug . '/index.php',
			$slug . '.php',
		);

		foreach ( $possible_files as $file ) {
			if ( isset( $all_plugins[ $file ] ) ) {
				return $file;
			}
		}

		foreach ( $all_plugins as $file => $plugin_data ) {
			if ( strpos( $file, $slug . '/' ) === 0 ) {
				return $file;
			}
		}

		return false;
	}

	/**
	 * Get plugin file path.
	 *
	 * @param string $slug Plugin slug.
	 * @return string|false
	 */
	public function get_plugin_file( $slug ) {
		return $this->find_plugin_file_in_list( $slug, $this->get_installed_plugins() );
	}

	/**
	 * Get installed plugins (cached per request).
	 *
	 * @return array
	 */
	private function get_installed_plugins() {
		if ( null === $this->installed_plugins_cache ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$this->installed_plugins_cache = get_plugins();
		}

		return $this->installed_plugins_cache;
	}

	/**
	 * Clear the installed-plugins cache (after install/activate).
	 */
	private function flush_installed_plugins_cache() {
		$this->installed_plugins_cache = null;
		wp_clean_plugins_cache();
	}

	/**
	 * Install a plugin from WordPress.org repository.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function install_plugin( $slug ) {
		$this->logger->info( "Installing plugin: {$slug}" );

		// Check if already installed.
		if ( $this->is_plugin_installed( $slug ) ) {
			$this->logger->info( "Plugin '{$slug}' is already installed" );
			return true;
		}

		// Try to get registered plugin data (if pre-registered).
		$plugin = $this->get_plugin( $slug );

		// If plugin has custom source, use it.
		if ( ! empty( $plugin['source'] ) ) {
			return $this->install_from_source( $slug, $plugin['source'] );
		}

		// Otherwise, install from WordPress.org (works with or without registration).
		return $this->install_from_repo( $slug );
	}

	/**
	 * Install plugin from WordPress.org repository.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool|WP_Error
	 */
	private function install_from_repo( $slug ) {
		// Get plugin info from WordPress.org API.
		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections' => false,
					'tags'     => false,
				),
			)
		);

		if ( is_wp_error( $api ) ) {
			$this->logger->error( "Failed to get plugin info for '{$slug}': " . $api->get_error_message() );
			return $api;
		}

		if ( empty( $api->download_link ) ) {
			return new WP_Error( 'missing_download_link', __( 'The plugin repository did not provide a download URL.', 'conjurewp' ) );
		}

		$package = $this->download_package( $api->download_link, $slug );

		if ( is_wp_error( $package ) ) {
			$this->logger->error( "Failed to download plugin '{$slug}': " . $package->get_error_message() );
			return $package;
		}

		// Use Plugin_Upgrader to install the locally downloaded package.
		$upgrader = new Plugin_Upgrader( new Conjure_Plugin_Installer_Skin() );
		$result   = $upgrader->install( $package );

		wp_delete_file( $package );

		if ( is_wp_error( $result ) ) {
			$this->logger->error( "Failed to install plugin '{$slug}': " . $result->get_error_message() );
			return $result;
		}

		if ( false === $result ) {
			$error = new WP_Error( 'installation_failed', "Plugin installation failed for '{$slug}'" );
			$this->logger->error( $error->get_error_message() );
			return $error;
		}

		$this->logger->info( "Successfully installed plugin: {$slug}" );
		$this->flush_installed_plugins_cache();

		return true;
	}

	/**
	 * Install plugin from custom source (ZIP file or URL).
	 *
	 * @param string $slug   Plugin slug.
	 * @param string $source Path or URL to plugin ZIP.
	 * @return bool|WP_Error
	 */
	private function install_from_source( $slug, $source ) {
		$this->logger->info( "Installing plugin '{$slug}' from custom source" );

		$validated_source = $this->validate_plugin_source( $source );

		if ( is_wp_error( $validated_source ) ) {
			$this->logger->error( $validated_source->get_error_message() );
			return $validated_source;
		}

		$package = $validated_source;

		if ( filter_var( $validated_source, FILTER_VALIDATE_URL ) ) {
			$package = $this->download_package( $validated_source, $slug );

			if ( is_wp_error( $package ) ) {
				$this->logger->error( "Failed to download plugin '{$slug}' from source: " . $package->get_error_message() );
				return $package;
			}
		}

		$upgrader = new Plugin_Upgrader( new Conjure_Plugin_Installer_Skin() );
		$result   = $upgrader->install( $package );

		if ( filter_var( $validated_source, FILTER_VALIDATE_URL ) ) {
			wp_delete_file( $package );
		}

		if ( is_wp_error( $result ) ) {
			$this->logger->error( "Failed to install plugin '{$slug}' from source: " . $result->get_error_message() );
			return $result;
		}

		if ( false === $result ) {
			$error = new WP_Error( 'installation_failed', "Plugin installation from source failed for '{$slug}'" );
			$this->logger->error( $error->get_error_message() );
			return $error;
		}

		$this->logger->info( "Successfully installed plugin '{$slug}' from custom source" );
		$this->flush_installed_plugins_cache();

		return true;
	}

	/**
	 * Activate a plugin.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function activate_plugin( $slug ) {
		$this->logger->info( "Activating plugin: {$slug}" );

		$plugin_file = $this->get_plugin_file( $slug );

		if ( empty( $plugin_file ) ) {
			$error = new WP_Error( 'plugin_not_found', "Plugin '{$slug}' is not installed." );
			$this->logger->error( $error->get_error_message() );
			return $error;
		}

		// Check if already active.
		if ( $this->is_plugin_active( $slug ) ) {
			$this->logger->info( "Plugin '{$slug}' is already active" );
			return true;
		}

		// Wrap activation in try-catch to prevent fatal errors from breaking the import process.
		try {
			// Activate the plugin.
			// Use output buffering to catch any errors or output during activation.
			ob_start();
			$result            = activate_plugin( $plugin_file, '', false, true );
			$activation_output = ob_get_clean();

			if ( ! empty( $activation_output ) ) {
				$this->logger->warning( "Plugin '{$slug}' produced output during activation: " . $activation_output );
			}

			if ( is_wp_error( $result ) ) {
				$this->logger->error( "Failed to activate plugin '{$slug}': " . $result->get_error_message() );
				return $result;
			}

			// Verify the plugin is actually active after activation attempt.
			if ( ! $this->is_plugin_active( $slug ) ) {
				$error = new WP_Error( 'activation_verification_failed', "Plugin '{$slug}' activation completed but plugin is not active." );
				$this->logger->error( $error->get_error_message() );
				return $error;
			}

			$this->logger->info( "Successfully activated plugin: {$slug}" );

			return true;
		} catch ( \Exception $e ) {
			$this->logger->error(
				"Exception during plugin activation for '{$slug}': " . $e->getMessage(),
				array( 'trace' => $e->getTraceAsString() )
			);
			return new WP_Error(
				'activation_exception',
				conjurewp_safe_error_message( $e, __( 'Plugin activation failed.', 'conjurewp' ) )
			);
		} catch ( \Error $e ) {
			$this->logger->error(
				"Fatal error during plugin activation for '{$slug}': " . $e->getMessage(),
				array( 'trace' => $e->getTraceAsString() )
			);
			return new WP_Error(
				'activation_fatal_error',
				conjurewp_safe_error_message( $e, __( 'Plugin activation failed.', 'conjurewp' ) )
			);
		}
	}

	/**
	 * Download a plugin ZIP through the redirect-validating HTTP helper.
	 *
	 * Plugin_Upgrader follows redirects internally, so downloading to a local
	 * file first closes the SSRF gap for repository and custom URLs.
	 *
	 * @param string $url  Plugin ZIP URL.
	 * @param string $slug Plugin slug for logging/temp naming.
	 * @return string|WP_Error Local package path or error.
	 */
	private function download_package( $url, $slug ) {
		if ( function_exists( 'conjurewp_validate_remote_url' ) ) {
			$validated = conjurewp_validate_remote_url( $url );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp_file = wp_tempnam( 'conjure-' . sanitize_key( $slug ) . '.zip' );

		if ( empty( $temp_file ) ) {
			return new WP_Error( 'package_temp_failed', __( 'Could not create a temporary file for the plugin download.', 'conjurewp' ) );
		}

		// Plugin_Upgrader identifies packages by extension.
		if ( 'zip' !== strtolower( pathinfo( $temp_file, PATHINFO_EXTENSION ) ) ) {
			$zip_temp = $temp_file . '.zip';

			if ( ! rename( $temp_file, $zip_temp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file( $temp_file );
				return new WP_Error( 'package_temp_failed', __( 'Could not prepare a temporary plugin package.', 'conjurewp' ) );
			}

			$temp_file = $zip_temp;
		}

		$response = conjurewp_safe_remote_get(
			$url,
			array(
				'timeout'             => 300,
				'stream'              => true,
				'filename'            => $temp_file,
				'limit_response_size' => (int) apply_filters( 'conjurewp_plugin_download_max_bytes', 100 * 1024 * 1024 ),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_delete_file( $temp_file );
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			wp_delete_file( $temp_file );
			return new WP_Error(
				'package_download_failed',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Plugin download returned HTTP %d.', 'conjurewp' ),
					$code
				)
			);
		}

		if ( ! file_exists( $temp_file ) || filesize( $temp_file ) < 1 ) {
			wp_delete_file( $temp_file );
			return new WP_Error( 'package_download_empty', __( 'The downloaded plugin package was empty.', 'conjurewp' ) );
		}

		return $temp_file;
	}

	/**
	 * Validate a custom plugin source (local path or HTTPS URL).
	 *
	 * @param string $source Path or URL to plugin ZIP.
	 * @return string|WP_Error Sanitised source or error.
	 */
	private function validate_plugin_source( $source ) {
		$is_url = filter_var( $source, FILTER_VALIDATE_URL );

		if ( $is_url ) {
			$url = esc_url_raw( $source, array( 'https' ) );

			if ( ! $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				return new WP_Error(
					'invalid_plugin_source',
					__( 'Plugin download URLs must use HTTPS.', 'conjurewp' )
				);
			}

			if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				return new WP_Error(
					'invalid_plugin_source',
					__( 'Plugin download URL is not valid.', 'conjurewp' )
				);
			}

			if ( function_exists( 'conjurewp_validate_remote_url' ) ) {
				$validated = conjurewp_validate_remote_url( $url );
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}
			}

			return $url;
		}

		if ( ! file_exists( $source ) ) {
			return new WP_Error(
				'source_not_found',
				__( 'Plugin source file was not found.', 'conjurewp' )
			);
		}

		return $source;
	}

	/**
	 * Install and activate a plugin.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function install_and_activate( $slug ) {
		// Install if not installed.
		if ( ! $this->is_plugin_installed( $slug ) ) {
			$install_result = $this->install_plugin( $slug );

			if ( is_wp_error( $install_result ) ) {
				return $install_result;
			}
		}

		// Activate the plugin.
		return $this->activate_plugin( $slug );
	}

	/**
	 * Batch install and activate multiple plugins with progress tracking.
	 *
	 * @param array $slugs Array of plugin slugs.
	 * @return array Results array with success/error for each plugin.
	 */
	public function batch_install( $slugs ) {
		$results = array();
		$total   = count( $slugs );
		$current = 0;

		foreach ( $slugs as $slug ) {
			++$current;

			// Get plugin name.
			$plugin      = $this->get_plugin( $slug );
			$plugin_name = $plugin ? $plugin['name'] : $slug;

			// Log progress.
			$this->logger->info(
				sprintf(
					/* translators: 1: current number, 2: total number, 3: plugin name */
					__( 'Installing plugin %1$d of %2$d: %3$s', 'conjurewp' ),
					$current,
					$total,
					$plugin_name
				)
			);

			// Allow external progress tracking.
			do_action( 'conjurewp_plugin_install_progress', $slug, $current, $total );

			$result = $this->install_and_activate( $slug );

			$results[ $slug ] = array(
				'success'  => ! is_wp_error( $result ),
				'message'  => is_wp_error( $result ) ? $result->get_error_message() : __( 'Successfully installed and activated', 'conjurewp' ),
				'name'     => $plugin_name,
				'progress' => round( ( $current / $total ) * 100, 0 ),
			);
		}

		return $results;
	}

	/**
	 * Get plugin status with detailed information.
	 *
	 * @param string $slug Plugin slug.
	 * @return array Status information.
	 */
	public function get_plugin_status( $slug ) {
		$plugin = $this->get_plugin( $slug );

		if ( ! $plugin ) {
			return array(
				'exists'    => false,
				'installed' => false,
				'active'    => false,
				'required'  => false,
			);
		}

		return array(
			'exists'    => true,
			'installed' => $this->is_plugin_installed( $slug ),
			'active'    => $this->is_plugin_active( $slug ),
			'required'  => ! empty( $plugin['required'] ),
			'name'      => $plugin['name'],
			'slug'      => $slug,
		);
	}

	/**
	 * Get status of multiple plugins.
	 *
	 * @param array $slugs Array of plugin slugs.
	 * @return array Array of plugin statuses.
	 */
	public function get_plugins_status( $slugs ) {
		$statuses = array();

		foreach ( $slugs as $slug ) {
			$statuses[ $slug ] = $this->get_plugin_status( $slug );
		}

		return $statuses;
	}
}
