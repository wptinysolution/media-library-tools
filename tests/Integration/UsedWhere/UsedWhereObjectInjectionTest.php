<?php
/**
 * Usage scans never create a PHP object from stored data: serialized text in
 * post meta, builder data and options stays inert, whoever wrote it, and
 * damaged or unexpected data never stops a scan. Images in every supported
 * format are still found. Orders are covered by UsedWhereHposOrderScanTest.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Modules\UsedWhere\UsedWhereScanner;

require_once dirname( __DIR__, 2 ) . '/Support/TsmltObjectProbe.php';

/**
 * UsedWhereObjectInjectionTest
 */
class UsedWhereObjectInjectionTest extends WP_UnitTestCase {

	/**
	 * Attachment the fixtures refer to.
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
	 * An image; no outgoing HTTP.
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', [ $this, 'block_http' ] );
		$this->image = (int) self::factory()->attachment->create(
			[
				'file'           => '2026/01/probe-image.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);
		$this->url   = trailingslashit( wp_upload_dir()['baseurl'] ) . '2026/01/probe-image.jpg';
		if ( PHP_VERSION_ID >= 80100 ) {
			require_once dirname( __DIR__, 2 ) . '/fixtures/TsmltEnumProbe.php';
		}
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
	 * Store a post meta row exactly as given, as another plugin's own SQL or
	 * an import could.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param string $raw     Stored value.
	 *
	 * @return void
	 */
	private static function raw_meta( int $post_id, string $key, string $raw ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->postmeta,
			[
				'post_id'    => $post_id,
				'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Insert.
				'meta_value' => $raw, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Insert.
			]
		);
		wp_cache_delete( $post_id, 'post_meta' );
	}

	/**
	 * Usage types recorded for the image.
	 *
	 * @return string[]
	 */
	private function types(): array {
		$records = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		return is_array( $records ) ? wp_list_pluck( $records, 'usage_type' ) : [];
	}

	/**
	 * Class names PHP tried to load.
	 *
	 * @var string[]
	 */
	private static $loaded = [];

	/**
	 * Autoloader that records the test's class names and loads nothing.
	 *
	 * @param string $name Class name.
	 *
	 * @return void
	 */
	public static function record_class_lookup( $name ): void {
		if ( 0 === strpos( $name, 'TsmltMissing' ) ) {
			self::$loaded[] = $name;
		}
	}

	/**
	 * The safe decoder's result.
	 *
	 * @param mixed $value           Value.
	 * @param bool  $object_as_array Accept an object as an array.
	 *
	 * @return array|null
	 */
	private static function decode( $value, bool $object_as_array = false ): ?array {
		$method = new ReflectionMethod( UsedWhereScanner::class, 'decode_serialized_array' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invoke( null, $value, $object_as_array );
	}

	/**
	 * Run the options sweep and return the attachment IDs it records.
	 *
	 * @return int[]
	 */
	private function scan_options(): array {
		delete_transient( UsedWhereScanner::OPTION_SCAN_CACHE_KEY );
		delete_post_meta( $this->image, UsedWhereScanner::META_KEY );
		UsedWhereScanner::instance()->process_batch( 0, 1, true );
		$records = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		return is_array( $records ) && in_array( 'option_settings', wp_list_pluck( $records, 'usage_type' ), true ) ? [ $this->image ] : [];
	}

	/**
	 * Serialized values no scan may turn into an object.
	 *
	 * @return array<string, string[]>
	 */
	public function hostile_values(): array {
		require_once dirname( __DIR__, 2 ) . '/Support/TsmltObjectProbe.php';
		$probe = TsmltObjectProbe::payload();
		return [
			'object'               => [ $probe ],
			'object in an array'   => [ 'a:1:{i:0;' . $probe . '}' ],
			'deeply nested array'  => [ 'a:1:{s:1:"a";a:1:{s:1:"b";' . $probe . '}}' ],
			'surrounding spaces'   => [ ' ' . $probe . ' ' ],
			'object twice encoded' => [ serialize( $probe ) ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test payload.
			'valid DateTime'       => [ serialize( new DateTime( '2026-01-01' ) ) ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test payload.
			'damaged DateTime'     => [ 'O:8:"DateTime":0:{}' ],
			'DateTime in an array' => [ 'a:1:{i:0;O:8:"DateTime":0:{}}' ],
			'custom object array'  => [ 'a:1:{i:0;C:11:"ArrayObject":0:{}}' ],
			'enum'                 => [ 'E:18:"TsmltEnumProbe:One";' ],
			'enum in an array'     => [ 'a:1:{i:0;E:18:"TsmltEnumProbe:One";}' ],
			'unknown enum'         => [ 'E:10:"NoEnum:One";' ],
			'truncated array'      => [ 'a:2:{i:0;s:5:"ab";}' ],
			'huge count'           => [ 'a:999999999:{}' ],
			'broken string length' => [ 'a:1:{i:0;s:999:"x";}' ],
			'false'                => [ 'b:0;' ],
			'null'                 => [ 'N;' ],
			'integer'              => [ 'i:5;' ],
			'not serialized'       => [ 'a:hover{color:red}' ],
		];
	}

	/**
	 * Raw meta rows, on hidden and visible keys, never become an object and
	 * never stop the rescan.
	 *
	 * @dataProvider hostile_values
	 *
	 * @param string $value Stored value.
	 */
	public function test_raw_post_meta_is_inert( string $value ) {
		$post = self::factory()->post->create( [ 'post_content' => '<img src="' . $this->url . '">' ] );
		self::raw_meta( $post, '_probe', $value );
		self::raw_meta( $post, 'probe_image', $value );

		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );

		$this->assertSame( [], TsmltObjectProbe::$calls );
		$this->assertSame( [ 'content' ], $this->types(), 'The rest of the post is still scanned.' );
	}

	/**
	 * The same text saved through WordPress in builder meta, which
	 * get_post_meta() has already decoded once.
	 *
	 * @dataProvider hostile_values
	 *
	 * @param string $value Text saved.
	 */
	public function test_builder_meta_is_inert( string $value ) {
		$post = self::factory()->post->create( [ 'post_content' => '<img src="' . $this->url . '">' ] );
		foreach ( [ '_fl_builder_data', '_et_builder_settings', 'brizy_post_uid', '_wpb_shortcodes_custom_css' ] as $key ) {
			add_post_meta( $post, $key, wp_slash( $value ) );
		}

		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );

		$this->assertSame( [], TsmltObjectProbe::$calls );
		$this->assertSame( [ 'content' ], $this->types() );
	}

	/**
	 * The reported Contributor route: `brizy_post_uid` set through the Custom
	 * Fields form on the user's own draft, then the cron rescan after saving.
	 */
	public function test_contributor_custom_field_is_inert_in_the_save_rescan() {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$user = self::factory()->user->create( [ 'role' => 'contributor' ] );
		wp_set_current_user( $user );
		$post = self::factory()->post->create(
			[
				'post_author' => $user,
				'post_status' => 'draft',
			]
		);
		$_POST = wp_slash(
			[
				'metakeyselect' => '#NONE#',
				'metakeyinput'  => 'brizy_post_uid',
				'metavalue'     => TsmltObjectProbe::payload(),
			]
		);
		$added = add_meta( $post );
		$_POST = [];
		$this->assertNotFalse( $added, 'Precondition: a Contributor can set this key.' );
		$this->assertSame( TsmltObjectProbe::payload(), get_post_meta( $post, 'brizy_post_uid', true ), 'Precondition: stored as text.' );
		$this->assertNotFalse( wp_next_scheduled( 'tsmlt_scan_post_usage', [ $post ] ), 'Precondition: saving queued the rescan.' );
		TsmltObjectProbe::$calls = [];

		do_action( 'tsmlt_scan_post_usage', $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's cron hook.

		$this->assertSame( [], TsmltObjectProbe::$calls );
	}

	/**
	 * Options holding objects are read without creating them.
	 */
	public function test_options_never_create_objects() {
		$probe        = new TsmltObjectProbe();
		$probe->value = [ 'logo' => $this->image ];
		update_option( 'probe_theme_settings', [ 'header' => $probe ] );
		update_option( 'probe_theme_object', $probe );
		wp_cache_flush();
		TsmltObjectProbe::$calls = [];

		$this->assertSame( [ $this->image ], $this->scan_options(), 'The image inside the object is still found.' );
		$this->assertSame( [], TsmltObjectProbe::$calls );
	}

	/**
	 * Images in options are found in every supported shape.
	 */
	public function test_images_in_options_are_found() {
		$settings           = new stdClass();
		$settings->logo     = $this->image;
		$by_url             = new stdClass();
		$by_url->background = $this->url;
		$cases              = [
			'array with an ID'        => [ 'logo' => $this->image ],
			'nested array with a URL' => [ 'a' => [ 'b' => $this->url ] ],
			'saved as an object'      => $settings,
			'object inside an array'  => [ 'header' => $settings ],
			'URL in a nested object'  => [ 'x' => [ 'y' => $by_url ] ],
			'plain URL'               => $this->url,
		];
		foreach ( $cases as $name => $value ) {
			update_option( 'probe_theme_settings', $value );
			$this->assertSame( [ $this->image ], $this->scan_options(), $name );
		}
		update_option( 'probe_theme_settings', [ 'user_id' => $this->image ] );
		$this->assertSame( [], $this->scan_options(), 'A number under another key is not an image.' );
	}

	/**
	 * Damaged options never stop the sweep.
	 *
	 * @dataProvider hostile_values
	 *
	 * @param string $value Stored value.
	 */
	public function test_damaged_options_do_not_stop_the_sweep( string $value ) {
		global $wpdb;
		update_option( 'probe_first', 'x' );
		// `uploads/` makes the array rows pass the SQL prefilter.
		$wpdb->update( $wpdb->options, [ 'option_value' => str_replace( 'i:0;', 's:8:"uploads/";', $value ) ], [ 'option_name' => 'probe_first' ] );
		update_option( 'probe_second', [ 'logo' => $this->image ] );

		$this->assertSame( [ $this->image ], $this->scan_options() );
		$this->assertSame( [], TsmltObjectProbe::$calls );
	}

	/**
	 * Images in post meta are found in every supported format.
	 */
	public function test_images_in_post_meta_are_found() {
		$object      = new stdClass();
		$object->src = 'ignored';
		$cases       = [
			'array'                   => [ 'field', [ 'src' => $this->url ], 'meta' ],
			'nested array'            => [ '_field', [ 'a' => [ 'b' => [ 'c' => $this->url ] ] ], 'meta' ],
			'array beside an object'  => [ '_field', [ $object, $this->url ], 'meta' ],
			'block ID'                => [ '_field', [ 'blockName' => 'core/image', 'attrs' => [ 'id' => $this->image ] ], 'meta' ],
			'array saved serialized'  => [ 'field', serialize( [ 'src' => $this->url ] ), 'meta' ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy format.
			'JSON'                    => [ '_field', wp_json_encode( [ 'src' => $this->url ], JSON_UNESCAPED_SLASHES ), 'meta' ],
			'comma-separated IDs'     => [ '_field', $this->image . ', ' . $this->image, 'meta' ],
			'plain URL'               => [ 'field', $this->url, 'meta' ],
			'text with a URL'         => [ 'field', 'See ' . $this->url . ' for details.', 'meta' ],
			'HTML'                    => [ 'field', '<img src="' . $this->url . '">', 'meta' ],
			'encoded HTML'            => [ 'field', esc_attr( '<img src="' . $this->url . '">' ), 'meta' ],
			'image ID field'          => [ 'hero_image', (string) $this->image, 'meta' ],
			'Beaver Builder'          => [ '_fl_builder_data', [ 'node' => [ 'image' => $this->image ] ], 'beaver_builder' ],
			'Divi JSON'               => [ '_et_builder_settings', wp_json_encode( [ 'image' => $this->image ] ), 'divi' ],
			'Brizy array'             => [ 'brizy_post_uid', [ 'attachment_id' => $this->image ], 'brizy' ],
			'WPBakery CSS'            => [ '_wpb_shortcodes_custom_css', '.a{background-image:url(' . $this->url . ')}', 'wpbakery' ],
			'builder serialized URL'  => [ '_fl_builder_data', serialize( [ 'src' => $this->url ] ), 'beaver_builder' ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy format.
			'builder serialized ID'   => [ '_fl_builder_data', serialize( [ 'node' => [ 'image' => $this->image ] ] ), 'beaver_builder' ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy format.
			'Elementor'               => [ '_elementor_data', wp_json_encode( [ [ 'elType' => 'widget', 'settings' => [ 'image' => [ 'id' => $this->image ] ] ] ] ), 'elementor' ],
		];
		foreach ( $cases as $name => $case ) {
			delete_post_meta( $this->image, UsedWhereScanner::META_KEY );
			$post = self::factory()->post->create();
			add_post_meta( $post, $case[0], wp_slash( $case[1] ) );
			$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ), $name );
			$this->assertSame( [ $case[2] ], $this->types(), $name );
		}
	}

	/**
	 * Serialized data holding an enum of a class that is not loaded.
	 *
	 * @return array<string, string[]>
	 */
	public function enum_values(): array {
		$enum = 'E:18:"TsmltMissing:First";';
		return [
			'top level'               => [ $enum ],
			'in an array'             => [ 'a:1:{i:0;' . $enum . '}' ],
			'deeply nested'           => [ 'a:1:{s:1:"a";a:1:{s:1:"b";a:1:{i:0;' . $enum . '}}}' ],
			'after an empty array'    => [ 'a:2:{i:0;a:0:{}i:1;' . $enum . '}' ],
			'zero-padded length'      => [ 'a:1:{i:0;' . str_replace( 'E:', 'E:000', $enum ) . '}' ],
			'in an object'            => [ 'a:1:{i:0;O:8:"stdClass":1:{s:1:"a";' . $enum . '}}' ],
			'object with an enum'     => [ 'O:8:"stdClass":1:{s:4:"logo";' . $enum . '}' ],
			'after text'              => [ 'a:2:{i:0;s:4:";E:1";i:1;' . $enum . '}' ],
			'after a false length'    => [ 'a:2:{i:0;S:8:";s:99:\22x";i:1;' . $enum . '}' ],
			'after an escaped string' => [ 'a:2:{i:0;S:1:"\41";i:1;' . $enum . '}' ],
			'after a huge length'     => [ 'a:2:{i:0;s:99999999999999999999:"";i:1;' . $enum . '}' ],
		];
	}

	/**
	 * An enum is refused before PHP looks for its class: `allowed_classes`
	 * does not stop that lookup on PHP 8.1+.
	 *
	 * @dataProvider enum_values
	 *
	 * @param string $value Serialized data.
	 */
	public function test_enum_class_is_never_looked_up( string $value ) {
		self::$loaded = [];
		spl_autoload_register( [ __CLASS__, 'record_class_lookup' ] );
		try {
			$decoded = [ self::decode( $value ), self::decode( $value, true ), self::decode( ' ' . $value . ' ' ) ];
			$post    = self::factory()->post->create();
			self::raw_meta( $post, '_probe', $value );
			add_post_meta( $post, 'brizy_post_uid', wp_slash( $value ) );
			add_post_meta( $post, '_fl_builder_data', wp_slash( $value ) );
			$scanned = UsedWhereScanner::instance()->scan_single_post( $post );
		} finally {
			spl_autoload_unregister( [ __CLASS__, 'record_class_lookup' ] );
		}
		$this->assertSame( [ null, null, null ], $decoded );
		$this->assertTrue( $scanned );
		$this->assertSame( [], self::$loaded );
	}

	/**
	 * Text that only looks like an enum does not get its array refused.
	 */
	public function test_text_resembling_an_enum_is_decoded() {
		$array = [
			'css'    => 'a{b:c}E:3:"x:y";',
			'text'   => ';E:18:"TsmltMissing:One"; é',
			'nested' => [ 'E:' => [ 1, -2, 1.5, 1.0E+25, INF, -INF, true, null, '' ] ],
			'src'    => $this->url,
		];
		$this->assertSame( $array, self::decode( serialize( $array ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test value.

		$settings       = new stdClass();
		$settings->note = ';E:1:"a";';
		$settings->logo = 7;
		$this->assertSame( 7, self::decode( serialize( $settings ), true )['logo'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test value.
		$this->assertNull( self::decode( serialize( $settings ) ), 'Objects are for options only.' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test value.

		$post = self::factory()->post->create();
		add_post_meta( $post, 'field', $array );
		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $post ) );
		$this->assertSame( [ 'meta' ], $this->types() );
	}

	/**
	 * The decoder returns arrays only.
	 */
	public function test_decoder_accepts_arrays_only() {
		$array = [ 'a' => [ 'b' => [ 1, 'x', true, null, 1.5 ] ] ];
		$this->assertSame( $array, self::decode( serialize( $array ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test value.
		$this->assertSame( [], self::decode( 'a:0:{}' ) );

		foreach ( $this->hostile_values() as $name => $value ) {
			$decoded = self::decode( $value[0] );
			if ( null === $decoded ) {
				continue;
			}
			$this->assertStringContainsString( 'arra', $name, 'Only the arrays are accepted.' );
			$first = reset( $decoded );
			$first = is_array( $first ) ? reset( $first ) : $first;
			$this->assertInstanceOf( __PHP_Incomplete_Class::class, $first, $name );
		}
		foreach ( [ 'object', 'valid DateTime', 'damaged DateTime', 'enum', 'enum in an array', 'unknown enum', 'truncated array', 'huge count', 'false', 'null', 'integer', 'not serialized' ] as $name ) {
			$this->assertNull( self::decode( $this->hostile_values()[ $name ][0] ), $name );
		}
		foreach ( [ null, 5, 1.5, true, [], new stdClass(), '' ] as $value ) {
			$this->assertNull( self::decode( $value ) );
		}

		// Options only: an object's properties, still without creating it.
		$this->assertSame( 7, self::decode( TsmltObjectProbe::payload( 7 ), true )['value'] );
		$this->assertNull( self::decode( 'E:18:"TsmltEnumProbe:One";', true ) );
		$this->assertSame( [], TsmltObjectProbe::$calls );
	}
}
