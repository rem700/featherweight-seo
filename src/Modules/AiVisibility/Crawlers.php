<?php
/**
 * Known AI crawlers and robots.txt rules for them.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\AiVisibility;

defined( 'ABSPATH' ) || exit;

final class Crawlers {

	/**
	 * User agents grouped by operator. "training" bots collect data for model
	 * training; "search" and "user" bots fetch pages to answer people, so
	 * blocking them also removes the site from those answers.
	 *
	 * @return array<string,array{operator:string,purpose:string}>
	 */
	public static function all(): array {
		$list = array(
			'GPTBot'             => array(
				'operator' => 'OpenAI',
				'purpose'  => 'training',
			),
			'OAI-SearchBot'      => array(
				'operator' => 'OpenAI',
				'purpose'  => 'search',
			),
			'ChatGPT-User'       => array(
				'operator' => 'OpenAI',
				'purpose'  => 'user',
			),
			'ClaudeBot'          => array(
				'operator' => 'Anthropic',
				'purpose'  => 'training',
			),
			'Claude-SearchBot'   => array(
				'operator' => 'Anthropic',
				'purpose'  => 'search',
			),
			'Claude-User'        => array(
				'operator' => 'Anthropic',
				'purpose'  => 'user',
			),
			'Google-Extended'    => array(
				'operator' => 'Google',
				'purpose'  => 'training',
			),
			'Applebot-Extended'  => array(
				'operator' => 'Apple',
				'purpose'  => 'training',
			),
			'PerplexityBot'      => array(
				'operator' => 'Perplexity',
				'purpose'  => 'search',
			),
			'Perplexity-User'    => array(
				'operator' => 'Perplexity',
				'purpose'  => 'user',
			),
			'Meta-ExternalAgent' => array(
				'operator' => 'Meta',
				'purpose'  => 'training',
			),
			'Amazonbot'          => array(
				'operator' => 'Amazon',
				'purpose'  => 'search',
			),
			'Bytespider'         => array(
				'operator' => 'ByteDance',
				'purpose'  => 'training',
			),
			'CCBot'              => array(
				'operator' => 'Common Crawl',
				'purpose'  => 'training',
			),
		);

		/**
		 * Filters the list of AI crawlers offered in settings.
		 *
		 * @param array<string,array{operator:string,purpose:string}> $list User agent => info.
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'fwseo_ai_crawlers', $list ) : $list;
	}

	/**
	 * robots.txt block disallowing the given user agents.
	 *
	 * @param string[] $blocked User agents chosen in settings; unknown ones are ignored.
	 */
	public static function robots_rules( array $blocked ): string {
		$known  = self::all();
		$agents = array_values( array_intersect( array_keys( $known ), $blocked ) );
		if ( ! $agents ) {
			return '';
		}
		$out = "# Featherweight SEO: AI crawlers\n";
		foreach ( $agents as $agent ) {
			$out .= 'User-agent: ' . $agent . "\n";
		}
		return $out . "Disallow: /\n";
	}
}
