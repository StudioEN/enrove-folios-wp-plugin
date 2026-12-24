<?php
namespace Enrove\Wp_Themes;

use Enrove\Contents\FolioPage\Publishing;
use Enrove\Themes\Themes_Manager;
use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Which WordPress themes a folio may use, and which one it does.
 *
 * A folio on a WordPress theme holds the reserved THEME_ID in `theme_id`, where
 * a folio on one of Enrove's own themes holds that theme's ID, and the theme's
 * exact folder name in META_THEME. Folder names are kept apart from `theme_id`
 * because that is cleaned with sanitize_key(), which changes some of them.
 *
 * Using a theme runs its code, so only an administrator can allow one, and the
 * list is checked whenever a theme is used, not only when a folio is saved.
 *
 * @since 1.0.0
 */
class Catalog
{
	/** The `theme_id` of every folio on a WordPress theme. */
	const THEME_ID = 'wordpress-theme';

	/** Folio meta: the theme's folder name. */
	const META_THEME = '_enrove_wp_theme';

	/** Option: the folder names an administrator has allowed. */
	const OPTION = 'enrove_allowed_wp_themes';

	/** Block themes need the global styles of WordPress 6.6; below it this is not offered. */
	const MIN_WP = '6.6';

	/** Who may allow a theme: whoever could activate it, which runs the same code. */
	const CAPABILITY = 'switch_themes';

	/** Folios that readers can open, or will on their date. */
	const STATUSES_TO_UNPUBLISH = array('publish', 'future');

	/** What forms send for a WordPress theme: this, then its folder name. */
	const CHOICE_PREFIX = self::THEME_ID . ':';

	/** First listed page of each folio, for this request. */
	private static $first_pages = array();

	public static function is_supported(): bool
	{
		return version_compare(get_bloginfo('version'), self::MIN_WP, '>=');
	}

	/**
	 * A theme's folder name, or '' for anything that cannot be one. Not
	 * sanitize_key(): folder names may hold capitals, dots and spaces.
	 *
	 * @param mixed $slug
	 */
	public static function sanitize_slug($slug): string
	{
		if (!is_scalar($slug)) {
			return '';
		}

		$slug = trim((string) $slug);

		// validate_file() refuses "..", so no name can leave the themes folder.
		return validate_file($slug) === 0 && strpos($slug, '\\') === false ? sanitize_text_field($slug) : '';
	}

	/** @return string[] */
	public static function get_allowed(): array
	{
		$allowed = get_option(self::OPTION, array());

		return is_array($allowed) ? array_values(array_filter(array_map(array(static::class, 'sanitize_slug'), $allowed))) : array();
	}

	/**
	 * Allow exactly these themes. The caller checks the capability.
	 *
	 * @param string[] $slugs
	 */
	public static function set_allowed(array $slugs): void
	{
		$slugs = array_intersect(array_map(array(static::class, 'sanitize_slug'), $slugs), array_keys(static::get_installed()));

		update_option(self::OPTION, array_values(array_unique($slugs)));
	}

	public static function set_is_allowed(string $slug, bool $is_allowed): void
	{
		$others = array_diff(static::get_allowed(), array($slug));
		static::set_allowed($is_allowed ? array_merge($others, array($slug)) : $others);
	}

	/**
	 * Installed block themes, by folder name. On multisite, only those the
	 * network lets this site use.
	 *
	 * @return \WP_Theme[]
	 */
	public static function get_installed(): array
	{
		return array_filter(wp_get_themes(array('errors' => false, 'allowed' => true)), static function ($theme) {
			return $theme->is_block_theme();
		});
	}

	/**
	 * The themes a folio can be given now, by folder name.
	 *
	 * @return \WP_Theme[]
	 */
	public static function get_usable(): array
	{
		return array_filter(static::get_installed(), static function ($theme) {
			return static::get_problem($theme->get_stylesheet()) === '';
		});
	}

	/**
	 * The themes the current user can choose for a folio: the usable ones and,
	 * for someone who may allow a theme, those that only want allowing, which
	 * choosing one does (allow_chosen()). The site's own theme comes last, as
	 * a folio on it looks like the site.
	 *
	 * @return \WP_Theme[] By folder name.
	 */
	public static function get_choosable(): array
	{
		$can_allow = current_user_can(self::CAPABILITY);
		$themes = array_filter(static::get_installed(), static function ($theme) use ($can_allow) {
			return static::get_problem($theme->get_stylesheet(), $can_allow) === '';
		});

		$active = get_stylesheet();
		if (isset($themes[$active])) {
			$own = $themes[$active];
			unset($themes[$active]);
			$themes[$active] = $own;
		}

		return $themes;
	}

	/**
	 * Allow a theme someone has just chosen for a folio, if they may and it
	 * needs nothing else. The caller has verified the form's nonce, and checks
	 * get_problem() afterwards as for any theme.
	 */
	public static function allow_chosen(string $slug): void
	{
		if (current_user_can(self::CAPABILITY) && static::get_problem($slug) === 'not_allowed' && static::get_problem($slug, true) === '') {
			static::set_is_allowed($slug, true);
		}
	}

	/** What choosing a theme does, for whoever may allow one. */
	public static function get_allow_note(): string
	{
		return __('Choosing a theme allows it for folios, and its own code runs there.', 'enrove-folios');
	}

	/** A theme as Themes_Manager describes its own, for a card in a dialog. */
	public static function describe(\WP_Theme $theme): array
	{
		return array(
			'name' => (string) $theme->get('Name'),
			'description' => __('WordPress theme. The site itself keeps its own theme.', 'enrove-folios'),
			'thumbnail_url' => (string) $theme->get_screenshot(),
		);
	}

	/** The value a form sends for a WordPress theme. */
	public static function get_choice(string $slug): string
	{
		return self::CHOICE_PREFIX . $slug;
	}

	/** The folder name in a value a form sent, or '' when it names no WordPress theme. */
	public static function read_choice(string $choice): string
	{
		return strpos($choice, self::CHOICE_PREFIX) === 0 ? static::sanitize_slug(substr($choice, strlen(self::CHOICE_PREFIX))) : '';
	}

	/**
	 * How many folios use each WordPress theme, trashed ones left out.
	 *
	 * @return int[] By folder name.
	 */
	public static function count_folios(): array
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A GROUP BY count no WP API provides, run once per Themes screen view.
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT wp_theme.meta_value AS slug, COUNT(*) AS total
			   FROM {$wpdb->posts} p
			   INNER JOIN {$wpdb->postmeta} kind ON kind.post_id = p.ID AND kind.meta_key = 'theme_id' AND kind.meta_value = %s
			   INNER JOIN {$wpdb->postmeta} wp_theme ON wp_theme.post_id = p.ID AND wp_theme.meta_key = %s
			  WHERE p.post_type = 'enrove_folio'
			    AND p.post_status NOT IN ('auto-draft', 'trash', 'inherit')
			  GROUP BY wp_theme.meta_value",
			self::THEME_ID,
			self::META_THEME
		), ARRAY_A);

		return array_map('intval', array_column((array) $rows, 'total', 'slug'));
	}

	/**
	 * The folios on a theme, by title, trashed ones left out.
	 *
	 * @return \WP_Post[]
	 */
	public static function get_folios(string $slug): array
	{
		return get_posts(array(
			'post_type' => 'enrove_folio',
			'post_status' => array_values(array_diff(array_keys(get_post_stati()), array('auto-draft', 'trash', 'inherit'))),
			'posts_per_page' => -1,
			'no_found_rows' => true,
			'orderby' => 'title',
			'order' => 'ASC',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A folio's theme is only in its meta; run on Enrove → Themes, once for each WordPress theme in use.
				array('key' => 'theme_id', 'value' => self::THEME_ID),
				array('key' => self::META_THEME, 'value' => $slug),
			),
		));
	}

	/**
	 * Stop allowing a theme, and see to the folios on it: published and
	 * scheduled ones go back to draft, so no reader meets a folio without its
	 * theme or in one nobody has checked, and all are given the new theme, if one
	 * is named. Folios this user may not edit are left as they are.
	 *
	 * @param string $choice The new theme as a form sends it, or '' for none.
	 * @return string '' when done, 'theme' when the new one cannot be used, or
	 *                'save' when a folio could not be saved. The theme is then
	 *                still allowed.
	 */
	public static function stop_allowing(string $slug, string $choice): string
	{
		$meta = array();
		if ($choice !== '') {
			$new_slug = static::read_choice($choice);
			if ($new_slug !== '' ? ($new_slug === $slug || static::get_problem($new_slug) !== '') : !Themes_Manager::has($choice)) {
				return 'theme';
			}
			// Changing to a folio theme leaves the rest in place, as Change theme does.
			$meta = $new_slug !== '' ? array('theme_id' => self::THEME_ID, self::META_THEME => $new_slug) : array('theme_id' => $choice);
		}

		foreach (static::get_folios($slug) as $folio) {
			$changes = array();
			if (in_array($folio->post_status, self::STATUSES_TO_UNPUBLISH, true)) {
				$changes['post_status'] = 'draft';
			}
			if ($meta) {
				$changes['meta_input'] = $meta;
			}
			if ($changes && current_user_can('edit_post', $folio->ID) && !Publishing::update_keeping_text($folio->ID, $changes)) {
				return 'save';
			}
		}
		static::set_is_allowed($slug, false);

		return '';
	}

	/** A theme's name, or its folder name when it is not installed. */
	public static function get_name(string $slug): string
	{
		$theme = $slug !== '' ? wp_get_theme($slug) : null;

		return $theme && $theme->exists() ? (string) $theme->get('Name') : $slug;
	}

	/**
	 * Why a theme cannot be used, or '' when it can: 'wp_version',
	 * 'not_installed', 'not_allowed', 'not_block_theme' or 'requirements'.
	 *
	 * @param bool $is_trial True leaves the allowed list out: an administrator
	 *                       looking at a theme before allowing it.
	 */
	public static function get_problem(string $slug, bool $is_trial = false): string
	{
		if (!static::is_supported()) {
			return 'wp_version';
		}

		$theme = $slug !== '' ? wp_get_theme($slug) : null;
		if (!$theme || !$theme->exists() || $theme->errors() || !$theme->is_allowed()) {
			return 'not_installed';
		}
		if (!$is_trial && !in_array($slug, static::get_allowed(), true)) {
			return 'not_allowed';
		}
		if (!$theme->is_block_theme()) {
			return 'not_block_theme';
		}

		// The versions of WordPress and PHP the theme says it needs: code
		// written for a newer PHP is a fatal error, not a notice.
		return is_wp_error(validate_theme_requirements($slug)) ? 'requirements' : '';
	}

	/** Whether a folio is set to use a WordPress theme, usable or not. */
	public static function is_wp_theme_folio(int $folio_id): bool
	{
		return $folio_id > 0 && (string) get_post_meta($folio_id, 'theme_id', true) === self::THEME_ID;
	}

	/** The folder name a folio on a WordPress theme names, or ''. */
	public static function get_folio_theme(int $folio_id): string
	{
		return static::is_wp_theme_folio($folio_id) ? static::sanitize_slug(get_post_meta($folio_id, self::META_THEME, true)) : '';
	}

	/**
	 * Whether a page is shown at its folio's own address: the first page of a
	 * folio on a WordPress theme, which has no cover of Enrove's.
	 */
	public static function is_folio_home(int $page_id): bool
	{
		$folio_id = (int) get_post_meta($page_id, 'folio_id', true);
		if (!static::is_wp_theme_folio($folio_id)) {
			return false;
		}

		if (!isset(self::$first_pages[$folio_id])) {
			self::$first_pages[$folio_id] = Utils::get_first_folio_page_id($folio_id);
		}

		return self::$first_pages[$folio_id] === $page_id;
	}

	/**
	 * What to tell someone who can edit the folio about a theme that cannot be used.
	 */
	public static function get_problem_message(int $folio_id): string
	{
		$slug = static::get_folio_theme($folio_id);

		switch (static::get_problem($slug)) {
			case 'wp_version':
				/* translators: %s: a WordPress version, e.g. 6.6 */
				return sprintf(__('WordPress themes in folios need WordPress %s or later.', 'enrove-folios'), self::MIN_WP);
			case 'not_installed':
				/* translators: %s: a theme's folder name */
				return sprintf(__('Its WordPress theme, %s, is not installed. Install it again, or choose another theme for the folio.', 'enrove-folios'), $slug);
			case 'not_allowed':
				/* translators: %s: a theme's name */
				return sprintf(__('%s is not allowed for folios. An administrator can allow it on Enrove Folios → Themes.', 'enrove-folios'), static::get_name($slug));
			case 'not_block_theme':
				/* translators: %s: a theme's name */
				return sprintf(__('%s is not a block theme, and folios can use only those.', 'enrove-folios'), static::get_name($slug));
			case 'requirements':
				/* translators: %s: a theme's name */
				return sprintf(__('%s needs a newer version of WordPress or PHP than this site has.', 'enrove-folios'), static::get_name($slug));
		}

		return __('This folio has no pages to show yet.', 'enrove-folios');
	}
}
