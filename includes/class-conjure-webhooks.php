<?php
/**
 * Host/agency webhooks for import job lifecycle events.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Delivers signed webhook notifications to partner endpoints.
 */
class Conjure_Webhooks {

	const OPTION_KEY = 'conjurewp_webhook_settings';

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'conjure_import_batch_started', array( __CLASS__, 'on_batch_started' ), 10, 2 );
		add_action( 'conjure_import_batch_finished', array( __CLASS__, 'on_batch_finished' ), 10, 1 );
		add_action( 'conjure_import_batch_purged', array( __CLASS__, 'on_batch_purged' ), 10, 3 );
		add_action( 'conjure_connector_native_synced', array( __CLASS__, 'on_connector_synced' ), 10, 2 );
	}

	/**
	 * Get webhook settings.
	 *
	 * @return array{url:string,secret:string,enabled:bool,events:array}
	 */
	public static function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );
		return wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'url'     => '',
				'secret'  => '',
				'enabled' => false,
				'events'  => array( 'import.started', 'import.finished', 'import.purged', 'connector.synced' ),
			)
		);
	}

	/**
	 * Update settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	public static function update_settings( array $settings ) {
		$current = self::get_settings();
		$merged  = array(
			'url'     => isset( $settings['url'] ) ? esc_url_raw( $settings['url'] ) : $current['url'],
			'secret'  => isset( $settings['secret'] ) ? sanitize_text_field( $settings['secret'] ) : $current['secret'],
			'enabled' => ! empty( $settings['enabled'] ),
			'events'  => isset( $settings['events'] ) && is_array( $settings['events'] )
				? array_map( 'sanitize_key', $settings['events'] )
				: $current['events'],
		);
		update_option( self::OPTION_KEY, $merged, false );
	}

	/**
	 * Dispatch a webhook event.
	 *
	 * @param string $event Event name.
	 * @param array  $payload Payload.
	 * @return true|WP_Error
	 */
	public static function dispatch( $event, array $payload = array() ) {
		$settings = self::get_settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['url'] ) ) {
			return true;
		}
		if ( ! in_array( $event, (array) $settings['events'], true ) ) {
			return true;
		}

		if ( function_exists( 'conjurewp_validate_remote_url' ) ) {
			$validated = conjurewp_validate_remote_url( $settings['url'] );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
		}

		$body = array(
			'event'     => $event,
			'site_url'  => home_url(),
			'timestamp' => time(),
			'payload'   => $payload,
		);

		$json    = wp_json_encode( $body );
		$headers = array(
			'Content-Type'    => 'application/json',
			'X-Conjure-Event' => $event,
			'X-Conjure-Site'  => home_url(),
		);

		if ( ! empty( $settings['secret'] ) ) {
			$headers['X-Conjure-Signature'] = hash_hmac( 'sha256', $json, $settings['secret'] );
		}

		$response = conjurewp_safe_remote_post(
			$settings['url'],
			array(
				'timeout'     => 8,
				'headers'     => $headers,
				'body'        => $json,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'conjure_webhook_http', 'Webhook HTTP ' . $code );
		}

		return true;
	}

	/**
	 * Dispatch a batch-started webhook.
	 *
	 * @param string $batch_id Batch ID.
	 * @param array  $batch    Batch data.
	 * @return void
	 */
	public static function on_batch_started( $batch_id, $batch ) {
		self::dispatch(
			'import.started',
			array(
				'batch_id' => $batch_id,
				'batch'    => $batch,
			)
		);
	}

	/**
	 * Dispatch a batch-finished webhook.
	 *
	 * @param string $batch_id Batch ID.
	 * @return void
	 */
	public static function on_batch_finished( $batch_id ) {
		self::dispatch( 'import.finished', array( 'batch_id' => $batch_id ) );
	}

	/**
	 * Dispatch a batch-purged webhook.
	 *
	 * @param string $batch_id Batch ID.
	 * @param int    $posts    Deleted posts.
	 * @param int    $terms    Deleted terms.
	 * @return void
	 */
	public static function on_batch_purged( $batch_id, $posts, $terms ) {
		self::dispatch(
			'import.purged',
			array(
				'batch_id' => $batch_id,
				'posts'    => $posts,
				'terms'    => $terms,
			)
		);
	}

	/**
	 * Dispatch a connector-synced webhook.
	 *
	 * @param string $connector_id Connector ID.
	 * @param array  $enabled_keys Enabled keys.
	 * @return void
	 */
	public static function on_connector_synced( $connector_id, $enabled_keys ) {
		self::dispatch(
			'connector.synced',
			array(
				'connector_id' => $connector_id,
				'enabled_keys' => $enabled_keys,
			)
		);
	}
}
