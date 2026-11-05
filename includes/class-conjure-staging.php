<?php
/**
 * Staging environment detection and import bridge hooks.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects staging/local environments and advises safe import paths.
 */
class Conjure_Staging {

	/**
	 * Detect whether the current site looks like staging/local.
	 *
	 * @return array{is_staging:bool,reason:string,provider:string}
	 */
	public static function detect() {
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$host     = is_string( $host ) ? strtolower( $host ) : '';
		$reasons  = array();
		$provider = '';

		$staging_hosts = array( 'localhost', '127.0.0.1', '.local', '.test', 'staging.', '.wpengine.com', '.kinsta.cloud', '.pantheonsite.io', '.myftpupload.com', '.flywheelsites.com', '.cloudwaysapps.com' );
		foreach ( $staging_hosts as $needle ) {
			// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both sides are dynamic host strings.
			if ( false !== strpos( $host, $needle ) || $host === ltrim( $needle, '.' ) ) {
				$reasons[] = 'hostname:' . $needle;
				$provider  = $needle;
				break;
			}
		}

		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && in_array( WP_ENVIRONMENT_TYPE, array( 'local', 'development', 'staging' ), true ) ) {
			$reasons[] = 'wp_environment_type:' . WP_ENVIRONMENT_TYPE;
			$provider  = WP_ENVIRONMENT_TYPE;
		}

		if ( defined( 'WP_LOCAL_DEV' ) && WP_LOCAL_DEV ) {
			$reasons[] = 'WP_LOCAL_DEV';
			$provider  = 'local';
		}

		// Common staging plugins leave markers.
		if ( get_option( 'wpstg_settings' ) || get_option( 'wp_staging_version' ) ) {
			$reasons[] = 'wp-staging';
			$provider  = 'wp-staging';
		}

		$result = array(
			'is_staging' => ! empty( $reasons ),
			'reason'     => implode( ',', $reasons ),
			'provider'   => $provider,
			'home_url'   => home_url(),
		);

		/**
		 * Filter staging detection result.
		 *
		 * @param array $result Detection payload.
		 */
		return apply_filters( 'conjure_staging_detect', $result );
	}

	/**
	 * Whether imports should prefer this environment (staging) over production.
	 *
	 * @return bool
	 */
	public static function prefer_import_here() {
		$detect = self::detect();
		return ! empty( $detect['is_staging'] );
	}

	/**
	 * Human advisory for the content step.
	 *
	 * @return string
	 */
	public static function advisory_message() {
		$detect = self::detect();
		if ( empty( $detect['is_staging'] ) ) {
			return __( 'This looks like a production site. Import demos on staging first when possible, and take a full backup before continuing.', 'conjurewp' );
		}
		return __( 'Staging/local environment detected. This is a safer place to import demos before promoting to production.', 'conjurewp' );
	}
}
