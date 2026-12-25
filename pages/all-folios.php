<?php
namespace Enrove\Pages;

use Enrove\Contents\FolioPage\Publishing;
use Enrove\List_Tables\Folio_List_Table;
use Enrove\Menu\All_Folios_Menu_Item;
use Enrove\Menu\Menu_Manager;
use Enrove\Pages\Overview;
use Enrove\Pages\Page;
use Enrove\Themes\Themes_Manager;
use Enrove\Utils\Request;
use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Catalog;

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * The plugin's first screen: what there is to start from, then every folio,
 * the last updated first. With no folios it asks what to make (Pages\Start).
 */
class All_Folios extends Page
{
	const PAGE_ID = 'enrove-all-folios';
	const POST_TYPE = 'enrove_folio';
	/** Nonce action on the Duplicate row action. */
	const DUPLICATE_NONCE = 'enrove_duplicate_folio';
	/** Folios on a page of the list: Screen Options, kept for each user. */
	const PER_PAGE_OPTION = 'enrove_folios_per_page';
	const PER_PAGE = 20;
	const SEARCH_FORM = 'folios-search';
	/** A list longer than this repeats its headings and bulk actions under it. */
	const SHORT_LIST = 10;

	/** @var array|null The query arguments of the view asked for; see get_view_args(). */
	private $view_args = null;

	public function get_title()
	{
		return esc_html__('All Folios', 'enrove-folios');
	}

	public function create_tabs()
	{
		return array();
	}

	public function __construct()
	{
		// As Add Page is in the folio editor, and on every view: the row that
		// starts a folio is on the first page of All only.
		$this->left_button_items = array(
			array(
				'text' => __('Add New Folio', 'enrove-folios'),
				'type' => '',
				'action' => 'enrove_open_add_new',
				'button_type' => 'button',
				'attrs' => array('data-enrove-open-add-new' => '1', 'aria-haspopup' => 'dialog'),
			),
		);

		add_action('enrove/menu/register', function (Menu_Manager $menu) {
			$menu->register(static::PAGE_ID, new All_Folios_Menu_Item($this));
		}, Overview::MENU_PRIORITY + 20);

		add_action('admin_init', array($this, 'handle_duplicate_action'));
		add_action('admin_init', array($this, 'handle_bulk_action'));
		add_action('current_screen', array($this, 'register_column_preferences'));
		add_filter('set_screen_option_' . static::PER_PAGE_OPTION, static function ($screen_option, $option, $value) {
			// The range core's own lists take.
			return max(1, min(999, (int) $value));
		}, 10, 3);
	}

	/**
	 * Columns rendered by the folios table.
	 *
	 * The array key doubles as the `column-{key}` class on every cell and as the
	 * value of the Screen Options checkbox, which is what lets WordPress' own
	 * column show/hide plumbing (common.js `columns`, the `hidden-columns` ajax
	 * handler and the `manage{screen}columnshidden` user meta) drive this table
	 * even though it is rendered by hand rather than by WP_List_Table::display().
	 */
	public function get_table_columns()
	{
		return array(
			'cb' => '',
			'title' => esc_html__('Folio Name', 'enrove-folios'),
			'theme_name' => esc_html__('Theme Name', 'enrove-folios'),
			'collection_tags' => esc_html__('Collection Tags', 'enrove-folios'),
			'page_count' => esc_html__('Page Count', 'enrove-folios'),
			'publish_status' => esc_html__('Publish Status', 'enrove-folios'),
			'modified' => esc_html__('Last Updated', 'enrove-folios'),
		);
	}

	/**
	 * Feed the column list to the Screen Options panel.
	 *
	 * WP_Screen::show_screen_options() only renders the panel when
	 * get_column_headers() returns something, and that runs the
	 * `manage_{screen_id}_columns` filter. 'cb' and 'title' are on core's
	 * "special" list, so they are never offered as hideable.
	 */
	public function register_column_preferences($screen)
	{
		if (!$screen instanceof \WP_Screen) {
			return;
		}

		global $plugin_page;
		// No table, no columns to choose.
		if ($plugin_page !== static::PAGE_ID || Start::is_needed($this->get_current_status() === 'trash')) {
			return;
		}

		add_filter("manage_{$screen->id}_columns", array($this, 'get_table_columns'));
		$screen->add_option('per_page', array(
			'label' => __('Folios per page:', 'enrove-folios'),
			'default' => static::PER_PAGE,
			'option' => static::PER_PAGE_OPTION,
		));
	}

	/**
	 * Columns the current user has switched off in Screen Options.
	 */
	private function get_hidden_table_columns()
	{
		$screen = get_current_screen();

		if (!$screen instanceof \WP_Screen) {
			return array();
		}

		$hidden = get_hidden_columns($screen);

		return is_array($hidden) ? $hidden : array();
	}

	/**
	 * Build the class attribute for a cell in the folios table.
	 */
	private function column_classes($column, $hidden_columns, $extra_classes = '')
	{
		$classes = array('column-' . $column);

		if ($extra_classes !== '') {
			$classes[] = $extra_classes;
		}

		if (in_array($column, $hidden_columns, true)) {
			$classes[] = 'hidden';
		}

		return trim(implode(' ', $classes));
	}

	/**
	 * Run bulk actions before any output is sent.
	 *
	 * process_bulk_action() ends in wp_safe_redirect(), so it has to run on
	 * admin_init. Calling it from display_content() is too late: WordPress has
	 * already emitted the admin header by then, so the redirect cannot set its
	 * headers and PHP warns about output having started. Mirrors the timing of
	 * handle_duplicate_action() below.
	 */
	public function handle_bulk_action()
	{
		global $plugin_page;
		if ($plugin_page !== static::PAGE_ID) {
			return;
		}

		$this->process_bulk_action(
			$this->get_current_status(),
			$this->get_search_term(),
			$this->get_current_orderby(),
			$this->get_current_order(),
			$this->get_current_paged()
		);
	}

	/**
	 * The Duplicate row action: a link naming the folio in enrove_duplicate,
	 * with a nonce for that folio alone.
	 *
	 * @param int   $post_id
	 * @param array $view_args List state to come back to.
	 * @return string Unescaped.
	 */
	public static function get_duplicate_url($post_id, array $view_args = array())
	{
		// add_query_arg(), not wp_nonce_url(), which returns the URL HTML-escaped.
		return add_query_arg(
			'_wpnonce',
			wp_create_nonce(self::DUPLICATE_NONCE . '_' . (int) $post_id),
			Request::admin_url(static::PAGE_ID, array_merge($view_args, array('enrove_duplicate' => (int) $post_id)))
		);
	}

	public function handle_duplicate_action()
	{
		global $plugin_page;
		if ($plugin_page !== static::PAGE_ID || !isset($_GET['enrove_duplicate'])) {
			return;
		}
		// The nonce names the folio, so its ID is read first.
		$post_id = absint(wp_unslash($_GET['enrove_duplicate']));
		check_admin_referer(self::DUPLICATE_NONCE . '_' . $post_id);

		if (get_post_type($post_id) !== static::POST_TYPE || !current_user_can('edit_post', $post_id)) {
			return;
		}

		$new_id = $this->duplicate_folio($post_id);
		wp_safe_redirect($this->build_page_url($this->get_view_args(array(
			'bulk_action' => 'duplicate',
			'bulk_count' => $new_id ? 1 : 0,
		))));
		exit;
	}

	private function get_current_status()
	{
		return Request::choice('post_status', array('all', 'publish', 'future', 'draft', 'pending', 'private', 'trash'), 'all');
	}

	private function get_search_term()
	{
		return Request::text('s');
	}

	private function get_current_collection_tags()
	{
		return Request::slugs('collection_tag');
	}

	private function get_collection_tag_query_arg($tags)
	{
		$tags = array_values(array_unique(array_filter(array_map('sanitize_title', (array) $tags))));
		return empty($tags) ? null : $tags;
	}

	/**
	 * The collection tags to filter by, each with how many folios it would list:
	 * the ones on folios in this view, and the one it is filtered by.
	 *
	 * @return array[] array('term' => WP_Term, 'count' => int), by name.
	 */
	private function get_collection_choices(string $status, string $search): array
	{
		$query_args = array(
			'post_type' => static::POST_TYPE,
			'post_status' => $status === 'all' ? array('publish', 'draft', 'pending', 'private', 'future') : $status,
			'perm' => 'readable',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'suppress_filters' => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ($search !== '') {
			$query_args['s'] = $search;
		}
		$ids = get_posts(array_merge($query_args, $this->get_theme_filter_query()));

		$choices = array();
		// One term for each folio it is on.
		$terms = $ids ? wp_get_object_terms($ids, 'enrove_collection_tag', array('fields' => 'all_with_object_id')) : array();
		foreach (is_wp_error($terms) ? array() : $terms as $term) {
			$choices[$term->slug] = array('term' => $term, 'count' => ($choices[$term->slug]['count'] ?? 0) + 1);
		}

		foreach ($this->get_current_collection_tags() as $slug) {
			$term = isset($choices[$slug]) ? null : get_term_by('slug', $slug, 'enrove_collection_tag');
			if ($term instanceof \WP_Term) {
				$choices[$slug] = array('term' => $term, 'count' => 0);
			}
		}

		usort($choices, static function ($a, $b) {
			return strnatcasecmp($a['term']->name, $b['term']->name);
		});

		return $choices;
	}

	private function get_collection_tag_links($post_id)
	{
		$terms = get_the_terms((int) $post_id, 'enrove_collection_tag');
		if (is_wp_error($terms) || empty($terms)) {
			return '';
		}

		$links = array();
		foreach ($terms as $term) {
			$url = $this->build_page_url($this->get_view_args(array('collection_tag' => array($term->slug))));
			$links[] = '<a href="' . esc_url($url) . '">' . esc_html($term->name) . '</a>';
		}

		return implode(', ', $links);
	}

	private function get_current_paged()
	{
		return max(1, Request::int('paged', 1));
	}

	private function get_current_orderby()
	{
		return Request::choice('orderby', array('title', 'modified', 'page_count', 'theme_name'), 'modified');
	}

	private function get_current_order()
	{
		return strtoupper(Request::key('order')) === 'ASC' ? 'ASC' : 'DESC';
	}

	/**
	 * The theme filter (from a theme card's Folios link on Enrove → Themes),
	 * or '' for every theme.
	 */
	private function get_current_theme_filter()
	{
		return Request::key('theme_id');
	}

	/** The folder name of the WordPress theme the list is filtered by, or ''. */
	private function get_current_wp_theme_filter()
	{
		return Catalog::sanitize_slug(Request::text('wp_theme'));
	}

	/** The name of the theme the list is filtered by, or ''. */
	private function get_theme_filter_name(): string
	{
		$wp_theme = $this->get_current_wp_theme_filter();
		if ($wp_theme !== '') {
			return Catalog::get_name($wp_theme);
		}

		$theme_id = $this->get_current_theme_filter();

		return (string) (Themes_Manager::get_all_themes()[$theme_id]['name'] ?? $theme_id);
	}

	private function has_filter(): bool
	{
		return !empty($this->get_current_collection_tags())
			|| $this->get_current_theme_filter() !== ''
			|| $this->get_current_wp_theme_filter() !== '';
	}

	/** Query arguments for the theme filter, and none when there is no filter. */
	private function get_theme_filter_query()
	{
		$wp_theme = $this->get_current_wp_theme_filter();
		if ($wp_theme !== '') {
			return array('meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Which WordPress theme a folio uses is meta; one page of 20 folios.
				array('key' => 'theme_id', 'value' => Catalog::THEME_ID),
				array('key' => Catalog::META_THEME, 'value' => $wp_theme),
			));
		}

		$theme_id = $this->get_current_theme_filter();

		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- theme_id is how a folio names its theme; filtering by it is a meta query by design.
		return $theme_id !== '' ? array('meta_key' => 'theme_id', 'meta_value' => $theme_id) : array();
	}

	/**
	 * Sorted by theme, folios on WordPress themes come together, and this puts
	 * them in the order of those themes.
	 */
	public function sort_wp_themes($orderby, $query)
	{
		global $wpdb;

		return $orderby . $wpdb->prepare(
			", (SELECT wp_theme.meta_value FROM {$wpdb->postmeta} wp_theme WHERE wp_theme.post_id = {$wpdb->posts}.ID AND wp_theme.meta_key = %s LIMIT 1)",
			Catalog::META_THEME
		) . ($query->get('order') === 'ASC' ? ' ASC' : ' DESC');
	}

	private function get_status_counts()
	{
		// 'readable', as on core's lists: someone else's private folios count
		// only for a user who may read them.
		$counts = wp_count_posts(static::POST_TYPE, 'readable');

		$publish = (int) ($counts->publish ?? 0);
		$draft = (int) ($counts->draft ?? 0);
		$pending = (int) ($counts->pending ?? 0);
		$private = (int) ($counts->private ?? 0);
		$future = (int) ($counts->future ?? 0);
		$trash = (int) ($counts->trash ?? 0);

		return array(
			'all' => $publish + $draft + $pending + $private + $future,
			'publish' => $publish,
			'future' => $future,
			'draft' => $draft,
			'pending' => $pending,
			'private' => $private,
			'trash' => $trash,
		);
	}

	private function get_status_label($status)
	{
		switch ($status) {
			case 'publish':
				return esc_html__('Published', 'enrove-folios');
			case 'future':
				return esc_html__('Scheduled', 'enrove-folios');
			case 'draft':
				return esc_html__('Draft', 'enrove-folios');
			case 'pending':
				return esc_html__('Pending', 'enrove-folios');
			case 'private':
				return esc_html__('Private', 'enrove-folios');
			case 'trash':
				return esc_html__('Trash', 'enrove-folios');
			default:
				return esc_html__('All', 'enrove-folios');
		}
	}

	/**
	 * The query arguments of the view asked for, without its page number, so a
	 * link that changes one thing about it keeps the rest.
	 *
	 * @param array $changes Arguments to add or replace; null takes one out.
	 */
	private function get_view_args(array $changes = array()): array
	{
		if ($this->view_args === null) {
			$status = $this->get_current_status();
			$orderby = $this->get_current_orderby();
			$order = $this->get_current_order();
			$this->view_args = array(
				'post_status' => $status !== 'all' ? $status : null,
				's' => $this->get_search_term() ?: null,
				'orderby' => $orderby !== 'modified' ? $orderby : null,
				'order' => $order !== 'DESC' ? $order : null,
				'theme_id' => $this->get_current_theme_filter() ?: null,
				'wp_theme' => $this->get_current_wp_theme_filter() ?: null,
				'collection_tag' => $this->get_collection_tag_query_arg($this->get_current_collection_tags()),
			);
		}

		return array_filter(array_merge($this->view_args, $changes), static function ($value) {
			return $value !== null;
		});
	}

	private function get_per_page(): int
	{
		$per_page = (int) get_user_option(static::PER_PAGE_OPTION);

		return $per_page > 0 ? $per_page : static::PER_PAGE;
	}

	private function build_page_url($args = array())
	{
		return Request::admin_url(static::PAGE_ID, $args);
	}

	private function get_folios_query($status, $search, $paged, $orderby, $order, $per_page)
	{
		$query_args = array(
			'post_type' => static::POST_TYPE,
			'post_status' => $status === 'all' ? array('publish', 'draft', 'pending', 'private', 'future') : $status,
			// As core's lists do: someone else's private folios only for a user
			// who may read them.
			'perm' => 'readable',
			'posts_per_page' => $per_page,
			'paged' => $paged,
			'orderby' => $orderby,
			'order' => $order,
		);

		if ($orderby === 'theme_name') {
			$query_args['orderby'] = 'meta_value';
			$query_args['meta_key'] = 'theme_id'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by theme needs the theme_id meta; one page of 20 folios.
		}

		if ($search !== '') {
			$query_args['s'] = $search;
		}

		$query_args = array_merge($query_args, $this->get_theme_filter_query());

		$collection_tags = $this->get_current_collection_tags();
		if (!empty($collection_tags)) {
			$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The collection tag filter the operator picked.
				array(
					'taxonomy' => 'enrove_collection_tag',
					'field' => 'slug',
					'terms' => $collection_tags,
					'operator' => 'IN',
				),
			);
		}

		if ($orderby !== 'theme_name') {
			return new \WP_Query($query_args);
		}

		add_filter('posts_orderby', array($this, 'sort_wp_themes'), 10, 2);
		$query = new \WP_Query($query_args);
		remove_filter('posts_orderby', array($this, 'sort_wp_themes'));

		return $query;
	}

	private function get_page_counts_for_folio_ids($folio_ids, $statuses = array('publish', 'draft', 'pending', 'private', 'future'))
	{
		global $wpdb;

		$ids = array_values(array_filter(array_map('intval', (array) $folio_ids)));
		if (empty($ids)) {
			return array();
		}

		// One placeholder per status and folio ID, so every value goes through prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A GROUP BY page count for one screen of folios, which no WP API provides; it must reflect pages added a moment ago.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"
			SELECT
				pm.meta_value AS folio_id,
				COUNT(*) AS page_count
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
			WHERE p.post_type = %s
				AND p.post_status IN (" . implode(',', array_fill(0, count($statuses), '%s')) . ")
				AND pm.meta_key = %s
				AND CAST(pm.meta_value AS UNSIGNED) IN (" . implode(',', array_fill(0, count($ids), '%d')) . ")
			GROUP BY pm.meta_value
		",
				array_merge(array('enrove_folio_page'), $statuses, array('folio_id'), $ids)
			)
		);

		$counts = array_fill_keys($ids, 0);
		foreach ((array) $rows as $row) {
			$folio_id = (int) $row->folio_id;
			$counts[$folio_id] = (int) $row->page_count;
		}

		return $counts;
	}

	private function get_folios_results($status, $search, $paged, $orderby, $order)
	{
		$per_page = $this->get_per_page();

		if ($orderby !== 'page_count') {
			$query = $this->get_folios_query($status, $search, $paged, $orderby, $order, $per_page);
			$posts = $query->posts;
			$post_ids = wp_list_pluck($posts, 'ID');

			return array(
				'posts' => $posts,
				'total_items' => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'page_counts' => $this->get_page_counts_for_folio_ids($post_ids),
			);
		}

		$ids_query_args = array(
			'post_type' => static::POST_TYPE,
			'post_status' => $status === 'all' ? array('publish', 'draft', 'pending', 'private', 'future') : $status,
			'perm' => 'readable',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'orderby' => 'modified',
			'order' => 'DESC',
		);
		if ($search !== '') {
			$ids_query_args['s'] = $search;
		}

		$ids_query_args = array_merge($ids_query_args, $this->get_theme_filter_query());

		$collection_tags = $this->get_current_collection_tags();
		if (!empty($collection_tags)) {
			$ids_query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The collection tag filter the operator picked.
				array(
					'taxonomy' => 'enrove_collection_tag',
					'field' => 'slug',
					'terms' => $collection_tags,
					'operator' => 'IN',
				),
			);
		}

		$ids_query = new \WP_Query($ids_query_args);

		$all_ids = array_map('intval', (array) $ids_query->posts);
		$page_counts = $this->get_page_counts_for_folio_ids($all_ids);

		usort($all_ids, function ($a, $b) use ($page_counts, $order) {
			$a_count = (int) ($page_counts[$a] ?? 0);
			$b_count = (int) ($page_counts[$b] ?? 0);

			if ($a_count === $b_count) {
				return $a <=> $b;
			}

			$cmp = $a_count <=> $b_count;
			return $order === 'ASC' ? $cmp : -$cmp;
		});

		$total_items = count($all_ids);
		$total_pages = $total_items > 0 ? (int) ceil($total_items / $per_page) : 0;
		$offset = ($paged - 1) * $per_page;
		$current_page_ids = array_slice($all_ids, $offset, $per_page);
		$posts = array();

		if (!empty($current_page_ids)) {
			$posts = get_posts(array(
				'post_type' => static::POST_TYPE,
				'post_status' => $status === 'all' ? array('publish', 'draft', 'pending', 'private', 'future') : $status,
				'post__in' => $current_page_ids,
				'orderby' => 'post__in',
				'posts_per_page' => $per_page,
			));
		}

		return array(
			'posts' => $posts,
			'total_items' => $total_items,
			'total_pages' => $total_pages,
			'page_counts' => $page_counts,
		);
	}

	private function get_sort_url($column, $current_orderby, $current_order)
	{
		$next_order = 'ASC';
		if ($column === $current_orderby && $current_order === 'ASC') {
			$next_order = 'DESC';
		}

		return $this->build_page_url($this->get_view_args(array('orderby' => $column, 'order' => $next_order)));
	}

	private function get_available_bulk_actions($status)
	{
		if ($status === 'trash') {
			return array(
				'untrash' => esc_html__('Restore', 'enrove-folios'),
				'delete' => esc_html__('Delete Permanently', 'enrove-folios'),
			);
		}

		// With the trash turned off (EMPTY_TRASH_DAYS), as on core's lists.
		return array('duplicate' => esc_html__('Duplicate', 'enrove-folios')) + (EMPTY_TRASH_DAYS
			? array('trash' => esc_html__('Move to Trash', 'enrove-folios'))
			: array('delete' => esc_html__('Delete Permanently', 'enrove-folios')));
	}

	private function process_bulk_action($status, $search, $orderby, $order, $paged)
	{
		// Only the list form carries this nonce. It is verified before the
		// chosen action or the selected folios are read.
		if (!isset($_REQUEST['_enrove_bulk_nonce'])) {
			return;
		}
		check_admin_referer('enrove_bulk_folios_action', '_enrove_bulk_nonce');

		$action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '-1';
		if ($action === '-1') {
			$action = isset($_REQUEST['action2']) ? sanitize_key(wp_unslash($_REQUEST['action2'])) : '-1';
		}
		$available_actions = $this->get_available_bulk_actions($status);
		if (!isset($available_actions[$action])) {
			return;
		}

		$post_ids = isset($_REQUEST['post']) ? array_map('intval', (array) wp_unslash($_REQUEST['post'])) : array();
		$post_ids = array_values(array_filter($post_ids));
		if (empty($post_ids)) {
			return;
		}

		$updated_count = 0;
		foreach ($post_ids as $post_id) {
			if (get_post_type($post_id) !== static::POST_TYPE) {
				continue;
			}
			$capability = $action === 'duplicate' ? 'edit_post' : 'delete_post';
			if (!current_user_can($capability, $post_id)) {
				continue;
			}

			switch ($action) {
				case 'trash':
					if (wp_trash_post($post_id)) {
						$updated_count++;
					}
					break;
				case 'untrash':
					if (wp_untrash_post($post_id)) {
						$updated_count++;
					}
					break;
				case 'delete':
					if (wp_delete_post($post_id, true)) {
						$updated_count++;
					}
					break;
				case 'duplicate':
					if ($this->duplicate_folio($post_id)) {
						$updated_count++;
					}
					break;
			}
		}

		$redirect_args = array_filter(array(
			'post_status' => $status !== 'all' ? $status : null,
			's' => $search !== '' ? $search : null,
			'orderby' => $orderby !== 'modified' ? $orderby : null,
			'order' => $order !== 'DESC' ? $order : null,
			'paged' => $paged > 1 ? $paged : null,
			'theme_id' => $this->get_current_theme_filter(),
			'wp_theme' => $this->get_current_wp_theme_filter(),
			'collection_tag' => $this->get_collection_tag_query_arg($this->get_current_collection_tags()),
			'bulk_action' => $action,
			'bulk_count' => $updated_count,
		), function ($value) {
			return $value !== null;
		});

		wp_safe_redirect($this->build_page_url($redirect_args));
		exit;
	}

	/**
	 * Report the outcome of a bulk action as a toast.
	 *
	 * The list table underneath is the thing the operator came back to read, so
	 * the count is reported over it rather than pushed on top of it. Removals
	 * report as info: nothing about a trashed folio needs a green pill.
	 */
	private function queue_bulk_toast()
	{
		if (Request::key('enrove_notice') === 'folio_link') {
			\Enrove\Toast::info(__('That folio link has expired. Open the folio from this list.', 'enrove-folios'), array('enrove_notice'), 6000);
		}

		$action = Request::key('bulk_action');
		$count = Request::int('bulk_count');
		if ($action === '' || $count < 1) {
			return;
		}

		$message = '';
		$type = \Enrove\Toast::SUCCESS;

		switch ($action) {
			case 'trash':
				$message = sprintf(
					/* translators: %s: number of folios moved to trash */
					_n('%s folio moved to Trash.', '%s folios moved to Trash.', $count, 'enrove-folios'),
					number_format_i18n($count)
				);
				$type = \Enrove\Toast::INFO;
				break;
			case 'untrash':
				$message = sprintf(
					/* translators: %s: number of folios restored */
					_n('%s folio restored.', '%s folios restored.', $count, 'enrove-folios'),
					number_format_i18n($count)
				);
				break;
			case 'delete':
				$message = sprintf(
					/* translators: %s: number of folios deleted */
					_n('%s folio deleted permanently.', '%s folios deleted permanently.', $count, 'enrove-folios'),
					number_format_i18n($count)
				);
				$type = \Enrove\Toast::INFO;
				break;
			case 'duplicate':
				$message = sprintf(
					/* translators: %s: number of folios duplicated */
					_n('%s folio duplicated.', '%s folios duplicated.', $count, 'enrove-folios'),
					number_format_i18n($count)
				);
				break;
		}

		if ($message === '') {
			return;
		}

		\Enrove\Toast::add($message, $type, array('bulk_action', 'bulk_count'));
	}

	private function duplicate_folio($post_id)
	{
		$source = get_post($post_id);
		if (!$source || $source->post_type !== static::POST_TYPE) {
			return false;
		}

		$new_title = sprintf(
			/* translators: %s: original folio title */
			__('Copy of %s', 'enrove-folios'),
			$source->post_title
		);

		// wp_insert_post() unslashes what it is given, so stored text is
		// slashed first, or a backslash in block attributes would be lost.
		$new_folio_id = wp_insert_post(wp_slash(array(
			'post_type'    => static::POST_TYPE,
			'post_title'   => $new_title,
			'post_name'    => sanitize_title($new_title),
			'post_status'  => 'draft',
			'post_author'  => get_current_user_id(),
			'post_content' => $source->post_content,
			'post_excerpt' => $source->post_excerpt,
		)));

		if (is_wp_error($new_folio_id) || !$new_folio_id) {
			return false;
		}

		// A copy starts unpublished and owes nothing to the original's
		// history: a page's note of how it was before its folio took it down
		// would bring it back private or published when the copy goes live.
		$skip_keys = array('_edit_lock', '_edit_last', '_wp_old_slug', Publishing::HELD_STATUS_META);
		$this->copy_post_meta_values($post_id, $new_folio_id, $skip_keys);

		$term_ids = wp_get_object_terms($post_id, 'enrove_collection_tag', array('fields' => 'ids'));
		if (!is_wp_error($term_ids) && !empty($term_ids)) {
			wp_set_object_terms($new_folio_id, array_map('intval', $term_ids), 'enrove_collection_tag', false);
		}

		// Duplicate child folio pages.
		$pages = get_posts(array(
			'post_type'      => 'enrove_folio_page',
			'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
			'posts_per_page' => -1,
			'meta_key'       => 'folio_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- folio_id meta is the page-to-folio link; this fetches one folio's pages to duplicate them.
			'meta_value'     => (string) $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
		));

		$page_id_map = array();
		foreach ($pages as $page) {
			$new_page_id = wp_insert_post(wp_slash(array(
				'post_type'    => 'enrove_folio_page',
				'post_title'   => $page->post_title,
				'post_status'  => 'draft',
				'post_author'  => get_current_user_id(),
				'post_content' => $page->post_content,
				'post_excerpt' => $page->post_excerpt,
				'menu_order'   => $page->menu_order,
			)));

			if (is_wp_error($new_page_id) || !$new_page_id) {
				continue;
			}

			$new_page_slug = wp_unique_post_slug(
				sanitize_title((string) $page->post_title),
				(int) $new_page_id,
				'draft',
				'enrove_folio_page',
				0
			);
			if ($new_page_slug !== '') {
				wp_update_post(array(
					'ID' => (int) $new_page_id,
					'post_name' => $new_page_slug,
				));
			}

			$page_id_map[(int) $page->ID] = (int) $new_page_id;
			$this->copy_post_meta_values($page->ID, $new_page_id, array_merge($skip_keys, array('folio_id')));

			// Point to the new folio.
			update_post_meta($new_page_id, 'folio_id', $new_folio_id);
		}

		$replacement_map = $this->build_duplication_replacement_map($source, (int) $new_folio_id, $page_id_map);
		$this->rewrite_duplicated_post((int) $new_folio_id, $replacement_map, $skip_keys);

		foreach ($page_id_map as $new_page_id) {
			$this->rewrite_duplicated_post((int) $new_page_id, $replacement_map, array_merge($skip_keys, array('folio_id')));
		}

		return $new_folio_id;
	}

	private function copy_post_meta_values($source_post_id, $target_post_id, $skip_keys = array())
	{
		$all_meta = get_post_meta((int) $source_post_id);
		foreach ($all_meta as $meta_key => $meta_values) {
			if (in_array($meta_key, $skip_keys, true)) {
				continue;
			}
			foreach ((array) $meta_values as $meta_value) {
				// add_post_meta() unslashes, as wp_insert_post() does.
				add_post_meta((int) $target_post_id, $meta_key, wp_slash(maybe_unserialize($meta_value)));
			}
		}
	}

	private function rewrite_duplicated_post($post_id, array $replacement_map, $skip_meta_keys = array())
	{
		$post = get_post((int) $post_id);
		if (!$post) {
			return;
		}

		$post_update = array('ID' => (int) $post_id);
		$content = $this->rewrite_duplicated_text((string) $post->post_content, $replacement_map);
		$excerpt = $this->rewrite_duplicated_text((string) $post->post_excerpt, $replacement_map);

		if ($content !== (string) $post->post_content) {
			$post_update['post_content'] = $content;
		}

		if ($excerpt !== (string) $post->post_excerpt) {
			$post_update['post_excerpt'] = $excerpt;
		}

		if (count($post_update) > 1) {
			wp_update_post(wp_slash($post_update));
		}

		$this->rewrite_post_meta_values((int) $post_id, $replacement_map, $skip_meta_keys);
	}

	private function rewrite_post_meta_values($post_id, array $replacement_map, $skip_keys = array())
	{
		$all_meta = get_post_meta((int) $post_id);
		foreach ($all_meta as $meta_key => $meta_values) {
			if (in_array($meta_key, $skip_keys, true)) {
				continue;
			}

			$rewritten_values = array();
			$has_changes = false;

			foreach ((array) $meta_values as $meta_value) {
				$original_value = maybe_unserialize($meta_value);
				$rewritten_value = $this->rewrite_duplicated_meta_value($original_value, $replacement_map);
				if ($rewritten_value !== $original_value) {
					$has_changes = true;
				}
				$rewritten_values[] = $rewritten_value;
			}

			if (!$has_changes) {
				continue;
			}

			delete_post_meta((int) $post_id, $meta_key);
			foreach ($rewritten_values as $rewritten_value) {
				add_post_meta((int) $post_id, $meta_key, wp_slash($rewritten_value));
			}
		}
	}

	private function rewrite_duplicated_meta_value($value, array $replacement_map)
	{
		if (is_string($value)) {
			return $this->rewrite_duplicated_text($value, $replacement_map);
		}

		if (!is_array($value)) {
			return $value;
		}

		foreach ($value as $key => $item) {
			$value[$key] = $this->rewrite_duplicated_meta_value($item, $replacement_map);
		}

		return $value;
	}

	private function rewrite_duplicated_text($value, array $replacement_map)
	{
		if (!is_string($value) || $value === '') {
			return $value;
		}

		$rewritten = strtr($value, $replacement_map['strings'] ?? array());

		foreach ($replacement_map['regex'] ?? array() as $pattern => $replacement) {
			$rewritten = (string) preg_replace($pattern, $replacement, $rewritten);
		}

		return $rewritten;
	}

	private function build_duplication_replacement_map(\WP_Post $source_folio, int $new_folio_id, array $page_id_map): array
	{
		$string_replacements = array();
		$regex_replacements = array();
		$source_folio_id = (int) $source_folio->ID;

		$this->add_post_replacement_variants($string_replacements, $source_folio_id, $new_folio_id, 0, 0);

		foreach ($page_id_map as $source_page_id => $new_page_id) {
			$this->add_post_replacement_variants(
				$string_replacements,
				(int) $source_page_id,
				(int) $new_page_id,
				$source_folio_id,
				$new_folio_id
			);
		}

		$id_map = array($source_folio_id => $new_folio_id);
		foreach ($page_id_map as $source_page_id => $new_page_id) {
			$id_map[(int) $source_page_id] = (int) $new_page_id;
		}

		foreach ($id_map as $old_id => $new_id) {
			$old_id = (int) $old_id;
			$new_id = (int) $new_id;

			$regex_replacements['/([?&](?:folio_id|p|post|page_id|post_id)=)' . preg_quote((string) $old_id, '/') . '\b/'] = '$1' . $new_id;
			$regex_replacements['/(["\'](?:folio_id|p|post|page_id|post_id)["\']\s*:\s*)' . preg_quote((string) $old_id, '/') . '\b/'] = '$1' . $new_id;
			$regex_replacements['/(\b(?:folio_id|p|post|page_id|post_id)\b\s*:\s*)' . preg_quote((string) $old_id, '/') . '\b/'] = '$1' . $new_id;
		}

		return array(
			'strings' => $string_replacements,
			'regex' => $regex_replacements,
		);
	}

	private function add_post_replacement_variants(array &$string_replacements, int $source_post_id, int $new_post_id, int $source_folio_id, int $new_folio_id)
	{
		$this->add_url_replacement_variants(
			$string_replacements,
			Utils::get_folio_preview_query_url_by_id($source_post_id),
			Utils::get_folio_preview_query_url_by_id($new_post_id)
		);

		$this->add_url_replacement_variants(
			$string_replacements,
			$this->get_frontend_folio_url($source_post_id, $source_folio_id),
			$this->get_frontend_folio_url($new_post_id, $new_folio_id)
		);
	}

	private function get_frontend_folio_url(int $post_id, int $folio_id = 0): string
	{
		$post = get_post($post_id);
		if (!$post || !Utils::is_enrove_post($post)) {
			return '';
		}

		$prefix = '';
		if ($post->post_type === 'enrove_folio_page') {
			$resolved_folio_id = $folio_id > 0 ? $folio_id : (int) get_post_meta($post_id, 'folio_id', true);
			$folio = get_post($resolved_folio_id);
			if ($folio) {
				$prefix = Utils::get_post_slug($folio);
			}
		}

		return (string) Utils::get_folio_permalink($post, $prefix);
	}

	private function add_url_replacement_variants(array &$string_replacements, $source_url, $new_url)
	{
		$source_url = is_string($source_url) ? trim($source_url) : '';
		$new_url = is_string($new_url) ? trim($new_url) : '';
		if ($source_url === '' || $new_url === '' || $source_url === $new_url) {
			return;
		}

		$this->add_string_replacement($string_replacements, $source_url, $new_url);
		$this->add_string_replacement($string_replacements, str_replace('&', '&amp;', $source_url), str_replace('&', '&amp;', $new_url));
		$this->add_string_replacement($string_replacements, str_replace('&', '&#038;', $source_url), str_replace('&', '&#038;', $new_url));
		if (wp_parse_url($source_url, PHP_URL_QUERY) === null && wp_parse_url($new_url, PHP_URL_QUERY) === null) {
			$this->add_string_replacement($string_replacements, trailingslashit(untrailingslashit($source_url)), trailingslashit(untrailingslashit($new_url)));
		}

		$source_relative = $this->get_relative_url($source_url);
		$new_relative = $this->get_relative_url($new_url);
		$this->add_string_replacement($string_replacements, $source_relative, $new_relative);
		$this->add_string_replacement($string_replacements, str_replace('&', '&amp;', $source_relative), str_replace('&', '&amp;', $new_relative));
		$this->add_string_replacement($string_replacements, str_replace('&', '&#038;', $source_relative), str_replace('&', '&#038;', $new_relative));
		if (wp_parse_url($source_relative, PHP_URL_QUERY) === null && wp_parse_url($new_relative, PHP_URL_QUERY) === null) {
			$this->add_string_replacement($string_replacements, trailingslashit(untrailingslashit($source_relative)), trailingslashit(untrailingslashit($new_relative)));
		}
	}

	private function get_relative_url(string $url): string
	{
		$path = (string) wp_parse_url($url, PHP_URL_PATH);
		$query = (string) wp_parse_url($url, PHP_URL_QUERY);
		if ($path === '' && $query === '') {
			return '';
		}

		return $query !== '' ? $path . '?' . $query : $path;
	}

	private function add_string_replacement(array &$string_replacements, string $source_value, string $new_value)
	{
		if ($source_value === '' || $new_value === '' || $source_value === $new_value) {
			return;
		}

		$string_replacements[$source_value] = $new_value;
	}

	private function get_folio_pages_url($folio_id)
	{
		return Folio::get_edit_url($folio_id, array('tab_key' => 'pages'));
	}

	private function get_post_status_display_label($post_status)
	{
		$status_object = get_post_status_object($post_status);
		if ($status_object && !empty($status_object->label)) {
			return (string) $status_object->label;
		}

		return ucfirst((string) $post_status);
	}

	private function get_last_modified_by($post_id)
	{
		$last_editor_id = (int) get_post_meta($post_id, '_edit_last', true);
		if ($last_editor_id > 0) {
			$user = get_userdata($last_editor_id);
			if ($user) {
				return $user->display_name;
			}
		}

		$author = get_userdata((int) get_post_field('post_author', $post_id));
		return $author ? $author->display_name : esc_html__('Unknown user', 'enrove-folios');
	}

	/**
	 * The outcome of a reset (Settings → Reset), which lands here, where a
	 * fresh install starts.
	 */
	private function toast_reset_outcome()
	{
		// Set by the reset handler's own signed redirect (Utils\Request).
		$outcome = Request::key('enrove_reset');
		$folios = Request::int('enrove_reset_folios');
		$pages = Request::int('enrove_reset_pages');
		$tags = Request::int('enrove_reset_tags');

		$consumed = array('enrove_reset', 'enrove_reset_folios', 'enrove_reset_pages', 'enrove_reset_tags');

		if ($outcome === 'none') {
			\Enrove\Toast::success(__('Enrove Folios was reset.', 'enrove-folios'), $consumed);
		} elseif ($outcome === 'kept') {
			\Enrove\Toast::success(__('Enrove Folios was reset. Your folios were kept.', 'enrove-folios'), $consumed);
		} elseif ($outcome === 'deleted') {
			\Enrove\Toast::success(sprintf(
				/* translators: 1: number of folios, 2: number of folio pages, 3: number of collection tags — each already a phrase such as "3 folios". */
				__('Enrove Folios was reset. Deleted %1$s, %2$s and %3$s.', 'enrove-folios'),
				/* translators: %s: number of folios. */
				sprintf(_n('%s folio', '%s folios', $folios, 'enrove-folios'), number_format_i18n($folios)),
				/* translators: %s: number of folio pages. */
				sprintf(_n('%s page', '%s pages', $pages, 'enrove-folios'), number_format_i18n($pages)),
				/* translators: %s: number of collection tags. */
				sprintf(_n('%s collection tag', '%s collection tags', $tags, 'enrove-folios'), number_format_i18n($tags))
			), $consumed);
		}
	}

	public function display_content()
	{
		$this->toast_reset_outcome();
		$this->queue_bulk_toast();

		$status = $this->get_current_status();
		if (Start::is_needed($status === 'trash')) {
			Start::display();
			$this->display_add_new_modal();
			return;
		}

		$search = $this->get_search_term();
		$current_collection_tags = $this->get_current_collection_tags();
		$paged = $this->get_current_paged();
		$orderby = $this->get_current_orderby();
		$order = $this->get_current_order();
		$status_counts = $this->get_status_counts();
		$bulk_actions = $this->get_available_bulk_actions($status);
		$results = $this->get_folios_results($status, $search, $paged, $orderby, $order);
		if ($paged > 1 && empty($results['posts'])) {
			// Past the end, as when a bulk action empties the last page. The
			// query counts nothing there, so the first page says how many there are.
			$results = $this->get_folios_results($status, $search, 1, $orderby, $order);
			$paged = max(1, (int) $results['total_pages']);
			if ($paged > 1) {
				$results = $this->get_folios_results($status, $search, $paged, $orderby, $order);
			}
		}
		$quick_edit_table = new Folio_List_Table($this, static::POST_TYPE);
		$hidden_columns = $this->get_hidden_table_columns();
		$posts = (array) $results['posts'];
		$page_counts = (array) $results['page_counts'];
		$total_items = (int) $results['total_items'];
		$total_pages = (int) $results['total_pages'];

		$statuses = array();
		foreach ($status_counts as $status_key => $count) {
			// As core's lists do: only the statuses there is something in.
			if ($count > 0 || $status_key === 'all' || $status_key === $status) {
				$statuses[$status_key] = array(
					'label' => $this->get_status_label($status_key),
					'count' => $count,
					'url' => $this->build_page_url($this->get_view_args(array('post_status' => $status_key !== 'all' ? $status_key : null))),
					'is_current' => $status_key === $status,
				);
			}
		}
		?>
		<h2 class="screen-reader-text"><?php esc_html_e('Folios list', 'enrove-folios'); ?></h2>
		<?php $this->print_search_form(static::SEARCH_FORM, $this->get_view_args(array('s' => null))); ?>
		<form id="posts-filter" method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr(static::PAGE_ID); ?>" />
			<input type="hidden" name="post_status" value="<?php echo esc_attr($status); ?>" />
			<input type="hidden" name="s" value="<?php echo esc_attr($search); ?>" />
			<input type="hidden" name="orderby" value="<?php echo esc_attr($orderby); ?>" />
			<input type="hidden" name="order" value="<?php echo esc_attr($order); ?>" />
			<?php // A bulk action comes back to the page it was run on. ?>
			<input type="hidden" name="paged" value="<?php echo esc_attr((string) $paged); ?>" />
			<?php foreach ($current_collection_tags as $collection_tag): ?>
				<input type="hidden" name="collection_tag[]" value="<?php echo esc_attr($collection_tag); ?>" />
			<?php endforeach; ?>
			<input type="hidden" name="theme_id" value="<?php echo esc_attr($this->get_current_theme_filter()); ?>" />
			<input type="hidden" name="wp_theme" value="<?php echo esc_attr($this->get_current_wp_theme_filter()); ?>" />
			<?php wp_nonce_field('enrove_bulk_folios_action', '_enrove_bulk_nonce'); ?>
			<?php Request::nonce_field(); ?>

			<?php $this->print_status_links($statuses); ?>

			<?php // Part of the All view, not of a search, a filter or a later page.
			if ($status === 'all' && $search === '' && $paged === 1 && !$this->has_filter()): ?>
			<div class="g-all-folios__start"><?php Start::display_row(); ?></div>
			<?php endif; ?>

			<?php // Everything that narrows the list is on it, whatever is above.
			if ($posts || $search !== '' || $this->has_filter()): ?>
			<div class="tablenav top">
				<?php if ($posts) {
					$this->display_bulk_actions('top', $bulk_actions);
				}
				$this->display_filters($status, $search, $statuses);
				$this->print_search_box(static::SEARCH_FORM, __('Search Folios', 'enrove-folios'), $search, $this->build_page_url($this->get_view_args(array('s' => null))));
				?>
			</div>
			<?php endif; ?>

			<?php if (empty($posts)): ?>
				<?php $this->display_none_found($status, $search); ?>
			<?php else: ?>

			<table class="wp-list-table widefat striped table-view-list posts">
				<thead>
					<tr>
						<td id="cb"
							class="<?php echo esc_attr($this->column_classes('cb', $hidden_columns, 'manage-column check-column')); ?>">
							<label class="screen-reader-text"
								for="cb-select-all-1"><?php esc_html_e('Select all folios', 'enrove-folios'); ?></label>
							<input id="cb-select-all-1" type="checkbox" />
						</td>
						<th scope="col" id="title"
							class="<?php echo esc_attr($this->column_classes('title', $hidden_columns, 'manage-column column-primary ' . ($orderby === 'title' ? 'sorted ' . strtolower($order) : 'sortable desc'))); ?>">
							<a
								href="<?php echo esc_url($this->get_sort_url('title', $orderby, $order)); ?>">
								<span><?php esc_html_e('Folio Name', 'enrove-folios'); ?></span>
								<span class="sorting-indicators"><span class="sorting-indicator asc"
										aria-hidden="true"></span><span class="sorting-indicator desc"
										aria-hidden="true"></span></span>
							</a>
						</th>
						<th scope="col" id="theme_name"
							class="<?php echo esc_attr($this->column_classes('theme_name', $hidden_columns, 'manage-column ' . ($orderby === 'theme_name' ? 'sorted ' . strtolower($order) : 'sortable desc'))); ?>">
							<a
								href="<?php echo esc_url($this->get_sort_url('theme_name', $orderby, $order)); ?>">
								<span><?php esc_html_e('Theme Name', 'enrove-folios'); ?></span>
								<span class="sorting-indicators"><span class="sorting-indicator asc"
										aria-hidden="true"></span><span class="sorting-indicator desc"
										aria-hidden="true"></span></span>
							</a>
						</th>
						<th scope="col" id="collection_tags"
							class="<?php echo esc_attr($this->column_classes('collection_tags', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Collection Tags', 'enrove-folios'); ?>
						</th>
						<th scope="col" id="page_count"
							class="<?php echo esc_attr($this->column_classes('page_count', $hidden_columns, 'manage-column ' . ($orderby === 'page_count' ? 'sorted ' . strtolower($order) : 'sortable desc'))); ?>">
							<a
								href="<?php echo esc_url($this->get_sort_url('page_count', $orderby, $order)); ?>">
								<span><?php esc_html_e('Page Count', 'enrove-folios'); ?></span>
								<span class="sorting-indicators"><span class="sorting-indicator asc"
										aria-hidden="true"></span><span class="sorting-indicator desc"
										aria-hidden="true"></span></span>
							</a>
						</th>
						<th scope="col" id="publish_status"
							class="<?php echo esc_attr($this->column_classes('publish_status', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Publish Status', 'enrove-folios'); ?>
						</th>
						<th scope="col" id="modified"
							class="<?php echo esc_attr($this->column_classes('modified', $hidden_columns, 'manage-column ' . ($orderby === 'modified' ? 'sorted ' . strtolower($order) : 'sortable desc'))); ?>">
							<a
								href="<?php echo esc_url($this->get_sort_url('modified', $orderby, $order)); ?>">
								<span><?php esc_html_e('Last Updated', 'enrove-folios'); ?></span>
								<span class="sorting-indicators"><span class="sorting-indicator asc"
										aria-hidden="true"></span><span class="sorting-indicator desc"
										aria-hidden="true"></span></span>
							</a>
						</th>
					</tr>
				</thead>
				<tbody id="the-list">
						<?php foreach ($posts as $post): ?>
							<?php
							$post_id = (int) $post->ID;
							$post_status = (string) get_post_status($post_id);
							$title = get_the_title($post_id);
							$edit_url = Folio::get_edit_url($post_id);
							$pages_url = $this->get_folio_pages_url($post_id);
							$page_count = (int) ($page_counts[$post_id] ?? 0);
							$view_url = Utils::get_folio_permalink_by_id($post_id);
							if (!$view_url) {
								$view_url = get_permalink($post_id);
							}
							$is_preview_status = in_array($post_status, array('draft', 'pending', 'future'), true);
							$row_view_url = $view_url;
							$row_view_label = $is_preview_status ? esc_html__('Preview', 'enrove-folios') : esc_html__('View', 'enrove-folios');
							$modified_label = sprintf(
								/* translators: 1: date/time value, 2: user display name */
								esc_html__('%1$s by %2$s', 'enrove-folios'),
								get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $post_id),
								$this->get_last_modified_by($post_id)
							);
							// As on core's lists: a folio the user may not edit is listed
							// without the actions they could not take.
							$can_edit = current_user_can('edit_post', $post_id);
							$can_delete = current_user_can('delete_post', $post_id);
							$quick_edit_title = $title !== '' ? $title : esc_html__('(no title)', 'enrove-folios');
							$quick_edit_aria_label = sprintf(
								/* translators: %s: Folio title. */
								esc_attr__('Quick edit "%s" inline', 'enrove-folios'),
								wp_strip_all_tags($quick_edit_title)
							);
							?>
							<tr id="post-<?php echo esc_attr((string) $post_id); ?>">
								<th scope="row"
									class="<?php echo esc_attr($this->column_classes('cb', $hidden_columns, 'check-column')); ?>">
									<label class="screen-reader-text"
										for="cb-select-<?php echo esc_attr((string) $post_id); ?>"><?php esc_html_e('Select folio', 'enrove-folios'); ?></label>
									<?php if ($can_edit): ?>
									<input id="cb-select-<?php echo esc_attr((string) $post_id); ?>" type="checkbox" name="post[]"
										value="<?php echo esc_attr((string) $post_id); ?>" />
									<?php endif; ?>
								</th>
								<td class="<?php echo esc_attr($this->column_classes('title', $hidden_columns, 'title has-row-actions column-primary page-title')); ?>"
									data-colname="<?php esc_attr_e('Folio Name', 'enrove-folios'); ?>">
									<strong>
										<?php if ($can_edit): ?>
										<a class="row-title" href="<?php echo esc_url($edit_url); ?>">
											<?php echo esc_html($title !== '' ? $title : esc_html__('(no title)', 'enrove-folios')); ?>
										</a>
										<?php else: ?>
											<?php echo esc_html($title !== '' ? $title : esc_html__('(no title)', 'enrove-folios')); ?>
										<?php endif; ?>
									</strong>
									<?php $this->print_row_summary(array($this->get_post_status_display_label($post_status), get_the_modified_date('', $post_id))); ?>
									<div class="row-actions">
										<?php if ($can_edit): ?>
										<span class="edit">
											<a href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Edit', 'enrove-folios'); ?></a> |
										</span>
										<?php endif; ?>
										<?php if ($can_edit && $post_status !== 'trash'): ?>
											<span class="inline hide-if-no-js">
												<button type="button" class="button-link editinline"
													aria-label="<?php echo esc_attr($quick_edit_aria_label); ?>"
													aria-expanded="false"><?php esc_html_e('Quick Edit', 'enrove-folios'); ?></button> |
											</span>
										<?php endif; ?>
										<?php if ($can_edit && $post_status !== 'trash'): ?>
											<span class="duplicate">
												<a href="<?php echo esc_url(self::get_duplicate_url($post_id, $this->get_view_args())); ?>"><?php esc_html_e('Duplicate', 'enrove-folios'); ?></a> |
											</span>
										<?php endif; ?>
										<?php $print_url = $can_edit && $post_status !== 'trash' ? Utils::get_folio_print_url($post_id) : ''; ?>
										<?php if ($print_url !== ''): ?>
											<span class="enrove_pdf">
												<a href="<?php echo esc_url($print_url); ?>" target="_blank"
													rel="noopener noreferrer"
													aria-label="<?php /* translators: %s: Folio title. */ echo esc_attr(sprintf(__('Save “%s” as a PDF', 'enrove-folios'), $title)); ?>"><?php esc_html_e('Save as PDF', 'enrove-folios'); ?></a> |
											</span>
										<?php endif; ?>
										<span class="view">
											<a href="<?php echo esc_url($row_view_url); ?>" target="_blank"
												rel="noopener noreferrer"><?php echo esc_html($row_view_label); ?></a><?php if ($can_delete): ?> |<?php endif; ?>
										</span>
										<?php if ($can_delete && $post_status === 'trash'): ?>
											<span class="untrash">
												<a
													href="<?php echo esc_url(wp_nonce_url(admin_url('post.php?action=untrash&post=' . $post_id), 'untrash-post_' . $post_id)); ?>"><?php esc_html_e('Restore', 'enrove-folios'); ?></a>
												|
											</span>
											<span class="delete">
												<a class="submitdelete"
													href="<?php echo esc_url(get_delete_post_link($post_id, '', true)); ?>"><?php esc_html_e('Delete Permanently', 'enrove-folios'); ?></a>
											</span>
										<?php elseif ($can_delete): ?>
											<span class="trash">
												<a class="submitdelete"
													href="<?php echo esc_url(get_delete_post_link($post_id)); ?>"><?php echo EMPTY_TRASH_DAYS ? esc_html__('Trash', 'enrove-folios') : esc_html__('Delete Permanently', 'enrove-folios'); ?></a>
											</span>
										<?php endif; ?>
									</div>
									<?php
									if (function_exists('get_inline_data')) {
										get_inline_data(get_post($post_id));
									}
									?>
									<button type="button" class="toggle-row"><span
											class="screen-reader-text"><?php esc_html_e('Show more details', 'enrove-folios'); ?></span></button>
								</td>
								<td class="<?php echo esc_attr($this->column_classes('theme_name', $hidden_columns)); ?>"
									data-colname="<?php esc_attr_e('Theme Name', 'enrove-folios'); ?>">
									<?php
									echo wp_kses_post(Folio_List_Table::get_theme_name_html($post_id));
									?>
								</td>
								<td class="<?php echo esc_attr($this->column_classes('collection_tags', $hidden_columns)); ?>"
									data-colname="<?php esc_attr_e('Collection Tags', 'enrove-folios'); ?>">
									<?php
									$collection_tag_links = $this->get_collection_tag_links($post_id);
									echo $collection_tag_links !== '' ? wp_kses_post($collection_tag_links) : '&mdash;';
									?>
								</td>
								<td class="<?php echo esc_attr($this->column_classes('page_count', $hidden_columns)); ?>"
									data-colname="<?php esc_attr_e('Page Count', 'enrove-folios'); ?>">
									<a href="<?php echo esc_url($pages_url); ?>">
										<?php echo esc_html(number_format_i18n($page_count)); ?>
									</a>
								</td>
								<td class="<?php echo esc_attr($this->column_classes('publish_status', $hidden_columns)); ?>"
									data-colname="<?php esc_attr_e('Publish Status', 'enrove-folios'); ?>">
									<?php echo esc_html($this->get_post_status_display_label($post_status)); ?>
								</td>
								<td class="<?php echo esc_attr($this->column_classes('modified', $hidden_columns)); ?>"
									data-colname="<?php esc_attr_e('Last Updated', 'enrove-folios'); ?>">
									<?php echo esc_html($modified_label); ?>
								</td>
							</tr>
						<?php endforeach; ?>
				</tbody>
				<?php if (count($posts) > static::SHORT_LIST): ?>
				<tfoot>
					<tr>
						<td class="<?php echo esc_attr($this->column_classes('cb', $hidden_columns, 'manage-column check-column')); ?>">
							<label class="screen-reader-text"
								for="cb-select-all-2"><?php esc_html_e('Select all folios', 'enrove-folios'); ?></label>
							<input id="cb-select-all-2" type="checkbox" />
						</td>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('title', $hidden_columns, 'manage-column column-primary')); ?>">
							<?php esc_html_e('Folio Name', 'enrove-folios'); ?>
						</th>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('theme_name', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Theme Name', 'enrove-folios'); ?>
						</th>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('collection_tags', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Collection Tags', 'enrove-folios'); ?>
						</th>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('page_count', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Page Count', 'enrove-folios'); ?>
						</th>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('publish_status', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Publish Status', 'enrove-folios'); ?>
						</th>
						<th scope="col"
							class="<?php echo esc_attr($this->column_classes('modified', $hidden_columns, 'manage-column')); ?>">
							<?php esc_html_e('Last Updated', 'enrove-folios'); ?>
						</th>
					</tr>
				</tfoot>
				<?php endif; ?>
			</table>

			<div class="tablenav bottom">
				<?php if (count($posts) > static::SHORT_LIST) {
					$this->display_bulk_actions('bottom', $bulk_actions);
				}
				$this->print_pager($total_items, $total_pages, $paged, $this->build_page_url($this->get_view_args())); ?>
				<br class="clear" />
			</div>
			<?php endif; ?>
		</form>
		<?php // Quick Edit's own form, after the list's as in core: a form cannot sit inside another, and its closing tag would end the list's before the bottom bar.
		if (!empty($posts)) {
			$quick_edit_post = get_post((int) $posts[0]->ID);
			if ($quick_edit_post instanceof \WP_Post) {
				setup_postdata($quick_edit_post);
			}
			$quick_edit_table->inline_edit();
			if ($quick_edit_post instanceof \WP_Post) {
				wp_reset_postdata();
			}
		} ?>
		<?php
		if ($posts && ($status === 'trash' || !EMPTY_TRASH_DAYS)) {
			$this->display_delete_dialog($posts, $page_counts);
		}
		$this->display_add_new_modal();
		?>
		<?php
	}

	/**
	 * What the list is filtered by, or can be: the theme, which is chosen on
	 * Enrove → Themes and only taken off here, and the collection tag. On a phone
	 * the statuses are here too.
	 *
	 * @param array[] $statuses See print_status_links().
	 */
	private function display_filters(string $status, string $search, array $statuses)
	{
		$theme_name = $this->get_theme_filter_name();
		$choices = $this->get_collection_choices($status, $search);
		$current = $this->get_current_collection_tags();
		$current_names = array();
		$items = array(array(
			'label' => __('All collections', 'enrove-folios'),
			'url' => $this->build_page_url($this->get_view_args(array('collection_tag' => null))),
			'is_current' => true,
		));
		foreach ($choices as $choice) {
			$is_current = in_array($choice['term']->slug, $current, true);
			if ($is_current) {
				$current_names[] = $choice['term']->name;
				$items[0]['is_current'] = false;
			}
			$items[] = array(
				'label' => $choice['term']->name,
				'count' => $choice['count'],
				'url' => $this->build_page_url($this->get_view_args(array('collection_tag' => array($choice['term']->slug)))),
				'is_current' => $is_current,
			);
		}
		$value = implode(', ', $current_names);
		?>
				<div class="alignleft actions g-list-filters">
					<?php $this->print_status_filter($statuses); ?>
					<?php if ($choices) {
						$this->print_filter_menu(
							'g-collection-filter-menu',
							__('Filter by collection', 'enrove-folios'),
							/* translators: %s: collection tag name */
							$value !== '' ? sprintf(__('Collection: %s', 'enrove-folios'), $value) : __('All collections', 'enrove-folios'),
							$value !== '' ? $value : __('Collections', 'enrove-folios'),
							$value !== '',
							$items
						);
					} ?>
					<?php if ($theme_name !== ''): ?>
					<a class="g-list-filter__control is-active" href="<?php echo esc_url($this->build_page_url($this->get_view_args(array('theme_id' => null, 'wp_theme' => null)))); ?>"
						aria-label="<?php /* translators: %s: theme name */ echo esc_attr(sprintf(__('Theme: %s. Show folios on every theme', 'enrove-folios'), $theme_name)); ?>">
						<?php /* translators: %s: theme name */ $this->print_filter_text(sprintf(__('Theme: %s', 'enrove-folios'), $theme_name), $theme_name); ?>
						<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2.5 2.5l7 7M9.5 2.5l-7 7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" /></svg>
					</a>
					<?php endif; ?>
				</div>
		<?php
	}

	/**
	 * @param string $which 'top' or 'bottom'; core's script reads the second
	 *                      select and button by the names it gives them.
	 */
	private function display_bulk_actions(string $which, array $bulk_actions)
	{
		$suffix = $which === 'top' ? '' : '2';
		?>
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-<?php echo esc_attr($which); ?>"
						class="screen-reader-text"><?php esc_html_e('Select bulk action', 'enrove-folios'); ?></label>
					<select name="action<?php echo esc_attr($suffix); ?>" id="bulk-action-selector-<?php echo esc_attr($which); ?>">
						<option value="-1"><?php esc_html_e('Bulk actions', 'enrove-folios'); ?></option>
						<?php foreach ($bulk_actions as $action_key => $action_label): ?>
							<option value="<?php echo esc_attr($action_key); ?>"><?php echo esc_html($action_label); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="submit" id="doaction<?php echo esc_attr($suffix); ?>" class="button action"
						value="<?php esc_attr_e('Apply', 'enrove-folios'); ?>" />
				</div>
		<?php
	}

	/** In place of the table, when the view asked for has no folios in it. */
	private function display_none_found(string $status, string $search)
	{
		$url = static::get_url();
		$link = __('Show all folios', 'enrove-folios');

		if ($search !== '') {
			/* translators: %s: what was searched for */
			$message = sprintf(__('No folios match “%s”.', 'enrove-folios'), $search);
			$url = $this->build_page_url($this->get_view_args(array('s' => null)));
			$link = __('Clear search', 'enrove-folios');
		} elseif ($this->has_filter()) {
			$message = __('No folios match these filters.', 'enrove-folios');
		} else {
			$messages = array(
				'publish' => __('No published folios.', 'enrove-folios'),
				'future' => __('No scheduled folios.', 'enrove-folios'),
				'draft' => __('No drafts.', 'enrove-folios'),
				'pending' => __('No folios pending review.', 'enrove-folios'),
				'private' => __('No private folios.', 'enrove-folios'),
				'trash' => __('Trash is empty.', 'enrove-folios'),
			);
			$message = $messages[$status] ?? __('No folios found.', 'enrove-folios');
		}
		?>
		<div class="g-all-folios__none">
			<p><?php echo esc_html($message); ?></p>
			<a href="<?php echo esc_url($url); ?>"><?php echo esc_html($link); ?></a>
		</div>
		<?php
	}

	/**
	 * The question before folios are deleted for good, whose pages go with
	 * them. enrove-delete.js opens it from a row's Delete Permanently and from
	 * the bulk action, and lists the folios it is about.
	 *
	 * @param \WP_Post[] $posts       The folios on this screen.
	 * @param int[]       $page_counts Pages outside the trash, by folio ID.
	 */
	private function display_delete_dialog(array $posts, array $page_counts)
	{
		$trashed_counts = $this->get_page_counts_for_folio_ids(wp_list_pluck($posts, 'ID'), array('trash'));
		$folios = array();
		foreach ($posts as $post) {
			if (!current_user_can('delete_post', $post->ID)) {
				continue;
			}
			$trashed = (int) ($trashed_counts[$post->ID] ?? 0);
			$count = (int) ($page_counts[$post->ID] ?? 0) + $trashed;
			/* translators: %s: number of pages. */
			$pages = sprintf(_n('%s page', '%s pages', $count, 'enrove-folios'), number_format_i18n($count));
			if ($trashed > 0) {
				/* translators: 1: number of pages, such as "5 pages", 2: how many of them are in the trash. */
				$pages = sprintf(__('%1$s, %2$s in the trash', 'enrove-folios'), $pages, number_format_i18n($trashed));
			}
			$title = html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8');
			$folios[$post->ID] = array(
				'title' => $title !== '' ? $title : __('(no title)', 'enrove-folios'),
				'pages' => $pages,
			);
		}
		?>
		<div id="g-delete-modal" class="g-theme-details g-delete" role="dialog" aria-modal="true"
			aria-labelledby="g-delete-title" aria-describedby="g-delete-desc" hidden
			data-folios="<?php echo esc_attr((string) wp_json_encode($folios)); ?>">
			<div class="g-theme-details__backdrop" data-enrove-delete-close></div>
			<div class="g-theme-details__dialog g-delete__dialog" tabindex="-1">
				<div class="g-theme-details__header">
					<h2 id="g-delete-title" class="g-theme-details__title"
						data-one="<?php esc_attr_e('Delete this folio permanently?', 'enrove-folios'); ?>"
						data-many="<?php esc_attr_e('Delete these folios permanently?', 'enrove-folios'); ?>"></h2>
					<button type="button" class="g-theme-details__close" data-enrove-delete-close
						aria-label="<?php esc_attr_e('Close', 'enrove-folios'); ?>">
						<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
							<path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
						</svg>
					</button>
				</div>
				<div id="g-delete-desc" class="g-theme-details__body g-dialog-confirm">
					<ul class="g-delete__list" data-enrove-delete-list></ul>
					<div class="g-dialog-confirm__notice g-dialog-confirm__notice--danger">
						<p data-enrove-delete-warning
							data-one="<?php esc_attr_e('The folio and its pages are deleted for good. This can’t be undone.', 'enrove-folios'); ?>"
							data-many="<?php esc_attr_e('The folios and their pages are deleted for good. This can’t be undone.', 'enrove-folios'); ?>"></p>
					</div>
				</div>
				<div class="g-theme-details__footer">
					<button type="button" class="button button-secondary" data-enrove-delete-close><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
					<button type="button" class="button g-dialog-confirm__destroy" data-enrove-delete-go
						data-label="<?php esc_attr_e('Delete permanently', 'enrove-folios'); ?>"
						data-label-busy="<?php esc_attr_e('Deleting…', 'enrove-folios'); ?>"><?php esc_html_e('Delete permanently', 'enrove-folios'); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	private function display_add_new_modal()
	{
		?>
		<div id="g-add-new-modal" class="g-add-new-modal" role="dialog" aria-modal="true"
			aria-labelledby="g-add-new-modal-title" hidden>
			<div class="g-add-new-modal__backdrop"></div>
			<div class="g-add-new-modal__dialog">
				<div class="g-add-new-modal__header">
					<h2 id="g-add-new-modal-title" class="g-add-new-modal__title">
						<?php echo esc_html__('Themes', 'enrove-folios'); ?>
					</h2>
					<button type="button" class="g-add-new-modal__close"
						aria-label="<?php echo esc_attr__('Close', 'enrove-folios'); ?>">
						<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
							<path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75"
								stroke-linecap="round" />
						</svg>
					</button>
				</div>
				<div class="g-add-new-modal__body">
					<?php /* Two screens in one frame: the themes, then, from Import
					         posts and pages, the ones to start from (enrove-import.js). */ ?>
					<div class="g-dialog-screen" data-add-new-screen>
						<?php \Enrove\Plugin::instance()->add_new->display__themes(); ?>
					</div>
					<?php
					if (\Enrove\Contents\FolioPage\Import::get_post_types()) {
						Folio::render_import_screen();
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}
}
