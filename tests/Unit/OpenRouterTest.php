<?php
/**
 * Tests for the OpenRouter provider.
 *
 * @package TinySolutions\mlt
 */

use PHPUnit\Framework\TestCase;
use TinySolutions\mlt\Controllers\Admin\Api;
use TinySolutions\mlt\Controllers\AI\AiApi;
use TinySolutions\mlt\Controllers\AI\CredentialHooks;
use TinySolutions\mlt\Controllers\AI\Credentials;
use TinySolutions\mlt\Controllers\AI\OpenRouterModels;

/**
 * Covers requests, model validation and lookup, images, error handling and
 * settings persistence. No request leaves the machine.
 */
class OpenRouterTest extends TestCase {

	/**
	 * Fake key; never a real credential.
	 */
	const KEY = 'sk-or-test-0000000000000000';

	/**
	 * Text that must never appear in an error message.
	 */
	const SECRET = 'PROMPT-QUOTE-SECRET';

	/**
	 * Fresh fake WordPress state with a saved OpenRouter key.
	 */
	protected function setUp(): void {
		tsmlt_test_reset();
		Credentials::flush_cache();
		Credentials::set( 'openrouter', self::KEY );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Queue a fake HTTP response.
	 *
	 * @param int   $code HTTP status.
	 * @param mixed $body Array (JSON-encoded) or raw string body.
	 */
	private function queue( int $code, $body ): void {
		$GLOBALS['tsmlt_test_http']['responses'][] = [
			'code' => $code,
			'body' => is_string( $body ) ? $body : json_encode( $body ),
		];
	}

	/**
	 * A chat completion.
	 *
	 * @param mixed $content Message content.
	 * @param mixed $finish  Finish reason.
	 * @param array $extra   Extra choice fields.
	 *
	 * @return array
	 */
	private static function reply( $content, $finish = 'stop', array $extra = [] ): array {
		return [
			'choices' => [
				array_merge(
					[
						'message'       => [ 'content' => $content ],
						'finish_reason' => $finish,
					],
					$extra
				),
			],
		];
	}

	/**
	 * A model record as returned by OpenRouter's model API.
	 *
	 * @param string[]   $inputs    Input modalities.
	 * @param array|null $reasoning Reasoning options.
	 * @param array      $extra     Extra fields.
	 *
	 * @return array
	 */
	private static function record( array $inputs, ?array $reasoning = null, array $extra = [] ): array {
		$data = [
			'architecture' => [
				'input_modalities'  => $inputs,
				'output_modalities' => [ 'text' ],
			],
			'endpoints'    => [ '/api/v1/chat/completions' ],
			'top_provider' => [ 'max_completion_tokens' => 32768 ],
		];
		if ( null !== $reasoning ) {
			$data['reasoning'] = $reasoning;
		}
		return [ 'data' => array_merge( $data, $extra ) ];
	}

	/**
	 * Recorded requests.
	 *
	 * @return array
	 */
	private function requests(): array {
		return $GLOBALS['tsmlt_test_http']['requests'];
	}

	/**
	 * Dispatch to OpenRouter.
	 *
	 * @param string $model Saved model.
	 * @param string $image Base64 image, '' for none.
	 *
	 * @return string
	 */
	private function dispatch( string $model = '', string $image = '' ): string {
		$method = new ReflectionMethod( AiApi::class, 'dispatch_to_provider' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$api = new AiApi();
		if ( '' !== $image ) {
			// The same payload Pro's FilterHooks::ai_openai_image_content() builds.
			add_filter( 'tsmlt_ai_openai_image_content', [ $this, 'image_content' ] );
			$api->set_image_data( $image, 'image/png' );
		}
		return $method->invoke( $api, 'openrouter', 'the prompt', [ 'ai_openrouter_model' => $model ] );
	}

	/**
	 * Stand-in for Pro's image filter.
	 *
	 * @param array  $content Content parts.
	 * @param string $base64  Image.
	 * @param string $mime    MIME type.
	 *
	 * @return array
	 */
	public function image_content( $content, $base64, $mime ) {
		$content[] = [
			'type'      => 'image_url',
			'image_url' => [
				'url'    => 'data:' . $mime . ';base64,' . $base64,
				'detail' => 'low',
			],
		];
		return $content;
	}

	/**
	 * The message dispatching fails with.
	 *
	 * @param string $model Saved model.
	 * @param string $image Base64 image.
	 *
	 * @return string
	 */
	private function failure( string $model = '', string $image = '' ): string {
		$message = null;
		try {
			$this->dispatch( $model, $image );
		} catch ( \Exception $e ) {
			$message = $e->getMessage();
		}
		$this->assertNotNull( $message, 'Expected an exception.' );
		return $message;
	}

	// -------------------------------------------------------------------------
	// Requests
	// -------------------------------------------------------------------------

	/**
	 * Endpoint, headers, timeout and body for the default model.
	 */
	public function test_default_request(): void {
		$this->queue( 200, self::reply( '1. A title' ) );
		$this->assertSame( '1. A title', $this->dispatch() );

		$this->assertCount( 1, $this->requests(), 'A router needs no lookup.' );
		$request = $this->requests()[0];
		$this->assertSame( 'https://openrouter.ai/api/v1/chat/completions', $request['url'] );
		$this->assertSame(
			[
				'Authorization' => 'Bearer ' . self::KEY,
				'Content-Type'  => 'application/json',
			],
			$request['args']['headers'],
			'No HTTP-Referer or other optional header.'
		);
		$this->assertSame( 60, $request['args']['timeout'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertStringNotContainsString( 'http', $request['args']['user-agent'] );
		$this->assertSame(
			[
				'model'      => 'openrouter/free',
				'messages'   => [
					[
						'role'    => 'user',
						'content' => [
							[
								'type' => 'text',
								'text' => 'the prompt',
							],
						],
					],
				],
				'max_tokens' => 8000,
			],
			$request['body'],
			'The free router, with no fallback model and no reasoning field.'
		);
	}

	/**
	 * Each mode sends exactly the saved model; nothing saved means free.
	 */
	public function test_modes_send_the_chosen_model(): void {
		foreach ( [ '' => 'openrouter/free', 'openrouter/free' => 'openrouter/free', 'openrouter/auto' => 'openrouter/auto' ] as $saved => $sent ) {
			$this->queue( 200, self::reply( 'ok' ) );
			$this->dispatch( (string) $saved );
			$body = $this->requests()[ count( $this->requests() ) - 1 ]['body'];
			$this->assertSame( $sent, $body['model'] );
			$this->assertSame( [ 'model', 'messages', 'max_tokens' ], array_keys( $body ), 'No fallback models, plugins or reasoning.' );
		}

		$this->queue( 200, self::record( [ 'text', 'image' ], [ 'mandatory' => false, 'default_enabled' => true ] ) );
		$this->queue( 200, self::reply( 'ok' ) );
		$this->dispatch( 'openai/gpt-6-luna' );
		$body = $this->requests()[ count( $this->requests() ) - 1 ]['body'];
		$this->assertSame( 'openai/gpt-6-luna', $body['model'] );
		$this->assertSame( [ 'effort' => 'none' ], $body['reasoning'] );
	}

	/**
	 * Without a key nothing is sent.
	 */
	public function test_missing_key(): void {
		Credentials::remove( 'openrouter' );
		$this->assertStringContainsString( 'key is not configured', $this->failure() );
		$this->assertSame( [], $this->requests() );
	}

	// -------------------------------------------------------------------------
	// Model IDs and lookup
	// -------------------------------------------------------------------------

	/**
	 * Valid and invalid model IDs.
	 *
	 * @dataProvider model_ids
	 *
	 * @param string $model Model ID.
	 * @param string $error Expected message fragment, '' when valid.
	 */
	public function test_model_id_format( string $model, string $error ): void {
		$message = OpenRouterModels::format_error( OpenRouterModels::normalize( $model ) );
		'' === $error ? $this->assertSame( '', $message ) : $this->assertStringContainsString( $error, $message );
		$this->assertSame( $message, esc_html( $message ), 'Readable after escaping.' );
	}

	/**
	 * Cases for test_model_id_format.
	 *
	 * @return array
	 */
	public function model_ids(): array {
		return [
			'plain'         => [ 'openai/gpt-6-luna', '' ],
			'free variant'  => [ 'google/gemma-4-31b-it:free', '' ],
			'nitro variant' => [ 'openai/gpt-6-luna:nitro', '' ],
			'latest alias'  => [ '~openai/gpt-latest', '' ],
			'pasted'        => [ ' OpenAI/GPT-6-Luna ', '' ],
			'batch'         => [ 'openai/gpt-6-luna:batch', ':batch' ],
			'empty'         => [ '', 'vendor/model' ],
			'no vendor'     => [ 'gpt-6-luna', 'vendor/model' ],
			'ui marker'     => [ 'custom', 'vendor/model' ],
			'url'           => [ 'https://openrouter.ai/openai/gpt-6-luna', 'vendor/model' ],
			'traversal'     => [ 'openai/../key', 'vendor/model' ],
			'dots only'     => [ 'openai/..', 'vendor/model' ],
			'query'         => [ 'openai/gpt?x=1', 'vendor/model' ],
			'too long'      => [ 'openai/' . str_repeat( 'a', 200 ), 'vendor/model' ],
			'newline'       => [ "openai/gpt\nx", 'vendor/model' ],
		];
	}

	/**
	 * An invalid saved ID stops before any request.
	 */
	public function test_invalid_id_is_not_sent(): void {
		foreach ( [ 'openai/gpt-6-luna:batch', 'not-a-model' ] as $model ) {
			$this->failure( $model );
		}
		$this->assertSame( [], $this->requests() );
	}

	/**
	 * A custom model is looked up once, without the key, then cached.
	 */
	public function test_custom_model_lookup_is_public_and_cached(): void {
		$this->queue( 200, self::record( [ 'text', 'image' ] ) );
		$this->queue( 200, self::reply( 'one' ) );
		$this->queue( 200, self::reply( 'two' ) );

		$this->dispatch( 'vendor/new-model:free' );
		$this->dispatch( 'vendor/new-model:free' );

		$requests = $this->requests();
		$this->assertCount( 3, $requests );
		$this->assertSame( 'https://openrouter.ai/api/v1/model/vendor/new-model:free', $requests[0]['url'] );
		$this->assertStringNotContainsString( self::KEY, json_encode( $requests[0] ) );
		$this->assertStringNotContainsString( 'http', $requests[0]['args']['user-agent'] );
		$this->assertSame( 'vendor/new-model:free', $requests[1]['body']['model'], 'The model is never switched.' );
		$this->assertArrayNotHasKey( 'reasoning', $requests[1]['body'] );
		$this->assertSame( 2000, $requests[1]['body']['max_tokens'] );
	}

	/**
	 * Custom models only get reasoning settings they publish.
	 *
	 * @dataProvider reasoning_cases
	 *
	 * @param array      $options    Published reasoning options.
	 * @param array|null $expected   Expected request field.
	 * @param int        $max_tokens Expected ceiling.
	 */
	public function test_custom_model_reasoning( array $options, ?array $expected, int $max_tokens ): void {
		$this->queue( 200, self::record( [ 'text' ], $options ) );
		$this->queue( 200, self::reply( 'ok' ) );
		$this->dispatch( 'vendor/model' );
		$body = $this->requests()[1]['body'];
		$this->assertSame( $expected, $body['reasoning'] ?? null );
		$this->assertSame( $max_tokens, $body['max_tokens'] );
	}

	/**
	 * Cases for test_custom_model_reasoning.
	 *
	 * @return array
	 */
	public function reasoning_cases(): array {
		return [
			'optional'            => [ [ 'mandatory' => false, 'default_enabled' => true ], [ 'effort' => 'none' ], 2000 ],
			'off by default'      => [ [ 'mandatory' => false, 'default_enabled' => false ], null, 2000 ],
			'mandatory, low'      => [ [ 'mandatory' => true, 'supported_efforts' => [ 'high', 'medium', 'low' ] ], [ 'effort' => 'low', 'exclude' => true ], 8000 ],
			'mandatory, high'     => [ [ 'mandatory' => true, 'supported_efforts' => [ 'xhigh', 'high' ] ], [ 'effort' => 'high', 'exclude' => true ], 8000 ],
			'mandatory, budget'   => [ [ 'mandatory' => true, 'supports_max_tokens' => true ], [ 'max_tokens' => 2000, 'exclude' => true ], 8000 ],
			'mandatory, no knobs' => [ [ 'mandatory' => true ], null, 8000 ],
		];
	}

	/**
	 * The output ceiling never exceeds what the model can produce.
	 */
	public function test_model_output_limit(): void {
		$this->queue( 200, self::record( [ 'text' ], [ 'mandatory' => true ], [ 'top_provider' => [ 'max_completion_tokens' => 4096 ] ] ) );
		$this->queue( 200, self::reply( 'ok' ) );
		$this->dispatch( 'vendor/model' );
		$this->assertSame( 4096, $this->requests()[1]['body']['max_tokens'] );
	}

	/**
	 * Unknown, batch-only and non-text models are refused before the prompt is sent.
	 */
	public function test_unusable_custom_models(): void {
		$this->queue( 404, [ 'error' => [ 'message' => self::SECRET ] ] );
		$this->assertStringContainsString( 'does not offer this model', $this->failure( 'vendor/gone' ) );

		$this->queue( 200, self::record( [ 'text' ], null, [ 'endpoints' => [ '/api/v1/batches' ] ] ) );
		$this->assertStringContainsString( 'does not support text chat', $this->failure( 'vendor/batch-only' ) );

		$this->queue( 200, self::record( [ 'text' ], null, [ 'architecture' => [ 'input_modalities' => [ 'text' ], 'output_modalities' => [ 'image' ] ] ] ) );
		$this->assertStringContainsString( 'does not support text chat', $this->failure( 'vendor/image-maker' ) );

		$this->assertCount( 3, $this->requests(), 'Lookups only.' );
	}

	/**
	 * The settings-page check maps every outcome.
	 */
	public function test_settings_check(): void {
		$this->assertSame( 'vision', OpenRouterModels::check( 'openrouter/free' )['status'] );
		$this->assertSame( 'invalid', OpenRouterModels::check( 'nope' )['status'] );
		$this->assertSame( 'invalid', OpenRouterModels::check( [ 'x' ] )['status'] );
		$this->assertSame( [], $this->requests() );

		$this->queue( 200, self::record( [ 'text', 'image' ] ) );
		$this->assertSame( 'vision', OpenRouterModels::check( 'vendor/sees' )['status'] );
		$this->queue( 200, self::record( [ 'text' ] ) );
		$this->assertSame( 'text_only', OpenRouterModels::check( 'vendor/reads' )['status'] );
		$this->queue( 404, '' );
		$this->assertSame( 'not_found', OpenRouterModels::check( 'vendor/gone' )['status'] );
		$this->queue( 200, '<html>' );
		$this->assertSame( 'unknown', OpenRouterModels::check( 'vendor/broken' )['status'] );
	}

	// -------------------------------------------------------------------------
	// Images
	// -------------------------------------------------------------------------

	/**
	 * A vision model gets the base64 image exactly as Pro builds it, before the text.
	 */
	public function test_vision_payload(): void {
		$this->queue( 200, self::record( [ 'text', 'image' ] ) );
		$this->queue( 200, self::reply( 'ok' ) );
		$this->dispatch( 'vendor/sees', 'QUJD' );
		$content = $this->requests()[1]['body']['messages'][0]['content'];
		$this->assertSame(
			[
				'type'      => 'image_url',
				'image_url' => [
					'url'    => 'data:image/png;base64,QUJD',
					'detail' => 'low',
				],
			],
			$content[0]
		);
		$this->assertSame( 'text', $content[1]['type'] );
	}

	/**
	 * Stand-in for a site filter that supplies an image by URL.
	 *
	 * @param array $content Content parts.
	 *
	 * @return array
	 */
	public function image_url_content( $content ) {
		$content[] = [
			'type'      => 'image_url',
			'image_url' => [ 'url' => 'https://example.org/photo.jpg' ],
		];
		return $content;
	}

	/**
	 * An image given as a URL is passed on, and refused for a text-only model.
	 */
	public function test_image_url_payload(): void {
		add_filter( 'tsmlt_ai_openai_image_content', [ $this, 'image_url_content' ] );
		$this->queue( 200, self::reply( 'ok' ) );
		$this->dispatch();
		$this->assertSame( 'https://example.org/photo.jpg', $this->requests()[0]['body']['messages'][0]['content'][0]['image_url']['url'] );

		$this->queue( 200, self::record( [ 'text' ] ) );
		$this->assertStringContainsString( 'cannot analyze images', $this->failure( 'vendor/text-model' ) );
	}

	/**
	 * A text-only model with an image gives an error and never gets the image;
	 * without an image it works.
	 */
	public function test_text_only_model(): void {
		$this->queue( 200, self::record( [ 'text' ] ) );
		$this->assertStringContainsString( 'cannot analyze images', $this->failure( 'vendor/text-model', 'QUJD' ) );
		$this->assertCount( 1, $this->requests(), 'Only the lookup.' );

		$GLOBALS['tsmlt_test_filters'] = [];
		$this->queue( 200, self::reply( 'ok' ) );
		$this->assertSame( 'ok', $this->dispatch( 'vendor/text-model' ) );
	}

	/**
	 * A router's answer to an image counts only if the model it used sees images.
	 */
	public function test_router_answer_from_text_only_model_is_refused(): void {
		foreach ( [ 'openrouter/free', 'openrouter/auto' ] as $index => $router ) {
			$this->queue( 200, self::reply( '1. A guess' ) + [ 'model' => 'vendor/blind-' . $index ] );
			$this->queue( 200, self::record( [ 'text' ] ) );
			$this->assertStringContainsString( 'picked a model that cannot analyze images', $this->failure( $router, 'QUJD' ) );

			$this->queue( 200, self::reply( '1. Seen' ) + [ 'model' => 'vendor/sees-' . $index ] );
			$this->queue( 200, self::record( [ 'text', 'image' ] ) );
			$this->assertSame( '1. Seen', $this->dispatch( $router, 'QUJD' ) );
		}
	}

	/**
	 * A router's answer is kept when its model cannot be looked up, and no
	 * lookup is made without an image.
	 */
	public function test_router_answer_with_unknown_model(): void {
		$this->queue( 200, self::reply( 'ok' ) + [ 'model' => 'vendor/unlisted' ] );
		$this->queue( 404, '' );
		$this->assertSame( 'ok', $this->dispatch( '', 'QUJD' ) );

		$GLOBALS['tsmlt_test_filters'] = [];
		$this->queue( 200, self::reply( 'ok' ) + [ 'model' => 'vendor/other' ] );
		$this->assertSame( 'ok', $this->dispatch() );
		$this->assertCount( 3, $this->requests() );
	}

	/**
	 * "No model" and rate-limit errors explain the chosen mode, with one
	 * request and no other model tried.
	 */
	public function test_unavailable_messages_per_mode(): void {
		$cases = [
			[ 404, 'openrouter/free', '', 'No free OpenRouter model is available' ],
			[ 404, 'openrouter/free', 'QUJD', 'No free OpenRouter model that accepts images' ],
			[ 404, 'openrouter/auto', 'QUJD', 'found no model that accepts images' ],
			[ 404, 'openrouter/auto', '', 'not available to your account' ],
			[ 429, 'openrouter/free', '', 'limit for free models' ],
			[ 429, 'openrouter/auto', '', 'OpenRouter rate limit reached' ],
		];
		foreach ( $cases as $index => $case ) {
			list( $code, $model, $image, $needle ) = $case;
			$GLOBALS['tsmlt_test_filters']         = [];
			$this->queue( $code, [ 'error' => [ 'message' => self::SECRET ] ] );
			$message = $this->failure( $model, $image );
			$this->assertStringContainsString( $needle, $message );
			$this->assertStringNotContainsString( self::SECRET, $message );
			$this->assertSame( $message, esc_html( $message ) );
			$this->assertCount( $index + 1, $this->requests() );
		}
	}

	/**
	 * When image support cannot be confirmed, the image is not sent; a request
	 * without an image still goes ahead.
	 */
	public function test_failed_lookup(): void {
		$GLOBALS['tsmlt_test_http']['responses'][] = new WP_Error( 'http_request_failed', 'x' );
		$this->assertStringContainsString( 'Could not check this model', $this->failure( 'vendor/model', 'QUJD' ) );
		$this->assertCount( 1, $this->requests() );

		$GLOBALS['tsmlt_test_filters'] = [];
		$this->queue( 200, self::reply( 'ok' ) );
		$this->assertSame( 'ok', $this->dispatch( 'vendor/model' ) );
		$body = $this->requests()[1]['body'];
		$this->assertArrayNotHasKey( 'reasoning', $body );
		$this->assertSame( 8000, $body['max_tokens'] );
	}

	// -------------------------------------------------------------------------
	// Errors
	// -------------------------------------------------------------------------

	/**
	 * Every failure gives a clear message without OpenRouter's own text.
	 *
	 * @dataProvider failures
	 *
	 * @param int    $code   HTTP status.
	 * @param mixed  $body   Response body.
	 * @param string $needle Expected message fragment.
	 */
	public function test_failures( int $code, $body, string $needle ): void {
		$this->queue( $code, $body );
		$message = $this->failure( 'openrouter/auto' );
		$this->assertStringContainsString( $needle, $message );
		$this->assertStringNotContainsString( self::SECRET, $message );
		$this->assertStringNotContainsString( self::KEY, $message );
		$this->assertCount( 1, $this->requests(), 'No retry and no other model.' );
	}

	/**
	 * Cases for test_failures.
	 *
	 * @return array
	 */
	public function failures(): array {
		$error = static function ( int $code, string $type = '' ): array {
			return [
				'error' => [
					'code'     => $code,
					'message'  => self::SECRET,
					'metadata' => [
						'error_type'    => $type,
						'flagged_input' => self::SECRET,
					],
				],
			];
		};
		return [
			'bad key'              => [ 401, $error( 401 ), 'rejected the API key' ],
			'no credit'            => [ 402, $error( 402 ), 'enough credit' ],
			'spending limit'       => [ 403, $error( 403, 'permission_denied' ), 'spending limit' ],
			'moderation'           => [ 403, $error( 403, 'content_policy_violation' ), 'declined this request' ],
			'unavailable model'    => [ 404, $error( 404 ), 'not available to your account' ],
			'timeout status'       => [ 408, $error( 408 ), 'too long to respond' ],
			'rate limit'           => [ 429, $error( 429 ), 'rate limit' ],
			'upstream down'        => [ 502, $error( 502 ), 'temporarily unavailable' ],
			'overloaded'           => [ 529, $error( 529 ), 'temporarily unavailable' ],
			'html gateway page'    => [ 503, '<html>' . self::SECRET, 'temporarily unavailable' ],
			'bad request'          => [ 400, $error( 400 ), 'HTTP 400' ],
			'bad image'            => [ 400, $error( 400, 'invalid_image' ), 'could not read this image' ],
			'large image'          => [ 400, $error( 400, 'image_too_large' ), 'too large' ],
			'context'              => [ 400, $error( 400, 'context_length_exceeded' ), 'too large' ],
			'redirect'             => [ 302, '', 'HTTP 302' ],
			'200 top-level error'  => [ 200, $error( 429 ), 'rate limit' ],
			'200 error, text code' => [ 200, [ 'error' => [ 'code' => 'x', 'message' => self::SECRET ] ], 'temporarily unavailable' ],
			'200 error string'     => [ 200, [ 'error' => self::SECRET ], 'temporarily unavailable' ],
			'200 choice error'     => [ 200, self::reply( '1. Partial', 'error', $error( 502 ) ), 'temporarily unavailable' ],
			'finish error'         => [ 200, self::reply( '1. Partial', 'error' ), 'temporarily unavailable' ],
			'finish length'        => [ 200, self::reply( '1. Parti', 'length' ), 'token limit reached' ],
			'reasoning used all'   => [ 200, self::reply( '', 'length' ), 'token limit reached' ],
			'finish filter'        => [ 200, self::reply( '1. Partial', 'content_filter' ), 'declined this request' ],
			'refusal'              => [ 200, self::reply( null, 'stop', [ 'message' => [ 'content' => null, 'refusal' => self::SECRET ] ] ), 'declined this request' ],
			'empty'                => [ 200, self::reply( '  ' ), 'Empty response' ],
			'null content'         => [ 200, self::reply( null ), 'Empty response' ],
			'array content'        => [ 200, self::reply( [ self::SECRET ] ), 'Empty response' ],
			'not json'             => [ 200, '<html>' . self::SECRET, 'Empty response' ],
			'json scalar'          => [ 200, '"text"', 'Empty response' ],
			'no finish reason'     => [ 200, self::reply( '1. Partial', null ), 'complete' ],
		];
	}

	/**
	 * Transport failures hide the raw transport message.
	 */
	public function test_transport_errors(): void {
		$GLOBALS['tsmlt_test_http']['responses'][] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out ' . self::SECRET );
		$message                                   = $this->failure();
		$this->assertStringContainsString( 'too long to respond', $message );
		$this->assertStringNotContainsString( self::SECRET, $message );

		$GLOBALS['tsmlt_test_http']['responses'][] = new WP_Error( 'http_request_failed', 'cURL error 6: ' . self::SECRET );
		$message                                   = $this->failure();
		$this->assertStringContainsString( 'Could not connect', $message );
		$this->assertStringNotContainsString( self::SECRET, $message );
	}

	/**
	 * An introduction before the numbered list is dropped; other replies are kept.
	 */
	public function test_list_introduction(): void {
		$method = new ReflectionMethod( AiApi::class, 'drop_list_introduction' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$this->assertSame( [ '1. One', 'more', '2) Two' ], $method->invoke( null, [ 'Here are 2 suggestions:', '1. One', 'more', '2) Two' ] ) );
		$this->assertSame( [ 'Just text' ], $method->invoke( null, [ 'Just text' ] ) );
	}

	// -------------------------------------------------------------------------
	// Settings
	// -------------------------------------------------------------------------

	/**
	 * Saving OpenRouter stores OpenRouter; every provider round-trips. An unknown
	 * or missing one keeps the saved provider, or Gemini when none was saved.
	 */
	public function test_provider_is_saved(): void {
		foreach ( [ 'openrouter', 'chatgpt', 'gemini', 'claude' ] as $provider ) {
			$this->assertTrue( Api::instance()->update_option( [ 'ai_provider' => $provider ] )['updated'] );
			$this->assertSame( $provider, get_option( 'tsmlt_settings' )['ai_provider'] );
		}
		foreach ( [ [ 'ai_provider' => 'nope' ], [] ] as $form ) {
			Api::instance()->update_option( $form );
			$this->assertSame( 'claude', get_option( 'tsmlt_settings' )['ai_provider'] );
		}
		unset( $GLOBALS['tsmlt_test_options']['tsmlt_settings'] );
		Api::instance()->update_option( [] );
		$this->assertSame( 'gemini', get_option( 'tsmlt_settings' )['ai_provider'] );
	}

	/**
	 * Models are saved cleaned; an invalid one is reported and the saved one kept.
	 */
	public function test_model_is_saved_and_validated(): void {
		$save = static function ( array $form ): array {
			return Api::instance()->update_option( $form + [ 'ai_provider' => 'openrouter' ] );
		};
		$this->assertTrue( $save( [ 'ai_openrouter_model' => ' Vendor/Model:free ' ] )['updated'] );
		$this->assertSame( 'vendor/model:free', get_option( 'tsmlt_settings' )['ai_openrouter_model'] );

		foreach ( [ 'openai/gpt-6-luna:batch', 'custom', 'bad id' ] as $model ) {
			$result = $save(
				[
					'ai_openrouter_model' => $model,
					'ai_claude_model'     => 'claude-opus-5-5',
				]
			);
			$this->assertFalse( $result['updated'], $model );
			$this->assertStringContainsString( 'model was not changed', $result['message'] );
			$this->assertSame( 'vendor/model:free', get_option( 'tsmlt_settings' )['ai_openrouter_model'] );
			$this->assertSame( 'claude-opus-5-5', get_option( 'tsmlt_settings' )['ai_claude_model'], 'Other settings are saved.' );
		}

		$save( [] );
		$this->assertSame( 'vendor/model:free', get_option( 'tsmlt_settings' )['ai_openrouter_model'], 'A form without the field changes nothing.' );
	}

	/**
	 * Modes persist, an entered ID survives switching modes, and an upgraded
	 * site without a saved model stays unset, which means the free router.
	 */
	public function test_modes_persist(): void {
		$GLOBALS['tsmlt_test_options']['tsmlt_settings'] = [
			'ai_provider'     => 'claude',
			'ai_claude_model' => 'claude-opus-5-5',
		];
		$form = [
			'ai_provider'     => 'claude',
			'ai_claude_model' => 'claude-opus-5-5',
		];
		Api::instance()->update_option( $form );
		$saved = get_option( 'tsmlt_settings' );
		$this->assertSame( 'claude', $saved['ai_provider'] );
		$this->assertSame( 'claude-opus-5-5', $saved['ai_claude_model'] );
		$this->assertArrayNotHasKey( 'ai_openrouter_model', $saved );
		$this->assertSame( 'openrouter/free', AiApi::DEFAULT_MODELS['openrouter'] );

		foreach ( [ 'openrouter/free', 'vendor/paid-model', 'openrouter/auto', 'openrouter/free' ] as $model ) {
			$this->assertTrue( Api::instance()->update_option( [ 'ai_openrouter_model' => $model ] )['updated'] );
			$this->assertSame( $model, json_decode( Api::instance()->get_options(), true )['ai_openrouter_model'] );
		}
		$this->assertSame( 'vendor/paid-model', json_decode( Api::instance()->get_options(), true )['ai_openrouter_custom_model'] );
	}

	/**
	 * The key is saved encrypted, replaced and removed, and never returned.
	 */
	public function test_key_lifecycle(): void {
		$new = 'sk-or-replacement-111111111111';
		Api::instance()->update_option( [ 'ai_openrouter_key' => $new ] );
		$this->assertSame( $new, Credentials::resolve( 'openrouter' )['key'] );
		$this->assertStringNotContainsString( $new, serialize( $GLOBALS['tsmlt_test_options'] ) );

		$sent = json_decode( Api::instance()->get_options(), true );
		$this->assertSame( '', $sent['ai_openrouter_key'] );
		$this->assertSame( 'saved', $sent['ai_key_status']['openrouter'] );
		$this->assertStringNotContainsString( $new, json_encode( $sent ) );

		Api::instance()->update_option( [ 'ai_openrouter_key_remove' => true ] );
		$this->assertSame( 'empty', Credentials::statuses()['openrouter'] );
	}

	/**
	 * An unreadable key stops generation and names OpenRouter.
	 */
	public function test_unreadable_key(): void {
		$GLOBALS['tsmlt_test_salt'] = 'rotated-salt';
		Credentials::flush_cache();
		$this->assertStringContainsString( 'OpenRouter', $this->failure() );
		$this->assertSame( [], $this->requests() );
		$this->assertSame( 'OpenRouter', CredentialHooks::provider_label( 'openrouter' ) );
	}
}
