<?php
/**
 * Agency blueprints and white-label branding.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned setup blueprints for agencies and white-label chrome.
 */
class Conjure_Agency {

	const BLUEPRINTS_OPTION  = 'conjurewp_agency_blueprints';
	const WHITE_LABEL_OPTION = 'conjurewp_white_label';

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'conjurewp_strings', array( __CLASS__, 'filter_strings' ), 20 );
		add_action( 'wp_ajax_conjure_save_blueprint', array( __CLASS__, 'ajax_save_blueprint' ) );
		add_action( 'wp_ajax_conjure_apply_blueprint', array( __CLASS__, 'ajax_apply_blueprint' ) );
	}

	/**
	 * List blueprints.
	 *
	 * @return array
	 */
	public static function get_blueprints() {
		$blueprints = get_option( self::BLUEPRINTS_OPTION, array() );
		return is_array( $blueprints ) ? $blueprints : array();
	}

	/**
	 * Save a blueprint from current connector + step state.
	 *
	 * @param string $name Blueprint name.
	 * @return array|WP_Error
	 */
	public static function save_blueprint( $name ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'conjurewp' ) );
		}

		$conjure = function_exists( 'conjurewp_get_conjure' ) ? conjurewp_get_conjure() : null;
		if ( ! $conjure ) {
			return new WP_Error( 'no_conjure', __( 'ConjureWP is not bootstrapped.', 'conjurewp' ) );
		}

		$id        = sanitize_title( $name ) . '-' . substr( md5( (string) microtime( true ) ), 0, 6 );
		$blueprint = array(
			'id'                 => $id,
			'name'               => sanitize_text_field( $name ),
			'version'            => 1,
			'created'            => time(),
			'connector_settings' => get_option( 'conjure_' . $conjure->slug . '_connector_settings', array() ),
			'step_order'         => get_option( 'conjure_' . $conjure->slug . '_step_order', array() ),
			'scorecard'          => class_exists( 'Conjure_Setup_Scorecard' ) ? Conjure_Setup_Scorecard::evaluate() : array(),
		);

		$all        = self::get_blueprints();
		$all[ $id ] = $blueprint;
		update_option( self::BLUEPRINTS_OPTION, $all, false );

		/**
		 * Fires when an agency blueprint is saved.
		 *
		 * @param array $blueprint Blueprint.
		 */
		do_action( 'conjure_agency_blueprint_saved', $blueprint );

		return $blueprint;
	}

	/**
	 * Apply a blueprint to the current site.
	 *
	 * @param string $id Blueprint ID.
	 * @return true|WP_Error
	 */
	public static function apply_blueprint( $id ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'conjurewp' ) );
		}

		$all = self::get_blueprints();
		if ( empty( $all[ $id ] ) ) {
			return new WP_Error( 'missing', __( 'Blueprint not found.', 'conjurewp' ) );
		}

		$conjure = function_exists( 'conjurewp_get_conjure' ) ? conjurewp_get_conjure() : null;
		if ( ! $conjure ) {
			return new WP_Error( 'no_conjure', __( 'ConjureWP is not bootstrapped.', 'conjurewp' ) );
		}

		$blueprint = $all[ $id ];
		update_option( 'conjure_' . $conjure->slug . '_connector_settings', $blueprint['connector_settings'], false );
		update_option( 'conjure_' . $conjure->slug . '_step_order', $blueprint['step_order'], false );

		/**
		 * Fires when a blueprint is applied.
		 *
		 * @param array $blueprint Blueprint.
		 */
		do_action( 'conjure_agency_blueprint_applied', $blueprint );

		return true;
	}

	/**
	 * White-label settings.
	 *
	 * @return array
	 */
	public static function get_white_label() {
		$settings = get_option( self::WHITE_LABEL_OPTION, array() );
		return wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'enabled'     => false,
				'brand_name'  => '',
				'menu_label'  => '',
				'support_url' => '',
			)
		);
	}

	/**
	 * Update white-label settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	public static function update_white_label( array $settings ) {
		$current = self::get_white_label();
		update_option(
			self::WHITE_LABEL_OPTION,
			array(
				'enabled'     => ! empty( $settings['enabled'] ),
				'brand_name'  => isset( $settings['brand_name'] ) ? sanitize_text_field( $settings['brand_name'] ) : $current['brand_name'],
				'menu_label'  => isset( $settings['menu_label'] ) ? sanitize_text_field( $settings['menu_label'] ) : $current['menu_label'],
				'support_url' => isset( $settings['support_url'] ) ? esc_url_raw( $settings['support_url'] ) : $current['support_url'],
			),
			false
		);
	}

	/**
	 * Filter wizard strings for white-label.
	 *
	 * @param array $strings Strings.
	 * @return array
	 */
	public static function filter_strings( $strings ) {
		$wl = self::get_white_label();
		if ( empty( $wl['enabled'] ) ) {
			return $strings;
		}
		if ( ! empty( $wl['menu_label'] ) ) {
			$strings['admin-menu'] = $wl['menu_label'];
		}
		if ( ! empty( $wl['brand_name'] ) && ! empty( $strings['welcome-header%s'] ) ) {
			$strings['welcome-header%s'] = sprintf(
				/* translators: %s: brand name */
				__( 'Welcome to %s setup', 'conjurewp' ),
				$wl['brand_name']
			);
		}
		return $strings;
	}

	/**
	 * AJAX handler for saving a blueprint.
	 *
	 * @return void
	 */
	public static function ajax_save_blueprint() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'conjurewp' ) ), 403 );
		}
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( ! $name ) {
			wp_send_json_error( array( 'message' => __( 'Name required.', 'conjurewp' ) ), 400 );
		}
		$result = self::save_blueprint( $name );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'blueprint' => $result ) );
	}

	/**
	 * AJAX handler for applying a blueprint.
	 *
	 * @return void
	 */
	public static function ajax_apply_blueprint() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'conjurewp' ) ), 403 );
		}
		$id     = isset( $_POST['blueprint_id'] ) ? sanitize_text_field( wp_unslash( $_POST['blueprint_id'] ) ) : '';
		$result = self::apply_blueprint( $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Blueprint applied.', 'conjurewp' ) ) );
	}
}
