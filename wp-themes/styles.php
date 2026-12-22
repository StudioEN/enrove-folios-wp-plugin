<?php
namespace Enrove\Wp_Themes;

use Enrove\Themes\Font_Loader;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * A folio's own look on top of its WordPress theme: one of the theme's style
 * variations, one of its sets of colours and of fonts, up to three colours, and
 * the folio's fonts, as theme.json data.
 *
 * Styles saved in the Site Editor are stored per theme, so they would be shared
 * by every folio on it. A folio's take their place on the front end. The block
 * editor builds its canvas in the browser from the theme's own layer and that
 * saved post, so there the folio's go into the theme's layer and the post is
 * left out (Switcher).
 *
 * @since 1.0.0
 */
class Styles
{
	/** Folder name => kind => variation key: each theme has its own, so a folio that changes theme and back keeps its choices. */
	const META_VARIATION = '_enrove_wp_variation';
	const META_BACKGROUND = '_enrove_wp_background';
	const META_TEXT = '_enrove_wp_text';
	const META_ACCENT = '_enrove_wp_accent';

	/** The kinds of style variation, in the order they apply. */
	const LOOK = 'look';
	const COLORS = 'color';
	const FONTS = 'font';
	const KINDS = array(self::LOOK, self::COLORS, self::FONTS);

	const HEADING_ELEMENTS = array('heading', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6');
	/** Blocks whose links are the folio's name, titles and menu, and those whose links are in the text. */
	const NAME_BLOCKS = array('core/heading', 'core/navigation', 'core/page-list', 'core/post-title', 'core/site-title');
	const TEXT_BLOCKS = array('core/list', 'core/list-item', 'core/paragraph', 'core/post-content');

	const HEADING_BLOCKS = array('core/heading', 'core/post-title', 'core/query-title', 'core/site-title');

	public static function register(bool $in_editor): void
	{
		add_filter('wp_theme_json_data_user', array(static::class, 'replace_saved_styles'));
		if ($in_editor) {
			add_filter('wp_theme_json_data_theme', array(static::class, 'add_to_theme'));
		}
	}

	public static function replace_saved_styles($data)
	{
		return new \WP_Theme_JSON_Data(static::get_data(Resolver::get_folio_id()), 'custom');
	}

	public static function add_to_theme($data)
	{
		return $data->update_with(static::get_data(Resolver::get_folio_id()));
	}

	/**
	 * The theme's style variations, by file path: WordPress gives them by a
	 * title, which is translated, so it names a different one in each language.
	 * A child theme's file replaces its parent's.
	 *
	 * @return array[] Each with a 'title', a 'kind', and 'settings' and 'styles' as the file has them.
	 */
	public static function get_variations(\WP_Theme $theme): array
	{
		$variations = array();
		$kinds = array();
		foreach (static::get_variation_files($theme) as $key => $path) {
			$variation = static::read_variation($path);
			if ($variation) {
				$variations[$key] = array('kind' => static::get_kind($variation)) + $variation;
				$kinds[dirname($path)][$variations[$key]['kind']] = true;
			}
		}

		// Files in one folder belong together: among whole looks, one that happens
		// to change only colours is a look as well.
		foreach (static::get_variation_files($theme) as $key => $path) {
			if (isset($variations[$key]) && count($kinds[dirname($path)]) > 1) {
				$variations[$key]['kind'] = self::LOOK;
			}
		}

		return $variations;
	}

	/** @return string[] Variation key => path. */
	private static function get_variation_files(\WP_Theme $theme): array
	{
		$paths = array();
		foreach (static::get_theme_dirs($theme) as $dir) {
			if (!is_dir($dir . '/styles')) {
				continue;
			}
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/styles', \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				if ($file->getExtension() === 'json') {
					$path = substr($file->getPathname(), strlen($dir . '/styles/'), -strlen('.json'));
					$paths[sanitize_title(str_replace(array('/', '\\'), '-', $path))] = $file->getPathname();
				}
			}
		}
		ksort($paths);

		return $paths;
	}

	/** @return array Empty for a file that is no style for the page: with `blockTypes` it is for some blocks. */
	private static function read_variation(string $path): array
	{
		$json = wp_json_file_decode($path, array('associative' => true));
		if (!is_array($json) || isset($json['blockTypes'])) {
			return array();
		}

		return $json + array('title' => basename($path, '.json'));
	}

	/** A file that sets only colours is a set of colours, and one that sets only type a set of fonts, as in the Site Editor. */
	private static function get_kind(array $variation): string
	{
		$data = array_filter(array($variation['settings'] ?? array(), $variation['styles'] ?? array()));
		foreach (array(self::COLORS => 'color', self::FONTS => 'typography') as $kind => $property) {
			if ($data && static::holds_only($data, $property)) {
				return $kind;
			}
		}

		return self::LOOK;
	}

	private static function holds_only(array $data, string $property): bool
	{
		foreach ($data as $key => $value) {
			// Themes note beside a set of colours whether it is a dark one.
			$is_scheme = $property === 'color' && is_string($value) && preg_match('/scheme$/i', (string) $key);
			if ($key !== $property && !$is_scheme && (!is_array($value) || !static::holds_only($value, $property))) {
				return false;
			}
		}

		return true;
	}

	/** @return string[] The theme's folder, after its parent's for a child theme. */
	public static function get_theme_dirs(\WP_Theme $theme): array
	{
		return array_unique(array($theme->get_template_directory(), $theme->get_stylesheet_directory()));
	}

	/**
	 * What a folio has chosen of a theme's styles: at most one of each kind.
	 *
	 * @return array[] Kind => the variation, with its 'key'.
	 */
	public static function get_chosen(int $folio_id, \WP_Theme $theme): array
	{
		$choices = get_post_meta($folio_id, self::META_VARIATION, true);
		$keys = is_array($choices) ? ($choices[$theme->get_stylesheet()] ?? array()) : array();
		if (!$keys || !is_array($keys)) {
			return array();
		}

		$chosen = array();
		$files = static::get_variation_files($theme);
		// Colours and fonts go over the look.
		foreach (self::KINDS as $kind) {
			$key = (string) ($keys[$kind] ?? '');
			$variation = isset($files[$key]) ? static::read_variation($files[$key]) : array();
			if ($variation) {
				$chosen[$kind] = array('key' => $key) + $variation;
			}
		}

		return $chosen;
	}

	/** @return array theme.json data for a folio, with nothing in it when it changes nothing. */
	public static function get_data(int $folio_id): array
	{
		static $cache = array();
		if (isset($cache[$folio_id])) {
			return $cache[$folio_id];
		}

		$data = array('settings' => array(), 'styles' => array());

		$chosen = null;
		foreach (static::get_chosen($folio_id, wp_get_theme()) as $variation) {
			// Through core's class: it brings an older file up to the current
			// schema and marks its presets as the theme's, so they replace those.
			$json = new \WP_Theme_JSON(array_diff_key($variation, array('key' => 0)));
			if ($chosen) {
				$chosen->merge($json);
			} else {
				$chosen = $json;
			}
		}
		if ($chosen) {
			$chosen = $chosen->get_raw_data();
			$data['settings'] = $chosen['settings'] ?? array();
			$data['styles'] = $chosen['styles'] ?? array();
		}

		// What the folio's look has so far: its colours and fonts go wherever this
		// sets one, as a rule for one block outranks a rule for the page.
		$theme = static::read_theme_json(wp_get_theme());
		$look = static::merge_json(array('styles' => $theme['styles'] ?? array()), array('styles' => $data['styles']))['styles'];
		$palette = array_merge(
			$theme['settings']['color']['palette'] ?? array(),
			$data['settings']['color']['palette']['theme'] ?? array()
		);
		$data['styles'] = array_replace_recursive(
			$data['styles'],
			static::get_color_styles($folio_id, $look, $palette),
			static::get_font_styles($folio_id, $look)
		);
		$data['version'] = \WP_Theme_JSON::LATEST_SCHEMA;

		return $cache[$folio_id] = $data;
	}

	/** The theme's theme.json, over its parent's. */
	public static function read_theme_json(\WP_Theme $theme): array
	{
		$data = array();
		foreach (static::get_theme_dirs($theme) as $dir) {
			$json = is_readable($dir . '/theme.json') ? wp_json_file_decode($dir . '/theme.json', array('associative' => true)) : null;
			if (is_array($json)) {
				$data = static::merge_json($data, $json);
			}
		}

		return $data;
	}

	/** One theme.json over another. A list, such as a palette, replaces the one below it. */
	public static function merge_json(array $data, array $over): array
	{
		foreach ($over as $key => $value) {
			$is_map = is_array($value) && !isset($value[0]);
			$data[$key] = $is_map && isset($data[$key]) && is_array($data[$key]) && !isset($data[$key][0])
				? static::merge_json($data[$key], $value)
				: $value;
		}

		return $data;
	}

	private static function get_color_styles(int $folio_id, array $look, array $palette): array
	{
		$background = (string) sanitize_hex_color((string) get_post_meta($folio_id, self::META_BACKGROUND, true));
		$text = (string) sanitize_hex_color((string) get_post_meta($folio_id, self::META_TEXT, true));
		$accent = (string) sanitize_hex_color((string) get_post_meta($folio_id, self::META_ACCENT, true));

		$styles = array();
		if ($background !== '') {
			$styles['color']['background'] = $background;
			// A theme's gradient background would cover the colour.
			$styles['color']['gradient'] = 'none';
		}
		if ($text !== '') {
			$styles['color']['text'] = $text;
			foreach (self::HEADING_ELEMENTS as $element) {
				if (isset($look['elements'][$element]['color']['text'])) {
					$styles['elements'][$element]['color']['text'] = $text;
				}
			}
			foreach (array_unique(array_merge(self::HEADING_BLOCKS, self::NAME_BLOCKS)) as $block) {
				if (isset($look['blocks'][$block]['color']['text'])) {
					$styles['blocks'][$block]['color']['text'] = $text;
				}
				if (isset($look['blocks'][$block]['elements']['link']['color']['text'])) {
					$styles['blocks'][$block]['elements']['link']['color']['text'] = $text;
				}
			}
		}
		if ($accent === '') {
			return $styles;
		}

		$text_on_accent = static::get_readable_on($accent);
		$button = array('background' => $accent, 'text' => $text_on_accent);
		// Away from the text's colour, so the contrast only grows.
		$away = $text_on_accent === '#000000' ? '#ffffff' : '#000000';
		$pressed = array('background' => 'color-mix(in srgb, ' . $accent . ' 85%, ' . $away . ')', 'text' => $text_on_accent);

		$styles['elements']['button']['color'] = $button;
		if (isset($look['blocks']['core/button']['color'])) {
			$styles['blocks']['core/button']['color'] = $button;
		}
		// The theme's own hover colours were chosen for its own button.
		foreach (array(':hover', ':focus', ':active') as $state) {
			if (isset($look['elements']['button'][$state]['color'])) {
				$styles['elements']['button'][$state]['color'] = $pressed;
			}
		}

		// A pale accent makes a good button and an unreadable link: then links
		// take the folio's text colour, or stay as the theme has them.
		$page = $background !== '' ? $background : static::find_hex($look['color']['background'] ?? '', $palette);
		$link = $page === '' || static::get_contrast($accent, $page) >= 4.5 ? $accent : $text;
		if ($link !== '') {
			$styles['elements']['link']['color']['text'] = $link;
			foreach (array(':hover', ':focus', ':active') as $state) {
				if (isset($look['elements']['link'][$state]['color']['text'])) {
					$styles['elements']['link'][$state]['color']['text'] = $link;
				}
			}
			foreach (self::TEXT_BLOCKS as $block) {
				if (isset($look['blocks'][$block]['elements']['link']['color']['text'])) {
					$styles['blocks'][$block]['elements']['link']['color']['text'] = $link;
				}
			}
		}

		return $styles;
	}

	private static function get_font_styles(int $folio_id, array $look): array
	{
		$fonts = Font_Loader::resolve($folio_id, array());
		$header = Font_Loader::sanitize_css_stack($fonts['header']['css_stack'] ?? '');
		$body = Font_Loader::sanitize_css_stack($fonts['body']['css_stack'] ?? '');

		$styles = array();
		if ($body !== '') {
			$styles['typography']['fontFamily'] = $body;
		}
		if ($header !== '') {
			$styles['elements']['heading']['typography']['fontFamily'] = $header;
		}

		foreach (array('elements' => self::HEADING_ELEMENTS, 'blocks' => self::HEADING_BLOCKS) as $group => $headings) {
			foreach ($look[$group] ?? array() as $name => $rules) {
				$stack = in_array($name, $headings, true) ? $header : $body;
				if ($stack !== '' && isset($rules['typography']['fontFamily'])) {
					$styles[$group][$name]['typography']['fontFamily'] = $stack;
				}
			}
		}

		return $styles;
	}

	/**
	 * A theme.json colour as hex, following a reference to the theme's palette.
	 *
	 * @param mixed   $value   A hex colour, `var:preset|color|base` or `var(--wp--preset--color--base)`.
	 * @param array[] $palette
	 * @return string '' when it is neither.
	 */
	private static function find_hex($value, array $palette): string
	{
		$value = is_string($value) ? $value : '';
		if (preg_match('/preset(?:--|\|)color(?:--|\|)([\w-]+)/', $value, $match)) {
			$value = '';
			// The last of a slug wins: a variation's comes after the theme's.
			foreach ($palette as $color) {
				if (($color['slug'] ?? '') === $match[1]) {
					$value = (string) ($color['color'] ?? '');
				}
			}
		}

		return (string) sanitize_hex_color($value);
	}

	/** WCAG 2 relative luminance of a hex colour. */
	private static function get_luminance(string $hex): float
	{
		$hex = ltrim($hex, '#');
		if (strlen($hex) === 3) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$luminance = 0.0;
		foreach (array(0 => 0.2126, 2 => 0.7152, 4 => 0.0722) as $offset => $weight) {
			$channel = hexdec(substr($hex, $offset, 2)) / 255;
			$luminance += $weight * ($channel <= 0.03928 ? $channel / 12.92 : pow(($channel + 0.055) / 1.055, 2.4));
		}

		return $luminance;
	}

	public static function get_contrast(string $one, string $other): float
	{
		$light = max(static::get_luminance($one), static::get_luminance($other));
		$dark = min(static::get_luminance($one), static::get_luminance($other));

		return ($light + 0.05) / ($dark + 0.05);
	}

	/** Black or white, whichever has more contrast on a colour. */
	public static function get_readable_on(string $hex): string
	{
		return static::get_contrast($hex, '#000000') >= static::get_contrast($hex, '#ffffff') ? '#000000' : '#ffffff';
	}
}
