<?php
namespace Enrove\Wp_Themes;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * The headers and footers of a WordPress theme that suit a folio.
 *
 * Most themes ship sample text in theirs (an address, a phone number, "Powered
 * by WordPress"), and a folio has no place to edit it. Only parts made wholly
 * of blocks that fill themselves in, or that Identity fills in with the
 * folio's own name, logo and menu, are offered. The theme is not the active
 * one on the screen that lists them, so its files are read and never run.
 *
 * @since 1.0.0
 */
class Parts
{
	/** Blocks that hold no text of their own. */
	const SAFE_BLOCKS = array(
		'core/group',
		'core/columns',
		'core/column',
		'core/spacer',
		'core/separator',
		'core/site-logo',
		'core/site-title',
		'core/site-tagline',
		'core/navigation',
		'core/pattern',
		'core/template-part',
	);

	/** At least one of these, or there is nothing to see. */
	const IDENTITY_BLOCKS = array('core/site-logo', 'core/site-title', 'core/navigation');

	/** Part of a window's height past which a header is made for the side of a page. */
	const MAX_HEIGHT = 50;

	/**
	 * One with a search box or a cart, which a folio leaves out, is offered only
	 * when the theme has none without.
	 *
	 * @param string $area 'header' or 'footer'.
	 * @return string[] Part ID (`theme//slug`) => its title.
	 */
	public static function get_choices(\WP_Theme $theme, string $area): array
	{
		$choices = array(0 => array(), 1 => array());
		foreach (Styles::read_theme_json($theme)['templateParts'] ?? array() as $part) {
			$slug = is_array($part) ? sanitize_title($part['name'] ?? '') : '';
			if ($slug === '' || ($part['area'] ?? '') !== $area) {
				continue;
			}
			$names = static::read_blocks($theme, static::read_part($theme, $slug));
			if ($names === null || !array_intersect(self::IDENTITY_BLOCKS, $names)) {
				continue;
			}
			$loses_blocks = (int) (bool) array_intersect(Identity::SITE_BLOCKS, $names);
			$title = (string) ($part['title'] ?? '');
			$choices[$loses_blocks][$theme->get_stylesheet() . '//' . $slug] = $title !== '' ? $title : ucfirst(str_replace('-', ' ', $slug));
		}

		return $choices[0] ?: $choices[1];
	}

	/**
	 * The names of the blocks in some markup and in the patterns and parts it
	 * uses, or null once one of them does not suit a folio.
	 *
	 * @return string[]|null
	 */
	private static function read_blocks(\WP_Theme $theme, string $content, int $depth = 0)
	{
		if ($content === '' || $depth > 5) {
			return null;
		}

		$names = array();
		$blocks = parse_blocks($content);
		while ($blocks) {
			$block = array_shift($blocks);
			$name = (string) $block['blockName'];
			if ($name === '' && trim($block['innerHTML']) === '') {
				continue;
			}
			if (!static::is_safe($block)) {
				return null;
			}
			$names[] = $name;

			if ($name === 'core/pattern' || $name === 'core/template-part') {
				$slug = (string) ($block['attrs']['slug'] ?? '');
				$inner = static::read_blocks($theme, $name === 'core/pattern' ? static::read_pattern($theme, $slug) : static::read_part($theme, $slug), $depth + 1);
				if ($inner === null) {
					return null;
				}
				$names = array_merge($names, $inner);
			} elseif ($name !== 'core/navigation') {
				// What is in a menu gives way to the folio's pages.
				$blocks = array_merge($blocks, $block['innerBlocks']);
			}
		}

		return $names;
	}

	private static function is_safe(array $block): bool
	{
		$name = (string) $block['blockName'];
		// Search and the like, which Identity leaves out of a folio.
		if (in_array($name, Identity::SITE_BLOCKS, true)) {
			return true;
		}
		if (!in_array($name, self::SAFE_BLOCKS, true) || ($name !== 'core/navigation' && trim(wp_strip_all_tags($block['innerHTML'])) !== '')) {
			return false;
		}

		$height = (string) ($block['attrs']['style']['dimensions']['minHeight'] ?? '');

		return !preg_match('/^([\d.]+)[sdl]?vh$/', $height, $match) || (float) $match[1] <= self::MAX_HEIGHT;
	}

	private static function read_part(\WP_Theme $theme, string $slug): string
	{
		foreach (array_reverse(Styles::get_theme_dirs($theme)) as $dir) {
			foreach (array('parts', 'block-template-parts') as $folder) {
				$path = $dir . '/' . $folder . '/' . $slug . '.html';
				if (validate_file($slug) === 0 && is_readable($path)) {
					return (string) file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of an installed theme.
				}
			}
		}

		return '';
	}

	/** A pattern's markup, without the PHP in it, which is there to translate text and name files. */
	private static function read_pattern(\WP_Theme $theme, string $slug): string
	{
		static $paths = array();
		$key = $theme->get_stylesheet();
		if (!isset($paths[$key])) {
			$paths[$key] = array();
			foreach (Styles::get_theme_dirs($theme) as $dir) {
				foreach ((array) glob($dir . '/patterns/*.php') as $path) {
					$paths[$key][get_file_data($path, array('slug' => 'Slug'))['slug']] = $path;
				}
			}
		}
		if ($slug === '' || !isset($paths[$key][$slug])) {
			return '';
		}

		$source = (string) file_get_contents($paths[$key][$slug]); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of an installed theme.

		return trim((string) preg_replace('/<\?(?:php|=).*?(?:\?>|\z)/s', '', $source));
	}
}
