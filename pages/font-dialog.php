<?php
namespace Enrove\Pages;

use Enrove\Themes\Added_Fonts;
use Enrove\Themes\Font_Library;
use Enrove\Themes\Google_Fonts_Index;
use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The Add a font dialog, and the request that adds a Google Fonts family.
 *
 * Opened from Settings → Fonts, and (from 0.8) from a folio's font pickers,
 * so it is its own class rather than part of either page. Administrators only:
 * a family is site-wide, and adding one downloads files.
 *
 * Two screens in one frame (the dialog-screens pattern): find a family in the
 * index the plugin ships, then choose its styles and add it. Finding sends
 * nothing anywhere. Add sends one request to this site, which checks the
 * family and styles against the same index (Google_Fonts_Index), downloads it
 * through Font_Library, and only then keeps it: a family whose download fails
 * is taken off the list again, so nothing half-added is ever offered to
 * folios.
 *
 * @since 0.8.0
 */
class Font_Dialog
{
  const NONCE = 'enrove_add_font';

  /** Where the dialog was opened from, which decides how success is shown. */
  const CONTEXT_SETTINGS = 'settings';
  const CONTEXT_FOLIO = 'folio';

  private static $instance = null;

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
    }

    return self::$instance;
  }

  private function __construct()
  {
    add_action('wp_ajax_enrove_font_add_google', array($this, 'ajax_add_google'));
  }

  /**
   * Whether the current user may add fonts.
   *
   * @return bool
   */
  public static function can_add(): bool
  {
    return current_user_can('manage_options');
  }

  // ── Request ────────────────────────────────────────────────────────────

  /**
   * Add a Google Fonts family: check it, download it, keep it.
   */
  public function ajax_add_google()
  {
    check_ajax_referer(self::NONCE, 'nonce');

    if (!static::can_add()) {
      wp_send_json_error(array('message' => __('You do not have permission to add fonts.', 'enrove-folios')), 403);
    }

    $name = isset($_POST['family']) ? sanitize_text_field(wp_unslash($_POST['family'])) : '';
    $requested = isset($_POST['styles']) && is_array($_POST['styles'])
      ? array_map('sanitize_text_field', wp_unslash($_POST['styles']))
      : array();
    $switch = isset($_POST['switch_source']) && sanitize_key(wp_unslash($_POST['switch_source'])) === '1';
    $context = isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '';

    $family = Google_Fonts_Index::find($name);
    if ($family === null) {
      wp_send_json_error(array('message' => sprintf(
        /* translators: %s: font family name as typed. */
        __('No Google Fonts family is called %s.', 'enrove-folios'),
        $name
      )), 400);
    }

    // Only styles the family has, in the index's own spelling.
    $styles = array_values(array_intersect($family['styles'], $requested));
    if (empty($styles)) {
      wp_send_json_error(array('message' => sprintf(
        /* translators: %s: font family name. */
        __('Choose at least one style of %s.', 'enrove-folios'),
        $family['name']
      )), 400);
    }

    // The dialog asks before switching an administrator's choice of system
    // fonts (it says so on the Add button); a request that did not ask is
    // refused rather than switched behind their back.
    $source = Font_Library::source();
    if ($source === Font_Library::SOURCE_SYSTEM && !$switch) {
      wp_send_json_error(array('message' => __('Folios use system fonts. Choose Switch and add to use this font.', 'enrove-folios')), 409);
    }

    $key = Added_Fonts::add(array(
      'label' => $family['name'],
      'source' => Added_Fonts::SOURCE_GOOGLE,
      'category' => $family['category'],
      'styles' => $styles,
    ));
    if (is_wp_error($key)) {
      wp_send_json_error(array('message' => $key->get_error_message()), 409);
    }

    $entry = Added_Fonts::get($key);
    $error = Font_Library::download_family(Added_Fonts::family($entry));
    if ($error !== '') {
      Added_Fonts::remove($key);
      wp_send_json_error(array('message' => sprintf(
        /* translators: %s: why the download failed, a full sentence. */
        __('%s Nothing was added.', 'enrove-folios'),
        $error
      )), 502);
    }

    // Adding a Google family is choosing Google's fonts, as Download Fonts
    // is: over "not asked yet" without a word, over system fonts only
    // because the button said so.
    $switched = $source !== Font_Library::SOURCE_GOOGLE;
    if ($switched) {
      Font_Library::set_source(Font_Library::SOURCE_GOOGLE);
    }

    $message = $source === Font_Library::SOURCE_SYSTEM
      ? sprintf(
        /* translators: %s: font family name. */
        __('%s added, and folios now use web fonts. Choose it as a folio’s primary or secondary font.', 'enrove-folios'),
        $entry['label']
      )
      : sprintf(
        /* translators: %s: font family name. */
        __('%s added. Choose it as a folio’s primary or secondary font.', 'enrove-folios'),
        $entry['label']
      );

    // Settings reloads to list the font, so its message waits for the next
    // page; the folio editor shows it at once.
    if ($context === self::CONTEXT_SETTINGS) {
      $plugin = \Enrove\Plugin::instance();
      if (isset($plugin->settings) && $plugin->settings instanceof Settings) {
        $plugin->settings->set_tab_notice('success', $message);
      }
    }

    $font = Added_Fonts::fonts()[$key];

    wp_send_json_success(array(
      'key' => $key,
      'label' => $font['label'],
      'cssStack' => $font['css_stack'],
      'message' => $message,
      'switched' => $switched,
    ));
  }

  // ── Screen ─────────────────────────────────────────────────────────────

  /**
   * Names the dialog shows as already available: everything in the font
   * picker. A Google family a theme only uses by default is not here, as
   * adding it is how it reaches other themes (Added_Fonts::name_in_use()).
   *
   * @return string[] Lowercased.
   */
  private static function taken_names(): array
  {
    $names = array();

    foreach (Utils::get_builtin_primary_fonts() as $font) {
      $names[] = strtolower((string) $font['label']);
    }
    foreach (Added_Fonts::all() as $entry) {
      $names[] = strtolower(Added_Fonts::css_name($entry));
    }

    return array_values(array_unique($names));
  }

  /**
   * Config for assets/js/enrove-fonts.js.
   *
   * @param string $context CONTEXT_SETTINGS or CONTEXT_FOLIO.
   * @return array
   */
  public static function script_settings(string $context): array
  {
    return array(
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce(self::NONCE),
      'indexUrl' => Google_Fonts_Index::url(),
      'context' => $context === self::CONTEXT_FOLIO ? self::CONTEXT_FOLIO : self::CONTEXT_SETTINGS,
      'systemFonts' => Font_Library::source() === Font_Library::SOURCE_SYSTEM,
      'taken' => static::taken_names(),
      'i18n' => array(
        'titleFind' => __('Add a font', 'enrove-folios'),
        /* translators: %s: font family name. */
        'titleStyles' => __('Add %s', 'enrove-folios'),
        'hint' => __('Type a family name, such as Lora or Work Sans.', 'enrove-folios'),
        /* translators: %s: what was typed. */
        'noMatch' => __('No Google Fonts family matches “%s”.', 'enrove-folios'),
        /* translators: %s: number of font families. */
        'count' => __('%s Google Fonts families. Nothing is fetched until you add one.', 'enrove-folios'),
        'loading' => __('Loading the list of families…', 'enrove-folios'),
        'loadFailed' => __('The list of families could not be loaded. Reload the page and try again.', 'enrove-folios'),
        'taken' => __('Already available', 'enrove-folios'),
        /* translators: %s: number of styles. */
        'styleCount' => __('%s styles', 'enrove-folios'),
        'oneStyle' => __('1 style', 'enrove-folios'),
        /* translators: 1: font category, such as Serif, 2: number of styles, such as 4 styles. */
        'meta' => __('%1$s · %2$s', 'enrove-folios'),
        'categories' => array(
          'sans-serif' => __('Sans serif', 'enrove-folios'),
          'serif' => __('Serif', 'enrove-folios'),
          'display' => __('Display', 'enrove-folios'),
          'handwriting' => __('Handwriting', 'enrove-folios'),
          'monospace' => __('Monospace', 'enrove-folios'),
        ),
        'weights' => array(
          '100' => __('Thin', 'enrove-folios'),
          '200' => __('Extra Light', 'enrove-folios'),
          '300' => __('Light', 'enrove-folios'),
          '400' => __('Regular', 'enrove-folios'),
          '500' => __('Medium', 'enrove-folios'),
          '600' => __('Semibold', 'enrove-folios'),
          '700' => __('Bold', 'enrove-folios'),
          '800' => __('Extra Bold', 'enrove-folios'),
          '900' => __('Black', 'enrove-folios'),
        ),
        'add' => __('Add font', 'enrove-folios'),
        'switchAndAdd' => __('Switch and add', 'enrove-folios'),
        'adding' => __('Downloading…', 'enrove-folios'),
        'noStyle' => __('Choose at least one style.', 'enrove-folios'),
        'network' => __('The request did not reach your site. Check your connection and try again.', 'enrove-folios'),
        'expired' => __('This page has expired. Reload it and try again.', 'enrove-folios'),
      ),
    );
  }

  /**
   * The dialog. Printed by the page that offers it, for administrators only.
   */
  public static function render()
  {
    if (!static::can_add()) {
      return;
    }
    ?>
<div id="g-font-modal" class="g-theme-details g-font-add" role="dialog" aria-modal="true"
  aria-labelledby="g-font-title" data-enrove-font hidden>
  <div class="g-theme-details__backdrop" data-enrove-font-close></div>
  <div class="g-theme-details__dialog g-font-add__dialog" tabindex="-1">
    <div class="g-theme-details__header">
      <h2 id="g-font-title" class="g-theme-details__title" data-enrove-font-title><?php esc_html_e('Add a font', 'enrove-folios'); ?></h2>
      <button type="button" class="g-theme-details__close" data-enrove-font-close
        aria-label="<?php esc_attr_e('Close', 'enrove-folios'); ?>">
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
          <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
        </svg>
      </button>
    </div>

    <div class="g-dialog-screen g-font-add__screen" data-enrove-font-find>
      <div class="g-font-add__controls">
        <label for="g-font-search" class="screen-reader-text"><?php esc_html_e('Search Google Fonts', 'enrove-folios'); ?></label>
        <input type="search" id="g-font-search" class="g-font-add__search"
          role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="g-font-results"
          autocomplete="off" spellcheck="false"
          placeholder="<?php esc_attr_e('Search Google Fonts', 'enrove-folios'); ?>" data-enrove-font-search />
      </div>
      <div class="g-font-add__body">
        <ul id="g-font-results" class="g-font-add__results" role="listbox"
          aria-label="<?php esc_attr_e('Google Fonts families', 'enrove-folios'); ?>" data-enrove-font-results></ul>
        <p class="g-font-add__empty" data-enrove-font-empty><?php esc_html_e('Type a family name, such as Lora or Work Sans.', 'enrove-folios'); ?></p>
      </div>
      <div class="g-theme-details__footer g-font-add__footer">
        <p class="g-font-add__status" data-enrove-font-count></p>
        <button type="button" class="button button-secondary" data-enrove-font-close><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
      </div>
    </div>

    <div class="g-dialog-screen g-font-add__screen" data-enrove-font-styles hidden>
      <div class="g-font-add__body g-font-add__styles-body">
        <p class="g-font-add__meta" data-enrove-font-meta></p>
        <?php if (Font_Library::source() === Font_Library::SOURCE_SYSTEM): // First: the one thing here that changes a setting stays above a long list of styles. ?>
        <div class="g-dialog-confirm__notice g-font-add__switch">
          <p><?php esc_html_e('Folios use system fonts at the moment. Adding this font switches them to web fonts: the fonts you add, and their themes’ own fonts where those are downloaded.', 'enrove-folios'); ?></p>
        </div>
        <?php endif; ?>
        <fieldset class="g-font-add__group" data-enrove-font-group="upright">
          <legend class="g-font-add__legend"><?php esc_html_e('Upright', 'enrove-folios'); ?></legend>
          <div class="g-font-add__styles" data-enrove-font-list="upright"></div>
        </fieldset>
        <fieldset class="g-font-add__group" data-enrove-font-group="italic">
          <legend class="g-font-add__legend"><?php esc_html_e('Italic', 'enrove-folios'); ?></legend>
          <div class="g-font-add__styles" data-enrove-font-list="italic"></div>
        </fieldset>
        <p class="g-font-add__note">
          <?php esc_html_e('Regular and Bold are what most themes set their text in, so they start ticked. Each style you add is downloaded to your site once, and by readers whose folios use it.', 'enrove-folios'); ?>
        </p>
      </div>
      <div class="g-theme-details__footer g-font-add__footer">
        <p class="g-font-add__status" role="status" aria-live="polite" data-enrove-font-status></p>
        <button type="button" class="button button-secondary" data-enrove-font-back><?php esc_html_e('Back', 'enrove-folios'); ?></button>
        <button type="button" class="button button-primary" data-enrove-font-submit><?php echo esc_html(Font_Library::source() === Font_Library::SOURCE_SYSTEM ? __('Switch and add', 'enrove-folios') : __('Add font', 'enrove-folios')); ?></button>
      </div>
    </div>
  </div>
</div>
<?php
  }
}
