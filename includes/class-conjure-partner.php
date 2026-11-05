<?php
/**
 * Opt-in partner telemetry and defensibility hooks.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anonymous, opt-in usage signals for partner programmes and demo quality.
 */
class Conjure_Partner {

	const OPTION_KEY = 'conjurewp_partner_settings';

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'conjure_import_batch_finished', array( __CLASS__, 'record_import_success' ), 20 );
		add_action( 'conjure_import_batch_purged', array( __CLASS__, 'record_purge' ), 20 );
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );
		return wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'telemetry_opt_in' => false,
				'partner_id'       => '',
				'partner_secret'   => '',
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
		update_option(
			self::OPTION_KEY,
			array(
				'telemetry_opt_in' => ! empty( $settings['telemetry_opt_in'] ),
				'partner_id'       => isset( $settings['partner_id'] ) ? sanitize_text_field( $settings['partner_id'] ) : $current['partner_id'],
				'partner_secret'   => isset( $settings['partner_secret'] ) ? sanitize_text_field( $settings['partner_secret'] ) : $current['partner_secret'],
			),
			false
		);
	}

	/**
	 * Record anonymised import success locally (and optionally ping partners).
	 *
	 * @param string $batch_id Batch ID.
	 * @return void
	 */
	public static function record_import_success( $batch_id ) {
		$stats = get_option( 'conjurewp_partner_stats', array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}
		$stats['imports_completed'] = isset( $stats['imports_completed'] ) ? (int) $stats['imports_completed'] + 1 : 1;
		$stats['last_import']       = time();
		update_option( 'conjurewp_partner_stats', $stats, false );

		self::maybe_send_telemetry(
			'import.completed',
			array(
				'batch_hash' => substr( hash( 'sha256', (string) $batch_id . home_url() ), 0, 16 ),
				'theme'      => wp_get_theme()->get_template(),
			)
		);
	}

	/**
	 * Record purge events.
	 *
	 * @return void
	 */
	public static function record_purge() {
		$stats = get_option( 'conjurewp_partner_stats', array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}
		$stats['imports_purged'] = isset( $stats['imports_purged'] ) ? (int) $stats['imports_purged'] + 1 : 1;
		update_option( 'conjurewp_partner_stats', $stats, false );
	}

	/**
	 * Send opt-in telemetry via webhook infrastructure when configured.
	 *
	 * @param string $event Event.
	 * @param array  $payload Payload (no PII).
	 * @return void
	 */
	protected static function maybe_send_telemetry( $event, array $payload ) {
		$settings = self::get_settings();
		if ( empty( $settings['telemetry_opt_in'] ) ) {
			return;
		}

		/**
		 * Allow partners to receive anonymised telemetry.
		 *
		 * @param string $event   Event name.
		 * @param array  $payload Anonymised payload.
		 */
		do_action( 'conjure_partner_telemetry', $event, $payload );

		if ( class_exists( 'Conjure_Webhooks' ) ) {
			Conjure_Webhooks::dispatch( 'partner.' . $event, $payload );
		}
	}

	/**
	 * Demo quality score placeholder from local stats.
	 *
	 * @return array
	 */
	public static function demo_quality_summary() {
		$stats     = get_option( 'conjurewp_partner_stats', array() );
		$completed = isset( $stats['imports_completed'] ) ? (int) $stats['imports_completed'] : 0;
		$purged    = isset( $stats['imports_purged'] ) ? (int) $stats['imports_purged'] : 0;
		$retention = $completed > 0 ? (int) round( ( ( $completed - $purged ) / $completed ) * 100 ) : 0;

		return array(
			'imports_completed' => $completed,
			'imports_purged'    => $purged,
			'keep_rate'         => max( 0, min( 100, $retention ) ),
		);
	}
}
