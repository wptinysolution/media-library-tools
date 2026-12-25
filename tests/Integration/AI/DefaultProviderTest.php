<?php
/**
 * The default AI provider: OpenRouter on new installs only.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Controllers\Admin\Api;
use TinySolutions\mlt\Controllers\AI\AiApi;
use TinySolutions\mlt\Controllers\AI\Credentials;
use TinySolutions\mlt\Controllers\Installation;

/**
 * DefaultProviderTest
 */
class DefaultProviderTest extends WP_UnitTestCase {

	/**
	 * A site without any plugin data.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( 'tsmlt_settings' );
		delete_option( 'tsmlt_plugin_version' );
		delete_option( Credentials::OPTION );
		Credentials::flush_cache();
	}

	/**
	 * Both ways a new site is set up.
	 *
	 * @return array
	 */
	public function setups(): array {
		return [
			'activation' => [ 'activate' ],
			'admin load' => [ 'maybe_create_tables' ],
		];
	}

	/**
	 * A new install starts with OpenRouter, the free router and no key, and the
	 * settings page receives that choice.
	 *
	 * @dataProvider setups
	 *
	 * @param string $method Installation method.
	 */
	public function test_new_install( string $method ) {
		Installation::$method();

		$options = json_decode( Api::instance()->get_options(), true );
		$this->assertSame( 'openrouter', $options['ai_provider'] );
		$this->assertArrayNotHasKey( 'ai_openrouter_model', $options );
		$this->assertSame( 'openrouter/free', AiApi::DEFAULT_MODELS['openrouter'] );
		$this->assertSame( array_fill_keys( array_keys( Credentials::PROVIDERS ), 'empty' ), $options['ai_key_status'], 'No key is created.' );
	}

	/**
	 * Upgrading keeps the saved provider, models and key, with or without a
	 * recorded plugin version.
	 *
	 * @dataProvider setups
	 *
	 * @param string $method Installation method.
	 */
	public function test_upgrade_keeps_saved_choices( string $method ) {
		foreach ( [ 'chatgpt', 'gemini', 'claude' ] as $provider ) {
			foreach ( [ '2.4.0', null ] as $version ) {
				$model = 'ai_' . $provider . '_model';
				update_option(
					'tsmlt_settings',
					[
						'ai_provider' => $provider,
						$model        => 'saved-model',
					]
				);
				$this->assertTrue( Credentials::set( $provider, 'saved-key-123456' ) );
				$version ? update_option( 'tsmlt_plugin_version', $version ) : delete_option( 'tsmlt_plugin_version' );

				Installation::$method();

				$settings = get_option( 'tsmlt_settings' );
				$this->assertSame( $provider, $settings['ai_provider'] );
				$this->assertSame( 'saved-model', $settings[ $model ] );
				$this->assertArrayNotHasKey( 'ai_openrouter_model', $settings );
				$this->assertSame( 'saved-key-123456', Credentials::resolve( $provider )['key'] );
			}
		}
	}

	/**
	 * An existing site that never saved a provider is not switched.
	 *
	 * @dataProvider setups
	 *
	 * @param string $method Installation method.
	 */
	public function test_upgrade_without_saved_provider( string $method ) {
		update_option( 'tsmlt_plugin_version', '2.4.0' );
		Installation::$method();
		$this->assertArrayNotHasKey( 'ai_provider', (array) get_option( 'tsmlt_settings', [] ) );

		update_option( 'tsmlt_settings', [ 'media_per_page' => 30 ] );
		delete_option( 'tsmlt_plugin_version' );
		Installation::$method();
		$this->assertArrayNotHasKey( 'ai_provider', get_option( 'tsmlt_settings' ) );
		$this->assertSame( 30, get_option( 'tsmlt_settings' )['media_per_page'] );
	}
}
