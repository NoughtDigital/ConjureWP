<?php
/**
 * WXR importer post-processing trait.
 *
 * @package ConjureWP
 */

namespace ConjureWP\Importer;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Upstream WXR importer code keeps its original documentation style.
// phpcs:disable WordPress.Files.FileName, WordPress-Docs, Squiz.Commenting, WordPress.PHP.YodaConditions, WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase, WordPress.NamingConventions.ValidHookName.UseUnderscores


/**
 * WXR post-processing and URL remapping.
 *
 * @package ConjureWP
 */
trait Conjure_WXR_Importer_Post_Processing {

	protected function post_process() {
		// Time to tackle any left-over bits.
		if ( ! empty( $this->requires_remapping['post'] ) ) {
			$this->post_process_posts( $this->requires_remapping['post'] );
		}
		if ( ! empty( $this->requires_remapping['comment'] ) ) {
			$this->post_process_comments( $this->requires_remapping['comment'] );
		}
		if ( ! empty( $this->requires_remapping['term'] ) ) {
			$this->post_process_terms( $this->requires_remapping['term'] );
		}
	}

	protected function post_process_posts( $todo ) {
		foreach ( $todo as $post_id => $_ ) {
			$this->logger->debug(
				sprintf(
				// Note: title intentionally not used to skip extra processing
				// for when debug logging is off.
				/* translators: %d: Post ID. */
					__( 'Running post-processing for post %d', 'conjurewp' ),
					$post_id
				)
			);

			$data = array();

			$parent_id = get_post_meta( $post_id, '_wxr_import_parent', true );
			if ( ! empty( $parent_id ) ) {
				// Have we imported the parent now?
				if ( isset( $this->mapping['post'][ $parent_id ] ) ) {
					$data['post_parent'] = $this->mapping['post'][ $parent_id ];
				} else {
					$this->logger->warning(
						sprintf(
						/* translators: 1: Post title, 2: Post ID. */
							__( 'Could not find the post parent for "%1$s" (post #%2$d)', 'conjurewp' ),
							get_the_title( $post_id ),
							$post_id
						)
					);
					$this->logger->debug(
						sprintf(
						/* translators: 1: Post ID, 2: Parent post ID. */
							__( 'Post %1$d was imported with parent %2$d, but could not be found', 'conjurewp' ),
							$post_id,
							$parent_id
						)
					);
				}
			}

			$author_slug = get_post_meta( $post_id, '_wxr_import_user_slug', true );
			if ( ! empty( $author_slug ) ) {
				// Have we imported the user now?
				if ( isset( $this->mapping['user_slug'][ $author_slug ] ) ) {
					$data['post_author'] = $this->mapping['user_slug'][ $author_slug ];
				} else {
					$this->logger->warning(
						sprintf(
						/* translators: 1: Post title, 2: Post ID. */
							__( 'Could not find the author for "%1$s" (post #%2$d)', 'conjurewp' ),
							get_the_title( $post_id ),
							$post_id
						)
					);
					$this->logger->debug(
						sprintf(
						/* translators: 1: Post ID, 2: Author slug. */
							__( 'Post %1$d was imported with author "%2$s", but could not be found', 'conjurewp' ),
							$post_id,
							$author_slug
						)
					);
				}
			}

			$has_attachments = get_post_meta( $post_id, '_wxr_import_has_attachment_refs', true );
			if ( ! empty( $has_attachments ) ) {
				$post    = get_post( $post_id );
				$content = $post->post_content;

				// Replace all the URLs we've got.
				$new_content = str_replace( array_keys( $this->url_remap ), $this->url_remap, $content );
				if ( $new_content !== $content ) {
					$data['post_content'] = $new_content;
				}
			}

			if ( get_post_type( $post_id ) === 'nav_menu_item' ) {
				$this->post_process_menu_item( $post_id );
			}

			// Do we have updates to make?
			if ( empty( $data ) ) {
				$this->logger->debug(
					sprintf(
					/* translators: %d: Post ID. */
						__( 'Post %d was marked for post-processing, but none was required.', 'conjurewp' ),
						$post_id
					)
				);
				continue;
			}

			// Run the update.
			$data['ID'] = $post_id;
			$result     = wp_update_post( $data, true );
			if ( is_wp_error( $result ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: 1: Post title, 2: Post ID. */
						__( 'Could not update "%1$s" (post #%2$d) with mapped data', 'conjurewp' ),
						get_the_title( $post_id ),
						$post_id
					)
				);
				$this->logger->debug( $result->get_error_message() );
				continue;
			}

			// Clear out our temporary meta keys.
			delete_post_meta( $post_id, '_wxr_import_parent' );
			delete_post_meta( $post_id, '_wxr_import_user_slug' );
			delete_post_meta( $post_id, '_wxr_import_has_attachment_refs' );
		}
	}

	protected function post_process_menu_item( $post_id ) {
		$menu_object_id = get_post_meta( $post_id, '_wxr_import_menu_item', true );
		if ( empty( $menu_object_id ) ) {
			// No processing needed!
			return;
		}

		$menu_item_type = get_post_meta( $post_id, '_menu_item_type', true );
		switch ( $menu_item_type ) {
			case 'taxonomy':
				if ( isset( $this->mapping['term_id'][ $menu_object_id ] ) ) {
					$menu_object = $this->mapping['term_id'][ $menu_object_id ];
				}
				break;

			case 'post_type':
				if ( isset( $this->mapping['post'][ $menu_object_id ] ) ) {
					$menu_object = $this->mapping['post'][ $menu_object_id ];
				}
				break;

			default:
				// Cannot handle this.
				return;
		}

		if ( ! empty( $menu_object ) ) {
			update_post_meta( $post_id, '_menu_item_object_id', wp_slash( $menu_object ) );
		} else {
			$this->logger->warning(
				sprintf(
				/* translators: 1: Post title, 2: Post ID. */
					__( 'Could not find the menu object for "%1$s" (post #%2$d)', 'conjurewp' ),
					get_the_title( $post_id ),
					$post_id
				)
			);
			$this->logger->debug(
				sprintf(
				/* translators: 1: Post ID, 2: Menu object ID, 3: Menu item type. */
					__( 'Post %1$d was imported with object "%2$d" of type "%3$s", but could not be found', 'conjurewp' ),
					$post_id,
					$menu_object_id,
					$menu_item_type
				)
			);
		}

		delete_post_meta( $post_id, '_wxr_import_menu_item' );
	}


	protected function post_process_comments( $todo ) {
		foreach ( $todo as $comment_id => $_ ) {
			$data = array();

			$parent_id = get_comment_meta( $comment_id, '_wxr_import_parent', true );
			if ( ! empty( $parent_id ) ) {
				// Have we imported the parent now?
				if ( isset( $this->mapping['comment'][ $parent_id ] ) ) {
					$data['comment_parent'] = $this->mapping['comment'][ $parent_id ];
				} else {
					$this->logger->warning(
						sprintf(
						/* translators: %d: Comment ID. */
							__( 'Could not find the comment parent for comment #%d', 'conjurewp' ),
							$comment_id
						)
					);
					$this->logger->debug(
						sprintf(
						/* translators: 1: Comment ID, 2: Parent comment ID. */
							__( 'Comment %1$d was imported with parent %2$d, but could not be found', 'conjurewp' ),
							$comment_id,
							$parent_id
						)
					);
				}
			}

			$author_id = get_comment_meta( $comment_id, '_wxr_import_user', true );
			if ( ! empty( $author_id ) ) {
				// Have we imported the user now?
				if ( isset( $this->mapping['user'][ $author_id ] ) ) {
					$data['user_id'] = $this->mapping['user'][ $author_id ];
				} else {
					$this->logger->warning(
						sprintf(
						/* translators: %d: Comment ID. */
							__( 'Could not find the author for comment #%d', 'conjurewp' ),
							$comment_id
						)
					);
					$this->logger->debug(
						sprintf(
						/* translators: 1: Comment ID, 2: Author user ID. */
							__( 'Comment %1$d was imported with author %2$d, but could not be found', 'conjurewp' ),
							$comment_id,
							$author_id
						)
					);
				}
			}

			// Do we have updates to make?
			if ( empty( $data ) ) {
				continue;
			}

			// Run the update.
			$data['comment_ID'] = $comment_id;
			$result             = wp_update_comment( wp_slash( $data ) );
			if ( empty( $result ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: %d: Comment ID. */
						__( 'Could not update comment #%d with mapped data', 'conjurewp' ),
						$comment_id
					)
				);
				continue;
			}

			// Clear out our temporary meta keys.
			delete_comment_meta( $comment_id, '_wxr_import_parent' );
			delete_comment_meta( $comment_id, '_wxr_import_user' );
		}
	}


	/**
	 * There is no explicit 'top' or 'root' for a hierarchy of WordPress terms
	 * Terms without a parent, or parent=0 are either unconnected (orphans)
	 * or top-level siblings without an explicit root parent
	 * An unconnected term (orphan) should have a null parent_slug
	 * Top-level siblings without an explicit root parent, shall be identified
	 * with the parent_slug: top
	 * [we'll map parent_slug: top into parent 0]
	 *
	 * @param array $terms_to_be_remapped The terms to be remapped.
	 */
	protected function post_process_terms( $terms_to_be_remapped ) {
		$this->mapping['term_slug']['top'] = 0;
		// The term_id and term_taxonomy are passed-in with $this->requires_remapping['term'].
		foreach ( $terms_to_be_remapped as $termid => $term_taxonomy ) {
			// Basic check.
			if ( empty( $termid ) || ! is_numeric( $termid ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: %s: Invalid term ID value. */
						__( 'Faulty term_id provided in terms-to-be-remapped array %s', 'conjurewp' ),
						$termid
					)
				);
				continue;
			}
			// This cast to integer may be unnecessary.
			$term_id = (int) $termid;

			if ( empty( $term_taxonomy ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: %d: Term ID. */
						__( 'No taxonomy provided in terms-to-be-remapped array for term #%d', 'conjurewp' ),
						$term_id
					)
				);
				continue;
			}

			$parent_slug = get_term_meta( $term_id, '_wxr_import_parent', true );

			if ( empty( $parent_slug ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: %d: Term ID. */
						__( 'No parent_slug identified in remapping-array for term: %d', 'conjurewp' ),
						$term_id
					)
				);
				continue;
			}

			if ( ! isset( $this->mapping['term_slug'][ $parent_slug ] ) || ! is_numeric( $this->mapping['term_slug'][ $parent_slug ] ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: 1: Term ID, 2: Parent slug. */
						__( 'The term(%1$d)"s parent_slug (%2$s) is not found in the remapping-array.', 'conjurewp' ),
						$term_id,
						$parent_slug
					)
				);
				continue;
			}

			$mapped_parent = (int) $this->mapping['term_slug'][ $parent_slug ];

			$termattributes = get_term_by( 'id', $term_id, $term_taxonomy, ARRAY_A );
			// Note: the default OBJECT return results in a reserved-word clash with 'parent' [$termattributes->parent], so instead return an associative array.

			if ( empty( $termattributes ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: %d: Term ID. */
						__( 'No data returned by get_term_by for term_id #%d', 'conjurewp' ),
						$term_id
					)
				);
				continue;
			}
			// Check if the correct parent id is already correctly mapped.
			if ( isset( $termattributes['parent'] ) && $termattributes['parent'] === $mapped_parent ) {
				// Clear out our temporary meta key.
				delete_term_meta( $term_id, '_wxr_import_parent' );
				continue;
			}

			// Otherwise set the mapped parent and update the term.
			$termattributes['parent'] = $mapped_parent;

			$result = wp_update_term( $term_id, $termattributes['taxonomy'], $termattributes );

			if ( is_wp_error( $result ) ) {
				$this->logger->warning(
					sprintf(
					/* translators: 1: Term name, 2: Term ID. */
						__( 'Could not update "%1$s" (term #%2$d) with mapped data', 'conjurewp' ),
						$termattributes['name'],
						$term_id
					)
				);
				$this->logger->debug( $result->get_error_message() );
				continue;
			}
			// Clear out our temporary meta key.
			delete_term_meta( $term_id, '_wxr_import_parent' );
			$this->logger->debug(
				sprintf(
				/* translators: 1: Term ID, 2: Parent term ID. */
					__( 'Term %1$d was successfully updated with parent %2$d', 'conjurewp' ),
					$term_id,
					$mapped_parent
				)
			);
		}
	}


	/**
	 * Use stored mapping information to update old attachment URLs
	 */
	protected function replace_attachment_urls_in_content() {
		global $wpdb;
		// make sure we do the longest urls first, in case one is a substring of another.
		uksort( $this->url_remap, array( $this, 'cmpr_strlen' ) );

		foreach ( $this->url_remap as $from_url => $to_url ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s)",
					$from_url,
					$to_url
				)
			);
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_key='enclosure'",
					$from_url,
					$to_url
				)
			);
		}
	}

	/**
	 * Update _thumbnail_id meta to new, imported attachment IDs
	 */
	public function remap_featured_images() {
		if ( empty( $this->featured_images ) ) {
			return;
		}

		$this->logger->info( esc_html__( 'Starting remapping of featured images', 'conjurewp' ) );

		// Cycle through posts that have a featured image.
		foreach ( $this->featured_images as $post_id => $value ) {
			if ( isset( $this->mapping['post'][ $value ] ) ) {
				$new_id = $this->mapping['post'][ $value ];

				// Only update if there's a difference.
				if ( $new_id !== $value ) {
					/* translators: 1: Old featured image ID, 2: New featured image ID, 3: Post ID. */
					$this->logger->info( sprintf( esc_html__( 'Remapping featured image ID %1$d to new ID %2$d for post ID %3$d', 'conjurewp' ), $value, $new_id, $post_id ) );

					update_post_meta( $post_id, '_thumbnail_id', $new_id );
				}
			}
		}
	}
}
