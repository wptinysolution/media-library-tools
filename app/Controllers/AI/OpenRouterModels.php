<?php
/**
 * OpenRouter model identifiers and capabilities.
 *
 * @package TinySolutions\mlt
 */

namespace TinySolutions\mlt\Controllers\AI;

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit( 'This script cannot be accessed directly.' );
}

/**
 * Validates OpenRouter model IDs and reports what each model supports.
 *
 * The settings UI offers OpenRouter's free router, its auto router, or any model
 * ID. A model ID is looked up in OpenRouter's public model API (no API key, no
 * site or media data sent) and the answer is cached.
 */
class OpenRouterModels {

	/**
	 * Lookup result statuses.
	 */
	const STATUS_OK          = 'ok';
	const STATUS_NOT_FOUND   = 'not_found';
	const STATUS_UNSUPPORTED = 'unsupported';
	const STATUS_UNKNOWN     = 'unknown';

	/**
	 * Output token ceiling without and with reasoning. Reasoning tokens share
	 * the ceiling with the answer, so reasoning models get extra room.
	 */
	const MAX_TOKENS           = 2000;
	const MAX_TOKENS_REASONING = 8000;

	/**
	 * Picks a free model for each request; never a paid one. The default.
	 * Source: https://openrouter.ai/docs/guides/routing/routers/free-router.
	 */
	const FREE_ROUTER = 'openrouter/free';

	/**
	 * Picks a model for each request, billed at that model's price.
	 * Source: https://openrouter.ai/docs/guides/routing/routers/auto-router.
	 */
	const AUTO_ROUTER = 'openrouter/auto';

	/**
	 * Reasoning efforts from lowest to highest.
	 *
	 * @var string[]
	 */
	private const EFFORTS = [ 'minimal', 'low', 'medium', 'high', 'xhigh', 'max' ];

	/**
	 * Clean a model ID typed or saved by the user. OpenRouter IDs are lowercase.
	 *
	 * @param mixed $model Model ID.
	 *
	 * @return string
	 */
	public static function normalize( $model ): string {
		return is_string( $model ) ? strtolower( sanitize_text_field( $model ) ) : '';
	}

	/**
	 * Why a model ID cannot be used, or '' when its format is valid.
	 *
	 * Accepts `vendor/model`, an optional `:variant` such as `:free`, and the
	 * `~vendor/model-latest` aliases. The pattern allows one slash and no
	 * leading dots, so a valid ID is also safe inside the lookup URL.
	 *
	 * @param string $model Normalized model ID.
	 *
	 * @return string Unescaped message.
	 */
	public static function format_error( string $model ): string {
		if ( strlen( $model ) > 120 || ! preg_match( '#^~?[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*(:[a-z0-9][a-z0-9-]*)?$#D', $model ) ) {
			return __( 'Enter the OpenRouter model ID as vendor/model, for example openai/gpt-4o-mini.', 'media-library-tools' );
		}
		if ( ':batch' === substr( $model, -6 ) ) {
			return __( 'OpenRouter models ending in :batch need a different API and cannot be used here. Remove :batch from the model ID.', 'media-library-tools' );
		}

		return '';
	}

	/**
	 * Whether OpenRouter picks the model that answers, so it can differ from the
	 * requested ID.
	 *
	 * @param string $model Normalized model ID.
	 *
	 * @return bool
	 */
	public static function is_router( string $model ): bool {
		return 0 === strpos( $model, 'openrouter/' );
	}

	/**
	 * What a model supports and how to call it.
	 *
	 * @param string $model Model ID that passed format_error().
	 *
	 * @return array{status: string, image: bool, reasoning: array, max_tokens: int}
	 */
	public static function describe( string $model ): array {
		if ( in_array( $model, [ self::FREE_ROUTER, self::AUTO_ROUTER ], true ) ) {
			// Both take images and look for a model that can read them; the
			// reply is still checked. No reasoning field: the model is not
			// known in advance, and some reject "none" or a given effort.
			return self::description( self::STATUS_OK, true, [], true );
		}

		$cache_key = 'tsmlt_openrouter_model_' . md5( $model );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['status'], $cached['image'], $cached['reasoning'], $cached['max_tokens'] ) ) {
			return $cached;
		}

		$description = self::look_up( $model );

		// Short for failures, so a fixed ID or a recovered connection is noticed
		// soon while a bulk run does not repeat the lookup for every item.
		$lifetimes = [
			self::STATUS_UNKNOWN   => 60,
			self::STATUS_NOT_FOUND => 300,
		];
		set_transient( $cache_key, $description, $lifetimes[ $description['status'] ] ?? 12 * HOUR_IN_SECONDS );

		return $description;
	}

	/**
	 * Report on a model ID for the settings page.
	 *
	 * @param mixed $model Model ID as typed.
	 *
	 * @return array{status: string, message: string} Status is vision, text_only, invalid, not_found, unsupported or unknown.
	 */
	public static function check( $model ): array {
		$model = self::normalize( $model );
		$error = self::format_error( $model );
		if ( '' !== $error ) {
			return [
				'status'  => 'invalid',
				'message' => $error,
			];
		}

		$description = self::describe( $model );
		if ( self::STATUS_OK !== $description['status'] ) {
			return [
				'status'  => $description['status'],
				'message' => self::status_error( $description['status'] ),
			];
		}

		return $description['image']
			? [
				'status'  => 'vision',
				'message' => __( 'Model found. It accepts images.', 'media-library-tools' ),
			]
			: [
				'status'  => 'text_only',
				'message' => __( 'Model found. It is text-only and cannot analyze images.', 'media-library-tools' ),
			];
	}

	/**
	 * Message for a model that is not confirmed as usable.
	 *
	 * @param string $status One of the STATUS_* constants.
	 *
	 * @return string Unescaped message, '' for a usable model.
	 */
	public static function status_error( string $status ): string {
		switch ( $status ) {
			case self::STATUS_NOT_FOUND:
				return __( 'OpenRouter does not offer this model. Check the model ID, or choose another model.', 'media-library-tools' );
			case self::STATUS_UNSUPPORTED:
				return __( 'This OpenRouter model does not support text chat, so it cannot be used here. Choose another model.', 'media-library-tools' );
			case self::STATUS_UNKNOWN:
				return __( 'Could not check this model with OpenRouter. Please try again in a minute.', 'media-library-tools' );
			default:
				return '';
		}
	}

	/**
	 * Read a model from OpenRouter's public model API.
	 *
	 * @param string $model Validated model ID.
	 *
	 * @return array{status: string, image: bool, reasoning: array, max_tokens: int}
	 */
	private static function look_up( string $model ): array {
		$response = wp_remote_get(
			'https://openrouter.ai/api/v1/model/' . $model,
			[
				'timeout'             => 10,
				'redirection'         => 0,
				// The WordPress default would include the site URL.
				'user-agent'          => 'MediaLibraryTools',
				'limit_response_size' => 262144,
			]
		);

		if ( is_wp_error( $response ) ) {
			return self::description( self::STATUS_UNKNOWN );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return self::description( self::STATUS_NOT_FOUND );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$data = is_array( $body ) ? ( $body['data'] ?? null ) : null;
		if ( 200 !== $code || ! is_array( $data ) || ! is_array( $data['architecture']['input_modalities'] ?? null ) ) {
			return self::description( self::STATUS_UNKNOWN );
		}

		$outputs   = $data['architecture']['output_modalities'] ?? [ 'text' ];
		$endpoints = $data['endpoints'] ?? null;
		if (
			! in_array( 'text', (array) $outputs, true )
			|| ( is_array( $endpoints ) && ! in_array( '/api/v1/chat/completions', $endpoints, true ) )
		) {
			return self::description( self::STATUS_UNSUPPORTED );
		}

		$reasoning = $data['reasoning'] ?? null;
		$result    = self::description(
			self::STATUS_OK,
			in_array( 'image', $data['architecture']['input_modalities'], true ),
			is_array( $reasoning ) ? self::reasoning_request( $reasoning ) : [],
			self::is_router( $model ) || ( is_array( $reasoning ) && ! empty( $reasoning['mandatory'] ) )
		);

		// Never ask for more output than the model can produce.
		$limit = (int) ( $data['top_provider']['max_completion_tokens'] ?? 0 );
		if ( $limit > 0 ) {
			$result['max_tokens'] = min( $result['max_tokens'], $limit );
		}

		return $result;
	}

	/**
	 * The `reasoning` request field for a model, from the options it publishes.
	 *
	 * Source: https://openrouter.ai/docs/guides/best-practices/reasoning-tokens.
	 *
	 * @param array $options The model's `reasoning` object.
	 *
	 * @return array Empty when nothing needs to be sent.
	 */
	private static function reasoning_request( array $options ): array {
		if ( empty( $options['mandatory'] ) ) {
			// Off by default needs no field; otherwise "none" turns it off.
			return false === ( $options['default_enabled'] ?? null ) ? [] : [ 'effort' => 'none' ];
		}

		if ( is_array( $options['supported_efforts'] ?? null ) ) {
			$efforts = array_values( array_intersect( self::EFFORTS, $options['supported_efforts'] ) );
			if ( ! empty( $efforts ) ) {
				return [
					'effort'  => $efforts[0],
					'exclude' => true,
				];
			}
		}

		if ( ! empty( $options['supports_max_tokens'] ) ) {
			return [
				'max_tokens' => 2000,
				'exclude'    => true,
			];
		}

		return [];
	}

	/**
	 * Build a model description.
	 *
	 * @param string $status    One of the STATUS_* constants.
	 * @param bool   $image     Whether the model accepts images.
	 * @param array  $reasoning The `reasoning` request field, or an empty array.
	 * @param bool   $reasons   Whether the model reasons even without that field.
	 *
	 * @return array{status: string, image: bool, reasoning: array, max_tokens: int}
	 */
	private static function description( string $status, bool $image = false, array $reasoning = [], bool $reasons = false ): array {
		$reasons = $reasons
			// Unknown models may reason, so leave room for it.
			|| self::STATUS_UNKNOWN === $status
			|| ( ! empty( $reasoning ) && 'none' !== ( $reasoning['effort'] ?? '' ) );

		return [
			'status'     => $status,
			'image'      => $image,
			'reasoning'  => $reasoning,
			'max_tokens' => $reasons ? self::MAX_TOKENS_REASONING : self::MAX_TOKENS,
		];
	}
}
