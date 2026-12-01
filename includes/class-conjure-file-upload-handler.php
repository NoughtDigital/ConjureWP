<?php
/**
 * File Upload Handler class
 *
 * Handles file upload and manual import mode.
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
 * Conjure File Upload Handler class.
 */
class Conjure_File_Upload_Handler {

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
	 * Wizard UI instance.
	 *
	 * @var Conjure_Wizard_UI
	 */
	protected $wizard_ui;

	/**
	 * Constructor.
	 *
	 * @param Conjure           $conjure Main Conjure instance.
	 * @param Conjure_Wizard_UI $wizard_ui Wizard UI instance.
	 */
	public function __construct( $conjure, $wizard_ui ) {
		$this->conjure   = $conjure;
		$this->logger    = $conjure->logger;
		$this->wizard_ui = $wizard_ui;
	}

	/**
	 * Get the upload directory for Conjure files.
	 *
	 * @return string|false
	 */
	public function get_upload_dir() {
		$upload_dir = wp_upload_dir();

		if ( ! empty( $upload_dir['error'] ) ) {
			return false;
		}

		$conjure_dir = trailingslashit( $upload_dir['basedir'] ) . 'conjure-uploads/';

		if ( ! file_exists( $conjure_dir ) ) {
			$mkdir_result = wp_mkdir_p( $conjure_dir );

			if ( ! $mkdir_result || ! file_exists( $conjure_dir ) ) {
				$error_message = sprintf(
					/* translators: %s: Upload directory path. */
					__( 'Failed to create upload directory: %s', 'conjurewp' ),
					$conjure_dir
				);

				$this->logger->error( $error_message );
				return false;
			}
		}

		// Always ensure protection files exist, including after upgrades.
		$htaccess_content  = "# Deny access to all files in this directory\n";
		$htaccess_content .= "<IfModule mod_authz_core.c>\n";
		$htaccess_content .= "    Require all denied\n";
		$htaccess_content .= "</IfModule>\n";
		$htaccess_content .= "<IfModule !mod_authz_core.c>\n";
		$htaccess_content .= "    Order deny,allow\n";
		$htaccess_content .= "    Deny from all\n";
		$htaccess_content .= "</IfModule>\n";
		$htaccess_file     = $conjure_dir . '.htaccess';

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			if ( ! file_exists( $htaccess_file ) ) {
				$htaccess_result = $wp_filesystem->put_contents( $htaccess_file, $htaccess_content, FS_CHMOD_FILE );

				if ( false === $htaccess_result ) {
					$error_message = sprintf(
						/* translators: %s: Upload directory path. */
						__( 'Failed to create .htaccess file in upload directory: %s', 'conjurewp' ),
						$conjure_dir
					);

					$this->logger->error( $error_message );
				}
			}

			// Add index.php to prevent directory listing.
			$index_file = $conjure_dir . 'index.php';
			if ( ! file_exists( $index_file ) ) {
				$index_result = $wp_filesystem->put_contents( $index_file, '<?php // Silence is golden.', FS_CHMOD_FILE );

				if ( false === $index_result ) {
					$error_message = sprintf(
						/* translators: %s: Upload directory path. */
						__( 'Failed to create index.php file in upload directory: %s', 'conjurewp' ),
						$conjure_dir
					);

					$this->logger->error( $error_message );
				}
			}
		}

		return $conjure_dir;
	}

	/**
	 * AJAX handler for file uploads.
	 */
	public function ajax_upload_file() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'conjurewp' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to upload files.', 'conjurewp' ) ) );
		}

		if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No file uploaded.', 'conjurewp' ) ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path, verified by is_uploaded_file().
		if ( ! isset( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid file upload.', 'conjurewp' ) ) );
		}

		$file      = array(
			'name'     => isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) : '',
			'type'     => isset( $_FILES['file']['type'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['type'] ) ) : '',
			'tmp_name' => $_FILES['file']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by is_uploaded_file() above.
			'error'    => isset( $_FILES['file']['error'] ) ? absint( $_FILES['file']['error'] ) : 0,
			'size'     => isset( $_FILES['file']['size'] ) ? absint( $_FILES['file']['size'] ) : 0,
		);
		$file_type = isset( $_POST['file_type'] ) ? sanitize_key( wp_unslash( $_POST['file_type'] ) ) : '';

		// Validate file type.
		$allowed_types = array(
			'content'    => array( 'xml' ),
			'widgets'    => array( 'json', 'wie' ),
			'options'    => array( 'dat', 'json' ),
			'redux'      => array( 'json' ),
			'sliders'    => array( 'zip' ),
			'images'     => array( 'zip' ),
			'menus'      => array( 'json' ),
			'acf_json'   => array( 'json', 'zip' ),
			'gf_forms'   => array( 'json', 'xml', 'zip' ),
			'gf_entries' => array( 'json', 'csv', 'zip' ),
		);

		if ( class_exists( 'Conjure_Connector_Upload_Registry' ) ) {
			$allowed_types = array_merge( $allowed_types, Conjure_Connector_Upload_Registry::get_allowed_extensions() );
		}

		if ( ! isset( $allowed_types[ $file_type ] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid file type specified.', 'conjurewp' ) ) );
		}

		$file_extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );

		if ( ! in_array( $file_extension, $allowed_types[ $file_type ], true ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
					/* translators: %s: Comma-separated list of allowed file extensions. */
						esc_html__( 'Invalid file extension. Allowed: %s', 'conjurewp' ),
						implode( ', ', $allowed_types[ $file_type ] )
					),
				)
			);
		}

		// Reject double extensions such as evil.php.xml.
		$name_without_ext = substr( $file['name'], 0, - ( strlen( $file_extension ) + 1 ) );
		if ( false !== strpos( $name_without_ext, '.' ) ) {
			$inner_ext = strtolower( pathinfo( $name_without_ext, PATHINFO_EXTENSION ) );
			if ( in_array( $inner_ext, array( 'php', 'phtml', 'phar', 'php5', 'php7', 'cgi', 'pl' ), true ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Invalid file name.', 'conjurewp' ) ) );
			}
		}

		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $this->get_import_mime_map() );
		if ( empty( $checked['ext'] ) || ! in_array( strtolower( $checked['ext'] ), $allowed_types[ $file_type ], true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'File content does not match the declared type.', 'conjurewp' ) ) );
		}

		if ( 'zip' === $file_extension ) {
			$handle = fopen( $file['tmp_name'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$magic  = $handle ? fread( $handle, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( $handle ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( 'PK' . "\x03\x04" !== $magic && 'PK' . "\x05\x06" !== $magic ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Invalid ZIP archive.', 'conjurewp' ) ) );
			}
		}

		// Check for upload errors.
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			wp_send_json_error( array( 'message' => esc_html__( 'File upload error.', 'conjurewp' ) ) );
		}

		// Validate file size (max 50MB).
		$max_size = 50 * 1024 * 1024;
		if ( $file['size'] > $max_size ) {
			wp_send_json_error( array( 'message' => esc_html__( 'File is too large. Maximum size is 50MB.', 'conjurewp' ) ) );
		}

		// Move file to upload directory.
		$upload_dir = $this->get_upload_dir();

		if ( false === $upload_dir ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to create upload directory. Please check file permissions.', 'conjurewp' ) ) );
		}

		$filename    = $file_type . '-' . ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( '', true ) ) . '.' . $file_extension;
		$destination = $upload_dir . $filename;

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		if ( ! $wp_filesystem instanceof WP_Filesystem_Base || ! $wp_filesystem->move( $file['tmp_name'], $destination, true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to save uploaded file.', 'conjurewp' ) ) );
		}

		// Store file info in transient (per-user).
		$uploaded_files = function_exists( 'conjurewp_get_uploaded_files' )
			? conjurewp_get_uploaded_files()
			: get_transient( 'conjure_uploaded_files' );
		if ( ! is_array( $uploaded_files ) ) {
			$uploaded_files = array();
		}

		$uploaded_files[ $file_type ] = array(
			'path' => $destination,
			'name' => sanitize_file_name( $file['name'] ),
			'size' => $file['size'],
			'time' => time(),
		);

		if ( function_exists( 'conjurewp_set_uploaded_files' ) ) {
			conjurewp_set_uploaded_files( $uploaded_files );
		} else {
			set_transient( 'conjure_uploaded_files', $uploaded_files, HOUR_IN_SECONDS );
		}

		$this->logger->info(
			__( 'File uploaded successfully', 'conjurewp' ),
			array(
				'type' => $file_type,
				'name' => $file['name'],
				'size' => size_format( $file['size'] ),
			)
		);

		wp_send_json_success(
			array(
				'message'  => esc_html__( 'File uploaded successfully.', 'conjurewp' ),
				'filename' => $file['name'],
				'size'     => size_format( $file['size'] ),
			)
		);
	}

	/**
	 * AJAX handler for uploading from WordPress media library.
	 */
	public function ajax_upload_from_media() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'conjurewp' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to upload files.', 'conjurewp' ) ) );
		}

		if ( empty( $_POST['attachment_id'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No file selected.', 'conjurewp' ) ) );
		}

		$attachment_id = intval( $_POST['attachment_id'] );
		$file_type     = isset( $_POST['file_type'] ) ? sanitize_key( $_POST['file_type'] ) : '';

		// Validate file type.
		$allowed_types = array( 'content', 'widgets', 'options', 'redux', 'sliders', 'images', 'menus', 'acf_json', 'gf_forms', 'gf_entries' );

		if ( class_exists( 'Conjure_Connector_Upload_Registry' ) ) {
			$allowed_types = array_merge( $allowed_types, array_keys( Conjure_Connector_Upload_Registry::get_allowed_extensions() ) );
		}

		if ( ! in_array( $file_type, $allowed_types, true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid file type specified.', 'conjurewp' ) ) );
		}

		// Get attachment file path.
		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'File not found in media library.', 'conjurewp' ) ) );
		}

		$uploads = wp_upload_dir();
		if ( function_exists( 'conjurewp_path_is_inside' ) && ! conjurewp_path_is_inside( $file_path, $uploads['basedir'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'File is outside the media library.', 'conjurewp' ) ) );
		}

		// Validate file extension.
		$file_extension     = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$allowed_extensions = array(
			'content'    => array( 'xml' ),
			'widgets'    => array( 'json', 'wie' ),
			'options'    => array( 'dat', 'json' ),
			'redux'      => array( 'json' ),
			'sliders'    => array( 'zip' ),
			'images'     => array( 'zip' ),
			'menus'      => array( 'json' ),
			'acf_json'   => array( 'json', 'zip' ),
			'gf_forms'   => array( 'json', 'xml', 'zip' ),
			'gf_entries' => array( 'json', 'csv', 'zip' ),
		);

		if ( class_exists( 'Conjure_Connector_Upload_Registry' ) ) {
			$allowed_extensions = array_merge( $allowed_extensions, Conjure_Connector_Upload_Registry::get_allowed_extensions() );
		}

		if ( ! isset( $allowed_extensions[ $file_type ] ) || ! in_array( $file_extension, $allowed_extensions[ $file_type ], true ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
					/* translators: %s: Comma-separated list of allowed file extensions. */
						esc_html__( 'Invalid file extension. Allowed: %s', 'conjurewp' ),
						implode( ', ', $allowed_extensions[ $file_type ] )
					),
				)
			);
		}

		// Copy file to upload directory.
		$upload_dir = $this->get_upload_dir();

		if ( false === $upload_dir ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to create upload directory. Please check file permissions.', 'conjurewp' ) ) );
		}

		$filename    = $file_type . '-' . ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( '', true ) ) . '.' . $file_extension;
		$destination = $upload_dir . $filename;

		if ( ! copy( $file_path, $destination ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to copy file.', 'conjurewp' ) ) );
		}

		// Get file info.
		$file_size = filesize( $destination );
		$file_name = basename( get_attached_file( $attachment_id ) );

		// Store file info in transient.
		$uploaded_files = function_exists( 'conjurewp_get_uploaded_files' )
			? conjurewp_get_uploaded_files()
			: get_transient( 'conjure_uploaded_files' );
		if ( ! is_array( $uploaded_files ) ) {
			$uploaded_files = array();
		}

		$uploaded_files[ $file_type ] = array(
			'path' => $destination,
			'name' => sanitize_file_name( $file_name ),
			'size' => $file_size,
			'time' => time(),
		);

		if ( function_exists( 'conjurewp_set_uploaded_files' ) ) {
			conjurewp_set_uploaded_files( $uploaded_files );
		} else {
			set_transient( 'conjure_uploaded_files', $uploaded_files, HOUR_IN_SECONDS );
		}

		$this->logger->info(
			__( 'File copied from media library successfully', 'conjurewp' ),
			array(
				'type' => $file_type,
				'name' => $file_name,
				'size' => size_format( $file_size ),
			)
		);

		wp_send_json_success(
			array(
				'message'  => esc_html__( 'File uploaded successfully.', 'conjurewp' ),
				'filename' => $file_name,
				'size'     => size_format( $file_size ),
			)
		);
	}

	/**
	 * AJAX handler for deleting uploaded files.
	 */
	public function ajax_delete_uploaded_file() {
		if ( ! check_ajax_referer( 'conjure_nonce', 'wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'conjurewp' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to delete files.', 'conjurewp' ) ) );
		}

		$file_type = isset( $_POST['file_type'] ) ? sanitize_key( $_POST['file_type'] ) : '';

		if ( empty( $file_type ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No file type specified.', 'conjurewp' ) ) );
		}

		$uploaded_files = function_exists( 'conjurewp_get_uploaded_files' )
			? conjurewp_get_uploaded_files()
			: get_transient( 'conjure_uploaded_files' );

		if ( ! empty( $uploaded_files[ $file_type ] ) ) {
			$file_path  = $uploaded_files[ $file_type ]['path'];
			$upload_dir = $this->get_upload_dir();

			if (
				file_exists( $file_path )
				&& false !== $upload_dir
				&& ( ! function_exists( 'conjurewp_path_is_inside' ) || conjurewp_path_is_inside( $file_path, $upload_dir ) )
			) {
				wp_delete_file( $file_path );
			}

			unset( $uploaded_files[ $file_type ] );
			if ( function_exists( 'conjurewp_set_uploaded_files' ) ) {
				conjurewp_set_uploaded_files( $uploaded_files );
			} else {
				set_transient( 'conjure_uploaded_files', $uploaded_files, HOUR_IN_SECONDS );
			}

			$this->logger->info( __( 'Uploaded file deleted', 'conjurewp' ), array( 'type' => $file_type ) );
		}

		wp_send_json_success( array( 'message' => esc_html__( 'File deleted successfully.', 'conjurewp' ) ) );
	}

	/**
	 * Cleanup all uploaded files.
	 */
	public function cleanup_uploaded_files() {
		$uploaded_files = function_exists( 'conjurewp_get_uploaded_files' )
			? conjurewp_get_uploaded_files()
			: get_transient( 'conjure_uploaded_files' );

		if ( ! empty( $uploaded_files ) && is_array( $uploaded_files ) ) {
			$upload_dir = $this->get_upload_dir();

			foreach ( $uploaded_files as $file_data ) {
				if (
					! empty( $file_data['path'] )
					&& file_exists( $file_data['path'] )
					&& false !== $upload_dir
					&& ( ! function_exists( 'conjurewp_path_is_inside' ) || conjurewp_path_is_inside( $file_data['path'], $upload_dir ) )
				) {
					wp_delete_file( $file_data['path'] );
				}
			}

			if ( function_exists( 'conjurewp_delete_uploaded_files_transient' ) ) {
				conjurewp_delete_uploaded_files_transient();
			} else {
				delete_transient( 'conjure_uploaded_files' );
			}

			$this->logger->info( __( 'All uploaded files cleaned up', 'conjurewp' ) );
		}
	}

	/**
	 * Check if manual upload mode is enabled (no pre-registered import files).
	 *
	 * @return bool
	 */
	public function is_manual_upload_mode() {
		return empty( $this->conjure->import_files );
	}

	/**
	 * MIME map used to validate import uploads.
	 *
	 * WordPress only recognises a limited set of extensions by default. The
	 * map is passed explicitly to wp_check_filetype_and_ext() so JSON/XML/DAT
	 * import files can be validated without widening uploads globally.
	 *
	 * @return array
	 */
	private function get_import_mime_map() {
		$mimes = function_exists( 'wp_get_mime_types' ) ? wp_get_mime_types() : array();

		$mimes['xml']  = 'application/xml';
		$mimes['json'] = 'application/json';
		$mimes['wie']  = 'application/json';
		$mimes['dat']  = 'application/octet-stream';
		$mimes['csv']  = 'text/csv';
		$mimes['txt']  = 'text/plain';

		return apply_filters( 'conjure_import_mime_types', $mimes );
	}

	/**
	 * Allow import file types (XML, JSON, DAT, WIE) in WordPress media uploads.
	 *
	 * Restricted to administrators: lower-privileged roles should not gain
	 * XML/JSON upload permissions just because the wizard is active.
	 *
	 * @param array $mimes Existing allowed MIME types.
	 * @return array Modified MIME types.
	 */
	public function allow_import_file_types( $mimes ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $mimes;
		}

		// Add support for import file types.
		$mimes['xml']  = 'application/xml';
		$mimes['json'] = 'application/json';
		$mimes['dat']  = 'application/octet-stream';
		$mimes['wie']  = 'application/json'; // Widget import/export format.

		return apply_filters( 'conjure_allowed_import_mimes', $mimes );
	}

	/**
	 * Get the manual upload zones HTML.
	 *
	 * @return string
	 */
	public function get_manual_upload_html() {
		$uploaded_files = function_exists( 'conjurewp_get_uploaded_files' ) ? conjurewp_get_uploaded_files() : get_transient( 'conjure_uploaded_files' );

		$upload_options = $this->get_manual_upload_sections( is_array( $uploaded_files ) ? $uploaded_files : array() );

		ob_start();
		?>

		<?php foreach ( $upload_options as $type => $option ) : ?>
			<?php
			$is_toggle         = ! empty( $option['type'] ) && 'toggle' === $option['type'];
			$is_fetch_fallback = ! empty( $option['fetch_fallback'] );
			$has_file          = ! $is_toggle && ! empty( $uploaded_files[ $type ] );
			$file_info         = $has_file ? $uploaded_files[ $type ] : null;
			$default_checked   = ! empty( $option['default_checked'] );
			$item_classes      = array(
				'conjure__drawer--import-content__list-item',
				'conjure__drawer--upload__item',
				'status',
				'status--Pending',
			);

			if ( $is_toggle ) {
				$item_classes[] = 'conjure__drawer--upload__item--toggle';
			} else {
				$item_classes[] = 'has-inline-upload';
			}
			?>

			<li class="<?php echo esc_attr( implode( ' ', $item_classes ) ); ?>"
				data-content="<?php echo esc_attr( $type ); ?>"
				data-upload-type="<?php echo esc_attr( $type ); ?>"
				<?php echo $is_toggle ? ' data-import-toggle="1"' : ''; ?>
				<?php echo $is_fetch_fallback ? ' data-import-fetch-fallback="1"' : ''; ?>>
				<div class="conjure__upload-zone-wrapper">

					<input
						type="checkbox"
						name="default_content[<?php echo esc_attr( $type ); ?>]"
						class="checkbox checkbox-<?php echo esc_attr( $type ); ?> js-conjure-upload-checkbox"
						id="default_content_<?php echo esc_attr( $type ); ?>"
						value="1"
						data-manual-upload="1"
						aria-label="<?php echo esc_attr( $option['title'] ); ?>"
						<?php checked( $has_file || $is_toggle || ( $is_fetch_fallback && $default_checked ) ); ?>
					>

					<?php if ( $is_toggle ) : ?>
						<label class="conjure__upload-label conjure__upload-label--toggle" for="default_content_<?php echo esc_attr( $type ); ?>">
							<i aria-hidden="true"></i>
							<span class="conjure__upload-label-content">
								<span class="conjure__upload-title">
									<?php echo esc_html( $option['title'] ); ?>
									<?php if ( ! empty( $option['tooltip'] ) ) : ?>
										<span class="hint--top hint--rounded" tabindex="0" aria-label="<?php echo esc_attr( $option['tooltip'] ); ?>">
											<?php echo wp_kses( $this->wizard_ui->svg( array( 'icon' => 'help' ) ), $this->wizard_ui->svg_allowed_html() ); ?>
										</span>
									<?php endif; ?>
								</span>
								<span class="conjure__upload-description"><?php echo esc_html( $option['description'] ); ?></span>
							</span>
						</label>
					<?php else : ?>
						<div class="conjure__upload-label">
							<button
								type="button"
								class="conjure__upload-toggle"
								aria-expanded="false"
								aria-controls="conjure_upload_zone_<?php echo esc_attr( $type ); ?>"
								aria-label="<?php echo esc_attr( sprintf( /* translators: %s: upload section title. */ __( 'Toggle upload area for %s', 'conjurewp' ), $option['title'] ) ); ?>"
							>
								<i aria-hidden="true"></i>
							</button>
							<span class="conjure__upload-label-content">
								<span class="conjure__upload-title">
									<?php echo esc_html( $option['title'] ); ?>
									<?php if ( ! empty( $option['tooltip'] ) ) : ?>
										<span class="hint--top hint--rounded" tabindex="0" aria-label="<?php echo esc_attr( $option['tooltip'] ); ?>">
											<?php echo wp_kses( $this->wizard_ui->svg( array( 'icon' => 'help' ) ), $this->wizard_ui->svg_allowed_html() ); ?>
										</span>
									<?php endif; ?>
								</span>
								<span class="conjure__upload-description"><?php echo esc_html( $option['description'] ); ?></span>
							</span>
						</div>

						<?php
						// Markup is built from sanitised plugin options; kses strips
						// the tabindex/ARIA attributes and SVG icons the UI needs.
						echo $this->render_upload_zone_markup( $type, $option, $has_file, $file_info ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					<?php endif; ?>

				</div>
			</li>

		<?php endforeach; ?>

		<?php
		return ob_get_clean();
	}

	/**
	 * Retrieve manual upload section configuration.
	 *
	 * @param array $uploaded_files Files stored in transient storage.
	 * @return array
	 */
	public function get_manual_upload_sections( $uploaded_files = array() ) {
		return $this->get_upload_options( $uploaded_files );
	}

	/**
	 * Render upload zone markup for a section (used by import step refresh).
	 *
	 * @param string     $type      Upload type key.
	 * @param array      $option    Upload option configuration.
	 * @param bool       $has_file  Whether a file is already stored.
	 * @param array|null $file_info Information about the stored file.
	 * @return string
	 */
	public function render_upload_zone_markup( $type, $option, $has_file, $file_info ) {
		return $this->render_upload_zone_markup_internal( $type, $option, $has_file, $file_info );
	}

	/**
	 * Retrieve the upload configuration for each content type.
	 *
	 * @param array $uploaded_files Files stored in transient storage.
	 * @return array
	 */
	private function get_upload_options( $uploaded_files ) {
		$upload_options = array(
			'content' => array(
				'title'       => esc_html__( 'Content', 'conjurewp' ),
				'description' => esc_html__( 'Posts, pages, and site structure', 'conjurewp' ),
				'accept'      => '.xml',
			),
			'images'  => array(
				'title'          => esc_html__( 'Images & Media', 'conjurewp' ),
				'description'    => esc_html__( 'Upload a .zip of media files, or leave empty to download images from content.xml', 'conjurewp' ),
				'tooltip'        => esc_html__( 'Upload a local media .zip, or leave empty to fetch attachments from your content export. Uncheck to skip images.', 'conjurewp' ),
				'accept'         => '.zip',
				'fetch_fallback' => true,
			),
			'widgets' => array(
				'title'       => esc_html__( 'Widgets', 'conjurewp' ),
				'description' => esc_html__( 'Sidebar widgets and widget areas', 'conjurewp' ),
				'accept'      => '.json,.wie',
			),
			'options' => array(
				'title'       => esc_html__( 'Theme Options', 'conjurewp' ),
				'description' => esc_html__( 'Customiser settings and theme options', 'conjurewp' ),
				'accept'      => '.dat,.json',
			),
			'sliders' => array(
				'title'       => esc_html__( 'Revolution Slider', 'conjurewp' ),
				'description' => esc_html__( 'Revolution Slider packages (.zip)', 'conjurewp' ),
				'accept'      => '.zip',
			),
			'redux'   => array(
				'title'       => esc_html__( 'Redux Options', 'conjurewp' ),
				'description' => esc_html__( 'Redux framework settings', 'conjurewp' ),
				'accept'      => '.json',
			),
			'menus'   => array(
				'title'       => esc_html__( 'Menus', 'conjurewp' ),
				'description' => esc_html__( 'Navigation menu assignments', 'conjurewp' ),
				'accept'      => '.json',
			),
		);

		if ( class_exists( 'ACF' ) || function_exists( 'acf' ) ) {
			$upload_options['acf_json'] = array(
				'title'       => esc_html__( 'ACF JSON', 'conjurewp' ),
				'description' => esc_html__( 'Upload ACF field group .json files or a .zip containing an acf-json folder', 'conjurewp' ),
				'tooltip'     => esc_html__( 'Files are placed in your theme\'s ACF local JSON folder so field groups can sync from the filesystem.', 'conjurewp' ),
				'accept'      => '.json,.zip',
			);
		}

		if ( class_exists( 'GFAPI' ) || class_exists( 'GFForms' ) ) {
			$upload_options['gf_forms']   = array(
				'title'       => esc_html__( 'Gravity Forms', 'conjurewp' ),
				'description' => esc_html__( 'Import exported Gravity Forms (.json or .xml from Forms → Import/Export)', 'conjurewp' ),
				'tooltip'     => esc_html__( 'Upload a form export file or a .zip of multiple exports. Forms are created in Gravity Forms on this site.', 'conjurewp' ),
				'accept'      => '.json,.xml,.zip',
			);
			$upload_options['gf_entries'] = array(
				'title'       => esc_html__( 'Gravity Forms Entries', 'conjurewp' ),
				'description' => esc_html__( 'Import form entries (.json recommended, or .csv from the entries export)', 'conjurewp' ),
				'tooltip'     => esc_html__( 'Import forms first. JSON should include form_id per entry (or use WP-CLI json export). CSV maps columns to field labels on an existing form.', 'conjurewp' ),
				'accept'      => '.json,.csv,.zip',
			);
		}

		if ( class_exists( 'Conjure_Connector_Upload_Registry' ) ) {
			$upload_options = array_merge( $upload_options, Conjure_Connector_Upload_Registry::get_upload_sections() );
		}

		return apply_filters( 'conjure_manual_upload_sections', $upload_options, $uploaded_files );
	}

	/**
	 * Render the reusable upload zone markup.
	 *
	 * @param string     $type      Upload type key.
	 * @param array      $option    Upload option configuration.
	 * @param bool       $has_file  Whether a file is already stored.
	 * @param array|null $file_info Information about the stored file.
	 * @return string
	 */
	private function render_upload_zone_markup_internal( $type, $option, $has_file, $file_info ) {
		$file_name = $has_file && ! empty( $file_info['name'] ) ? $file_info['name'] : '';
		$file_size = $has_file && ! empty( $file_info['size'] ) ? size_format( $file_info['size'] ) : '';

		ob_start();
		?>
		<div id="conjure_upload_zone_<?php echo esc_attr( $type ); ?>" class="conjure__upload-zone <?php echo $has_file ? 'has-file' : ''; ?>"
			data-type="<?php echo esc_attr( $type ); ?>"
			data-accept="<?php echo esc_attr( isset( $option['accept'] ) ? $option['accept'] : '' ); ?>">

			<div
				class="conjure__upload-prompt <?php echo $has_file ? 'is-hidden' : ''; ?>"
				role="button"
				tabindex="0"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: upload section title. */ __( 'Select a file for %s', 'conjurewp' ), $option['title'] ) ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
					<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
					<polyline points="17 8 12 3 7 8"></polyline>
					<line x1="12" y1="3" x2="12" y2="15"></line>
				</svg>
				<p class="conjure__upload-text">
					<strong><?php esc_html_e( 'Click to select file', 'conjurewp' ); ?></strong>
					<span class="conjure__upload-file-type"><?php echo esc_html( $option['accept'] ); ?></span>
				</p>
			</div>

			<div class="conjure__upload-success <?php echo $has_file ? '' : 'is-hidden'; ?>" role="status" aria-live="polite">
				<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<polyline points="20 6 9 17 4 12"></polyline>
				</svg>
				<div class="conjure__file-info">
					<strong class="conjure__file-name"><?php echo esc_html( $file_name ); ?></strong>
					<span class="conjure__file-size"><?php echo esc_html( $file_size ); ?></span>
				</div>
				<button type="button" class="conjure__remove-file <?php echo $has_file ? '' : 'is-hidden'; ?>" data-type="<?php echo esc_attr( $type ); ?>" title="<?php esc_attr_e( 'Remove file', 'conjurewp' ); ?>" aria-label="<?php esc_attr_e( 'Remove uploaded file', 'conjurewp' ); ?>">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
						<line x1="18" y1="6" x2="6" y2="18"></line>
						<line x1="6" y1="6" x2="18" y2="18"></line>
					</svg>
				</button>
			</div>

			<div class="conjure__upload-progress is-hidden" role="status" aria-live="polite">
				<div class="conjure__progress-bar-small" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="<?php esc_attr_e( 'Upload progress', 'conjurewp' ); ?>">
					<div class="conjure__progress-fill"></div>
				</div>
				<span class="conjure__upload-status"><?php esc_html_e( 'Uploading...', 'conjurewp' ); ?></span>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}

