<?php
/**
 * Harmless probe for object injection tests: its magic methods only record
 * that PHP created an object from serialized text.
 *
 * @package TinySolutions\mlt
 */

/**
 * TsmltObjectProbe
 */
class TsmltObjectProbe {

	/**
	 * Magic methods run, in order.
	 *
	 * @var string[]
	 */
	public static $calls = [];

	/**
	 * A property, so the serialized form has one.
	 *
	 * @var mixed
	 */
	public $value = 1;

	/**
	 * Record that an object was created from serialized text.
	 *
	 * @return void
	 */
	public function __wakeup() {
		self::$calls[] = 'wakeup';
	}

	/**
	 * Serialized text of a probe.
	 *
	 * @param mixed $value Property value.
	 *
	 * @return string
	 */
	public static function payload( $value = 1 ): string {
		$probe        = new self();
		$probe->value = $value;
		return serialize( $probe ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test payload.
	}
}
