<?php
/**
 * Site verification codes and social profiles of another plugin as our settings.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

final class SiteLinks {

	/**
	 * Codes for services we have no field for are named in "unsupported", so
	 * that the owner can add them by hand before the site loses access.
	 *
	 * @param array<string,mixed> $codes Service name => code or a whole meta tag.
	 * @return array<string,mixed>
	 */
	public static function verification( array $codes ): array {
		$out = array();
		foreach ( $codes as $service => $code ) {
			$code = is_scalar( $code ) ? trim( (string) $code ) : '';
			if ( preg_match( '/content=["\']?([^"\'\s>]+)/i', $code, $m ) ) {
				$code = $m[1];
			}
			if ( '' === $code ) {
				continue;
			}
			if ( in_array( $service, array( 'google', 'bing', 'pinterest' ), true ) ) {
				$out[ 'verify_' . $service ] = $code;
			} else {
				$out['unsupported'][] = ucfirst( $service ) . ' verification code';
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $profiles Profile addresses; a value may hold several, one per line. An X handle is turned into an address.
	 * @return array<string,string[]>
	 */
	public static function profiles( array $profiles ): array {
		$urls = array();
		foreach ( $profiles as $name => $value ) {
			foreach ( is_scalar( $value ) ? (array) preg_split( '/\s+/', trim( (string) $value ) ) : array() as $url ) {
				$url = (string) $url;
				if ( 'twitter' === $name && preg_match( '/^@?(\w{1,15})$/', $url, $m ) ) {
					$url = 'https://x.com/' . $m[1];
				}
				if ( preg_match( '~^https?://[^/]+~i', $url ) ) {
					$urls[] = $url;
				}
			}
		}
		$urls = array_values( array_unique( $urls ) );
		return $urls ? array( 'same_as' => $urls ) : array();
	}
}
