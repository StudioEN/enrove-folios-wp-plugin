<?php
namespace Enrove\Wp_Themes;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * What the Customize tab changes on a WordPress theme, from the fields a form
 * sent to the folio's meta. Saving and the tab's preview both go through here,
 * so the preview shows what Save would store.
 *
 * @since 1.0.0
 */
class Design
{
	/** Field => the kind of style variation it names. */
	const VARIATION_FIELDS = array(
		'wp_variation' => Styles::LOOK,
		'wp_color_set' => Styles::COLORS,
		'wp_font_set' => Styles::FONTS,
	);

	const COLOR_FIELDS = array(
		'wp_background' => Styles::META_BACKGROUND,
		'wp_text' => Styles::META_TEXT,
		'wp_accent' => Styles::META_ACCENT,
	);

	const PART_FIELDS = array(
		'wp_header' => 'header',
		'wp_footer' => 'footer',
	);

	const FIELDS = array(
		'wp_variation',
		'wp_color_set',
		'wp_font_set',
		'wp_background',
		'wp_text',
		'wp_accent',
		'wp_header',
		'wp_footer',
		'wp_menu',
		'wp_titles',
	);

	/**
	 * A field that was not sent, was sent half typed, or names something the
	 * theme does not have is left out, and so keeps what it holds.
	 *
	 * @param string   $slug The theme the fields were printed for.
	 * @param string[] $sent Field => value, cleaned as text.
	 * @return array Meta key => value.
	 */
	public static function get_meta(int $folio_id, string $slug, array $sent): array
	{
		$meta = array();

		foreach (array(
			'wp_titles' => array(Identity::META_TITLES, Identity::TITLES),
			'wp_menu' => array(Identity::META_MENU, array('0', '1')),
		) as $field => $rule) {
			if (isset($sent[$field]) && in_array($sent[$field], $rule[1], true)) {
				$meta[$rule[0]] = $sent[$field];
			}
		}

		foreach (self::COLOR_FIELDS as $field => $meta_key) {
			if (isset($sent[$field]) && ($sent[$field] === '' || sanitize_hex_color($sent[$field]))) {
				$meta[$meta_key] = $sent[$field];
			}
		}

		$theme = $slug !== '' ? wp_get_theme($slug) : null;
		if (!$theme || !$theme->exists()) {
			return $meta;
		}

		foreach (self::PART_FIELDS as $field => $area) {
			// Unchanged is left alone: another theme's part may be stored behind it.
			if (!isset($sent[$field]) || $sent[$field] === Identity::get_part_choice($folio_id, $area)) {
				continue;
			}
			if (in_array($sent[$field], Identity::PARTS, true) || isset(Parts::get_choices($theme, $area)[$sent[$field]])) {
				$meta[$area === 'header' ? Identity::META_HEADER : Identity::META_FOOTER] = $sent[$field];
			}
		}

		if (array_intersect_key(self::VARIATION_FIELDS, $sent)) {
			$meta[Styles::META_VARIATION] = static::get_variation_meta($folio_id, $theme, $sent);
		}

		return $meta;
	}

	private static function get_variation_meta(int $folio_id, \WP_Theme $theme, array $sent): array
	{
		$variations = Styles::get_variations($theme);
		$keys = wp_list_pluck(Styles::get_chosen($folio_id, $theme), 'key');
		foreach (self::VARIATION_FIELDS as $field => $kind) {
			$key = $sent[$field] ?? null;
			if ($key === '') {
				unset($keys[$kind]);
			} elseif ($key !== null && ($variations[$key]['kind'] ?? '') === $kind) {
				$keys[$kind] = $key;
			}
		}

		$choices = get_post_meta($folio_id, Styles::META_VARIATION, true);
		$choices = is_array($choices) ? $choices : array();
		$choices[$theme->get_stylesheet()] = $keys;

		return array_filter($choices);
	}
}
