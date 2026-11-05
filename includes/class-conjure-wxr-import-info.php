<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName
/**
 * WXR preliminary import information container.
 *
 * @package ConjureWP
 */

namespace ConjureWP\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds summary data parsed from a WXR file before import.
 */
class WXRImportInfo {
	/**
	 * Home URL.
	 *
	 * @var string
	 */
	public $home;

	/**
	 * Site URL.
	 *
	 * @var string
	 */
	public $siteurl;

	/**
	 * Site title.
	 *
	 * @var string
	 */
	public $title;

	/**
	 * Imported users.
	 *
	 * @var array
	 */
	public $users = array();

	/**
	 * Post count.
	 *
	 * @var int
	 */
	public $post_count = 0;

	/**
	 * Media count.
	 *
	 * @var int
	 */
	public $media_count = 0;

	/**
	 * Comment count.
	 *
	 * @var int
	 */
	public $comment_count = 0;

	/**
	 * Term count.
	 *
	 * @var int
	 */
	public $term_count = 0;

	/**
	 * Generator string.
	 *
	 * @var string
	 */
	public $generator = '';

	/**
	 * WXR version.
	 *
	 * @var string
	 */
	public $version;
}
