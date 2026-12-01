<?php
/**
 * Admin screen for step connectors.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conjure step connectors admin class.
 */
class Conjure_Step_Connectors_Admin {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'ConjureWP-steps';

	/**
	 * Main Conjure instance.
	 *
	 * @var Conjure
	 */
	protected $conjure;

	/**
	 * Connector manager instance.
	 *
	 * @var Conjure_Step_Connector_Manager
	 */
	protected $connector_manager;

	/**
	 * Constructor.
	 *
	 * @param Conjure                        $conjure           Main Conjure instance.
	 * @param Conjure_Step_Connector_Manager $connector_manager Connector manager.
	 */
	public function __construct( $conjure, $connector_manager ) {
		$this->conjure           = $conjure;
		$this->connector_manager = $connector_manager;

		add_action( 'admin_menu', array( $this, 'add_page' ), 98 );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_conjure_save_connector_setting', array( $this, 'ajax_save_connector_setting' ) );
		add_action( 'wp_ajax_conjure_save_step_order', array( $this, 'ajax_save_step_order' ) );
		add_action( 'wp_ajax_conjure_get_wizard_order', array( $this, 'ajax_get_wizard_order' ) );
	}

	/**
	 * Add the admin page.
	 *
	 * @return void
	 */
	public function add_page() {
		add_submenu_page(
			'tools.php',
			__( 'ConjureWP Steps', 'conjurewp' ),
			__( 'ConjureWP Steps', 'conjurewp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue assets for the steps admin page.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		$css_file = trailingslashit( $this->conjure->base_path ) . $this->conjure->directory . '/assets/css/conjure-admin.min.css';
		$js_file  = trailingslashit( $this->conjure->base_path ) . $this->conjure->directory . '/assets/js/conjure-admin.min.js';

		if ( file_exists( $css_file ) ) {
			wp_enqueue_style(
				'conjure-admin',
				trailingslashit( trailingslashit( $this->conjure->base_url ) . $this->conjure->directory ) . 'assets/css/conjure-admin.min.css',
				array(),
				(string) filemtime( $css_file )
			);
		}

		wp_enqueue_script( 'jquery-ui-sortable' );

		if ( file_exists( $js_file ) ) {
			wp_enqueue_script(
				'conjure-admin',
				trailingslashit( trailingslashit( $this->conjure->base_url ) . $this->conjure->directory ) . 'assets/js/conjure-admin.min.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				(string) filemtime( $js_file ),
				true
			);

			wp_localize_script(
				'conjure-admin',
				'conjureAdminConnectors',
				array(
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'conjurewp_save_connectors' ),
					'action'  => 'conjure_save_connector_setting',
					'strings' => array(
						'saveFailed'      => __( 'Could not save connector setting. Please try again.', 'conjurewp' ),
						'orderSaving'     => __( 'Saving order...', 'conjurewp' ),
						'orderSaveFailed' => __( 'Could not save wizard order. Please try again.', 'conjurewp' ),
						'orderSaved'      => __( 'Wizard order saved.', 'conjurewp' ),
					),
				)
			);
		}
	}

	/**
	 * Save a single connector setting via AJAX.
	 *
	 * @return void
	 */
	public function ajax_save_connector_setting() {
		check_ajax_referer( 'conjurewp_save_connectors', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to change connector settings.', 'conjurewp' ),
				),
				403
			);
		}

		$connector_id = isset( $_POST['connector_id'] ) ? sanitize_key( wp_unslash( $_POST['connector_id'] ) ) : '';
		$field        = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$feature_id   = isset( $_POST['feature_id'] ) ? sanitize_key( wp_unslash( $_POST['feature_id'] ) ) : '';
		$value        = ! empty( $_POST['value'] );

		if ( empty( $connector_id ) || ! in_array( $field, array( 'enabled', 'feature' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid connector setting request.', 'conjurewp' ),
				),
				400
			);
		}

		if ( 'feature' === $field && empty( $feature_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid connector setting request.', 'conjurewp' ),
				),
				400
			);
		}

		$connectors = $this->connector_manager->get_connectors();

		if ( ! isset( $connectors[ $connector_id ] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Unknown connector.', 'conjurewp' ),
				),
				404
			);
		}

		$all_settings = $this->connector_manager->get_all_settings();

		if ( 'enabled' === $field ) {
			$all_settings[ $connector_id ]['enabled'] = $value;
		} else {
			if ( ! isset( $all_settings[ $connector_id ]['features'] ) || ! is_array( $all_settings[ $connector_id ]['features'] ) ) {
				$all_settings[ $connector_id ]['features'] = array();
			}

			$all_settings[ $connector_id ]['features'][ $feature_id ] = $value;
		}

		$saved_settings = $this->connector_manager->save_settings( $all_settings );

		wp_send_json_success(
			array(
				'message'           => __( 'Saved.', 'conjurewp' ),
				'settings'          => isset( $saved_settings[ $connector_id ] ) ? $saved_settings[ $connector_id ] : array(),
				'wizard_order_html' => $this->get_wizard_order_list_html(),
				'wizard_step_count' => $this->get_wizard_order_step_count(),
			)
		);
	}

	/**
	 * Save wizard step order via AJAX.
	 *
	 * @return void
	 */
	public function ajax_save_step_order() {
		check_ajax_referer( 'conjurewp_save_connectors', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to change wizard order.', 'conjurewp' ),
				),
				403
			);
		}

		$submitted_step_order = isset( $_POST['step_order'] ) && is_array( $_POST['step_order'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['step_order'] ) )
			: array();

		if ( empty( $submitted_step_order ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'No wizard steps were submitted.', 'conjurewp' ),
				),
				400
			);
		}

		$saved_order = $this->connector_manager->save_step_order( $submitted_step_order );

		wp_send_json_success(
			array(
				'message'    => __( 'Wizard order saved.', 'conjurewp' ),
				'step_order' => $saved_order,
			)
		);
	}

	/**
	 * Return refreshed wizard order markup via AJAX.
	 *
	 * @return void
	 */
	public function ajax_get_wizard_order() {
		check_ajax_referer( 'conjurewp_save_connectors', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to view wizard order.', 'conjurewp' ),
				),
				403
			);
		}

		wp_send_json_success(
			array(
				'html'              => $this->get_wizard_order_list_html(),
				'wizard_step_count' => $this->get_wizard_order_step_count(),
			)
		);
	}

	/**
	 * Handle admin actions.
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! $this->is_steps_admin_request() ) {
			return;
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

		if ( 'export' === $action ) {
			check_admin_referer( 'conjurewp_export_steps' );
			$this->export_json();
		}

		if ( ! empty( $_POST['conjurewp_preview_connectors'] ) ) {
			check_admin_referer( 'conjurewp_save_connectors' );
			$this->preview_connector_settings();
		}

		if ( ! empty( $_POST['conjurewp_save_connectors'] ) ) {
			check_admin_referer( 'conjurewp_save_connectors' );
			$this->save_connector_settings();
		}

		if ( ! empty( $_POST['conjurewp_import_steps'] ) ) {
			check_admin_referer( 'conjurewp_import_steps' );
			$this->import_json();
		}

		if ( ! empty( $_POST['conjurewp_purge_batch'] ) ) {
			check_admin_referer( 'conjurewp_purge_batch' );
			$batch_id = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '';
			if ( $batch_id && class_exists( 'Conjure_Import_Batch' ) ) {
				$result = Conjure_Import_Batch::purge( $batch_id );
				set_transient(
					'conjurewp_steps_admin_notice',
					array(
						'type'    => 'success',
						'message' => sprintf(
							/* translators: 1: posts, 2: terms */
							__( 'Removed %1$d posts and %2$d terms from the demo batch.', 'conjurewp' ),
							$result['posts'],
							$result['terms']
						),
					),
					30
				);
			}
		}

		if ( ! empty( $_POST['conjurewp_save_agency'] ) ) {
			check_admin_referer( 'conjurewp_save_agency' );
			if ( class_exists( 'Conjure_Agency' ) ) {
				Conjure_Agency::update_white_label(
					array(
						'enabled'    => ! empty( $_POST['white_label_enabled'] ),
						'brand_name' => isset( $_POST['white_label_brand'] ) ? sanitize_text_field( wp_unslash( $_POST['white_label_brand'] ) ) : '',
						'menu_label' => isset( $_POST['white_label_menu'] ) ? sanitize_text_field( wp_unslash( $_POST['white_label_menu'] ) ) : '',
					)
				);
			}
			if ( class_exists( 'Conjure_Webhooks' ) ) {
				Conjure_Webhooks::update_settings(
					array(
						'enabled' => ! empty( $_POST['webhook_enabled'] ),
						'url'     => isset( $_POST['webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['webhook_url'] ) ) : '',
						'secret'  => isset( $_POST['webhook_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['webhook_secret'] ) ) : '',
					)
				);
			}
			if ( class_exists( 'Conjure_Partner' ) ) {
				Conjure_Partner::update_settings(
					array(
						'telemetry_opt_in' => ! empty( $_POST['telemetry_opt_in'] ),
					)
				);
			}
			set_transient(
				'conjurewp_steps_admin_notice',
				array(
					'type'    => 'success',
					'message' => __( 'Agency settings saved.', 'conjurewp' ),
				),
				30
			);
		}

		if ( ! empty( $_POST['conjurewp_save_blueprint'] ) ) {
			check_admin_referer( 'conjurewp_save_blueprint' );
			$name = isset( $_POST['blueprint_name'] ) ? sanitize_text_field( wp_unslash( $_POST['blueprint_name'] ) ) : '';
			if ( $name && class_exists( 'Conjure_Agency' ) ) {
				$result = Conjure_Agency::save_blueprint( $name );
				set_transient(
					'conjurewp_steps_admin_notice',
					array(
						'type'    => is_wp_error( $result ) ? 'error' : 'success',
						'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Blueprint saved.', 'conjurewp' ),
					),
					30
				);
			}
		}

		if ( ! empty( $_POST['conjurewp_apply_blueprint'] ) ) {
			check_admin_referer( 'conjurewp_apply_blueprint' );
			$id = isset( $_POST['blueprint_id'] ) ? sanitize_text_field( wp_unslash( $_POST['blueprint_id'] ) ) : '';
			if ( $id && class_exists( 'Conjure_Agency' ) ) {
				$result = Conjure_Agency::apply_blueprint( $id );
				set_transient(
					'conjurewp_steps_admin_notice',
					array(
						'type'    => is_wp_error( $result ) ? 'error' : 'success',
						'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Blueprint applied.', 'conjurewp' ),
					),
					30
				);
			}
		}
	}

	/**
	 * Render admin notices.
	 *
	 * @return void
	 */
	public function render_notices() {
		$notice = get_transient( 'conjurewp_steps_admin_notice' );

		if ( empty( $notice ) || ! is_array( $notice ) ) {
			return;
		}

		delete_transient( 'conjurewp_steps_admin_notice' );
		$type = ! empty( $notice['type'] ) ? sanitize_html_class( $notice['type'] ) : 'success';
		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'conjurewp' ), '', array( 'response' => 403 ) );
		}

		$wizard_order_steps     = $this->get_wizard_order_steps();
		$connectors             = $this->connector_manager->get_admin_connector_data();
		$reconciliation         = $this->connector_manager->get_connector_reconciliation();
		$connectors_require_pro = ! empty( $reconciliation['connectors_require_pro'] );
		$has_pro_plugin_access  = ! empty( $reconciliation['has_pro_plugin_access'] );
		$pro_plugin_price_label = ! empty( $reconciliation['pro_plugin_price_label'] ) ? $reconciliation['pro_plugin_price_label'] : '';
		$pro_upgrade_url        = class_exists( 'Conjure_Premium_Features' ) ? Conjure_Premium_Features::get_upgrade_url() : '';
		$steps                  = $wizard_order_steps;
		$connector_count        = count( $connectors );
		$active_connector_count = 0;
		$total_feature_count    = 0;
		$active_feature_count   = 0;
		$current_step_count     = count( $steps );
		$conjure_version        = defined( 'CONJURE_VERSION' ) ? CONJURE_VERSION : '1.0.0';

		foreach ( $connectors as $connector ) {
			if ( ! empty( $connector['settings']['enabled'] ) ) {
				++$active_connector_count;
			}

			if ( empty( $connector['features'] ) ) {
				continue;
			}

			foreach ( $connector['features'] as $feature ) {
				++$total_feature_count;

				if ( ! empty( $feature['saved_enabled'] ) ) {
					++$active_feature_count;
				}
			}
		}

		$initial_active_tab = $this->get_initial_active_tab();
		$form_action        = admin_url( 'tools.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap conjure-admin-page">
			<div class="conjure-admin-shell">
				<aside class="conjure-admin-sidebar-nav">
					<div class="conjure-admin-brand">
						<div class="conjure-admin-brand-icon">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
						</div>
						<div>
							<div class="conjure-admin-brand-name"><?php esc_html_e( 'conjurewp', 'conjurewp' ); ?></div>
							<span class="conjure-admin-brand-version"><?php echo esc_html( 'v' . $conjure_version ); ?></span>
						</div>
					</div>

					<nav class="conjure-admin-nav" aria-label="<?php esc_attr_e( 'Page sections', 'conjurewp' ); ?>" role="tablist" aria-orientation="vertical">
						<button type="button" id="conjure-tab-overview" class="conjure-admin-nav-link <?php echo $this->is_admin_tab_active( 'conjure-overview', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-nav-link" data-panel="conjure-overview" role="tab" aria-selected="<?php echo $this->is_admin_tab_active( 'conjure-overview', $initial_active_tab ) ? 'true' : 'false'; ?>" aria-controls="conjure-overview">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
							<span><?php esc_html_e( 'Dashboard', 'conjurewp' ); ?></span>
						</button>

						<button type="button" id="conjure-tab-connectors" class="conjure-admin-nav-link <?php echo $this->is_admin_tab_active( 'conjure-connectors', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-nav-link" data-panel="conjure-connectors" role="tab" aria-selected="<?php echo $this->is_admin_tab_active( 'conjure-connectors', $initial_active_tab ) ? 'true' : 'false'; ?>" aria-controls="conjure-connectors">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
							<span><?php esc_html_e( 'Connectors', 'conjurewp' ); ?></span>
						</button>

						<button type="button" id="conjure-tab-steps" class="conjure-admin-nav-link <?php echo $this->is_admin_tab_active( 'conjure-steps', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-nav-link" data-panel="conjure-steps" role="tab" aria-selected="<?php echo $this->is_admin_tab_active( 'conjure-steps', $initial_active_tab ) ? 'true' : 'false'; ?>" aria-controls="conjure-steps">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"></path></svg>
							<span><?php esc_html_e( 'Wizard Order', 'conjurewp' ); ?></span>
						</button>

						<div class="conjure-admin-nav-divider"></div>

						<button type="button" id="conjure-tab-import" class="conjure-admin-nav-link <?php echo $this->is_admin_tab_active( 'conjure-import', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-nav-link" data-panel="conjure-import" role="tab" aria-selected="<?php echo $this->is_admin_tab_active( 'conjure-import', $initial_active_tab ) ? 'true' : 'false'; ?>" aria-controls="conjure-import">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
							<span><?php esc_html_e( 'Import / Export', 'conjurewp' ); ?></span>
						</button>

						<button type="button" id="conjure-tab-save" class="conjure-admin-nav-link <?php echo $this->is_admin_tab_active( 'conjure-save', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-nav-link" data-panel="conjure-save" role="tab" aria-selected="<?php echo $this->is_admin_tab_active( 'conjure-save', $initial_active_tab ) ? 'true' : 'false'; ?>" aria-controls="conjure-save">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
							<span><?php esc_html_e( 'Settings', 'conjurewp' ); ?></span>
						</button>
					</nav>

					<div class="conjure-admin-sidebar-footer">
						<a href="<?php echo esc_url( $this->conjure->get_wizard_url() ); ?>" class="conjure-admin-button conjure-admin-button--primary conjure-admin-button--full">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg>
							<?php esc_html_e( 'Open Wizard', 'conjurewp' ); ?>
						</a>
					</div>
				</aside>

				<div class="conjure-admin-content">
					<section class="conjure-admin-tab-panel <?php echo $this->is_admin_tab_active( 'conjure-overview', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-panel" id="conjure-overview" role="tabpanel" aria-labelledby="conjure-tab-overview"<?php echo $this->is_admin_tab_active( 'conjure-overview', $initial_active_tab ) ? '' : ' hidden'; ?>>
						<header class="conjure-admin-page-header">
							<p class="conjure-admin-kicker"><?php esc_html_e( 'Connector Control Centre', 'conjurewp' ); ?></p>
							<h1 class="conjure-admin-title"><?php esc_html_e( 'ConjureWP Steps', 'conjurewp' ); ?></h1>
							<p class="conjure-admin-subtitle"><?php esc_html_e( 'Manage connector steps, choose exactly which features appear in the wizard, and drag steps into the order you want users to follow.', 'conjurewp' ); ?></p>
						</header>

						<div class="conjure-admin-stats">
							<div class="conjure-admin-stat-card">
								<span class="conjure-admin-stat-label"><?php esc_html_e( 'Detected Connectors', 'conjurewp' ); ?></span>
								<strong class="conjure-admin-stat-value"><?php echo esc_html( (string) $connector_count ); ?></strong>
								<p class="conjure-admin-stat-copy"><?php esc_html_e( 'Connectors currently available in the admin.', 'conjurewp' ); ?></p>
							</div>
							<div class="conjure-admin-stat-card">
								<span class="conjure-admin-stat-label"><?php esc_html_e( 'Active Features', 'conjurewp' ); ?></span>
								<strong class="conjure-admin-stat-value"><?php echo esc_html( $active_feature_count . ' / ' . $total_feature_count ); ?></strong>
								<p class="conjure-admin-stat-copy"><?php esc_html_e( 'Connector feature toggles currently enabled.', 'conjurewp' ); ?></p>
							</div>
							<div class="conjure-admin-stat-card">
								<span class="conjure-admin-stat-label"><?php esc_html_e( 'Current Wizard Steps', 'conjurewp' ); ?></span>
								<strong class="conjure-admin-stat-value js-conjure-wizard-step-count"><?php echo esc_html( (string) $current_step_count ); ?></strong>
								<p class="conjure-admin-stat-copy">
									<?php
									printf(
										esc_html(
											/* translators: %s: number of active connectors */
											_n( '%s connector is currently enabled.', '%s connectors are currently enabled.', (int) $active_connector_count, 'conjurewp' )
										),
										esc_html( number_format_i18n( $active_connector_count ) )
									);
									?>
								</p>
							</div>
						</div>

						<?php
						$sync_reports   = class_exists( 'Conjure_Connector_Native_Sync' ) ? Conjure_Connector_Native_Sync::get_reports() : array();
						$import_reports = function_exists( 'conjurewp_get_import_reports' ) ? conjurewp_get_import_reports( 5 ) : array();
						$manual_total   = 0;
						foreach ( $sync_reports as $sync_report ) {
							if ( ! empty( $sync_report['summary']['manual_count'] ) ) {
								$manual_total += (int) $sync_report['summary']['manual_count'];
							}
						}
						?>

						<div class="conjure-admin-panel" style="margin-top: 1.5rem;">
							<div class="conjure-admin-panel-header">
								<div>
									<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Setup health', 'conjurewp' ); ?></h2>
									<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Recent connector sync verification and import activity for this site.', 'conjurewp' ); ?></p>
								</div>
							</div>

							<?php if ( empty( $sync_reports ) && empty( $import_reports ) ) : ?>
								<div class="conjure-admin-empty-state">
									<p><?php esc_html_e( 'No sync or import reports yet. Run the wizard or a connector step to generate them.', 'conjurewp' ); ?></p>
								</div>
							<?php else : ?>
								<?php if ( ! empty( $sync_reports ) ) : ?>
									<p class="conjure-admin-panel-copy">
										<?php
										printf(
											/* translators: 1: connectors with reports, 2: manual follow-ups */
											esc_html__( '%1$d connector(s) have sync reports. %2$d item(s) still need manual action (OAuth, SMTP, paid plans, etc.).', 'conjurewp' ),
											(int) count( $sync_reports ),
											(int) $manual_total
										);
										?>
									</p>
									<ul class="conjure-admin-setting-list">
										<?php foreach ( $sync_reports as $connector_id => $sync_report ) : ?>
											<li class="conjure-admin-setting-row">
												<div class="conjure-admin-setting-copy">
													<h4 class="conjure-admin-feature-title"><?php echo esc_html( $connector_id ); ?></h4>
													<p class="conjure-admin-card-copy">
														<?php
														printf(
															/* translators: 1: synced count, 2: manual count */
															esc_html__( '%1$d syncable fields mapped · %2$d manual follow-up(s)', 'conjurewp' ),
															isset( $sync_report['summary']['synced_count'] ) ? (int) $sync_report['summary']['synced_count'] : 0,
															isset( $sync_report['summary']['manual_count'] ) ? (int) $sync_report['summary']['manual_count'] : 0
														);
														?>
													</p>
													<?php if ( ! empty( $sync_report['manual'] ) ) : ?>
														<ul style="margin: 0.5em 0 0; padding-left: 1.25em;">
															<?php foreach ( $sync_report['manual'] as $manual_item ) : ?>
																<li><?php echo esc_html( isset( $manual_item['label'] ) ? $manual_item['label'] : $manual_item['key'] ); ?></li>
															<?php endforeach; ?>
														</ul>
													<?php endif; ?>
												</div>
												<span class="conjure-admin-badge <?php echo ! empty( $sync_report['manual'] ) ? 'conjure-admin-badge--warning' : 'conjure-admin-badge--success'; ?>">
													<?php echo ! empty( $sync_report['manual'] ) ? esc_html__( 'Action needed', 'conjurewp' ) : esc_html__( 'Synced', 'conjurewp' ); ?>
												</span>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>

								<?php if ( ! empty( $import_reports ) ) : ?>
									<h3 class="conjure-admin-panel-title" style="margin-top: 1.5rem; font-size: 1rem;"><?php esc_html_e( 'Recent imports', 'conjurewp' ); ?></h3>
									<ul class="conjure-admin-setting-list">
										<?php foreach ( $import_reports as $import_report ) : ?>
											<li class="conjure-admin-setting-row">
												<div class="conjure-admin-setting-copy">
													<p class="conjure-admin-card-copy" style="margin: 0;">
														<?php echo esc_html( isset( $import_report['message'] ) ? $import_report['message'] : '' ); ?>
													</p>
													<p class="conjure-admin-card-meta" style="margin: 0.25em 0 0;">
														<?php
														if ( ! empty( $import_report['created'] ) ) {
															echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $import_report['created'] ) );
														}
														?>
													</p>
												</div>
												<span class="conjure-admin-badge <?php echo ! empty( $import_report['has_failures'] ) ? 'conjure-admin-badge--danger' : 'conjure-admin-badge--success'; ?>">
													<?php echo ! empty( $import_report['has_failures'] ) ? esc_html__( 'Partial', 'conjurewp' ) : esc_html__( 'OK', 'conjurewp' ); ?>
												</span>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							<?php endif; ?>
						</div>

						<?php if ( ! empty( $reconciliation['marketing_only'] ) ) : ?>
							<div class="conjure-admin-notice conjure-admin-notice--warning" style="margin-top: 1.5rem;">
								<p>
									<?php esc_html_e( 'Some connectors mentioned in older marketing materials (PDF, Code Snippets, Custom Posts, MemberPress, ShortPixel) are not shipped in this build. Only connectors listed under the Connectors tab are available.', 'conjurewp' ); ?>
								</p>
							</div>
						<?php endif; ?>

						<?php
						$scorecard   = class_exists( 'Conjure_Setup_Scorecard' ) ? Conjure_Setup_Scorecard::evaluate() : null;
						$batches     = class_exists( 'Conjure_Import_Batch' ) ? Conjure_Import_Batch::get_batches() : array();
						$blueprints  = class_exists( 'Conjure_Agency' ) ? Conjure_Agency::get_blueprints() : array();
						$webhooks    = class_exists( 'Conjure_Webhooks' ) ? Conjure_Webhooks::get_settings() : array();
						$partner     = class_exists( 'Conjure_Partner' ) ? Conjure_Partner::get_settings() : array();
						$white_label = class_exists( 'Conjure_Agency' ) ? Conjure_Agency::get_white_label() : array();
						$diagnosis   = class_exists( 'Conjure_Import_Diagnostics' ) ? Conjure_Import_Diagnostics::diagnose_latest_report() : null;
						$quality     = class_exists( 'Conjure_Partner' ) ? Conjure_Partner::demo_quality_summary() : array();
						?>

						<?php if ( $scorecard ) : ?>
							<div class="conjure-admin-panel" style="margin-top: 1.5rem;">
								<div class="conjure-admin-panel-header">
									<div>
										<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Scorecard', 'conjurewp' ); ?></h2>
										<p class="conjure-admin-panel-copy">
											<?php
											printf(
												/* translators: %d: percentage */
												esc_html__( 'Setup health score: %d%%', 'conjurewp' ),
												(int) $scorecard['percentage']
											);
											?>
										</p>
									</div>
								</div>
								<ul class="conjure-admin-setting-list">
									<?php foreach ( $scorecard['checks'] as $check_id => $check ) : ?>
										<li class="conjure-admin-setting-row">
											<div class="conjure-admin-setting-copy">
												<h4 class="conjure-admin-feature-title"><?php echo esc_html( $check['label'] ); ?></h4>
												<?php if ( empty( $check['pass'] ) && ! empty( $check['fix'] ) ) : ?>
													<p class="conjure-admin-card-copy"><?php echo esc_html( $check['fix'] ); ?></p>
												<?php elseif ( ! empty( $check['info'] ) ) : ?>
													<p class="conjure-admin-card-copy"><?php echo esc_html( $check['info'] ); ?></p>
												<?php endif; ?>
											</div>
											<span class="conjure-admin-badge <?php echo ! empty( $check['pass'] ) ? 'conjure-admin-badge--success' : 'conjure-admin-badge--warning'; ?>">
												<?php echo ! empty( $check['pass'] ) ? esc_html__( 'Pass', 'conjurewp' ) : esc_html__( 'Needs attention', 'conjurewp' ); ?>
											</span>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( ! empty( $scorecard['drift'] ) ) : ?>
									<p class="conjure-admin-panel-copy" style="margin-top: 1rem;"><strong><?php esc_html_e( 'Drift since setup snapshot:', 'conjurewp' ); ?></strong></p>
									<ul style="padding-left: 1.25em;">
										<?php foreach ( $scorecard['drift'] as $drift_item ) : ?>
											<li><?php echo esc_html( $drift_item ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( $diagnosis ) : ?>
							<div class="conjure-admin-panel" style="margin-top: 1.5rem;">
								<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Latest import diagnosis', 'conjurewp' ); ?></h2>
								<p class="conjure-admin-panel-copy"><strong><?php echo esc_html( $diagnosis['title'] ); ?></strong></p>
								<ol style="padding-left: 1.25em;">
									<?php foreach ( (array) $diagnosis['steps'] as $step ) : ?>
										<li><?php echo esc_html( $step ); ?></li>
									<?php endforeach; ?>
								</ol>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $batches ) ) : ?>
							<div class="conjure-admin-panel" style="margin-top: 1.5rem;">
								<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Demo import batches', 'conjurewp' ); ?></h2>
								<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Remove tagged demo content without wiping the whole site.', 'conjurewp' ); ?></p>
								<ul class="conjure-admin-setting-list">
									<?php foreach ( $batches as $batch ) : ?>
										<li class="conjure-admin-setting-row">
											<div class="conjure-admin-setting-copy">
												<h4 class="conjure-admin-feature-title"><?php echo esc_html( isset( $batch['label'] ) ? $batch['label'] : $batch['id'] ); ?></h4>
												<p class="conjure-admin-card-copy">
													<?php
													printf(
														/* translators: 1: status, 2: posts, 3: terms */
														esc_html__( 'Status: %1$s · %2$d posts · %3$d terms', 'conjurewp' ),
														isset( $batch['status'] ) ? esc_html( $batch['status'] ) : '',
														isset( $batch['post_count'] ) ? (int) $batch['post_count'] : 0,
														isset( $batch['term_count'] ) ? (int) $batch['term_count'] : 0
													);
													?>
												</p>
												<code style="font-size: 11px;"><?php echo esc_html( $batch['id'] ); ?></code>
											</div>
											<?php if ( isset( $batch['status'] ) && 'purged' !== $batch['status'] ) : ?>
												<form method="post" action="<?php echo esc_url( $form_action ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete this demo batch?', 'conjurewp' ) ); ?>');">
													<?php wp_nonce_field( 'conjurewp_purge_batch' ); ?>
													<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
													<input type="hidden" name="conjurewp_purge_batch" value="1">
													<input type="hidden" name="batch_id" value="<?php echo esc_attr( $batch['id'] ); ?>">
													<button type="submit" class="conjure-admin-button conjure-admin-button--secondary"><?php esc_html_e( 'Remove demo', 'conjurewp' ); ?></button>
												</form>
											<?php else : ?>
												<span class="conjure-admin-badge conjure-admin-badge--muted"><?php esc_html_e( 'Purged', 'conjurewp' ); ?></span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>

						<div class="conjure-admin-panel" style="margin-top: 1.5rem;">
							<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Agency & integrations', 'conjurewp' ); ?></h2>
							<form method="post" action="<?php echo esc_url( $form_action ); ?>">
								<?php wp_nonce_field( 'conjurewp_save_agency' ); ?>
								<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
								<input type="hidden" name="conjurewp_save_agency" value="1">

								<p><label><input type="checkbox" name="white_label_enabled" value="1" <?php checked( ! empty( $white_label['enabled'] ) ); ?>> <?php esc_html_e( 'Enable white-label wizard branding', 'conjurewp' ); ?></label></p>
								<p><label><?php esc_html_e( 'Brand name', 'conjurewp' ); ?><br><input type="text" class="regular-text" name="white_label_brand" value="<?php echo esc_attr( isset( $white_label['brand_name'] ) ? $white_label['brand_name'] : '' ); ?>"></label></p>
								<p><label><?php esc_html_e( 'Menu label', 'conjurewp' ); ?><br><input type="text" class="regular-text" name="white_label_menu" value="<?php echo esc_attr( isset( $white_label['menu_label'] ) ? $white_label['menu_label'] : '' ); ?>"></label></p>

								<hr>
								<p><label><input type="checkbox" name="webhook_enabled" value="1" <?php checked( ! empty( $webhooks['enabled'] ) ); ?>> <?php esc_html_e( 'Enable host/agency webhooks', 'conjurewp' ); ?></label></p>
								<p><label><?php esc_html_e( 'Webhook URL', 'conjurewp' ); ?><br><input type="url" class="regular-text" name="webhook_url" value="<?php echo esc_attr( isset( $webhooks['url'] ) ? $webhooks['url'] : '' ); ?>"></label></p>
								<p><label><?php esc_html_e( 'Webhook HMAC secret', 'conjurewp' ); ?><br><input type="text" class="regular-text" name="webhook_secret" value="<?php echo esc_attr( isset( $webhooks['secret'] ) ? $webhooks['secret'] : '' ); ?>"></label></p>

								<hr>
								<p><label><input type="checkbox" name="telemetry_opt_in" value="1" <?php checked( ! empty( $partner['telemetry_opt_in'] ) ); ?>> <?php esc_html_e( 'Opt in to anonymised partner telemetry (no personal data)', 'conjurewp' ); ?></label></p>
								<?php if ( ! empty( $quality ) ) : ?>
									<p class="conjure-admin-panel-copy">
										<?php
										printf(
											/* translators: 1: completed, 2: purged, 3: keep rate */
											esc_html__( 'Local demo quality: %1$d completed, %2$d purged, keep rate %3$d%%.', 'conjurewp' ),
											(int) ( $quality['imports_completed'] ?? 0 ),
											(int) ( $quality['imports_purged'] ?? 0 ),
											(int) ( $quality['keep_rate'] ?? 0 )
										);
										?>
									</p>
								<?php endif; ?>

								<p><button type="submit" class="conjure-admin-button conjure-admin-button--primary"><?php esc_html_e( 'Save agency settings', 'conjurewp' ); ?></button></p>
							</form>

							<?php if ( class_exists( 'Conjure_Agency' ) ) : ?>
								<form method="post" action="<?php echo esc_url( $form_action ); ?>" style="margin-top: 1rem;">
									<?php wp_nonce_field( 'conjurewp_save_blueprint' ); ?>
									<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
									<input type="hidden" name="conjurewp_save_blueprint" value="1">
									<p><label><?php esc_html_e( 'Save current connectors as blueprint', 'conjurewp' ); ?><br><input type="text" class="regular-text" name="blueprint_name" placeholder="<?php esc_attr_e( 'e.g. UK Woo agency starter', 'conjurewp' ); ?>"></label></p>
									<p><button type="submit" class="conjure-admin-button conjure-admin-button--secondary"><?php esc_html_e( 'Save blueprint', 'conjurewp' ); ?></button></p>
								</form>
								<?php if ( ! empty( $blueprints ) ) : ?>
									<ul class="conjure-admin-setting-list" style="margin-top: 1rem;">
										<?php foreach ( $blueprints as $blueprint ) : ?>
											<li class="conjure-admin-setting-row">
												<div class="conjure-admin-setting-copy">
													<h4 class="conjure-admin-feature-title"><?php echo esc_html( $blueprint['name'] ); ?></h4>
												</div>
												<form method="post" action="<?php echo esc_url( $form_action ); ?>">
													<?php wp_nonce_field( 'conjurewp_apply_blueprint' ); ?>
													<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
													<input type="hidden" name="conjurewp_apply_blueprint" value="1">
													<input type="hidden" name="blueprint_id" value="<?php echo esc_attr( $blueprint['id'] ); ?>">
													<button type="submit" class="conjure-admin-button conjure-admin-button--secondary"><?php esc_html_e( 'Apply', 'conjurewp' ); ?></button>
												</form>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					</section>

					<form method="post" action="<?php echo esc_url( $form_action ); ?>" class="conjure-admin-form" id="conjure-admin-settings-form">
						<?php wp_nonce_field( 'conjurewp_save_connectors' ); ?>
						<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
						<input type="hidden" name="conjurewp_steps_page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
						<input type="hidden" name="conjurewp_save_connectors" value="1">
						<input type="hidden" name="conjurewp_active_tab" id="conjurewp-active-tab" value="<?php echo esc_attr( $initial_active_tab ); ?>">

						<section class="conjure-admin-section conjure-admin-tab-panel <?php echo $this->is_admin_tab_active( 'conjure-connectors', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-panel" id="conjure-connectors" role="tabpanel" aria-labelledby="conjure-tab-connectors"<?php echo $this->is_admin_tab_active( 'conjure-connectors', $initial_active_tab ) ? '' : ' hidden'; ?>>
							<div class="conjure-admin-panel">
								<div class="conjure-admin-panel-header">
									<div>
										<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Connectors', 'conjurewp' ); ?></h2>
										<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Activate only the connectors you need — each activated connector appears in Wizard Order. Use the feature toggles to control what each live wizard step includes.', 'conjurewp' ); ?></p>
										<?php if ( $connectors_require_pro ) : ?>
											<p class="conjure-admin-panel-copy conjure-admin-panel-copy--pro">
												<?php
												printf(
													/* translators: %s: ConjureWP Pro annual price */
													esc_html__( 'Connectors are included with ConjureWP Pro (%s per site). You can configure them here anytime; they join the wizard once your Pro license is active.', 'conjurewp' ),
													esc_html( $pro_plugin_price_label )
												);
												?>
											</p>
										<?php endif; ?>
									</div>
									<?php if ( $connectors_require_pro && ! $has_pro_plugin_access && $pro_upgrade_url ) : ?>
										<a href="<?php echo esc_url( $pro_upgrade_url ); ?>" class="conjure-admin-button conjure-admin-button--primary">
											<?php esc_html_e( 'Upgrade to ConjureWP Pro', 'conjurewp' ); ?>
										</a>
									<?php endif; ?>
								</div>

								<?php if ( $connectors_require_pro && ! $has_pro_plugin_access ) : ?>
									<div class="conjure-admin-notice conjure-admin-notice--warning">
										<p>
											<?php
											printf(
												/* translators: %s: ConjureWP Pro annual price */
												esc_html__( 'You can activate and deactivate connectors below to plan your setup. Activated connectors appear in Wizard Order immediately; ConjureWP Pro (%s) is required before they join the live wizard.', 'conjurewp' ),
												esc_html( $pro_plugin_price_label )
											);
											?>
										</p>
									</div>
								<?php endif; ?>

								<?php if ( empty( $connectors ) ) : ?>
									<div class="conjure-admin-empty-state">
										<p><?php esc_html_e( 'No step connectors are currently available.', 'conjurewp' ); ?></p>
									</div>
								<?php else : ?>
									<div class="conjure-admin-connector-grid">
										<?php foreach ( $connectors as $connector ) : ?>
											<div class="conjure-admin-connector-card" data-connector-id="<?php echo esc_attr( $connector['id'] ); ?>">
												<div class="conjure-admin-connector-header">
													<div class="conjure-admin-connector-copy">
														<div class="conjure-admin-card-heading-row">
															<h3 class="conjure-admin-card-title"><?php echo esc_html( $connector['name'] ); ?></h3>
															<span class="conjure-admin-badge <?php echo esc_attr( $this->get_readiness_badge_class( $connector['readiness'] ) ); ?>">
																<?php echo esc_html( $connector['readiness']['label'] ); ?>
															</span>
														</div>
														<?php if ( ! empty( $connector['readiness']['tier_label'] ) ) : ?>
															<p class="conjure-admin-card-meta">
																<span class="conjure-admin-badge conjure-admin-badge--muted">
																	<?php echo esc_html( $connector['readiness']['tier_label'] ); ?>
																</span>
																<span class="conjure-admin-badge <?php echo esc_attr( $this->get_plugin_badge_class( $connector['plugin_status'] ) ); ?>">
																	<?php echo esc_html( $connector['plugin_status']['label'] ); ?>
																</span>
															</p>
														<?php endif; ?>
														<?php if ( ! empty( $connector['description'] ) ) : ?>
															<p class="conjure-admin-card-copy"><?php echo esc_html( $connector['description'] ); ?></p>
														<?php endif; ?>
														<?php if ( ! $connector['readiness']['native_sync_ready'] && 'preferences' === $connector['integration_tier'] ) : ?>
															<p class="conjure-admin-card-warning">
																<?php esc_html_e( 'Preferences-only connector — settings are stored for the wizard and may need a follow-up in the plugin itself.', 'conjurewp' ); ?>
															</p>
														<?php elseif ( 'partial' === $connector['integration_tier'] ) : ?>
															<p class="conjure-admin-card-meta">
																<?php esc_html_e( 'Partial native sync: some items (for example OAuth or paid plans) may still need manual action after the wizard.', 'conjurewp' ); ?>
															</p>
														<?php endif; ?>
													</div>
													<div class="conjure-admin-connector-actions">
														<?php $this->render_connector_activation_control( $connector ); ?>
													</div>
												</div>

												<?php if ( empty( $connector['features'] ) ) : ?>
													<div class="conjure-admin-empty-state">
														<p><?php esc_html_e( 'No configurable features are available for this connector.', 'conjurewp' ); ?></p>
													</div>
												<?php else : ?>
													<div class="conjure-admin-setting-list">
														<?php foreach ( $connector['features'] as $feature_id => $feature ) : ?>
															<?php $tooltip_id = 'conjure-feature-tooltip-' . md5( $connector['id'] . '-' . $feature_id ); ?>
															<div class="conjure-admin-setting-row <?php echo ! empty( $feature['locked'] ) ? 'is-locked' : ''; ?>">
																<div class="conjure-admin-setting-copy">
																	<div class="conjure-admin-feature-heading">
																		<h4 class="conjure-admin-feature-title"><?php echo esc_html( $feature['label'] ); ?></h4>
																		<?php if ( ! empty( $feature['description'] ) ) : ?>
																			<span class="conjure-admin-feature-tooltip-wrap">
																				<button type="button" class="conjure-admin-feature-tooltip" aria-describedby="<?php echo esc_attr( $tooltip_id ); ?>" aria-label="<?php esc_attr_e( 'More information', 'conjurewp' ); ?>" title="<?php echo esc_attr( $feature['description'] ); ?>">i</button>
																				<span class="conjure-admin-feature-tooltip-panel" id="<?php echo esc_attr( $tooltip_id ); ?>" role="tooltip"><?php echo esc_html( $feature['description'] ); ?></span>
																			</span>
																		<?php endif; ?>
																	</div>
																	<?php if ( ! empty( $feature['locked'] ) ) : ?>
																		<p class="conjure-admin-feature-lock"><?php esc_html_e( 'This feature has been forced off by theme code or a filter override.', 'conjurewp' ); ?></p>
																	<?php endif; ?>
																</div>
																<div class="conjure-admin-toggle-wrap">
																	<?php
																	$this->render_toggle_control(
																		'connector_features[' . $connector['id'] . '][' . $feature_id . ']',
																		! empty( $feature['saved_enabled'] ),
																		$feature['label'],
																		! empty( $feature['locked'] )
																	);
																	?>
																</div>
															</div>
														<?php endforeach; ?>
													</div>
												<?php endif; ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						</section>

						<section class="conjure-admin-section conjure-admin-tab-panel <?php echo $this->is_admin_tab_active( 'conjure-steps', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-panel" id="conjure-steps" role="tabpanel" aria-labelledby="conjure-tab-steps"<?php echo $this->is_admin_tab_active( 'conjure-steps', $initial_active_tab ) ? '' : ' hidden'; ?>>
							<div class="conjure-admin-panel">
								<div class="conjure-admin-panel-header">
									<div>
										<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Wizard Order', 'conjurewp' ); ?></h2>
										<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Drag and drop these steps to change the order used by the wizard. Order saves automatically when you move a step.', 'conjurewp' ); ?></p>
										<p class="conjure-admin-panel-copy conjure-admin-panel-copy--autosave js-conjure-order-save-status" aria-live="polite"></p>
									</div>
									<button type="submit" name="conjurewp_preview_connectors" value="1" class="conjure-admin-button conjure-admin-button--secondary" formtarget="_blank">
										<?php esc_html_e( 'Preview Wizard', 'conjurewp' ); ?>
									</button>
								</div>

								<ul class="conjure-step-sortable js-conjure-step-sortable" id="conjure-wizard-order-list">
									<?php echo $this->get_wizard_order_list_html( $steps ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</ul>
							</div>
						</section>

						<section class="conjure-admin-section conjure-admin-tab-panel <?php echo $this->is_admin_tab_active( 'conjure-import', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-panel" id="conjure-import" role="tabpanel" aria-labelledby="conjure-tab-import"<?php echo $this->is_admin_tab_active( 'conjure-import', $initial_active_tab ) ? '' : ' hidden'; ?>>
							<div class="conjure-admin-panel">
								<div class="conjure-admin-panel-header">
									<div>
										<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Import / Export', 'conjurewp' ); ?></h2>
										<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Export your connector settings and step order, or import them into another site.', 'conjurewp' ); ?></p>
									</div>
								</div>

								<div class="conjure-admin-import-grid">
									<div class="conjure-admin-import-card">
										<h3 class="conjure-admin-import-title"><?php esc_html_e( 'Export Settings', 'conjurewp' ); ?></h3>
										<p class="conjure-admin-import-copy"><?php esc_html_e( 'Download the current step order, completion state, and connector settings as a JSON file.', 'conjurewp' ); ?></p>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&action=export' ), 'conjurewp_export_steps' ) ); ?>" class="conjure-admin-button conjure-admin-button--ghost">
											<?php esc_html_e( 'Export Steps JSON', 'conjurewp' ); ?>
										</a>
									</div>

									<div class="conjure-admin-import-card">
										<h3 class="conjure-admin-import-title"><?php esc_html_e( 'Import Settings', 'conjurewp' ); ?></h3>
										<p class="conjure-admin-import-copy"><?php esc_html_e( 'Restore a previously exported JSON file. This will replace the saved connector configuration on this site.', 'conjurewp' ); ?></p>
										<div class="conjure-admin-import-form">
											<label class="conjure-admin-file-input">
												<span><?php esc_html_e( 'Choose JSON file', 'conjurewp' ); ?></span>
												<input type="file" name="connector_import_file" accept=".json,application/json" form="conjure-admin-import-form">
											</label>
											<button type="submit" form="conjure-admin-import-form" class="conjure-admin-button conjure-admin-button--secondary">
												<?php esc_html_e( 'Import Steps JSON', 'conjurewp' ); ?>
											</button>
										</div>
									</div>
								</div>
							</div>
						</section>

						<section class="conjure-admin-section conjure-admin-tab-panel <?php echo $this->is_admin_tab_active( 'conjure-save', $initial_active_tab ) ? 'is-active' : ''; ?> js-conjure-admin-panel" id="conjure-save" role="tabpanel" aria-labelledby="conjure-tab-save"<?php echo $this->is_admin_tab_active( 'conjure-save', $initial_active_tab ) ? '' : ' hidden'; ?>>
							<div class="conjure-admin-panel">
								<div class="conjure-admin-panel-header">
									<div>
										<h2 class="conjure-admin-panel-title"><?php esc_html_e( 'Settings', 'conjurewp' ); ?></h2>
										<p class="conjure-admin-panel-copy"><?php esc_html_e( 'Save connector toggles, feature toggles, and the current wizard order in one go.', 'conjurewp' ); ?></p>
									</div>
								</div>
								<div class="conjure-admin-settings-actions">
									<button type="submit" class="conjure-admin-button conjure-admin-button--primary">
										<?php esc_html_e( 'Save Connector Settings', 'conjurewp' ); ?>
									</button>
								</div>
							</div>
						</section>
					</form>

					<form method="post" enctype="multipart/form-data" id="conjure-admin-import-form" class="hidden">
						<?php wp_nonce_field( 'conjurewp_import_steps' ); ?>
						<input type="hidden" name="conjurewp_import_steps" value="1">
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Build connector settings payload from the submitted admin form.
	 *
	 * @return array
	 */
	protected function get_submitted_connector_payload() {
		$enabled_connectors   = isset( $_POST['connector_enabled'] ) && is_array( $_POST['connector_enabled'] ) ? map_deep( wp_unslash( $_POST['connector_enabled'] ), 'sanitize_text_field' ) : array();
		$submitted_features   = isset( $_POST['connector_features'] ) && is_array( $_POST['connector_features'] ) ? map_deep( wp_unslash( $_POST['connector_features'] ), 'sanitize_text_field' ) : array();
		$submitted_step_order = isset( $_POST['step_order'] ) && is_array( $_POST['step_order'] ) ? map_deep( wp_unslash( $_POST['step_order'] ), 'sanitize_text_field' ) : array();
		$submitted_settings   = array();

		foreach ( $this->connector_manager->get_connectors() as $connector_id => $connector ) {
			$defaults          = $connector->get_default_settings();
			$existing_settings = $this->connector_manager->get_connector_settings( $connector_id );
			$features          = array();

			foreach ( $defaults['features'] as $feature_id => $default_enabled ) {
				if ( isset( $submitted_features[ $connector_id ][ $feature_id ] ) ) {
					$features[ $feature_id ] = true;
				} elseif ( isset( $submitted_features[ $connector_id ] ) ) {
					$features[ $feature_id ] = false;
				} elseif ( isset( $existing_settings['features'][ $feature_id ] ) ) {
					$features[ $feature_id ] = (bool) $existing_settings['features'][ $feature_id ];
				} else {
					$features[ $feature_id ] = (bool) $default_enabled;
				}
			}

			$submitted_settings[ $connector_id ] = array(
				'enabled'  => isset( $enabled_connectors[ $connector_id ] ),
				'features' => $features,
			);
		}

		return array(
			'settings'   => $submitted_settings,
			'step_order' => $submitted_step_order,
		);
	}

	/**
	 * Open a read-only preview of the submitted connector state.
	 *
	 * @return void
	 */
	protected function preview_connector_settings() {
		$payload = $this->get_submitted_connector_payload();

		wp_safe_redirect(
			$this->connector_manager->get_preview_url(
				$payload['settings'],
				$payload['step_order']
			)
		);
		exit;
	}

	/**
	 * Save connector settings from the admin form.
	 *
	 * @return void
	 */
	protected function save_connector_settings() {
		$payload = $this->get_submitted_connector_payload();

		$this->connector_manager->save_settings( $payload['settings'] );
		$this->connector_manager->save_step_order( $payload['step_order'] );
		$this->set_notice( __( 'Connector settings saved.', 'conjurewp' ) );

		$active_tab = isset( $_POST['conjurewp_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['conjurewp_active_tab'] ) ) : 'conjure-connectors';

		if ( ! in_array( $active_tab, $this->get_allowed_tab_ids(), true ) ) {
			$active_tab = 'conjure-connectors';
		}

		$this->redirect_to_page( $active_tab );
	}

	/**
	 * Export JSON payload for step settings.
	 *
	 * @return void
	 */
	protected function export_json() {
		$this->conjure->steps();
		$step_completion  = get_option( 'conjure_' . $this->conjure->slug . '_step_completion', array() );
		$wizard_completed = get_option( 'conjure_' . $this->conjure->slug . '_completed', false );
		$steps            = array();

		foreach ( $this->conjure->steps as $step_key => $step ) {
			$steps[] = array(
				'key'          => $step_key,
				'name'         => isset( $step['name'] ) ? $step['name'] : $step_key,
				'source'       => $this->connector_manager->get_step_source( $step_key ),
				'connector_id' => $this->connector_manager->get_step_connector_id( $step_key ),
			);
		}

		$connector_settings   = $this->connector_manager->get_export_data();
		$connector_activation = array();

		foreach ( $connector_settings as $connector_id => $connector_setting ) {
			$connector_activation[ $connector_id ] = ! empty( $connector_setting['enabled'] );
		}

		$payload = array(
			'version'              => defined( 'CONJURE_VERSION' ) ? CONJURE_VERSION : '1.0.0',
			'theme_slug'           => method_exists( $this->conjure->theme, 'get_stylesheet' ) ? $this->conjure->theme->get_stylesheet() : '',
			'runtime_mode'         => function_exists( 'conjurewp_get_runtime_mode' ) ? conjurewp_get_runtime_mode() : 'plugin',
			'steps'                => $steps,
			'step_order'           => $this->connector_manager->get_current_step_order( $this->conjure->steps ),
			'step_completion'      => $step_completion,
			'wizard_completed'     => $wizard_completed,
			'connector_activation' => $connector_activation,
			'connector_settings'   => $connector_settings,
		);

		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload, JSON_PRETTY_PRINT ) : json_encode( $payload, JSON_PRETTY_PRINT );

		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="conjurewp-steps-' . gmdate( 'Ymd-His' ) . '.json"' );
		header( 'Content-Length: ' . (string) strlen( $json ) );

		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML.
		exit;
	}

	/**
	 * Import a JSON payload.
	 *
	 * @return void
	 */
	protected function import_json() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw upload array; tmp_name is checked with is_uploaded_file() and contents are JSON-decoded and normalised below.
		$file = isset( $_FILES['connector_import_file'] ) && is_array( $_FILES['connector_import_file'] ) ? $_FILES['connector_import_file'] : array();

		if ( empty( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			$this->set_notice( __( 'Please choose a JSON file to import.', 'conjurewp' ), 'error' );
			$this->redirect_to_page();
		}

		if ( ! empty( $file['size'] ) && (int) $file['size'] > 5 * MB_IN_BYTES ) {
			$this->set_notice( __( 'The JSON file is too large to import.', 'conjurewp' ), 'error' );
			$this->redirect_to_page();
		}

		$file_contents = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded temp file.

		if ( false === $file_contents ) {
			$this->set_notice( __( 'The selected JSON file could not be read.', 'conjurewp' ), 'error' );
			$this->redirect_to_page();
		}

		$payload = function_exists( 'conjurewp_json_decode' )
			? conjurewp_json_decode( $file_contents, true )
			: json_decode( $file_contents, true );

		if ( ! is_array( $payload ) ) {
			$this->set_notice( __( 'The imported file is not valid JSON.', 'conjurewp' ), 'error' );
			$this->redirect_to_page();
		}

		if ( isset( $payload['step_completion'] ) && is_array( $payload['step_completion'] ) ) {
			$step_completion = array();
			foreach ( $payload['step_completion'] as $step_key => $timestamp ) {
				$step_key = sanitize_key( $step_key );
				if ( empty( $step_key ) ) {
					continue;
				}

				$step_completion[ $step_key ] = absint( $timestamp );
			}

			update_option( 'conjure_' . $this->conjure->slug . '_step_completion', $step_completion );
		}

		if ( isset( $payload['wizard_completed'] ) ) {
			$wizard_completed = $payload['wizard_completed'];

			if ( 'ignored' === $wizard_completed ) {
				update_option( 'conjure_' . $this->conjure->slug . '_completed', 'ignored' );
			} elseif ( empty( $wizard_completed ) ) {
				delete_option( 'conjure_' . $this->conjure->slug . '_completed' );
			} else {
				update_option( 'conjure_' . $this->conjure->slug . '_completed', absint( $wizard_completed ) );
			}
		}

		$this->connector_manager->import_settings( $payload );

		$this->set_notice( __( 'Step settings imported.', 'conjurewp' ) );
		$this->redirect_to_page();
	}

	/**
	 * Store a notice for the next page load.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type.
	 * @return void
	 */
	protected function set_notice( $message, $type = 'success' ) {
		set_transient(
			'conjurewp_steps_admin_notice',
			array(
				'message' => $message,
				'type'    => $type,
			),
			30
		);
	}

	/**
	 * Redirect back to the admin page.
	 *
	 * @param string $tab Optional tab ID.
	 * @return void
	 */
	protected function redirect_to_page( $tab = '' ) {
		$url = admin_url( 'tools.php?page=' . self::PAGE_SLUG );

		if ( ! empty( $tab ) && in_array( $tab, $this->get_allowed_tab_ids(), true ) ) {
			$url = add_query_arg( 'conjurewp_tab', $tab, $url );
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Determine whether the current request targets the steps admin screen.
	 *
	 * @return bool
	 */
	protected function is_steps_admin_request() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : '';

		if ( self::PAGE_SLUG === $page ) {
			return true;
		}

		return ! empty( $_POST['conjurewp_steps_page'] )
			&& self::PAGE_SLUG === sanitize_text_field( wp_unslash( $_POST['conjurewp_steps_page'] ) );
	}

	/**
	 * Allowed admin tab panel IDs.
	 *
	 * @return string[]
	 */
	protected function get_allowed_tab_ids() {
		return array(
			'conjure-overview',
			'conjure-connectors',
			'conjure-steps',
			'conjure-import',
			'conjure-save',
		);
	}

	/**
	 * Resolve the tab that should be active on the current request.
	 *
	 * @return string
	 */
	protected function get_initial_active_tab() {
		$tab = isset( $_GET['conjurewp_tab'] ) ? sanitize_key( wp_unslash( $_GET['conjurewp_tab'] ) ) : '';

		if ( in_array( $tab, $this->get_allowed_tab_ids(), true ) ) {
			return $tab;
		}

		return 'conjure-overview';
	}

	/**
	 * Check whether a tab should render as active.
	 *
	 * @param string $tab_id      Tab panel ID.
	 * @param string $active_tab  Active tab ID.
	 * @return bool
	 */
	protected function is_admin_tab_active( $tab_id, $active_tab ) {
		return $tab_id === $active_tab;
	}

	/**
	 * Render a toggle control.
	 *
	 * @param string $name     Field name.
	 * @param bool   $checked  Checked state.
	 * @param string $label    Accessible label.
	 * @param bool   $disabled Disabled state.
	 * @return void
	 */
	protected function render_toggle_control( $name, $checked, $label, $disabled = false ) {
		?>
		<label class="conjure-admin-toggle">
			<input
				type="checkbox"
				class="conjure-admin-toggle__input"
				name="<?php echo esc_attr( $name ); ?>"
				value="1"
				<?php checked( $checked ); ?>
				<?php disabled( $disabled ); ?>
			>
			<span class="conjure-admin-toggle__track">
				<span class="conjure-admin-toggle__knob"></span>
			</span>
			<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Render connector activation UI and wizard state copy.
	 *
	 * @param array $connector Connector admin payload.
	 * @return void
	 */
	protected function render_connector_activation_control( $connector ) {
		$enabled = ! empty( $connector['settings']['enabled'] );

		$this->render_activation_button(
			'connector_enabled[' . $connector['id'] . ']',
			$enabled,
			__( 'Activate', 'conjurewp' ),
			__( 'Deactivate', 'conjurewp' )
		);
	}

	/**
	 * Render an activation button backed by a checkbox field.
	 *
	 * @param string $name             Field name.
	 * @param bool   $checked          Checked state.
	 * @param string $activate_label   Activate label.
	 * @param string $deactivate_label Deactivate label.
	 * @param bool   $disabled         Disabled state.
	 * @return void
	 */
	protected function render_activation_button( $name, $checked, $activate_label, $deactivate_label, $disabled = false ) {
		$field_id = 'conjure-activation-' . md5( $name );
		?>
		<div class="conjure-admin-activation-control">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $field_id ); ?>"
				class="conjure-admin-activation-checkbox"
				name="<?php echo esc_attr( $name ); ?>"
				value="1"
				<?php checked( $checked ); ?>
				<?php disabled( $disabled ); ?>
			>
			<button
				type="button"
				class="conjure-admin-button conjure-admin-activation-button js-conjure-activation-button <?php echo esc_attr( $checked ? 'is-active' : 'is-inactive' ); ?>"
				data-target="<?php echo esc_attr( $field_id ); ?>"
				data-activate-label="<?php echo esc_attr( $activate_label ); ?>"
				data-deactivate-label="<?php echo esc_attr( $deactivate_label ); ?>"
				aria-pressed="<?php echo esc_attr( $checked ? 'true' : 'false' ); ?>"
				<?php disabled( $disabled ); ?>
			>
				<?php echo esc_html( $checked ? $deactivate_label : $activate_label ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Get plugin status badge class.
	 *
	 * @param array $plugin_status Plugin status data.
	 * @return string
	 */
	protected function get_plugin_badge_class( $plugin_status ) {
		if ( ! empty( $plugin_status['active'] ) ) {
			return 'conjure-admin-badge--success';
		}

		if ( ! empty( $plugin_status['installed'] ) ) {
			return 'conjure-admin-badge--warning';
		}

		return 'conjure-admin-badge--danger';
	}

	/**
	 * Get readiness badge class.
	 *
	 * @param array $readiness Readiness payload.
	 * @return string
	 */
	protected function get_readiness_badge_class( $readiness ) {
		if ( empty( $readiness['code'] ) ) {
			return 'conjure-admin-badge--muted';
		}

		switch ( $readiness['code'] ) {
			case 'ready':
				return 'conjure-admin-badge--success';
			case 'active':
				return 'conjure-admin-badge--info';
			case 'pending_pro':
			case 'license_required':
				return 'conjure-admin-badge--warning';
			case 'plugin_inactive':
			case 'plugin_missing':
				return 'conjure-admin-badge--danger';
			default:
				return 'conjure-admin-badge--muted';
		}
	}

	/**
	 * Get source badge class.
	 *
	 * @param string $source Step source.
	 * @return string
	 */
	protected function get_source_badge_class( $source ) {
		if ( 'core' === $source ) {
			return 'conjure-admin-badge--muted';
		}

		if ( 'steps_dir' === $source ) {
			return 'conjure-admin-badge--info';
		}

		return 'conjure-admin-badge--warning';
	}

	/**
	 * Get wizard order steps for the admin screen.
	 *
	 * @return array
	 */
	protected function get_wizard_order_steps() {
		$this->conjure->steps();

		return $this->connector_manager->build_admin_wizard_order_steps( $this->conjure->steps );
	}

	/**
	 * Count wizard order steps for overview stats.
	 *
	 * @return int
	 */
	protected function get_wizard_order_step_count() {
		return count( $this->get_wizard_order_steps() );
	}

	/**
	 * Render wizard order list items.
	 *
	 * @param array|null $steps Optional pre-built steps array.
	 * @return string
	 */
	protected function get_wizard_order_list_html( $steps = null ) {
		if ( null === $steps ) {
			$steps = $this->get_wizard_order_steps();
		}

		ob_start();

		foreach ( $steps as $step_key => $step ) {
			echo $this->render_wizard_order_list_item( $step_key, $step ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return (string) ob_get_clean();
	}

	/**
	 * Render a single wizard order list item.
	 *
	 * @param string $step_key Step key.
	 * @param array  $step     Step definition.
	 * @return string
	 */
	protected function render_wizard_order_list_item( $step_key, $step ) {
		$completed            = $this->conjure->get_step_completion_state( $step_key );
		$step_source          = $this->connector_manager->get_step_source( $step_key );
		$connector_is_active  = $this->connector_manager->is_connector_step_active( $step_key );
		$connector_is_planned = $this->connector_manager->is_connector_step_planned( $step_key );
		$status_badge_class   = 'conjure-admin-badge--muted';
		$status_label         = __( 'Pending', 'conjurewp' );
		$item_classes         = array( 'conjure-step-sortable__item', 'js-conjure-step-item' );

		if ( $connector_is_active ) {
			$status_badge_class = 'conjure-admin-badge--success';
			$status_label       = __( 'Active', 'conjurewp' );
			$item_classes[]     = 'is-connector-active';
		} elseif ( $connector_is_planned ) {
			$status_badge_class = 'conjure-admin-badge--warning';
			$status_label       = __( 'Planned', 'conjurewp' );
			$item_classes[]     = 'is-connector-planned';
		} elseif ( $completed ) {
			$status_badge_class = 'conjure-admin-badge--success';
			$status_label       = __( 'Completed', 'conjurewp' );
		}

		ob_start();
		?>
		<li class="<?php echo esc_attr( implode( ' ', $item_classes ) ); ?>">
			<input type="hidden" name="step_order[]" value="<?php echo esc_attr( $step_key ); ?>">
			<div class="conjure-step-sortable__handle js-conjure-step-handle" aria-hidden="true">
				<span></span><span></span><span></span>
			</div>
			<div class="conjure-step-sortable__content">
				<div class="conjure-step-sortable__content-top">
					<div>
						<p class="conjure-step-sortable__label"><?php echo esc_html( isset( $step['name'] ) ? $step['name'] : $step_key ); ?></p>
						<p class="conjure-step-sortable__key"><code><?php echo esc_html( $step_key ); ?></code></p>
					</div>
					<div class="conjure-step-sortable__meta">
						<span class="conjure-admin-badge <?php echo esc_attr( $this->get_source_badge_class( $step_source ) ); ?>">
							<?php echo esc_html( $this->connector_manager->get_step_source_label( $step_key ) ); ?>
						</span>
						<span class="conjure-admin-badge <?php echo esc_attr( $status_badge_class ); ?>">
							<?php echo esc_html( $status_label ); ?>
						</span>
					</div>
				</div>
			</div>
		</li>
		<?php

		return (string) ob_get_clean();
	}
}
