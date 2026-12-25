<?php
namespace Enrove\Themes;

use Enrove\Modules\Assets;
use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
  exit;
}

abstract class Base_Theme extends Assets
{
  public $id;
  public $post_type;
  public $title;
  /** Every cover declares its own; declared here too so the theme picker's
   *  preview can set it on a page class without a PHP 8.2 dynamic-property deprecation. */
  public $subtitle;
  public $content;
  public $feature_image;
  public $author;
  public $copyright;
  public $page;
  public $pages;
  /** Page subclasses only: the parent folio, resolved by get_folio_data(). */
  public $folio;
  public $folio_id;
  public $theme_id;
  public $theme_name;
  public $theme_cover_url;
  public $theme_logo_url;
  public $show_logo = true;
  public $is_preview_mode = false;
  /** True while Folio_Print renders a page into the print document. */
  public $is_print_mode = false;

  public function __construct()
  {
    $this->post_type = Utils::get_enrove_post_type();
    $this->id = Utils::get_enrove_post_id();

    add_action('wp_enqueue_scripts', [$this, 'ensure_script']);
  }

  public function ensure_script()
  {
    show_admin_bar(false);

    // Shared plugin CSS (admin bar reset, global layout).
    wp_enqueue_style('enrove', $this->get_css_assets_url('enrove-main', null, 'default', true), [], ENROVE_VERSION);
    // The admin bar is off above, but its bump (`html { margin-top: 32px
    // !important }`) is registered before this runs. `html:root` outranks
    // that `html` whichever of the two prints last.
    wp_add_inline_style('enrove', 'html:root { margin-top: 0 !important; }');

    // The theme contract: the --folio-* slots every theme fills, with WordPress
    // admin-palette fallbacks. Loaded before theme CSS so a theme's own
    // declarations win, and after 'enrove' so --g-folio-* fonts are in scope.
    wp_enqueue_style(
      'enrove-folio-contract',
      $this->get_css_assets_url('folio-contract'),
      ['enrove'],
      ENROVE_VERSION
    );

    // Per-theme CSS.
    $theme_css_path = $this->get_theme_css_path();
    $version = file_exists($theme_css_path) ? filemtime($theme_css_path) : ENROVE_VERSION;

    wp_enqueue_style(
      'enrove-theme-' . static::get_id(),
      $this->get_theme_css_url(),
      ['enrove', 'enrove-folio-contract'],
      $version
    );

    $this->enqueue_folio_fonts('enrove-theme-' . static::get_id());

    wp_enqueue_script('enrove', $this->get_js_assets_url('enrove-main'), ['jquery'], ENROVE_VERSION, true);
    // Tells enrove-main.js it is running on a rendered folio, not in wp-admin.
    wp_add_inline_script('enrove', 'window.ENROVE_IS_PREVIEW = true;', 'before');
  }

  protected function get_folio_id_for_customization()
  {
    $post_id = (int) $this->id;
    if ($post_id <= 0) {
      return 0;
    }

    if ($this->post_type === 'enrove_folio') {
      return $post_id;
    }

    if ($this->post_type !== 'enrove_folio_page') {
      return 0;
    }

    $path_folio_id = (int) Utils::get_folio_id_from_current_path();
    if ($path_folio_id > 0) {
      return $path_folio_id;
    }

    $folio_id = (int) get_post_meta($post_id, 'folio_id', true);
    if ($folio_id > 0) {
      return $folio_id;
    }

    return 0;
  }

  /**
   * Resolve the parent folio ID for a folio-page request.
   *
   * Canonical resolution order, matching Themes_Manager::create_theme_for_current_request():
   *   1. The folio slug in the URL path — always correct, even when the page's
   *      folio_id meta is stale (e.g. after duplication + deletion of the source folio).
   *   2. The folio_id meta stored on the page.
   *   3. The folio_id query var (previews and query-param URLs).
   *
   * Rendering never writes the link: a page joins its folio only through a
   * nonce-checked Add Page link (Contents\FolioPage\Content). Meta that merely
   * disagrees with the URL is left alone: page lookup in
   * Utils::get_enrove_post_by_post_type_and_post_name() is itself scoped by
   * folio_id, so a page that resolved from a folio path already matches it.
   *
   * Page themes should call this from their constructor rather than re-implementing it.
   *
   * @return int Folio ID, or 0 when it cannot be resolved.
   */
  protected function resolve_page_folio_id()
  {
    $post_id = (int) $this->id;

    if ($this->post_type === 'enrove_folio_page') {
      $meta_folio_id = $post_id > 0 ? (int) get_post_meta($post_id, 'folio_id', true) : 0;
      $path_folio_id = (int) Utils::get_folio_id_from_current_path();

      if ($path_folio_id > 0) {
        return $path_folio_id;
      }

      if ($meta_folio_id > 0) {
        return $meta_folio_id;
      }
    }

    // The folio_id query var (Utils::ROUTE_QUERY_VARS) of a preview URL.
    return absint(get_query_var('folio_id'));
  }

  /**
   * The theme's own typeface defaults, declared in its setup.php `fonts` block.
   * Used whenever the folio has not chosen a font for that role.
   *
   * @return array Role => ['css_stack' => string, 'google_family' => string]
   */
  public static function get_default_fonts(): array
  {
    return Font_Loader::normalize_theme_fonts(static::get_setup_data()['fonts'] ?? []);
  }

  /**
   * Colours the password gate borrows so it looks like the folio behind it.
   *
   * Declared in setup.php, like the fonts above, because the gate used to key
   * off two hardcoded ID maps in includes/folio-preview-template.php. Those
   * maps were plugin source, with no filter to join, so a theme shipped as a
   * package could never appear in them: the contract check for it failed
   * permanently for every third-party theme, and the only fix was to patch
   * plugin core, which an update then overwrote.
   *
   * Every value is run through sanitize_hex_color() because all three are
   * interpolated straight into the gate's inline CSS, and an installed package
   * is not trusted input. Anything that is not a hex colour is dropped, and the
   * gate falls back to its own neutral default for that slot.
   *
   * @return array{accent?:string, accent_hover?:string, background?:string}
   */
  public static function get_gate_colors(): array
  {
    $declared = static::get_setup_data()['gate'] ?? [];

    if (!is_array($declared)) {
      return [];
    }

    $out = [];
    foreach (['accent', 'accent_hover', 'background'] as $slot) {
      if (empty($declared[$slot])) {
        continue;
      }

      $color = sanitize_hex_color((string) $declared[$slot]);
      if ($color) {
        $out[$slot] = $color;
      }
    }

    return $out;
  }

  /**
   * Load this render's fonts. Delegates everything — resolution, the single
   * combined request, the preconnect and the CSS variables — to Font_Loader,
   * so themes never enqueue a font stylesheet of their own.
   *
   * @param string $theme_handle Handle of this theme's stylesheet.
   */
  protected function enqueue_folio_fonts($theme_handle)
  {
    $resolved = Font_Loader::resolve(
      $this->get_folio_id_for_customization(),
      static::get_default_fonts()
    );

    Font_Loader::enqueue($resolved, $theme_handle, Font_Loader::FRONTEND_SELECTOR);
  }

  /**
   * Absolute path to this theme's folder.
   *
   * @return string
   */
  public static function get_theme_folder_path(): string
  {
    $class = static::class;
    if (!isset(self::$theme_folder_paths[$class])) {
      $reflector = new \ReflectionClass($class);
      self::$theme_folder_paths[$class] = trailingslashit(dirname((string) $reflector->getFileName()));
    }

    return self::$theme_folder_paths[$class];
  }

  /**
   * URL to this theme's folder (built-in or installed package).
   *
   * @return string
   */
  public function get_theme_folder_url(): string
  {
    return static::resolve_theme_folder_url();
  }

  /**
   * URL to this theme's assets/ folder.
   * e.g. .../themes/folio-starter/assets/
   *
   * @return string
   */
  public function get_theme_assets_url(): string
  {
    return $this->get_theme_folder_url() . 'assets/';
  }

  /**
   * Absolute path to this theme's assets/ folder.
   *
   * @return string
   */
  public function get_theme_assets_path(): string
  {
    return static::get_theme_folder_path() . 'assets/';
  }

  /**
   * URL to this theme's compiled CSS file.
   *
   * @return string
   */
  public function get_theme_css_url(): string
  {
    return $this->get_theme_assets_url() . 'css/theme.css';
  }

  /**
   * Absolute path to this theme's compiled CSS file.
   *
   * @return string
   */
  public function get_theme_css_path(): string
  {
    return $this->get_theme_assets_path() . 'css/theme.css';
  }

  // -----------------------------------------------------------------------
  // Theme identity
  // -----------------------------------------------------------------------

  protected static $setup_data = [];
  protected static $theme_folder_paths = [];
  protected static $theme_folder_urls = [];
  protected static $sample_content_data = [];

  public static function get_setup_data(): array
  {
    $class = static::class;
    if (!isset(self::$setup_data[$class])) {
      $reflector = new \ReflectionClass($class);
      $dir = dirname($reflector->getFileName());
      $setup_file = $dir . '/setup.php';
      if (file_exists($setup_file)) {
        self::$setup_data[$class] = include $setup_file;
      } else {
        self::$setup_data[$class] = [];
      }
    }
    return self::$setup_data[$class];
  }

  /**
   * Human-readable theme name shown in the admin picker.
   *
   * @return string
   */
  public static function get_name(): string
  {
    return static::get_setup_data()['name'] ?? '';
  }

  /**
   * Filename (not full URL) of the picker thumbnail image.
   *
   * @return string
   */
  protected static function get_thumbnail_filename(): string
  {
    return static::get_setup_data()['thumbnail'] ?? '';
  }

  /**
   * Filename (not full URL) of the cover/hero image.
   *
   * @return string
   */
  protected static function get_cover_filename(): string
  {
    return static::get_setup_data()['cover'] ?? '';
  }

  /**
   * Filename (not full URL) of the theme logo image.
   *
   * @return string
   */
  protected static function get_logo_filename(): string
  {
    return static::get_setup_data()['logo'] ?? '';
  }

  /**
   * Theme description text.
   *
   * @return string
   */
  public static function get_description(): string
  {
    return static::get_setup_data()['description'] ?? '';
  }

  /**
   * The handful of capabilities this theme wants named in the picker.
   *
   * Declared in setup.php so a theme's own file is the only place that says
   * what the theme can do — including an installed package the plugin knows
   * nothing else about. `Themes_Manager::feature_label()` turns a key from the
   * shared vocabulary into wording, so five themes cannot invent five phrases
   * for the same capability; anything outside that vocabulary is shown as the
   * theme wrote it, so a theme is never limited to the list.
   *
   * A claim the plugin can check, it checks: 'blocks' is dropped from a theme
   * that ships no blocks.php, because a chip promising blocks that are not in
   * the inserter is worse than no chip. Four is the ceiling — this is a row of
   * highlights, not a feature matrix, and an installed package does not get to
   * push the dialog's actions off the screen.
   *
   * @return string[] Feature keys, in the order the theme declared them.
   */
  public static function get_features(): array
  {
    $declared = static::get_setup_data()['features'] ?? [];
    if (!is_array($declared)) {
      return [];
    }

    $features = [];
    foreach ($declared as $feature) {
      if (!is_string($feature)) {
        continue;
      }

      $feature = trim($feature);
      if ($feature === '' || in_array($feature, $features, true)) {
        continue;
      }

      if ($feature === 'blocks' && !static::ships_blocks()) {
        continue;
      }

      $features[] = $feature;
      if (count($features) === 4) {
        break;
      }
    }

    return $features;
  }

  /**
   * Whether this theme registers blocks of its own.
   *
   * blocks.php is the file that registers them, and a theme that ships one
   * must list it in `dependencies` for it to be required at all — so either
   * answer being yes is enough to believe the theme.
   *
   * @return bool
   */
  protected static function ships_blocks(): bool
  {
    $dependencies = static::get_setup_data()['dependencies'] ?? [];
    if (is_array($dependencies)) {
      foreach ($dependencies as $dependency) {
        if (is_string($dependency) && basename($dependency) === 'blocks.php') {
          return true;
        }
      }
    }

    return file_exists(static::get_theme_folder_path() . 'blocks.php');
  }

  /**
   * Title a new folio takes when the site has no explicit default of its own.
   *
   * Lets each theme name its output in its own terms — an issue, a proposal, an
   * eBook — instead of every folio starting life as "A New Folio". Themes that
   * omit the key fall back to that generic title in Themes_Manager.
   *
   * @return string  Empty when the theme states no preference.
   */
  public static function get_default_folio_title(): string
  {
    return static::get_setup_data()['default_title'] ?? '';
  }

  /**
   * Imagery set this theme seeds placeholder content from.
   *
   * A set is a photographic register defined in pexels/sets.php, not a folder
   * of images owned by this theme — several themes may name the same one when
   * the look already fits. Blank means the theme falls back to the shared pool.
   *
   * @return string
   */
  public static function get_image_set(): string
  {
    return static::get_setup_data()['image_set'] ?? '';
  }

  /**
   * Theme author.
   *
   * @return string
   */
  public static function get_author(): string
  {
    return static::get_setup_data()['author'] ?? '';
  }

  /**
   * Theme last updated date.
   *
   * @return string
   */
  public static function get_last_updated(): string
  {
    return static::get_setup_data()['last_updated'] ?? '';
  }

  /**
   * Raw sample-content definition for this theme, if it ships one.
   *
   * A theme opts in by placing sample-content.php next to cover.php; the file
   * returns an array of label/description/subtitle/folio_meta/pages. Themes
   * without the file simply return null and the "Add New" seed toggle is not
   * offered for them.
   *
   * Consumers should prefer Themes_Manager::get_sample_content(), which
   * normalises the shape. This accessor deliberately returns the file verbatim.
   *
   * @return array|null
   */
  public static function get_sample_content_data(): ?array
  {
    $class = static::class;
    if (!array_key_exists($class, self::$sample_content_data)) {
      $file = static::get_theme_folder_path() . 'sample-content.php';
      $data = is_readable($file) ? include $file : null;
      self::$sample_content_data[$class] = is_array($data) ? $data : null;
    }

    return self::$sample_content_data[$class];
  }

  /**
   * Auto-generate a URL-safe theme ID from the human name.
   * "Folio Starter" -> "folio-starter"
   * "Enrove eBook"  -> "enrove-ebook"
   *
   * @return string
   */
  public static function get_id(): string
  {
    return sanitize_title(static::get_name());
  }

  /**
   * Build the full descriptor array used by the admin theme picker
   * and Themes_Manager. This is concrete — subclasses do NOT override it.
   *
   * @return array{ID: string, name: string, thumbnail_url: string, cover_url: string, logo_url: string, description: string, features: string[], author: string, last_updated: string}
   */
  final public static function get_theme_descriptor(): array
  {
    // Build URLs purely statically — no instantiation, no constructor side-effects.
    $theme_assets_url = static::resolve_theme_folder_url() . 'assets/';
    return [
      'ID' => static::get_id(),
      'name' => static::get_name(),
      'thumbnail_url' => $theme_assets_url . 'images/' . static::get_thumbnail_filename(),
      'cover_url' => static::resolve_cover_url($theme_assets_url),
      'logo_url' => $theme_assets_url . 'images/' . static::get_logo_filename(),
      'description' => static::get_description(),
      'features' => static::get_features(),
      'default_title' => static::get_default_folio_title(),
      'image_set' => static::get_image_set(),
      'author' => static::get_author(),
      'last_updated' => static::get_last_updated(),
    ];
  }

  /**
   * URL of the theme's cover, or '' when there is no cover to show.
   *
   * A theme package carries its own cover. The built-in themes' covers are
   * Pexels photos, which the WordPress.org package cannot carry, so when the
   * file is not in the theme folder the downloaded copy is used instead (see
   * \Enrove\Pexels\Library) — and when that is not there either, '' rather
   * than a URL to nothing, so each theme falls back to its own background.
   *
   * @param string $theme_assets_url The theme's assets/ URL, trailing slash.
   * @return string
   */
  protected static function resolve_cover_url(string $theme_assets_url): string
  {
    $filename = static::get_cover_filename();
    if ($filename === '') {
      return '';
    }

    if (is_readable(trailingslashit(static::get_theme_folder_path()) . 'assets/images/' . $filename)) {
      return $theme_assets_url . 'images/' . $filename;
    }

    if (class_exists('\\Enrove\\Pexels\\Library')) {
      return \Enrove\Pexels\Library::existing_url('cover-' . static::get_id());
    }

    return '';
  }

  /**
   * The public URL of this theme's folder, trailing slash. Themes are bundled
   * with the plugin, so plugin_dir_url() resolves it, whatever the plugins
   * folder is called or wherever it is symlinked from.
   *
   * @return string
   */
  protected static function resolve_theme_folder_url(): string
  {
    $class = static::class;
    if (!isset(self::$theme_folder_urls[$class])) {
      self::$theme_folder_urls[$class] = plugin_dir_url(trailingslashit(static::get_theme_folder_path()) . 'setup.php');
    }

    return self::$theme_folder_urls[$class];
  }

  // -----------------------------------------------------------------------
  // Data loading
  // -----------------------------------------------------------------------

  function get_the_wp_query($args)
  {
    return new \WP_Query($args);
  }

  function get_page_data()
  {
    $wp_query = $this->get_the_wp_query(array(
      'post__in' => array($this->id),
      'post_status' => Utils::get_viewable_post_statuses(),
      'post_type' => $this->post_type,
    ));

    $page = $wp_query->post;

    if ($page) {
      $this->title = $page->post_title;
      $this->content = $page->post_content;
      $this->author = get_the_author_meta('user_login', $page->post_author);
      $this->feature_image = get_the_post_thumbnail($page->ID);
      $this->page = $page;
    } else {
      $this->title = esc_html__('Not Found', 'enrove-folios');
      $this->content = '';
      $this->author = '';
      $this->feature_image = '';
      $this->page = null;
    }

    return $page;
  }

  /**
   * Apply core embed transforms to rendered page HTML.
   *
   * Folio page themes render blocks manually and bypass `the_content`,
   * so bare oEmbed URLs (for example Spotify links on their own line)
   * need explicit processing here. Also removes script and style elements;
   * the result is meant to be echoed through get_content_allowed_html().
   */
  protected function apply_embed_processing($content)
  {
    $content = (string) $content;
    if ($content === '') {
      return '';
    }

    global $wp_embed;
    if ($wp_embed instanceof \WP_Embed) {
      $content = $wp_embed->run_shortcode($content);
      $content = $wp_embed->autoembed($content);
    }

    // Script and style elements go whole, contents and all. The wp_kses() the
    // page template echoes this through removes their tags but would print
    // what sat between them as text: a Custom HTML block's inline script
    // would show on the page as code.
    $stripped = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $content);

    // null when PCRE gives up (its backtrack limit, on very large content).
    // The page is shown rather than lost; wp_kses() still removes the tags.
    return $stripped === null ? $content : $stripped;
  }

  /**
   * The markup a folio page body may print, for the wp_kses() every page.php
   * echoes get_content() through.
   *
   * The post allowlist, plus what rendering adds that core's save-time kses
   * never sees: oEmbed and cover-background iframes, the SVG icons of social
   * links and the image lightbox, the Search block's GET form, <source>, and
   * the srcset/sizes/decoding/fetchpriority core puts on a featured image.
   *
   * Deliberately absent: <script>, <style>, iframe srcdoc and every on*
   * handler. An embed that depends on its provider's script (X, Instagram,
   * TikTok) prints the provider's own fallback instead: the quoted post and
   * a link to it.
   *
   * @return array Allowed-HTML array for wp_kses().
   */
  public static function get_content_allowed_html(): array
  {
    static $allowed = null;

    if ($allowed !== null) {
      return $allowed;
    }

    $allowed = wp_kses_allowed_html('post');

    // Attributes every added element takes, the way _wp_add_global_attributes()
    // gives them to core's own post tags (that helper is private, so not called).
    $common = array(
      'class'       => true,
      'id'          => true,
      'style'       => true,
      'title'       => true,
      'role'        => true,
      'aria-hidden' => true,
      'aria-label'  => true,
      'data-*'      => true,
    );

    // oEmbed players (YouTube, Vimeo, Spotify, SoundCloud, WordPress post
    // embeds) and the cover block's embedded video background. No srcdoc and
    // no event handlers; kses already refuses a javascript: or data: src.
    $allowed['iframe'] = array_merge($common, array(
      'src'             => true,
      'name'            => true,
      'width'           => true,
      'height'          => true,
      'allow'           => true,
      'allowfullscreen' => true,
      'loading'         => true,
      'referrerpolicy'  => true,
      'sandbox'         => true,
      'security'        => true,
      'frameborder'     => true,
      'marginwidth'     => true,
      'marginheight'    => true,
      'scrolling'       => true,
    ));

    // get_the_post_thumbnail() and wp_filter_content_tags() markup.
    $allowed['img'] = array_merge(isset($allowed['img']) ? $allowed['img'] : array(), array(
      'srcset'        => true,
      'sizes'         => true,
      'decoding'      => true,
      'fetchpriority' => true,
    ));

    $allowed['source'] = array(
      'src'    => true,
      'srcset' => true,
      'sizes'  => true,
      'type'   => true,
      'media'  => true,
    );

    // Inline icons: social links, the image lightbox, navigation and search.
    $svg_paint = array(
      'fill'            => true,
      'fill-rule'       => true,
      'clip-rule'       => true,
      'stroke'          => true,
      'stroke-width'    => true,
      'stroke-linecap'  => true,
      'stroke-linejoin' => true,
      'opacity'         => true,
      'transform'       => true,
    );
    $allowed['svg'] = array_merge($common, $svg_paint, array(
      'xmlns'               => true,
      'version'             => true,
      'width'               => true,
      'height'              => true,
      'viewbox'             => true,
      'preserveaspectratio' => true,
      'focusable'           => true,
    ));
    $allowed['g'] = array_merge($common, $svg_paint);
    $allowed['path'] = array_merge($common, $svg_paint, array('d' => true));
    $allowed['circle'] = array_merge($common, $svg_paint, array('cx' => true, 'cy' => true, 'r' => true));
    $allowed['ellipse'] = array_merge($common, $svg_paint, array('cx' => true, 'cy' => true, 'rx' => true, 'ry' => true));
    $allowed['rect'] = array_merge($common, $svg_paint, array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true));
    $allowed['line'] = array_merge($common, $svg_paint, array('x1' => true, 'y1' => true, 'x2' => true, 'y2' => true));
    $allowed['polygon'] = array_merge($common, $svg_paint, array('points' => true));
    $allowed['polyline'] = array_merge($common, $svg_paint, array('points' => true));

    // The Search block: a GET form back to this site.
    $allowed['search'] = isset($allowed['search']) ? $allowed['search'] : $common;
    $allowed['form'] = array_merge($common, array(
      'action' => true,
      'method' => array('values' => array('get')),
    ));
    $allowed['input'] = array_merge($common, array(
      'type'        => array('values' => array('search', 'hidden', 'submit')),
      'name'        => true,
      'value'       => true,
      'placeholder' => true,
      'required'    => true,
      'minlength'   => true,
      'maxlength'   => true,
      'size'        => true,
    ));

    /**
     * Filters the markup a folio page body may print.
     *
     * @param array $allowed Allowed-HTML array for wp_kses().
     */
    $allowed = (array) apply_filters('enrove_folios_content_allowed_html', $allowed);

    return $allowed;
  }

  function get_pages_data($id)
  {
    $args = array(
      'post_type' => 'enrove_folio_page',
      'orderby' => 'menu_order',
      'order' => 'ASC',
      'post_status' => Utils::get_listed_page_statuses((int) $id),
      'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- folio_id meta is the only link from a page to its folio; the query is bounded to one folio's pages.
        array(
          'key' => 'folio_id',
          'value' => $id,
          'compare' => '=',
          'type' => 'NUMERIC',
        ),
      ),
    );

    $q = $this->get_the_wp_query($args);
    $this->pages = $q->posts;
  }

  // -----------------------------------------------------------------------
  // Folio page helpers
  //
  // Every Page subclass needs the same four things: its parent folio, where it
  // sits in the folio's page order, its neighbours, and an anchor name for a
  // heading. These lived as byte-identical copies in all five themes until the
  // copies drifted — enrove-proposal hardened two of them and the fix never
  // travelled. They are here so the next theme inherits the fixed versions.
  //
  // A theme is still free to override any of them; magazine reorders $pages in
  // get_data() before these ever read it.
  // -----------------------------------------------------------------------

  /**
   * Load the parent folio post into $this->folio.
   *
   * Page subclasses resolve $this->folio_id in their constructor via
   * resolve_page_folio_id(), then call this from get_data().
   *
   * @return \WP_Post|null
   */
  function get_folio_data()
  {
    $wp_query = $this->get_the_wp_query(array(
      'post__in' => array((int) $this->folio_id),
      'post_status' => Utils::get_viewable_post_statuses(),
      'post_type' => 'enrove_folio',
    ));

    $folio = $wp_query->post;

    // Direct fallback: WP_Query may miss the folio in some status-filtering
    // edge cases. Viewability is re-checked by hand because we are bypassing
    // the post_status arg that would otherwise have enforced it.
    if (!$folio && (int) $this->folio_id > 0) {
      $direct = get_post((int) $this->folio_id);
      if ($direct && $direct->post_type === 'enrove_folio' && Utils::can_current_request_view_post($direct)) {
        $folio = $direct;
      }
    }

    $this->folio = $folio;

    return $folio;
  }

  /**
   * The page list as an ordered, 0-indexed list.
   *
   * A theme is invited to reorder $this->pages in get_data() (enrove-magazine
   * does), and a reorder that filters rather than sorts leaves the original keys
   * behind. Position and key would then disagree, and prev/next — which step by
   * one from the current index — would walk to the wrong page or to nothing.
   * Normalising here means any array a theme hands back works.
   *
   * @return array
   */
  protected function get_ordered_pages()
  {
    return is_array($this->pages) ? array_values($this->pages) : array();
  }

  /**
   * This page's position in $this->pages, or -1 when it is not among them
   * (a preview's fabricated post, or a page whose folio_id went stale).
   *
   * @return int
   */
  function get_current_index()
  {
    foreach ($this->get_ordered_pages() as $index => $page) {
      if (isset($page->ID) && (int) $page->ID === (int) $this->id) {
        return $index;
      }
    }

    return -1;
  }

  /**
   * @return \WP_Post|null The page before this one, or null at the start.
   */
  function get_prev_page()
  {
    $pages = $this->get_ordered_pages();
    $index = $this->get_current_index();

    return $index > 0 ? $pages[$index - 1] : null;
  }

  /**
   * @return \WP_Post|null The page after this one, or null at the end.
   */
  function get_next_page()
  {
    $pages = $this->get_ordered_pages();
    $index = $this->get_current_index();

    return ($index > -1 && $index < count($pages) - 1) ? $pages[$index + 1] : null;
  }

  /**
   * Slugify a heading into an anchor name — lowercased, hyphenated.
   * Consumed by the "On this page" rails and the mobile nav.
   *
   * @param string $string
   * @return string
   */
  function to_anchor_name($string)
  {
    $dstr = preg_replace_callback('/([A-Z]+)/', function ($matches) {
      return '-' . strtolower($matches[0]);
    }, (string) $string);

    $dst = preg_replace_callback('/([\s]+)/', function ($matches) {
      return '-';
    }, (string) $dstr);

    return trim((string) preg_replace('/_{2,}/', '-', (string) $dst), '-');
  }

  /**
   * A heading's anchor: the author's own id when it has one, else a slug of
   * its text.
   *
   * @param \DOMElement $element
   * @return string
   */
  function get_html_id($element)
  {
    $id = $element->getAttribute('id');

    return $id ? $id : $this->to_anchor_name($element->textContent);
  }

  /**
   * Resolve navigation context with shared fallbacks.
   *
   * Themes can consume this context and still render fully custom nav markup.
   */
  protected function get_navigation_context($args = array())
  {
    $folio_id = isset($args['folio_id']) ? (int) $args['folio_id'] : $this->get_folio_id_for_customization();
    $current_page_id = isset($args['current_page_id'])
      ? (int) $args['current_page_id']
      : (($this->post_type === 'enrove_folio_page') ? (int) $this->id : 0);

    $pages = array();
    if (isset($args['pages']) && is_array($args['pages'])) {
      $pages = $args['pages'];
    } elseif (is_array($this->pages) && !empty($this->pages)) {
      $pages = $this->pages;
    } elseif ($folio_id > 0) {
      $this->get_pages_data($folio_id);
      $pages = is_array($this->pages) ? $this->pages : array();
    }

    $title = array_key_exists('title', $args) ? (string) $args['title'] : '';
    if ($title === '') {
      if ($this->post_type === 'enrove_folio') {
        $title = !empty($this->title) ? (string) $this->title : (string) $this->theme_name;
      } else {
        if (property_exists($this, 'folio') && isset($this->folio) && isset($this->folio->post_title)) {
          $title = (string) $this->folio->post_title;
        } elseif ($folio_id > 0) {
          $folio_post = get_post($folio_id);
          if ($folio_post && isset($folio_post->post_title)) {
            $title = (string) $folio_post->post_title;
          }
        }
      }
    }

    $title_url = array_key_exists('title_url', $args) ? (string) $args['title_url'] : '';
    if ($title_url === '' && $folio_id > 0 && Utils::is_folio_cover_enabled($folio_id)) {
      $title_url = (string) Utils::get_folio_permalink_by_id($folio_id);
    }

    return array(
      'folio_id' => $folio_id,
      'title' => $title,
      'title_url' => $title_url,
      'pages' => $pages,
      'current_page_id' => $current_page_id,
    );
  }

  /**
   * Resolve theme display metadata via Themes_Manager (single source of truth).
   * Falls back to the first registered theme if the stored ID is not found.
   */
  function get_theme_data()
  {
    $theme_meta_post_id = $this->get_folio_id_for_customization();
    if ($theme_meta_post_id <= 0) {
      $theme_meta_post_id = (int) $this->id;
    }

    $meta = get_post_meta($theme_meta_post_id);
    $theme_id = $meta['theme_id'][0] ?? '';
    $all_themes = Themes_Manager::get_all_themes();

    // Fall back to first available theme when stored ID is missing or unrecognised.
    if (!empty($theme_id) && isset($all_themes[$theme_id])) {
      $theme = $all_themes[$theme_id];
      $resolved_id = $theme_id;
    } else {
      reset($all_themes);
      $resolved_id = key($all_themes);
      $theme = current($all_themes);
    }

    // $theme may be false when the registry is empty (no themes registered yet).
    if ($theme) {
      $this->theme_id = $resolved_id;
      $this->theme_name = $theme['name'] ?? '';
      $this->theme_cover_url = $theme['cover_url'] ?? '';
      // A folio shows a logo only when its owner chose one. The theme's own
      // logo is the plugin's wordmark: it is for the theme picker's preview
      // (theme-picker-preview-template.php sets it there), never a cover.
      $this->theme_logo_url = '';
      $this->show_logo = true;

      $folio_id = $this->get_folio_id_for_customization();
      if ($folio_id > 0) {
        $chosen_cover_url = $this->get_chosen_cover_url($folio_id);
        if ($chosen_cover_url !== '') {
          $this->theme_cover_url = $chosen_cover_url;
        }

        $show_logo_meta = get_post_meta($folio_id, 'show_logo', true);
        $this->show_logo = !in_array((string) $show_logo_meta, array('0', 'false', 'off', 'no'), true);

        $custom_logo_id = (int) get_post_meta($folio_id, 'logo_id', true);
        if ($custom_logo_id > 0) {
          $custom_logo_url = wp_get_attachment_image_url($custom_logo_id, 'full');
          if (!empty($custom_logo_url)) {
            $this->theme_logo_url = $custom_logo_url;
          }
        }

        // Where the logo would go, for whoever is putting the folio together.
        if ($this->theme_logo_url === '' && !$this->is_print_mode && Placeholders::is_for_editing($folio_id)) {
          $this->theme_logo_url = Placeholders::get_logo_url();
        }
      }

      if (!$this->show_logo) {
        $this->theme_logo_url = '';
      }
    }
  }

  /** The folio's own Feature image, or '' when none is chosen or its file is gone. */
  protected function get_chosen_cover_url(int $folio_id): string
  {
    return $folio_id > 0 ? (string) get_the_post_thumbnail_url($folio_id, 'full') : '';
  }

  /**
   * The inline style that paints the cover's photo, the folio's own or else the
   * theme's, or '' when there is neither (see resolve_cover_url()). Pair it
   * with get_cover_fallback_class() on the same element, so an empty cover shows
   * a stand-in, not a blank pane.
   *
   * @return string Unescaped CSS; echo it through esc_attr().
   */
  protected function get_cover_background_style(): string
  {
    if ((string) $this->theme_cover_url === '') {
      return '';
    }

    return 'background-image: url(' . esc_url($this->theme_cover_url) . ')';
  }

  /**
   * ' g-folio__cover-fallback' when the cover has no photo, else ''. The class
   * is defined in assets/css/folio-contract.css.
   *
   * @return string With its leading space, for appending to a class list.
   */
  protected function get_cover_fallback_class(): string
  {
    return (string) $this->theme_cover_url === '' ? ' g-folio__cover-fallback' : '';
  }

  function get_data()
  {
    if ($this->is_preview_mode) { return; }
    $this->get_page_data();
    $this->get_pages_data($this->id);
    $this->get_theme_data();
    $this->copyright = '';

    $folio_id = $this->get_folio_id_for_customization();
    if ($folio_id > 0) {
      $this->copyright = trim((string) get_post_meta($folio_id, 'copyright', true));

      $show_byline = (string) get_post_meta($folio_id, 'show_byline', true);
      if ($show_byline === '0') {
        $this->author = '';
      } else {
        $byline_user_id = (int) get_post_meta($folio_id, 'byline', true);
        if ($byline_user_id <= 0) {
          $byline_user_id = (int) get_post_field('post_author', $folio_id);
        }

        if ($byline_user_id > 0) {
          $byline_user = get_userdata($byline_user_id);
          $this->author = $byline_user ? $byline_user->display_name : '';
        }
      }
    }
  }

  function display_theme()
  {
    $this->get_data();
    // Themes_Manager ensures the right class is used for the right post type.
    // No guard needed here — child classes control their own output.
    return true;
  }

  // -----------------------------------------------------------------------
  // Printing
  // -----------------------------------------------------------------------

  /**
   * This page's body, for a theme that does not write its own get_content().
   *
   * @return string Echo it through get_content_allowed_html().
   */
  function get_content()
  {
    return $this->apply_embed_processing(do_blocks((string) $this->content));
  }

  /**
   * The classes of the element around a theme's pages in the print document:
   * the same as the root of its page view, so its CSS applies and the font
   * contract holds (the last class ends in -page).
   *
   * @return string
   */
  public function get_print_root_class(): string
  {
    return 'g-folio__theme-page';
  }

  /**
   * A page's title and body, without its navigation. display_theme() calls this
   * for the screen, and display_print_page() for paper, with $is_print_mode set
   * so the theme can leave out a pager and add what a sheet of paper needs.
   */
  protected function display_article()
  {
    ?>
    <h1 class="g-folio__theme-page-title"><?php echo esc_html($this->title); ?></h1>
    <div class="g-folio__theme-page-content">
      <?php echo wp_kses($this->get_content(), static::get_content_allowed_html()); ?>
    </div>
    <?php
  }

  /**
   * The button a reader saves the folio from, on a folio whose editor turned it
   * on (the show_pdf_link meta). Prints nothing otherwise, in the theme picker's
   * preview, and on paper.
   *
   * Every theme puts this in its contents pane, on the cover and on every page.
   * Public, as a navigation pane is a function that is handed the theme.
   *
   * @param string $class Extra classes.
   */
  public function display_pdf_button(string $class = ''): void
  {
    $folio_id = (int) $this->get_folio_id_for_customization();
    if ($this->is_preview_mode || $this->is_print_mode || $folio_id <= 0) {
      return;
    }
    if ((string) get_post_meta($folio_id, 'show_pdf_link', true) !== '1') {
      return;
    }

    $url = Utils::get_folio_print_url($folio_id);
    if ($url === '') {
      return;
    }
    ?>
    <a class="<?php echo esc_attr(trim('g-folio__pdf-button ' . $class)); ?>" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Save as PDF', 'enrove-folios'); ?></a>
    <?php
  }

  /**
   * Render one page of a folio into the print document. One theme object renders
   * them all, so it is pointed at each page in turn.
   *
   * @param \WP_Post $page
   * @param int      $folio_id
   */
  public function display_print_page(\WP_Post $page, int $folio_id): void
  {
    $this->is_print_mode = true;
    $this->post_type = 'enrove_folio_page';
    $this->id = (int) $page->ID;
    $this->folio_id = $folio_id;

    $this->get_data();
    $this->display_article();
  }
}
