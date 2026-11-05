<?php
/**
 * ConjureWP runtime helpers.
 *
 * Shared bootstrap utilities used by both plugin and theme-embedded entry points.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'conjurewp_normalize_runtime_path' ) ) {
	/**
	 * Normalise a filesystem path and ensure it has a trailing slash.
	 *
	 * @param string $path Filesystem path.
	 * @return string
	 */
	function conjurewp_normalize_runtime_path( $path ) {
		if ( function_exists( 'wp_normalize_path' ) ) {
			$path = wp_normalize_path( $path );
		} else {
			$path = str_replace( '\\', '/', $path );
		}

		return trailingslashit( rtrim( $path, '/\\' ) );
	}
}

if ( ! function_exists( 'conjurewp_define_runtime' ) ) {
	/**
	 * Define shared runtime constants for the active bootstrap mode.
	 *
	 * @param array $args Runtime configuration.
	 * @return array
	 */
	function conjurewp_define_runtime( $args = array() ) {
		$defaults = array(
			'mode'      => defined( 'CONJUREWP_PLUGIN_DIR' ) ? 'plugin' : 'theme',
			'base_path' => defined( 'CONJUREWP_PLUGIN_DIR' ) ? CONJUREWP_PLUGIN_DIR : dirname( __DIR__ ),
			'base_url'  => defined( 'CONJUREWP_PLUGIN_URL' ) ? CONJUREWP_PLUGIN_URL : '',
			'file'      => defined( 'CONJUREWP_PLUGIN_FILE' ) ? CONJUREWP_PLUGIN_FILE : '',
		);

		$args = wp_parse_args( $args, $defaults );

		$runtime = array(
			'mode'      => 'plugin' === $args['mode'] ? 'plugin' : 'theme',
			'base_path' => conjurewp_normalize_runtime_path( $args['base_path'] ),
			'base_url'  => empty( $args['base_url'] ) ? '' : trailingslashit( $args['base_url'] ),
			'file'      => $args['file'],
		);

		if ( ! defined( 'CONJUREWP_VERSION' ) ) {
			define( 'CONJUREWP_VERSION', '1.0.0' );
		}

		if ( ! defined( 'CONJUREWP_BASE_PATH' ) ) {
			define( 'CONJUREWP_BASE_PATH', $runtime['base_path'] );
		}

		if ( ! defined( 'CONJUREWP_BASE_URL' ) ) {
			define( 'CONJUREWP_BASE_URL', $runtime['base_url'] );
		}

		if ( ! defined( 'CONJUREWP_RUNTIME_MODE' ) ) {
			define( 'CONJUREWP_RUNTIME_MODE', $runtime['mode'] );
		}

		if ( ! empty( $runtime['file'] ) && ! defined( 'CONJUREWP_RUNTIME_FILE' ) ) {
			define( 'CONJUREWP_RUNTIME_FILE', $runtime['file'] );
		}

		if ( 'plugin' === $runtime['mode'] ) {
			if ( ! defined( 'CONJUREWP_PLUGIN_DIR' ) ) {
				define( 'CONJUREWP_PLUGIN_DIR', $runtime['base_path'] );
			}

			if ( ! defined( 'CONJUREWP_PLUGIN_URL' ) ) {
				define( 'CONJUREWP_PLUGIN_URL', $runtime['base_url'] );
			}

			if ( ! empty( $runtime['file'] ) && ! defined( 'CONJUREWP_PLUGIN_FILE' ) ) {
				define( 'CONJUREWP_PLUGIN_FILE', $runtime['file'] );
			}
		}

		return $runtime;
	}
}

if ( ! function_exists( 'conjurewp_should_boot_core' ) ) {
	/**
	 * Whether to boot the full wizard core for this request.
	 *
	 * The onboarding UI and importers are admin/REST/CLI concerns. Booting
	 * them on ordinary front-end requests only adds parsing and option queries.
	 *
	 * @return bool
	 */
	function conjurewp_should_boot_core() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return true;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		// REST_REQUEST is defined on parse_request, after plugins_loaded.
		if ( ! empty( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( ! empty( $_SERVER['REQUEST_URI'] ) && function_exists( 'rest_get_url_prefix' ) ) {
			$request_path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$rest_prefix  = '/' . trim( rest_get_url_prefix(), '/' ) . '/';

			if ( is_string( $request_path ) && false !== strpos( $request_path, $rest_prefix ) ) {
				return true;
			}
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return true;
		}

		/**
		 * Filter whether the wizard core boots on front-end requests.
		 *
		 * Theme embeds keep the previous behaviour; plugin installs can opt in.
		 *
		 * @param bool $boot Whether to boot.
		 */
		return (bool) apply_filters( 'conjurewp_boot_on_frontend', ! conjurewp_is_plugin_runtime() );
	}
}

if ( ! function_exists( 'conjurewp_get_runtime_mode' ) ) {
	/**
	 * Get the current runtime mode.
	 *
	 * @return string
	 */
	function conjurewp_get_runtime_mode() {
		return defined( 'CONJUREWP_RUNTIME_MODE' ) ? CONJUREWP_RUNTIME_MODE : 'plugin';
	}
}

if ( ! function_exists( 'conjurewp_is_plugin_runtime' ) ) {
	/**
	 * Check whether ConjureWP is running as a plugin.
	 *
	 * @return bool
	 */
	function conjurewp_is_plugin_runtime() {
		return 'plugin' === conjurewp_get_runtime_mode();
	}
}

if ( ! function_exists( 'conjurewp_get_runtime_path' ) ) {
	/**
	 * Get an absolute runtime path.
	 *
	 * @param string $relative_path Optional relative path.
	 * @return string
	 */
	function conjurewp_get_runtime_path( $relative_path = '' ) {
		$base_path = defined( 'CONJUREWP_BASE_PATH' ) ? CONJUREWP_BASE_PATH : ( defined( 'CONJUREWP_PLUGIN_DIR' ) ? CONJUREWP_PLUGIN_DIR : conjurewp_normalize_runtime_path( dirname( __DIR__ ) ) );

		if ( empty( $relative_path ) ) {
			return $base_path;
		}

		return trailingslashit( $base_path ) . ltrim( $relative_path, '/\\' );
	}
}

if ( ! function_exists( 'conjurewp_get_runtime_url' ) ) {
	/**
	 * Get a runtime URL.
	 *
	 * @param string $relative_path Optional relative path.
	 * @return string
	 */
	function conjurewp_get_runtime_url( $relative_path = '' ) {
		$base_url = defined( 'CONJUREWP_BASE_URL' ) ? CONJUREWP_BASE_URL : ( defined( 'CONJUREWP_PLUGIN_URL' ) ? CONJUREWP_PLUGIN_URL : '' );

		if ( empty( $relative_path ) || empty( $base_url ) ) {
			return $base_url;
		}

		return trailingslashit( $base_url ) . ltrim( $relative_path, '/\\' );
	}
}

if ( ! function_exists( 'conjurewp_get_theme_embed_roots' ) ) {
	/**
	 * Get the active theme root paths and URLs for embed resolution.
	 *
	 * Returns unique stylesheet/template roots so embedded packages can resolve
	 * correctly from either a child theme or a parent theme.
	 *
	 * @return array<int, array{path:string,url:string}>
	 */
	function conjurewp_get_theme_embed_roots() {
		$roots = array();

		$candidates = array(
			array(
				'path' => function_exists( 'get_stylesheet_directory' ) ? get_stylesheet_directory() : '',
				'url'  => function_exists( 'get_stylesheet_directory_uri' ) ? get_stylesheet_directory_uri() : '',
			),
			array(
				'path' => function_exists( 'get_template_directory' ) ? get_template_directory() : ( function_exists( 'get_parent_theme_file_path' ) ? get_parent_theme_file_path() : '' ),
				'url'  => function_exists( 'get_template_directory_uri' ) ? get_template_directory_uri() : ( function_exists( 'get_parent_theme_file_uri' ) ? get_parent_theme_file_uri() : '' ),
			),
		);

		foreach ( $candidates as $candidate ) {
			if ( empty( $candidate['path'] ) ) {
				continue;
			}

			$normalised_path = conjurewp_normalize_runtime_path( $candidate['path'] );

			if ( isset( $roots[ $normalised_path ] ) ) {
				continue;
			}

			$roots[ $normalised_path ] = array(
				'path' => $normalised_path,
				'url'  => empty( $candidate['url'] ) ? '' : trailingslashit( $candidate['url'] ),
			);
		}

		return array_values( $roots );
	}
}

if ( ! function_exists( 'conjurewp_get_theme_embed_root' ) ) {
	/**
	 * Get the owning theme root for an embedded ConjureWP package.
	 *
	 * @param string $base_path Embedded package base path.
	 * @return array{path:string,url:string}
	 */
	function conjurewp_get_theme_embed_root( $base_path = '' ) {
		$roots = conjurewp_get_theme_embed_roots();

		if ( empty( $roots ) ) {
			return array(
				'path' => '',
				'url'  => '',
			);
		}

		$normalised_base_path = empty( $base_path ) ? conjurewp_get_runtime_path() : conjurewp_normalize_runtime_path( $base_path );

		foreach ( $roots as $root ) {
			if ( 0 === strpos( $normalised_base_path, $root['path'] ) ) {
				return $root;
			}
		}

		return $roots[0];
	}
}

if ( ! function_exists( 'conjurewp_get_theme_embed_root_path' ) ) {
	/**
	 * Get the owning theme root path for an embedded ConjureWP package.
	 *
	 * @param string $base_path Embedded package base path.
	 * @return string
	 */
	function conjurewp_get_theme_embed_root_path( $base_path = '' ) {
		$root = conjurewp_get_theme_embed_root( $base_path );

		return empty( $root['path'] ) ? '' : $root['path'];
	}
}

if ( ! function_exists( 'conjurewp_get_theme_embed_base_url' ) ) {
	/**
	 * Derive the URL for a ConjureWP copy embedded inside a theme.
	 *
	 * @param string $base_path Embedded package base path.
	 * @return string
	 */
	function conjurewp_get_theme_embed_base_url( $base_path ) {
		$theme_root = conjurewp_get_theme_embed_root( $base_path );

		if ( empty( $theme_root['path'] ) || empty( $theme_root['url'] ) ) {
			return '';
		}

		$normalised_base_path = conjurewp_normalize_runtime_path( $base_path );
		$normalised_theme_dir = $theme_root['path'];

		if ( 0 !== strpos( $normalised_base_path, $normalised_theme_dir ) ) {
			return $theme_root['url'];
		}

		$relative_path  = trim( substr( $normalised_base_path, strlen( $normalised_theme_dir ) ), '/' );
		$theme_root_url = rtrim( $theme_root['url'], '/\\' );

		return '' === $relative_path
			? $theme_root['url']
			: trailingslashit( $theme_root_url . '/' . $relative_path );
	}
}

if ( ! function_exists( 'conjurewp_should_expose_error_details' ) ) {
	/**
	 * Whether detailed error messages may be returned to clients.
	 *
	 * @return bool
	 */
	function conjurewp_should_expose_error_details() {
		if ( defined( 'CONJUREWP_DEBUG' ) && CONJUREWP_DEBUG ) {
			return true;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			return true;
		}

		return (bool) apply_filters( 'conjurewp_expose_error_details', false );
	}
}

if ( ! function_exists( 'conjurewp_safe_error_message' ) ) {
	/**
	 * Return a client-safe error message for production responses.
	 *
	 * Full details are still written to logs by callers; this helper only
	 * gates what is exposed in AJAX/REST payloads.
	 *
	 * @param Throwable|string $error    Throwable or raw message.
	 * @param string           $fallback Optional fallback when details are hidden.
	 * @return string
	 */
	function conjurewp_safe_error_message( $error, $fallback = '' ) {
		$message = '';

		if ( $error instanceof Throwable ) {
			$message = $error->getMessage();
		} elseif ( is_string( $error ) ) {
			$message = $error;
		}

		if ( conjurewp_should_expose_error_details() && '' !== $message ) {
			return $message;
		}

		if ( '' !== $fallback ) {
			return $fallback;
		}

		return __( 'An unexpected error occurred. Please try again or contact support.', 'conjurewp' );
	}
}

if ( ! function_exists( 'conjurewp_safe_import_message' ) ) {
	/**
	 * Client-safe message for import failures (paths and WP_Error details gated in production).
	 *
	 * @param Throwable|string|WP_Error $detail   Error source.
	 * @param string                    $fallback Message when details are hidden.
	 * @return string
	 */
	function conjurewp_safe_import_message( $detail, $fallback = '' ) {
		if ( is_wp_error( $detail ) ) {
			$detail = $detail->get_error_message();
		}

		return conjurewp_safe_error_message( $detail, $fallback );
	}
}

if ( ! function_exists( 'conjurewp_json_decode' ) ) {
	/**
	 * Decode JSON with a bounded maximum depth to reduce memory exhaustion risk.
	 *
	 * @param string $json       JSON string.
	 * @param bool   $assoc      Return associative array when true.
	 * @param int    $max_depth  Maximum nesting depth (filterable).
	 * @return mixed|null Decoded value, or null on failure / excessive depth.
	 */
	function conjurewp_json_decode( $json, $assoc = false, $max_depth = 0 ) {
		if ( '' === $json || ! is_string( $json ) ) {
			return null;
		}

		if ( $max_depth <= 0 ) {
			$max_depth = (int) apply_filters( 'conjurewp_json_decode_max_depth', 32 );
		}

		$decoded = json_decode( $json, $assoc, max( 1, $max_depth ) );

		if ( JSON_ERROR_DEPTH === json_last_error() ) {
			return null;
		}

		return $decoded;
	}
}

if ( ! function_exists( 'conjurewp_sanitize_acf_json_save_path' ) ) {
	/**
	 * Sanitise a relative ACF JSON directory path for use inside the active theme.
	 *
	 * @param string $relative_path Path relative to the theme root.
	 * @return string
	 */
	function conjurewp_sanitize_acf_json_save_path( $relative_path ) {
		$relative_path = is_string( $relative_path ) ? trim( $relative_path ) : 'acf-json';

		if ( '' === $relative_path ) {
			return 'acf-json';
		}

		$relative_path = str_replace( array( '..', '\\', "\0" ), '', $relative_path );
		$relative_path = preg_replace( '#/+#', '/', $relative_path );
		$relative_path = trim( (string) $relative_path, "/ \t\n\r\0\x0B" );

		return '' === $relative_path ? 'acf-json' : $relative_path;
	}
}

if ( ! function_exists( 'conjurewp_get_acf_json_save_path_config_default' ) ) {
	/**
	 * Default ACF JSON path from conjurewp-config.php (developer preset).
	 *
	 * @return string
	 */
	function conjurewp_get_acf_json_save_path_config_default() {
		if ( defined( 'CONJUREWP_CONFIG_ACF_JSON_SAVE_PATH' ) ) {
			return conjurewp_sanitize_acf_json_save_path( CONJUREWP_CONFIG_ACF_JSON_SAVE_PATH );
		}

		global $conjurewp;

		if ( isset( $conjurewp ) && $conjurewp instanceof Conjure && ! empty( $conjurewp->acf_json_save_path ) ) {
			return conjurewp_sanitize_acf_json_save_path( $conjurewp->acf_json_save_path );
		}

		return 'acf-json';
	}
}

if ( ! function_exists( 'conjurewp_get_acf_json_save_path' ) ) {
	/**
	 * Resolve the ACF local JSON folder path (relative to the active theme).
	 *
	 * Priority: filter → wp-config constant → saved wizard option → conjurewp-config preset → acf-json.
	 *
	 * @return string
	 */
	function conjurewp_get_acf_json_save_path() {
		$filtered = apply_filters( 'conjurewp_acf_json_save_path', null );

		if ( null !== $filtered && '' !== $filtered ) {
			return conjurewp_sanitize_acf_json_save_path( $filtered );
		}

		if ( defined( 'CONJUREWP_ACF_JSON_SAVE_PATH' ) ) {
			return conjurewp_sanitize_acf_json_save_path( CONJUREWP_ACF_JSON_SAVE_PATH );
		}

		$option = get_option( 'conjure_acf_json_save_path', '' );

		if ( is_string( $option ) && '' !== $option ) {
			return conjurewp_sanitize_acf_json_save_path( $option );
		}

		return conjurewp_get_acf_json_save_path_config_default();
	}
}

if ( ! function_exists( 'conjurewp_rest_import_rate_limit' ) ) {
	/**
	 * Enforce per-user cooldown between REST demo imports.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return true|WP_Error True when allowed; WP_Error with 429 when rate limited.
	 */
	function conjurewp_rest_import_rate_limit( $user_id ) {
		$user_id = absint( $user_id );

		if ( ! $user_id ) {
			return new WP_Error(
				'rest_import_unauthorized',
				__( 'You must be logged in to run imports.', 'conjurewp' ),
				array( 'status' => 401 )
			);
		}

		$key      = 'conjurewp_rest_import_rl_' . $user_id;
		$cooldown = max( 1, (int) apply_filters( 'conjurewp_rest_import_cooldown', 120 ) );
		$last_run = get_transient( $key );

		if ( false !== $last_run ) {
			$elapsed     = time() - (int) $last_run;
			$retry_after = max( 1, $cooldown - $elapsed );

			return new WP_Error(
				'rest_import_rate_limited',
				__( 'Please wait before starting another import.', 'conjurewp' ),
				array(
					'status'      => 429,
					'retry_after' => $retry_after,
				)
			);
		}

		set_transient( $key, time(), $cooldown );

		return true;
	}
}

if ( ! function_exists( 'conjurewp_is_private_or_reserved_ip' ) ) {
	/**
	 * Whether an IP address is private, reserved, or otherwise unsafe for server-side fetches.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	function conjurewp_is_private_or_reserved_ip( $ip ) {
		if ( empty( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return true;
		}

		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

		return false === filter_var( $ip, FILTER_VALIDATE_IP, $flags );
	}
}

if ( ! function_exists( 'conjurewp_resolve_remote_ips' ) ) {
	/**
	 * Resolve a remote host to its IP addresses without validating them.
	 *
	 * @param string $host Hostname or IP address.
	 * @return string[]
	 */
	function conjurewp_resolve_remote_ips( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$ips     = array();
		$records = @dns_get_record( $host, DNS_A + DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				}
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		if ( empty( $ips ) ) {
			$ipv4 = gethostbyname( $host );
			if ( $ipv4 && $ipv4 !== $host && filter_var( $ipv4, FILTER_VALIDATE_IP ) ) {
				$ips[] = $ipv4;
			}
		}

		return array_values( array_unique( $ips ) );
	}
}

if ( ! function_exists( 'conjurewp_validate_remote_url' ) ) {
	/**
	 * Validate a remote URL before server-side download (SSRF hardening).
	 *
	 * @param string $url Remote URL.
	 * @return true|WP_Error
	 */
	function conjurewp_validate_remote_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return new WP_Error(
				'conjurewp_empty_url',
				__( 'Missing URL for remote download.', 'conjurewp' )
			);
		}

		$parts = wp_parse_url( $url );

		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error(
				'conjurewp_invalid_url',
				__( 'Invalid remote URL.', 'conjurewp' )
			);
		}

		$scheme          = strtolower( $parts['scheme'] );
		$allowed_schemes = apply_filters( 'conjurewp_allowed_remote_schemes', array( 'https' ) );

		if ( ! in_array( $scheme, $allowed_schemes, true ) ) {
			return new WP_Error(
				'conjurewp_unsafe_scheme',
				__( 'Only HTTPS remote URLs are allowed.', 'conjurewp' )
			);
		}

		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
			return new WP_Error(
				'conjurewp_unsafe_url',
				__( 'Remote URL failed safety validation.', 'conjurewp' )
			);
		}

		$host = strtolower( $parts['host'] );

		if ( in_array( $host, array( 'localhost', 'metadata.google.internal' ), true ) ) {
			return new WP_Error(
				'conjurewp_blocked_host',
				__( 'Remote URL host is not allowed.', 'conjurewp' )
			);
		}

		$resolved_ips = conjurewp_resolve_remote_ips( $host );

		foreach ( $resolved_ips as $ip ) {
			if ( conjurewp_is_private_or_reserved_ip( $ip ) ) {
				return new WP_Error(
					'conjurewp_private_ip',
					__( 'Remote URL resolves to a private or reserved address.', 'conjurewp' )
				);
			}
		}

		/**
		 * Filter whether a remote URL is allowed after built-in checks.
		 *
		 * @param true|WP_Error $allowed Validation result.
		 * @param string        $url     URL being validated.
		 */
		return apply_filters( 'conjurewp_validate_remote_url', true, $url );
	}
}

if ( ! function_exists( 'conjurewp_get_max_remote_download_bytes' ) ) {
	/**
	 * Maximum bytes allowed for a remote demo download.
	 *
	 * @return int
	 */
	function conjurewp_get_max_remote_download_bytes() {
		return (int) apply_filters( 'conjurewp_max_remote_download_bytes', 500 * 1024 * 1024 );
	}
}

if ( ! function_exists( 'conjurewp_safe_remote_request' ) ) {
	/**
	 * Perform a remote request after SSRF-validating every redirect hop.
	 *
	 * The WordPress HTTP API validates only the initial URL when following
	 * redirects internally, so redirects are handled here.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    Remote URL.
	 * @param array  $args   Request arguments.
	 * @return array|WP_Error
	 */
	function conjurewp_safe_remote_request( $method, $url, $args = array() ) {
		$validated = conjurewp_validate_remote_url( $url );

		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		// Pin the validated IP at connection time to prevent DNS rebinding.
		if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return new WP_Error(
				'conjurewp_curl_required',
				__( 'Remote downloads require the PHP cURL extension.', 'conjurewp' )
			);
		}

		$defaults = array(
			'timeout'             => 30,
			'reject_unsafe_urls'  => true,
			'limit_response_size' => conjurewp_get_max_remote_download_bytes(),
		);

		$args                = wp_parse_args( $args, $defaults );
		$args['method']      = strtoupper( (string) $method );
		$args['redirection'] = 0;
		$max_redirects       = max( 0, (int) apply_filters( 'conjurewp_max_redirects', 3 ) );

		for ( $hop = 0; $hop <= $max_redirects; $hop++ ) {
			$host     = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$scheme   = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
			$port     = (int) wp_parse_url( $url, PHP_URL_PORT );
			$port     = $port > 0 ? $port : ( 'https' === $scheme ? 443 : 80 );
			$resolved = conjurewp_resolve_remote_ips( $host );

			if ( empty( $resolved ) ) {
				return new WP_Error(
					'conjurewp_unresolvable_host',
					__( 'Remote URL could not be resolved to a public address.', 'conjurewp' )
				);
			}

			foreach ( $resolved as $ip ) {
				if ( conjurewp_is_private_or_reserved_ip( $ip ) ) {
					return new WP_Error(
						'conjurewp_private_ip',
						__( 'Remote URL resolves to a private or reserved address.', 'conjurewp' )
					);
				}
			}

			$pin_applied = false;
			$pin         = static function ( $handle, $request_args, $request_url ) use ( $host, $port, $resolved, &$pin_applied ) {
				$request_host = strtolower( (string) wp_parse_url( $request_url, PHP_URL_HOST ) );

				if ( $request_host !== $host ) {
					return;
				}

				$request_port = (int) wp_parse_url( $request_url, PHP_URL_PORT );
				$request_port = $request_port > 0 ? $request_port : $port;
				$resolve      = array();

				foreach ( $resolved as $ip ) {
					$address   = false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip;
					$resolve[] = $host . ':' . $request_port . ':' . $address;
				}

				$pin_applied = (bool) curl_setopt( $handle, CURLOPT_RESOLVE, $resolve );
			};

			add_action( 'http_api_curl', $pin, 10, 3 );

			try {
				$response = wp_remote_request( $url, $args );
			} finally {
				remove_action( 'http_api_curl', $pin, 10 );
			}

			if ( ! $pin_applied ) {
				return new WP_Error(
					'conjurewp_unpinned_transport',
					__( 'Remote request transport could not be pinned to the validated IP address.', 'conjurewp' )
				);
			}

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				return $response;
			}

			// Never forward POST bodies (licences, webhook payloads) to a
			// redirect target; callers treat the 3xx response as an error.
			if ( ! in_array( $args['method'], array( 'GET', 'HEAD' ), true ) ) {
				return $response;
			}

			$location = wp_remote_retrieve_header( $response, 'location' );

			if ( empty( $location ) ) {
				return $response;
			}

			$location  = WP_Http::make_absolute_url( $location, $url );
			$validated = conjurewp_validate_remote_url( $location );

			if ( is_wp_error( $validated ) ) {
				return $validated;
			}

			// Discard the redirect body written by streaming requests.
			if ( ! empty( $args['filename'] ) && file_exists( $args['filename'] ) ) {
				wp_delete_file( $args['filename'] );
			}

			$url = $location;
		}

		return new WP_Error(
			'conjurewp_too_many_redirects',
			__( 'Remote request exceeded the maximum number of redirects.', 'conjurewp' )
		);
	}
}

if ( ! function_exists( 'conjurewp_safe_remote_get' ) ) {
	/**
	 * Perform a remote GET after SSRF validation.
	 *
	 * @param string $url  Remote URL.
	 * @param array  $args Request arguments.
	 * @return array|WP_Error
	 */
	function conjurewp_safe_remote_get( $url, $args = array() ) {
		return conjurewp_safe_remote_request( 'GET', $url, $args );
	}
}

if ( ! function_exists( 'conjurewp_safe_remote_head' ) ) {
	/**
	 * Perform a remote HEAD after SSRF validation.
	 *
	 * @param string $url  Remote URL.
	 * @param array  $args Request arguments.
	 * @return array|WP_Error
	 */
	function conjurewp_safe_remote_head( $url, $args = array() ) {
		return conjurewp_safe_remote_request( 'HEAD', $url, $args );
	}
}

if ( ! function_exists( 'conjurewp_safe_remote_post' ) ) {
	/**
	 * Perform a remote POST after SSRF validation.
	 *
	 * @param string $url  Remote URL.
	 * @param array  $args Request arguments.
	 * @return array|WP_Error
	 */
	function conjurewp_safe_remote_post( $url, $args = array() ) {
		return conjurewp_safe_remote_request( 'POST', $url, $args );
	}
}

if ( ! function_exists( 'conjurewp_import_lock_key' ) ) {
	/**
	 * Transient key for the global import mutex.
	 *
	 * @return string
	 */
	function conjurewp_import_lock_key() {
		return 'conjurewp_import_lock';
	}
}

if ( ! function_exists( 'conjurewp_acquire_import_lock' ) ) {
	/**
	 * Acquire a site-wide import lock.
	 *
	 * @param int $ttl Lock TTL in seconds.
	 * @return true|WP_Error
	 */
	function conjurewp_acquire_import_lock( $ttl = HOUR_IN_SECONDS ) {
		$key     = conjurewp_import_lock_key();
		$ttl     = max( 60, (int) $ttl );
		$current = get_transient( $key );
		$user_id = get_current_user_id();

		if ( false !== $current && is_array( $current ) ) {
			$owner = isset( $current['user_id'] ) ? (int) $current['user_id'] : 0;

			if ( $owner && $owner === (int) $user_id ) {
				set_transient(
					$key,
					array(
						'user_id'   => $user_id,
						'started'   => isset( $current['started'] ) ? (int) $current['started'] : time(),
						'refreshed' => time(),
					),
					$ttl
				);
				return true;
			}

			return new WP_Error(
				'conjurewp_import_locked',
				__( 'Another import is already in progress. Please wait for it to finish.', 'conjurewp' ),
				array( 'status' => 409 )
			);
		}

		$locked = set_transient(
			$key,
			array(
				'user_id'   => $user_id,
				'started'   => time(),
				'refreshed' => time(),
			),
			$ttl
		);

		if ( ! $locked ) {
			return new WP_Error(
				'conjurewp_import_lock_failed',
				__( 'Unable to start import lock.', 'conjurewp' ),
				array( 'status' => 500 )
			);
		}

		return true;
	}
}

if ( ! function_exists( 'conjurewp_release_import_lock' ) ) {
	/**
	 * Release the site-wide import lock when owned by the current user (or force).
	 *
	 * @param bool $force Force release regardless of owner.
	 * @return void
	 */
	function conjurewp_release_import_lock( $force = false ) {
		$key     = conjurewp_import_lock_key();
		$current = get_transient( $key );

		if ( false === $current ) {
			return;
		}

		if ( ! $force && is_array( $current ) ) {
			$owner = isset( $current['user_id'] ) ? (int) $current['user_id'] : 0;
			// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both sides are dynamic user IDs.
			if ( $owner && $owner !== (int) get_current_user_id() ) {
				return;
			}
		}

		delete_transient( $key );
	}
}

if ( ! function_exists( 'conjurewp_uploaded_files_key' ) ) {
	/**
	 * Per-user transient key for staged upload paths.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return string
	 */
	function conjurewp_uploaded_files_key( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		return 'conjure_uploaded_files_' . $user_id;
	}
}

if ( ! function_exists( 'conjurewp_get_uploaded_files' ) ) {
	/**
	 * Get staged uploaded files for the current (or given) user.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return array
	 */
	function conjurewp_get_uploaded_files( $user_id = null ) {
		$files = get_transient( conjurewp_uploaded_files_key( $user_id ) );

		if ( is_array( $files ) ) {
			return $files;
		}

		// Legacy global key fallback (pre per-user binding).
		$legacy = get_transient( 'conjure_uploaded_files' );
		return is_array( $legacy ) ? $legacy : array();
	}
}

if ( ! function_exists( 'conjurewp_set_uploaded_files' ) ) {
	/**
	 * Persist staged uploaded files for the current user.
	 *
	 * @param array    $files   File map.
	 * @param int|null $user_id Optional user ID.
	 * @return void
	 */
	function conjurewp_set_uploaded_files( $files, $user_id = null ) {
		set_transient( conjurewp_uploaded_files_key( $user_id ), $files, HOUR_IN_SECONDS );
		delete_transient( 'conjure_uploaded_files' );
	}
}

if ( ! function_exists( 'conjurewp_delete_uploaded_files_transient' ) ) {
	/**
	 * Delete staged upload transient for the current user.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return void
	 */
	function conjurewp_delete_uploaded_files_transient( $user_id = null ) {
		delete_transient( conjurewp_uploaded_files_key( $user_id ) );
		delete_transient( 'conjure_uploaded_files' );
	}
}

if ( ! function_exists( 'conjurewp_selected_demo_key' ) ) {
	/**
	 * Per-user transient key for the selected demo.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return string
	 */
	function conjurewp_selected_demo_key( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );

		return 'conjure_selected_demo_index_' . $user_id;
	}
}

if ( ! function_exists( 'conjurewp_get_selected_demo_index' ) ) {
	/**
	 * Get the demo selected by the current (or given) user.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return int|false
	 */
	function conjurewp_get_selected_demo_index( $user_id = null ) {
		$value = get_transient( conjurewp_selected_demo_key( $user_id ) );

		return false === $value ? false : absint( $value );
	}
}

if ( ! function_exists( 'conjurewp_set_selected_demo_index' ) ) {
	/**
	 * Persist the demo selected by the current (or given) user.
	 *
	 * @param int      $index   Demo index.
	 * @param int|null $user_id Optional user ID.
	 * @return void
	 */
	function conjurewp_set_selected_demo_index( $index, $user_id = null ) {
		set_transient( conjurewp_selected_demo_key( $user_id ), absint( $index ), HOUR_IN_SECONDS );
	}
}

if ( ! function_exists( 'conjurewp_delete_selected_demo_index' ) ) {
	/**
	 * Delete the selected demo for the current (or given) user.
	 *
	 * @param int|null $user_id Optional user ID.
	 * @return void
	 */
	function conjurewp_delete_selected_demo_index( $user_id = null ) {
		delete_transient( conjurewp_selected_demo_key( $user_id ) );

		// Remove the legacy site-wide value once.
		delete_transient( 'conjure_selected_demo_index' );
	}
}

if ( ! function_exists( 'conjurewp_import_base_name_key' ) ) {
	/**
	 * Per-user/per-demo transient key for the import file base name.
	 *
	 * @param int|null $user_id        Optional user ID.
	 * @param int      $selected_index Demo index.
	 * @return string
	 */
	function conjurewp_import_base_name_key( $user_id = null, $selected_index = 0 ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );

		return 'conjure_import_file_base_name_' . $user_id . '_' . absint( $selected_index );
	}
}

if ( ! function_exists( 'conjurewp_get_import_base_name' ) ) {
	/**
	 * Get the cached import base name for a user/demo.
	 *
	 * @param int|null $user_id        Optional user ID.
	 * @param int      $selected_index Demo index.
	 * @return string
	 */
	function conjurewp_get_import_base_name( $user_id = null, $selected_index = 0 ) {
		$value = get_transient( conjurewp_import_base_name_key( $user_id, $selected_index ) );

		return is_string( $value ) ? $value : '';
	}
}

if ( ! function_exists( 'conjurewp_set_import_base_name' ) ) {
	/**
	 * Persist the import base name for a user/demo.
	 *
	 * @param string   $base_name      Base name.
	 * @param int|null $user_id        Optional user ID.
	 * @param int      $selected_index Demo index.
	 * @return void
	 */
	function conjurewp_set_import_base_name( $base_name, $user_id = null, $selected_index = 0 ) {
		set_transient(
			conjurewp_import_base_name_key( $user_id, $selected_index ),
			sanitize_text_field( (string) $base_name ),
			HOUR_IN_SECONDS
		);
	}
}

if ( ! function_exists( 'conjurewp_delete_import_base_name' ) ) {
	/**
	 * Delete the cached import base name for a user/demo.
	 *
	 * @param int|null $user_id        Optional user ID.
	 * @param int      $selected_index Demo index.
	 * @return void
	 */
	function conjurewp_delete_import_base_name( $user_id = null, $selected_index = 0 ) {
		delete_transient( conjurewp_import_base_name_key( $user_id, $selected_index ) );

		// Remove the legacy site-wide value once.
		delete_transient( 'conjure_import_file_base_name' );
	}
}

if ( ! function_exists( 'conjurewp_path_is_inside' ) ) {
	/**
	 * Whether a path is inside an expected root directory.
	 *
	 * @param string $path Candidate path.
	 * @param string $root Root directory.
	 * @return bool
	 */
	function conjurewp_path_is_inside( $path, $root ) {
		$real_path = realpath( $path );
		$real_root = realpath( $root );

		if ( false === $real_path || false === $real_root ) {
			return false;
		}

		$real_path = wp_normalize_path( $real_path );
		$real_root = trailingslashit( wp_normalize_path( $real_root ) );

		// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both sides are dynamic paths.
		return 0 === strpos( $real_path, $real_root ) || $real_path === rtrim( $real_root, '/' );
	}
}

if ( ! function_exists( 'conjurewp_maybe_unserialize_safe' ) ) {
	/**
	 * Unserialize imported meta without instantiating objects.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	function conjurewp_maybe_unserialize_safe( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}

		if ( function_exists( 'is_serialized' ) && ! is_serialized( $value ) ) {
			return $value;
		}

		// Detect object payloads without instantiating them.
		if ( preg_match( '/^[aOs]:\d+:/', $value ) && preg_match( '/^O:\d+:"/', ltrim( $value ) ) ) {
			return $value;
		}

		$unserialized = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged

		if ( $unserialized instanceof \__PHP_Incomplete_Class ) {
			return $value;
		}

		return false === $unserialized && 'b:0;' !== $value ? $value : $unserialized;
	}
}

if ( ! function_exists( 'conjurewp_cleanup_download_cache' ) ) {
	/**
	 * Remove cached demo download files for a given base name.
	 *
	 * @param string $base_name Import file base name.
	 * @return void
	 */
	function conjurewp_cleanup_download_cache( $base_name ) {
		$base_name = sanitize_file_name( (string) $base_name );

		if ( '' === $base_name ) {
			return;
		}

		$upload_dir = wp_upload_dir();
		$dir        = trailingslashit( $upload_dir['basedir'] ) . 'ConjureWP/';

		if ( ! is_dir( $dir ) ) {
			return;
		}

		$pattern = $dir . '*' . $base_name . '*';
		$files   = glob( $pattern );

		if ( ! is_array( $files ) ) {
			return;
		}

		foreach ( $files as $file ) {
			if ( is_file( $file ) && conjurewp_path_is_inside( $file, $dir ) ) {
				wp_delete_file( $file );
			}
		}
	}
}

if ( ! function_exists( 'conjurewp_require_once' ) ) {
	/**
	 * Require a file once per request.
	 *
	 * @param string $file Absolute path to a PHP file.
	 * @return bool True when the file exists and is loaded.
	 */
	function conjurewp_require_once( $file ) {
		static $loaded = array();

		if ( empty( $file ) || isset( $loaded[ $file ] ) ) {
			return isset( $loaded[ $file ] );
		}

		if ( ! file_exists( $file ) ) {
			return false;
		}

		require_once $file;
		$loaded[ $file ] = true;

		return true;
	}
}

if ( ! function_exists( 'conjurewp_require_runtime_include' ) ) {
	/**
	 * Require a runtime include file once per request.
	 *
	 * @param string $relative_path Path relative to the ConjureWP base directory.
	 * @return bool
	 */
	function conjurewp_require_runtime_include( $relative_path ) {
		return conjurewp_require_once( conjurewp_get_runtime_path( $relative_path ) );
	}
}

if ( ! function_exists( 'conjurewp_get_conjure' ) ) {
	/**
	 * Get the bootstrapped Conjure instance when available.
	 *
	 * @return Conjure|null
	 */
	function conjurewp_get_conjure() {
		return ( isset( $GLOBALS['conjurewp'] ) && $GLOBALS['conjurewp'] instanceof Conjure )
			? $GLOBALS['conjurewp']
			: null;
	}
}

if ( ! function_exists( 'conjurewp_import_reports_option_key' ) ) {
	/**
	 * Option key for persisted import reports.
	 *
	 * @return string
	 */
	function conjurewp_import_reports_option_key() {
		return 'conjurewp_import_reports';
	}
}

if ( ! function_exists( 'conjurewp_store_import_report' ) ) {
	/**
	 * Persist an import report (keeps the last 10).
	 *
	 * @param array $report Report payload.
	 * @return void
	 */
	function conjurewp_store_import_report( array $report ) {
		$key     = conjurewp_import_reports_option_key();
		$reports = get_option( $key, array() );
		if ( ! is_array( $reports ) ) {
			$reports = array();
		}

		$report = wp_parse_args(
			$report,
			array(
				'id'           => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'import_', true ),
				'created'      => time(),
				'user_id'      => get_current_user_id(),
				'has_failures' => false,
				'status'       => 'completed',
				'message'      => '',
				'demo_index'   => null,
			)
		);

		array_unshift( $reports, $report );
		$reports = array_slice( $reports, 0, 10 );
		update_option( $key, $reports, false );
	}
}

if ( ! function_exists( 'conjurewp_get_import_reports' ) ) {
	/**
	 * Get persisted import reports.
	 *
	 * @param int $limit Max reports to return.
	 * @return array
	 */
	function conjurewp_get_import_reports( $limit = 10 ) {
		$reports = get_option( conjurewp_import_reports_option_key(), array() );
		if ( ! is_array( $reports ) ) {
			return array();
		}
		return array_slice( $reports, 0, max( 1, absint( $limit ) ) );
	}
}

if ( ! function_exists( 'conjurewp_maybe_disable_cf7_autop' ) ) {
	/**
	 * Persist CF7 autop disable across requests when configured by the connector.
	 *
	 * @return void
	 */
	function conjurewp_maybe_disable_cf7_autop() {
		if ( get_option( 'conjure_cf7_autop_disabled' ) ) {
			add_filter( 'wpcf7_autop_or_not', '__return_false' );
		}
	}
	add_action( 'init', 'conjurewp_maybe_disable_cf7_autop', 20 );
}
