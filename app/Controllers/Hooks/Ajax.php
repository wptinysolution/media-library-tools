<?php
/**
 * Ajax action handlers.
 *
 * @package TinySolutions\mlt
 */

namespace TinySolutions\mlt\Controllers\Hooks;

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit( 'This script cannot be accessed directly.' );
}

use TinySolutions\mlt\Helpers\Fns;
use TinySolutions\mlt\Modules\Rubbish\RubbishScanner;
use TinySolutions\mlt\Modules\Duplicate\DuplicateScanner;
use TinySolutions\mlt\Modules\Duplicate\DuplicateTrash;
use TinySolutions\mlt\Abilities\McpAccess;
use TinySolutions\mlt\Modules\Mcp\McpConnection;
use TinySolutions\mlt\Modules\Rename\RenameModule;
use TinySolutions\mlt\Modules\Trash\AdminTrash;
use TinySolutions\mlt\Modules\ImageSize\ImageSizeModule;
use TinySolutions\mlt\Modules\UsedWhere\ScanStartLock;
use TinySolutions\mlt\Modules\UsedWhere\UsedWhereScanner;
use TinySolutions\mlt\Modules\UsedWhere\UsageClassifier;
use TinySolutions\mlt\Modules\Regenerate\RegenerateThumbnails;
use TinySolutions\mlt\Modules\ExifData\ExifDataReader;
use TinySolutions\mlt\Modules\ExifData\ExifScanner;
use TinySolutions\mlt\Modules\ExifData\ExifStripper;
use TinySolutions\mlt\Modules\Compress\CompressModule;
use TinySolutions\mlt\Modules\Compress\Conversion\ConvertModule;
use TinySolutions\mlt\Traits\SingletonTrait;
use TinySolutions\mlt\Controllers\Admin\Api;
use TinySolutions\mlt\Controllers\AI\AiApi;
use TinySolutions\mlt\Controllers\AI\OpenRouterModels;
use TinySolutions\mlt\Controllers\AI\ProviderErrors;

defined( 'ABSPATH' ) || exit();

/**
 * WordPress AJAX action handlers.
 */
class Ajax {
	/**
	 * Singleton
	 */
	use SingletonTrait;

	/**
	 * Class Constructor
	 */
	private function __construct() {
		// Directory scan — used by DirectoryModal (legacy action name kept for compatibility).
		add_action( 'wp_ajax_immediately_search_rubbish_file', [ $this, 'search_rubbish_file' ] );

		// Media list / counts.
		add_action( 'wp_ajax_tsmlt_get_media', [ $this, 'get_media' ] );
		add_action( 'wp_ajax_tsmlt_media_count', [ $this, 'media_count' ] );
		add_action( 'wp_ajax_tsmlt_update_single_media', [ $this, 'update_single_media' ] );
		add_action( 'wp_ajax_tsmlt_bulk_submit', [ $this, 'media_submit_bulk_action' ] );

		// Filters / options.
		add_action( 'wp_ajax_tsmlt_get_dates', [ $this, 'get_dates' ] );
		add_action( 'wp_ajax_tsmlt_get_terms', [ $this, 'get_terms' ] );
		add_action( 'wp_ajax_tsmlt_get_options', [ $this, 'get_options' ] );
		add_action( 'wp_ajax_tsmlt_update_option', [ $this, 'update_option' ] );

		// Rubbish / unlisted files.
		add_action( 'wp_ajax_tsmlt_get_rubbish_filetype', [ $this, 'get_rubbish_filetype' ] );
		add_action( 'wp_ajax_tsmlt_get_rubbish_file', [ $this, 'get_rubbish_file' ] );
		add_action( 'wp_ajax_tsmlt_get_dir_list', [ $this, 'get_dir_list' ] );
		add_action( 'wp_ajax_tsmlt_start_rubbish_scan', [ $this, 'start_rubbish_scan' ] );
		add_action( 'wp_ajax_tsmlt_rescan_dir', [ $this, 'rescan_dir' ] );
		add_action( 'wp_ajax_tsmlt_search_file_by_dir', [ $this, 'search_file_by_dir' ] );
		add_action( 'wp_ajax_tsmlt_truncate_unlisted_file', [ $this, 'truncate_unlisted_file' ] );
		add_action( 'wp_ajax_tsmlt_get_empty_directories', [ $this, 'get_empty_directories' ] );
		add_action( 'wp_ajax_tsmlt_delete_empty_directory', [ $this, 'delete_empty_directory' ] );

		// Schedule / image sizes / plugins.
		add_action( 'wp_ajax_tsmlt_clear_schedule', [ $this, 'clear_schedule' ] );
		add_action( 'wp_ajax_tsmlt_get_registered_image_sizes', [ $this, 'get_registered_image_sizes' ] );
		add_action( 'wp_ajax_tsmlt_get_plugin_list', [ $this, 'get_plugin_list' ] );

		// AI content generation.
		add_action( 'wp_ajax_tsmlt_ai_generate', [ $this, 'ai_generate' ] );
		add_action( 'wp_ajax_tsmlt_ai_check_openrouter_model', [ $this, 'ai_check_openrouter_model' ] );

		// Duplicate detection.
		add_action( 'wp_ajax_tsmlt_duplicate_scan_batch', [ $this, 'duplicate_scan_batch' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_get_results', [ $this, 'duplicate_get_results' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_get_status', [ $this, 'duplicate_get_status' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_clear', [ $this, 'duplicate_clear' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_trash', [ $this, 'duplicate_trash' ] );
		add_action( 'wp_ajax_tsmlt_mcp_save_access', [ $this, 'mcp_save_access' ] );
		add_action( 'wp_ajax_tsmlt_mcp_create_credentials', [ $this, 'mcp_create_credentials' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_scan_start', [ $this, 'duplicate_scan_start' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_scan_cancel', [ $this, 'duplicate_scan_cancel' ] );
		add_action( 'wp_ajax_tsmlt_duplicate_scan_get_progress', [ $this, 'duplicate_scan_get_progress' ] );

		// Used-Where image usage tracking.
		add_action( 'wp_ajax_tsmlt_used_where_scan_batch', [ $this, 'used_where_scan_batch' ] );
		add_action( 'wp_ajax_tsmlt_used_where_scan_start', [ $this, 'used_where_scan_start' ] );
		add_action( 'wp_ajax_tsmlt_used_where_scan_cancel', [ $this, 'used_where_scan_cancel' ] );
		add_action( 'wp_ajax_tsmlt_used_where_scan_acknowledge', [ $this, 'used_where_scan_acknowledge' ] );
		add_action( 'wp_ajax_tsmlt_used_where_get_results', [ $this, 'used_where_get_results' ] );
		add_action( 'wp_ajax_tsmlt_used_where_get_status', [ $this, 'used_where_get_status' ] );
		add_action( 'wp_ajax_tsmlt_used_where_clear', [ $this, 'used_where_clear' ] );
		add_action( 'wp_ajax_tsmlt_used_where_bulk_delete', [ $this, 'used_where_bulk_delete' ] );
		add_action( 'wp_ajax_tsmlt_used_where_trash', [ $this, 'used_where_trash' ] );
		add_action( 'wp_ajax_tsmlt_used_where_untrash', [ $this, 'used_where_untrash' ] );
		add_action( 'wp_ajax_tsmlt_used_where_get_trashed', [ $this, 'used_where_get_trashed' ] );

		// Regenerate thumbnails.
		add_action( 'wp_ajax_tsmlt_regenerate_batch', [ $this, 'regenerate_batch' ] );
		add_action( 'wp_ajax_tsmlt_regenerate_get_status', [ $this, 'regenerate_get_status' ] );
		add_action( 'wp_ajax_tsmlt_regenerate_start', [ $this, 'regenerate_start' ] );
		add_action( 'wp_ajax_tsmlt_regenerate_get_progress', [ $this, 'regenerate_get_progress' ] );
		add_action( 'wp_ajax_tsmlt_regenerate_cancel', [ $this, 'regenerate_cancel' ] );

		// EXIF data reading.
		add_action( 'wp_ajax_tsmlt_get_exif_data', [ $this, 'get_exif_data' ] );

		// EXIF scanning.
		add_action( 'wp_ajax_tsmlt_exif_scan_batch', [ $this, 'exif_scan_batch' ] );
		add_action( 'wp_ajax_tsmlt_exif_get_status', [ $this, 'exif_get_status' ] );
		add_action( 'wp_ajax_tsmlt_exif_clear_scan', [ $this, 'exif_clear_scan' ] );
		add_action( 'wp_ajax_tsmlt_exif_scan_start', [ $this, 'exif_scan_start' ] );
		add_action( 'wp_ajax_tsmlt_exif_scan_cancel', [ $this, 'exif_scan_cancel' ] );
		add_action( 'wp_ajax_tsmlt_exif_scan_get_progress', [ $this, 'exif_scan_get_progress' ] );
		add_action( 'wp_ajax_tsmlt_exif_get_results', [ $this, 'exif_get_results' ] );

		// EXIF stripping (single image — free feature).
		add_action( 'wp_ajax_tsmlt_strip_exif_single', [ $this, 'strip_exif_single' ] );
		add_action( 'wp_ajax_tsmlt_exif_strip_single', [ $this, 'strip_exif_single' ] );
		add_action( 'wp_ajax_tsmlt_check_strippable_exif', [ $this, 'check_strippable_exif' ] );

		// Image compression.
		add_action( 'wp_ajax_tsmlt_compression_get_settings', [ $this, 'compression_get_settings' ] );
		add_action( 'wp_ajax_tsmlt_compression_save_settings', [ $this, 'compression_save_settings' ] );
		add_action( 'wp_ajax_tsmlt_compression_start', [ $this, 'compression_start' ] );
		add_action( 'wp_ajax_tsmlt_compression_get_library_status', [ $this, 'compression_get_library_status' ] );
		add_action( 'wp_ajax_tsmlt_compression_start_library', [ $this, 'compression_start_library' ] );
		add_action( 'wp_ajax_tsmlt_compression_get_progress', [ $this, 'compression_get_progress' ] );
		add_action( 'wp_ajax_tsmlt_compression_process_batch', [ $this, 'compression_process_batch' ] );
		add_action( 'wp_ajax_tsmlt_compression_cancel', [ $this, 'compression_cancel' ] );
		add_action( 'wp_ajax_tsmlt_compression_retry', [ $this, 'compression_retry' ] );
		add_action( 'wp_ajax_tsmlt_compression_reset', [ $this, 'compression_reset' ] );
		add_action( 'wp_ajax_tsmlt_compression_compress_single', [ $this, 'compression_compress_single' ] );
		add_action( 'wp_ajax_tsmlt_compression_restore_single', [ $this, 'compression_restore_single' ] );
		add_action( 'wp_ajax_tsmlt_compression_get_attachment', [ $this, 'compression_get_attachment' ] );
		add_action( 'wp_ajax_tsmlt_compression_get_bulk', [ $this, 'compression_get_bulk' ] );

		// Image format conversion (WebP / AVIF).
		add_action( 'wp_ajax_tsmlt_conversion_get_capabilities', [ $this, 'conversion_get_capabilities' ] );
		add_action( 'wp_ajax_tsmlt_conversion_save_settings', [ $this, 'conversion_save_settings' ] );
		add_action( 'wp_ajax_tsmlt_conversion_start', [ $this, 'conversion_start' ] );
		add_action( 'wp_ajax_tsmlt_conversion_start_library', [ $this, 'conversion_start_library' ] );
		add_action( 'wp_ajax_tsmlt_conversion_get_library_status', [ $this, 'conversion_get_library_status' ] );
		add_action( 'wp_ajax_tsmlt_conversion_convert_single', [ $this, 'conversion_convert_single' ] );
		add_action( 'wp_ajax_tsmlt_conversion_get_attachment', [ $this, 'conversion_get_attachment' ] );
		add_action( 'wp_ajax_tsmlt_conversion_get_bulk', [ $this, 'conversion_get_bulk' ] );
		add_action( 'wp_ajax_tsmlt_conversion_delete', [ $this, 'conversion_delete' ] );
		add_action( 'wp_ajax_tsmlt_conversion_regenerate', [ $this, 'conversion_regenerate' ] );

		// Nonce refresh — long-running scans can outlive the 12-hour nonce window.
		// Capability-gated, no nonce required (chicken-and-egg).
		add_action( 'wp_ajax_tsmlt_refresh_nonce', [ $this, 'refresh_nonce' ] );
	}

	// -------------------------------------------------------------------------
	// Security helpers
	// -------------------------------------------------------------------------

	/**
	 * Enforce that this is a genuine, POST-only, admin AJAX request made by a
	 * logged-in user with the manage_options capability.
	 *
	 * Returns the decoded params array on success.
	 * Terminates with wp_die() on any failure — no code path continues after a
	 * failed check.
	 *
	 * @return array
	 */
	private function verify_and_get_params(): array {
		// Must be an actual AJAX request routed through admin-ajax.php.
		if ( ! wp_doing_ajax() ) {
			wp_die( esc_html__( 'Invalid request.', 'media-library-tools' ), 400 );
		}

		// Must be a POST request — reject GET/HEAD/etc.
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Method not allowed.', 'media-library-tools' ), 405 );
		}

		// Verify the nonce — dies with 403 on failure.
		check_ajax_referer( Fns::NONCE_ID, 'nonce' );

		// Verify the user capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Unauthorized.', 'media-library-tools' ) ], 403 );
		}

		// Decode the JSON params payload.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON blob; each field sanitized inside handler methods.
		$raw    = isset( $_POST['params'] ) ? wp_unslash( $_POST['params'] ) : '{}';
		$params = json_decode( $raw, true );

		if ( ! is_array( $params ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Malformed request payload.', 'media-library-tools' ) ], 400 );
		}

		return $params;
	}

	/**
	 * Wrap the result from an Api method and send as AJAX success response.
	 *
	 * @param mixed $result Data returned by an Api method.
	 *
	 * @return void
	 */
	private function send( $result ): void {
		wp_send_json_success( $result );
	}

	/**
	 * Mint a fresh nonce for the calling admin user.
	 *
	 * Long-running batch scans (Used-Where, Duplicate, EXIF, Regenerate) can
	 * outlive the 12-hour nonce window. The frontend calls this endpoint when a
	 * batch fails with a stale-nonce error, then retries the original action.
	 *
	 * Cannot rely on `verify_and_get_params()` because that requires a valid
	 * nonce — instead we gate on auth + capability, which is the same posture
	 * every other endpoint enforces. Returning a nonce to a lower-role user
	 * would be useless (nonces are bound to user ID + action and the action
	 * endpoints all require manage_options anyway), but we still refuse so we
	 * never expose the value below the role boundary.
	 *
	 * @return void
	 */
	public function refresh_nonce(): void {
		if ( ! wp_doing_ajax() ) {
			wp_die( esc_html__( 'Invalid request.', 'media-library-tools' ), 400 );
		}

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Method not allowed.', 'media-library-tools' ), 405 );
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Unauthorized.', 'media-library-tools' ) ], 403 );
		}

		wp_send_json_success( [ 'nonce' => wp_create_nonce( Fns::NONCE_ID ) ] );
	}

	// -------------------------------------------------------------------------
	// Legacy handler — DirectoryModal directory scan
	// -------------------------------------------------------------------------

	/**
	 * Scan rubbish file cron job — called by DirectoryModal.
	 *
	 * @return void
	 */
	public function search_rubbish_file(): void {
		if ( ! wp_doing_ajax() ) {
			wp_die( esc_html__( 'Invalid request.', 'media-library-tools' ), 400 );
		}

		check_ajax_referer( Fns::NONCE_ID, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Unauthorized.', 'media-library-tools' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via array_map below.
		$raw_skip = isset( $_POST['skip'] ) ? wp_unslash( $_POST['skip'] ) : [];
		$skip     = is_array( $raw_skip ) ? array_map( 'sanitize_text_field', $raw_skip ) : [];

		RubbishScanner::scan_rubbish_file_cron_job( $skip );

		$dirlist = get_option( 'tsmlt_get_directory_list', [] );
		$dir     = [];
		if ( ! empty( $dirlist ) ) {
			foreach ( $dirlist as $key => $item ) {
				$fully_scanned = ( absint( $item['total_items'] ) && absint( $item['total_items'] ) <= absint( $item['counted'] ) )
					|| ( absint( $item['total_items'] ) === 0 && ! empty( $item['scanned'] ) );
				if ( $fully_scanned ) {
					continue;
				}
				if ( 'available' !== ( $item['status'] ?? 'available' ) ) {
					continue;
				}
				if ( in_array( $key, $skip, true ) ) {
					continue;
				}
				$dir[ $key ] = $item;
			}
		}
		wp_send_json_success(
			[
				'dirList'       => $dir,
				'dirStatusList' => $dirlist,
			]
		);
	}

	// -------------------------------------------------------------------------
	// Media
	// -------------------------------------------------------------------------

	/** @return void */
	public function get_media(): void {
		$params = $this->verify_and_get_params();
		$this->send( Api::instance()->get_media( $params ) );
	}

	/** @return void */
	public function media_count(): void {
		$this->verify_and_get_params();
		$this->send( Api::instance()->media_count() );
	}

	/** @return void */
	public function update_single_media(): void {
		$params = $this->verify_and_get_params();
		$this->send( RenameModule::instance()->update_single_media( $params ) );
	}

	/** @return void */
	public function media_submit_bulk_action(): void {
		$params = $this->verify_and_get_params();
		$this->send( Api::instance()->media_submit_bulk_action( $params ) );
	}

	// -------------------------------------------------------------------------
	// Filters / Options
	// -------------------------------------------------------------------------

	/** @return void */
	public function get_dates(): void {
		$this->verify_and_get_params();
		$this->send( Api::instance()->get_dates() );
	}

	/** @return void */
	public function get_terms(): void {
		$this->verify_and_get_params();
		$this->send( Api::instance()->get_terms() );
	}

	/** @return void */
	public function get_options(): void {
		$this->verify_and_get_params();
		$this->send( Api::instance()->get_options() );
	}

	/** @return void */
	public function update_option(): void {
		$params = $this->verify_and_get_params();
		$this->send( Api::instance()->update_option( $params ) );
	}

	// -------------------------------------------------------------------------
	// Rubbish / Unlisted files
	// -------------------------------------------------------------------------

	/** @return void */
	public function get_rubbish_filetype(): void {
		$this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->get_rubbish_filetype() );
	}

	/** @return void */
	public function get_rubbish_file(): void {
		$params = $this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->get_rubbish_file( $params ) );
	}

	/** @return void */
	public function get_dir_list(): void {
		$this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->get_dir_list() );
	}

	/** @return void */
	public function start_rubbish_scan(): void {
		$this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->start_scan() );
	}

	/** @return void */
	public function rescan_dir(): void {
		$params = $this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->rescan_dir( $params ) );
	}

	/** @return void */
	public function search_file_by_dir(): void {
		$params = $this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->immediately_search_rubbish_file( $params ) );
	}

	/** @return void */
	public function truncate_unlisted_file(): void {
		$this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->delete_all_rows_in_unlisted_file() );
	}

	/** @return void */
	public function get_empty_directories(): void {
		$this->verify_and_get_params();
		$dirs = RubbishScanner::get_empty_directories();
		$this->send( [ 'updated' => true, 'directories' => $dirs ] );
	}

	/** @return void */
	public function delete_empty_directory(): void {
		$params = $this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->delete_empty_directory( $params ) );
	}

	// -------------------------------------------------------------------------
	// Schedule / Image sizes / Plugins
	// -------------------------------------------------------------------------

	/** @return void */
	public function clear_schedule(): void {
		$this->verify_and_get_params();
		$this->send( RubbishScanner::instance()->clear_schedule() );
	}

	/** @return void */
	public function get_registered_image_sizes(): void {
		$this->verify_and_get_params();
		$this->send( ImageSizeModule::instance()->get_registered_image_size() );
	}

	/** @return void */
	public function get_plugin_list(): void {
		$this->verify_and_get_params();
		$this->send( Api::instance()->get_plugin_list() );
	}

	// -------------------------------------------------------------------------
	// AI content generation
	// -------------------------------------------------------------------------

	/** @return void */
	public function ai_generate(): void {
		$params        = $this->verify_and_get_params();
		$attachment_id = absint( $params['attachment_id'] ?? 0 );
		$field_type    = sanitize_key( $params['field_type'] ?? '' );
		try {
			$result = ( new AiApi() )->generate(
				[
					'attachment_id' => $attachment_id,
					'field_type'    => $field_type,
					// One-off instruction from the AI popup; sanitised in generate().
					'instruction'   => $params['instruction'] ?? '',
				]
			);
		} catch ( \Throwable $e ) {
			wp_send_json_error( [ 'message' => ProviderErrors::from_throwable( $e ) ] );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Report whether an OpenRouter model exists and accepts images.
	 *
	 * @return void
	 */
	public function ai_check_openrouter_model(): void {
		$params = $this->verify_and_get_params();
		wp_send_json_success( OpenRouterModels::check( $params['model'] ?? '' ) );
	}

	// -------------------------------------------------------------------------
	// Duplicate detection
	// -------------------------------------------------------------------------

	/** @return void */
	public function duplicate_scan_batch(): void {
		$params = $this->verify_and_get_params();
		$offset = absint( $params['offset'] ?? 0 );
		$batch  = absint( $params['batch_size'] ?? 50 );
		$this->send( DuplicateScanner::instance()->scan_batch( $offset, $batch ) );
	}

	/** @return void */
	public function duplicate_get_results(): void {
		$params = $this->verify_and_get_params();
		$result = DuplicateScanner::instance()->get_duplicates( $params );
		wp_send_json_success( json_decode( $result, true ) );
	}

	/** @return void */
	public function duplicate_get_status(): void {
		$this->verify_and_get_params();
		$this->send( DuplicateScanner::instance()->get_scan_status() );
	}

	/** @return void */
	public function duplicate_clear(): void {
		$this->verify_and_get_params();
		$this->send( DuplicateScanner::instance()->clear_scan() );
	}

	/**
	 * Move one duplicate image to the trash (never a permanent delete).
	 *
	 * @return void
	 */
	public function duplicate_trash(): void {
		$params = $this->verify_and_get_params();
		$this->send( DuplicateTrash::instance()->trash( absint( $params['attachment_id'] ?? 0 ) ) );
	}

	/**
	 * Turn MCP access off or on (MCP page).
	 *
	 * @return void
	 */
	public function mcp_save_access(): void {
		$params = $this->verify_and_get_params();
		if ( ! isset( $params['disabled'] ) || ! is_bool( $params['disabled'] ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Invalid setting.', 'media-library-tools' ) ], 400 );
		}
		if ( ! McpAccess::set_disabled( $params['disabled'] ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'The setting could not be saved.', 'media-library-tools' ) ], 500 );
		}
		$this->send( McpConnection::instance()->settings() );
	}

	/**
	 * Create an Application Password for an MCP client (MCP page), after
	 * the user confirmed that one will be created.
	 *
	 * @return void
	 */
	public function mcp_create_credentials(): void {
		$params = $this->verify_and_get_params();
		nocache_headers();
		if ( true !== ( $params['consent'] ?? null ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Confirm that an Application Password will be created.', 'media-library-tools' ) ], 400 );
		}
		$result = McpConnection::instance()->create_credentials( is_string( $params['client'] ?? null ) ? $params['client'] : '' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 403 );
		}
		$this->send( $result );
	}

	/** @return void */
	public function duplicate_scan_start(): void {
		$this->verify_and_get_params();
		$this->send( DuplicateScanner::instance()->start() );
	}

	/** @return void */
	public function duplicate_scan_cancel(): void {
		$this->verify_and_get_params();
		$this->send( DuplicateScanner::instance()->cancel() );
	}

	/** @return void */
	public function duplicate_scan_get_progress(): void {
		$this->verify_and_get_params();
		$this->send( DuplicateScanner::instance()->get_progress() );
	}

	// -------------------------------------------------------------------------
	// Used-Where image usage tracking
	// -------------------------------------------------------------------------

	/**
	 * Legacy synchronous scan endpoint, kept for external scripts that drive
	 * a scan request by request: call it with `offset` 0, then with the
	 * returned `processed` as the next `offset`, until `complete` is true.
	 *
	 * Each request runs the scan's next step itself, through the same scan
	 * lifecycle as the Used Where page, cron and MCP (batch lock, offset
	 * claim, transactions on InnoDB, the fallback save elsewhere):
	 * - offset 0 starts a new scan (as Re-scan does: under the start lock,
	 *   wiping earlier results) and runs its first batch now;
	 * - another offset runs the batch at that offset when the running scan
	 *   expects it; otherwise (cron or another client did it first) nothing
	 *   runs and the real progress is returned, so `processed` stays the
	 *   offset to send next;
	 * - once every post is done, the completion cleanup runs in the same
	 *   request, so `complete` means the scan really is complete.
	 * `batch_size` (default 20) is limited to 1–100 posts.
	 *
	 * Response, as before: `{ processed, total, complete }`. A batch that
	 * could not be saved, a scan that stopped (cancelled or failed), or an
	 * offset other than 0 with no scan running is an error with a message,
	 * never a success.
	 *
	 * @return void
	 */
	public function used_where_scan_batch(): void {
		$params  = $this->verify_and_get_params();
		$offset  = absint( $params['offset'] ?? 0 );
		$batch   = max( 1, min( UsedWhereScanner::LEGACY_MAX_BATCH, absint( $params['batch_size'] ?? 20 ) ) );
		$scanner = UsedWhereScanner::instance();

		if ( 0 === $offset ) {
			$this->start_used_where_scan( false );
		} else {
			$state = (string) ( $scanner->get_scan_status()['state'] ?? 'idle' );
			if ( 'complete' !== $state && ! in_array( $state, [ 'queued', 'running' ], true ) ) {
				wp_send_json_error(
					[
						'state'   => $state,
						'message' => esc_html__( 'No usage scan is running (it finished with an error, was cancelled or never started). Start a new scan with offset 0.', 'media-library-tools' ),
					],
					409
				);
			}
		}

		$outcome = $this->legacy_scan_step( $offset, $batch );
		// Every post done: run the completion cleanup now, a few chunks at
		// most (a client sends the returned offset again for the rest).
		for ( $i = 0; $i < 5; $i++ ) {
			$status = $scanner->get_scan_status();
			$active = in_array( (string) ( $status['state'] ?? '' ), [ 'queued', 'running' ], true );
			$done   = (int) ( $status['scanned'] ?? 0 ) >= (int) ( $status['total'] ?? 0 );
			if ( ! $active || ! $done || ! in_array( $outcome, [ 'saved', 'cleanup' ], true ) ) {
				break;
			}
			$outcome = $this->legacy_scan_step( (int) ( $status['scanned'] ?? 0 ), $batch );
		}
		$status = $scanner->get_scan_status();

		if ( 'failed' === $outcome || 'error' === $outcome ) {
			wp_send_json_error(
				[
					'state'   => (string) ( $status['state'] ?? '' ),
					'message' => 'error' === $outcome
						? esc_html__( 'The scan stopped with an error. Start a new scan with offset 0.', 'media-library-tools' )
						: esc_html__( 'The scan batch could not be saved. Nothing was counted; send the same offset again.', 'media-library-tools' ),
				],
				500
			);
		}

		$this->send(
			[
				'processed' => (int) ( $status['scanned'] ?? 0 ),
				'total'     => (int) ( $status['total'] ?? 0 ),
				'complete'  => ! empty( $status['complete'] ),
			]
		);
	}

	/**
	 * Run one legacy step, waiting up to a few seconds while another worker
	 * holds the batch lock (a cron batch of the same scan finishing).
	 *
	 * @param int $offset Offset.
	 * @param int $batch  Batch size.
	 *
	 * @return string UsedWhereScanner step outcome.
	 */
	private function legacy_scan_step( int $offset, int $batch ): string {
		$scanner = UsedWhereScanner::instance();
		for ( $attempt = 0; $attempt < 20; $attempt++ ) {
			$outcome = $scanner->run_legacy_step( $offset, $batch );
			if ( 'busy' !== $outcome ) {
				return $outcome;
			}
			usleep( 250000 );
		}
		return 'busy';
	}

	/**
	 * Start a cron-driven full scan.
	 *
	 * Wipes prior usage data, resets the status row to `queued`, and schedules
	 * the first cron tick. The browser polls used_where_get_status to follow
	 * progress; the scan continues even if the user closes the tab.
	 *
	 * @return void
	 */
	public function used_where_scan_start(): void {
		$this->verify_and_get_params();
		$this->send( $this->start_used_where_scan() );
	}

	/**
	 * Start a cron-driven full scan under the shared start lock, or end the
	 * request with an error when it cannot start.
	 *
	 * @param bool $spawn Poke WP-Cron now (the legacy endpoint runs the first
	 *                    batch itself, so it does not).
	 *
	 * @return array Status snapshot (UsedWhereScanner::get_scan_status()).
	 */
	private function start_used_where_scan( bool $spawn = true ): array {
		// The start lock shared with the tsmlt/start-usage-scan ability: no
		// records are wiped while another request is starting a scan.
		$lock = ScanStartLock::instance()->acquire();
		if ( false === $lock ) {
			wp_send_json_error( [ 'message' => esc_html__( 'The scan could not be started. Please try again.', 'media-library-tools' ) ], 500 );
		}
		if ( null === $lock ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Another scan is being started right now. Please wait a moment and try again.', 'media-library-tools' ) ], 409 );
		}

		try {
			$status = UsedWhereScanner::instance()->start_scheduled_scan();

			// Spawn WP-Cron immediately so the first tick fires now instead of
			// waiting for the next incoming request. Non-blocking — we don't
			// care about the response, only that wp-cron.php is poked.
			if ( $spawn && ! is_wp_error( $status ) ) {
				spawn_cron();
			}
		} finally {
			ScanStartLock::instance()->release( $lock );
		}

		// Not started (the database cannot run scans safely): say why.
		if ( is_wp_error( $status ) ) {
			wp_send_json_error( [ 'message' => esc_html( $status->get_error_message() ) ], 500 );
		}

		return $status;
	}

	/**
	 * Cancel an in-progress cron-driven scan.
	 *
	 * Unschedules every queued tick and marks the status as cancelled. Existing
	 * usage data is preserved (use used_where_clear to wipe).
	 *
	 * @return void
	 */
	public function used_where_scan_cancel(): void {
		$this->verify_and_get_params();
		$this->send( UsedWhereScanner::instance()->cancel_scheduled_scan() );
	}

	/**
	 * Acknowledge the latest terminal scan state.
	 *
	 * Called by the polling UI right after it shows a "scan finished" /
	 * "scan cancelled" / "scan failed" toast on first visit, so the same
	 * toast doesn't fire again on subsequent page loads.
	 *
	 * @return void
	 */
	public function used_where_scan_acknowledge(): void {
		$this->verify_and_get_params();
		$this->send( UsedWhereScanner::instance()->acknowledge_scan_status() );
	}

	/** @return void */
	public function used_where_get_results(): void {
		$params = $this->verify_and_get_params();
		$limit  = absint( $params['limit'] ?? 20 );
		$paged  = absint( $params['offset'] ?? 0 );
		$page   = $paged > 0 ? ( $paged / $limit ) + 1 : 1;
		$filter = sanitize_text_field( $params['filter'] ?? 'used' );
		$filter = in_array( $filter, UsageClassifier::TABS, true ) ? $filter : 'used';
		$search = sanitize_text_field( $params['search'] ?? '' );

		// Used: any recorded usage. Unused: no usage recorded and a verified,
		// complete scan that covered the attachment. Unknown: the rest.
		$context = UsageClassifier::context();
		$extra   = [
			'counts' => UsageClassifier::counts( $search, $context ),
			'scan'   => UsageClassifier::scan_summary( $context ),
		];

		$args = UsageClassifier::query_args( $filter, $search, $context );
		if ( null === $args ) {
			$this->send(
				[
					'usages' => [],
					'total'  => 0,
				] + $extra
			);
			return;
		}
		$args['posts_per_page'] = $limit;
		$args['paged']          = $page;

		$query = new \WP_Query( $args );

		$usages  = [];
		$skipped = 0;

		foreach ( $query->posts as $post ) {
			$stats = UsedWhereScanner::instance()->get_usage_stats( $post->ID );

			// Cross-check: skip false positives.
			// Used tab: skip if meta exists but has 0 actual usages (empty array residue).
			if ( 'used' === $filter && $stats['total_usage'] < 1 ) {
				// Clean up the empty meta.
				delete_post_meta( $post->ID, UsedWhereScanner::META_KEY );
				$skipped++;
				continue;
			}
			// Unused / Unknown tabs: skip if attachment actually has recorded usages.
			if ( 'used' !== $filter && $stats['total_usage'] > 0 ) {
				$skipped++;
				continue;
			}

			// Compute display counts that match the user's mental model.
			//
			// `used_in_posts` — distinct posts that reference this image.
			//
			// `usage_count` — distinct semantic placements. `permalink` and
			// `rendered` are HTML-scan confirmations of placements already
			// detected by structured paths (featured / content / gallery /
			// builder / meta), so they don't add to the count when an owning
			// type is present for the same post. Without this, an image used
			// once on one product reads as "3 usages" because elementor +
			// permalink + rendered all caught it — confusing.
			$incidental_types  = [ 'permalink' => true, 'rendered' => true ];
			$distinct_post_ids = [];
			$has_owning_per_post = []; // post_id => true once an owning type recorded
			$count_keys          = []; // (post_id . ':' . type) for owning, post_id . ':*' for incidental-only

			foreach ( $stats['by_post'] as $usage ) {
				$pid  = (int) ( $usage['post_id'] ?? 0 );
				$type = (string) ( $usage['usage_type'] ?? '' );
				if ( ! $pid ) {
					continue;
				}
				$distinct_post_ids[ $pid ] = true;

				if ( ! isset( $incidental_types[ $type ] ) ) {
					// Owning placement on this post — counts once per (post, type).
					$count_keys[ $pid . ':' . $type ] = true;
					$has_owning_per_post[ $pid ]      = true;
				}
			}
			// Second pass: fold in incidental records only for posts that
			// have NO owning record (otherwise they're confirmation noise).
			foreach ( $stats['by_post'] as $usage ) {
				$pid  = (int) ( $usage['post_id'] ?? 0 );
				$type = (string) ( $usage['usage_type'] ?? '' );
				if ( ! $pid || ! isset( $incidental_types[ $type ] ) ) {
					continue;
				}
				if ( ! isset( $has_owning_per_post[ $pid ] ) ) {
					$count_keys[ $pid . ':*' ] = true;
				}
			}

			$item = [
				'attachment_id'  => $post->ID,
				'title'          => $post->post_title,
				'url'            => wp_get_attachment_url( $post->ID ),
				'mime_type'      => $post->post_mime_type,
				'usage_count'    => count( $count_keys ),
				'usage_by_type'  => $stats['by_type'],
				'used_in_posts'  => count( $distinct_post_ids ),
				'posts'          => $stats['by_post'],
				'classification' => $filter,
			];
			if ( 'unknown' === $filter ) {
				$item['unknown'] = UsageClassifier::diagnose( $post, $context );
			}
			$usages[] = $item;
		}

		$this->send(
			[
				'usages' => $usages,
				'total'  => $query->found_posts - $skipped,
			] + $extra
		);
	}

	/** @return void */
	public function used_where_get_status(): void {
		$this->verify_and_get_params();
		$this->send( UsedWhereScanner::instance()->get_scan_status() );
	}

	/** @return void */
	public function used_where_clear(): void {
		$this->verify_and_get_params();
		$this->send( UsedWhereScanner::instance()->clear_scan() );
	}

	/** @return void */
	public function used_where_bulk_delete(): void {
		$params = $this->verify_and_get_params();
		$ids    = isset( $params['ids'] ) && is_array( $params['ids'] ) ? array_map( 'absint', $params['ids'] ) : [];

		if ( empty( $ids ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'No IDs provided.', 'media-library-tools' ) ], 400 );
		}

		$deleted = 0;
		foreach ( $ids as $attachment_id ) {
			if ( $attachment_id > 0 && wp_delete_attachment( $attachment_id, true ) ) {
				$deleted++;
			}
		}

		$this->send( [ 'deleted' => $deleted ] );
	}

	/**
	 * Move attachments to the WordPress trash (Used Where page). Refused,
	 * with nothing changed, while trash is off (WordPress would delete
	 * instead); otherwise each ID goes through AdminTrash, which skips
	 * anything that is not an attachment the user may delete.
	 *
	 * @return void
	 */
	public function used_where_trash(): void {
		$params = $this->verify_and_get_params();
		$ids    = isset( $params['ids'] ) && is_array( $params['ids'] ) ? array_map( 'absint', $params['ids'] ) : [];

		if ( empty( $ids ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'No IDs provided.', 'media-library-tools' ) ], 400 );
		}
		if ( ! AdminTrash::enabled() ) {
			wp_send_json_error( [ 'message' => esc_html( AdminTrash::disabled_message() ) ], 409 );
		}

		$trashed = [];
		foreach ( $ids as $attachment_id ) {
			if ( $attachment_id > 0 && AdminTrash::trash( $attachment_id ) ) {
				$trashed[] = $attachment_id;
			}
		}

		$this->send( [ 'trashed' => $trashed ] );
	}

	/** @return void */
	public function used_where_untrash(): void {
		$params = $this->verify_and_get_params();
		$ids    = isset( $params['ids'] ) && is_array( $params['ids'] ) ? array_map( 'absint', $params['ids'] ) : [];

		if ( empty( $ids ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'No IDs provided.', 'media-library-tools' ) ], 400 );
		}

		$untrashed = [];
		foreach ( $ids as $attachment_id ) {
			if ( $attachment_id > 0 && wp_untrash_post( $attachment_id ) ) {
				$untrashed[] = $attachment_id;
			}
		}

		$this->send( [ 'untrashed' => $untrashed ] );
	}

	/** @return void */
	public function used_where_get_trashed(): void {
		$params = $this->verify_and_get_params();
		$limit  = absint( $params['limit'] ?? 10 );
		$paged  = absint( $params['offset'] ?? 0 );
		$page   = $paged > 0 ? ( $paged / $limit ) + 1 : 1;
		$search = sanitize_text_field( $params['search'] ?? '' );

		$args = [
			'post_type'      => 'attachment',
			'post_status'    => 'trash',
			'posts_per_page' => $limit,
			'paged'          => $page,
		];

		// Add search parameter if provided.
		if ( $search ) {
			$args['s'] = $search;
		}

		$query = new \WP_Query( $args );
		$items = [];

		foreach ( $query->posts as $post ) {
			$attachment_id = $post->ID;
			// For trashed items, get URL from attached file path (wp_get_attachment_url returns empty for trashed).
			$url = '';
			$attached_file = get_attached_file( $attachment_id );
			if ( $attached_file ) {
				$upload_dir = wp_upload_dir();
				$url = $upload_dir['baseurl'] . '/' . str_replace( $upload_dir['basedir'] . '/', '', $attached_file );
			}

			$items[] = [
				'attachment_id' => $attachment_id,
				'title'         => $post->post_title,
				'url'           => $url,
			];
		}

		$this->send( [ 'items' => $items, 'total' => $query->found_posts ] );
	}

	// -------------------------------------------------------------------------
	// Regenerate Thumbnails
	// -------------------------------------------------------------------------

	/** @return void */
	public function regenerate_batch(): void {
		$params     = $this->verify_and_get_params();
		$offset     = absint( $params['offset'] ?? 0 );
		$batch_size = min( absint( $params['batch_size'] ?? 10 ), 50 );
		$this->send( RegenerateThumbnails::instance()->regenerate_batch( $offset, $batch_size ) );
	}

	/** @return void */
	public function regenerate_get_status(): void {
		$this->verify_and_get_params();

		$sizes      = [];
		$registered = wp_get_registered_image_subsizes();
		foreach ( $registered as $name => $size ) {
			$sizes[] = [
				'name'   => $name,
				'width'  => (int) ( $size['width'] ?? 0 ),
				'height' => (int) ( $size['height'] ?? 0 ),
				'crop'   => ! empty( $size['crop'] ),
			];
		}

		$this->send( [
			'total'       => RegenerateThumbnails::instance()->get_total(),
			'image_sizes' => $sizes,
		] );
	}

	/** @return void */
	public function regenerate_start(): void {
		$this->verify_and_get_params();
		$started = RegenerateThumbnails::instance()->start();
		// A running job is never restarted; the page re-attaches to it.
		$this->send( is_wp_error( $started ) ? RegenerateThumbnails::instance()->get_progress() : $started );
	}

	/** @return void */
	public function regenerate_get_progress(): void {
		$this->verify_and_get_params();
		$this->send( RegenerateThumbnails::instance()->get_progress() );
	}

	/** @return void */
	public function regenerate_cancel(): void {
		$this->verify_and_get_params();
		$this->send( RegenerateThumbnails::instance()->cancel() );
	}

	// -------------------------------------------------------------------------
	// EXIF Data Reading
	// -------------------------------------------------------------------------

	/** @return void */
	public function get_exif_data(): void {
		$params        = $this->verify_and_get_params();
		$attachment_id = absint( $params['attachment_id'] ?? 0 );

		if ( ! $attachment_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Missing attachment_id.', 'media-library-tools' ) ], 400 );
		}

		$this->send( ExifDataReader::instance()->get_exif_data( $attachment_id ) );
	}

	// -------------------------------------------------------------------------
	// EXIF Scanning
	// -------------------------------------------------------------------------

	/** @return void */
	public function exif_scan_batch(): void {
		$params     = $this->verify_and_get_params();
		$offset     = absint( $params['offset'] ?? 0 );
		$batch_size = min( absint( $params['batch_size'] ?? 50 ), 100 );
		$this->send( ExifScanner::instance()->scan_batch( $offset, $batch_size ) );
	}

	/** @return void */
	public function exif_get_status(): void {
		$this->verify_and_get_params();
		$this->send( ExifScanner::instance()->get_scan_status() );
	}

	/** @return void */
	public function exif_clear_scan(): void {
		$this->verify_and_get_params();
		$this->send( ExifScanner::instance()->clear_scan() );
	}

	/** @return void */
	public function exif_scan_start(): void {
		$this->verify_and_get_params();
		$this->send( ExifScanner::instance()->start() );
	}

	/** @return void */
	public function exif_scan_cancel(): void {
		$this->verify_and_get_params();
		$this->send( ExifScanner::instance()->cancel() );
	}

	/** @return void */
	public function exif_scan_get_progress(): void {
		$this->verify_and_get_params();
		$this->send( ExifScanner::instance()->get_progress() );
	}

	/** @return void */
	public function exif_get_results(): void {
		$params  = $this->verify_and_get_params();
		$limit   = absint( $params['limit'] ?? 20 );
		$offset  = absint( $params['offset'] ?? 0 );
		$sort    = sanitize_text_field( $params['sort'] ?? 'default' );
		$order   = in_array( strtoupper( $params['order'] ?? '' ), [ 'ASC', 'DESC' ], true ) ? strtoupper( $params['order'] ) : 'DESC';
		$filter  = in_array( $params['filter'] ?? '', [ 'all', 'with_exif', 'without_exif' ], true ) ? $params['filter'] : 'all';
		$search  = sanitize_text_field( $params['search'] ?? '' );
		$result  = ExifDataReader::instance()->get_images_with_exif( $limit, $offset, $sort, $order, $filter, $search );
		$total   = null !== $result['filtered_total']
			? $result['filtered_total']
			: ExifDataReader::instance()->get_attachment_count();
		$this->send(
			[
				'images' => $result['images'],
				'total'  => $total,
			]
		);
	}

	// -------------------------------------------------------------------------
	// EXIF Stripping (Single Image)
	// -------------------------------------------------------------------------

	/** @return void */
	public function strip_exif_single(): void {
		$params        = $this->verify_and_get_params();
		$attachment_id = absint( $params['attachment_id'] ?? 0 );

		if ( ! $attachment_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Missing attachment_id.', 'media-library-tools' ) ], 400 );
		}

		$this->send( ExifStripper::instance()->strip_exif_from_attachment( $attachment_id ) );
	}


	/** @return void */
	public function check_strippable_exif(): void {
		$params        = $this->verify_and_get_params();
		$attachment_id = absint( $params['attachment_id'] ?? 0 );

		if ( ! $attachment_id ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Missing attachment_id.', 'media-library-tools' ) ], 400 );
		}

		$this->send( ExifStripper::instance()->check_strippable_exif( $attachment_id ) );
	}

	// -------------------------------------------------------------------------
	// Image Compression
	// -------------------------------------------------------------------------

	/**
	 * Send a module result, converting a WP_Error into a JSON error response.
	 *
	 * Compression methods report failure as WP_Error so the file-handling code
	 * stays free of transport concerns; this is where that becomes an HTTP
	 * response. Only the human-readable message is exposed — error codes and
	 * server paths stay on the server.
	 *
	 * @param mixed $result Result from a CompressModule method.
	 *
	 * @return void
	 */
	private function send_or_error( $result ): void {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				[
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				],
				400
			);
		}

		$this->send( $result );
	}

	/** @return void */
	public function compression_get_settings(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->get_settings_payload() );
	}

	/** @return void */
	public function compression_save_settings(): void {
		$params = $this->verify_and_get_params();
		$this->send( CompressModule::instance()->save_settings( $params ) );
	}

	/** @return void */
	public function compression_start(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->start_job( $params ) );
	}

	/** @return void */
	public function compression_get_progress(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->get_job_progress() );
	}

	/** @return void */
	public function compression_get_library_status(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->get_library_status() );
	}

	/** @return void */
	public function compression_start_library(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->start_library_job( $params ) );
	}

	/** @return void */
	public function compression_process_batch(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->process_job_batch() );
	}

	/** @return void */
	public function compression_cancel(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->cancel_job() );
	}

	/** @return void */
	public function compression_retry(): void {
		$this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->retry_job() );
	}

	/** @return void */
	public function compression_reset(): void {
		$this->verify_and_get_params();
		$this->send( CompressModule::instance()->reset_job() );
	}

	/** @return void */
	public function compression_compress_single(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->compress_single( $params ) );
	}

	/** @return void */
	public function compression_restore_single(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->restore_single( $params ) );
	}

	/** @return void */
	public function compression_get_attachment(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( CompressModule::instance()->get_attachment_details( $params ) );
	}

	/** @return void */
	public function compression_get_bulk(): void {
		$params = $this->verify_and_get_params();
		$this->send( CompressModule::instance()->get_bulk_details( $params ) );
	}


	// -------------------------------------------------------------------------
	// Image Format Conversion (WebP / AVIF)
	//
	// Progress, cancel, retry and batch processing are shared with compression:
	// both run through the same job queue, distinguished by its `job_type`.
	// -------------------------------------------------------------------------

	/** @return void */
	public function conversion_get_capabilities(): void {
		$this->verify_and_get_params();
		$this->send( ConvertModule::instance()->get_capabilities() );
	}

	/** @return void */
	public function conversion_save_settings(): void {
		$params = $this->verify_and_get_params();
		$this->send( ConvertModule::instance()->save_settings( $params ) );
	}

	/** @return void */
	public function conversion_start(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->start_job( $params ) );
	}

	/** @return void */
	public function conversion_start_library(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->start_library_job( $params ) );
	}

	/** @return void */
	public function conversion_get_library_status(): void {
		$this->verify_and_get_params();
		$this->send( ConvertModule::instance()->get_library_status() );
	}

	/** @return void */
	public function conversion_convert_single(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->convert_single( $params ) );
	}

	/** @return void */
	public function conversion_get_attachment(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->get_attachment_conversion( $params ) );
	}

	/** @return void */
	public function conversion_get_bulk(): void {
		$params = $this->verify_and_get_params();
		$this->send( ConvertModule::instance()->get_bulk_conversions( $params ) );
	}

	/** @return void */
	public function conversion_delete(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->delete_conversion( $params ) );
	}

	/** @return void */
	public function conversion_regenerate(): void {
		$params = $this->verify_and_get_params();
		$this->send_or_error( ConvertModule::instance()->regenerate_conversion( $params ) );
	}

}
