<?php
/**
 * Push Conjure connector wizard choices into third-party plugin settings.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native settings synchronisation for step connectors.
 */
class Conjure_Connector_Native_Sync {

	/**
	 * Option key for the last sync verification report.
	 */
	const REPORT_OPTION = 'conjure_connector_sync_reports';

	/**
	 * Connectors with a sync implementation.
	 *
	 * @var array<string,string>
	 */
	protected static $handlers = array(
		'yoast-seo'       => 'sync_yoast_seo',
		'rank-math'       => 'sync_rank_math',
		'acf'             => 'sync_acf',
		'jetpack'         => 'sync_jetpack',
		'wp-rocket'       => 'sync_wp_rocket',
		'wordfence'       => 'sync_wordfence',
		'litespeed-cache' => 'sync_litespeed_cache',
		'wpforms'         => 'sync_wpforms',
		'whippet'         => 'sync_whippet',
		'elementor'       => 'sync_elementor',
		'gravity-forms'   => 'sync_gravity_forms',
		'contact-form-7'  => 'sync_contact_form_7',
		'woocommerce'     => 'sync_woocommerce',
		'bricks'          => 'sync_bricks',
		'gutenberg'       => 'sync_gutenberg',
	);

	/**
	 * Whether sync is registered for a connector.
	 *
	 * @param string $connector_id Connector id.
	 * @return bool
	 */
	public static function supports( $connector_id ) {
		return isset( self::$handlers[ sanitize_key( $connector_id ) ] );
	}

	/**
	 * Apply native sync for a connector after wizard submission.
	 *
	 * @param string $connector_id  Connector id.
	 * @param array  $enabled_keys  Enabled feature keys.
	 * @return bool True when a handler ran.
	 */
	public static function apply( $connector_id, $enabled_keys = array() ) {
		$connector_id = sanitize_key( $connector_id );

		if ( ! isset( self::$handlers[ $connector_id ] ) ) {
			return false;
		}

		$method = self::$handlers[ $connector_id ];

		if ( ! method_exists( __CLASS__, $method ) ) {
			return false;
		}

		self::$method( $enabled_keys );

		$report = self::verify( $connector_id );
		self::store_report( $connector_id, $report );

		if ( class_exists( 'Conjure_Logger' ) || function_exists( 'conjurewp_log' ) ) {
			do_action( 'conjure_connector_sync_logged', $connector_id, $report );
		}

		/**
		 * Fires after Conjure syncs wizard settings to a third-party plugin.
		 *
		 * @param string $connector_id Connector id.
		 * @param array  $enabled_keys Enabled feature keys.
		 */
		do_action( 'conjure_connector_native_synced', $connector_id, $enabled_keys );

		return true;
	}

	/**
	 * Field registry: syncable, manual, or handle_step (written in connector).
	 *
	 * @param string $connector_id Connector id.
	 * @return array<int,array{key:string,status:string,label:string}>
	 */
	public static function get_field_registry( $connector_id ) {
		$connector_id = sanitize_key( $connector_id );
		$registry     = array();

		switch ( $connector_id ) {
			case 'yoast-seo':
				$registry = array(
					array(
						'key'    => 'conjure_yoast_title_separator',
						'status' => 'syncable',
						'label'  => 'Title separator',
					),
					array(
						'key'    => 'conjure_yoast_post_title_template',
						'status' => 'syncable',
						'label'  => 'Post title template',
					),
					array(
						'key'    => 'conjure_yoast_page_title_template',
						'status' => 'syncable',
						'label'  => 'Page title template',
					),
					array(
						'key'    => 'conjure_yoast_strip_category_base',
						'status' => 'syncable',
						'label'  => 'Strip category base',
					),
					array(
						'key'    => 'conjure_yoast_noindex_author_archives',
						'status' => 'syncable',
						'label'  => 'Noindex author archives',
					),
					array(
						'key'    => 'conjure_yoast_noindex_date_archives',
						'status' => 'syncable',
						'label'  => 'Noindex date archives',
					),
					array(
						'key'    => 'conjure_yoast_noindex_format_archives',
						'status' => 'syncable',
						'label'  => 'Noindex format archives',
					),
					array(
						'key'    => 'conjure_yoast_noindex_tags',
						'status' => 'syncable',
						'label'  => 'Noindex tags',
					),
					array(
						'key'    => 'conjure_yoast_enable_sitemap',
						'status' => 'syncable',
						'label'  => 'XML sitemap',
					),
					array(
						'key'    => 'conjure_yoast_sitemap_include_images',
						'status' => 'syncable',
						'label'  => 'Sitemap images',
					),
					array(
						'key'    => 'conjure_yoast_sitemap_entries_per_page',
						'status' => 'syncable',
						'label'  => 'Sitemap entries per page',
					),
					array(
						'key'    => 'conjure_yoast_enable_opengraph',
						'status' => 'syncable',
						'label'  => 'Open Graph',
					),
					array(
						'key'    => 'conjure_yoast_enable_twitter_cards',
						'status' => 'syncable',
						'label'  => 'Twitter cards',
					),
					array(
						'key'    => 'conjure_yoast_facebook_url',
						'status' => 'syncable',
						'label'  => 'Facebook URL',
					),
					array(
						'key'    => 'conjure_yoast_twitter_username',
						'status' => 'syncable',
						'label'  => 'Twitter username',
					),
					array(
						'key'    => 'conjure_yoast_enable_breadcrumbs',
						'status' => 'syncable',
						'label'  => 'Breadcrumbs',
					),
					array(
						'key'    => 'conjure_yoast_breadcrumb_separator',
						'status' => 'syncable',
						'label'  => 'Breadcrumb separator',
					),
					array(
						'key'    => 'conjure_yoast_breadcrumb_show_home',
						'status' => 'syncable',
						'label'  => 'Breadcrumb home crumb',
					),
				);
				break;

			case 'rank-math':
				$registry = array(
					array(
						'key'    => 'conjure_rm_title_separator',
						'status' => 'syncable',
						'label'  => 'Title separator',
					),
					array(
						'key'    => 'conjure_rm_post_title_pattern',
						'status' => 'syncable',
						'label'  => 'Post title pattern',
					),
					array(
						'key'    => 'conjure_rm_page_title_pattern',
						'status' => 'syncable',
						'label'  => 'Page title pattern',
					),
					array(
						'key'    => 'conjure_rm_enable_sitemap',
						'status' => 'syncable',
						'label'  => 'Sitemap',
					),
					array(
						'key'    => 'conjure_rm_sitemap_include_images',
						'status' => 'syncable',
						'label'  => 'Sitemap images',
					),
					array(
						'key'    => 'conjure_rm_sitemap_ping_search_engines',
						'status' => 'syncable',
						'label'  => 'Ping search engines',
					),
					array(
						'key'    => 'conjure_rm_default_schema_type',
						'status' => 'syncable',
						'label'  => 'Default schema type',
					),
					array(
						'key'    => 'conjure_rm_enable_schema_for_pages',
						'status' => 'syncable',
						'label'  => 'Schema for pages',
					),
					array(
						'key'    => 'conjure_rm_noindex_empty_taxonomies',
						'status' => 'syncable',
						'label'  => 'Noindex empty taxonomies',
					),
					array(
						'key'    => 'conjure_rm_enable_opengraph',
						'status' => 'syncable',
						'label'  => 'Open Graph',
					),
					array(
						'key'    => 'conjure_rm_enable_twitter_cards',
						'status' => 'syncable',
						'label'  => 'Twitter cards',
					),
					array(
						'key'    => 'conjure_rm_twitter_card_type',
						'status' => 'syncable',
						'label'  => 'Twitter card type',
					),
					array(
						'key'    => 'conjure_rm_connect_search_console',
						'status' => 'manual',
						'label'  => 'Google Search Console (OAuth)',
					),
					array(
						'key'    => 'conjure_rm_search_console_property',
						'status' => 'manual',
						'label'  => 'Search Console property',
					),
				);
				break;

			case 'jetpack':
				$registry = array(
					array(
						'key'    => 'conjure_jetpack_enable_stats',
						'status' => 'syncable',
						'label'  => 'Stats',
					),
					array(
						'key'    => 'conjure_jetpack_enable_related_posts',
						'status' => 'syncable',
						'label'  => 'Related posts',
					),
					array(
						'key'    => 'conjure_jetpack_brute_force_protection',
						'status' => 'syncable',
						'label'  => 'Protect',
					),
					array(
						'key'    => 'conjure_jetpack_enable_photon',
						'status' => 'syncable',
						'label'  => 'Photon',
					),
					array(
						'key'    => 'conjure_jetpack_enable_sso',
						'status' => 'syncable',
						'label'  => 'SSO',
					),
					array(
						'key'    => 'conjure_jetpack_downtime_monitoring',
						'status' => 'syncable',
						'label'  => 'Downtime monitor',
					),
					array(
						'key'    => 'conjure_jetpack_spam_filtering',
						'status' => 'syncable',
						'label'  => 'Anti-spam',
					),
					array(
						'key'    => 'conjure_jetpack_enable_search',
						'status' => 'syncable',
						'label'  => 'Search',
					),
					array(
						'key'    => 'conjure_jetpack_lazy_images',
						'status' => 'syncable',
						'label'  => 'Lazy images',
					),
					array(
						'key'    => 'conjure_jetpack_enable_static_cdn',
						'status' => 'syncable',
						'label'  => 'Static CDN',
					),
					array(
						'key'    => 'conjure_jetpack_hide_stats_smiley',
						'status' => 'syncable',
						'label'  => 'Hide stats smiley',
					),
					array(
						'key'    => 'conjure_jetpack_connect_wpcom',
						'status' => 'manual',
						'label'  => 'WordPress.com connection',
					),
					array(
						'key'    => 'conjure_jetpack_enable_backups',
						'status' => 'manual',
						'label'  => 'Backups (plan required)',
					),
					array(
						'key'    => 'conjure_jetpack_backup_real_time',
						'status' => 'manual',
						'label'  => 'Real-time backups',
					),
					array(
						'key'    => 'conjure_jetpack_enable_restore',
						'status' => 'manual',
						'label'  => 'Restore',
					),
					array(
						'key'    => 'conjure_jetpack_enable_manage',
						'status' => 'manual',
						'label'  => 'Manage via WordPress.com',
					),
					array(
						'key'    => 'conjure_jetpack_secure_auth',
						'status' => 'manual',
						'label'  => 'Secure sign-on extras',
					),
				);
				break;

			case 'wordfence':
				$registry = array(
					array(
						'key'    => 'conjure_wf_enable_firewall',
						'status' => 'syncable',
						'label'  => 'Firewall',
					),
					array(
						'key'    => 'conjure_wf_auto_update_firewall_rules',
						'status' => 'syncable',
						'label'  => 'Auto-update firewall rules',
					),
					array(
						'key'    => 'conjure_wf_enable_rate_limiting',
						'status' => 'syncable',
						'label'  => 'Rate limiting',
					),
					array(
						'key'    => 'conjure_wf_block_fake_crawlers',
						'status' => 'syncable',
						'label'  => 'Block fake crawlers',
					),
					array(
						'key'    => 'conjure_wf_enforce_strong_passwords',
						'status' => 'syncable',
						'label'  => 'Strong passwords',
					),
					array(
						'key'    => 'conjure_wf_disable_xml_rpc',
						'status' => 'syncable',
						'label'  => 'Disable XML-RPC',
					),
					array(
						'key'    => 'conjure_wf_mask_login_errors',
						'status' => 'syncable',
						'label'  => 'Mask login errors',
					),
					array(
						'key'    => 'conjure_wf_enable_auto_scan',
						'status' => 'syncable',
						'label'  => 'Auto scan',
					),
					array(
						'key'    => 'conjure_wf_scan_core_files',
						'status' => 'syncable',
						'label'  => 'Scan core files',
					),
					array(
						'key'    => 'conjure_wf_scan_themes',
						'status' => 'syncable',
						'label'  => 'Scan themes',
					),
					array(
						'key'    => 'conjure_wf_scan_plugins',
						'status' => 'syncable',
						'label'  => 'Scan plugins',
					),
					array(
						'key'    => 'conjure_wf_alert_email',
						'status' => 'syncable',
						'label'  => 'Alert email',
					),
					array(
						'key'    => 'conjure_wf_alert_on_critical',
						'status' => 'syncable',
						'label'  => 'Alert on critical',
					),
					array(
						'key'    => 'conjure_wf_alert_on_warnings',
						'status' => 'syncable',
						'label'  => 'Alert on warnings',
					),
					array(
						'key'    => 'conjure_wf_alert_on_block',
						'status' => 'syncable',
						'label'  => 'Alert on block',
					),
					array(
						'key'    => 'conjure_wf_max_login_failures',
						'status' => 'syncable',
						'label'  => 'Max login failures',
					),
					array(
						'key'    => 'conjure_wf_lockout_duration',
						'status' => 'syncable',
						'label'  => 'Lockout duration',
					),
					array(
						'key'    => 'conjure_wf_count_failures_period',
						'status' => 'syncable',
						'label'  => 'Failure count period',
					),
					array(
						'key'    => 'conjure_wf_immediately_block_invalid_users',
						'status' => 'syncable',
						'label'  => 'Block invalid usernames',
					),
					array(
						'key'    => 'conjure_wf_enable_2fa',
						'status' => 'manual',
						'label'  => 'Two-factor authentication',
					),
				);
				break;

			case 'wp-rocket':
				$registry = array(
					array(
						'key'    => 'conjure_wprocket_enable_page_cache',
						'status' => 'syncable',
						'label'  => 'Page cache',
					),
					array(
						'key'    => 'conjure_wprocket_enable_mobile_cache',
						'status' => 'syncable',
						'label'  => 'Mobile cache',
					),
					array(
						'key'    => 'conjure_wprocket_cache_logged_in',
						'status' => 'syncable',
						'label'  => 'Cache logged-in users',
					),
					array(
						'key'    => 'conjure_wprocket_minify_css',
						'status' => 'syncable',
						'label'  => 'Minify CSS',
					),
					array(
						'key'    => 'conjure_wprocket_minify_js',
						'status' => 'syncable',
						'label'  => 'Minify JS',
					),
					array(
						'key'    => 'conjure_wprocket_combine_css',
						'status' => 'syncable',
						'label'  => 'Combine CSS',
					),
					array(
						'key'    => 'conjure_wprocket_combine_js',
						'status' => 'syncable',
						'label'  => 'Combine JS',
					),
					array(
						'key'    => 'conjure_wprocket_defer_js',
						'status' => 'syncable',
						'label'  => 'Defer JS',
					),
					array(
						'key'    => 'conjure_wprocket_delay_js',
						'status' => 'syncable',
						'label'  => 'Delay JS',
					),
					array(
						'key'    => 'conjure_wprocket_lazy_images',
						'status' => 'syncable',
						'label'  => 'Lazy images',
					),
					array(
						'key'    => 'conjure_wprocket_lazy_iframes',
						'status' => 'syncable',
						'label'  => 'Lazy iframes',
					),
					array(
						'key'    => 'conjure_wprocket_lazy_css_bg',
						'status' => 'syncable',
						'label'  => 'Lazy CSS backgrounds',
					),
					array(
						'key'    => 'conjure_wprocket_enable_preload',
						'status' => 'syncable',
						'label'  => 'Preload',
					),
					array(
						'key'    => 'conjure_wprocket_preload_links',
						'status' => 'syncable',
						'label'  => 'Preload links',
					),
					array(
						'key'    => 'conjure_wprocket_preload_fonts',
						'status' => 'syncable',
						'label'  => 'Preload fonts',
					),
					array(
						'key'    => 'conjure_wprocket_enable_cdn',
						'status' => 'syncable',
						'label'  => 'CDN',
					),
					array(
						'key'    => 'conjure_wprocket_cdn_url',
						'status' => 'syncable',
						'label'  => 'CDN URL',
					),
				);
				break;

			case 'litespeed-cache':
				$registry = array(
					array(
						'key'    => 'conjure_lscache_enable_cache',
						'status' => 'syncable',
						'label'  => 'Page cache',
					),
					array(
						'key'    => 'conjure_lscache_cache_mobile',
						'status' => 'syncable',
						'label'  => 'Mobile cache',
					),
					array(
						'key'    => 'conjure_lscache_cache_logged_in',
						'status' => 'syncable',
						'label'  => 'Cache logged-in',
					),
					array(
						'key'    => 'conjure_lscache_cache_favicon',
						'status' => 'syncable',
						'label'  => 'Cache favicon',
					),
					array(
						'key'    => 'conjure_lscache_optimise_images',
						'status' => 'syncable',
						'label'  => 'Image optimisation',
					),
					array(
						'key'    => 'conjure_lscache_webp_conversion',
						'status' => 'syncable',
						'label'  => 'WebP',
					),
					array(
						'key'    => 'conjure_lscache_lazy_load_images',
						'status' => 'syncable',
						'label'  => 'Lazy load images',
					),
					array(
						'key'    => 'conjure_lscache_responsive_placeholders',
						'status' => 'syncable',
						'label'  => 'Responsive placeholders',
					),
					array(
						'key'    => 'conjure_lscache_enable_object_cache',
						'status' => 'syncable',
						'label'  => 'Object cache',
					),
					array(
						'key'    => 'conjure_lscache_object_cache_ttl',
						'status' => 'syncable',
						'label'  => 'Object cache TTL',
					),
					array(
						'key'    => 'conjure_lscache_enable_cdn',
						'status' => 'syncable',
						'label'  => 'CDN',
					),
					array(
						'key'    => 'conjure_lscache_cdn_url',
						'status' => 'syncable',
						'label'  => 'CDN URL',
					),
					array(
						'key'    => 'conjure_lscache_cdn_include_images',
						'status' => 'syncable',
						'label'  => 'CDN images',
					),
					array(
						'key'    => 'conjure_lscache_cdn_include_css',
						'status' => 'syncable',
						'label'  => 'CDN CSS',
					),
					array(
						'key'    => 'conjure_lscache_cdn_include_js',
						'status' => 'syncable',
						'label'  => 'CDN JS',
					),
					array(
						'key'    => 'conjure_lscache_enable_quic_cloud',
						'status' => 'manual',
						'label'  => 'QUIC.cloud account',
					),
					array(
						'key'    => 'conjure_lscache_quic_cloud_email',
						'status' => 'manual',
						'label'  => 'QUIC.cloud email',
					),
					array(
						'key'    => 'conjure_lscache_quic_cloud_cdn',
						'status' => 'manual',
						'label'  => 'QUIC.cloud CDN',
					),
				);
				break;

			case 'wpforms':
				$registry = array(
					array(
						'key'    => 'conjure_wpforms_notification_email',
						'status' => 'syncable',
						'label'  => 'Notification email',
					),
					array(
						'key'    => 'conjure_wpforms_notification_from_name',
						'status' => 'syncable',
						'label'  => 'From name',
					),
					array(
						'key'    => 'conjure_wpforms_notification_subject',
						'status' => 'syncable',
						'label'  => 'Subject',
					),
					array(
						'key'    => 'conjure_wpforms_enable_anti_spam',
						'status' => 'syncable',
						'label'  => 'Anti-spam / GDPR',
					),
					array(
						'key'    => 'conjure_wpforms_enable_honeypot',
						'status' => 'syncable',
						'label'  => 'Honeypot',
					),
					array(
						'key'    => 'conjure_wpforms_enable_akismet',
						'status' => 'syncable',
						'label'  => 'Akismet',
					),
					array(
						'key'    => 'conjure_wpforms_store_spam_entries',
						'status' => 'syncable',
						'label'  => 'Store spam entries',
					),
					array(
						'key'    => 'conjure_wpforms_confirmation_type',
						'status' => 'syncable',
						'label'  => 'Confirmation type',
					),
					array(
						'key'    => 'conjure_wpforms_confirmation_message',
						'status' => 'syncable',
						'label'  => 'Confirmation message',
					),
					array(
						'key'    => 'conjure_wpforms_create_contact_form',
						'status' => 'handle_step',
						'label'  => 'Create contact form',
					),
					array(
						'key'    => 'conjure_wpforms_smtp_host',
						'status' => 'manual',
						'label'  => 'SMTP host (configure mailer plugin)',
					),
					array(
						'key'    => 'conjure_wpforms_smtp_port',
						'status' => 'manual',
						'label'  => 'SMTP port',
					),
					array(
						'key'    => 'conjure_wpforms_smtp_encryption',
						'status' => 'manual',
						'label'  => 'SMTP encryption',
					),
					array(
						'key'    => 'conjure_wpforms_smtp_username',
						'status' => 'manual',
						'label'  => 'SMTP username',
					),
					array(
						'key'    => 'conjure_wpforms_smtp_auth',
						'status' => 'manual',
						'label'  => 'SMTP auth',
					),
				);
				break;

			case 'whippet':
				$registry = array(
					array(
						'key'    => 'conjure_whippet_enable_asset_unloading',
						'status' => 'syncable',
						'label'  => 'Asset unloading',
					),
					array(
						'key'    => 'conjure_whippet_unload_dashicons',
						'status' => 'syncable',
						'label'  => 'Unload Dashicons',
					),
					array(
						'key'    => 'conjure_whippet_unload_jquery_migrate',
						'status' => 'syncable',
						'label'  => 'Unload jQuery Migrate',
					),
					array(
						'key'    => 'conjure_whippet_unload_gutenberg_css',
						'status' => 'syncable',
						'label'  => 'Unload Gutenberg CSS',
					),
					array(
						'key'    => 'conjure_whippet_disable_emoji_scripts',
						'status' => 'syncable',
						'label'  => 'Disable emoji scripts',
					),
					array(
						'key'    => 'conjure_whippet_disable_emoji_dns_prefetch',
						'status' => 'syncable',
						'label'  => 'Disable emoji DNS prefetch',
					),
					array(
						'key'    => 'conjure_whippet_disable_emoji_tinymce',
						'status' => 'syncable',
						'label'  => 'Disable emoji TinyMCE',
					),
					array(
						'key'    => 'conjure_whippet_disable_embeds',
						'status' => 'syncable',
						'label'  => 'Disable embeds',
					),
					array(
						'key'    => 'conjure_whippet_disable_embed_discover',
						'status' => 'syncable',
						'label'  => 'Disable embed discover',
					),
					array(
						'key'    => 'conjure_whippet_remove_embed_rewrite',
						'status' => 'syncable',
						'label'  => 'Remove embed rewrite',
					),
					array(
						'key'    => 'conjure_whippet_disable_users_endpoint',
						'status' => 'syncable',
						'label'  => 'Disable users endpoint',
					),
					array(
						'key'    => 'conjure_whippet_disable_xmlrpc',
						'status' => 'syncable',
						'label'  => 'Disable XML-RPC',
					),
					array(
						'key'    => 'conjure_whippet_remove_rsd_link',
						'status' => 'syncable',
						'label'  => 'Remove RSD link',
					),
					array(
						'key'    => 'conjure_whippet_remove_wlwmanifest',
						'status' => 'syncable',
						'label'  => 'Remove wlwmanifest',
					),
					array(
						'key'    => 'conjure_whippet_remove_shortlink',
						'status' => 'syncable',
						'label'  => 'Remove shortlink',
					),
					array(
						'key'    => 'conjure_whippet_defer_scripts',
						'status' => 'syncable',
						'label'  => 'Defer scripts',
					),
					array(
						'key'    => 'conjure_whippet_async_scripts',
						'status' => 'syncable',
						'label'  => 'Async scripts',
					),
					array(
						'key'    => 'conjure_whippet_remove_query_strings',
						'status' => 'syncable',
						'label'  => 'Remove query strings',
					),
					array(
						'key'    => 'conjure_whippet_disable_heartbeat',
						'status' => 'syncable',
						'label'  => 'Disable Heartbeat',
					),
					array(
						'key'    => 'conjure_whippet_heartbeat_admin_frequency',
						'status' => 'syncable',
						'label'  => 'Heartbeat frequency',
					),
				);
				break;

			case 'woocommerce':
			case 'bricks':
			case 'elementor':
			case 'acf':
			case 'gutenberg':
			case 'gravity-forms':
			case 'contact-form-7':
				$registry = array(
					array(
						'key'    => '_handle_step',
						'status' => 'handle_step',
						'label'  => __( 'Applied during wizard step', 'conjurewp' ),
					),
				);
				break;
		}

		/**
		 * Filter connector field sync registry.
		 *
		 * @param array  $registry     Field registry.
		 * @param string $connector_id Connector id.
		 */
		return apply_filters( 'conjure_connector_sync_field_registry', $registry, $connector_id );
	}

	/**
	 * Verify sync status for a connector against its field registry.
	 *
	 * @param string $connector_id Connector id.
	 * @return array{connector_id:string,synced:array,manual:array,pending:array,handle_step:array,summary:array}
	 */
	public static function verify( $connector_id ) {
		$connector_id = sanitize_key( $connector_id );
		$registry     = self::get_field_registry( $connector_id );
		$synced       = array();
		$manual       = array();
		$pending      = array();
		$handle_step  = array();

		foreach ( $registry as $field ) {
			$key    = isset( $field['key'] ) ? $field['key'] : '';
			$status = isset( $field['status'] ) ? $field['status'] : '';
			$label  = isset( $field['label'] ) ? $field['label'] : $key;
			$item   = array(
				'key'   => $key,
				'label' => $label,
			);

			if ( 'manual' === $status ) {
				$stored = get_option( $key, null );
				if ( ! empty( $stored ) ) {
					$item['needs_action'] = true;
					$manual[]             = $item;
				}
				continue;
			}

			if ( 'handle_step' === $status ) {
				$handle_step[] = $item;
				continue;
			}

			if ( 'syncable' === $status ) {
				$synced[] = $item;
			}
		}

		$report = array(
			'connector_id' => $connector_id,
			'synced'       => $synced,
			'manual'       => $manual,
			'pending'      => $pending,
			'handle_step'  => $handle_step,
			'summary'      => array(
				'synced_count'      => count( $synced ),
				'manual_count'      => count( $manual ),
				'handle_step_count' => count( $handle_step ),
			),
			'verified_at'  => time(),
		);

		/**
		 * Filter sync verification report.
		 *
		 * @param array  $report       Report payload.
		 * @param string $connector_id Connector id.
		 */
		return apply_filters( 'conjure_connector_sync_verify_report', $report, $connector_id );
	}

	/**
	 * Store a sync report for later display.
	 *
	 * @param string $connector_id Connector id.
	 * @param array  $report       Report payload.
	 * @return void
	 */
	public static function store_report( $connector_id, array $report ) {
		$all = get_option( self::REPORT_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ sanitize_key( $connector_id ) ] = $report;
		update_option( self::REPORT_OPTION, $all, false );
	}

	/**
	 * Get stored sync reports.
	 *
	 * @param string|null $connector_id Optional connector id.
	 * @return array
	 */
	public static function get_reports( $connector_id = null ) {
		$all = get_option( self::REPORT_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		if ( null === $connector_id ) {
			return $all;
		}
		$id = sanitize_key( $connector_id );
		return isset( $all[ $id ] ) ? $all[ $id ] : array();
	}

	/**
	 * Merge values into an option array.
	 *
	 * @param string $option_name Option name.
	 * @param array  $values      Values to merge.
	 * @return void
	 */
	protected static function merge_option_array( $option_name, array $values ) {
		$current = get_option( $option_name, array() );

		if ( ! is_array( $current ) ) {
			$current = array();
		}

		update_option( $option_name, array_merge( $current, $values ) );
	}

	/**
	 * Activate Jetpack modules when available.
	 *
	 * @param array $modules Module slugs.
	 * @return void
	 */
	protected static function activate_jetpack_modules( array $modules ) {
		if ( ! class_exists( 'Jetpack' ) ) {
			return;
		}

		$active = get_option( 'jetpack_active_modules', array() );
		if ( ! is_array( $active ) ) {
			$active = array();
		}

		foreach ( $modules as $module ) {
			if ( in_array( $module, $active, true ) ) {
				continue;
			}
			if ( method_exists( 'Jetpack', 'activate_module' ) ) {
				Jetpack::activate_module( $module, false, false );
			}
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_yoast_seo( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return;
		}

		$titles = get_option( 'wpseo_titles', array() );
		if ( ! is_array( $titles ) ) {
			$titles = array();
		}

		$separator = get_option( 'conjure_yoast_title_separator', '' );
		if ( '' !== $separator ) {
			$titles['separator'] = $separator;
		}

		$post_template = get_option( 'conjure_yoast_post_title_template', '' );
		if ( '' !== $post_template ) {
			$titles['title-post'] = $post_template;
		}

		$page_template = get_option( 'conjure_yoast_page_title_template', '' );
		if ( '' !== $page_template ) {
			$titles['title-page'] = $page_template;
		}

		if ( get_option( 'conjure_yoast_strip_category_base' ) ) {
			$titles['stripcategorybase'] = true;
		}

		$noindex_map = array(
			'conjure_yoast_noindex_author_archives' => 'noindex-author-wpseo',
			'conjure_yoast_noindex_date_archives'   => 'noindex-archive-wpseo',
			'conjure_yoast_noindex_format_archives' => 'noindex-format',
			'conjure_yoast_noindex_tags'            => 'noindex-tax-post_tag',
		);

		foreach ( $noindex_map as $conjure_key => $yoast_key ) {
			if ( get_option( $conjure_key ) ) {
				$titles[ $yoast_key ] = true;
			}
		}

		update_option( 'wpseo_titles', $titles );

		$xml = get_option( 'wpseo_xml', array() );
		if ( ! is_array( $xml ) ) {
			$xml = array();
		}
		$xml['enable_xml_sitemap'] = get_option( 'conjure_yoast_enable_sitemap' ) ? true : false;
		$xml['entries-per-page']   = absint( get_option( 'conjure_yoast_sitemap_entries_per_page', 1000 ) );
		if ( get_option( 'conjure_yoast_sitemap_include_images' ) ) {
			$xml['enable_xml_sitemap_images'] = true;
		}
		update_option( 'wpseo_xml', $xml );

		$social = get_option( 'wpseo_social', array() );
		if ( ! is_array( $social ) ) {
			$social = array();
		}
		$social['opengraph']     = get_option( 'conjure_yoast_enable_opengraph' ) ? true : false;
		$social['twitter']       = get_option( 'conjure_yoast_enable_twitter_cards' ) ? true : false;
		$social['facebook_site'] = get_option( 'conjure_yoast_facebook_url', '' );
		$social['twitter_site']  = get_option( 'conjure_yoast_twitter_username', '' );
		update_option( 'wpseo_social', $social );

		$intern = get_option( 'wpseo_internallinks', array() );
		if ( ! is_array( $intern ) ) {
			$intern = array();
		}
		$intern['breadcrumbs-enable'] = get_option( 'conjure_yoast_enable_breadcrumbs' ) ? true : false;
		$sep                          = get_option( 'conjure_yoast_breadcrumb_separator', '' );
		if ( '' !== $sep ) {
			$intern['breadcrumbs-sep'] = $sep;
		}
		$intern['breadcrumbs-home'] = get_option( 'conjure_yoast_breadcrumb_show_home' ) ? true : false;
		update_option( 'wpseo_internallinks', $intern );
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_rank_math( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'RankMath' ) ) {
			return;
		}

		$titles = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $titles ) ) {
			$titles = array();
		}

		$separator = get_option( 'conjure_rm_title_separator', '' );
		if ( '' !== $separator ) {
			$titles['title_separator'] = $separator;
		}

		$post_pattern = get_option( 'conjure_rm_post_title_pattern', '' );
		if ( '' !== $post_pattern ) {
			$titles['pt_post_title'] = $post_pattern;
			$titles['title_post']    = $post_pattern;
		}

		$page_pattern = get_option( 'conjure_rm_page_title_pattern', '' );
		if ( '' !== $page_pattern ) {
			$titles['pt_page_title'] = $page_pattern;
			$titles['title_page']    = $page_pattern;
		}

		if ( get_option( 'conjure_rm_noindex_empty_taxonomies' ) ) {
			$titles['noindex_empty_taxonomies'] = 'on';
		}

		$schema = get_option( 'conjure_rm_default_schema_type', '' );
		if ( $schema ) {
			$titles['schema_type'] = $schema;
		}
		if ( get_option( 'conjure_rm_enable_schema_for_pages' ) ) {
			$titles['pt_page_default_rich_snippet'] = $schema ? $schema : 'Article';
		}

		update_option( 'rank-math-options-titles', $titles );

		$sitemap = get_option( 'rank-math-options-sitemap', array() );
		if ( ! is_array( $sitemap ) ) {
			$sitemap = array();
		}
		$sitemap['items_per_page']      = 200;
		$sitemap['include_images']      = get_option( 'conjure_rm_sitemap_include_images' ) ? 'on' : 'off';
		$sitemap['ping_search_engines'] = get_option( 'conjure_rm_sitemap_ping_search_engines' ) ? 1 : 0;
		if ( get_option( 'conjure_rm_enable_sitemap' ) ) {
			$sitemap['modules'] = isset( $sitemap['modules'] ) && is_array( $sitemap['modules'] )
				? array_unique( array_merge( $sitemap['modules'], array( 'sitemap' ) ) )
				: array( 'sitemap' );
		}
		update_option( 'rank-math-options-sitemap', $sitemap );

		$general = get_option( 'rank-math-options-general', array() );
		if ( ! is_array( $general ) ) {
			$general = array();
		}
		$general['opengraph'] = get_option( 'conjure_rm_enable_opengraph' ) ? true : false;
		$general['twitter']   = get_option( 'conjure_rm_enable_twitter_cards' ) ? true : false;
		$card                 = get_option( 'conjure_rm_twitter_card_type', '' );
		if ( $card ) {
			$general['twitter_card_type'] = $card;
		}
		update_option( 'rank-math-options-general', $general );
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_acf( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'ACF' ) && ! function_exists( 'acf_get_setting' ) ) {
			return;
		}

		$settings = get_option( 'acf_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['show_admin']           = get_option( 'conjure_acf_hide_admin_menu' ) ? false : true;
		$settings['enable_post_types']    = true;
		$settings['enable_options_pages'] = get_option( 'conjure_acf_create_general_options' ) ? true : false;
		$settings['json_save_path']       = function_exists( 'conjurewp_get_acf_json_save_path' )
			? conjurewp_get_acf_json_save_path()
			: 'acf-json';
		$settings['json_load_paths']      = array( $settings['json_save_path'] );

		update_option( 'acf_settings', $settings );

		if ( function_exists( 'acf_update_setting' ) ) {
			if ( get_option( 'conjure_acf_show_in_rest' ) ) {
				acf_update_setting( 'show_in_rest', true );
			}
			$json_path = isset( $settings['json_save_path'] ) ? $settings['json_save_path'] : '';
			if ( $json_path ) {
				acf_update_setting( 'save_json', $json_path );
			}
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_jetpack( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'Jetpack' ) ) {
			return;
		}

		$modules = array();

		$map = array(
			'conjure_jetpack_enable_stats'           => 'stats',
			'conjure_jetpack_enable_related_posts'   => 'related-posts',
			'conjure_jetpack_brute_force_protection' => 'protect',
			'conjure_jetpack_enable_photon'          => 'photon',
			'conjure_jetpack_enable_sso'             => 'sso',
			'conjure_jetpack_downtime_monitoring'    => 'monitor',
			'conjure_jetpack_spam_filtering'         => 'antispam',
			'conjure_jetpack_enable_search'          => 'search',
			'conjure_jetpack_lazy_images'            => 'lazy-images',
			'conjure_jetpack_enable_static_cdn'      => 'photon-cdn',
		);

		foreach ( $map as $option => $module ) {
			if ( get_option( $option ) ) {
				$modules[] = $module;
			}
		}

		self::activate_jetpack_modules( $modules );

		if ( get_option( 'conjure_jetpack_hide_stats_smiley' ) ) {
			update_option( 'stats_options', array_merge( (array) get_option( 'stats_options', array() ), array( 'hide_smile' => 1 ) ) );
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_wp_rocket( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! function_exists( 'conjurewp_is_wp_rocket_active' ) || ! conjurewp_is_wp_rocket_active() ) {
			return;
		}

		$settings = get_option( 'wp_rocket_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		// Page cache is always on when WP Rocket is active; map logged-in separately.
		if ( get_option( 'conjure_wprocket_enable_page_cache' ) ) {
			$settings['manual_preload'] = isset( $settings['manual_preload'] ) ? $settings['manual_preload'] : 1;
		}

		$map = array(
			'conjure_wprocket_enable_mobile_cache' => 'cache_mobile',
			'conjure_wprocket_cache_logged_in'     => 'cache_logged_user',
			'conjure_wprocket_minify_css'          => 'minify_css',
			'conjure_wprocket_minify_js'           => 'minify_js',
			'conjure_wprocket_combine_css'         => 'minify_concatenate_css',
			'conjure_wprocket_combine_js'          => 'minify_concatenate_js',
			'conjure_wprocket_defer_js'            => 'defer_all_js',
			'conjure_wprocket_delay_js'            => 'delay_js',
			'conjure_wprocket_lazy_images'         => 'lazyload',
			'conjure_wprocket_lazy_iframes'        => 'lazyload_iframes',
			'conjure_wprocket_lazy_css_bg'         => 'lazyload_css_bg_img',
			'conjure_wprocket_enable_preload'      => 'manual_preload',
			'conjure_wprocket_preload_links'       => 'preload_links',
			'conjure_wprocket_preload_fonts'       => 'preload_fonts',
			'conjure_wprocket_enable_cdn'          => 'cdn',
		);

		foreach ( $map as $conjure_key => $rocket_key ) {
			if ( get_option( $conjure_key ) ) {
				$settings[ $rocket_key ] = 1;
			}
		}

		$cdn_url = get_option( 'conjure_wprocket_cdn_url', '' );
		if ( $cdn_url ) {
			$settings['cdn_cnames'] = array( $cdn_url );
		}

		update_option( 'wp_rocket_settings', $settings );

		if ( function_exists( 'rocket_generate_config_file' ) ) {
			rocket_generate_config_file();
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_wordfence( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'wfConfig' ) || ! method_exists( 'wfConfig', 'set' ) ) {
			return;
		}

		$bool_map = array(
			'conjure_wf_enable_firewall'                 => 'firewallEnabled',
			'conjure_wf_auto_update_firewall_rules'      => 'autoUpdate',
			'conjure_wf_enable_rate_limiting'            => 'rateLimitEnabled',
			'conjure_wf_block_fake_crawlers'             => 'blockFakeBots',
			'conjure_wf_enforce_strong_passwords'        => 'loginSec_strongPasswds',
			'conjure_wf_disable_xml_rpc'                 => 'disableXMLRPC',
			'conjure_wf_mask_login_errors'               => 'loginSec_maskLoginErrors',
			'conjure_wf_enable_auto_scan'                => 'scheduledScansEnabled',
			'conjure_wf_scan_core_files'                 => 'scansEnabled_core',
			'conjure_wf_scan_themes'                     => 'scansEnabled_themes',
			'conjure_wf_scan_plugins'                    => 'scansEnabled_plugins',
			'conjure_wf_alert_on_critical'               => 'alertOn_critical',
			'conjure_wf_alert_on_warnings'               => 'alertOn_warnings',
			'conjure_wf_alert_on_block'                  => 'alertOn_block',
			'conjure_wf_immediately_block_invalid_users' => 'loginSec_blockInvalidUsername',
		);

		foreach ( $bool_map as $option => $wf_key ) {
			if ( get_option( $option ) ) {
				wfConfig::set( $wf_key, 1 );
			}
		}

		$email = get_option( 'conjure_wf_alert_email', '' );
		if ( $email ) {
			wfConfig::set( 'alertEmails', $email );
		}

		$max_failures = absint( get_option( 'conjure_wf_max_login_failures', 0 ) );
		if ( $max_failures ) {
			wfConfig::set( 'loginSec_maxFailures', $max_failures );
		}

		$lockout = absint( get_option( 'conjure_wf_lockout_duration', 0 ) );
		if ( $lockout ) {
			wfConfig::set( 'loginSec_lockoutMins', $lockout );
		}

		$period = absint( get_option( 'conjure_wf_count_failures_period', 0 ) );
		if ( $period ) {
			wfConfig::set( 'loginSec_countFailMins', $period );
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_litespeed_cache( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'LiteSpeed_Cache' ) && ! defined( 'LSCWP_V' ) ) {
			return;
		}

		$values = array(
			'cache'             => get_option( 'conjure_lscache_enable_cache' ) ? 1 : 0,
			'cache-mobile'      => get_option( 'conjure_lscache_cache_mobile' ) ? 1 : 0,
			'cache-priv'        => get_option( 'conjure_lscache_cache_logged_in' ) ? 1 : 0,
			'cache-favicon'     => get_option( 'conjure_lscache_cache_favicon' ) ? 1 : 0,
			'img_optm'          => get_option( 'conjure_lscache_optimise_images' ) ? 1 : 0,
			'media-webp'        => get_option( 'conjure_lscache_webp_conversion' ) ? 1 : 0,
			'media-lazy'        => get_option( 'conjure_lscache_lazy_load_images' ) ? 1 : 0,
			'media-placeholder' => get_option( 'conjure_lscache_responsive_placeholders' ) ? 1 : 0,
			'object'            => get_option( 'conjure_lscache_enable_object_cache' ) ? 1 : 0,
			'object-life'       => absint( get_option( 'conjure_lscache_object_cache_ttl', 3600 ) ),
			'cdn'               => get_option( 'conjure_lscache_enable_cdn' ) ? 1 : 0,
		);

		$cdn_url = get_option( 'conjure_lscache_cdn_url', '' );
		if ( $cdn_url ) {
			$values['cdn-ori'] = $cdn_url;
		}

		$cdn_includes = array();
		if ( get_option( 'conjure_lscache_cdn_include_images' ) ) {
			$cdn_includes[] = 'image';
		}
		if ( get_option( 'conjure_lscache_cdn_include_css' ) ) {
			$cdn_includes[] = 'css';
		}
		if ( get_option( 'conjure_lscache_cdn_include_js' ) ) {
			$cdn_includes[] = 'js';
		}
		if ( ! empty( $cdn_includes ) ) {
			$values['cdn-inc'] = $cdn_includes;
		}

		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'set' ) ) {
			foreach ( $values as $key => $value ) {
				LiteSpeed_Cache_API::set( $key, $value );
			}
			return;
		}

		self::merge_option_array( 'litespeed-cache-conf', $values );
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_wpforms( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! function_exists( 'conjurewp_is_wpforms_active' ) || ! conjurewp_is_wpforms_active() ) {
			return;
		}

		$settings = get_option( 'wpforms_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$email = get_option( 'conjure_wpforms_notification_email', '' );
		if ( $email ) {
			$settings['email'] = $email;
		}

		$from = get_option( 'conjure_wpforms_notification_from_name', '' );
		if ( $from ) {
			$settings['email-from-name'] = $from;
		}

		$subject = get_option( 'conjure_wpforms_notification_subject', '' );
		if ( $subject ) {
			$settings['email-template'] = $subject;
		}

		$settings['disable-css'] = 0;
		$settings['gdpr']        = get_option( 'conjure_wpforms_enable_anti_spam' ) ? 1 : 0;

		if ( get_option( 'conjure_wpforms_enable_honeypot' ) ) {
			$settings['honeypot'] = 1;
		}
		if ( get_option( 'conjure_wpforms_enable_akismet' ) ) {
			$settings['akismet'] = 1;
		}
		if ( get_option( 'conjure_wpforms_store_spam_entries' ) ) {
			$settings['store-spam-entries'] = 1;
		}

		$confirmation_type = get_option( 'conjure_wpforms_confirmation_type', '' );
		if ( $confirmation_type ) {
			$settings['confirmation_type'] = sanitize_key( $confirmation_type );
		}
		$confirmation_message = get_option( 'conjure_wpforms_confirmation_message', '' );
		if ( $confirmation_message ) {
			$settings['confirmation_message'] = sanitize_textarea_field( $confirmation_message );
		}

		// SMTP credentials are intentionally not written to a mailer — marked manual in registry.
		update_option( 'wpforms_settings', $settings );
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_whippet( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$flags = array(
			'conjure_whippet_enable_asset_unloading'     => 'enable_asset_unloading',
			'conjure_whippet_unload_dashicons'           => 'unload_dashicons',
			'conjure_whippet_unload_jquery_migrate'      => 'unload_jquery_migrate',
			'conjure_whippet_unload_gutenberg_css'       => 'unload_gutenberg_css',
			'conjure_whippet_disable_emoji_scripts'      => 'disable_emojis',
			'conjure_whippet_disable_emoji_dns_prefetch' => 'disable_emoji_dns_prefetch',
			'conjure_whippet_disable_emoji_tinymce'      => 'disable_emoji_tinymce',
			'conjure_whippet_disable_embeds'             => 'disable_embeds',
			'conjure_whippet_disable_embed_discover'     => 'disable_embed_discover',
			'conjure_whippet_remove_embed_rewrite'       => 'remove_embed_rewrite',
			'conjure_whippet_disable_users_endpoint'     => 'disable_users_endpoint',
			'conjure_whippet_disable_xmlrpc'             => 'disable_xmlrpc',
			'conjure_whippet_remove_rsd_link'            => 'remove_rsd_link',
			'conjure_whippet_remove_wlwmanifest'         => 'remove_wlwmanifest',
			'conjure_whippet_remove_shortlink'           => 'remove_shortlink',
			'conjure_whippet_defer_scripts'              => 'defer_scripts',
			'conjure_whippet_async_scripts'              => 'async_scripts',
			'conjure_whippet_remove_query_strings'       => 'remove_query_strings',
			'conjure_whippet_disable_heartbeat'          => 'disable_heartbeat',
		);

		$active = array();
		foreach ( $flags as $conjure_key => $flag ) {
			if ( get_option( $conjure_key ) ) {
				$active[ $flag ] = 1;
			}
		}

		$frequency = get_option( 'conjure_whippet_heartbeat_admin_frequency', '' );
		if ( '' !== $frequency && 'disable' !== $frequency ) {
			$active['heartbeat_admin_frequency'] = absint( $frequency );
		} elseif ( 'disable' === $frequency ) {
			$active['disable_heartbeat'] = 1;
		}

		update_option( 'whippet_optimisations', $active );
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_elementor( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! function_exists( 'conjurewp_is_elementor_active' ) || ! conjurewp_is_elementor_active() ) {
			return;
		}

		if ( get_option( 'conjure_elementor_disable_dashboard_widget' ) ) {
			update_option( 'elementor_disable_dashboard_widgets', array( 'overview' => true ) );
		}

		// Re-apply layout prefs if stored as conjure_* copies.
		$width = get_option( 'conjure_elementor_container_width', '' );
		if ( $width ) {
			update_option( 'elementor_container_width', absint( $width ) );
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_gravity_forms( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! class_exists( 'GFAPI' ) && ! class_exists( 'GFForms' ) ) {
			return;
		}

		// Prefer Gravity Forms settings over overwriting the site admin email.
		$email = get_option( 'conjure_gf_notification_email', '' );
		if ( $email && class_exists( 'GFFormsModel' ) && method_exists( 'GFFormsModel', 'get_form_meta' ) ) {
			update_option( 'conjure_gf_default_notification_email', sanitize_email( $email ) );
		}

		if ( get_option( 'conjure_gf_enable_noconflict' ) ) {
			update_option( 'gform_enable_noconflict', '1' );
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_contact_form_7( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( get_option( 'conjure_cf7_disable_autop' ) ) {
			update_option( 'conjure_cf7_autop_disabled', 1 );
			add_filter( 'wpcf7_autop_or_not', '__return_false' );
		}
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_woocommerce( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		// WooCommerce connector already writes native options during handle_step.
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_bricks( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		// Bricks connector writes bricks_global_settings during handle_step.
	}

	/**
	 * Sync connector settings.
	 *
	 * @param array $enabled_keys Enabled features.
	 * @return void
	 */
	protected static function sync_gutenberg( $enabled_keys ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$features = get_option( 'conjure_gutenberg_editor_features', array() );
		if ( is_array( $features ) && ! empty( $features ) ) {
			update_option( 'core-block-editor-features', $features );
		}
	}

	/**
	 * Run smoke checks: verify expected native option keys exist after sync.
	 *
	 * @param string $connector_id Connector id.
	 * @return array{pass:bool,messages:array}
	 */
	public static function smoke_test( $connector_id ) {
		$connector_id = sanitize_key( $connector_id );
		$meta         = Conjure_Connector_Catalog::get( $connector_id );
		$messages     = array();
		$pass         = true;

		foreach ( $meta['smoke_native_keys'] as $key ) {
			$value = get_option( $key, null );
			if ( null === $value ) {
				$pass       = false;
				$messages[] = sprintf(
					/* translators: %s: option name */
					__( 'Native option "%s" is not set.', 'conjurewp' ),
					$key
				);
			}
		}

		return array(
			'pass'     => $pass,
			'messages' => $messages,
		);
	}
}
