<?php
namespace Enrove\Themes;

use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The typefaces an administrator has added to this site, on top of the fixed
 * list in Utils::get_supported_primary_fonts().
 *
 * Two sources, one list: a Google Fonts family the administrator named, which
 * Font_Library downloads like any other, and a family uploaded as files,
 * which lives in its own folder (Font_Library::uploaded_dir()) because Remove
 * Fonts deletes the downloads without asking and nothing can fetch an upload
 * back. Either way an entry reaches folios in the built-in fonts' shape
 * (label, css_stack, google_family), under a key a folio stores in its
 * `header_font` / `body_font` meta, so Font_Loader and the font pickers need
 * no second path.
 *
 * Removing an entry leaves the folios that chose it alone: their key no
 * longer names a font, so Utils::normalize_primary_font_key() drops it and
 * they take their theme's font, and adding the family back restores them.
 *
 * What an entry stores, and nothing derived from it:
 *
 *   key       'google-space-grotesk' / 'upload-acme-sans'. Never changes.
 *   label     The family's name as people write it ('Space Grotesk', 'Söhne').
 *   source    'google' or 'upload'.
 *   category  'sans-serif', 'serif', 'monospace', 'display' or 'handwriting',
 *             which picks the system stack behind it.
 *   styles    The faces it has: '400', '700', '400i'…
 *   added     When it was added (Unix time).
 *
 * @since 0.8.0
 */
class Added_Fonts
{
  const OPTION = 'enrove_added_fonts';

  const SOURCE_GOOGLE = 'google';
  const SOURCE_UPLOAD = 'upload';

  /** Google's categories, and the generic family each ends its stack with. */
  const CATEGORIES = array(
    'sans-serif' => 'sans-serif',
    'serif' => 'serif',
    'monospace' => 'monospace',
    'display' => 'sans-serif',
    'handwriting' => 'cursive',
  );

  /** A face: a weight from 100 to 900, and `i` for italic. */
  const STYLE_PATTERN = '/^[1-9]00i?$/';

  /**
   * The name a stack may carry: what Font_Loader::sanitize_css_stack() lets
   * through in quotes, so no added family is silently dropped from its stack.
   */
  const CSS_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,62}$/';

  /** @var array<string, array>|null Normalised entries, per request. */
  private static $cache = null;

  // ── Reading ────────────────────────────────────────────────────────────

  /**
   * Every added family, oldest first.
   *
   * @return array<string, array> Key => entry.
   */
  public static function all(): array
  {
    if (static::$cache !== null) {
      return static::$cache;
    }

    $stored = get_option(self::OPTION, array());
    $entries = array();

    foreach (is_array($stored) ? $stored : array() as $raw) {
      $entry = static::normalize($raw);
      if ($entry !== null && !isset($entries[$entry['key']])) {
        $entries[$entry['key']] = $entry;
      }
    }

    static::$cache = $entries;

    return $entries;
  }

  /**
   * @param string $key
   * @return array|null The entry, or null when nothing has that key.
   */
  public static function get(string $key): ?array
  {
    $entries = static::all();

    return $entries[$key] ?? null;
  }

  /**
   * Every added family in the built-in fonts' shape, for
   * Utils::get_supported_primary_fonts().
   *
   * @return array<string, array{label: string, css_stack: string, google_family: string, source: string}>
   */
  public static function fonts(): array
  {
    $fonts = array();

    foreach (static::all() as $key => $entry) {
      $fonts[$key] = array(
        'label' => $entry['label'],
        'css_stack' => static::css_stack($entry),
        'google_family' => static::family($entry),
        'source' => $entry['source'],
      );
    }

    return $fonts;
  }

  // ── Deriving ───────────────────────────────────────────────────────────

  /**
   * The fragment Font_Library knows a family by: a css2 `family=` value for
   * Google ('Space+Grotesk:wght@400;700', 'Lora:ital,wght@0,400;1,400'), or
   * Font_Library::UPLOAD_PREFIX and the slug for an upload ('upload:acme-sans').
   *
   * @param array $entry Normalised entry.
   * @return string
   */
  public static function family(array $entry): string
  {
    if ($entry['source'] === self::SOURCE_UPLOAD) {
      return Font_Library::UPLOAD_PREFIX . static::slug_of($entry['key']);
    }

    $name = str_replace(' ', '+', $entry['label']);
    $has_italic = false;
    foreach ($entry['styles'] as $style) {
      $has_italic = $has_italic || substr($style, -1) === 'i';
    }

    // normalize() sorted the styles uprights first, each by weight, which is
    // the order the API insists on.
    $tuples = array();
    foreach ($entry['styles'] as $style) {
      $weight = rtrim($style, 'i');
      $tuples[] = $has_italic ? (substr($style, -1) === 'i' ? '1,' : '0,') . $weight : $weight;
    }

    return $name . ':' . ($has_italic ? 'ital,wght@' : 'wght@') . implode(';', $tuples);
  }

  /**
   * The name the family goes by in CSS. Google's own name for a Google
   * family; for an upload, the label with its accents and anything else a
   * stack cannot carry taken out ('Söhne' → 'Sohne'), since the plugin writes
   * that upload's @font-face rules itself.
   *
   * @param array $entry Normalised entry.
   * @return string
   */
  public static function css_name(array $entry): string
  {
    return static::css_name_for($entry['label']);
  }

  /**
   * @param string $label
   * @return string '' when nothing usable is left.
   */
  public static function css_name_for(string $label): string
  {
    $name = remove_accents($label);
    $name = (string) preg_replace('/[^A-Za-z0-9 ._-]+/', ' ', $name);
    $name = trim((string) preg_replace('/\s+/', ' ', $name), ' ._-');
    $name = substr($name, 0, 63);

    return preg_match(self::CSS_NAME_PATTERN, $name) ? $name : '';
  }

  /**
   * The family, then the generic family its category falls back to.
   *
   * @param array $entry Normalised entry.
   * @return string e.g. "'Space Grotesk', sans-serif".
   */
  public static function css_stack(array $entry): string
  {
    return "'" . static::css_name($entry) . "', " . self::CATEGORIES[$entry['category']];
  }

  /**
   * The key an entry of this source and name gets.
   *
   * @param string $source SOURCE_GOOGLE or SOURCE_UPLOAD.
   * @param string $label
   * @return string '' when the name leaves nothing to key on.
   */
  public static function key_for(string $source, string $label): string
  {
    $slug = sanitize_title(static::css_name_for($label));

    return $slug === '' ? '' : $source . '-' . $slug;
  }

  /**
   * @param string $key 'upload-acme-sans'.
   * @return string 'acme-sans'.
   */
  private static function slug_of(string $key): string
  {
    return (string) preg_replace('/^(?:' . self::SOURCE_GOOGLE . '|' . self::SOURCE_UPLOAD . ')-/', '', $key);
  }

  // ── Writing ────────────────────────────────────────────────────────────

  /**
   * The entry these fields would make, checked as add() checks it, without
   * keeping it. An upload is checked with this before its files are written,
   * so a name that is taken costs no files.
   *
   * @param array $fields label, source, category, styles.
   * @return array|\WP_Error The entry.
   */
  public static function prepare(array $fields)
  {
    $fields['key'] = static::key_for((string) ($fields['source'] ?? ''), (string) ($fields['label'] ?? ''));
    $fields['added'] = time();

    $entry = static::normalize($fields);
    if ($entry === null) {
      return new \WP_Error('enrove_font_invalid', __('That font could not be added: its name, kind or styles are not valid.', 'enrove-folios'));
    }

    // A key can be taken under a different CSS name: 'Acme Sans' and
    // 'Acme-Sans' both key as acme-sans.
    $existing = static::get($entry['key']);
    $taken = $existing !== null ? $existing['label'] : static::name_in_use(static::css_name($entry), $entry['source']);
    if ($taken !== '') {
      return new \WP_Error('enrove_font_exists', sprintf(
        /* translators: %s: font family name. */
        __('%s is already available to folios.', 'enrove-folios'),
        $taken
      ));
    }

    return $entry;
  }

  /**
   * Add a family to the list. Files are the caller's business: a Google
   * family is downloaded after this, an upload's files are written before.
   *
   * @param array $fields label, source, category, styles.
   * @return string|\WP_Error The new entry's key.
   */
  public static function add(array $fields)
  {
    $entry = static::prepare($fields);
    if (is_wp_error($entry)) {
      return $entry;
    }

    $entries = static::all();
    $entries[$entry['key']] = $entry;
    static::store($entries);

    return $entry['key'];
  }

  /**
   * Take a family off the list and delete its files. Folios that chose it
   * keep their meta; see the class comment.
   *
   * @param string $key
   * @return bool False when nothing has that key.
   */
  public static function remove(string $key): bool
  {
    $entry = static::get($key);
    if ($entry === null) {
      return false;
    }

    Font_Library::remove_family(static::family($entry));

    $entries = static::all();
    unset($entries[$key]);
    static::store($entries);

    return true;
  }

  /**
   * Forget every added family and delete the uploads. Reset's part: the
   * downloads go with Font_Library::remove_downloaded().
   */
  public static function remove_all(): void
  {
    Font_Library::remove_uploaded();
    delete_option(self::OPTION);
    static::$cache = null;
  }

  /**
   * @param array<string, array> $entries
   */
  private static function store(array $entries): void
  {
    // Not autoloaded: only font pickers and folio renders read it, and
    // get_option() caches it for the rest of the request.
    update_option(self::OPTION, array_values($entries), false);
    static::$cache = null;
  }

  /**
   * The folios that chose a family for either role, by title: what removing
   * it would change. Trashed folios are left out; one restored later simply
   * takes its theme's font.
   *
   * @param string $key
   * @return \WP_Post[]
   */
  public static function folios_using(string $key): array
  {
    if ($key === '') {
      return array();
    }

    return get_posts(array(
      'post_type' => 'enrove_folio',
      'post_status' => array_values(array_diff(array_keys(get_post_stati()), array('auto-draft', 'trash', 'inherit'))),
      'posts_per_page' => -1,
      'no_found_rows' => true,
      'orderby' => 'title',
      'order' => 'ASC',
      'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the font keys live only in folio meta; run on Settings → Fonts, once per added family, of which a site has a handful.
        'relation' => 'OR',
        array('key' => 'header_font', 'value' => $key),
        array('key' => 'body_font', 'value' => $key),
      ),
    ));
  }

  // ── Checking ───────────────────────────────────────────────────────────

  /**
   * The family a new entry's CSS name would duplicate or collide with.
   *
   * Any source: a family already in the font picker, built in or added, as a
   * second entry would only be the same choice twice.
   *
   * An upload, also: a family a theme loads by default. Two sets of
   * @font-face rules under one name, an uploaded Fraunces on the page with
   * Enrove Proposal's own, would mix their files. A Google family a theme
   * uses is the same font from the same place, so naming one (Space Grotesk,
   * Magazine's default) is how it reaches the picker for other themes.
   *
   * @param string $css_name
   * @param string $source SOURCE_GOOGLE or SOURCE_UPLOAD.
   * @return string The family's name as shown, or '' when the name is free.
   */
  public static function name_in_use(string $css_name, string $source = self::SOURCE_UPLOAD): string
  {
    $wanted = strtolower($css_name);

    $families = $source === self::SOURCE_UPLOAD
      ? Font_Library::families()
      : array_column(Utils::get_builtin_primary_fonts(), 'google_family');

    foreach ($families as $family) {
      $name = str_replace('+', ' ', (string) strtok($family, ':'));
      if (strtolower($name) === $wanted) {
        return $name;
      }
    }

    foreach (static::all() as $entry) {
      if (strtolower(static::css_name($entry)) === $wanted) {
        return $entry['label'];
      }
    }

    return '';
  }

  /**
   * An entry as stored, or null when any part of it is unusable. Everything
   * is checked on the way out as well as in: the option is the plugin's own,
   * but a stack built from it is printed into CSS.
   *
   * @param mixed $raw
   * @return array|null
   */
  private static function normalize($raw): ?array
  {
    if (!is_array($raw)) {
      return null;
    }

    $source = (string) ($raw['source'] ?? '');
    $category = (string) ($raw['category'] ?? '');
    $label = trim(sanitize_text_field((string) ($raw['label'] ?? '')));
    $key = sanitize_key((string) ($raw['key'] ?? ''));

    if (!in_array($source, array(self::SOURCE_GOOGLE, self::SOURCE_UPLOAD), true)
      || !isset(self::CATEGORIES[$category])
      || $label === '' || strlen($label) > 100
      || static::css_name_for($label) === ''
      || $key === '' || $key !== static::key_for($source, $label)) {
      return null;
    }

    // Google's names are already CSS-safe, and the css2 API takes them only
    // exactly as Google writes them.
    if ($source === self::SOURCE_GOOGLE && static::css_name_for($label) !== $label) {
      return null;
    }

    $styles = array();
    foreach ((array) ($raw['styles'] ?? array()) as $style) {
      $style = (string) $style;
      if (preg_match(self::STYLE_PATTERN, $style)) {
        $styles[$style] = true;
      }
    }
    if (empty($styles)) {
      return null;
    }

    $styles = array_keys($styles);
    usort($styles, static function ($a, $b) {
      $italic = (int) (substr($a, -1) === 'i') - (int) (substr($b, -1) === 'i');

      return $italic !== 0 ? $italic : (int) $a - (int) $b;
    });

    return array(
      'key' => $key,
      'label' => $label,
      'source' => $source,
      'category' => $category,
      'styles' => $styles,
      'added' => max(0, (int) ($raw['added'] ?? 0)),
    );
  }
}
