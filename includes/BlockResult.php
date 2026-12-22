<?php
/**
 * Result value of HtmlBlocker::rewrite().
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Result of HtmlBlocker::rewrite().
 */
final class BlockResult {

	/**
	 * Rewritten HTML.
	 *
	 * @var string
	 */
	private $html;

	/**
	 * Service keys found.
	 *
	 * @var string[]
	 */
	private $found;

	/**
	 * Constructor.
	 *
	 * @param string   $html  HTML.
	 * @param string[] $found Keys.
	 */
	public function __construct( string $html, array $found ) {
		$this->html  = $html;
		$this->found = $found;
	}

	/**
	 * Rewritten HTML.
	 */
	public function html(): string {
		return $this->html;
	}

	/**
	 * Unique service keys in order of appearance (blocked or not).
	 */
	public function found(): array {
		return $this->found;
	}
}
