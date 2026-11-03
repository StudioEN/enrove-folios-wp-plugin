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
 * Opened from Settings → Fonts and from the folio editor, under its font
 * pickers, so it is its own class rather than part of either page. In the
 * editor it is printed in the admin footer, outside the folio's form, whose
 * fields it would otherwise join. Administrators only:
 * a family is site-wide, and adding one downloads files.
 *
 * Google Fonts is two screens in one frame (the dialog-screens pattern): find
 * a family in the index the plugin ships, then choose its styles and add it.
 * Finding sends nothing anywhere. Add sends one request to this site, which
 * checks the family and styles against the same index (Google_Fonts_Index),
 * downloads it through Font_Library, and only then keeps it: a family whose
 * download fails is taken off the list again, so nothing half-added is ever
 * offered to folios.
 *
 * Upload files is one screen in the first one's place: a name, a kind, one
 * file per style and a licence confirmation. The server checks the name
 * before it writes a file, and the files by their contents, not their names.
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
    add_action('wp_ajax_enrove_font_add_upload', array($this, 'ajax_add_upload'));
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

    $this->send_added($key, $source, $context);
  }

  /**
   * Add an uploaded family: check it, store its files, keep it.
   *
   * The licence is the site owner's: the plugin cannot check one, so it asks
   * for the confirmation and refuses without it.
   */
  public function ajax_add_upload()
  {
    // A request over post_max_size arrives with no fields at all, the nonce
    // among them, so ask without dying, and say why rather than "expired".
    if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
      $limit = wp_convert_hr_to_bytes((string) ini_get('post_max_size'));
      $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
      wp_send_json_error(array('message' => $limit > 0 && $length > $limit
        ? sprintf(
          /* translators: %s: the most this server accepts in one request, such as 8 MB. */
          __('These files come to more than this server accepts at once (%s). Add fewer styles now, and the rest as a second family or after raising post_max_size.', 'enrove-folios'),
          size_format($limit)
        )
        : __('This page has expired. Reload it and try again.', 'enrove-folios')), 403);
    }

    if (!static::can_add()) {
      wp_send_json_error(array('message' => __('You do not have permission to add fonts.', 'enrove-folios')), 403);
    }

    $label = isset($_POST['family']) ? trim(sanitize_text_field(wp_unslash($_POST['family']))) : '';
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash($_POST['category'])) : '';
    $licensed = isset($_POST['licence']) && sanitize_key(wp_unslash($_POST['licence'])) === '1';
    $switch = isset($_POST['switch_source']) && sanitize_key(wp_unslash($_POST['switch_source'])) === '1';
    $context = isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '';
    $faces = isset($_POST['faces']) && is_array($_POST['faces'])
      ? array_map('sanitize_text_field', wp_unslash($_POST['faces']))
      : array();

    if ($label === '') {
      wp_send_json_error(array('message' => __('Give the family a name.', 'enrove-folios')), 400);
    }

    if (!$licensed) {
      wp_send_json_error(array('message' => __('Confirm that you have a licence to use this typeface on a website.', 'enrove-folios')), 400);
    }

    // Text fields as they are for a real upload: names, types, sizes, error
    // codes and the temporary path. Not unslashed, which would take the
    // backslashes out of a Windows temporary path. Font_Library::store_upload()
    // checks the files themselves.
    $files = static::split_files(isset($_FILES['files']['name']) && is_array($_FILES['files']['name']) ? map_deep($_FILES['files'], 'sanitize_text_field') : array());
    if (empty($files) || count($files) !== count($faces)) {
      wp_send_json_error(array('message' => __('Choose a font file for each style.', 'enrove-folios')), 400);
    }

    // One file per style, each a style that exists.
    $by_face = array();
    foreach (array_values($faces) as $i => $face) {
      if (!preg_match(Added_Fonts::STYLE_PATTERN, $face)) {
        wp_send_json_error(array('message' => __('Set the style of every file.', 'enrove-folios')), 400);
      }
      if (isset($by_face[$face])) {
        wp_send_json_error(array('message' => __('Two files are set to the same style. Each style needs a file of its own.', 'enrove-folios')), 400);
      }
      $by_face[$face] = $files[$i];
    }

    $source = Font_Library::source();
    if ($source === Font_Library::SOURCE_SYSTEM && !$switch) {
      wp_send_json_error(array('message' => __('Folios use system fonts. Choose Switch and add to use this font.', 'enrove-folios')), 409);
    }

    $fields = array(
      'label' => $label,
      'source' => Added_Fonts::SOURCE_UPLOAD,
      'category' => $category,
      'styles' => array_keys($by_face),
    );

    // Checked before a file is written, so a name that is taken costs none.
    $entry = Added_Fonts::prepare($fields);
    if (is_wp_error($entry)) {
      wp_send_json_error(array('message' => $entry->get_error_message()), 409);
    }

    $family = Added_Fonts::family($entry);
    $error = Font_Library::store_upload($family, Added_Fonts::css_name($entry), $by_face);
    if ($error !== '') {
      wp_send_json_error(array('message' => sprintf(
        /* translators: %s: why storing the files failed, a full sentence. */
        __('%s Nothing was added.', 'enrove-folios'),
        $error
      )), 400);
    }

    $key = Added_Fonts::add($fields);
    if (is_wp_error($key)) {
      Font_Library::remove_family($family);
      wp_send_json_error(array('message' => $key->get_error_message()), 409);
    }

    $this->send_added($key, $source, $context);
  }

  /**
   * A multiple file input's entry in $_FILES (each key an array) as one
   * array per file in $_FILES' single-file shape, in the order chosen.
   *
   * @param array $sent e.g. $_FILES['files'].
   * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>
   */
  private static function split_files(array $sent): array
  {
    if (!isset($sent['name']) || !is_array($sent['name'])) {
      return array();
    }

    $files = array();
    foreach (array_keys($sent['name']) as $i) {
      $files[] = array(
        'name' => (string) ($sent['name'][$i] ?? ''),
        'type' => (string) ($sent['type'][$i] ?? ''),
        'tmp_name' => (string) ($sent['tmp_name'][$i] ?? ''),
        'error' => (int) ($sent['error'][$i] ?? UPLOAD_ERR_NO_FILE),
        'size' => (int) ($sent['size'][$i] ?? 0),
      );
    }

    return $files;
  }

  /**
   * Report a family added, the same way for either source.
   *
   * @param string $key     The new entry's key.
   * @param string $source  The font source before it was added.
   * @param string $context Where the dialog was opened.
   */
  private function send_added(string $key, string $source, string $context)
  {
    $entry = Added_Fonts::get($key);

    // Adding a font is choosing web fonts, as Download Fonts is: over "not
    // asked yet" without a word, over system fonts only because the button
    // said so.
    $switched = $source !== Font_Library::SOURCE_GOOGLE;
    if ($switched) {
      Font_Library::set_source(Font_Library::SOURCE_GOOGLE);
    }

    // In the folio editor the pickers are beside the dialog, so the message
    // names them; on Settings it says where they are.
    if ($context === self::CONTEXT_FOLIO) {
      $message = $source === Font_Library::SOURCE_SYSTEM
        ? sprintf(
          /* translators: %s: font family name. */
          __('%s added, and folios now use web fonts. Choose it under Primary font or Secondary font.', 'enrove-folios'),
          $entry['label']
        )
        : sprintf(
          /* translators: %s: font family name. */
          __('%s added. Choose it under Primary font or Secondary font.', 'enrove-folios'),
          $entry['label']
        );
    } else {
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
    }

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
   * Names an upload cannot take: everything in the picker, and every family
   * a theme loads by default, as two sets of files under one name would mix
   * (Added_Fonts::name_in_use()). The server holds to the same rule; this
   * only lets the dialog say so before the files are sent.
   *
   * @return string[] Lowercased.
   */
  private static function reserved_names(): array
  {
    $names = static::taken_names();

    foreach (Font_Library::families() as $family) {
      $names[] = strtolower(str_replace('+', ' ', (string) strtok($family, ':')));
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
      'reserved' => static::reserved_names(),
      'maxFileBytes' => static::max_file_bytes(),
      // The whole request, files and fields: past it PHP drops everything.
      'maxRequestBytes' => (int) wp_convert_hr_to_bytes((string) ini_get('post_max_size')),
      'i18n' => array(
        'addedGroup' => __('Added fonts', 'enrove-folios'),
        /* translators: 1: file name, 2: its size, such as 48 KB. */
        'fileLabel' => __('%1$s, %2$s', 'enrove-folios'),
        /* translators: %s: file name. */
        'styleOf' => __('Style of %s', 'enrove-folios'),
        /* translators: %s: file name. */
        'removeFile' => __('Remove %s', 'enrove-folios'),
        'upright' => __('Upright', 'enrove-folios'),
        'italic' => __('Italic', 'enrove-folios'),
        /* translators: %s: weight name, such as Bold. */
        'italicStyle' => __('%s Italic', 'enrove-folios'),
        'notFont' => __('Not a WOFF2, WOFF, TTF or OTF font.', 'enrove-folios'),
        /* translators: %s: largest size allowed, such as 10 MB. */
        'tooBig' => __('Larger than %s.', 'enrove-folios'),
        'sameStyle' => __('Another file has this style.', 'enrove-folios'),
        'needName' => __('Give the family a name.', 'enrove-folios'),
        /* translators: %s: font family name. */
        'nameTaken' => __('%s is already available to folios.', 'enrove-folios'),
        'needFiles' => __('Choose a font file for each style.', 'enrove-folios'),
        'fixFiles' => __('Fix or remove the files marked below.', 'enrove-folios'),
        'needLicence' => __('Confirm that you have a licence to use this typeface on a website.', 'enrove-folios'),
        /* translators: %s: the most this server accepts in one request, such as 8 MB. */
        'tooMuch' => __('These files come to more than this server accepts at once (%s). Add fewer styles now, and the rest after raising post_max_size.', 'enrove-folios'),
        /* translators: %s: number of files. */
        'tooMany' => __('At most %s files: one for each style.', 'enrove-folios'),
        'uploading' => __('Uploading…', 'enrove-folios'),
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

    <?php // Over both first screens, so choosing where the font comes from moves nothing; the search hides while Upload is chosen. ?>
    <div class="g-font-add__controls" data-enrove-font-controls>
      <div class="g-import__types" role="radiogroup" aria-label="<?php esc_attr_e('Where the font comes from', 'enrove-folios'); ?>">
        <label class="g-import__type">
          <input type="radio" name="g_font_source" value="google" checked data-enrove-font-source />
          <span><?php esc_html_e('Google Fonts', 'enrove-folios'); ?></span>
        </label>
        <label class="g-import__type">
          <input type="radio" name="g_font_source" value="upload" data-enrove-font-source />
          <span><?php esc_html_e('Upload files', 'enrove-folios'); ?></span>
        </label>
      </div>
      <label for="g-font-search" class="screen-reader-text"><?php esc_html_e('Search Google Fonts', 'enrove-folios'); ?></label>
      <input type="search" id="g-font-search" class="g-font-add__search"
        role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="g-font-results"
        autocomplete="off" spellcheck="false"
        placeholder="<?php esc_attr_e('Search Google Fonts', 'enrove-folios'); ?>" data-enrove-font-search />
    </div>

    <div class="g-dialog-screen g-font-add__screen" data-enrove-font-find>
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

    <div class="g-dialog-screen g-font-add__screen" data-enrove-font-upload hidden>
      <div class="g-font-add__body g-font-add__form">
        <?php static::render_switch_notice(); ?>
        <div class="g-font-add__fields">
          <div class="g-font-add__field">
            <label for="g-font-upload-name" class="g-font-add__label"><?php esc_html_e('Family name', 'enrove-folios'); ?></label>
            <input type="text" id="g-font-upload-name" class="g-font-add__input" autocomplete="off" spellcheck="false" maxlength="60" data-enrove-font-upload-name />
          </div>
          <div class="g-font-add__field">
            <label for="g-font-upload-category" class="g-font-add__label"><?php esc_html_e('Kind', 'enrove-folios'); ?></label>
            <select id="g-font-upload-category" class="g-font-add__input" data-enrove-font-upload-category>
              <option value="sans-serif"><?php esc_html_e('Sans serif', 'enrove-folios'); ?></option>
              <option value="serif"><?php esc_html_e('Serif', 'enrove-folios'); ?></option>
              <option value="display"><?php esc_html_e('Display', 'enrove-folios'); ?></option>
              <option value="handwriting"><?php esc_html_e('Handwriting', 'enrove-folios'); ?></option>
              <option value="monospace"><?php esc_html_e('Monospace', 'enrove-folios'); ?></option>
            </select>
          </div>
        </div>
        <div class="g-font-add__drop" data-enrove-font-drop>
          <input type="file" id="g-font-upload-files" class="g-font-add__file-input" multiple
            accept=".woff2,.woff,.ttf,.otf,font/woff2,font/woff,font/ttf,font/otf" data-enrove-font-files />
          <label for="g-font-upload-files" class="button button-secondary"><?php esc_html_e('Choose files', 'enrove-folios'); ?></label>
          <span class="g-font-add__drop-hint">
            <?php
            echo esc_html(sprintf(
              /* translators: %s: largest file size allowed, such as 10 MB. */
              __('or drop them here. WOFF2, WOFF, TTF or OTF, one file for each style, up to %s each.', 'enrove-folios'),
              size_format(static::max_file_bytes())
            ));
            ?>
          </span>
        </div>
        <ul class="g-font-add__files" data-enrove-font-file-list></ul>
        <label class="g-font-add__licence">
          <input type="checkbox" data-enrove-font-licence />
          <span><?php esc_html_e('I have a licence to use this typeface on a website, and in PDFs made from it. Enrove Folios does not check font licences.', 'enrove-folios'); ?></span>
        </label>
      </div>
      <div class="g-theme-details__footer g-font-add__footer">
        <p class="g-font-add__status" role="status" aria-live="polite" data-enrove-font-upload-status></p>
        <button type="button" class="button button-secondary" data-enrove-font-close><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
        <button type="button" class="button button-primary" data-enrove-font-upload-submit><?php echo esc_html(static::add_label()); ?></button>
      </div>
    </div>

    <div class="g-dialog-screen g-font-add__screen" data-enrove-font-styles hidden>
      <div class="g-font-add__body g-font-add__styles-body">
        <p class="g-font-add__meta" data-enrove-font-meta></p>
        <?php static::render_switch_notice(); ?>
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
        <button type="button" class="button button-primary" data-enrove-font-submit><?php echo esc_html(static::add_label()); ?></button>
      </div>
    </div>
  </div>
</div>
<?php
  }

  /**
   * On a site set to system fonts, what adding a font changes. First on each
   * screen it appears on, so it is never below a long list of styles or
   * files: it is the one thing there that changes a setting.
   */
  private static function render_switch_notice()
  {
    if (Font_Library::source() !== Font_Library::SOURCE_SYSTEM) {
      return;
    }
    ?>
        <div class="g-dialog-confirm__notice g-font-add__switch">
          <p><?php esc_html_e('Folios use system fonts at the moment. Adding this font switches them to web fonts: the fonts you add, and their themes’ own fonts where those are downloaded.', 'enrove-folios'); ?></p>
        </div>
<?php
  }

  /**
   * The add button's label, which says when it also switches the source.
   *
   * @return string
   */
  private static function add_label(): string
  {
    return Font_Library::source() === Font_Library::SOURCE_SYSTEM ? __('Switch and add', 'enrove-folios') : __('Add font', 'enrove-folios');
  }

  /**
   * The most one uploaded file may be: the plugin's limit, or the server's
   * if that is lower.
   *
   * @return int Bytes.
   */
  public static function max_file_bytes(): int
  {
    return (int) min(Font_Library::UPLOAD_MAX_BYTES, wp_max_upload_size());
  }
}
