<?php
/**
 * Deterministic import failure diagnosis from logs and known error patterns.
 *
 * @package ConjureWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules-based import diagnostics (AI optional later via filter).
 */
class Conjure_Import_Diagnostics {

	/**
	 * Diagnose from a message / log snippet.
	 *
	 * @param string $message Error or log text.
	 * @param array  $context Extra context (memory, etc.).
	 * @return array{code:string,title:string,steps:array,source:string}
	 */
	public static function diagnose( $message, array $context = array() ) {
		$message = (string) $message;
		$lower   = strtolower( $message );

		$rules = array(
			array(
				'code'    => 'memory_exhausted',
				'match'   => array( 'allowed memory size', 'memory exhausted', 'out of memory' ),
				'title'   => __( 'PHP ran out of memory during import', 'ConjureWP' ),
				'steps'   => array(
					__( 'Increase PHP memory_limit to at least 256M (512M recommended).', 'ConjureWP' ),
					__( 'Import on staging or via WP-CLI to avoid browser timeouts.', 'ConjureWP' ),
				),
			),
			array(
				'code'    => 'max_execution',
				'match'   => array( 'maximum execution time', 'max_execution_time', 'timed out' ),
				'title'   => __( 'Import timed out', 'ConjureWP' ),
				'steps'   => array(
					__( 'Raise max_execution_time to 300 or higher.', 'ConjureWP' ),
					__( 'Use WP-CLI: wp conjure import --demo=…', 'ConjureWP' ),
				),
			),
			array(
				'code'    => 'missing_plugin',
				'match'   => array( 'woocommerce', 'class not found', 'call to undefined' ),
				'title'   => __( 'A required plugin or class is missing', 'ConjureWP' ),
				'steps'   => array(
					__( 'Install and activate plugins required by the selected demo first.', 'ConjureWP' ),
					__( 'Re-run the Plugins step, then retry content import.', 'ConjureWP' ),
				),
			),
			array(
				'code'    => 'disk_full',
				'match'   => array( 'no space left', 'disk quota', 'unable to write' ),
				'title'   => __( 'Disk space or write permission problem', 'ConjureWP' ),
				'steps'   => array(
					__( 'Free disk space on the host.', 'ConjureWP' ),
					__( 'Ensure wp-content/uploads is writable.', 'ConjureWP' ),
				),
			),
			array(
				'code'    => 'download_failed',
				'match'   => array( 'download failed', 'could not resolve', 'ssl', 'http error' ),
				'title'   => __( 'Remote file download failed', 'ConjureWP' ),
				'steps'   => array(
					__( 'Check outbound HTTPS access from the server.', 'ConjureWP' ),
					__( 'Host demo files locally in the theme ConjureWP-demos folder.', 'ConjureWP' ),
				),
			),
			array(
				'code'    => 'xml_parse',
				'match'   => array( 'xml', 'parser', 'not well-formed', 'wxr' ),
				'title'   => __( 'Demo XML appears invalid or truncated', 'ConjureWP' ),
				'steps'   => array(
					__( 'Re-download or re-export the WXR file.', 'ConjureWP' ),
					__( 'Confirm the file is complete and UTF-8 encoded.', 'ConjureWP' ),
				),
			),
		);

		/**
		 * Filter diagnostic rules (deterministic). Prefer extending rules over free-form AI.
		 *
		 * @param array $rules Rules list.
		 */
		$rules = apply_filters( 'conjure_import_diagnostic_rules', $rules );

		foreach ( $rules as $rule ) {
			foreach ( (array) $rule['match'] as $needle ) {
				if ( false !== strpos( $lower, strtolower( $needle ) ) ) {
					$diagnosis = array(
						'code'   => $rule['code'],
						'title'  => $rule['title'],
						'steps'  => $rule['steps'],
						'source' => 'rules',
					);
					/**
					 * Filter a matched diagnosis. AI may enrich but must keep `source` audited.
					 *
					 * @param array  $diagnosis Diagnosis.
					 * @param string $message   Original message.
					 * @param array  $context   Context.
					 */
					return apply_filters( 'conjure_import_diagnosis', $diagnosis, $message, $context );
				}
			}
		}

		$fallback = array(
			'code'   => 'unknown',
			'title'  => __( 'Import failed for an unrecognised reason', 'ConjureWP' ),
			'steps'  => array(
				__( 'Open Tools → ConjureWP Logs and review the latest errors.', 'ConjureWP' ),
				__( 'Retry after checking server health on the content step.', 'ConjureWP' ),
				__( 'Contact your theme author with the log excerpt if it persists.', 'ConjureWP' ),
			),
			'source' => 'rules',
		);

		return apply_filters( 'conjure_import_diagnosis', $fallback, $message, $context );
	}

	/**
	 * Diagnose the latest import report message if present.
	 *
	 * @return array|null
	 */
	public static function diagnose_latest_report() {
		if ( ! function_exists( 'conjurewp_get_import_reports' ) ) {
			return null;
		}
		$reports = conjurewp_get_import_reports( 1 );
		if ( empty( $reports[0] ) ) {
			return null;
		}
		$report = $reports[0];
		if ( empty( $report['has_failures'] ) && ( empty( $report['status'] ) || 'completed' === $report['status'] ) ) {
			return null;
		}
		$message = isset( $report['message'] ) ? $report['message'] : '';
		if ( ! empty( $report['error'] ) ) {
			$message .= ' ' . $report['error'];
		}
		return self::diagnose( $message, $report );
	}
}
