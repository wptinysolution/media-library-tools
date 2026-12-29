<?php
/**
 * Source-level guard against PHP object injection in the usage scanner: the
 * methods that read orders, builder data, post meta and options must never
 * call maybe_unserialize() or unserialize() themselves. Only
 * decode_serialized_array() may, with every class disabled. The file is read
 * with PHP's tokenizer, so comments never count as code.
 *
 * @package TinySolutions\mlt
 */

use PHPUnit\Framework\TestCase;

/**
 * UsedWhereDeserializationGuardTest
 */
class UsedWhereDeserializationGuardTest extends TestCase {

	/**
	 * Scanner source, relative to the plugin root.
	 */
	const FILE = 'app/Modules/UsedWhere/UsedWhereScanner.php';

	/**
	 * Methods that handle values other users or plugins can write.
	 *
	 * @var string[]
	 */
	const METHODS = [
		'detect_usage_in_post',
		'detect_usage_in_hpos_order',
		'detect_images_in_builders',
		'detect_images_in_elementor',
		'detect_images_in_meta',
		'detect_woo_gallery',
		'scan_meta_value_deep',
		'scan_decoded_string',
		'extract_attachment_ids_from_array',
		'detect_option_settings_images',
		'walk_option_for_images',
	];

	/**
	 * Code tokens of each method, without comments and whitespace.
	 *
	 * @return array<string, string[]>
	 */
	private static function methods(): array {
		$tokens  = token_get_all( file_get_contents( dirname( __DIR__, 2 ) . '/' . self::FILE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local source file.
		$methods = [];
		$name    = null;
		$wait    = false;
		$depth   = 0;
		foreach ( $tokens as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			if ( is_array( $token ) && in_array( $token[0], [ T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ], true ) ) {
				continue;
			}
			if ( null === $name ) {
				if ( is_array( $token ) && T_FUNCTION === $token[0] ) {
					$wait = true;
				} elseif ( $wait ) {
					$wait             = false;
					$name             = $text;
					$methods[ $name ] = [];
					$depth            = 0;
				}
				continue;
			}
			$methods[ $name ][] = $text;
			if ( '{' === $text || ( is_array( $token ) && in_array( $token[0], [ T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ], true ) ) ) {
				$depth++;
			} elseif ( '}' === $text ) {
				$depth--;
				if ( 0 === $depth ) {
					$name = null;
				}
			}
		}
		return $methods;
	}

	/**
	 * No method that reads foreign data decodes it itself.
	 */
	public function test_foreign_data_is_never_decoded_directly() {
		$methods = self::methods();
		foreach ( self::METHODS as $method ) {
			$this->assertArrayHasKey( $method, $methods, $method . '() exists; update this list when it is renamed.' );
			foreach ( [ 'maybe_unserialize', '\maybe_unserialize', 'unserialize', '\unserialize' ] as $function ) {
				$this->assertNotContains( $function, $methods[ $method ], $method . '() must use decode_serialized_array().' );
			}
		}
	}

	/**
	 * Order and text values never reach a method that decodes.
	 */
	public function test_order_values_never_reach_a_decoder() {
		$methods = self::methods();
		foreach ( [ 'detect_usage_in_hpos_order', 'scan_decoded_string', 'extract_attachment_ids_from_array' ] as $method ) {
			$this->assertNotContains( 'scan_meta_value_deep', $methods[ $method ], $method );
			$this->assertNotContains( 'decode_serialized_array', $methods[ $method ], $method );
		}
		$this->assertContains( 'scan_decoded_string', $methods['detect_usage_in_hpos_order'] );
	}

	/**
	 * The scanner's only unserialize() call disables every class.
	 */
	public function test_only_unserialize_call_disables_classes() {
		$callers = [];
		foreach ( self::methods() as $method => $tokens ) {
			if ( array_intersect( [ 'unserialize', '\unserialize' ], $tokens ) ) {
				$callers[] = $method;
			}
		}
		$this->assertSame( [ 'decode_serialized_array' ], $callers );
		$this->assertStringContainsString( "['allowed_classes'=>false]", implode( '', self::methods()['decode_serialized_array'] ) );
	}
}
