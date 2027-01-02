<?php
/**
 * The site owner's own API access. Secrets are kept in one option that is not
 * autoloaded, or in wp-config.php constants, and are never printed again.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

defined( 'ABSPATH' ) || exit;

final class Accounts {

	public const OPTION = 'fwseo_search_accounts';

	private const CONSTANTS = array(
		'google_id'     => 'FWSEO_GOOGLE_CLIENT_ID',
		'google_secret' => 'FWSEO_GOOGLE_CLIENT_SECRET',
		'bing_key'      => 'FWSEO_BING_API_KEY',
	);

	/**
	 * @param string $key google_id, google_secret, google_refresh, google_property or bing_key.
	 */
	public function get( string $key ): string {
		if ( $this->is_constant( $key ) ) {
			return (string) constant( self::CONSTANTS[ $key ] );
		}
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? (string) ( $stored[ $key ] ?? '' ) : '';
	}

	public function is_constant( string $key ): bool {
		return isset( self::CONSTANTS[ $key ] ) && defined( self::CONSTANTS[ $key ] );
	}

	/**
	 * @param array<string,string> $values
	 */
	public function save( array $values ): void {
		$stored = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_filter( $values + ( is_array( $stored ) ? $stored : array() ), static fn( $v ): bool => '' !== $v ), false );
	}

	public function google_ready(): bool {
		return '' !== $this->get( 'google_id' ) && '' !== $this->get( 'google_secret' );
	}

	public function google_connected(): bool {
		return $this->google_ready() && '' !== $this->get( 'google_refresh' );
	}

	public function connected(): bool {
		return $this->google_connected() || '' !== $this->get( 'bing_key' );
	}
}
