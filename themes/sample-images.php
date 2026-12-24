<?php
namespace Enrove\Themes;

use Enrove\Pexels\Credits;
use Enrove\Pexels\Library;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The sample photos inside folios, on a site that may not have them yet.
 *
 * Sample content names each photo by the address a download puts it at, so a
 * folio made first fills in when the photos arrive. Until then:
 *
 * - on the page, a block showing a photo that is not here is left out, credit
 *   and all, rather than printed as a broken image;
 * - in the block editor, where the block has to stay, a plain gradient stands
 *   in for the photo (assets/js/enrove-sample-photos.js), and nothing about it
 *   is saved;
 * - a page's featured image, which must be in the Media Library, is noted on
 *   the page and attached once the photos are downloaded.
 *
 * @since 1.1.0
 */
class Sample_Images
{
  /** Page meta: the photo waiting to become the page's featured image. */
  const META_WAITING = '_enrove_sample_image';

  /** Attachment meta: which photo it is a copy of, so that it is copied once. */
  const META_SLUG = '_enrove_pexels_slug';

  /** Blocks that show one photo, and nothing else worth keeping without it. */
  const PHOTO_BLOCKS = array('core/image', 'enrove-ebook/plate');

  /** @var bool[] Whether each photo is on this site, by slug, for this request. */
  private static $is_here = array();

  public static function register(): void
  {
    add_filter('render_block', array(static::class, 'leave_out_missing'), 10, 2);
    add_action('enqueue_block_assets', array(static::class, 'enqueue_editor_stand_in'));
  }

  /**
   * @param string $html
   * @param array  $block
   * @return string
   */
  public static function leave_out_missing($html, $block)
  {
    if (!is_string($html) || strpos($html, Library::UPLOAD_SUBDIR . '/') === false) {
      return $html;
    }

    $name = $block['blockName'] ?? '';

    if (in_array($name, self::PHOTO_BLOCKS, true)) {
      return static::shows_missing_photo($html) ? '' : $html;
    }

    // Beside text, only the photo goes, and with it the two columns.
    if ($name === 'core/media-text') {
      $media = '~<figure class="wp-block-media-text__media">.*?</figure>~s';
      if (preg_match($media, $html, $match) && static::shows_missing_photo($match[0])) {
        return implode('', array_map('render_block', $block['innerBlocks']));
      }
    }

    return $html;
  }

  private static function shows_missing_photo(string $html): bool
  {
    if (!preg_match('~' . preg_quote(Library::UPLOAD_SUBDIR, '~') . '/([a-z0-9_-]+)\.jpg~', $html, $match)) {
      return false;
    }

    $slug = $match[1];
    if (!isset(self::$is_here[$slug])) {
      // The address names the downloaded copy, so that is the one to look for.
      self::$is_here[$slug] = is_readable(Library::downloaded_path($slug));
    }

    return !self::$is_here[$slug];
  }

  /** In the page editor's canvas, only while photos are missing. */
  public static function enqueue_editor_stand_in(): void
  {
    if (!is_admin() || get_post_type() !== 'enrove_folio_page' || empty(Library::status()['missing'])) {
      return;
    }

    $path = ENROVE_PATH . 'assets/js/enrove-sample-photos.js';
    wp_enqueue_script(
      'enrove-sample-photos',
      ENROVE_URL . 'assets/js/enrove-sample-photos.js',
      array(),
      file_exists($path) ? (string) filemtime($path) : ENROVE_VERSION,
      false
    );
    wp_add_inline_script(
      'enrove-sample-photos',
      'window.ENROVE_SAMPLE_PHOTOS = ' . wp_json_encode(array(
        'folder' => '/' . Library::UPLOAD_SUBDIR . '/',
        'standIn' => ENROVE_URL . 'assets/images/photo-stand-in.svg',
      ), JSON_HEX_TAG | JSON_HEX_AMP) . ';',
      'before'
    );
  }

  /**
   * Give a page a sample photo as its featured image, now or when it arrives.
   */
  public static function set_featured_image(int $page_id, string $slug): void
  {
    $attachment_id = static::get_attachment_id($slug);

    if ($attachment_id > 0) {
      set_post_thumbnail($page_id, $attachment_id);
      return;
    }

    if (Credits::get($slug)) {
      update_post_meta($page_id, self::META_WAITING, sanitize_key($slug));
    }
  }

  /**
   * After a download: attach the photos pages were waiting for. A page given
   * a featured image of its own in the meantime keeps it.
   */
  public static function attach_waiting(): void
  {
    $page_ids = get_posts(array(
      'post_type' => 'enrove_folio_page',
      'post_status' => array_keys(get_post_stati()),
      'posts_per_page' => 100,
      'fields' => 'ids',
      'no_found_rows' => true,
      'meta_key' => self::META_WAITING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, when an administrator has downloaded the photos.
    ));

    foreach ($page_ids as $page_id) {
      $page_id = (int) $page_id;
      if (!has_post_thumbnail($page_id)) {
        $attachment_id = static::get_attachment_id((string) get_post_meta($page_id, self::META_WAITING, true));
        if ($attachment_id === 0) {
          continue;
        }
        set_post_thumbnail($page_id, $attachment_id);
      }
      delete_post_meta($page_id, self::META_WAITING);
    }
  }

  /**
   * Attachment ID for a curated placeholder slug, importing it once if needed.
   *
   * The placeholder pool lives on disk rather than in the media library, so the
   * first seed that wants one copies it into uploads and tags the attachment
   * with META_SLUG so later seeds reuse it instead of duplicating.
   *
   * @param string $slug  Manifest slug, e.g. 'ph-cityscape'.
   * @return int          0 when the file has not been curated or the import failed.
   */
  public static function get_attachment_id(string $slug): int
  {
    static $resolved = array();

    $slug = sanitize_key($slug);
    if ($slug === '') {
      return 0;
    }
    if (isset($resolved[$slug])) {
      return $resolved[$slug];
    }

    $resolved[$slug] = 0;

    $source = Themes_Manager::sample_image_path($slug);
    if ($source === '' || !is_readable($source)) {
      return 0; // Not downloaded yet; set_featured_image() notes it for later.
    }

    $existing = get_posts(array(
      'post_type' => 'attachment',
      'post_status' => 'inherit',
      'posts_per_page' => 1,
      'fields' => 'ids',
      'no_found_rows' => true,
      'meta_key' => self::META_SLUG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-row lookup of an imported sample image, run only while seeding a new folio.
      'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
    ));
    if (!empty($existing)) {
      $resolved[$slug] = (int) $existing[0];
      return $resolved[$slug];
    }

    $contents = file_get_contents($source);
    if ($contents === false) {
      return 0;
    }

    $upload = wp_upload_bits('enrove-' . $slug . '.jpg', null, $contents);
    if (!is_array($upload) || !empty($upload['error']) || empty($upload['file'])) {
      return 0;
    }

    $attachment_id = wp_insert_attachment(array(
      'post_mime_type' => 'image/jpeg',
      'post_title' => $slug,
      'post_content' => '',
      'post_status' => 'inherit',
    ), $upload['file']);

    if (is_wp_error($attachment_id) || !$attachment_id) {
      return 0;
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata(
      (int) $attachment_id,
      wp_generate_attachment_metadata((int) $attachment_id, $upload['file'])
    );

    update_post_meta((int) $attachment_id, self::META_SLUG, $slug);

    // Alt text comes from the Pexels manifest when it exists; never fatal when
    // the integration or credits.json is absent.
    if (class_exists('\Enrove\Pexels\Credits')) {
      $credit = Credits::get($slug);
      $alt = is_array($credit) && !empty($credit['alt']) ? sanitize_text_field((string) $credit['alt']) : '';
      if ($alt !== '') {
        update_post_meta((int) $attachment_id, '_wp_attachment_image_alt', $alt);
      }
    }

    $resolved[$slug] = (int) $attachment_id;

    return $resolved[$slug];
  }
}
