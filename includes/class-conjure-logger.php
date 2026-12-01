<?php
/**
 * Logger class.
 *
 * Lightweight file logger for ConjureWP. It intentionally does not depend on
 * a third-party logging package so another plugin loading a different version
 * of Monolog cannot cause a fatal class/interface collision.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger for handling ConjureWP log operations.
 */
class Conjure_Logger {

	const DEBUG     = 100;
	const INFO      = 200;
	const NOTICE    = 250;
	const WARNING   = 300;
	const ERROR     = 400;
	const CRITICAL  = 500;
	const ALERT     = 550;
	const EMERGENCY = 600;

	/**
	 * Whether the logger is ready.
	 *
	 * @var bool
	 */
	private $log = false;

	/**
	 * Absolute path to the log file.
	 *
	 * @var string
	 */
	private $log_path;

	/**
	 * Logger name used in the log prefix.
	 *
	 * @var string
	 */
	private $logger_name;

	/**
	 * Singleton instance.
	 *
	 * @var Conjure_Logger|null
	 */
	private static $instance;

	/**
	 * Logger configuration.
	 *
	 * @var array
	 */
	private $config;

	/**
	 * Whether the log directory has been prepared.
	 *
	 * Deferred so ordinary front-end requests do not touch the filesystem.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Get the singleton instance.
	 *
	 * @param array $config Optional configuration (used on first call or updates).
	 * @return Conjure_Logger
	 */
	public static function get_instance( $config = array() ) {
		if ( null === static::$instance ) {
			if ( empty( $config ) ) {
				$config = apply_filters( 'conjurewp_logger_config', array() );
			}

			if ( empty( $config ) && defined( 'CONJUREWP_LOGGER_CONFIG' ) ) {
				$config = CONJUREWP_LOGGER_CONFIG;
			}

			static::$instance = new static( null, 'conjure-logger', $config );
		} elseif ( ! empty( $config ) ) {
			static::$instance->update_config( $config );
		}

		return static::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @param string|null $log_path Log file path.
	 * @param string      $name     Logger name.
	 * @param array       $config   Configuration.
	 */
	protected function __construct( $log_path = null, $name = 'conjure-logger', $config = array() ) {
		$this->log_path    = $log_path;
		$this->logger_name = $name;

		$default_config = array(
			'enable_rotation'  => true,
			'max_files'        => 5,
			'max_file_size_mb' => 10,
			'min_log_level'    => self::INFO,
		);

		$this->config = wp_parse_args( $config, $default_config );

		if ( $this->is_debug_mode() ) {
			$this->config['min_log_level'] = self::DEBUG;
		}

		$this->config['min_log_level'] = $this->parse_log_level( $this->config['min_log_level'] );
	}

	/**
	 * Prepare the log directory and file on first use.
	 *
	 * @return void
	 */
	private function ensure_initialized() {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;

		if ( empty( $this->log_path ) ) {
			$upload_dir = wp_upload_dir();

			if ( ! empty( $upload_dir['error'] ) ) {
				return;
			}

			$logger_dir = trailingslashit( $upload_dir['basedir'] ) . 'conjure-wp';

			if ( ! file_exists( $logger_dir ) ) {
				wp_mkdir_p( $logger_dir );
			}

			global $wp_filesystem;
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			WP_Filesystem();

			if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
				$index_file = $logger_dir . '/index.php';
				if ( ! file_exists( $index_file ) ) {
					$wp_filesystem->put_contents( $index_file, '<?php // Silence is golden', FS_CHMOD_FILE );
				}

				$htaccess_file = $logger_dir . '/.htaccess';
				if ( ! file_exists( $htaccess_file ) ) {
					$htaccess_content  = "# Protect log files\n";
					$htaccess_content .= "<Files *.log>\n";
					$htaccess_content .= "    <IfModule mod_authz_core.c>\n";
					$htaccess_content .= "        Require all denied\n";
					$htaccess_content .= "    </IfModule>\n";
					$htaccess_content .= "    <IfModule !mod_authz_core.c>\n";
					$htaccess_content .= "        Order allow,deny\n";
					$htaccess_content .= "        Deny from all\n";
					$htaccess_content .= "    </IfModule>\n";
					$htaccess_content .= "</Files>\n";
					$wp_filesystem->put_contents( $htaccess_file, $htaccess_content, FS_CHMOD_FILE );
				}
			}

			// .htaccess rules are ignored by Nginx and some LiteSpeed setups, so the
			// filename carries a site-specific secret to stop the log (which records
			// server paths) being fetched from a predictable public URL.
			// Salts are read directly because wp_hash() is pluggable and may not be
			// loaded yet when the logger first runs during plugin bootstrap.
			$secret         = ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) . ABSPATH;
			$this->log_path = $logger_dir . '/main-' . substr( hash( 'sha256', 'conjurewp_log_file|' . $secret ), 0, 20 ) . '.log';

			$legacy_log = $logger_dir . '/main.log';
			if ( file_exists( $legacy_log ) && ! file_exists( $this->log_path ) ) {
				$filesystem = $this->get_filesystem();
				if ( $filesystem ) {
					$filesystem->move( $legacy_log, $this->log_path, false );
				}
			}
		}

		$this->initialize_logger();
	}

	/**
	 * Mark the logger ready.
	 *
	 * @return bool
	 */
	private function initialize_logger() {
		$this->initialized = true;

		if ( empty( $this->log_path ) || empty( $this->logger_name ) ) {
			$this->log = false;
			return false;
		}

		$this->log = true;
		return true;
	}

	/**
	 * Check and rotate the log file when it exceeds the configured size.
	 *
	 * @return void
	 */
	private function maybe_rotate() {
		if ( ! $this->config['enable_rotation'] || $this->config['max_file_size_mb'] <= 0 ) {
			return;
		}

		if ( ! file_exists( $this->log_path ) ) {
			return;
		}

		$max_bytes = $this->config['max_file_size_mb'] * 1024 * 1024;
		$file_size = filesize( $this->log_path );

		if ( false !== $file_size && $file_size >= $max_bytes ) {
			$this->rotate_log_file();
		}
	}

	/**
	 * Rotate the log file and clean up old files.
	 *
	 * @return void
	 */
	private function rotate_log_file() {
		$log_dir   = dirname( $this->log_path );
		$log_base  = basename( $this->log_path, '.log' );
		$date      = gmdate( 'Y-m-d' );
		$timestamp = time();

		$rotated_file = $log_dir . '/' . $log_base . '-' . $date . '-' . $timestamp . '.log';

		if ( file_exists( $this->log_path ) ) {
			$filesystem = $this->get_filesystem();
			if ( $filesystem ) {
				$filesystem->move( $this->log_path, $rotated_file, true );
			}
		}

		$this->cleanup_old_logs();
		$this->initialize_logger();
	}

	/**
	 * Remove old log files beyond the max_files limit.
	 *
	 * @return void
	 */
	private function cleanup_old_logs() {
		$log_files = $this->get_all_log_files();

		if ( count( $log_files ) <= $this->config['max_files'] ) {
			return;
		}

		usort(
			$log_files,
			function ( $a, $b ) {
				return filemtime( $a ) - filemtime( $b );
			}
		);

		$files_to_remove = array_slice( $log_files, 0, count( $log_files ) - $this->config['max_files'] );
		foreach ( $files_to_remove as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Get a WP_Filesystem instance.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private function get_filesystem() {
		global $wp_filesystem;

		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			return $wp_filesystem;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		return $wp_filesystem instanceof WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * Write one log line.
	 *
	 * @param int    $level   Log level.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	private function write( $level, $message, $context = array() ) {
		$this->ensure_initialized();

		if ( ! $this->log || $level < (int) $this->config['min_log_level'] ) {
			return false;
		}

		$this->maybe_rotate();

		$line = sprintf(
			"[%s] %s.%s: %s %s\n",
			gmdate( 'Y-m-d H:i:s' ),
			$this->logger_name,
			$this->level_name( $level ),
			$this->stringify( $message ),
			empty( $context ) ? '' : $this->stringify( $context )
		);

		$written = @file_put_contents( $this->log_path, $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged

		return false !== $written;
	}

	/**
	 * Convert a log value to a string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function stringify( $value ) {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return false !== $encoded ? $encoded : print_r( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
	}

	/**
	 * Get a readable level name.
	 *
	 * @param int $level Level.
	 * @return string
	 */
	private function level_name( $level ) {
		$levels = array(
			self::DEBUG     => 'DEBUG',
			self::INFO      => 'INFO',
			self::NOTICE    => 'NOTICE',
			self::WARNING   => 'WARNING',
			self::ERROR     => 'ERROR',
			self::CRITICAL  => 'CRITICAL',
			self::ALERT     => 'ALERT',
			self::EMERGENCY => 'EMERGENCY',
		);

		return isset( $levels[ $level ] ) ? $levels[ $level ] : 'INFO';
	}

	/**
	 * Get the log file path.
	 *
	 * @return string
	 */
	public function get_log_path() {
		$this->ensure_initialized();

		return $this->log_path;
	}

	/**
	 * Get all log files, newest first.
	 *
	 * @return array
	 */
	public function get_all_log_files() {
		$this->ensure_initialized();

		$log_dir   = dirname( (string) $this->log_path );
		$log_files = array();

		if ( ! is_dir( $log_dir ) ) {
			return $log_files;
		}

		$files = glob( $log_dir . '/main*.log' );
		if ( ! empty( $files ) ) {
			usort(
				$files,
				function ( $a, $b ) {
					return filemtime( $b ) - filemtime( $a );
				}
			);
			$log_files = $files;
		}

		return $log_files;
	}

	/**
	 * Get logger configuration.
	 *
	 * @return array
	 */
	public function get_config() {
		return $this->config;
	}

	/**
	 * Update logger configuration.
	 *
	 * @param array $config New configuration.
	 * @return void
	 */
	public function update_config( $config ) {
		$this->config = wp_parse_args( $config, $this->config );

		if ( isset( $config['min_log_level'] ) ) {
			$this->config['min_log_level'] = $this->parse_log_level( $this->config['min_log_level'] );
		}

		if ( $this->initialized ) {
			$this->initialize_logger();
		}
	}

	/**
	 * Parse a level string into its numeric value.
	 *
	 * @param string|int $level Level.
	 * @return int
	 */
	private function parse_log_level( $level ) {
		if ( is_int( $level ) ) {
			return $level;
		}

		$level_map = array(
			'DEBUG'     => self::DEBUG,
			'INFO'      => self::INFO,
			'NOTICE'    => self::NOTICE,
			'WARNING'   => self::WARNING,
			'ERROR'     => self::ERROR,
			'CRITICAL'  => self::CRITICAL,
			'ALERT'     => self::ALERT,
			'EMERGENCY' => self::EMERGENCY,
		);

		$level = strtoupper( (string) $level );

		return isset( $level_map[ $level ] ) ? $level_map[ $level ] : self::INFO;
	}

	/**
	 * Log a debug message.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function debug( $message, $context = array() ) {
		return $this->write( self::DEBUG, $message, $context );
	}

	/**
	 * Log an info message.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function info( $message, $context = array() ) {
		return $this->write( self::INFO, $message, $context );
	}

	/**
	 * Log a notice.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function notice( $message, $context = array() ) {
		return $this->write( self::NOTICE, $message, $context );
	}

	/**
	 * Log a warning.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function warning( $message, $context = array() ) {
		return $this->write( self::WARNING, $message, $context );
	}

	/**
	 * Log an error.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function error( $message, $context = array() ) {
		return $this->write( self::ERROR, $message, $context );
	}

	/**
	 * Log an alert.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function alert( $message, $context = array() ) {
		return $this->write( self::ALERT, $message, $context );
	}

	/**
	 * Log an emergency.
	 *
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function emergency( $message, $context = array() ) {
		return $this->write( self::EMERGENCY, $message, $context );
	}

	/**
	 * Check whether debug mode is active.
	 *
	 * @return bool
	 */
	public function is_debug_mode() {
		if ( defined( 'CONJUREWP_DEBUG' ) && CONJUREWP_DEBUG ) {
			return true;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			return true;
		}

		return (bool) apply_filters( 'conjurewp_debug_mode', false );
	}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}
}
