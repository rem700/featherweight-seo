<?php
/**
 * Fetches both sources and keeps the last result.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

defined( 'ABSPATH' ) || exit;

final class Report {

	public const OPTION = 'fwseo_search_report';

	private const BING = 'https://ssl.bing.com/webmaster/api.svc/json/GetPageStats';

	public function __construct( private readonly Accounts $accounts, private readonly Google $google ) {
	}

	/**
	 * @return array{time:int,google:array<string,array{0:int,1:int,2:float}>,bing:array<string,array{0:int,1:int,2:float}>,errors:array<string,string>}
	 */
	public function get(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'time'   => 0,
				'google' => array(),
				'bing'   => array(),
				'errors' => array(),
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/** Ask both services. A source that fails keeps its last numbers and gets an error message. */
	public function refresh(): void {
		$report           = $this->get();
		$report['errors'] = array();
		$sources          = array(
			'google' => $this->accounts->google_connected() ? array( $this->google, 'pages' ) : null,
			'bing'   => '' !== $this->accounts->get( 'bing_key' ) ? array( $this, 'bing' ) : null,
		);
		foreach ( $sources as $name => $load ) {
			if ( ! $load ) {
				$report[ $name ] = array();
				continue;
			}
			try {
				$report[ $name ] = $load();
			} catch ( \RuntimeException $e ) {
				$report['errors'][ $name ] = $e->getMessage();
			}
		}
		$report['time'] = time();
		update_option( self::OPTION, $report, false );
	}

	/**
	 * @return array<string,array{0:int,1:int,2:float}>
	 * @throws \RuntimeException With a message for the site owner.
	 */
	public function bing(): array {
		$query  = array(
			'siteUrl' => home_url( '/' ),
			'apikey'  => $this->accounts->get( 'bing_key' ),
		);
		$answer = Http::json( self::BING . '?' . http_build_query( $query ) );
		return Rows::bing( (array) ( $answer['d'] ?? array() ), home_url( '/' ), time() );
	}
}
