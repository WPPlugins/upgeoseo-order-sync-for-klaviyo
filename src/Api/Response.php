<?php

namespace UPGeoSEO\Klaviyo\Api;

defined( 'ABSPATH' ) || exit;

final class Response {

	const OK              = 'ok';
	const INVALID_KEY     = 'invalid_key';
	const MISSING_SCOPE   = 'missing_scope';
	const RATE_LIMITED    = 'rate_limited';
	const INVALID_REQUEST = 'invalid_request';
	const SERVER_ERROR    = 'server_error';
	const NETWORK_ERROR   = 'network_error';

	/**
	 * @var string
	 */
	private $kind;

	/**
	 * @var int
	 */
	private $status;

	/**
	 * @var array<mixed>
	 */
	private $body;

	/**
	 * @var string
	 */
	private $error_code;

	/**
	 * @var string
	 */
	private $error_detail;

	/**
	 * @var string[]
	 */
	private $missing_scopes;

	/**
	 * @var int|null
	 */
	private $retry_after;

	/**
	 * @var array{limit: string, remaining: int|null, reset: int|null}|null
	 */
	private $rate_limit;

	/**
	 * @param array<mixed>                                                   $body           Decoded JSON body.
	 * @param string[]                                                       $missing_scopes Scopes a 403 names.
	 * @param array{limit: string, remaining: int|null, reset: int|null}|null $rate_limit     RateLimit-* headers.
	 */
	public function __construct( string $kind, int $status, array $body, string $error_code, string $error_detail, array $missing_scopes, ?int $retry_after, ?array $rate_limit ) {
		$this->kind           = $kind;
		$this->status         = $status;
		$this->body           = $body;
		$this->error_code     = $error_code;
		$this->error_detail   = $error_detail;
		$this->missing_scopes = $missing_scopes;
		$this->retry_after    = $retry_after;
		$this->rate_limit     = $rate_limit;
	}

	public function kind(): string {
		return $this->kind;
	}

	public function is_ok(): bool {
		return self::OK === $this->kind;
	}

	public function status(): int {
		return $this->status;
	}

	/**
	 * @return array<mixed>
	 */
	public function body(): array {
		return $this->body;
	}

	public function error_code(): string {
		return $this->error_code;
	}

	public function error_detail(): string {
		return $this->error_detail;
	}

	public function error_pointer(): string {
		$error = isset( $this->body['errors'][0] ) && is_array( $this->body['errors'][0] ) ? $this->body['errors'][0] : array();
		return isset( $error['source']['pointer'] ) && is_string( $error['source']['pointer'] ) ? $error['source']['pointer'] : '';
	}

	/**
	 * @return string[]
	 */
	public function missing_scopes(): array {
		return $this->missing_scopes;
	}

	public function retry_after(): ?int {
		return $this->retry_after;
	}

	/**
	 * @return array{limit: string, remaining: int|null, reset: int|null}|null
	 */
	public function rate_limit(): ?array {
		return $this->rate_limit;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'kind'           => $this->kind,
			'status'         => $this->status,
			'error_code'     => $this->error_code,
			'error_detail'   => $this->error_detail,
			'missing_scopes' => $this->missing_scopes,
			'retry_after'    => $this->retry_after,
			'rate_limit'     => $this->rate_limit,
			'body'           => $this->body,
		);
	}
}
