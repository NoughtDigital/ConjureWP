<?php
/**
 * Wizard UI rendering class
 *
 * Handles all wizard user interface rendering and display logic.
 *
 * @package   Conjure WP
 * @version   1.0.0
 * @link      https://ConjureWP.com/
 * @author    Jake Henshall, from Nought.digital
 * @copyright Copyright (c) 2018, Conjure WP of Nought Digital
 * @license   Licensed GPLv3 for Open Source Use
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conjure Wizard UI class.
 */
class Conjure_Wizard_UI {

	/**
	 * Reference to main Conjure instance.
	 *
	 * @var Conjure
	 */
	protected $conjure;

	/**
	 * Logger instance.
	 *
	 * @var Conjure_Logger
	 */
	protected $logger;

	/**
	 * Step manager instance.
	 *
	 * @var Conjure_Step_Manager
	 */
	protected $step_manager;

	/**
	 * Constructor.
	 *
	 * @param Conjure              $conjure Main Conjure instance.
	 * @param Conjure_Step_Manager $step_manager Step manager instance.
	 */
	public function __construct( $conjure, $step_manager ) {
		$this->conjure      = $conjure;
		$this->logger       = $conjure->logger;
		$this->step_manager = $step_manager;
	}

	/**
	 * Output the header.
	 */
	public function header() {
		// Strings passed in from the config file.
		$strings = $this->conjure->strings;

		// Get the current step.
		$current_step = '';
		if ( ! empty( $this->conjure->step ) && isset( $this->conjure->steps[ $this->conjure->step ] ) && isset( $this->conjure->steps[ $this->conjure->step ]['name'] ) ) {
			$current_step = strtolower( $this->conjure->steps[ $this->conjure->step ]['name'] );
		}

		// Set the current screen to prevent "get_current_screen called incorrectly" notices.
		if ( ! empty( $this->conjure->hook_suffix ) ) {
			set_current_screen( $this->conjure->hook_suffix );
		}
		?>

		<!DOCTYPE html>
		<html xmlns="http://www.w3.org/1999/xhtml" <?php language_attributes(); ?>>
		<head>
			<meta name="viewport" content="width=device-width, initial-scale=1"/>
			<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
			<?php printf( esc_html( $strings['title%s%s%s%s'] ), '<ti', 'tle>', esc_html( $this->conjure->theme->name ), '</title>' ); ?>
			<?php do_action( 'admin_print_styles' ); ?>
			<?php do_action( 'admin_print_scripts' ); ?>
			<?php do_action( 'admin_head' ); ?>
		</head>
		<body class="conjure__body conjure__body--<?php echo esc_attr( $current_step ); ?>">
		<?php if ( $this->conjure->is_step_preview_active() ) : ?>
			<div class="notice notice-warning inline" style="max-width: 1080px; margin: 16px auto 0; padding-right: 12px;">
				<p>
					<strong><?php esc_html_e( 'Preview mode:', 'conjurewp' ); ?></strong>
					<?php esc_html_e( 'You are viewing unsaved connector and step order changes. You can move around the wizard, but setup actions are disabled until you save.', 'conjurewp' ); ?>
				</p>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Output the content for the current step.
	 */
	public function body() {
		if ( empty( $this->conjure->step ) || ! isset( $this->conjure->steps[ $this->conjure->step ] ) ) {
			/* translators: %s: Requested wizard step key. */
			$this->logger->error( sprintf( __( 'Invalid step requested: %s', 'conjurewp' ), $this->conjure->step ) );
			return;
		}

		if ( ! isset( $this->conjure->steps[ $this->conjure->step ]['view'] ) || ! is_callable( $this->conjure->steps[ $this->conjure->step ]['view'] ) ) {
			/* translators: %s: Requested wizard step key. */
			$this->logger->error( sprintf( __( 'Step view is not callable: %s', 'conjurewp' ), $this->conjure->step ) );
			return;
		}

		try {
			call_user_func( $this->conjure->steps[ $this->conjure->step ]['view'] );
		} catch ( Exception $e ) {
			/* translators: 1: Wizard step key, 2: Exception message. */
			$this->logger->error( sprintf( __( 'Error rendering step %1$s: %2$s', 'conjurewp' ), $this->conjure->step, $e->getMessage() ) );
			echo '<div class="error"><p>' . esc_html__( 'An error occurred while loading this step. Please check the error logs.', 'conjurewp' ) . '</p></div>';
		}
	}

	/**
	 * Output the footer.
	 */
	public function footer() {
		?>
		<?php if ( $this->conjure->is_step_preview_active() ) : ?>
			<script>
				document.addEventListener("DOMContentLoaded", function () {
					var previewMessage = <?php echo wp_json_encode( __( 'Preview mode is read-only. Save your connector changes to run the wizard.', 'conjurewp' ) ); ?>;

					document.addEventListener("click", function (event) {
						var actionLink = event.target.closest("a[data-callback]");

						if (!actionLink) {
							return;
						}

						event.preventDefault();
						window.alert(previewMessage);
					}, true);

					document.addEventListener("submit", function (event) {
						event.preventDefault();
						window.alert(previewMessage);
					}, true);
				});
			</script>
		<?php endif; ?>
		<?php $this->svg_sprite(); ?>
		</body>
		<?php do_action( 'admin_footer' ); ?>
		<?php do_action( 'admin_print_footer_scripts' ); ?>
		</html>
		<?php
	}

	/**
	 * Output the steps navigation.
	 */
	public function step_output() {
		$output_steps = $this->conjure->steps;
		$array_keys   = array_keys( $this->conjure->steps );
		$current_step = array_search( $this->conjure->step, $array_keys, true );

		array_shift( $output_steps );
		?>

		<ol class="dots" aria-label="<?php esc_attr_e( 'Setup progress', 'conjurewp' ); ?>">

			<?php
			foreach ( $output_steps as $step_key => $step ) :

				$class_attr = '';
				$show_link  = false;
				$is_current = $step_key === $this->conjure->step;

				if ( $is_current ) {
					$class_attr = 'active';
					$show_link  = true;
				} elseif ( $current_step > array_search( $step_key, $array_keys, true ) ) {
					$class_attr = 'done';
					$show_link  = true;
				}
				?>

				<li class="<?php echo esc_attr( $class_attr ); ?>">
					<a
						href="<?php echo esc_url( $this->step_link( $step_key ) ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: wizard step name. */ __( 'Step: %s', 'conjurewp' ), $step['name'] ) ); ?>"
						<?php echo $is_current ? 'aria-current="step"' : ''; ?>
						<?php echo $show_link ? '' : 'tabindex="-1" aria-disabled="true"'; ?>
					></a>
				</li>

			<?php endforeach; ?>

		</ol>

		<?php
	}

	/**
	 * Get the step URL.
	 *
	 * @param string $step Name of the step, appended to the URL.
	 * @return string
	 */
	public function step_link( $step ) {
		return $this->conjure->get_wizard_url( array( 'step' => $step ) );
	}

	/**
	 * Get the next step link.
	 *
	 * @return string
	 */
	public function step_next_link() {
		$keys = array_keys( $this->conjure->steps );
		$step = array_search( $this->conjure->step, $keys, true ) + 1;

		if ( $step >= count( $keys ) ) {
			$step = count( $keys ) - 1;
		}

		return $this->conjure->get_wizard_url( array( 'step' => $keys[ $step ] ) );
	}

	/**
	 * SVG sprite.
	 */
	public function svg_sprite() {
		static $sprite_loaded = false;

		if ( $sprite_loaded ) {
			return;
		}

		if ( function_exists( 'conjurewp_get_runtime_path' ) ) {
			$svg = conjurewp_get_runtime_path( 'assets/images/sprite.svg' );
		} else {
			$svg = trailingslashit( $this->conjure->base_path ) . $this->conjure->directory . '/assets/images/sprite.svg';
		}

		$svg = apply_filters( 'conjure_svg_sprite', $svg );

		if ( file_exists( $svg ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inline SVG sprite file.
			require $svg;
			$sprite_loaded = true;
		}
	}

	/**
	 * Return SVG markup.
	 *
	 * @param array $args {
	 *     Parameters needed to display an SVG.
	 *
	 *     @type string $icon  Required SVG icon filename.
	 *     @type string $title Optional SVG title.
	 *     @type string $desc  Optional SVG description.
	 * }
	 * @return string SVG markup.
	 */
	public function svg( $args = array() ) {

		// Make sure $args are an array.
		if ( empty( $args ) ) {
			return __( 'Please define default parameters in the form of an array.', 'conjurewp' );
		}

		// Define an icon.
		if ( false === array_key_exists( 'icon', $args ) ) {
			return __( 'Please define an SVG icon filename.', 'conjurewp' );
		}

		// Set defaults.
		$defaults = array(
			'icon'        => '',
			'title'       => '',
			'desc'        => '',
			'aria_hidden' => true, // Hide from screen readers.
			'fallback'    => false,
		);

		// Parse args.
		$args = wp_parse_args( $args, $defaults );

		$icon_slug = sanitize_key( $args['icon'] );
		$view_box  = $this->get_svg_icon_view_box( $icon_slug );

		static $instance = 0;
		++$instance;
		$id_suffix = $icon_slug . '-' . $instance;

		$has_label = ! empty( $args['title'] ) || ! empty( $args['desc'] );
		$title_id  = ! empty( $args['title'] ) ? 'conjure-icon-title-' . $id_suffix : '';
		$desc_id   = ! empty( $args['desc'] ) ? 'conjure-icon-desc-' . $id_suffix : '';
		$labelled  = array_filter( array( $title_id, $desc_id ) );

		// Decorative icons stay hidden; labelled icons expose their title/desc.
		$aria_hidden     = ( ! $has_label && true === $args['aria_hidden'] ) ? ' aria-hidden="true"' : '';
		$aria_labelledby = $labelled ? ' aria-labelledby="' . esc_attr( implode( ' ', $labelled ) ) . '"' : '';
		$role            = $has_label ? ' role="img"' : '';

		// Begin SVG markup.
		$svg = '<svg class="icon icon--' . esc_attr( $icon_slug ) . '" viewBox="' . esc_attr( $view_box ) . '"' . $aria_hidden . $aria_labelledby . $role . '>';

		// If there is a title, display it.
		if ( $args['title'] ) {
			$svg .= '<title id="' . esc_attr( $title_id ) . '">' . esc_html( $args['title'] ) . '</title>';
		}

		// If there is a description, display it.
		if ( $args['desc'] ) {
			$svg .= '<desc id="' . esc_attr( $desc_id ) . '">' . esc_html( $args['desc'] ) . '</desc>';
		}

		$icon_ref = '#icon-' . $icon_slug;
		$svg     .= '<use href="' . esc_attr( $icon_ref ) . '" xlink:href="' . esc_attr( $icon_ref ) . '"></use>';

		// Add some markup to use as a fallback for browsers that do not support SVGs.
		if ( $args['fallback'] ) {
			$svg .= '<span class="svg-fallback icon--' . esc_attr( $args['icon'] ) . '"></span>';
		}

		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * ViewBox dimensions for wizard step icons in sprite.svg.
	 *
	 * @param string $icon Icon slug.
	 * @return string
	 */
	private function get_svg_icon_view_box( $icon ) {
		$view_boxes = array(
			'welcome'   => '0 0 166 105',
			'done'      => '0 0 177 107',
			'plugins'   => '0 0 179 95',
			'license'   => '0 0 168 104',
			'content'   => '0 0 175 110',
			'child'     => '0 0 199 100',
			'help'      => '0 0 100 100',
			'downarrow' => '0 0 24 24',
		);

		return isset( $view_boxes[ $icon ] ) ? $view_boxes[ $icon ] : '0 0 100 100';
	}

	/**
	 * Allowed HTML for sprites.
	 *
	 * @return array
	 */
	public function svg_allowed_html() {

		$array = array(
			'svg'   => array(
				'class'           => array(),
				'viewBox'         => array(),
				'aria-hidden'     => array(),
				'aria-labelledby' => array(),
				'role'            => array(),
			),
			'title' => array(
				'id' => array(),
			),
			'desc'  => array(
				'id' => array(),
			),
			'use'   => array(
				'href'       => array(),
				'xlink:href' => array(),
			),
		);

		return apply_filters( 'conjure_svg_allowed_html', $array );
	}

	/**
	 * Loading spinner.
	 *
	 * @return string
	 */
	public function loading_spinner() {

		// Define the spinner file.
		$spinner = trailingslashit( $this->conjure->base_path ) . $this->conjure->directory . '/assets/images/spinner.php';

		// Retrieve the spinner.
		$spinner = apply_filters( 'conjure_loading_spinner', $spinner );

		if ( ! file_exists( $spinner ) ) {
			return '';
		}

		ob_start();
		include $spinner;

		return (string) ob_get_clean();
	}

	/**
	 * Allowed HTML for the loading spinner.
	 *
	 * @return array
	 */
	public function loading_spinner_allowed_html() {

		$array = array(
			'span'   => array(
				'class'       => array(),
				'aria-hidden' => array(),
			),
			'div'    => array(
				'class' => array(),
			),
			'svg'    => array(
				'class'     => array(),
				'viewbox'   => array(),
				'viewBox'   => array(),
				'focusable' => array(),
			),
			'circle' => array(
				'class'             => array(),
				'cx'                => array(),
				'cy'                => array(),
				'r'                 => array(),
				'fill'              => array(),
				'stroke-width'      => array(),
				'stroke-miterlimit' => array(),
			),
			'cite'   => array(
				'class' => array(),
			),
		);

		return apply_filters( 'conjure_loading_spinner_allowed_html', $array );
	}
}

