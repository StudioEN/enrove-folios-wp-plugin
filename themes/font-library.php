<?php
namespace Enrove\Themes;

use Enrove\Utils\Utils;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * Where the folio fonts are on this site, and how they get there.
 *
 * Folios are typeset in open-licence families from Google Fonts. Loading them
 * from Google's CDN when a folio renders would hand every reader's IP address
 * to Google without their say, which WordPress.org counts as phoning home. So
 * a folio only ever loads fonts from this site: an administrator presses
 * Download Fonts on Settings → Fonts once, and this class fetches every family
 * the plugin can use into uploads/enrove-folios/fonts/. Until then, and for any
 * family that failed, a folio falls through to the rest of its font stack.
 *
 * One family fragment (the `google_family` value from Utils or a theme's
 * setup.php) becomes one stylesheet, <slug>.css, plus the woff2 files it
 * names, <slug>-<n>.woff2, side by side. The stylesheet is written last, so it
 * existing is what "this family is here" means: a download that stopped half
 * way leaves no stylesheet and is simply tried again.
 *
 * @since 0.5.1
 */
class Font_Library
{
  /** Folder under the uploads base directory that holds the fonts. */
  const UPLOAD_SUBDIR = 'enrove-folios/fonts';

  /**
   * Folder under the uploads base directory that holds uploaded families, one
   * folder each. Kept apart from UPLOAD_SUBDIR because remove_downloaded()
   * deletes that one without asking, and nothing can fetch an upload back.
   */
  const UPLOADED_SUBDIR = 'enrove-folios/fonts-uploaded';

  /**
   * How an uploaded family's fragment starts ('upload:acme-sans'). Never a
   * css2 family name, as those cannot contain a colon before their axes.
   */
  const UPLOAD_PREFIX = 'upload:';

  /**
   * The font files an upload may be, by the four bytes each opens with: the
   * extension it is stored under, and the format() CSS names it by. TrueType
   * has two signatures, the second from old Mac fonts.
   */
  const UPLOAD_FORMATS = array(
    'wOF2' => array('woff2', 'woff2'),
    'wOFF' => array('woff', 'woff'),
    'OTTO' => array('otf', 'opentype'),
    "\x00\x01\x00\x00" => array('ttf', 'truetype'),
    'true' => array('ttf', 'truetype'),
  );

  /** Bytes one uploaded font file may have. Text faces are 20–500 KB. */
  const UPLOAD_MAX_BYTES = 10485760;

  /** The CSS API a download asks, and the only host a font file may come from. */
  const API_BASE = 'https://fonts.googleapis.com/css2';
  const FILE_HOST = 'fonts.gstatic.com';

  /**
   * The css2 API picks its format by user agent, and only a current browser
   * gets woff2 with unicode-range subsets. Sent on the stylesheet request only.
   */
  const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

  /** Seconds per request. Font files are 10–80 KB each. */
  const TIMEOUT = 20;

  /**
   * Seconds one press may spend before it stops starting new families. About
   * 110 files in all; a slow host finishes on a second press rather than
   * hitting max_execution_time half way through a family.
   */
  const TIME_BUDGET = 20;

  /**
   * Option recording the administrator's answer to "use Google's fonts?":
   * 'google', 'system', or '' for not asked yet. 'system' is a real choice,
   * not a missing download: folios then use the system fonts WordPress's own
   * dashboard uses, even for families that happen to be on disk.
   */
  const SOURCE_OPTION = 'enrove_font_source';
  const SOURCE_GOOGLE = 'google';
  const SOURCE_SYSTEM = 'system';

  // ── Where ──────────────────────────────────────────────────────────────

  /**
   * File-name stem for a family fragment: the family name, plus a hash of the
   * whole fragment, since one family is requested with different axes.
   *
   * @param string $family e.g. 'Inter:wght@400;700'.
   * @return string e.g. 'inter-3f2a91c0'. '' for an empty fragment.
   */
  public static function slug(string $family): string
  {
    if ($family === '') {
      return '';
    }

    // An upload has one set of files, named by its own slug, so no hash.
    if (static::is_uploaded($family)) {
      return sanitize_title(substr($family, strlen(self::UPLOAD_PREFIX)));
    }

    $name = sanitize_title(str_replace('+', ' ', (string) strtok($family, ':')));

    return ($name !== '' ? $name : 'font') . '-' . substr(md5($family), 0, 8);
  }

  /**
   * Whether a fragment names an uploaded family rather than a Google one.
   *
   * @param string $family
   * @return bool
   */
  public static function is_uploaded(string $family): bool
  {
    return strpos($family, self::UPLOAD_PREFIX) === 0;
  }

  /**
   * Absolute path of the uploaded families' folder, or of one family's folder
   * inside it, with a trailing slash.
   *
   * @param string $family An uploaded family's fragment, or '' for the parent.
   * @return string '' when the uploads folder cannot be resolved, or $family
   *                is not an upload.
   */
  public static function uploaded_dir(string $family = ''): string
  {
    $uploads = wp_get_upload_dir();
    if (empty($uploads['basedir'])) {
      return '';
    }

    $base = trailingslashit($uploads['basedir']) . self::UPLOADED_SUBDIR . '/';
    if ($family === '') {
      return $base;
    }

    $slug = static::is_uploaded($family) ? static::slug($family) : '';

    return $slug === '' ? '' : $base . $slug . '/';
  }

  /**
   * Absolute path of the fonts folder, with a trailing slash.
   *
   * @return string '' when the uploads folder cannot be resolved.
   */
  public static function dir(): string
  {
    $uploads = wp_get_upload_dir();

    return empty($uploads['basedir']) ? '' : trailingslashit($uploads['basedir']) . self::UPLOAD_SUBDIR . '/';
  }

  /**
   * Public URL of a family's stylesheet, whether or not it exists.
   *
   * @param string $family
   * @return string
   */
  public static function css_url(string $family): string
  {
    $uploads = wp_get_upload_dir();
    $slug = static::slug($family);

    if ($slug === '' || empty($uploads['baseurl'])) {
      return '';
    }

    $base = trailingslashit($uploads['baseurl']);

    return static::is_uploaded($family)
      ? $base . self::UPLOADED_SUBDIR . '/' . $slug . '/' . $slug . '.css'
      : $base . self::UPLOAD_SUBDIR . '/' . $slug . '.css';
  }

  /**
   * Absolute path of a family's stylesheet, whether or not it exists.
   *
   * @param string $family
   * @return string
   */
  public static function css_path(string $family): string
  {
    $dir = static::is_uploaded($family) ? static::uploaded_dir($family) : static::dir();
    $slug = static::slug($family);

    return ($dir === '' || $slug === '') ? '' : $dir . $slug . '.css';
  }

  /**
   * Whether a family has been downloaded to this site.
   *
   * @param string $family
   * @return bool
   */
  public static function has(string $family): bool
  {
    $path = static::css_path($family);

    return $path !== '' && is_readable($path);
  }

  /**
   * The administrator's font choice; see SOURCE_OPTION.
   *
   * @return string 'google', 'system' or ''.
   */
  public static function source(): string
  {
    $source = (string) get_option(self::SOURCE_OPTION, '');

    return in_array($source, array(self::SOURCE_GOOGLE, self::SOURCE_SYSTEM), true) ? $source : '';
  }

  /**
   * Record the administrator's font choice.
   *
   * @param string $source SOURCE_GOOGLE or SOURCE_SYSTEM.
   */
  public static function set_source(string $source): void
  {
    if (in_array($source, array(self::SOURCE_GOOGLE, self::SOURCE_SYSTEM), true)) {
      update_option(self::SOURCE_OPTION, $source, true);
    }
  }

  /**
   * Whether a folio may load this family: it is on this site, and the
   * administrator has not chosen system fonts instead.
   *
   * @param string $family
   * @return bool
   */
  public static function is_usable(string $family): bool
  {
    return static::source() !== self::SOURCE_SYSTEM && static::has($family);
  }

  // ── What ───────────────────────────────────────────────────────────────

  /**
   * Every Google family fragment a folio on this site can ask for: the list a
   * folio picks from (the fixed eleven and any added Google family), and
   * every registered theme's defaults. Uploaded families are left out, as
   * there is nothing to fetch for them.
   *
   * @return string[]
   */
  public static function families(): array
  {
    $families = array();

    foreach (Utils::get_supported_primary_fonts() as $font) {
      $family = (string) ($font['google_family'] ?? '');
      if (!static::is_uploaded($family)) {
        $families[] = $family;
      }
    }

    foreach (array_keys(Themes_Manager::get_all_themes()) as $theme_id) {
      foreach (Themes_Manager::get_theme_default_fonts((string) $theme_id) as $font) {
        $families[] = (string) ($font['google_family'] ?? '');
      }
    }

    return array_values(array_unique(array_filter($families)));
  }

  /**
   * Which families this site has.
   *
   * @return array{total: int, present: int, missing: string[]}
   */
  public static function status(): array
  {
    $families = static::families();
    $missing = array_values(array_filter($families, static function ($family) {
      return !static::has($family);
    }));

    return array(
      'total' => count($families),
      'present' => count($families) - count($missing),
      'missing' => $missing,
    );
  }

  // ── How ────────────────────────────────────────────────────────────────

  /**
   * Fetch every family this site does not have yet.
   *
   * Runs only from an explicit button press. Stops starting new families once
   * the time budget has passed; those come back as `remaining`, for the next
   * press — or the next step, when the setup dialog drives it in batches.
   *
   * @param int $time_budget Seconds before no new family is started.
   * @return array{downloaded: int, failed: array<string, string>, remaining: int}
   */
  public static function download_missing(int $time_budget = self::TIME_BUDGET): array
  {
    $result = array('downloaded' => 0, 'failed' => array(), 'remaining' => 0);
    $missing = static::status()['missing'];

    if (empty($missing)) {
      return $result;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';

    $dir = static::dir();
    if ($dir === '' || !wp_mkdir_p($dir)) {
      $result['failed']['*'] = sprintf(
        /* translators: %s: directory path. */
        __('Could not create %s.', 'enrove-folios'),
        $dir !== '' ? $dir : 'uploads/' . self::UPLOAD_SUBDIR
      );
      return $result;
    }

    $started = microtime(true);

    foreach ($missing as $index => $family) {
      if (microtime(true) - $started > $time_budget) {
        $result['remaining'] = count($missing) - $index;
        break;
      }

      $error = static::download($family);
      if ($error === '') {
        $result['downloaded']++;
      } else {
        $result['failed'][$family] = $error;
      }
    }

    return $result;
  }

  /**
   * Fetch one family now: an administrator adding it on Settings → Fonts.
   * Runs only from that press, like download_missing().
   *
   * @param string $family A css2 fragment.
   * @return string '' on success, otherwise the reason it failed.
   */
  public static function download_family(string $family): string
  {
    require_once ABSPATH . 'wp-admin/includes/file.php';

    $dir = static::dir();
    if ($dir === '' || !wp_mkdir_p($dir)) {
      return sprintf(
        /* translators: %s: directory path. */
        __('Could not create %s.', 'enrove-folios'),
        $dir !== '' ? $dir : 'uploads/' . self::UPLOAD_SUBDIR
      );
    }

    return static::download($family);
  }

  /**
   * Fetch one family: its stylesheet from the CSS API, then every woff2 file
   * it names, then the stylesheet again, rewritten to name the local copies.
   *
   * @param string $family
   * @return string '' on success, otherwise the reason it failed.
   */
  protected static function download(string $family): string
  {
    $label = str_replace('+', ' ', (string) strtok($family, ':'));

    if (static::is_uploaded($family)) {
      return __('An uploaded font cannot be downloaded.', 'enrove-folios');
    }

    // The fragment is already in the API's own grammar (Font_Loader sanitised
    // it), and add_query_arg() would encode the `:`, `;` and `@` it relies on.
    $response = wp_remote_get(self::API_BASE . '?family=' . $family . '&display=swap', array(
      'timeout' => self::TIMEOUT,
      'user-agent' => self::USER_AGENT,
    ));

    if (is_wp_error($response)) {
      return $response->get_error_message();
    }

    $css = (string) wp_remote_retrieve_body($response);
    if ((int) wp_remote_retrieve_response_code($response) !== 200 || $css === '') {
      return sprintf(
        /* translators: 1: font family name, 2: HTTP status code. */
        __('Google Fonts did not return %1$s (HTTP %2$s).', 'enrove-folios'),
        $label,
        (string) wp_remote_retrieve_response_code($response)
      );
    }

    preg_match_all('#url\((https://' . preg_quote(self::FILE_HOST, '#') . '/[^)\s\'"]+\.woff2)\)#', $css, $matches);
    $urls = array_values(array_unique($matches[1]));

    if (empty($urls)) {
      return sprintf(
        /* translators: %s: font family name. */
        __('Google Fonts named no font files for %s.', 'enrove-folios'),
        $label
      );
    }

    $fs = static::filesystem();
    // Passed to every write: with no mode, the direct class falls back to
    // FS_CHMOD_FILE, which core defines only once WP_Filesystem() connects.
    // This is the value core would give it.
    $mode = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : (fileperms(ABSPATH . 'index.php') & 0777 | 0644);
    $slug = static::slug($family);
    $dir = static::dir();
    $local = array();

    foreach ($urls as $n => $url) {
      $temp = download_url($url, self::TIMEOUT);
      if (is_wp_error($temp)) {
        return $temp->get_error_message();
      }

      // Every woff2 file opens with this signature. Anything else — an error
      // page, a truncated body — is not kept.
      if (substr((string) $fs->get_contents($temp), 0, 4) !== 'wOF2') {
        wp_delete_file($temp);
        return sprintf(
          /* translators: %s: font family name. */
          __('A file Google Fonts sent for %s was not a font.', 'enrove-folios'),
          $label
        );
      }

      $name = $slug . '-' . $n . '.woff2';
      $copied = $fs->copy($temp, $dir . $name, true, $mode);
      wp_delete_file($temp);

      if (!$copied) {
        return sprintf(
          /* translators: %s: file path. */
          __('Could not write %s.', 'enrove-folios'),
          $dir . $name
        );
      }

      $local[$url] = $name;
    }

    // Relative URLs, so they resolve against the stylesheet's own address,
    // whatever domain or scheme the site is reached on.
    $css = str_replace(array_keys($local), array_values($local), $css);

    // The API's response is @font-face rules and comments. Nothing that still
    // points off this site is written out.
    if (preg_match('#url\(\s*[\'"]?(?:https?:)?//#i', $css) || stripos($css, '@import') !== false) {
      return sprintf(
        /* translators: %s: font family name. */
        __('The Google Fonts stylesheet for %s had something in it other than fonts.', 'enrove-folios'),
        $label
      );
    }

    $css = '/* ' . $label . ', from Google Fonts (fonts.google.com), served from this site. */' . "\n" . $css;
    if (!$fs->put_contents($dir . $slug . '.css', $css, $mode)) {
      return sprintf(
        /* translators: %s: file path. */
        __('Could not write %s.', 'enrove-folios'),
        $dir . $slug . '.css'
      );
    }

    return '';
  }

  /**
   * The families the plugin itself uses, the built-in fonts and the themes'
   * defaults: families() less the Google families an administrator added.
   *
   * @return string[]
   */
  public static function builtin_families(): array
  {
    $added = array_map(array(Added_Fonts::class, 'family'), Added_Fonts::all());

    return array_values(array_diff(static::families(), $added));
  }

  /**
   * Delete the built-in families' downloads and forget the font choice, so
   * the setup dialog offers it again; the delete on Settings → Fonts' Built-in
   * fonts row. The Google families an administrator added keep their files,
   * as each has its own row and its own Remove. Everything else in the folder
   * goes, so a family no theme asks for any more does not linger.
   *
   * @return int The number of built-in families that were on this site.
   */
  public static function remove_builtin(): int
  {
    $removed = count(array_filter(static::builtin_families(), static function ($family) {
      return static::has($family);
    }));

    $keep = array();
    foreach (Added_Fonts::all() as $entry) {
      $family = Added_Fonts::family($entry);
      if (!static::is_uploaded($family)) {
        $keep[] = static::slug($family);
      }
    }

    $dir = static::dir();
    if ($dir !== '' && is_dir($dir)) {
      foreach ((array) glob($dir . '*') as $file) {
        if (!is_string($file) || !is_file($file)) {
          continue;
        }
        // A family's files are <slug>.css and <slug>-<n>.woff2.
        $slug = (string) preg_replace('/(-\d+\.woff2|\.css)$/', '', basename($file));
        if (!in_array($slug, $keep, true)) {
          wp_delete_file($file);
        }
      }
    }

    delete_option(self::SOURCE_OPTION);

    return $removed;
  }

  /**
   * Delete every downloaded family and forget the font choice, which puts the
   * site back where a fresh install starts: nothing on disk, nothing asked, so
   * the setup dialog's entry points offer the choice again. Only this plugin's
   * own folder under uploads is touched. Reset's part.
   *
   * @return int The number of families that were on this site.
   */
  public static function remove_downloaded(): int
  {
    $removed = count(array_filter(static::families(), static function ($family) {
      return static::has($family);
    }));

    $dir = static::dir();
    // dir() is built from UPLOAD_SUBDIR; the check keeps a recursive delete
    // from ever reaching anything else should that change.
    if ($dir !== '' && substr($dir, -strlen(self::UPLOAD_SUBDIR . '/')) === self::UPLOAD_SUBDIR . '/' && is_dir($dir)) {
      static::filesystem()->delete($dir, true);
    }

    delete_option(self::SOURCE_OPTION);

    return $removed;
  }

  /**
   * What a font file is, from its header: its signature, and a field each
   * format's header holds that a file only borrowing the signature will not
   * match. WOFF and WOFF2 record the file's whole length in bytes 8–11; a
   * TrueType or OpenType file (an sfnt) counts its tables in bytes 4–5, and
   * each has a 16-byte record after the 12-byte header.
   *
   * @param string $bytes The whole file.
   * @return array{0: string, 1: string}|null Extension and CSS format(), or
   *         null when it is not a font this accepts.
   */
  public static function font_format(string $bytes): ?array
  {
    $signature = substr($bytes, 0, 4);
    if (!isset(self::UPLOAD_FORMATS[$signature]) || strlen($bytes) < 12) {
      return null;
    }

    if ($signature === 'wOF2' || $signature === 'wOFF') {
      $length = unpack('N', substr($bytes, 8, 4));
      return (int) $length[1] === strlen($bytes) ? self::UPLOAD_FORMATS[$signature] : null;
    }

    $tables = unpack('n', substr($bytes, 4, 2));
    $tables = (int) $tables[1];

    return $tables > 0 && strlen($bytes) >= 12 + 16 * $tables ? self::UPLOAD_FORMATS[$signature] : null;
  }

  /**
   * Store an uploaded family: each file in its own folder under a name this
   * class gives it, then a stylesheet naming them, written last so that it
   * existing still means the family is all there. Anything that fails takes
   * the folder with it.
   *
   * What a file is comes from its header (font_format()), not its name or
   * the browser's word for it: hosts' MIME detection disagrees about fonts
   * (font/sfnt, application/font-sfnt, application/octet-stream), so
   * wp_handle_upload()'s own type test is off and this check stands in for
   * it. The stored name is never the uploaded one, so nothing but
   * `<slug>-<style>.<woff2|woff|otf|ttf>` can reach the folder.
   *
   * @param string $family   'upload:<slug>'.
   * @param string $css_name The name its @font-face rules declare.
   * @param array<string, array> $files Style ('400', '700i') => one file in
   *                         $_FILES' shape (name, type, tmp_name, error, size).
   * @return string '' on success, otherwise the reason it failed.
   */
  public static function store_upload(string $family, string $css_name, array $files): string
  {
    $dir = static::uploaded_dir($family);
    $slug = static::slug($family);
    if ($dir === '' || $slug === '' || empty($files)) {
      return __('The font could not be stored.', 'enrove-folios');
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';

    // Whatever an earlier attempt left behind goes first.
    static::remove_family($family);
    if (!wp_mkdir_p($dir)) {
      return sprintf(
        /* translators: %s: directory path. */
        __('Could not create %s.', 'enrove-folios'),
        $dir
      );
    }

    $fs = static::filesystem();
    $url = trailingslashit(dirname(static::css_url($family)));
    $faces = array();
    $error = '';

    $to_folder = static function ($uploads) use ($dir, $url) {
      $uploads['path'] = untrailingslashit($dir);
      $uploads['url'] = untrailingslashit($url);
      $uploads['subdir'] = '';
      $uploads['error'] = false;
      return $uploads;
    };

    foreach ($files as $style => $file) {
      $style = (string) $style;
      $shown = sanitize_file_name((string) ($file['name'] ?? ''));

      if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        $error = sprintf(
          /* translators: %s: file name. */
          __('%s did not arrive. Try adding it again.', 'enrove-folios'),
          $shown
        );
        break;
      }

      if ((int) ($file['size'] ?? 0) > self::UPLOAD_MAX_BYTES) {
        $error = sprintf(
          /* translators: 1: file name, 2: largest size allowed, such as 10 MB. */
          __('%1$s is larger than %2$s.', 'enrove-folios'),
          $shown,
          size_format(self::UPLOAD_MAX_BYTES)
        );
        break;
      }

      $kind = static::font_format((string) $fs->get_contents($file['tmp_name']));
      if ($kind === null) {
        $error = sprintf(
          /* translators: %s: file name. */
          __('%s is not a WOFF2, WOFF, TTF or OTF font.', 'enrove-folios'),
          $shown
        );
        break;
      }

      list($extension, $format) = $kind;
      $name = $slug . '-' . $style . '.' . $extension;

      add_filter('upload_dir', $to_folder, PHP_INT_MAX);
      $result = wp_handle_upload($file, array(
        'test_form' => false,
        'test_type' => false,
        'unique_filename_callback' => static function () use ($name) {
          return $name;
        },
      ));
      remove_filter('upload_dir', $to_folder, PHP_INT_MAX);

      if (!is_array($result) || isset($result['error']) || empty($result['file']) || basename((string) $result['file']) !== $name) {
        $error = sprintf(
          /* translators: 1: file name, 2: the reason WordPress gave. */
          __('%1$s could not be stored: %2$s', 'enrove-folios'),
          $shown,
          is_array($result) && isset($result['error']) ? (string) $result['error'] : __('unknown error.', 'enrove-folios')
        );
        break;
      }

      $faces[$style] = array($name, $format);
    }

    if ($error === '') {
      $css = '/* ' . $css_name . ', uploaded to this site. */' . "\n";
      foreach ($faces as $style => $face) {
        $css .= sprintf(
          "@font-face {\n  font-family: '%s';\n  font-style: %s;\n  font-weight: %d;\n  font-display: swap;\n  src: url(%s) format('%s');\n}\n",
          $css_name,
          substr($style, -1) === 'i' ? 'italic' : 'normal',
          (int) $style,
          $face[0],
          $face[1]
        );
      }

      $mode = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : (fileperms(ABSPATH . 'index.php') & 0777 | 0644);
      if (!$fs->put_contents(static::css_path($family), $css, $mode)) {
        $error = sprintf(
          /* translators: %s: file path. */
          __('Could not write %s.', 'enrove-folios'),
          static::css_path($family)
        );
      }
    }

    if ($error !== '') {
      static::remove_family($family);
    }

    return $error;
  }

  /**
   * Delete one family's files: an upload's folder, or a download's stylesheet
   * and the woff2 files beside it. Everything else on disk is left alone.
   *
   * @param string $family
   */
  public static function remove_family(string $family): void
  {
    $slug = static::slug($family);
    if ($slug === '') {
      return;
    }

    $fs = static::filesystem();

    if (static::is_uploaded($family)) {
      $dir = static::uploaded_dir($family);
      // uploaded_dir() is built from UPLOADED_SUBDIR and the slug; the check
      // keeps a recursive delete from reaching anything else should that change.
      if ($dir !== '' && strpos($dir, self::UPLOADED_SUBDIR . '/' . $slug . '/') !== false && is_dir($dir)) {
        $fs->delete($dir, true);
      }
      return;
    }

    $dir = static::dir();
    if ($dir === '' || !is_dir($dir)) {
      return;
    }

    // The stylesheet first: without it the family counts as missing, so a
    // removal that stops half way never leaves a family that looks present.
    wp_delete_file($dir . $slug . '.css');
    foreach ((array) glob($dir . $slug . '-*.woff2') as $file) {
      if (is_string($file) && preg_match('/-\d+\.woff2$/', $file)) {
        wp_delete_file($file);
      }
    }
  }

  /**
   * Delete every uploaded family's files. Reset's part, through
   * Added_Fonts::remove_all(); Remove Fonts never calls this.
   */
  public static function remove_uploaded(): void
  {
    $dir = static::uploaded_dir();
    if ($dir !== '' && substr($dir, -strlen(self::UPLOADED_SUBDIR . '/')) === self::UPLOADED_SUBDIR . '/' && is_dir($dir)) {
      static::filesystem()->delete($dir, true);
    }
  }

  /**
   * WordPress's direct filesystem: every path here is under uploads, which
   * WordPress itself writes to directly, so an FTP-configured site must not
   * route these through a connection that may need credentials.
   *
   * @return \WP_Filesystem_Direct
   */
  protected static function filesystem(): \WP_Filesystem_Direct
  {
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

    return new \WP_Filesystem_Direct(null);
  }
}
