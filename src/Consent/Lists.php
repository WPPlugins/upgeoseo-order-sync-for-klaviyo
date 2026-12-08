<?php

namespace UPGeoSEO\Klaviyo\Consent;

use UPGeoSEO\Klaviyo\Api\Client;
use UPGeoSEO\Klaviyo\Api\Response;

defined( 'ABSPATH' ) || exit;

final class Lists {

	const MAX_PAGES = 30;

	/**
	 * @param Client $client A client for the connected key.
	 * @return array{lists: array<int, array{id: string, name: string, opt_in_process: string}>, truncated: bool}|Response
	 *         The lists, or the first failed response.
	 */
	public static function load( Client $client ) {
		$lists  = array();
		$cursor = null;
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$response = $client->get_lists( $cursor );
			if ( ! $response->is_ok() ) {
				return $response;
			}
			$body = $response->body();
			foreach ( isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array() as $list ) {
				$entry = self::entry( $list );
				if ( null !== $entry ) {
					$lists[] = $entry;
				}
			}
			$cursor = self::next_cursor( $body );
			if ( null === $cursor ) {
				return array(
					'lists'     => $lists,
					'truncated' => false,
				);
			}
		}
		return array(
			'lists'     => $lists,
			'truncated' => true,
		);
	}

	/**
	 * @param mixed $item A JSON:API list resource.
	 * @return array{id: string, name: string, opt_in_process: string}|null
	 */
	public static function entry( $item ): ?array {
		if ( ! is_array( $item ) || ! isset( $item['id'] ) || ! is_scalar( $item['id'] ) ) {
			return null;
		}
		$attributes = isset( $item['attributes'] ) && is_array( $item['attributes'] ) ? $item['attributes'] : array();
		return array(
			'id'             => sanitize_text_field( (string) $item['id'] ),
			'name'           => isset( $attributes['name'] ) && is_scalar( $attributes['name'] ) ? sanitize_text_field( (string) $attributes['name'] ) : '',
			'opt_in_process' => isset( $attributes['opt_in_process'] ) && is_scalar( $attributes['opt_in_process'] ) ? sanitize_key( (string) $attributes['opt_in_process'] ) : '',
		);
	}

	/**
	 * @param array<mixed> $body A Get Lists body.
	 */
	private static function next_cursor( array $body ): ?string {
		$next = isset( $body['links']['next'] ) && is_string( $body['links']['next'] ) ? $body['links']['next'] : '';
		if ( '' === $next ) {
			return null;
		}
		parse_str( (string) wp_parse_url( $next, PHP_URL_QUERY ), $query );
		$cursor = isset( $query['page']['cursor'] ) && is_string( $query['page']['cursor'] ) ? $query['page']['cursor'] : '';
		return '' === $cursor ? null : $cursor;
	}
}
