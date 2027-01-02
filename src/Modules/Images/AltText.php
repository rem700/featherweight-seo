<?php
/**
 * Fills missing alt and title attributes of images. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Images;

defined( 'ABSPATH' ) || exit;

final class AltText {

	/**
	 * Readable text from a file name or an attachment title, or '' when it
	 * says nothing about the picture (IMG_1234, DSC-0042, a hash…).
	 */
	public static function readable( string $name ): string {
		$name = (string) preg_replace( '/\.(?:jpe?g|png|gif|webp|avif|svg|heic|bmp|tiff?)$/i', '', basename( $name ) );
		$name = (string) preg_replace( '/-(?:\d+x\d+|scaled|rotated|e\d{10,})$/', '', $name );
		$name = trim( (string) preg_replace( '/[\s_\-+.]+/u', ' ', rawurldecode( $name ) ) );
		if ( preg_match( '/^(?:(?:img|image|images|dsc|dscn|dscf|pxl|photo|picture|pic|screenshot|screen shot|screen|whatsapp image|wa|vid|mvimg|untitled|unnamed|download|at|am|pm|copy)\b|[a-z]{0,4}\d+[a-z]{0,2}\b|\s|[()])*$/i', $name ) ) {
			return '';
		}
		if ( preg_match( '/^[0-9a-f ]{12,}$/i', $name ) ) {
			return '';
		}
		return $name;
	}

	/**
	 * Set alt and title on an <img> tag where they are missing or empty.
	 * Images marked as decorative are left alone.
	 */
	public static function fill_tag( string $tag, string $alt, string $title ): string {
		if ( preg_match( '/\srole\s*=\s*["\']?(?:presentation|none)\b|\saria-hidden\s*=\s*["\']?true/i', $tag ) ) {
			return $tag;
		}
		foreach ( array(
			'alt'   => $alt,
			'title' => $title,
		) as $name => $value ) {
			if ( '' === $value || preg_match( '/\s' . $name . '\s*=\s*(?:"[^"]*[^"\s][^"]*"|\'[^\']*[^\'\s][^\']*\')/i', $tag ) ) {
				continue;
			}
			$tag = (string) preg_replace( '/\s' . $name . '(?:\s*=\s*(?:"\s*"|\'\s*\'))?(?=[\s\/>])/i', '', $tag );
			$tag = '<img ' . $name . '="' . esc_attr( $value ) . '"' . substr( $tag, 4 );
		}
		return $tag;
	}
}
