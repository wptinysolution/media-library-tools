<?php
/**
 * Usage scan of real WooCommerce HPOS orders: text a guest sends with an
 * order (order attribution) never becomes a PHP object and never stops the
 * scan, one broken order does not stop the others, and images in order meta
 * are still found.
 *
 * Needs WooCommerce: set WOOCOMMERCE_DIR (see tests/README.md).
 *
 * @package TinySolutions\mlt
 */

use Automattic\WooCommerce\Utilities\OrderUtil;
use TinySolutions\mlt\Abilities\UsageScanStatus;
use TinySolutions\mlt\Modules\UsedWhere\UsedWhereScanner;

require_once dirname( __DIR__, 2 ) . '/Support/TsmltObjectProbe.php';

/**
 * UsedWhereHposOrderScanTest
 */
class UsedWhereHposOrderScanTest extends WP_UnitTestCase {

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
	 * Order whose scan throws.
	 *
	 * @var int
	 */
	private $broken = 0;

	/**
	 * An image and HPOS orders.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Set WOOCOMMERCE_DIR to a WooCommerce plugin directory to run the order tests.' );
		}
		$this->assertTrue( OrderUtil::custom_orders_table_usage_is_enabled(), 'Precondition: HPOS is on.' );
		add_filter( 'pre_http_request', [ $this, 'block_http' ] );
		delete_option( UsageScanStatus::OPTION );
		$this->image             = (int) self::factory()->attachment->create(
			[
				'file'           => '2026/01/order-image.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);
		$this->url               = trailingslashit( wp_upload_dir()['baseurl'] ) . '2026/01/order-image.jpg';
		$this->broken            = 0;
		TsmltObjectProbe::$calls = [];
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
	 * Throw while the broken order is read.
	 *
	 * @param string   $status Order status.
	 * @param WC_Order $order  Order.
	 *
	 * @return string
	 *
	 * @throws RuntimeException For the broken order.
	 */
	public function throw_for_broken_order( $status, $order ) {
		if ( $order->get_id() === $this->broken ) {
			throw new RuntimeException( 'Broken order.' );
		}
		return $status;
	}

	/**
	 * Place a guest order through WooCommerce's checkout. WooCommerce before
	 * 8.5 has no order attribution, so there the text is saved on the order
	 * directly, under the same key.
	 *
	 * @param string $utm_source Order attribution source the visitor sends.
	 *
	 * @return int Order ID.
	 */
	private function guest_order( string $utm_source ): int {
		wp_set_current_user( 0 );
		wc_load_cart();
		WC()->cart->empty_cart();
		$product = new WC_Product_Simple();
		$product->set_name( 'Probe' );
		$product->set_regular_price( '5' );
		$product->save();
		WC()->cart->add_to_cart( $product->get_id() );

		$_POST = wp_slash(
			[
				'wc_order_attribution_source_type' => 'utm',
				'wc_order_attribution_utm_source'  => $utm_source,
			]
		);
		$id    = WC()->checkout()->create_order(
			[
				'billing_email'  => 'guest@example.org',
				'payment_method' => '',
			]
		);
		$_POST = [];
		$this->assertIsInt( $id );
		if ( version_compare( WC_VERSION, '8.5', '<' ) ) {
			$order = wc_get_order( $id );
			$order->update_meta_data( '_wc_order_attribution_utm_source', $utm_source );
			$order->save();
		}
		wp_cache_flush();
		return $id;
	}

	/**
	 * An order with one meta value.
	 *
	 * @param mixed $value Value.
	 *
	 * @return int Order ID.
	 */
	private static function order_with( $value ): int {
		$order = wc_create_order();
		$order->update_meta_data( 'probe', $value );
		$order->save();
		wp_cache_flush();
		return $order->get_id();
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
	 * Orders and posts recorded as using the image.
	 *
	 * @return int[]
	 */
	private function users(): array {
		$records = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		return is_array( $records ) ? wp_list_pluck( $records, 'post_id' ) : [];
	}

	/**
	 * Serialized text a guest can send.
	 *
	 * @return array<string, string[]>
	 */
	public function guest_values(): array {
		require_once dirname( __DIR__, 2 ) . '/Support/TsmltObjectProbe.php';
		return [
			'object'               => [ TsmltObjectProbe::payload() ],
			'object in an array'   => [ 'a:1:{i:0;' . TsmltObjectProbe::payload() . '}' ],
			'damaged DateTime'     => [ 'O:8:"DateTime":0:{}' ],
			'DateTime in an array' => [ 'a:1:{i:0;O:8:"DateTime":0:{}}' ],
			'truncated array'      => [ 'a:2:{i:0;s:5:"ab";}' ],
		];
	}

	/**
	 * The reported unauthenticated route: nothing is created from the text,
	 * and the scan completes, orders after it included.
	 *
	 * @dataProvider guest_values
	 *
	 * @param string $value Attribution source.
	 */
	public function test_guest_order_attribution_is_inert( string $value ) {
		$order = $this->guest_order( $value );
		$this->assertSame( $value, wc_get_order( $order )->get_meta( '_wc_order_attribution_utm_source' ), 'Precondition: the text reached the order.' );
		$next = self::order_with( $this->url );
		TsmltObjectProbe::$calls = [];

		$status = self::scan();

		$this->assertSame( [], TsmltObjectProbe::$calls );
		$this->assertSame( 'complete', $status['state'] );
		$this->assertSame( [], $status['coverage_gaps'], 'The order is scanned, not skipped.' );
		$this->assertSame( [ $next ], $this->users() );
	}

	/**
	 * One order that throws does not stop the orders after it.
	 */
	public function test_broken_order_does_not_stop_the_scan() {
		$first        = self::order_with( $this->url );
		$this->broken = self::order_with( $this->url );
		$last         = self::order_with( $this->url );
		add_filter( 'woocommerce_order_get_status', [ $this, 'throw_for_broken_order' ], 10, 2 );
		$old_log = (string) ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored below.

		$status = self::scan();

		ini_set( 'error_log', $old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the original.
		$this->assertSame( 'complete', $status['state'] );
		$this->assertSame( [ $first, $last ], $this->users() );
		$this->assertSame( [ 'items_skipped' ], $status['coverage_gaps'] );
	}

	/**
	 * Images in order meta are found in every supported format, and other
	 * values are ignored.
	 */
	public function test_images_in_order_meta_are_found() {
		$found = [
			'array'               => [ 'a' => [ 'b' => $this->url ] ],
			'URL'                 => $this->url,
			'text with a URL'     => 'See ' . $this->url . ' for details.',
			'JSON'                => wp_json_encode( [ 'src' => $this->url ], JSON_UNESCAPED_SLASHES ),
			'comma-separated IDs' => $this->image . ',' . $this->image,
			'block ID'            => [ 'blockName' => 'core/image', 'attrs' => [ 'id' => $this->image ] ],
			'serialized text'     => serialize( [ 'src' => $this->url ] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy format.
		];
		foreach ( $found as $name => $value ) {
			$order = self::order_with( $value );
			$this->assertSame( 'complete', self::scan()['state'], $name );
			$this->assertSame( [ $order ], $this->users(), $name );
			wc_get_order( $order )->delete( true );
		}
		foreach ( [ 'boolean' => true, 'object' => new ArrayObject( [ $this->url ] ), 'plain text' => 'a:hover' ] as $name => $value ) {
			$order  = self::order_with( $value );
			$status = self::scan();
			$this->assertSame( 'complete', $status['state'], $name );
			$this->assertSame( [], $status['coverage_gaps'], $name );
			$this->assertSame( [], $this->users(), $name );
			wc_get_order( $order )->delete( true );
		}
	}
}
