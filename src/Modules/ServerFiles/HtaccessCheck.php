<?php
/**
 * Decides whether a site still works after .htaccess was changed. Pure, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\ServerFiles;

defined( 'ABSPATH' ) || exit;

final class HtaccessCheck {

	/**
	 * Compare HTTP statuses of the same addresses before and after the change.
	 * 0 means no answer.
	 *
	 * @param array<string,int> $before
	 * @param array<string,int> $after
	 */
	public static function broke( array $before, array $after ): bool {
		foreach ( $before as $url => $old ) {
			$new = $after[ $url ] ?? 0;
			if ( $old < 400 && ( 0 === $new || $new >= 400 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The change can be checked only when the site answers normally before it.
	 *
	 * @param array<string,int> $before
	 */
	public static function can_check( array $before ): bool {
		foreach ( $before as $status ) {
			if ( $status < 200 || $status >= 400 ) {
				return false;
			}
		}
		return array() !== $before;
	}

	/** True when robots.txt rules stop all crawlers from reading the whole site. */
	public static function blocks_site( string $robots ): bool {
		$all    = false;
		$in_use = false; // The group already has rules, so the next User-agent starts a new one.
		$lines  = preg_split( '/\r\n|\r|\n/', $robots );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( preg_match( '/^user-agent\s*:\s*(.*)$/i', $line, $m ) ) {
				$all    = ( $in_use ? false : $all ) || '*' === trim( $m[1] );
				$in_use = false;
			} elseif ( preg_match( '/^(allow|disallow)\s*:\s*(.*)$/i', $line, $m ) ) {
				$in_use = true;
				if ( $all && 'disallow' === strtolower( $m[1] ) && in_array( trim( $m[2] ), array( '/', '/*' ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
