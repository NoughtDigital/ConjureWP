<?php
/**
 * Shared zip and directory helpers for plugin import files.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ZipArchive::$numFiles is an external API property name.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Archive utilities used by connector importers.
 */
class Conjure_Import_Archive_Helper {

	/**
	 * Extract a zip archive to a temporary directory.
	 *
	 * @param string $zip_path   Zip file path.
	 * @param string $dir_prefix Temp directory prefix.
	 * @return string|WP_Error
	 */
	public static function extract_zip( $zip_path, $dir_prefix ) {
		if ( ! function_exists( 'unzip_file' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$upload_dir = wp_upload_dir();
		$extract_to = trailingslashit( $upload_dir['basedir'] ) . $dir_prefix . gmdate( 'Y-m-d-His' );
		$max_files  = (int) apply_filters( 'conjurewp_zip_max_files', 5000 );
		$max_bytes  = (int) apply_filters( 'conjurewp_zip_max_bytes', 1024 * 1024 * 1024 );

		// Preflight the archive before extraction so a zip bomb cannot fill the disk.
		if ( class_exists( '\ZipArchive' ) ) {
			$zip = new \ZipArchive();

			if ( true === $zip->open( $zip_path ) ) {
				if ( $zip->numFiles > $max_files ) {
					$zip->close();
					return new WP_Error(
						'conjure_zip_too_many_files',
						__( 'The zip archive contains too many files.', 'conjurewp' )
					);
				}

				$preflight_bytes = 0;

				for ( $index = 0; $index < $zip->numFiles; $index++ ) {
					$stat = $zip->statIndex( $index );
					$name = is_array( $stat ) && isset( $stat['name'] ) ? str_replace( '\\', '/', $stat['name'] ) : '';

					if ( '' === $name || 0 === strpos( $name, '/' ) || false !== strpos( $name, '../' ) || preg_match( '/^[A-Za-z]:/', $name ) ) {
						$zip->close();
						return new WP_Error(
							'conjure_zip_path_traversal',
							__( 'The zip archive contained an unsafe path and was rejected.', 'conjurewp' )
						);
					}

					$preflight_bytes += isset( $stat['size'] ) ? (int) $stat['size'] : 0;

					if ( $preflight_bytes > $max_bytes ) {
						$zip->close();
						return new WP_Error(
							'conjure_zip_too_large',
							__( 'The zip archive expands beyond the allowed size.', 'conjurewp' )
						);
					}
				}

				$zip->close();
			}
		}

		wp_mkdir_p( $extract_to );

		$unzipped = unzip_file( $zip_path, $extract_to );

		if ( is_wp_error( $unzipped ) ) {
			self::remove_directory( $extract_to );
			return new WP_Error(
				'conjure_zip_extract_failed',
				__( 'Failed to extract the uploaded zip archive.', 'conjurewp' )
			);
		}

		// Reject symlink / zip-slip entries outside extract root and cap expansion.
		$count    = 0;
		$bytes    = 0;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $extract_to, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			++$count;
			if ( $count > $max_files ) {
				self::remove_directory( $extract_to );
				return new WP_Error(
					'conjure_zip_too_many_files',
					__( 'The zip archive contains too many files.', 'conjurewp' )
				);
			}

			if ( $file->isFile() ) {
				$bytes += (int) $file->getSize();
				if ( $bytes > $max_bytes ) {
					self::remove_directory( $extract_to );
					return new WP_Error(
						'conjure_zip_too_large',
						__( 'The zip archive expands beyond the allowed size.', 'conjurewp' )
					);
				}
			}

			if ( $file->isLink() ) {
				self::remove_directory( $extract_to );
				return new WP_Error(
					'conjure_zip_symlink',
					__( 'The zip archive contains symbolic links and was rejected.', 'conjurewp' )
				);
			}

			if ( function_exists( 'conjurewp_path_is_inside' ) && ! conjurewp_path_is_inside( $file->getPathname(), $extract_to ) ) {
				self::remove_directory( $extract_to );
				return new WP_Error(
					'conjure_zip_path_traversal',
					__( 'The zip archive contained an unsafe path and was rejected.', 'conjurewp' )
				);
			}
		}

		return $extract_to;
	}

	/**
	 * Collect files by extension under a directory.
	 *
	 * @param string $root       Search root.
	 * @param array  $extensions Allowed extensions without dots.
	 * @return array
	 */
	public static function collect_files( $root, $extensions ) {
		if ( ! is_dir( $root ) ) {
			return array();
		}

		$files     = array();
		$max_files = (int) apply_filters( 'conjurewp_collect_files_max', 5000 );
		$iterator  = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || $file->isLink() ) {
				continue;
			}

			$extension = strtolower( $file->getExtension() );

			if ( ! in_array( $extension, $extensions, true ) ) {
				continue;
			}

			$real_path = realpath( $file->getPathname() );
			$real_root = realpath( $root );

			if ( false === $real_path || false === $real_root || 0 !== strpos( $real_path, $real_root ) ) {
				continue;
			}

			$files[] = $real_path;

			if ( count( $files ) >= $max_files ) {
				break;
			}
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Read and decode a JSON file.
	 *
	 * @param string $file_path File path.
	 * @return array|WP_Error
	 */
	public static function read_json_file( $file_path ) {
		$max_bytes = (int) apply_filters( 'conjurewp_json_max_bytes', 20 * 1024 * 1024 );

		if ( $max_bytes > 0 && file_exists( $file_path ) && filesize( $file_path ) > $max_bytes ) {
			return new WP_Error(
				'conjure_json_too_large',
				__( 'The JSON file is too large to import.', 'conjurewp' )
			);
		}

		$raw = file_get_contents( $file_path );

		if ( false === $raw ) {
			return new WP_Error(
				'conjure_json_read_failed',
				__( 'Could not read the JSON file.', 'conjurewp' )
			);
		}

		$data = function_exists( 'conjurewp_json_decode' )
			? conjurewp_json_decode( $raw, true )
			: json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'conjure_json_invalid',
				__( 'The file does not contain valid JSON.', 'conjurewp' )
			);
		}

		return $data;
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	public static function remove_directory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $file ) {
			if ( $file->isDir() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				rmdir( $file->getPathname() );
			} else {
				wp_delete_file( $file->getPathname() );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $dir );
	}
}
