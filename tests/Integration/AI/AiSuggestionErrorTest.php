<?php
/**
 * Errors of single AI suggestions: useful, but without credentials, provider
 * text or submitted content.
 *
 * Every request goes through the `tsmlt_ai_generate` AJAX handler. Provider
 * requests are answered locally.
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Controllers\AI\Credentials;
use TinySolutions\mlt\Helpers\Fns;

/**
 * AiSuggestionErrorTest
 */
class AiSuggestionErrorTest extends WP_Ajax_UnitTestCase {

	/**
	 * Fake keys, one per provider.
	 */
	private const KEYS = [
		'chatgpt'    => 'sk-proj-FAKEopenai000111222wxyz',
		'gemini'     => 'AIzaFAKEgemini000111222333wxyz',
		'claude'     => 'sk-ant-FAKEclaude000111222wxyz',
		'openrouter' => 'sk-or-v1-FAKErouter000111222wxyz',
	];

	/**
	 * Provider names shown to the user.
	 */
	private const NAMES = [
		'chatgpt'    => 'OpenAI',
		'gemini'     => 'Gemini',
		'claude'     => 'Claude',
		'openrouter' => 'OpenRouter',
	];

	/**
	 * Provider answer: [ HTTP status, body ], a WP_Error or a Throwable.
	 *
	 * @var array|WP_Error|Throwable
	 */
	private $reply = [ 200, '' ];

	/**
	 * Attachment used by every request.
	 *
	 * @var int
	 */
	private $attachment = 0;

	/**
	 * Administrator on an installed site, no network.
	 */
	public function set_up() {
		parent::set_up();
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
		update_option( 'tsmlt_plugin_version', TSMLT_VERSION );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->attachment = self::factory()->attachment->create_object(
			'secret-prompt.jpg',
			0,
			[
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'SUBMITTED CONTENT',
			]
		);
		add_filter( 'pre_http_request', [ $this, 'answer' ], 10, 3 );
	}

	/**
	 * Remove the keys.
	 */
	public function tear_down() {
		foreach ( array_keys( self::KEYS ) as $provider ) {
			Credentials::remove( $provider );
		}
		parent::tear_down();
	}

	/**
	 * Providers.
	 *
	 * @return array
	 */
	public function providers(): array {
		$cases = [];
		foreach ( array_keys( self::KEYS ) as $provider ) {
			$cases[ $provider ] = [ $provider ];
		}
		return $cases;
	}

	/**
	 * Answer a provider request.
	 *
	 * @param false|array $preempt Short-circuit value.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 *
	 * @return array|WP_Error
	 * @throws Throwable When a test asks for it.
	 */
	public function answer( $preempt, $args, $url ) {
		if ( false !== strpos( $url, '/api/v1/model/' ) ) {
			return new WP_Error( 'http_request_failed', 'offline' );
		}
		if ( $this->reply instanceof Throwable ) {
			throw $this->reply;
		}
		if ( is_wp_error( $this->reply ) ) {
			return $this->reply;
		}
		return [
			'headers'  => [],
			'body'     => is_string( $this->reply[1] ) ? $this->reply[1] : wp_json_encode( $this->reply[1] ),
			'response' => [
				'code'    => $this->reply[0],
				'message' => '',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Request a suggestion from a provider.
	 *
	 * @param string $provider Provider key.
	 *
	 * @return array Decoded response.
	 */
	private function suggest( string $provider ): array {
		if ( ! Credentials::set( $provider, self::KEYS[ $provider ] ) ) {
			$this->markTestSkipped( 'Encrypted key storage is not available.' );
		}
		update_option( 'tsmlt_settings', [ 'ai_provider' => $provider ] );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'nonce'  => wp_create_nonce( Fns::NONCE_ID ),
			'params' => wp_slash(
				wp_json_encode(
					[
						'attachment_id' => $this->attachment,
						'field_type'    => 'title',
					]
				)
			),
		];
		$_REQUEST                  = $_POST;
		$this->_last_response      = '';
		try {
			$this->_handleAjax( 'tsmlt_ai_generate' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return json_decode( $this->_last_response, true );
	}

	/**
	 * Request a suggestion that fails, and check that the error is safe.
	 *
	 * @param string $provider Provider key.
	 * @param string $context  Shown when an assertion fails.
	 *
	 * @return string Error message.
	 */
	private function safe_error( string $provider, string $context = '' ): string {
		$response = $this->suggest( $provider );
		$this->assertFalse( $response['success'], $context );
		$this->assertSame( [ 'message' ], array_keys( $response['data'] ), $context );
		$message = $response['data']['message'];
		$this->assertNotSame( '', $message, $context );
		foreach ( [ 'FAKE', 'wxyz', 'sk-', 'AIza', '**', 'Bearer', 'SUBMITTED', 'RAWTEXT', '<' ] as $part ) {
			$this->assertStringNotContainsString( $part, $message, $context );
		}
		return $message;
	}

	/**
	 * HTTP errors that quote keys, headers and the prompt give a fixed message
	 * naming the provider and the problem.
	 *
	 * @dataProvider providers
	 *
	 * @param string $provider Provider key.
	 */
	public function test_http_errors( string $provider ) {
		$key    = self::KEYS[ $provider ];
		$masked = substr( $key, 0, 8 ) . '********' . substr( $key, -4 );
		$texts  = [
			"RAWTEXT Incorrect value provided: $key",
			"RAWTEXT Incorrect value provided: $masked",
			"RAWTEXT Authorization: Bearer $key, x-api-key: $key, x-goog-api-key=$key",
			'RAWTEXT ending in wxyz for SUBMITTED CONTENT',
		];
		$expect = [
			400 => 'could not process this request',
			401 => 'rejected the API key',
			402 => 'enough credit',
			403 => 'openrouter' === $provider ? 'blocked this request' : 'refused access',
			404 => 'available to your account',
			429 => 'limit',
			500 => 'temporarily unavailable',
			503 => 'temporarily unavailable',
			529 => 'temporarily unavailable',
		];
		foreach ( $expect as $code => $needle ) {
			foreach ( $texts as $text ) {
				$this->reply = [
					$code,
					[
						'error' => [
							'message' => $text,
							'type'    => 'RAWTEXT_type',
							'code'    => $code,
						],
					],
				];
				$message     = $this->safe_error( $provider, "$provider $code" );
				$this->assertStringContainsString( $needle, $message );
				$this->assertStringContainsString( self::NAMES[ $provider ], $message );
			}
			foreach ( [ '<html>RAWTEXT</html>', '', '"RAWTEXT"', '{"error":"RAWTEXT"}', '{"error":{"message":["RAWTEXT"]}}' ] as $body ) {
				$this->reply = [ $code, $body ];
				$this->assertStringContainsString( $needle, $this->safe_error( $provider, "$provider $code $body" ) );
			}
		}
	}

	/**
	 * Problems a provider reports under an unexpected status are still named.
	 */
	public function test_known_problems_are_recognised() {
		$cases = [
			[ 'gemini', 400, [ 'message' => 'API key not valid. Please pass a valid API key.' ], 'rejected the API key' ],
			[ 'gemini', 400, [ 'message' => 'User location is not supported for the API use.' ], 'region' ],
			[ 'claude', 400, [ 'message' => 'Your credit balance is too low' ], 'enough credit' ],
			[
				'chatgpt',
				429,
				[
					'message' => 'You exceeded your current quota',
					'code'    => 'insufficient_quota',
				],
				'enough credit',
			],
		];
		foreach ( $cases as list( $provider, $code, $error, $needle ) ) {
			$this->reply = [ $code, [ 'error' => $error ] ];
			$this->assertStringContainsString( $needle, $this->safe_error( $provider ) );
		}
	}

	/**
	 * Connection errors keep cURL's reason without credentials; other text from
	 * the HTTP layer is dropped.
	 *
	 * @dataProvider providers
	 *
	 * @param string $provider Provider key.
	 */
	public function test_connection_errors( string $provider ) {
		$key         = self::KEYS[ $provider ];
		$this->reply = new WP_Error( 'http_request_failed', "cURL error 28: Operation timed out, x-api-key: $key, Authorization: Bearer $key" );
		$this->assertStringContainsString(
			'openrouter' === $provider ? 'took too long' : 'cURL error 28: Operation timed out',
			$this->safe_error( $provider )
		);

		$this->reply = new WP_Error( 'http_request_failed', "RAWTEXT $key" );
		$this->assertStringContainsString( 'Could not connect to ' . self::NAMES[ $provider ], $this->safe_error( $provider ) );
	}

	/**
	 * A saved key without a known prefix is removed too.
	 */
	public function test_saved_key_of_any_shape_is_removed() {
		Credentials::set( 'claude', 'unusual+credential/42' );
		foreach ( [ 'unusual+credential/42', rawurlencode( 'unusual+credential/42' ) ] as $form ) {
			$this->reply = new WP_Error( 'http_request_failed', "cURL error 6: Could not resolve $form" );
			$message     = $this->safe_error( 'chatgpt' );
			$this->assertStringContainsString( 'Could not resolve [hidden]', $message );
			$this->assertStringNotContainsString( 'unusual', $message );
		}
	}

	/**
	 * Exceptions and PHP errors from other code give one general message.
	 *
	 * @dataProvider providers
	 *
	 * @param string $provider Provider key.
	 */
	public function test_unexpected_exceptions( string $provider ) {
		$text = 'RAWTEXT ' . self::KEYS[ $provider ] . ' SUBMITTED CONTENT';
		foreach ( [ new Exception( $text ), new RuntimeException( $text ), new TypeError( $text ) ] as $error ) {
			$this->reply = $error;
			$this->assertStringContainsString( 'unexpected error', $this->safe_error( $provider ) );
		}
	}

	/**
	 * Malformed successful responses fail cleanly and never become suggestions.
	 *
	 * @dataProvider providers
	 *
	 * @param string $provider Provider key.
	 */
	public function test_malformed_responses( string $provider ) {
		$odd    = [ 'RAWTEXT' ];
		$bodies = [
			'',
			'<html>RAWTEXT</html>',
			'null',
			'"RAWTEXT"',
			'[]',
			'{"choices":"RAWTEXT","candidates":"RAWTEXT","content":"RAWTEXT"}',
			'{"choices":["RAWTEXT"],"candidates":["RAWTEXT"],"content":["RAWTEXT"]}',
			[
				'choices'     => [
					[
						'message'       => [ 'content' => $odd ],
						'finish_reason' => $odd,
					],
				],
				'candidates'  => [
					[
						'content'      => [ 'parts' => [ [ 'text' => $odd ] ] ],
						'finishReason' => 'STOP',
					],
				],
				'content'     => [
					[
						'type' => 'text',
						'text' => $odd,
					],
				],
				'stop_reason' => $odd,
			],
		];
		foreach ( $bodies as $body ) {
			$this->reply = [ 200, $body ];
			$this->assertStringContainsString( self::NAMES[ $provider ], $this->safe_error( $provider, wp_json_encode( $body ) ) );
		}
	}

	/**
	 * Refusals and Gemini's reasons do not repeat provider text.
	 */
	public function test_refusals_and_reasons() {
		$this->reply = [ 200, [ 'choices' => [ [ 'message' => [ 'refusal' => 'RAWTEXT SUBMITTED CONTENT' ] ] ] ] ];
		$this->assertStringContainsString( 'OpenAI declined the request', $this->safe_error( 'chatgpt' ) );

		$this->reply = [ 200, [ 'promptFeedback' => [ 'blockReason' => 'RAWTEXT ' . self::KEYS['gemini'] ] ] ];
		$this->assertStringContainsString( 'blocked the request (UNKNOWN)', $this->safe_error( 'gemini' ) );
		$this->reply = [ 200, [ 'candidates' => [ [ 'finishReason' => [ 'RAWTEXT' ] ] ] ] ];
		$this->assertStringContainsString( '(UNKNOWN)', $this->safe_error( 'gemini' ) );
		$this->reply = [ 200, [ 'candidates' => [ [ 'finishReason' => 'SAFETY' ] ] ] ];
		$this->assertStringContainsString( '(SAFETY)', $this->safe_error( 'gemini' ) );
	}

	/**
	 * The plugin's own messages still reach the user.
	 */
	public function test_own_messages_are_kept() {
		$this->attachment = 999999;
		$this->assertSame( 'Media item not found.', $this->safe_error( 'chatgpt' ) );
	}

	/**
	 * A normal reply is returned unchanged, even when its text looks like an
	 * error or a credential label.
	 *
	 * @dataProvider providers
	 *
	 * @param string $provider Provider key.
	 */
	public function test_successful_suggestion( string $provider ) {
		$text        = "1. Brass Key: Antique **Lock**\n2. Second title";
		$this->reply = [
			200,
			[
				'choices'     => [
					[
						'message'       => [ 'content' => $text ],
						'finish_reason' => 'stop',
					],
				],
				'candidates'  => [
					[
						'content'      => [ 'parts' => [ [ 'text' => $text ] ] ],
						'finishReason' => 'STOP',
					],
				],
				'content'     => [
					[
						'type' => 'text',
						'text' => $text,
					],
				],
				'stop_reason' => 'end_turn',
			],
		];
		$this->assertSame(
			[
				'success' => true,
				'data'    => [ 'suggestions' => [ 'Brass Key: Antique **Lock**', 'Second title' ] ],
			],
			$this->suggest( $provider )
		);
	}
}
