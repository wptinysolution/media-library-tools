<?php
/**
 * Images in Beaver Builder layouts. Beaver Builder saves a layout as an array
 * of stdClass nodes (rows, columns, modules), each with a stdClass of
 * settings; WordPress decodes it. Backgrounds are printed in a separate CSS
 * file, so the layout is the only place a scan can find them.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Modules\UsedWhere\UsedWhereScanner;

require_once dirname( __DIR__, 2 ) . '/Support/TsmltObjectProbe.php';

/**
 * UsedWhereBeaverBuilderTest
 */
class UsedWhereBeaverBuilderTest extends WP_UnitTestCase {

	/**
	 * Attachment the layouts refer to.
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
				'file'           => '2026/01/beaver-image.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);
		$this->url   = trailingslashit( wp_upload_dir()['baseurl'] ) . '2026/01/beaver-image.jpg';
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
	 * A layout of one row, column and module, as Beaver Builder saves it.
	 *
	 * @param array $row    Row settings.
	 * @param array $column Column settings.
	 * @param array $module Module settings.
	 *
	 * @return stdClass[] Nodes by ID.
	 */
	private static function layout( array $row = [], array $column = [], array $module = [] ): array {
		$settings = [
			'row'    => $row + [ 'bg_type' => 'none' ],
			'column' => $column + [ 'bg_type' => 'none' ],
			'module' => $module + [ 'type' => 'rich-text' ],
		];
		$layout   = [];
		$parent   = null;
		foreach ( $settings as $type => $values ) {
			$node            = 'node' . $type;
			$layout[ $node ] = (object) [
				'node'     => $node,
				'type'     => $type,
				'parent'   => $parent,
				'position' => 0,
				'settings' => (object) $values,
			];
			$parent          = $node;
		}
		return $layout;
	}

	/**
	 * Save a layout on a page, scan the page and return the recorded types.
	 *
	 * @param mixed  $layout Layout.
	 * @param string $status Page status.
	 * @param string $key    Meta key.
	 *
	 * @return string[]
	 */
	private function scan( $layout, string $status = 'publish', string $key = '_fl_builder_data' ): array {
		delete_post_meta( $this->image, UsedWhereScanner::META_KEY );
		$page = self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => $status,
			]
		);
		add_post_meta( $page, $key, $layout );
		wp_cache_flush();
		$this->assertTrue( UsedWhereScanner::instance()->scan_single_post( $page ) );
		$records = get_post_meta( $this->image, UsedWhereScanner::META_KEY, true );
		return is_array( $records ) ? wp_list_pluck( $records, 'usage_type' ) : [];
	}

	/**
	 * Background settings of a row or column.
	 *
	 * @param string $type Background type.
	 *
	 * @return array
	 */
	private function background( string $type = 'photo' ): array {
		return [
			'bg_type'      => $type,
			'bg_image'     => $this->image,
			'bg_image_src' => $this->url,
		];
	}

	/**
	 * Row and column backgrounds are found, on published and draft pages.
	 */
	public function test_backgrounds_are_found() {
		foreach ( [ 'publish', 'draft' ] as $status ) {
			$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( $this->background() ), $status ), "Row, $status" );
			$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( [], $this->background() ), $status ), "Column, $status" );
		}
	}

	/**
	 * A background that is switched off but still saved counts as used, so
	 * its image is never offered for deletion.
	 */
	public function test_switched_off_background_is_found() {
		$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( $this->background( 'none' ) ) ) );
	}

	/**
	 * Images in modules are found: a photo module, whose saved attachment data
	 * is itself an object, and an image in a text module.
	 */
	public function test_modules_are_found() {
		$photo = [
			'type'         => 'photo',
			'photo_source' => 'library',
			'photo'        => $this->image,
			'photo_src'    => $this->url,
		];
		$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( [], [], $photo ) ) );
		$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( [], [], [ 'data' => (object) [ 'id' => $this->image ] ] ) ) );
		$this->assertSame( [ 'beaver_builder' ], $this->scan( self::layout( [], [], [ 'text' => '<p><img src="' . $this->url . '"></p>' ] ) ) );
	}

	/**
	 * A layout without the image, or with an unknown one, records nothing.
	 */
	public function test_other_layouts_record_nothing() {
		$this->assertSame( [], $this->scan( self::layout() ) );
		$this->assertSame( [], $this->scan( self::layout( [ 'bg_image_src' => str_replace( 'beaver-image', 'other', $this->url ) ] ) ) );
		$this->assertSame( [], $this->scan( self::layout( [ 'max_content_width' => $this->image ] ) ), 'A number that is not an image field.' );
	}

	/**
	 * Only stdClass is read: objects of other classes, subclasses included,
	 * and objects in other fields are ignored.
	 */
	public function test_other_objects_are_ignored() {
		$probe        = new TsmltObjectProbe();
		$probe->value = $this->url;
		$this->assertSame( [], $this->scan( [ 'node' => $probe ] ) );
		$this->assertSame( [], $this->scan( self::layout( [ 'extra' => $probe ] ) ) );
		$this->assertSame( [], $this->scan( [ 'node' => new ArrayObject( [ $this->url ] ) ] ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Text that was saved already serialized.
		$this->assertSame( [], $this->scan( serialize( [ 'node' => $probe ] ) ) );

		$this->assertSame( [], $this->scan( self::layout( $this->background() ), 'publish', 'brizy_post_uid' ), 'Another builder.' );
		$this->assertSame( [], $this->scan( self::layout( $this->background() ), 'publish', '_field' ), 'An ordinary field.' );
	}
}
