<?php
namespace Enrove\Wp_Themes;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * The theme picker's Preview of a WordPress theme: a starter's pages, shown as
 * a new folio on that theme would show them, with no folio made.
 *
 * The folio and its pages exist for this request only. They are put where core
 * and the plugin look posts up (the object cache, post meta and queries), under
 * IDs no site reaches, so everything from Resolver on treats them as any other
 * folio and nothing is written to the database.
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

	/** The folio's ID; its pages count up from it. */
	const FOLIO_ID = PHP_INT_MAX - 100;
	const MAX_PAGES = 20;

	private static $is_active = false;
	private static $choice = '';
	private static $starter = '';
	private static $page_ids = array();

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
		$index = isset($_GET['enrove_preview_page']) ? min(self::MAX_PAGES, absint(wp_unslash($_GET['enrove_preview_page']))) : 0;

		self::$is_active = true;
		self::$choice = Catalog::get_choice($slug);
		self::$starter = $view === Starters::MICROSITE ? Starters::MICROSITE : Starters::LANDING;
		$page_id = $index > 0 ? self::FOLIO_ID + 1 + $index : 0;

		add_filter('get_post_metadata', array(static::class, 'read_meta'), 10, 3);
		add_filter('posts_pre_query', array(static::class, 'fill_query'), 10, 2);
		add_filter('show_admin_bar', '__return_false');
		add_action('wp_enqueue_scripts', array(static::class, 'disable_links'), 20);
		add_action('shutdown', array(static::class, 'forget_posts'));

		// Named now, which is all Resolver needs to choose the theme, and written
		// on init: text cannot be translated until the theme has loaded.
		static::add_post(self::FOLIO_ID, 'enrove_folio', '', '');
		if ($page_id > 0) {
			static::add_post($page_id, 'enrove_folio_page', '', '');
		}
		add_action('init', static function () use ($page_id) {
			static::write_posts($page_id);
		});

		return array(self::FOLIO_ID, $page_id);
	}

	/** The address of a previewed page or folio, or '' for any other post. */
	public static function get_url(int $post_id): string
	{
		if (!self::$is_active || ($post_id !== self::FOLIO_ID && !in_array($post_id, self::$page_ids, true))) {
			return '';
		}

		return add_query_arg(array(
			'enrove_theme_preview' => rawurlencode(self::$choice),
			'enrove_preview_view' => self::$starter,
			'enrove_preview_page' => max(0, $post_id - self::FOLIO_ID - 1),
			'_wpnonce' => wp_create_nonce(self::NONCE_ACTION),
		), site_url('/'));
	}

	private static function write_posts(int $requested_id): void
	{
		static::add_post(self::FOLIO_ID, 'enrove_folio', Starters::get_folio_title(self::$starter), '');
		foreach (Starters::get_pages(self::$starter) as $index => $page) {
			$id = self::FOLIO_ID + 1 + $index;
			static::add_post($id, 'enrove_folio_page', $page['title'], $page['content'], $index);
			self::$page_ids[] = $id;
		}

		// A page the starter does not have.
		if ($requested_id > 0 && !in_array($requested_id, self::$page_ids, true)) {
			wp_cache_delete($requested_id, 'posts');
		}
	}

	private static function add_post(int $id, string $type, string $title, string $content, int $order = 0): void
	{
		$now = current_time('mysql');
		$now_gmt = current_time('mysql', true);
		$post = new \WP_Post((object) array(
			'ID' => $id,
			'post_author' => (string) get_current_user_id(),
			'post_date' => $now,
			'post_date_gmt' => $now_gmt,
			'post_modified' => $now,
			'post_modified_gmt' => $now_gmt,
			'post_title' => $title,
			'post_name' => sanitize_title($title),
			'post_content' => $content,
			'post_status' => 'publish',
			'comment_status' => 'closed',
			'ping_status' => 'closed',
			'post_type' => $type,
			'menu_order' => $order,
			'filter' => 'raw',
		));

		wp_cache_set($id, (object) $post->to_array(), 'posts', MINUTE_IN_SECONDS);
	}

	/** A persistent object cache would keep them. */
	public static function forget_posts(): void
	{
		foreach (array_merge(array(self::FOLIO_ID), self::$page_ids) as $id) {
			wp_cache_delete($id, 'posts');
		}
	}

	/** What Add_New::create_folio() gives a new folio, as far as showing it needs. */
	public static function read_meta($value, $post_id, $key)
	{
		if ($post_id < self::FOLIO_ID) {
			return $value;
		}

		$meta = array('folio_id' => (string) self::FOLIO_ID);
		if ($post_id === self::FOLIO_ID) {
			$meta = array(
				'theme_id' => Catalog::THEME_ID,
				Catalog::META_THEME => Catalog::read_choice(self::$choice),
				'show_logo' => '1',
			) + Starters::get_folio_meta(self::$starter);
		}
		if ($key === '') {
			return array_map(static function ($single) {
				return array($single);
			}, $meta);
		}

		return array($meta[$key] ?? '');
	}

	/**
	 * Answers the queries that look for the preview's pages: the main one, by
	 * ID, and those for a folio's pages.
	 *
	 * @param \WP_Post[]|null $posts
	 * @param \WP_Query       $query
	 */
	public static function fill_query($posts, $query)
	{
		if ($posts !== null || $query->get('post_type') !== 'enrove_folio_page') {
			return $posts;
		}

		$ids = in_array((int) $query->get('p'), self::$page_ids, true) ? array((int) $query->get('p')) : array();
		foreach ((array) $query->get('meta_query') as $clause) {
			if (is_array($clause) && ($clause['key'] ?? '') === 'folio_id' && (int) ($clause['value'] ?? 0) === self::FOLIO_ID) {
				$limit = (int) $query->get('posts_per_page');
				$ids = $limit > 0 ? array_slice(self::$page_ids, 0, $limit) : self::$page_ids;
			}
		}
		if (!$ids) {
			return $posts;
		}

		// Or core would look up, and keep, the meta and terms of posts that are not there.
		$query->set('cache_results', false);
		$query->set('update_post_meta_cache', false);
		$query->set('update_post_term_cache', false);

		return array_map('get_post', $ids);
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
