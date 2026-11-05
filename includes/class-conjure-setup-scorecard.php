<?php
/**
 * Setup scorecard and drift detection.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates whether theme setup remains healthy after the wizard.
 */
class Conjure_Setup_Scorecard {

	const OPTION_KEY      = 'conjurewp_setup_scorecard';
	const SNAPSHOT_KEY    = 'conjurewp_setup_snapshot';
	const DRIFT_TRANSIENT = 'conjurewp_setup_drift';

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_action( 'conjure_after_all_import', array( __CLASS__, 'capture_snapshot' ), 20 );
	}

	/**
	 * Build the current scorecard.
	 *
	 * @return array{score:int,max:int,checks:array,drift:array}
	 */
	public static function evaluate() {
		$checks = array();

		$permalink            = get_option( 'permalink_structure', '' );
		$checks['permalinks'] = array(
			'label'  => __( 'Pretty permalinks', 'conjurewp' ),
			'pass'   => '' !== $permalink,
			'fix'    => __( 'Set a permalink structure under Settings → Permalinks.', 'conjurewp' ),
			'weight' => 10,
		);

		$front              = (int) get_option( 'page_on_front', 0 );
		$checks['homepage'] = array(
			'label'  => __( 'Front page assigned', 'conjurewp' ),
			'pass'   => $front > 0 || 'posts' === get_option( 'show_on_front' ),
			'fix'    => __( 'Assign a homepage under Settings → Reading.', 'conjurewp' ),
			'weight' => 15,
		);

		$menus           = wp_get_nav_menus();
		$checks['menus'] = array(
			'label'  => __( 'Navigation menus', 'conjurewp' ),
			'pass'   => is_array( $menus ) && count( $menus ) > 0,
			'fix'    => __( 'Create or assign at least one menu.', 'conjurewp' ),
			'weight' => 10,
		);

		$checks['ssl'] = array(
			'label'  => __( 'HTTPS', 'conjurewp' ),
			'pass'   => is_ssl() || ( defined( 'FORCE_SSL_ADMIN' ) && FORCE_SSL_ADMIN ),
			'fix'    => __( 'Serve the site over HTTPS in production.', 'conjurewp' ),
			'weight' => 10,
		);

		$required_plugins = apply_filters( 'conjure_scorecard_required_plugins', array() );
		$plugins_ok       = true;
		if ( ! empty( $required_plugins ) && function_exists( 'is_plugin_active' ) ) {
			foreach ( $required_plugins as $plugin ) {
				if ( ! is_plugin_active( $plugin ) ) {
					$plugins_ok = false;
					break;
				}
			}
		}
		$checks['required_plugins'] = array(
			'label'  => __( 'Required plugins active', 'conjurewp' ),
			'pass'   => $plugins_ok,
			'fix'    => __( 'Re-activate required theme plugins.', 'conjurewp' ),
			'weight' => 20,
		);

		$manual_followups = 0;
		if ( class_exists( 'Conjure_Connector_Native_Sync' ) ) {
			foreach ( Conjure_Connector_Native_Sync::get_reports() as $report ) {
				$manual_followups += isset( $report['summary']['manual_count'] ) ? (int) $report['summary']['manual_count'] : 0;
			}
		}
		$checks['connector_manual'] = array(
			'label'  => __( 'Connector follow-ups cleared', 'conjurewp' ),
			'pass'   => 0 === $manual_followups,
			'fix'    => sprintf(
				/* translators: %d: count */
				__( '%d connector item(s) still need manual action.', 'conjurewp' ),
				$manual_followups
			),
			'weight' => 15,
		);

		$batches  = class_exists( 'Conjure_Import_Batch' ) ? Conjure_Import_Batch::get_batches() : array();
		$has_demo = false;
		foreach ( $batches as $batch ) {
			if ( isset( $batch['status'] ) && 'completed' === $batch['status'] ) {
				$has_demo = true;
				break;
			}
		}
		$checks['demo_imported'] = array(
			'label'  => __( 'Demo content imported (or skipped)', 'conjurewp' ),
			'pass'   => $has_demo || (bool) get_option( 'conjure_' . self::theme_slug() . '_completed', false ),
			'fix'    => __( 'Run the content step or mark setup complete.', 'conjurewp' ),
			'weight' => 10,
		);

		$staging               = class_exists( 'Conjure_Staging' ) ? Conjure_Staging::detect() : array( 'is_staging' => false );
		$checks['environment'] = array(
			'label'  => __( 'Environment awareness', 'conjurewp' ),
			'pass'   => true,
			'info'   => ! empty( $staging['is_staging'] )
				? __( 'Staging environment detected — prefer importing here before production.', 'conjurewp' )
				: __( 'Production-like environment.', 'conjurewp' ),
			'weight' => 5,
		);

		/**
		 * Filter scorecard checks.
		 *
		 * @param array $checks Checks keyed by id.
		 */
		$checks = apply_filters( 'conjure_setup_scorecard_checks', $checks );

		$score = 0;
		$max   = 0;
		foreach ( $checks as $check ) {
			$weight = isset( $check['weight'] ) ? (int) $check['weight'] : 10;
			$max   += $weight;
			if ( ! empty( $check['pass'] ) ) {
				$score += $weight;
			}
		}

		$drift = self::detect_drift();

		$result = array(
			'score'      => $score,
			'max'        => $max,
			'percentage' => $max > 0 ? (int) round( ( $score / $max ) * 100 ) : 0,
			'checks'     => $checks,
			'drift'      => $drift,
			'evaluated'  => time(),
		);

		update_option( self::OPTION_KEY, $result, false );
		return $result;
	}

	/**
	 * Capture a snapshot after import for drift comparison.
	 *
	 * @return void
	 */
	public static function capture_snapshot() {
		$snapshot = array(
			'permalink_structure' => get_option( 'permalink_structure', '' ),
			'page_on_front'       => (int) get_option( 'page_on_front', 0 ),
			'show_on_front'       => get_option( 'show_on_front', 'posts' ),
			'active_plugins'      => (array) get_option( 'active_plugins', array() ),
			'captured'            => time(),
		);
		update_option( self::SNAPSHOT_KEY, $snapshot, false );
		self::evaluate();
	}

	/**
	 * Detect drift from the post-setup snapshot.
	 *
	 * @return array
	 */
	public static function detect_drift() {
		$snapshot = get_option( self::SNAPSHOT_KEY, array() );
		if ( empty( $snapshot ) || ! is_array( $snapshot ) ) {
			return array();
		}

		$drift = array();
		if ( ( $snapshot['permalink_structure'] ?? '' ) !== get_option( 'permalink_structure', '' ) ) {
			$drift[] = __( 'Permalink structure changed since setup.', 'conjurewp' );
		}
		if ( (int) ( $snapshot['page_on_front'] ?? 0 ) !== (int) get_option( 'page_on_front', 0 ) ) {
			$drift[] = __( 'Front page assignment changed since setup.', 'conjurewp' );
		}

		$was = array_values( (array) ( $snapshot['active_plugins'] ?? array() ) );
		$now = array_values( (array) get_option( 'active_plugins', array() ) );
		sort( $was );
		sort( $now );
		$deactivated = array_diff( $was, $now );
		if ( ! empty( $deactivated ) ) {
			$drift[] = sprintf(
				/* translators: %d: plugin count */
				__( '%d plugin(s) that were active at setup are now inactive.', 'conjurewp' ),
				count( $deactivated )
			);
		}

		set_transient( self::DRIFT_TRANSIENT, $drift, HOUR_IN_SECONDS );
		return $drift;
	}

	/**
	 * Refresh scorecard periodically in admin.
	 *
	 * @return void
	 */
	public static function maybe_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cached = get_option( self::OPTION_KEY, array() );
		$age    = isset( $cached['evaluated'] ) ? time() - (int) $cached['evaluated'] : PHP_INT_MAX;
		if ( $age > 15 * MINUTE_IN_SECONDS ) {
			self::evaluate();
		}
	}

	/**
	 * Dashboard widget.
	 *
	 * @return void
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'conjurewp_setup_health',
			__( 'Theme setup health', 'conjurewp' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render dashboard widget.
	 *
	 * @return void
	 */
	public static function render_dashboard_widget() {
		$card = self::evaluate();
		$url  = admin_url( 'tools.php?page=ConjureWP-steps' );
		?>
		<p>
			<strong><?php echo esc_html( (string) $card['percentage'] ); ?>%</strong>
			<?php esc_html_e( 'setup health score', 'conjurewp' ); ?>
		</p>
		<?php if ( ! empty( $card['drift'] ) ) : ?>
			<p><strong><?php esc_html_e( 'Drift detected:', 'conjurewp' ); ?></strong></p>
			<ul>
				<?php foreach ( $card['drift'] as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open Connector Control Centre', 'conjurewp' ); ?></a></p>
		<?php
	}

	/**
	 * Active theme slug helper.
	 *
	 * @return string
	 */
	protected static function theme_slug() {
		$theme = wp_get_theme();
		return $theme->get_template();
	}
}
