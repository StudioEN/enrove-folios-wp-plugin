<?php
namespace Enrove\Wp_Themes;

use Enrove\Themes\Font_Loader;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * What each of a theme's styles looks like, for the Customize tab: its
 * colours, a few more of its palette, and the font of its headings.
 *
 * WordPress works these out in the browser, for the active theme only. Here
 * they are read from the theme's files, following the references a value may
 * take to reach a colour: a palette's, a `custom` variable's, or another
 * style's.
 *
 * @since 1.0.0
 */
class Swatches
{
	const MAX_DOTS = 3;

	/** Letters, numbers and the marks a colour function uses: nothing that could end a declaration. */
	const COLOR = '/^(?:#[0-9a-f]{3,8}|(?:rgb|hsl|hwb|lab|lch|oklab|oklch|color|color-mix)a?\([\w\s.,%#\/()+-]*\)|[a-z]+)$/i';

	private static $faces = array();

	/**
	 * @param array $variation theme.json data over the theme's, or none for the theme itself.
	 * @return array 'background', 'text', 'heading' and 'accent' as CSS colours, 'dots' as a list of them, and 'font' as a stack.
	 */
	public static function get(\WP_Theme $theme, array $variation = array()): array
	{
		static $themes = array();
		$slug = $theme->get_stylesheet();
		if (!isset($themes[$slug])) {
			$themes[$slug] = Styles::read_theme_json($theme);
		}

		$json = Styles::merge_json($themes[$slug], array_intersect_key($variation, array('settings' => 0, 'styles' => 0)));
		$styles = $json['styles'] ?? array();
		$variables = static::get_variables($json['settings'] ?? array());
		$pick = static function (array $paths) use ($styles, $variables) {
			foreach ($paths as $path) {
				$value = static::follow(_wp_array_get($styles, explode('.', $path)), $styles, $variables);
				if ($value !== '') {
					return $value;
				}
			}
			return '';
		};
		$color = static function (array $paths) use ($pick) {
			return static::clean_color($pick($paths));
		};

		$background = $color(array('color.background')) ?: '#ffffff';
		$text = $color(array('color.text')) ?: '#000000';
		$dots = array();
		foreach ($json['settings']['color']['palette'] ?? array() as $entry) {
			$dot = static::clean_color(static::follow($entry['color'] ?? '', $styles, $variables));
			if ($dot !== '' && !in_array($dot, array_merge($dots, array($background, $text, 'transparent')), true)) {
				$dots[] = $dot;
			}
		}

		$font = $pick(array('elements.heading.typography.fontFamily', 'elements.h1.typography.fontFamily', 'blocks.core/heading.typography.fontFamily', 'typography.fontFamily'));
		static::note_face($theme, $font, $json['settings']['typography']['fontFamilies'] ?? array());

		return array(
			'background' => $background,
			'text' => $text,
			'heading' => $color(array('elements.heading.color.text', 'elements.h1.color.text')) ?: $text,
			'accent' => $color(array('elements.button.color.background', 'blocks.core/button.color.background', 'elements.link.color.text')),
			'dots' => array_slice($dots, 0, self::MAX_DOTS),
			'font' => Font_Loader::sanitize_css_stack($font),
		);
	}

	/** The @font-face rules for the fonts of the styles read so far, from the theme's own files. */
	public static function get_font_css(): string
	{
		return implode("\n", self::$faces);
	}

	/** A colour as `#rrggbb`, which is all a colour field takes, or ''. One that lets some of the page through is given as it looks there. */
	public static function get_hex(string $color, string $page = '#ffffff'): string
	{
		if (preg_match('/^#(?:[0-9a-f]{8})$/', $color) && preg_match('/^#[0-9a-f]{6}$/', $page)) {
			$alpha = hexdec(substr($color, 7)) / 255;
			$hex = '#';
			foreach (array(1, 3, 5) as $at) {
				$hex .= sprintf('%02x', (int) round(hexdec(substr($color, $at, 2)) * $alpha + hexdec(substr($page, $at, 2)) * (1 - $alpha)));
			}
			return $hex;
		}
		if (preg_match('/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})\s*\)$/', $color, $match)) {
			return sprintf('#%02x%02x%02x', min(255, $match[1]), min(255, $match[2]), min(255, $match[3]));
		}
		if (!sanitize_hex_color($color)) {
			return '';
		}

		return strlen($color) === 4 ? preg_replace('/[0-9a-f]/', '$0$0', $color) : $color;
	}

	private static function clean_color(string $value): string
	{
		$value = strtolower(trim($value));

		return preg_match(self::COLOR, $value) ? $value : '';
	}

	/** The CSS variables WordPress would print for these settings. */
	private static function get_variables(array $settings): array
	{
		static $defaults = null;
		if ($defaults === null) {
			$core = wp_json_file_decode(ABSPATH . WPINC . '/theme.json', array('associative' => true));
			$defaults = $core['settings']['color']['palette'] ?? array();
		}

		$variables = array();
		foreach (array_merge($defaults, $settings['color']['palette'] ?? array()) as $entry) {
			$variables['--wp--preset--color--' . _wp_to_kebab_case($entry['slug'] ?? '')] = $entry['color'] ?? '';
		}
		foreach ($settings['typography']['fontFamilies'] ?? array() as $entry) {
			$variables['--wp--preset--font-family--' . _wp_to_kebab_case($entry['slug'] ?? '')] = $entry['fontFamily'] ?? '';
		}

		return $variables + static::flatten($settings['custom'] ?? array(), '--wp--custom');
	}

	private static function flatten(array $values, string $prefix): array
	{
		$variables = array();
		foreach ($values as $key => $value) {
			$name = $prefix . '--' . _wp_to_kebab_case((string) $key);
			if (is_array($value)) {
				$variables += static::flatten($value, $name);
			} else {
				$variables[$name] = (string) $value;
			}
		}

		return $variables;
	}

	/**
	 * A value with its references replaced by what they lead to.
	 *
	 * @param mixed $value
	 */
	private static function follow($value, array $styles, array $variables): string
	{
		for ($step = 0; $step < 10; ++$step) {
			if (is_array($value) && is_string($value['ref'] ?? null)) {
				$value = _wp_array_get(array('styles' => $styles), explode('.', $value['ref']));
				continue;
			}
			if (!is_string($value)) {
				return '';
			}
			if (preg_match('/^var:([\w|-]+)$/', $value, $match)) {
				$value = 'var(--wp--' . str_replace('|', '--', $match[1]) . ')';
			}
			if (strpos($value, 'var(') === false) {
				return trim($value);
			}
			$value = preg_replace_callback('/var\(\s*(--[\w-]+)\s*(?:,\s*([^()]*))?\)/', static function ($match) use ($variables) {
				return (string) ($variables[$match[1]] ?? $match[2] ?? '');
			}, $value);
		}

		return '';
	}

	/** Keeps the rule for a font the theme brings, in the weight closest to a heading's. */
	private static function note_face(\WP_Theme $theme, string $stack, array $families): void
	{
		foreach ($families as $family) {
			if ($stack === '' || ($family['fontFamily'] ?? '') !== $stack) {
				continue;
			}

			$best = null;
			foreach ($family['fontFace'] ?? array() as $face) {
				$weights = array_map('intval', explode(' ', (string) ($face['fontWeight'] ?? '400')));
				$distance = min($weights) <= 500 && max($weights) >= 500 ? 0 : min(abs(500 - min($weights)), abs(500 - max($weights)));
				if (($face['fontStyle'] ?? 'normal') === 'normal' && ($best === null || $distance < $best[0])) {
					$best = array($distance, $face, min($weights) . (count($weights) > 1 ? ' ' . max($weights) : ''));
				}
			}
			if ($best === null) {
				return;
			}

			$name = Font_Loader::sanitize_css_stack("'" . trim((string) ($best[1]['fontFamily'] ?? ''), "\"' ") . "'");
			$url = static::get_file_url($theme, (string) current((array) ($best[1]['src'] ?? '')));
			if ($name !== '' && $url !== '') {
				self::$faces[$name . $url] = '@font-face { font-family: ' . $name . '; font-weight: ' . $best[2] . '; font-display: swap; src: url("' . $url . '"); }';
			}
			return;
		}
	}

	/** The address of a file theme.json names as `file:./…`, or '' for anything not in the theme. */
	private static function get_file_url(\WP_Theme $theme, string $source): string
	{
		$path = strpos($source, 'file:./') === 0 ? substr($source, strlen('file:./')) : '';
		if ($path === '' || validate_file($path) !== 0) {
			return '';
		}
		if (is_file($theme->get_stylesheet_directory() . '/' . $path)) {
			return esc_url_raw($theme->get_stylesheet_directory_uri() . '/' . $path);
		}

		return is_file($theme->get_template_directory() . '/' . $path) ? esc_url_raw($theme->get_template_directory_uri() . '/' . $path) : '';
	}
}
