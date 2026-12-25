<?php
/**
 * The `tsmlt_ai_check_openrouter_model` AJAX endpoint: access checks and the
 * request it makes.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Helpers\Fns;

/**
 * OpenRouterModelCheckAjaxTest
 */
class OpenRouterModelCheckAjaxTest extends WP_Ajax_UnitTestCase {

	/**
	 * URLs requested during a test.
	 *
	 * @var string[]
	 */
	private $urls = [];

	/**
	 * Administrator, no network.
	 */
	public function set_up() {
		parent::set_up();
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'pre_http_request', [ $this, 'answer' ], 10, 3 );
	}

	/**
	 * Answer every request with a text-only model record.
	 *
	 * @param false|array $preempt Short-circuit value.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 *
	 * @return array
	 */
	public function answer( $preempt, $args, $url ) {
		$this->urls[] = $url;
		return [
			'headers'  => [],
			'body'     => '{"data":{"architecture":{"input_modalities":["text"],"output_modalities":["text"]},"endpoints":["/api/v1/chat/completions"]}}',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Call the endpoint.
	 *
	 * @param string $nonce Nonce.
	 *
	 * @return array|null Decoded response, null when refused by the nonce check.
	 */
	private function call( string $nonce ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'nonce'  => $nonce,
			'params' => wp_slash( wp_json_encode( [ 'model' => 'vendor/text-model' ] ) ),
		];
		$_REQUEST                  = $_POST;
		$this->_last_response      = '';
		try {
			$this->_handleAjax( 'tsmlt_ai_check_openrouter_model' );
		} catch ( WPAjaxDieContinueException $e ) {
			return json_decode( $this->_last_response, true );
		} catch ( WPAjaxDieStopException $e ) {
			return null;
		}
		return json_decode( $this->_last_response, true );
	}

	/**
	 * An administrator with a valid nonce gets the model's capability.
	 */
	public function test_administrator() {
		$response = $this->call( wp_create_nonce( Fns::NONCE_ID ) );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'text_only', $response['data']['status'] );
		$this->assertSame( [ 'https://openrouter.ai/api/v1/model/vendor/text-model' ], $this->urls );
	}

	/**
	 * A bad nonce or a user without manage_options makes no request.
	 */
	public function test_refused() {
		$this->assertEmpty( $this->call( 'bad' )['success'] ?? false );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
		$this->assertEmpty( $this->call( wp_create_nonce( Fns::NONCE_ID ) )['success'] ?? false );
		$this->assertSame( [], $this->urls );
	}
}
