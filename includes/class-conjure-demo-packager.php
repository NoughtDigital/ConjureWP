<?php
/**
 * Demo packager — export a Conjure-compatible demo pack from the current site.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds demo packages for theme developers.
 */
class Conjure_Demo_Packager {

	/**
	 * Export a demo pack to a directory.
	 *
	 * @param string $destination Absolute directory path.
	 * @param array  $args        Optional args (name, include_connectors).
	 * @return array|WP_Error Pack manifest or error.
	 */
	public static function export( $destination, $args = array() ) {
		if ( ! current_user_can( 'manage_options' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return new WP_Error( 'conjure_packager_forbidden', __( 'Permission denied.', 'conjurewp' ) );
		}

		$destination = trailingslashit( $destination );
		if ( ! wp_mkdir_p( $destination ) ) {
			return new WP_Error( 'conjure_packager_mkdir', __( 'Unable to create destination directory.', 'conjurewp' ) );
		}

		$args = wp_parse_args(
			$args,
			array(
				'name'               => get_bloginfo( 'name' ) . ' Demo',
				'include_connectors' => true,
				'include_customizer' => true,
				'include_widgets'    => true,
			)
		);

		$manifest = array(
			'format'           => 'conjure-demo-pack',
			'version'          => '1.0',
			'exported'         => gmdate( 'c' ),
			'import_file_name' => sanitize_text_field( $args['name'] ),
			'files'            => array(),
		);

		$content_file = $destination . 'content.xml';
		$content      = self::export_wxr();
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		self::write_file( $content_file, $content );
		$manifest['files']['content']  = 'content.xml';
		$manifest['local_import_file'] = 'content.xml';

		if ( ! empty( $args['include_widgets'] ) ) {
			$widgets = self::export_widgets();
			self::write_file( $destination . 'widgets.json', wp_json_encode( $widgets ) );
			$manifest['files']['widgets']         = 'widgets.json';
			$manifest['local_import_widget_file'] = 'widgets.json';
		}

		if ( ! empty( $args['include_customizer'] ) ) {
			$mods = get_theme_mods();
			self::write_file( $destination . 'customizer.dat', maybe_serialize( array( 'mods' => $mods ? $mods : array() ) ) );
			$manifest['files']['customizer']          = 'customizer.dat';
			$manifest['local_import_customizer_file'] = 'customizer.dat';
		}

		if ( ! empty( $args['include_connectors'] ) && class_exists( 'Conjure_Step_Connector_Manager' ) ) {
			$conjure = function_exists( 'conjurewp_get_conjure' ) ? conjurewp_get_conjure() : null;
			if ( $conjure ) {
				$slug     = $conjure->slug;
				$settings = get_option( 'conjure_' . $slug . '_connector_settings', array() );
				$order    = get_option( 'conjure_' . $slug . '_step_order', array() );
				$pack     = array(
					'connector_settings' => $settings,
					'step_order'         => $order,
				);
				self::write_file( $destination . 'connectors.json', wp_json_encode( $pack ) );
				$manifest['files']['connectors'] = 'connectors.json';
			}
		}

		$plugins_json = self::export_plugins_json();
		if ( ! empty( $plugins_json ) ) {
			self::write_file( $destination . 'plugins.json', wp_json_encode( $plugins_json ) );
			$manifest['files']['plugins'] = 'plugins.json';
		}

		self::write_file( $destination . 'manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT ) );

		/**
		 * Fires after a demo pack is exported.
		 *
		 * @param string $destination Destination path.
		 * @param array  $manifest    Manifest.
		 */
		do_action( 'conjure_demo_pack_exported', $destination, $manifest );

		return $manifest;
	}

	/**
	 * Minimal WXR export of published content.
	 *
	 * @return string|WP_Error
	 */
	protected static function export_wxr() {
		$posts = get_posts(
			array(
				'post_type'      => array( 'post', 'page', 'product', 'attachment' ),
				'post_status'    => array( 'publish', 'inherit' ),
				'posts_per_page' => 500,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$wxr  = '<?xml version="1.0" encoding="UTF-8" ?>' . "\n";
		$wxr .= '<!-- ConjureWP demo pack WXR subset -->' . "\n";
		$wxr .= '<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">' . "\n";
		$wxr .= '<channel>' . "\n";
		$wxr .= '<title>' . esc_html( get_bloginfo( 'name' ) ) . '</title>' . "\n";
		$wxr .= '<wp:wxr_version>1.2</wp:wxr_version>' . "\n";

		foreach ( $posts as $post ) {
			$wxr .= "<item>\n";
			$wxr .= '<title>' . esc_html( $post->post_title ) . "</title>\n";
			$wxr .= '<dc:creator><![CDATA[' . esc_html( get_the_author_meta( 'login', $post->post_author ) ) . "]]></dc:creator>\n";
			$wxr .= '<content:encoded><![CDATA[' . $post->post_content . "]]></content:encoded>\n";
			$wxr .= '<wp:post_id>' . (int) $post->ID . "</wp:post_id>\n";
			$wxr .= '<wp:post_date>' . esc_html( $post->post_date ) . "</wp:post_date>\n";
			$wxr .= '<wp:post_date_gmt>' . esc_html( $post->post_date_gmt ) . "</wp:post_date_gmt>\n";
			$wxr .= '<wp:comment_status>' . esc_html( $post->comment_status ) . "</wp:comment_status>\n";
			$wxr .= '<wp:ping_status>' . esc_html( $post->ping_status ) . "</wp:ping_status>\n";
			$wxr .= '<wp:post_name>' . esc_html( $post->post_name ) . "</wp:post_name>\n";
			$wxr .= '<wp:status>' . esc_html( $post->post_status ) . "</wp:status>\n";
			$wxr .= '<wp:post_parent>' . (int) $post->post_parent . "</wp:post_parent>\n";
			$wxr .= '<wp:menu_order>' . (int) $post->menu_order . "</wp:menu_order>\n";
			$wxr .= '<wp:post_type>' . esc_html( $post->post_type ) . "</wp:post_type>\n";
			$wxr .= '<wp:post_password>' . esc_html( $post->post_password ) . "</wp:post_password>\n";
			$wxr .= '<wp:is_sticky>0</wp:is_sticky>' . "\n";
			$wxr .= "</item>\n";
		}

		$wxr .= "</channel>\n</rss>\n";
		return $wxr;
	}

	/**
	 * Export sidebars widgets option structure.
	 *
	 * @return array
	 */
	protected static function export_widgets() {
		return array(
			'sidebars' => get_option( 'sidebars_widgets', array() ),
			'exported' => time(),
		);
	}

	/**
	 * Build a plugins.json-style list from active plugins.
	 *
	 * @return array
	 */
	protected static function export_plugins_json() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		$all    = get_plugins();
		$out    = array( 'plugins' => array() );

		foreach ( $active as $file ) {
			if ( ! isset( $all[ $file ] ) ) {
				continue;
			}
			$slug = dirname( $file );
			if ( '.' === $slug ) {
				$slug = basename( $file, '.php' );
			}
			$out['plugins'][] = array(
				'name'   => $all[ $file ]['Name'],
				'slug'   => $slug,
				'source' => 'wordpress.org',
			);
		}

		return $out;
	}

	/**
	 * Write a file safely.
	 *
	 * @param string $path Path.
	 * @param string $data Data.
	 * @return bool
	 */
	protected static function write_file( $path, $data ) {
		return false !== file_put_contents( $path, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}
