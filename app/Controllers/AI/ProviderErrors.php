<?php
/**
 * User-facing messages for AI provider failures.
 *
 * @package TinySolutions\mlt
 */

namespace TinySolutions\mlt\Controllers\AI;

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit( 'This script cannot be accessed directly.' );
}

/**
 * Builds error messages that never contain a provider's own text.
 *
 * That text can quote the API key, a masked part of it, or the submitted
 * prompt. It only helps to choose a message here. All messages are returned
 * unescaped.
 */
class ProviderErrors {

	/**
	 * Replacement for removed credentials.
	 */
	private const HIDDEN = '[hidden]';

	/**
	 * Longest connection detail shown, in characters.
	 */
	private const MAX_DETAIL = 200;

	/**
	 * Credential shapes, whole or masked, and what replaces them.
	 */
	private const PATTERNS = [
		// Known key prefixes: OpenAI, Claude and OpenRouter (sk-), Google.
		'~\b(?:sk|pk|rk)-[^\s"\'<>]+~iu'              => self::HIDDEN,
		'~\b(?:AIza|AQ\.)[^\s"\'<>]+~u'               => self::HIDDEN,
		'~\b(?:Bearer|Basic)\s+[^\s"\'<>]+~iu'        => self::HIDDEN,
		// A value after a key, token or authorization label.
		'~((?:\bkey|[ _-]key|\bapikey|\bauthorization|\btoken)(?:\s+provided)?["\']?\s*[=:]\s*["\']?)[^\s"\'<>]+~iu' => '$1' . self::HIDDEN,
		// Any other value masked with asterisks or bullets.
		'~[^\s"\'<>]*(?:[*•]{2,}|[*•]…)[^\s"\'<>]*~u' => self::HIDDEN,
	];

	/**
	 * Message for an HTTP error status from OpenAI, Gemini or Claude.
	 *
	 * @param string $provider Provider name.
	 * @param int    $code     HTTP status.
	 * @param string $body     Raw response body.
	 *
	 * @return string
	 */
	public static function http( string $provider, int $code, string $body ): string {
		$detail = self::detail( $body );

		if ( 401 === $code || preg_match( '/api[ _-]?key (?:not valid|expired|not found)|(?:invalid|incorrect|expired) (?:x-)?api[ _-]?key/i', $detail ) ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s rejected the API key (HTTP %2$d). Check or replace it in Media Library Tools → Settings → AI.', 'media-library-tools' );
		} elseif ( 402 === $code || preg_match( '/credit balance|insufficient_quota/i', $detail ) ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( 'Your %1$s account does not have enough credit (HTTP %2$d). Check your plan and billing, then try again.', 'media-library-tools' );
		} elseif ( 403 === $code || false !== stripos( $detail, 'location is not supported' ) ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s refused access (HTTP %2$d). Check the permissions of your API key and whether your region is supported.', 'media-library-tools' );
		} elseif ( 404 === $code ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( 'The selected %1$s model is not available to your account (HTTP %2$d). Choose another model in Media Library Tools → Settings → AI.', 'media-library-tools' );
		} elseif ( 408 === $code || 504 === $code ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s took too long to respond (HTTP %2$d). Try again.', 'media-library-tools' );
		} elseif ( 413 === $code ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( 'The request is too large for %1$s (HTTP %2$d). Use a smaller image.', 'media-library-tools' );
		} elseif ( 429 === $code ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s rate limit or quota reached (HTTP %2$d). Wait and try again, or check your plan and billing.', 'media-library-tools' );
		} elseif ( $code >= 500 ) {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s is temporarily unavailable (HTTP %2$d). Try again later.', 'media-library-tools' );
		} else {
			/* translators: 1: AI provider name, 2: HTTP status code. */
			$text = __( '%1$s could not process this request (HTTP %2$d). Check the selected model and the image.', 'media-library-tools' );
		}

		return sprintf( $text, $provider, $code );
	}

	/**
	 * Message for a request that got no response.
	 *
	 * Keeps cURL's own reason, which comes from this server and not from the
	 * provider. Any other text is dropped.
	 *
	 * @param string $provider Provider name.
	 * @param string $reason   WordPress HTTP API error message.
	 *
	 * @return string
	 */
	public static function connection( string $provider, string $reason ): string {
		$reason = self::redact( $reason );

		if ( preg_match( '/^cURL error \d+: .{0,' . self::MAX_DETAIL . '}/u', $reason, $match ) ) {
			/* translators: 1: AI provider name, 2: technical reason. */
			return sprintf( __( 'Could not get a response from %1$s: %2$s', 'media-library-tools' ), $provider, $match[0] );
		}

		/* translators: %s: AI provider name. */
		return sprintf( __( 'Could not connect to %s. Check that your server can reach it, then try again.', 'media-library-tools' ), $provider );
	}

	/**
	 * Message for anything thrown while generating a suggestion.
	 *
	 * Only exceptions raised by the AI classes in this folder have a message
	 * written for users. Others, such as a PHP error or an exception from
	 * another plugin's hook, can hold anything.
	 *
	 * @param \Throwable $error Caught error.
	 *
	 * @return string
	 */
	public static function from_throwable( \Throwable $error ): string {
		$message = $error instanceof \Exception && dirname( $error->getFile() ) === __DIR__
			? self::redact( $error->getMessage() )
			: '';

		return '' !== $message ? $message : __( 'The AI suggestion could not be generated because of an unexpected error. Try again, or check the AI settings.', 'media-library-tools' );
	}

	/**
	 * Remove credentials from a message.
	 *
	 * @param string $message Message.
	 *
	 * @return string Cleaned message, or '' when it could not be checked.
	 */
	private static function redact( string $message ): string {
		foreach ( array_keys( Credentials::PROVIDERS ) as $provider ) {
			$key = Credentials::resolve( $provider )['key'];
			if ( '' !== $key ) {
				$message = str_replace( [ $key, esc_html( $key ), rawurlencode( $key ) ], self::HIDDEN, $message );
			}
		}

		// Null when the text is not valid UTF-8.
		return (string) preg_replace( array_keys( self::PATTERNS ), array_values( self::PATTERNS ), $message );
	}

	/**
	 * The provider's error text and codes, for choosing a message only.
	 *
	 * @param string $body Raw response body.
	 *
	 * @return string
	 */
	private static function detail( string $body ): string {
		$data  = json_decode( $body, true );
		$error = is_array( $data ) ? ( $data['error'] ?? null ) : null;

		return is_array( $error ) ? implode( ' ', array_filter( $error, 'is_string' ) ) : '';
	}
}
