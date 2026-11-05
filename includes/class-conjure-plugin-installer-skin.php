<?php
/**
 * Silent plugin upgrader skin.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_Upgrader_Skin' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
}

if ( ! class_exists( 'Conjure_Plugin_Installer_Skin', false ) ) {
	/**
	 * Custom upgrader skin to suppress output during plugin installation.
	 */
	class Conjure_Plugin_Installer_Skin extends WP_Upgrader_Skin {

		/**
		 * Suppress header output.
		 *
		 * @return void
		 */
		public function header() {
			// Silent installation.
		}

		/**
		 * Suppress footer output.
		 *
		 * @return void
		 */
		public function footer() {
			// Silent installation.
		}

		/**
		 * Suppress feedback messages.
		 *
		 * @param string $feedback Message to display.
		 * @param mixed  ...$args  Additional feedback arguments.
		 * @return void
		 */
		public function feedback( $feedback, ...$args ) {
			// Silent installation.
		}

		/**
		 * Suppress error output.
		 *
		 * @param string|WP_Error $errors Errors to display.
		 * @return void
		 */
		public function error( $errors ) {
			// Errors are handled by the installer class.
		}
	}
}
