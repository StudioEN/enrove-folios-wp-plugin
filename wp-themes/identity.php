<?php
namespace Enrove\Wp_Themes;

use Enrove\Themes\Placeholders;
use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Makes a WordPress theme's template read as the folio and not as the site:
 * its name, logo, menu and links are the folio's, and what lists or searches
 * the site is left out.
 *
 * Registered by Resolver::choose_page(), so only on a request that shows a
 * folio page. The swaps apply to the theme's template and never to the page's
 * own content, where a Search or a Page List is there because someone put it
 * there.
 *
 * @since 1.0.0
 */
class Identity
{
	/**
	 * 'enrove', a simple header or footer of the folio's own; 'none'; one of the
	 * theme's, as core names a part (`theme//slug`); or 'theme', whichever the
	 * theme's page template has.
	 */
	const META_HEADER = '_enrove_wp_header';
	const META_FOOTER = '_enrove_wp_footer';

	/** Where the page's title shows: 'inner' (not on the first page), 'all' or 'none'. */
	const META_TITLES = '_enrove_wp_titles';

	/** '0' leaves the menu out. */
	const META_MENU = '_enrove_wp_menu';

	const PARTS = array('enrove', 'none', 'theme');
	const TITLES = array('inner', 'all', 'none');

	/** Blocks that list, search or link into the rest of the site. */
	const SITE_BLOCKS = array(
		'core/search',
		'core/archives',
		'core/calendar',
		'core/categories',
		'core/comments',
		'core/latest-comments',
		'core/latest-posts',
		'core/loginout',
		'core/post-comments',
		'core/post-comments-form',
		// Previous and next are by date across the post type: other folios' pages.
		'core/post-navigation-link',
		'core/tag-cloud',
		'woocommerce/customer-account',
		'woocommerce/mini-cart',
	);

	private static $folio;
	private static $links;
	private static $content_depth = 0;
	private static $in_navigation = false;
	private static $has_heading = false;
	private static $printed_areas = array();
	private static $in_chosen_part = false;

	public static function register(): void
	{
		self::$folio = get_post(Resolver::get_folio_id());

		// Stored site names are escaped, so these are too.
		add_filter('pre_option_blogname', static function () {
			return esc_html(static::get_name());
		});
		add_filter('pre_option_blogdescription', static function () {
			return esc_html(static::get_subtitle());
		});
		add_filter('pre_option_site_logo', array(static::class, 'get_logo_id'));
		add_filter('theme_mod_custom_logo', array(static::class, 'get_logo_id'));

		add_filter('document_title_parts', array(static::class, 'title_document'));
		add_filter('body_class', array(static::class, 'add_page_class'));
		add_filter('comments_open', '__return_false');
		remove_action('wp_head', 'feed_links', 2);
		remove_action('wp_head', 'feed_links_extra', 3);

		add_filter('pre_render_block', array(static::class, 'swap_block'), 10, 2);
		add_filter('render_block_core/post-content', array(static::class, 'leave_content'));
		add_filter('render_block_data', array(static::class, 'lower_name'));
		// Before the links are changed, as it prints one.
		add_filter('render_block_core/site-logo', array(static::class, 'show_logo_placeholder'), 10, 2);
		foreach (array('site-title', 'site-logo', 'home-link') as $block) {
			add_filter('render_block_core/' . $block, array(static::class, 'link_home_to_folio'));
		}

		// Two ways a menu is built past pre_render_block: the overlay of a
		// Navigation block, and a Page List inside one.
		add_filter('block_core_navigation_render_fallback', array(static::class, 'get_links'));
		add_filter('get_pages', array(static::class, 'hide_site_pages'), 10, 2);
	}

	public static function get_part_choice(int $folio_id, string $area): string
	{
		$choice = (string) get_post_meta($folio_id, $area === 'header' ? self::META_HEADER : self::META_FOOTER, true);
		// Another theme's part stays stored, for a folio that goes back to it.
		$is_own = strpos($choice, Catalog::get_folio_theme($folio_id) . '//') === 0;

		return $is_own || in_array($choice, self::PARTS, true) ? $choice : self::PARTS[0];
	}

	public static function sanitize_part_choice(string $choice): string
	{
		$parts = explode('//', $choice);

		return count($parts) === 2 ? Catalog::sanitize_slug($parts[0]) . '//' . sanitize_title($parts[1]) : sanitize_key($choice);
	}

	public static function get_titles_choice(int $folio_id): string
	{
		$choice = (string) get_post_meta($folio_id, self::META_TITLES, true);

		return in_array($choice, self::TITLES, true) ? $choice : self::TITLES[0];
	}

	/** As written: get_the_title() would put "Protected:" before a locked folio's name. */
	private static function get_name(): string
	{
		return wp_strip_all_tags(self::$folio->post_title);
	}

	private static function get_subtitle(): string
	{
		return wp_strip_all_tags((string) get_post_meta(self::$folio->ID, 'subtitle', true));
	}

	private static function hides_logo(): bool
	{
		return in_array((string) get_post_meta(self::$folio->ID, 'show_logo', true), array('0', 'false', 'off', 'no'), true);
	}

	/** 0 when the folio has none, so the site's own logo never shows. */
	public static function get_logo_id(): int
	{
		return static::hides_logo() ? 0 : (int) get_post_meta(self::$folio->ID, 'logo_id', true);
	}

	/**
	 * Core prints nothing for a logo that is not chosen. While the folio is being
	 * put together, a placeholder shows where it would go.
	 */
	public static function show_logo_placeholder($html, $block)
	{
		if (trim((string) $html) !== '' || static::hides_logo() || !Placeholders::is_for_editing(self::$folio->ID)) {
			return $html;
		}

		// The width is for a logo that may be square, and this one is wide.
		$width = max(96, (int) ($block['attrs']['width'] ?? 120));

		return sprintf(
			'<div class="wp-block-site-logo"><a href="%1$s" class="custom-logo-link" rel="home"><img src="%2$s" class="custom-logo" alt="" width="%3$d" height="%4$d" /></a></div>',
			esc_url(home_url('/')),
			esc_url(Placeholders::get_logo_url()),
			$width,
			(int) round($width * Placeholders::LOGO_HEIGHT / Placeholders::LOGO_WIDTH)
		);
	}

	public static function title_document($parts): array
	{
		$page = get_post(Resolver::get_page_id());
		if (Catalog::is_folio_home($page->ID)) {
			return array_filter(array('title' => static::get_name(), 'tagline' => static::get_subtitle()));
		}

		return array_filter(array('title' => wp_strip_all_tags($page->post_title), 'site' => static::get_name()));
	}

	/** The page template is in use, and themes style it by this class. */
	public static function add_page_class($classes): array
	{
		$classes[] = 'page';

		return $classes;
	}

	public static function hide_site_pages($pages, $args)
	{
		return self::$content_depth === 0 && ($args['post_type'] ?? 'page') === 'page' ? array() : $pages;
	}

	public static function link_home_to_folio($html)
	{
		$home = untrailingslashit(home_url());
		$folio = 'href="' . esc_url(Utils::get_folio_permalink_by_id(self::$folio->ID)) . '"';

		return str_replace(array('href="' . esc_url($home . '/') . '"', 'href="' . esc_url($home) . '"'), $folio, $html);
	}

	/**
	 * @param string|null $html  Set to something to use it in place of the block.
	 * @param array       $block Parsed block.
	 */
	public static function swap_block($html, $block)
	{
		if ($html !== null) {
			return $html;
		}

		$name = (string) $block['blockName'];
		if ($name === 'core/post-content') {
			++self::$content_depth;
			return null;
		}
		if (self::$content_depth > 0) {
			return null;
		}
		if (in_array($name, self::SITE_BLOCKS, true)) {
			return '';
		}

		switch ($name) {
			case 'core/post-title':
				if (!static::shows_title()) {
					return '';
				}
				self::$has_heading = true;
				return null;

			case 'core/navigation':
				return self::$in_navigation ? null : static::render_navigation($block['attrs']);

			case 'core/page-list':
				return '';

			case 'core/query':
				// Only the page itself. Any other query lists the site's posts.
				return empty($block['attrs']['query']['inherit']) ? '' : null;

			case 'core/template-part':
				return static::swap_template_part($block['attrs']);
		}

		return null;
	}

	private static function swap_template_part(array $attrs)
	{
		if (self::$in_chosen_part) {
			return null;
		}

		$slug = (string) ($attrs['slug'] ?? '');
		$part = get_block_template(($attrs['theme'] ?? get_stylesheet()) . '//' . $slug, 'wp_template_part');
		$area = $part ? $part->area : '';
		if (!in_array($area, array('header', 'footer'), true)) {
			return null;
		}
		$choice = static::get_part_choice(self::$folio->ID, $area);
		if ($choice === 'theme') {
			return null;
		}

		// A template can hold two parts of one area, such as a top bar over a header.
		if ($choice === 'none' || isset(self::$printed_areas[$area])) {
			return '';
		}
		self::$printed_areas[$area] = true;

		if (strpos($choice, '//') !== false && get_block_template($choice, 'wp_template_part')) {
			return static::render_chosen_part($choice, $attrs);
		}

		return do_blocks($area === 'header' ? static::get_header() : static::get_footer());
	}

	private static function render_chosen_part(string $id, array $attrs): string
	{
		list($attrs['theme'], $attrs['slug']) = explode('//', $id);

		self::$in_chosen_part = true;
		$html = render_block(array(
			'blockName' => 'core/template-part',
			'attrs' => $attrs,
			'innerBlocks' => array(),
			'innerHTML' => '',
			'innerContent' => array(),
		));
		self::$in_chosen_part = false;

		return $html;
	}

	private static function get_header(): string
	{
		return static::wrap_part('header', '1.5rem',
			'<!-- wp:group {"align":"wide","layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} --><div class="wp-block-group alignwide">'
			. '<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} --><div class="wp-block-group">'
			. '<!-- wp:site-logo {"width":48} /--><!-- wp:site-title {"level":0} /-->'
			. '</div><!-- /wp:group -->'
			. '<!-- wp:navigation {"layout":{"type":"flex","justifyContent":"right"}} /-->'
			. '</div><!-- /wp:group -->'
		);
	}

	private static function get_footer(): string
	{
		return static::wrap_part('footer', '2rem',
			'<!-- wp:paragraph {"align":"wide","fontSize":"small"} --><p class="alignwide has-small-font-size">'
			. esc_html('© ' . wp_date('Y') . ' ' . static::get_name())
			. '</p><!-- /wp:paragraph -->'
		);
	}

	private static function wrap_part(string $tag, string $space, string $blocks): string
	{
		$padding = array('top' => $space, 'bottom' => $space);
		// Some themes set no margin at the sides of the page, and leave it to
		// their own header, which this one replaces.
		$side = wp_get_global_styles(array('spacing', 'padding', 'left'));
		if (!is_string($side) || $side === '' || preg_match('/^0(\.0*)?[a-z%]*$/', $side)) {
			$padding += array('left' => '1.5rem', 'right' => '1.5rem');
		}

		$style = '';
		foreach ($padding as $edge => $size) {
			$style .= 'padding-' . $edge . ':' . $size . ';';
		}
		$attrs = array(
			'tagName' => $tag,
			'align' => 'full',
			'style' => array('spacing' => array('padding' => $padding)),
			'layout' => array('type' => 'constrained'),
		);

		return '<!-- wp:group ' . wp_json_encode($attrs) . ' --><' . $tag . ' class="wp-block-group alignfull" style="' . esc_attr(rtrim($style, ';')) . '">'
			. $blocks . '</' . $tag . '><!-- /wp:group -->';
	}

	/** The theme's own Navigation block, styles and all, holding the folio's pages. */
	private static function render_navigation(array $attrs): string
	{
		$links = static::get_links();
		// A menu of one page goes nowhere.
		if (count($links) < 2) {
			return '';
		}

		unset($attrs['ref']);
		self::$in_navigation = true;
		$html = render_block(array(
			'blockName' => 'core/navigation',
			'attrs' => $attrs,
			'innerBlocks' => $links,
			'innerHTML' => '',
			'innerContent' => array_fill(0, count($links), null),
		));
		self::$in_navigation = false;

		return $html;
	}

	/**
	 * A theme's Site Title is a first-level heading unless it says otherwise. In a
	 * folio that heading is the page's, so the name is none.
	 */
	public static function lower_name($block)
	{
		if ($block['blockName'] === 'core/site-title' && self::$content_depth === 0 && (int) ($block['attrs']['level'] ?? 1) === 1) {
			$block['attrs']['level'] = 0;
		}

		return $block;
	}

	/** @return array[] The folio's pages as parsed Navigation Link blocks. */
	public static function get_links(): array
	{
		if (self::$links !== null) {
			return self::$links;
		}

		self::$links = array();
		if ((string) get_post_meta(self::$folio->ID, self::META_MENU, true) === '0') {
			return self::$links;
		}

		$pages = get_posts(array(
			'post_type' => 'enrove_folio_page',
			'post_status' => Utils::get_listed_page_statuses(self::$folio->ID),
			'posts_per_page' => -1,
			'orderby' => array('menu_order' => 'ASC', 'ID' => 'ASC'),
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- folio_id meta is the page-to-folio link; the query is limited to one folio's pages.
				array(
					'key' => 'folio_id',
					'value' => self::$folio->ID,
					'type' => 'NUMERIC',
				),
			),
		));

		foreach ($pages as $page) {
			self::$links[] = array(
				'blockName' => 'core/navigation-link',
				'attrs' => array(
					'label' => esc_html(wp_strip_all_tags($page->post_title)),
					'url' => Utils::get_folio_permalink_by_id($page->ID),
					'kind' => 'custom',
					'id' => $page->ID,
				),
				'innerBlocks' => array(),
				'innerHTML' => '',
				'innerContent' => array(),
			);
		}

		return self::$links;
	}

	private static function shows_title(): bool
	{
		$choice = static::get_titles_choice(self::$folio->ID);

		return $choice === 'all' || ($choice === 'inner' && !Catalog::is_folio_home(Resolver::get_page_id()));
	}

	/**
	 * Every page keeps an h1. A theme's page template may print no title, and the
	 * folio may hide it: the first is given one to show, the second one that only
	 * screen readers and search engines meet.
	 */
	public static function leave_content($html)
	{
		self::$content_depth = max(0, self::$content_depth - 1);
		if (self::$content_depth > 0 || self::$has_heading || stripos($html, '<h1') !== false) {
			return $html;
		}
		self::$has_heading = true;

		$title = wp_strip_all_tags(get_post(Resolver::get_page_id())->post_title);
		if ($title === '') {
			return $html;
		}

		if (!static::shows_title()) {
			// Outside the template, where it takes no part in the layout: inside,
			// it would push the block after it down by the theme's gap. Core renders
			// a block template before it prints the body.
			add_action('wp_body_open', static function () use ($title) {
				echo '<h1 class="screen-reader-text">' . esc_html($title) . '</h1>';
			}, 1);
			return $html;
		}

		// Inside the content's own wrapper, where the theme's column width applies.
		// A page with no content yet has no wrapper.
		$heading = '<h1 class="wp-block-post-title">' . esc_html($title) . '</h1>';
		$with_heading = preg_replace_callback('/^\s*<[a-z]+\b[^>]*>/i', static function ($match) use ($heading) {
			return $match[0] . $heading;
		}, $html, 1, $count);

		return $count ? $with_heading : $heading . $html;
	}
}
