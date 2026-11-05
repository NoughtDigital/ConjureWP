<?php
/**
 * Tagged demo import batches and purge support.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tracks imported content with batch IDs for safe removal.
 */
class Conjure_Import_Batch {

	const META_KEY       = '_conjure_import_batch_id';
	const TERM_META_KEY  = '_conjure_import_batch_id';
	const OPTION_KEY     = 'conjurewp_import_batches';
	const CURRENT_OPTION = 'conjurewp_current_import_batch';

	/**
	 * Buffered post/term counters, flushed once per request.
	 *
	 * @var array<string,array{post_count:int,term_count:int}>
	 */
	private static $pending_counts = array();

	/**
	 * Boot hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wxr_importer.processed.post', array( __CLASS__, 'tag_post' ), 10, 1 );
		add_action( 'wxr_importer.processed.term', array( __CLASS__, 'tag_term' ), 10, 1 );
		add_action( 'import_start', array( __CLASS__, 'maybe_start_batch' ) );
		add_action( 'import_end', array( __CLASS__, 'finish_current_batch' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush_pending_counts' ) );
		add_action( 'wp_ajax_conjure_purge_import_batch', array( __CLASS__, 'ajax_purge' ) );
	}

	/**
	 * Start a new batch for the current import.
	 *
	 * @param string|null $label Optional label.
	 * @return string Batch ID.
	 */
	public static function start( $label = null ) {
		$batch_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'batch_', true );
		$batch    = array(
			'id'         => $batch_id,
			'label'      => $label ? sanitize_text_field( $label ) : __( 'Demo import', 'conjurewp' ),
			'created'    => time(),
			'user_id'    => get_current_user_id(),
			'post_count' => 0,
			'term_count' => 0,
			'status'     => 'running',
		);

		update_option( self::CURRENT_OPTION, $batch_id, false );

		$batches              = self::get_batches();
		$batches[ $batch_id ] = $batch;
		self::save_batches( $batches );

		/**
		 * Fires when a Conjure import batch starts.
		 *
		 * @param string $batch_id Batch ID.
		 * @param array  $batch    Batch data.
		 */
		do_action( 'conjure_import_batch_started', $batch_id, $batch );

		return $batch_id;
	}

	/**
	 * Start a batch on import_start if none is active.
	 *
	 * @return void
	 */
	public static function maybe_start_batch() {
		$current = self::get_current_id();

		if ( $current ) {
			$batches = self::get_batches();
			$batch   = isset( $batches[ $current ] ) && is_array( $batches[ $current ] ) ? $batches[ $current ] : null;
			$age     = $batch && ! empty( $batch['created'] ) ? time() - (int) $batch['created'] : PHP_INT_MAX;
			$stale   = ! $batch || $age > 6 * HOUR_IN_SECONDS || in_array( $batch['status'] ?? '', array( 'completed', 'purged' ), true );

			if ( ! $stale ) {
				return;
			}

			delete_option( self::CURRENT_OPTION );
		}

		self::start();
	}

	/**
	 * Get current batch ID.
	 *
	 * @return string
	 */
	public static function get_current_id() {
		$id = get_option( self::CURRENT_OPTION, '' );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * Tag an imported post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function tag_post( $post_id ) {
		$batch_id = self::get_current_id();
		if ( ! $batch_id || ! $post_id ) {
			return;
		}

		update_post_meta( (int) $post_id, self::META_KEY, $batch_id );
		self::queue_count( $batch_id, 'post_count' );
	}

	/**
	 * Tag an imported term.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public static function tag_term( $term_id ) {
		$batch_id = self::get_current_id();
		if ( ! $batch_id || ! $term_id || ! function_exists( 'update_term_meta' ) ) {
			return;
		}

		update_term_meta( (int) $term_id, self::TERM_META_KEY, $batch_id );
		self::queue_count( $batch_id, 'term_count' );
	}

	/**
	 * Mark current batch finished.
	 *
	 * @return void
	 */
	public static function finish_current_batch() {
		$batch_id = self::get_current_id();
		if ( ! $batch_id ) {
			return;
		}

		self::flush_pending_counts();

		$batches = self::get_batches();
		if ( isset( $batches[ $batch_id ] ) ) {
			$batches[ $batch_id ]['status']    = 'completed';
			$batches[ $batch_id ]['completed'] = time();
			self::save_batches( $batches );
		}

		delete_option( self::CURRENT_OPTION );

		/**
		 * Fires when a Conjure import batch finishes.
		 *
		 * @param string $batch_id Batch ID.
		 */
		do_action( 'conjure_import_batch_finished', $batch_id );
	}

	/**
	 * List stored batches (newest first).
	 *
	 * @return array
	 */
	public static function get_batches() {
		$batches = get_option( self::OPTION_KEY, array() );
		return is_array( $batches ) ? $batches : array();
	}

	/**
	 * Save batches option.
	 *
	 * @param array $batches Batches keyed by ID.
	 * @return void
	 */
	protected static function save_batches( array $batches ) {
		// Keep last 20 batches.
		if ( count( $batches ) > 20 ) {
			uasort(
				$batches,
				static function ( $a, $b ) {
					return (int) ( $b['created'] ?? 0 ) - (int) ( $a['created'] ?? 0 );
				}
			);
			$batches = array_slice( $batches, 0, 20, true );
		}
		update_option( self::OPTION_KEY, $batches, false );
	}

	/**
	 * Buffer a batch counter increment in memory.
	 *
	 * Writing the option once per imported post made large imports very slow.
	 *
	 * @param string $batch_id Batch ID.
	 * @param string $field    Counter field.
	 * @return void
	 */
	private static function queue_count( $batch_id, $field ) {
		if ( ! isset( self::$pending_counts[ $batch_id ] ) ) {
			self::$pending_counts[ $batch_id ] = array(
				'post_count' => 0,
				'term_count' => 0,
			);
		}

		++self::$pending_counts[ $batch_id ][ $field ];
	}

	/**
	 * Persist buffered counters.
	 *
	 * @return void
	 */
	public static function flush_pending_counts() {
		if ( empty( self::$pending_counts ) ) {
			return;
		}

		$batches = self::get_batches();

		foreach ( self::$pending_counts as $batch_id => $counts ) {
			if ( ! isset( $batches[ $batch_id ] ) ) {
				continue;
			}

			foreach ( $counts as $field => $increment ) {
				if ( $increment > 0 ) {
					$batches[ $batch_id ][ $field ] = isset( $batches[ $batch_id ][ $field ] )
						? (int) $batches[ $batch_id ][ $field ] + (int) $increment
						: (int) $increment;
				}
			}
		}

		self::$pending_counts = array();
		self::save_batches( $batches );
	}

	/**
	 * Purge all content tagged with a batch ID.
	 *
	 * @param string $batch_id Batch ID.
	 * @return array{posts:int,terms:int,errors:array}
	 */
	public static function purge( $batch_id ) {
		$batch_id = sanitize_text_field( $batch_id );
		$errors   = array();
		$posts    = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_KEY,
				'meta_value'     => $batch_id,
			)
		);

		$deleted_posts = 0;
		foreach ( $posts as $post_id ) {
			$result = wp_delete_post( (int) $post_id, true );
			if ( $result ) {
				++$deleted_posts;
			} else {
				$errors[] = sprintf( 'post:%d', $post_id );
			}
		}

		$deleted_terms = 0;
		if ( function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => get_taxonomies(),
					'hide_empty' => false,
					'meta_query' => array(
						array(
							'key'   => self::TERM_META_KEY,
							'value' => $batch_id,
						),
					),
				)
			);

			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$result = wp_delete_term( (int) $term->term_id, $term->taxonomy );
					if ( ! is_wp_error( $result ) && $result ) {
						++$deleted_terms;
					} else {
						$errors[] = sprintf( 'term:%d', $term->term_id );
					}
				}
			}
		}

		$batches = self::get_batches();
		if ( isset( $batches[ $batch_id ] ) ) {
			$batches[ $batch_id ]['status']  = 'purged';
			$batches[ $batch_id ]['purged']  = time();
			$batches[ $batch_id ]['deleted'] = array(
				'posts' => $deleted_posts,
				'terms' => $deleted_terms,
			);
			self::save_batches( $batches );
		}

		/**
		 * Fires after a batch purge.
		 *
		 * @param string $batch_id Batch ID.
		 * @param int    $deleted_posts Deleted posts.
		 * @param int    $deleted_terms Deleted terms.
		 */
		do_action( 'conjure_import_batch_purged', $batch_id, $deleted_posts, $deleted_terms );

		return array(
			'posts'  => $deleted_posts,
			'terms'  => $deleted_terms,
			'errors' => $errors,
		);
	}

	/**
	 * AJAX purge handler.
	 *
	 * @return void
	 */
	public static function ajax_purge() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'conjurewp' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'conjurewp' ) ), 403 );
		}

		$batch_id = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '';
		if ( ! $batch_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing batch ID.', 'conjurewp' ) ), 400 );
		}

		$result = self::purge( $batch_id );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: posts deleted, 2: terms deleted */
					__( 'Removed %1$d posts and %2$d terms from demo batch.', 'conjurewp' ),
					$result['posts'],
					$result['terms']
				),
				'result'  => $result,
			)
		);
	}
}
