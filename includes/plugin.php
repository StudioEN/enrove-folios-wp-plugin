<?php
namespace Enrove;

use Enrove\Autoloader;
use Enrove\Modules\Modules_Manager;
use Enrove\Contents\Contents_Manager;
use Enrove\Pages\Overview;
use Enrove\Pages\All_Folios;
use Enrove\Pages\Folio;
use Enrove\Pages\Add_New;
use Enrove\Pages\Settings;
use Enrove\Pages\Themes;
use Enrove\Menu\Menu_Manager;
use Enrove\Themes\Customize_Preview;
use Enrove\Themes\Example_Preview;
use Enrove\Themes\Folio_Print;
use Enrove\Themes\Themes_Manager;
use Enrove\Themes\Theme_Blocks;
use Enrove\Themes\Site_Theme_Isolation;
use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Publish_Guard;
use Enrove\Wp_Themes\Resolver;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Enrove plugin.
 *
 * The main plugin handler class is responsible for initializing Enrove. The
 * class registers and all the components required to run the plugin.
 *
 * @since 1.0.0
 */
class Plugin
{
	const ENROVE_DEFAULT_POST_TYPES = ['folio', 'folio-page'];

	public static $instance = null;

	public $overview;
	public $settings;
	public $add_new;
	public $all_folios;
	public $folio;
	public $themes;
	public $menu_manager;
	public $modules_manager;
	public $contents_manager;

	public function __clone()
	{
		_doing_it_wrong(
			__FUNCTION__,
			sprintf('Cloning instances of the singleton "%s" class is forbidden.', esc_html(get_class($this))),
			esc_html(ENROVE_VERSION)
		);
	}

	public function __wakeup()
	{
		_doing_it_wrong(
			__FUNCTION__,
			sprintf('Unserializing instances of the singleton "%s" class is forbidden.', esc_html(get_class($this))),
			esc_html(ENROVE_VERSION)
		);
	}

	public static function instance()
	{
		if (is_null(self::$instance)) {
			self::$instance = new self();
			do_action('enrove/loaded');
		}

		return self::$instance;
	}

	public function init()
	{
		$this->add_rewrite();
		$this->maybe_flush_rewrite_rules();
		$this->add_cpt_support();
		$this->init_components();
		$this->clean_up_removed_features();

		do_action('enrove/init');
	}

	/**
	 * Clear what the removed Feedback page and usage analytics left behind.
	 *
	 * A site that simply upgrades never deactivates, so the feedback retry cron
	 * would otherwise stay in the cron array and fire hourly with nothing left
	 * to answer it, and the analytics opt-in would sit in the options table
	 * recording a consent to something the plugin no longer does.
	 *
	 * Submissions already stored in the `enrove_feedback` post type are left
	 * alone. They are the site owner's data; the post type is just no longer
	 * registered, so they are invisible rather than gone. Drop this method once
	 * no install can still be upgrading from a build that had either feature.
	 */
	private function clean_up_removed_features()
	{
		if (get_option('_enrove_removed_features_cleaned')) {
			return;
		}

		wp_clear_scheduled_hook('enrove/feedback/retry');
		delete_option('enrove_usage_analytics');

		update_option('_enrove_removed_features_cleaned', 1);
	}

	/**
	 * Flush rewrite rules once per plugin version so /folio/ URLs always resolve.
	 * Uses a version-stamped DB option to avoid flushing on every request.
	 */
	private function maybe_flush_rewrite_rules()
	{
		// The /folio/ routing is handled entirely by the template_include filter
		// (see the __construct below). No custom rewrite rules are needed.
		// Keeping this method in case we need to flush for other reasons in future.
	}

	public function get_install_time()
	{
		$installed_time = get_option('_enrove_installed_time');

		if (!$installed_time) {
			$installed_time = time();

			update_option('_enrove_installed_time', $installed_time);
		}

		return $installed_time;
	}

	private function init_components()
	{
		$this->folio = new Folio();
		$this->overview = new Overview();
		$this->all_folios = new All_Folios();
		$this->add_new = new Add_New();
		$this->settings = new Settings();
		$this->themes = new Themes();

		$this->menu_manager = new Menu_Manager();
		$this->modules_manager = new Modules_Manager();
		$this->contents_manager = new Contents_Manager();
		\Enrove\Themes\Sample_Images::register();

		// Registers the setup dialog's AJAX handlers; the dialog itself is
		// printed by the enrove-main module on Enrove's own screens.
		if (is_admin()) {
			\Enrove\Setup\First_Run::instance();
			// The Add a font dialog's request; the pages that offer it print it.
			\Enrove\Pages\Font_Dialog::instance();
			\Enrove\Setup\Plugins_Screen::register();
		}

		$this->menu_manager->register_actions();
	}

	/**
	 * @since 2.3.0
	 * @access public
	 */
	public function init_common()
	{

	}

	private function add_cpt_support()
	{
		$cpt_support = get_option('enrove_cpt_support', self::ENROVE_DEFAULT_POST_TYPES);

		foreach ($cpt_support as $cpt_slug) {
			add_post_type_support($cpt_slug, 'enrove');
		}
	}

	private function add_rewrite()
	{
		// NOTE: No custom rewrite rules here by design.
		//
		// All /folio/ routing is handled by the template_include filter in __construct().
		// Adding rewrite rules for enrove_folio/enrove_folio_page causes WordPress to see
		// a CPT archive query (post_type=enrove_folio, no 'name'). Since has_archive=false,
		// WordPress's redirect_canonical fires and bounces the visitor to the home page —
		// before template_include ever gets a chance to intercept.
		//
		// The template_include approach works cleanly without any rewrite rules:
		// the request naturally 404s in WP's main loop, then the filter swaps in
		// folio-preview-template.php which does its own draft-safe WP_Query.
	}

	/**
	 * The theme picker preview's request (enrove-main.js builds it), checked
	 * before any of it is used: the user may edit posts, the nonce is the
	 * picker's, and the theme exists.
	 *
	 * @return array|int The theme ID, view ('cover' or 'page') and page index
	 *                   (0 or 1); or the HTTP status to refuse it with.
	 */
	private function read_theme_preview_request()
	{
		if (!current_user_can('edit_posts')) {
			return 403;
		}

		$nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
		if (!wp_verify_nonce($nonce, 'enrove_theme_preview')) {
			return 403;
		}

		$theme_id = sanitize_key(Utils::get_route_var('enrove_theme_preview'));
		if ($theme_id === '' || !Themes_Manager::has($theme_id)) {
			return 404;
		}

		$view = sanitize_key(Utils::get_route_var('enrove_preview_view'));

		// A theme's whole example, not the picker's two pages of stand-in text.
		if ($view === Example_Preview::VIEW) {
			return array(
				'theme_id' => $theme_id,
				'view' => $view,
				'page_index' => absint(get_query_var('enrove_preview_page')),
			);
		}

		return array(
			'theme_id' => $theme_id,
			'view' => $view === 'page' ? 'page' : 'cover',
			'page_index' => max(0, min(1, absint(get_query_var('enrove_preview_page')))),
		);
	}

	private function register_autoloader()
	{
		require_once ENROVE_PATH . '/includes/autoloader.php';

		Autoloader::run();
	}

	public function __get($property)
	{
		if (property_exists($this, $property)) {
			throw new \Exception('Cannot access private property.');
		}

		return null;
	}

	/**
	 * Plugin constructor.
	 *
	 * Initializing Enrove plugin.
	 *
	 * @since 1.0.0
	 * @access private
	 */
	private function __construct()
	{
		$this->register_autoloader();

		// Before anything reads a stored name: move data kept under the
		// plugin's old names to the ones the code now uses.
		\Enrove\Setup\Legacy_Names::migrate();

		// Boot the theme registry immediately so it is available everywhere.
		Themes_Manager::register_defaults();
		Theme_Blocks::register();
		Site_Theme_Isolation::register();
		Customize_Preview::register();
		// A folio on a WordPress theme: chosen before WordPress loads a theme.
		Resolver::register();
		Publish_Guard::register();

		add_filter('admin_body_class', function ($classes) {
			$classes .= ' enrove';
			return $classes;
		});


		add_filter('rewrite_rules_array', function ($rules) {
			$new_rules = array(
				'enrove-preview/?$' => 'index.php?preview=true',
			);

			return $new_rules + $rules;
		});

		add_filter('post_type_link', function ($post_link, $post, $leavename) {
			$enrove_post_link = Utils::get_folio_permalink_by_id($post->ID);

			if ($enrove_post_link) {
				return $enrove_post_link;
			}

			return $post_link;
		}, 10, 3);


		// The front end's routing parameters are public query vars, like core's
		// ?p=: WordPress parses them, and nothing here reads $_GET for them.
		add_filter('query_vars', function ($vars) {
			return array_merge($vars, Utils::ROUTE_QUERY_VARS);
		});

		// Run before redirect_canonical (priority 10) to prevent WP from
		// "helpfully" redirecting 404s (drafts) to the homepage.
		add_action('template_redirect', function () {
			// Theme picker preview: editors only, with the picker's nonce. The
			// template reads no request data; it is handed what this checked.
			if (Utils::get_route_var('enrove_theme_preview') !== '' && !Resolver::is_rendering()) {
				$preview = $this->read_theme_preview_request();
				if (is_int($preview)) {
					status_header($preview);
					exit;
				}
				$theme_id = $preview['theme_id'];
				$view = $preview['view'];
				$page_index = $preview['page_index'];
				Site_Theme_Isolation::isolate_front_end();
				if ($view === Example_Preview::VIEW) {
					if (!Example_Preview::start($theme_id, $page_index)) {
						status_header(404);
						exit;
					}
					require_once plugin_dir_path(__FILE__) . 'folio-preview-template.php';
					exit;
				}
				require_once plugin_dir_path(__FILE__) . 'theme-picker-preview-template.php';
				exit;
			}

			// A folio on a WordPress theme, which WordPress itself renders.
			if (Resolver::is_rendering()) {
				return;
			}

			$current_path = Utils::get_current_path();
			$base_slug = Utils::get_folio_base_slug();
			$pattern = '#^/' . preg_quote($base_slug, '#') . '/#';
			$is_query_preview = '1' === Utils::get_route_var('enrove_preview');
			$query_folio_id = absint(get_query_var('folio_id'));
			$query_post_id = absint(get_query_var('p'));

			$is_query_enrove_context = false;
			if ($query_folio_id && get_post_type($query_folio_id) === 'enrove_folio') {
				$is_query_enrove_context = true;
			}
			if ($query_post_id) {
				$query_post_type = get_post_type($query_post_id);
				if (in_array($query_post_type, array('enrove_folio', 'enrove_folio_page'), true)) {
					$is_query_enrove_context = true;
				}
			}

			if ($is_query_preview || $is_query_enrove_context || preg_match($pattern, $current_path)) {
				// A folio is its own document: nothing of the site's theme.
				Site_Theme_Isolation::isolate_front_end();
				$plugin_dir = plugin_dir_path(__FILE__);

				// The whole folio as one document to print. A folio this request
				// may not see carries on below, to the password gate or the notice.
				$print_folio = Folio_Print::get_requested_folio();
				if ($print_folio) {
					require_once $plugin_dir . 'folio-print-template.php';
					exit;
				}

				require_once $plugin_dir . 'folio-preview-template.php';
				exit; // Stop WP execution, we've handled the template
			}
		}, 5);

		// Sync slug to the post title whenever a folio page is saved (the
		// REST-based block editor is also handled separately below).
		// Held in a variable so the callback can unhook itself around its own
		// wp_update_post(): __FUNCTION__ inside a closure is "{closure}", which
		// names no registered callback, so the old remove_action() removed nothing.
		$sync_page_slug = function ($post_id, $post, $update) use (&$sync_page_slug) {
			// Skip autosaves and revisions.
			if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
				return;
			}
			if (!current_user_can('edit_post', $post_id)) {
				return;
			}

			// The title as saved, not the request's: nothing here reads $_POST.
			// An auto-draft's placeholder title names nothing yet.
			if ($post->post_status === 'auto-draft') {
				return;
			}
			$title = sanitize_text_field($post->post_title);
			if ($title === '') {
				return;
			}

			$new_slug = wp_unique_post_slug(
				sanitize_title($title),
				$post_id,
				$post->post_status,
				'enrove_folio_page',
				$post->post_parent
			);
			// Only update if the slug has actually changed, and unhooked while
			// updating, so the save this triggers does not come back here.
			if ($new_slug !== $post->post_name) {
				remove_action('save_post_enrove_folio_page', $sync_page_slug, 10);
				wp_update_post(array('ID' => $post_id, 'post_name' => $new_slug));
				add_action('save_post_enrove_folio_page', $sync_page_slug, 10, 3);
			}
		};
		add_action('save_post_enrove_folio_page', $sync_page_slug, 10, 3);

		// Block editor saves via REST API — fires after the post is fully written.
		add_action('rest_after_insert_enrove_folio_page', function ($post) {
			if (empty($post->post_title)) {
				return;
			}
			$new_slug = wp_unique_post_slug(
				sanitize_title($post->post_title),
				$post->ID,
				$post->post_status,
				'enrove_folio_page',
				$post->post_parent
			);
			if ($new_slug !== $post->post_name) {
				wp_update_post(array('ID' => $post->ID, 'post_name' => $new_slug));
			}
		});

		// A page joins its folio when post-new.php creates it, from a nonce-checked
		// Add Page link: see Contents\FolioPage\Content::verify_add_page_link().
		// No save hook here reads a folio ID from the request or the Referer.

		add_action('init', [$this, 'init'], 0);
	}

	final public static function get_title()
	{
		return esc_html__('Enrove', 'enrove-folios');
	}
}

if (!defined('ENROVE_TESTS')) {
	Plugin::instance();
}
