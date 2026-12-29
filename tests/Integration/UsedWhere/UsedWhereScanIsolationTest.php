<?php
/**
 * One post that cannot be scanned never stops the usage scan of the others
 * nor loses the records it already had, and is reported: the scan finishes
 * with the `items_skipped` coverage gap, so media without a recorded usage
 * is unknown, never unused.
 *
 * The failing post holds Elementor data of the wrong type (an array instead
 * of JSON), which makes the scan throw a TypeError.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Abilities\UsageScanStatus;
use TinySolutions\mlt\Modules\UsedWhere\UsedWhereScanner;

/**
 * UsedWhereScanIsolationTest
 */
class UsedWhereScanIsolationTest extends WP_UnitTestCase {

	/**
	 * Text of the broken meta, which must not be logged.
	 */
	const PRIVATE_TEXT = 'customer-secret';

	/**
	 * Image.
	 *
	 * @var int
	 */
	private $image = 0;

	/**
	 * Its URL.
	 *
	 * @var string
	 */
	private $url = '';

	/**
	 * PHP error log of the test.
	 *
	 * @var string
	 */
	private $log = '';

	/**
	 * Previous error log setting.
	 *
	 * @var string
	 */
	private $old_log = '';

	/**
	 * An image, no scan, no HTTP and an error log to read.
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', [ $this, 'block_http' ] );
		delete_option( UsageScanStatus::OPTION );
		$this->image   = $this->image( 'isolation-image.jpg' );
		$this->url     = trailingslashit( wp_upload_dir()['baseurl'] ) . '2026/01/isolation-image.jpg';
		$this->log     = wp_tempnam( 'tsmlt-isolation' );
		$this->old_log = (string) ini_set( 'error_log', $this->log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored in tear_down().
	}

	/**
	 * Restore the error log.
	 */
	public function tear_down() {
		ini_set( 'error_log', $this->old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the original.
		wp_delete_file( $this->log );
		remove_filter( 'query', [ $this, 'break_usage_writes' ] );
		parent::tear_down();
	}

	/**
	 * Refuse HTTP requests.
	 *
	 * @return WP_Error
	 */
	public function block_http() {
		return new WP_Error( 'blocked', 'No HTTP in tests.' );
	}

	/**
	 * Make every write of a usage record fail.
	 *
	 * @param string $query SQL.
	 *
	 * @return string
	 */
	public function break_usage_writes( $query ) {
		return preg_match( '/^\s*(UPDATE|INSERT|DELETE)/i', $query ) && false !== strpos( $query, UsedWhereScanner::META_KEY ) ? 'UPDATE tsmlt_no_such_table SET a = 1' : $query;
	}

	/**
	 * An image attachment.
	 *
	 * @param string $file File name.
	 *
	 * @return int
	 */
	private function image( string $file ): int {
		return (int) self::factory()->attachment->create(
			[
				'file'           => '2026/01/' . $file,
				'post_mime_type' => 'image/jpeg',
				'post_date'      => '2026-01-01 00:00:00',
			]
		);
	}

	/**
	 * A post showing the image.
	 *
	 * @return int
	 */
	private function post(): int {
		return (int) self::factory()->post->create( [ 'post_content' => '<img src="' . $this->url . '">' ] );
	}

	/**
	 * Make a post's scan throw.
	 *
	 * @param int $post Post ID.
	 *
	 * @return void
	 */
	private static function break_post( int $post ): void {
		update_post_meta( $post, '_elementor_data', [ self::PRIVATE_TEXT ] );
	}

	/**
	 * Run a full scan and return its status.
	 *
	 * @return array
	 */
	private static function scan(): array {
		$scanner = UsedWhereScanner::instance();
		$scanner->start_scheduled_scan();
		for ( $i = 0; $i < 30; $i++ ) {
			$status = get_option( UsageScanStatus::OPTION );
			if ( ! in_array( $status['state'], [ 'queued', 'running' ], true ) ) {
				break;
			}
			$scanner->run_tick_batch( (int) $status['next_offset'] );
		}
		return get_option( UsageScanStatus::OPTION );
	}

	/**
	 * Posts recorded as using the image.
	 *
	 * @return int[]
	 */
	private function users(): array {
		$records = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		return is_array( $records ) ? wp_list_pluck( $records, 'post_id' ) : [];
	}

	/**
	 * A broken post is skipped; those before and after it are scanned, and
	 * the scan says it is incomplete.
	 */
	public function test_broken_post_does_not_stop_the_scan() {
		$first  = $this->post();
		$broken = $this->post();
		$last   = $this->post();
		self::break_post( $broken );

		$status = self::scan();

		$this->assertSame( 'complete', $status['state'] );
		$this->assertSame( 3, $status['processed'] );
		$this->assertContains( $first, $this->users() );
		$this->assertContains( $last, $this->users() );
		$this->assertContains( $broken, $this->users(), 'What was found before the error is kept.' );
		$this->assertSame( [ 'items_skipped' ], $status['coverage_gaps'] );
		$this->assertFalse( UsageScanStatus::read()['coverage']['verified'] );
		$this->assertStringContainsString( 'could not be scanned', UsedWhereScanner::instance()->get_scan_status()['coverage_notice'] );

		$log = file_get_contents( $this->log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$this->assertStringContainsString( 'usage scan skipped post ' . $broken . ' (TypeError at UsedWhereScanner.php:', $log );
		$this->assertStringNotContainsString( self::PRIVATE_TEXT, $log );
		$this->assertStringNotContainsString( ABSPATH, $log );
	}

	/**
	 * Fixing the post and scanning again gives verified coverage.
	 */
	public function test_next_scan_clears_the_gap() {
		$post = $this->post();
		self::break_post( $post );
		$this->assertSame( [ 'items_skipped' ], self::scan()['coverage_gaps'] );

		delete_post_meta( $post, '_elementor_data' );

		$this->assertSame( [], self::scan()['coverage_gaps'] );
		$this->assertTrue( UsageScanStatus::read()['coverage']['verified'] );
	}

	/**
	 * A rescan that fails while detecting keeps every record, does not
	 * throw into WP-Cron, and marks the finished scan as incomplete.
	 */
	public function test_failed_rescan_keeps_the_records() {
		$post  = $this->post();
		$other = $this->post();
		$this->assertSame( [], self::scan()['coverage_gaps'] );
		$before = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		$this->assertCount( 2, $before );
		self::break_post( $post );

		do_action( 'tsmlt_scan_post_usage', $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's cron hook.

		$this->assertSame( $before, get_post_meta( $this->image, UsedWhereScanner::META_KEY, true ) );
		$status = get_option( UsageScanStatus::OPTION );
		$this->assertSame( 'complete', $status['state'] );
		$this->assertSame( [ 'items_skipped' ], $status['coverage_gaps'] );
		$this->assertFalse( UsedWhereScanner::instance()->scan_single_post( $post ), 'The failure is reported.' );
		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $other ), 'Other posts are not affected.' );
	}

	/**
	 * A rescan whose write fails keeps the old record.
	 */
	public function test_failed_write_keeps_the_records() {
		global $wpdb;
		$post = $this->post();
		self::scan();
		$before = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		wp_update_post(
			[
				'ID'           => $post,
				'post_content' => 'No image.',
			]
		);

		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', [ $this, 'break_usage_writes' ] );
		$saved = UsedWhereScanner::instance()->scan_single_post( $post );
		remove_filter( 'query', [ $this, 'break_usage_writes' ] );
		$wpdb->suppress_errors( $suppressed );

		$this->assertFalse( $saved );
		wp_cache_flush();
		$this->assertSame( $before, get_post_meta( $this->image, UsedWhereScanner::META_KEY, true ) );
		$this->assertSame( [ 'items_skipped' ], get_option( UsageScanStatus::OPTION )['coverage_gaps'] );

		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );
		$this->assertSame( [], $this->users(), 'The next rescan succeeds.' );
	}

	/**
	 * A successful rescan replaces only its own post's usages, and running it
	 * again changes nothing.
	 */
	public function test_successful_rescan_replaces_only_its_post() {
		$post  = $this->post();
		$other = $this->post();
		$new   = $this->image( 'isolation-second.jpg' );
		self::scan();
		wp_update_post(
			[
				'ID'           => $post,
				'post_title'   => 'Renamed',
				'post_content' => '<img src="' . str_replace( 'isolation-image', 'isolation-second', $this->url ) . '">',
			]
		);

		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );
		$this->assertSame( [ $other ], $this->users() );
		$records = get_post_meta( $new, UsedWhereScanner::META_KEY, true );
		$this->assertSame( [ $post ], wp_list_pluck( $records, 'post_id' ) );
		$this->assertSame( [ 'Renamed' ], wp_list_pluck( $records, 'post_title' ) );
		$this->assertSame( $post, (int) get_post_field( 'post_parent', $new ) );

		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );
		$this->assertSame( $records, get_post_meta( $new, UsedWhereScanner::META_KEY, true ) );
		$this->assertSame( [], get_option( UsageScanStatus::OPTION )['coverage_gaps'] );
	}
}
