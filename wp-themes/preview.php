<?php
namespace Enrove\Wp_Themes;

use Enrove\Themes\Unsaved_Folio;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * The theme picker's Preview of a WordPress theme: a starter's pages, shown as
 * a new folio on that theme would show them, with no folio made.
 *
 * The folio and its pages exist for this request only (Themes\Unsaved_Folio),
 * so everything from Resolver on treats them as any other folio and nothing is
 * written to the database.
 *
 * This is the one place where a request names a theme and not a folio, so it is
 * for signed-in authors with the picker's nonce, and Resolver still refuses a
 * theme that is not allowed. Only someone who may allow it can see it first
 * (is_trial()), as showing a theme runs its code.
 *
 * @since 1.0.0
 */
class Preview
{
	const NONCE_ACTION = 'enrove_theme_preview';

	private static $is_active = false;
	private static $choice = '';
	private static $starter = '';

	public static function is_active(): bool
	{
		return self::$is_active;
	}

	/** Whether this is a preview for someone who may allow the theme, allowed yet or not. */
	public static function is_trial(): bool
	{
		return self::$is_active && current_user_can(Catalog::CAPABILITY);
	}

	/**
	 * For Resolver, on an address with `enrove_theme_preview`. Null leaves the
	 * request to Plugin's own preview route, which shows a folio theme or
	 * answers with the error.
	 *
	 * @return array|null Folio ID and page ID; 0 for the folio's first page.
	 */
	public static function read_request()
	{
		if (!current_user_can('edit_posts')) {
			return null;
		}
		$nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
		if (!wp_verify_nonce($nonce, self::NONCE_ACTION)) {
			return null;
		}

		$choice = isset($_GET['enrove_theme_preview']) ? sanitize_text_field(wp_unslash($_GET['enrove_theme_preview'])) : '';
		$slug = Catalog::read_choice($choice);
		if ($slug === '') {
			return null;
		}
		$view = isset($_GET['enrove_preview_view']) ? sanitize_key(wp_unslash($_GET['enrove_preview_view'])) : '';
		$index = isset($_GET['enrove_preview_page']) ? min(Unsaved_Folio::MAX_PAGES - 1, absint(wp_unslash($_GET['enrove_preview_page']))) : 0;

		self::$is_active = true;
		self::$choice = Catalog::get_choice($slug);
		self::$starter = $view === Starters::MICROSITE ? Starters::MICROSITE : Starters::LANDING;
		$page_id = $index > 0 ? Unsaved_Folio::get_page_id($index) : 0;

		Unsaved_Folio::start();
		add_action('wp_enqueue_scripts', array(static::class, 'disable_links'), 20);

		// Named now, which is all Resolver needs to choose the theme, and written
		// on init: text cannot be translated until the theme has loaded.
		Unsaved_Folio::set_folio('', static::get_meta());
		if ($page_id > 0) {
			Unsaved_Folio::add_post($page_id, 'enrove_folio_page', '', '');
		}
		add_action('init', static function () use ($page_id) {
			static::write_posts($page_id);
		});

		return array(Unsaved_Folio::ID, $page_id);
	}

	/** The address of a previewed page or folio, or '' for any other post. */
	public static function get_url(int $post_id): string
	{
		if (!self::$is_active || !Unsaved_Folio::has($post_id)) {
			return '';
		}

		return add_query_arg(array(
			'enrove_theme_preview' => rawurlencode(self::$choice),
			'enrove_preview_view' => self::$starter,
			'enrove_preview_page' => max(0, $post_id - Unsaved_Folio::get_page_id(0)),
			'_wpnonce' => wp_create_nonce(self::NONCE_ACTION),
		), site_url('/'));
	}

	private static function write_posts(int $requested_id): void
	{
		Unsaved_Folio::set_folio(Starters::get_folio_title(self::$starter), static::get_meta());
		Unsaved_Folio::set_pages(Starters::get_pages(self::$starter));

		// A page the starter does not have.
		if ($requested_id > 0 && !Unsaved_Folio::has($requested_id)) {
			wp_cache_delete($requested_id, 'posts');
		}
	}

	/** What Add_New::create_folio() gives a new folio, as far as showing it needs. */
	private static function get_meta(): array
	{
		return array(
			'theme_id' => Catalog::THEME_ID,
			Catalog::META_THEME => Catalog::read_choice(self::$choice),
			'show_logo' => '1',
		) + Starters::get_folio_meta(self::$starter);
	}

	/** The folio's menu works, and links within the page. Nothing leads out of the preview. */
	public static function disable_links(): void
	{
		wp_register_style('enrove-theme-picker-preview', false, array(), ENROVE_VERSION);
		wp_enqueue_style('enrove-theme-picker-preview');
		wp_add_inline_style(
			'enrove-theme-picker-preview',
			'a[href]:not([href^="#"]):not([href*="enrove_theme_preview="]) { pointer-events: none; cursor: default; }'
		);
	}
}
