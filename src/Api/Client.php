<?php

namespace UPGeoSEO\Klaviyo\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to Klaviyo's REST API through WordPress's HTTP API: no SDK, no Guzzle (guideline 13). Every request carries
 */
final class Client {

	const BASE_URL = 'https://a.klaviyo.com/api/';

	const REVISION = '2026-10-15';

	const TIMEOUT = 15;

	const MEDIA_TYPE = 'application/vnd.api+json';

	/**
	 * @var string
	 */
	private $key;

	public function __construct( string $key ) {
		$this->key = $key;
	}

	public function get_accounts(): Response {
		return $this->request( 'GET', 'accounts/' );
	}

	/**
	 * @param array<string, mixed> $body JSON:API body, as Events\Payload builds it.
	 */
	public function create_event( array $body ): Response {
		return $this->request( 'POST', 'events/', $body );
	}

	/**
	 * @param array<string, mixed> $body JSON:API body, as Import\Batch builds it.
	 */
	public function bulk_create_events( array $body ): Response {
		return $this->request( 'POST', 'event-bulk-create-jobs/', $body );
	}

	/**
	 * @param array<string, mixed> $body JSON:API body, as Consent\Subscription builds it.
	 */
	public function bulk_subscribe( array $body ): Response {
		return $this->request( 'POST', 'profile-subscription-bulk-create-jobs/', $body );
	}

	/**
	 * @param string|null $cursor The page cursor from the previous page's `links.next`, or null for the first page.
	 */
	public function get_lists( ?string $cursor = null ): Response {
		$query = array(
			'fields[list]' => 'name,opt_in_process',
			'sort'         => 'name',
		);
		if ( null !== $cursor && '' !== $cursor ) {
			$query['page[cursor]'] = $cursor;
		}
		return $this->request( 'GET', 'lists/?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
	}

	public function get_list( string $id ): Response {
		return $this->request( 'GET', 'lists/' . rawurlencode( $id ) . '/?' . http_build_query( array( 'fields[list]' => 'name,opt_in_process' ), '', '&', PHP_QUERY_RFC3986 ) );
	}

	/**
	 * @param string            $path   Path under /api/, such as "events/".
	 * @param array<mixed>|null $body   Encoded as JSON; use stdClass for an empty object.
	 */
	public function request( string $method, string $path, ?array $body = null ): Response {
		$headers = array(
			'Authorization' => 'Klaviyo-API-Key ' . $this->key,
			'revision'      => self::REVISION,
			'accept'        => self::MEDIA_TYPE,
		);
		$args    = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'user-agent'  => 'upgeoseo-order-sync-for-klaviyo/' . UPGEOSEO_KL_VERSION,
			'headers'     => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['content-type'] = self::MEDIA_TYPE;
			$args['body']                    = (string) wp_json_encode( $body );
		}

		$started = microtime( true );
		$raw     = wp_remote_request( self::BASE_URL . ltrim( $path, '/' ), $args );

		$response = is_wp_error( $raw )
			? new Response( Response::NETWORK_ERROR, 0, array(), (string) $raw->get_error_code(), $this->mask( $raw->get_error_message() ), array(), null, null )
			: $this->response( $raw );

		if ( has_action( 'upgeoseo_kl_api_call' ) ) {
			/**
			 * @param string   $method        HTTP method.
			 * @param string   $path          Path under /api/, with its query.
			 * @param string   $request_body  The request body as JSON, or '' without a body.
			 * @param Response $response      The result.
			 * @param string   $response_body The response body as JSON.
			 * @param int      $duration_ms   Milliseconds the call took.
			 */
			do_action(
				'upgeoseo_kl_api_call',
				$method,
				$path,
				null === $body ? '' : $this->mask( (string) wp_json_encode( $body ) ),
				$response,
				$this->mask( (string) wp_json_encode( $response->body() ) ),
				(int) round( ( microtime( true ) - $started ) * 1000 )
			);
		}
		return $response;
	}

	/**
	 * @param array<mixed> $raw Response of wp_remote_request().
	 */
	private function response( array $raw ): Response {
		$status  = (int) wp_remote_retrieve_response_code( $raw );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $raw ), true );
		$body    = is_array( $decoded ) ? $decoded : array();
		$error   = isset( $body['errors'][0] ) && is_array( $body['errors'][0] ) ? $body['errors'][0] : array();
		$code    = isset( $error['code'] ) && is_scalar( $error['code'] ) ? (string) $error['code'] : '';
		$detail  = isset( $error['detail'] ) && is_scalar( $error['detail'] ) ? $this->mask( (string) $error['detail'] ) : '';

		if ( $status >= 200 && $status < 300 ) {
			return new Response( Response::OK, $status, $body, '', '', array(), null, $this->rate_limit( $raw ) );
		}
		$kind = self::kind( $status );
		return new Response(
			$kind,
			$status,
			$body,
			$code,
			$detail,
			Response::MISSING_SCOPE === $kind ? self::scopes_in( $detail ) : array(),
			Response::RATE_LIMITED === $kind ? self::retry_after( $raw ) : null,
			null
		);
	}

	private static function kind( int $status ): string {
		if ( 401 === $status ) {
			return Response::INVALID_KEY;
		}
		if ( 403 === $status ) {
			return Response::MISSING_SCOPE;
		}
		if ( 429 === $status ) {
			return Response::RATE_LIMITED;
		}
		if ( $status >= 400 && $status < 500 ) {
			return Response::INVALID_REQUEST;
		}
		return Response::SERVER_ERROR;
	}

	/**
	 * @return string[]
	 */
	private static function scopes_in( string $detail ): array {
		if ( ! preg_match( '/missing required scopes?:\s*([a-z_]+:[a-z]+(?:\s*,\s*[a-z_]+:[a-z]+)*)/i', $detail, $match ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $match[1] ) ) ) ) );
	}

	/**
	 * @param array<mixed> $raw Response of wp_remote_request().
	 */
	private static function retry_after( array $raw ): int {
		$value = self::header( $raw, 'retry-after' );
		return max( 1, (int) $value );
	}

	/**
	 * @param array<mixed> $raw Response of wp_remote_request().
	 * @return array{limit: string, remaining: int|null, reset: int|null}|null
	 */
	private function rate_limit( array $raw ): ?array {
		$limit = self::header( $raw, 'ratelimit-limit' );
		if ( '' === $limit ) {
			return null;
		}
		$remaining = self::header( $raw, 'ratelimit-remaining' );
		$reset     = self::header( $raw, 'ratelimit-reset' );
		return array(
			'limit'     => $limit,
			'remaining' => '' === $remaining ? null : (int) $remaining,
			'reset'     => '' === $reset ? null : (int) $reset,
		);
	}

	/**
	 * @param array<mixed> $raw  Response of wp_remote_request().
	 */
	private static function header( array $raw, string $name ): string {
		$value = wp_remote_retrieve_header( $raw, $name );
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * @param string $text Text that Klaviyo or the HTTP API produced.
	 */
	private function mask( string $text ): string {
		if ( '' === $this->key ) {
			return $text;
		}
		return str_replace( $this->key, '••••' . substr( $this->key, -4 ), $text );
	}
}
