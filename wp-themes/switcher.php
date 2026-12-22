<?php
namespace Enrove\Wp_Themes;

use Enrove\Themes\Customize_Preview;
use Enrove\Themes\Font_Loader;
use Enrove\Themes\Site_Theme_Isolation;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Uses a WordPress theme for the length of one request, and leaves no trace of
 * it: the site's theme, its options and its saved styles are never written.
 *
 * Core writes on its own account when it shows a theme, so not calling
 * update_option() is not enough. Three writes are stopped here: the theme mod
 * that records "no Additional CSS", the empty "Custom Styles" post the block
 * editor makes, and the site-wide copy of the block styles, which would
 * otherwise be rewritten each time a visitor moved between folio and site.
 *
 * @since 1.0.0
 */
class Switcher
{
	/** Transient prefix for each folio's copy of core's `wp_styles_for_blocks`. */
	const BLOCK_STYLES = 'enrove_wp_block_styles_';

	private static $slug = '';

	public static function is_active(): bool
	{
		return self::$slug !== '';
	}

	public static function use_theme(string $slug): void
	{
		self::$slug = $slug;
		$template = wp_get_theme($slug)->get_template();

		// The options and not the `stylesheet` and `template` filters: theme mods
		// and a good deal of core read the options.
		add_filter('pre_option_stylesheet', static function () use ($slug) {
			return $slug;
		});
		add_filter('pre_option_template', static function () use ($template) {
			return $template;
		});

		add_filter('pre_update_option_theme_mods_' . $slug, static function ($value, $old_value) {
			return $old_value;
		}, PHP_INT_MAX, 2);
		add_filter('wp_insert_post_empty_content', array(static::class, 'refuse_saved_styles_post'), PHP_INT_MAX, 2);
		add_filter('wp_navigation_should_create_fallback', '__return_false');

		add_filter('pre_transient_wp_styles_for_blocks', array(static::class, 'read_block_styles'));
		add_filter('pre_set_transient_wp_styles_for_blocks', array(static::class, 'store_block_styles'), PHP_INT_MAX);

		// A folio page is a page, not a blog post, which is what core would
		// lay a custom post type out as.
		add_filter('single_template_hierarchy', array(static::class, 'use_page_template'));

		Styles::register(Resolver::get_kind() !== Resolver::FRONT);
		add_action('enqueue_block_assets', array(static::class, 'enqueue_fonts'));

		if (Resolver::get_kind() !== Resolver::FRONT) {
			// The saved styles belong to the site's use of the theme, not the folio's.
			add_filter('rest_prepare_theme', array(Site_Theme_Isolation::class, 'unlink_user_global_styles'));
		}
		if (Resolver::get_kind() === Resolver::EDITOR) {
			add_action('enqueue_block_editor_assets', array(static::class, 'name_folio_to_rest'));
			add_filter('block_editor_settings_all', array(static::class, 'filter_editor_settings'));
		}
	}

	public static function refuse_saved_styles_post($is_empty, $postarr)
	{
		return ($postarr['post_type'] ?? '') === 'wp_global_styles' ? true : $is_empty;
	}

	public static function use_page_template(): array
	{
		return array('page.php', 'singular.php', 'index.php');
	}

	private static function get_block_styles_key(): string
	{
		return self::BLOCK_STYLES . Resolver::get_folio_id();
	}

	public static function read_block_styles()
	{
		return get_transient(static::get_block_styles_key());
	}

	/** Keeps the folio's copy, and has core store the site's again over itself. */
	public static function store_block_styles($value)
	{
		if (!Preview::is_active() && !Customize_Preview::is_active()) {
			set_transient(static::get_block_styles_key(), $value, WEEK_IN_SECONDS);
		}

		$read_folio_copy = array(static::class, 'read_block_styles');
		remove_filter('pre_transient_wp_styles_for_blocks', $read_folio_copy);
		$site_copy = get_transient('wp_styles_for_blocks');
		add_filter('pre_transient_wp_styles_for_blocks', $read_folio_copy);

		return $site_copy;
	}

	/** The files of the folio's chosen fonts, on the page and in the editor's canvas. */
	public static function enqueue_fonts(): void
	{
		Font_Loader::enqueue_files(Font_Loader::resolve(Resolver::get_folio_id(), array()));
	}

	/**
	 * The editor asks REST for the theme, its styles and rendered blocks. Those
	 * requests name this folio, so they are answered for the same theme.
	 */
	public static function name_folio_to_rest(): void
	{
		wp_add_inline_script('wp-api-fetch', sprintf(
			'wp.apiFetch.use( function ( options, next ) { return next( Object.assign( {}, options, { headers: Object.assign( {}, options.headers, { %s: %s } ) } ) ); } );',
			wp_json_encode(Resolver::REST_HEADER),
			wp_json_encode((string) Resolver::get_folio_id())
		));
	}

	/** A theme's templates are edited in the Site Editor, which works on the site's theme. */
	public static function filter_editor_settings($settings)
	{
		$settings['supportsTemplateMode'] = false;

		return $settings;
	}
}
