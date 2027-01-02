<?php
/**
 * JSON requests to the two APIs with readable errors.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

defined( 'ABSPATH' ) || exit;

final class Http {

	private const TIMEOUT = 20;

	/**
	 * @param array<string,mixed> $args Arguments for wp_remote_request().
	 * @return array<mixed>
	 * @throws \RuntimeException With a message for the site owner.
	 */
	public static function json( string $url, array $args = array() ): array {
		$response = wp_remote_request( $url, $args + array( 'timeout' => self::TIMEOUT ) );
		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( esc_html( $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : array();
		if ( 200 !== $status ) {
			$error = $data['error'] ?? $data['Message'] ?? '';
			if ( is_array( $error ) ) {
				$error = $error['message'] ?? '';
			}
			if ( 'invalid_grant' === $error ) {
				$error = __( 'Google ended the connection. Connect again. If this happens every week, set the publishing status of your OAuth consent screen to "In production".', 'featherweight-seo' );
			}
			throw new \RuntimeException( esc_html( trim( $error . ' (' . $status . ')' ) ) );
		}
		return $data;
	}
}
