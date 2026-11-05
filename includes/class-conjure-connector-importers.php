<?php
/**
 * Plugin-specific demo import handlers for connector upload sections.
 *
 * Each importer lives in includes/importers/ so the legacy aggregate file
 * remains a stable loader for existing theme integrations.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/importers/class-conjure-elementor-importer.php';
require_once __DIR__ . '/importers/class-conjure-cf7-importer.php';
require_once __DIR__ . '/importers/class-conjure-wp-rocket-importer.php';
require_once __DIR__ . '/importers/class-conjure-whippet-importer.php';
require_once __DIR__ . '/importers/class-conjure-wpforms-importer.php';
require_once __DIR__ . '/importers/class-conjure-bricks-importer.php';
require_once __DIR__ . '/importers/class-conjure-litespeed-importer.php';
require_once __DIR__ . '/importers/class-conjure-yoast-seo-importer.php';
require_once __DIR__ . '/importers/class-conjure-rank-math-importer.php';
require_once __DIR__ . '/importers/class-conjure-woocommerce-importer.php';
