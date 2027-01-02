<?php
/**
 * Search Console through the site owner's own OAuth client. Read-only access.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

defined( 'ABSPATH' ) || exit;

final class Google {

	private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
	private const TOKEN = 'https://oauth2.googleapis.com/token';
	private const API   = 'https://www.googleapis.com/webmasters/v3/sites';
	private const ROWS  = 5000;

	public function __construct( private readonly Accounts $accounts ) {
	}

	/** The address the site owner registers in the OAuth client. */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=fwseo_google_callback' );
	}

	public function auth_url( string $state ): string {
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
			array(
				'client_id'     => $this->accounts->get( 'google_id' ),
				'redirect_uri'  => self::redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPE,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			)
		);
	}

	/**
	 * Finish the connection with the code Google sent back.
	 *
	 * @throws \RuntimeException With a message for the site owner.
	 */
	public function connect( string $code ): void {
		$tokens = $this->token(
			array(
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::redirect_uri(),
			)
		);
		if ( empty( $tokens['refresh_token'] ) ) {
			throw new \RuntimeException( esc_html__( 'Google did not give lasting access. Try to connect again.', 'featherweight-seo' ) );
		}
		$sites    = Http::json( self::API, self::bearer( (string) $tokens['access_token'] ) );
		$verified = array_filter( (array) ( $sites['siteEntry'] ?? array() ), static fn( $s ): bool => is_array( $s ) && 'siteUnverifiedUser' !== ( $s['permissionLevel'] ?? '' ) );
		$property = Rows::property( array_map( 'strval', array_column( $verified, 'siteUrl' ) ), home_url( '/' ) );
		if ( '' === $property ) {
			throw new \RuntimeException( esc_html__( 'This Google account has no verified Search Console property for this site.', 'featherweight-seo' ) );
		}
		$this->accounts->save(
			array(
				'google_refresh'  => (string) $tokens['refresh_token'],
				'google_property' => $property,
			)
		);
	}

	/** Forget the access here and at Google. */
	public function disconnect(): void {
		wp_remote_post( 'https://oauth2.googleapis.com/revoke', array( 'body' => array( 'token' => $this->accounts->get( 'google_refresh' ) ) ) );
		$this->accounts->save(
			array(
				'google_refresh'  => '',
				'google_property' => '',
			)
		);
	}

	/**
	 * Pages of the last 28 complete days. Google's data is two to three days behind.
	 *
	 * @return array<string,array{0:int,1:int,2:float}>
	 * @throws \RuntimeException With a message for the site owner.
	 */
	public function pages(): array {
		$tokens = $this->token(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $this->accounts->get( 'google_refresh' ),
			)
		);
		$answer = Http::json(
			self::API . '/' . rawurlencode( $this->accounts->get( 'google_property' ) ) . '/searchAnalytics/query',
			array_merge_recursive(
				self::bearer( (string) $tokens['access_token'] ),
				array(
					'method'  => 'POST',
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => (string) wp_json_encode(
						array(
							'startDate'  => gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ),
							'endDate'    => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ),
							'dimensions' => array( 'page' ),
							'rowLimit'   => self::ROWS,
						)
					),
				)
			)
		);
		return Rows::google( (array) ( $answer['rows'] ?? array() ), home_url( '/' ) );
	}

	/**
	 * @param array<string,string> $body
	 * @return array<mixed>
	 */
	private function token( array $body ): array {
		$tokens = Http::json(
			self::TOKEN,
			array(
				'method' => 'POST',
				'body'   => $body + array(
					'client_id'     => $this->accounts->get( 'google_id' ),
					'client_secret' => $this->accounts->get( 'google_secret' ),
				),
			)
		);
		if ( empty( $tokens['access_token'] ) ) {
			throw new \RuntimeException( esc_html__( 'Google did not give access.', 'featherweight-seo' ) );
		}
		return $tokens;
	}

	/**
	 * @return array{headers:array<string,string>}
	 */
	private static function bearer( string $token ): array {
		return array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) );
	}
}
