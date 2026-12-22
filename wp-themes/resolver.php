<?php
namespace Enrove\Wp_Themes;

use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Decides, before WordPress loads a theme, whether this request belongs to a
 * folio on a WordPress theme, and gives WordPress the page to show.
 *
 * A theme can only be chosen up to `setup_theme`: its functions.php is included
 * right after. Query vars do not exist yet at that point, so the address is
 * read from REQUEST_URI, as WP::parse_request() does. **A request can name a
 * folio or a page, never a theme**: the theme comes from what the folio stores,
 * and only if an administrator has allowed it. The theme picker's preview is the
 * exception, for signed-in authors and still only allowed themes (Preview). What the visitor may see is
 * decided later, in choose_page(), by the same rules as every other folio.
 *
 * A folio on one of Enrove's own themes stops in resolve() and keeps the route
 * it always had.
 *
 * @since 1.0.0
 */
class Resolver
{
	/** The editor's REST calls name their folio in this header. */
	const REST_HEADER = 'X-Enrove-Folio';

	const FRONT = 'front';
	const EDITOR = 'editor';
	const REST = 'rest';

	private static $folio_id = 0;
	private static $page_id = 0;
	private static $kind = '';
	private static $is_rendering = false;

	public static function register(): void
	{
		add_action('setup_theme', array(static::class, 'resolve'), 1);
	}

	/** The folio whose WordPress theme this request uses, or 0. */
	public static function get_folio_id(): int
	{
		return self::$folio_id;
	}

	/** The page being shown, once choose_page() has run. */
	public static function get_page_id(): int
	{
		return self::$page_id;
	}

	/** FRONT, EDITOR or REST, or '' when no folio's theme is in use. */
	public static function get_kind(): string
	{
		return self::$kind;
	}

	/**
	 * Whether WordPress is to render this request itself, through the folio's
	 * theme. The plugin's own route, and its redirect to a folio's address,
	 * stand aside when it is.
	 */
	public static function is_rendering(): bool
	{
		return self::$is_rendering;
	}

	public static function resolve(): void
	{
		if (wp_doing_cron() || wp_doing_ajax() || wp_installing() || (defined('WP_CLI') && WP_CLI) || !Catalog::is_supported()) {
			return;
		}

		$found = static::read_request();
		if (!$found) {
			return;
		}
		list($kind, $folio_id, $page_id) = $found;

		if ($page_id > 0) {
			if (get_post_type($page_id) !== 'enrove_folio_page') {
				return;
			}
			if ($folio_id <= 0) {
				$folio_id = (int) get_post_meta($page_id, 'folio_id', true);
			}
		}
		if ($folio_id <= 0 || get_post_type($folio_id) !== 'enrove_folio') {
			return;
		}

		$slug = Catalog::get_folio_theme($folio_id);
		if ($slug === '' || Catalog::get_problem($slug, Preview::is_trial()) !== '') {
			return;
		}

		self::$folio_id = $folio_id;
		self::$page_id = $page_id;
		self::$kind = $kind;

		Switcher::use_theme($slug);
		if ($kind === self::FRONT) {
			add_filter('request', array(static::class, 'choose_page'));
		}
	}

	/**
	 * The folio and page this request's address names.
	 *
	 * @return array|null Kind, folio ID and page ID, either ID possibly 0.
	 */
	private static function read_request()
	{
		// esc_url_raw(), not sanitize_text_field(): see Utils::get_current_path().
		$uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
		$vars = array();
		wp_parse_str((string) wp_parse_url($uri, PHP_URL_QUERY), $vars);
		$id = static function ($name) use ($vars) {
			return isset($vars[$name]) && is_scalar($vars[$name]) ? absint($vars[$name]) : 0;
		};

		if (is_admin()) {
			// Only a page's own editor. Never the theme screens, the Site Editor
			// or the Customizer, which work on the site's theme.
			$screen = basename((string) wp_parse_url($uri, PHP_URL_PATH));
			if ($screen === 'post.php') {
				return array(self::EDITOR, 0, $id('post'));
			}
			if ($screen === 'post-new.php' && ($vars['post_type'] ?? '') === 'enrove_folio_page') {
				return array(self::EDITOR, $id('folio_id'), 0);
			}
			return null;
		}

		$path = Utils::get_current_path();

		if (strpos($path, '/' . rest_get_url_prefix() . '/') === 0 || isset($vars['rest_route'])) {
			$folio_id = isset($_SERVER['HTTP_X_ENROVE_FOLIO']) ? absint(wp_unslash($_SERVER['HTTP_X_ENROVE_FOLIO'])) : 0;
			return $folio_id > 0 ? array(self::REST, $folio_id, 0) : null;
		}

		// The theme picker's preview. Of one of Enrove's own themes, it is Plugin's.
		if (isset($vars['enrove_theme_preview'])) {
			$found = Preview::read_request();
			return $found ? array_merge(array(self::FRONT), $found) : null;
		}

		if ($id('folio_id') > 0) {
			return array(self::FRONT, $id('folio_id'), 0);
		}
		if ($id('p') > 0) {
			return get_post_type($id('p')) === 'enrove_folio' ? array(self::FRONT, $id('p'), 0) : array(self::FRONT, 0, $id('p'));
		}

		if (!preg_match('#^/' . preg_quote(Utils::get_folio_base_slug(), '#') . '/([^/]+)(?:/page/([^/]+))?/?$#', $path, $match)) {
			return null;
		}
		$folio_id = static::find_by_slug('enrove_folio', $match[1]);
		if ($folio_id <= 0 || !Catalog::is_wp_theme_folio($folio_id)) {
			return null;
		}
		if (empty($match[2])) {
			return array(self::FRONT, $folio_id, 0);
		}

		$page_id = static::find_by_slug('enrove_folio_page', $match[2], $folio_id);

		return $page_id > 0 ? array(self::FRONT, $folio_id, $page_id) : null;
	}

	/**
	 * A folio or page by its slug, whatever its status: choose_page() decides
	 * who may see it. Drafts can share a slug with a published post, which wins.
	 */
	private static function find_by_slug(string $post_type, string $slug, int $folio_id = 0): int
	{
		$query = array(
			'post_type' => $post_type,
			'name' => $slug,
			'post_status' => array('publish', 'private', 'pending', 'draft', 'future'),
			'posts_per_page' => 10,
			'no_found_rows' => true,
			'orderby' => 'ID',
			'order' => 'DESC',
		);
		if ($folio_id > 0) {
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- folio_id meta is the page-to-folio link; the query names one page slug.
				array(
					'key' => 'folio_id',
					'value' => $folio_id,
					'type' => 'NUMERIC',
				),
			);
		}

		$posts = get_posts($query);
		foreach ($posts as $post) {
			if ($post->post_status === 'publish') {
				return (int) $post->ID;
			}
		}

		return $posts ? (int) $posts[0]->ID : 0;
	}

	/**
	 * Names the page to WordPress's main query, in place of rewrite rules. A
	 * folio's own address shows its first page.
	 *
	 * When the visitor may not see it the request is left as it was, and the
	 * plugin's route answers with the password gate or the notice, as for any folio.
	 *
	 * @param array $query_vars
	 * @return array
	 */
	public static function choose_page($query_vars)
	{
		// The rules below read the route from the main query, which has not run yet.
		foreach (array('folio_id', 'p') as $name) {
			if (isset($query_vars[$name])) {
				set_query_var($name, $query_vars[$name]);
			}
		}

		$is_folio_address = self::$page_id <= 0;
		if ($is_folio_address) {
			self::$page_id = Utils::get_first_folio_page_id(self::$folio_id);
		}

		$page = self::$page_id > 0 ? get_post(self::$page_id) : null;
		if (
			!$page instanceof \WP_Post
			|| !Utils::can_current_request_view_post(get_post(self::$folio_id))
			|| !Utils::can_current_request_view_post($page)
		) {
			return $query_vars;
		}

		self::$is_rendering = true;
		add_filter('the_posts', array(static::class, 'keep_page'), 10, 2);
		add_filter('redirect_canonical', '__return_false');
		if (!$is_folio_address) {
			add_action('template_redirect', array(static::class, 'send_home_page_to_folio'), 4);
		}
		Identity::register();

		$vars = array('post_type' => 'enrove_folio_page', 'p' => self::$page_id);
		// The block editor's Preview, which core checks with a nonce of its own.
		if (!empty($query_vars['preview'])) {
			$vars['preview'] = $query_vars['preview'];
		}

		return $vars;
	}

	/**
	 * Core empties the query for a draft or private page unless the user may
	 * read it, but the reader of a password-protected folio may, once unlocked.
	 * choose_page() has already decided.
	 *
	 * @param \WP_Post[] $posts
	 * @param \WP_Query  $query
	 */
	public static function keep_page($posts, $query)
	{
		if (!$posts && $query->is_main_query() && (int) $query->get('p') === self::$page_id) {
			return array(get_post(self::$page_id));
		}

		return $posts;
	}

	/**
	 * The first page has one address, the folio's. A 302: another page can
	 * become the first.
	 */
	public static function send_home_page_to_folio(): void
	{
		if (is_preview() || get_post_status(self::$folio_id) !== 'publish' || !get_option('permalink_structure')) {
			return;
		}
		$method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'get';
		if (!in_array($method, array('get', 'head'), true) || !Catalog::is_folio_home(self::$page_id)) {
			return;
		}

		if (wp_safe_redirect(Utils::get_folio_permalink_by_id(self::$folio_id))) {
			exit;
		}
	}
}
