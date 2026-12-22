<?php
namespace Enrove\Themes;

use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Design;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The Customize tab's preview: the folio itself, with the choices in the form
 * that are not saved yet.
 *
 * It is the folio's ordinary preview address with the choices added. For that
 * one request the folio's stored choices read as those, whichever kind of theme
 * it is on, and nothing is written. The rest of the plugin does not know.
 *
 * Only for someone who may edit the folio, with a nonce that names it.
 *
 * @since 1.0.0
 */
class Customize_Preview
{
  /** Query argument that asks for it: the folio's ID. */
  const ARG = 'enrove_customize';

  /** The fields both kinds of theme have, and the one folio themes add. */
  const FIELDS = array('header_font', 'body_font', 'on_this_page_label');

  private static $folio_id = 0;
  private static $sent = array();
  private static $meta = array();

  public static function register(): void
  {
    // Before Resolver, which reads the folio's theme.
    add_action('setup_theme', array(static::class, 'start'), 0);
  }

  /** @return string[] The names of the fields the preview takes. */
  public static function get_field_names(): array
  {
    return array_merge(self::FIELDS, Design::FIELDS);
  }

  public static function is_active(): bool
  {
    return self::$folio_id > 0;
  }

  /** The preview's address, to which the editor adds the fields. Unescaped. */
  public static function get_base_url(int $folio_id): string
  {
    return add_query_arg(array(
      'enrove_preview' => 1,
      'folio_id' => $folio_id,
      self::ARG => $folio_id,
      '_wpnonce' => wp_create_nonce(static::get_nonce_action($folio_id)),
    ), home_url('/'));
  }

  private static function get_nonce_action(int $folio_id): string
  {
    return self::ARG . '_' . $folio_id;
  }

  public static function start(): void
  {
    if (is_admin() || !isset($_GET[self::ARG])) {
      return;
    }

    // The nonce is the folio's own, so its ID is read first.
    $folio_id = absint(wp_unslash($_GET[self::ARG]));
    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    // edit_post waits until post types exist (check_access()).
    if ($folio_id <= 0 || !wp_verify_nonce($nonce, static::get_nonce_action($folio_id)) || !current_user_can('edit_posts')) {
      add_action('wp_loaded', array(static::class, 'refuse'));
      return;
    }

    foreach (static::get_field_names() as $field) {
      if (isset($_GET[$field]) && is_scalar($_GET[$field])) {
        self::$sent[$field] = sanitize_text_field(wp_unslash($_GET[$field]));
      }
    }

    self::$meta = static::read_meta($folio_id, self::$sent);
    self::$folio_id = $folio_id;

    add_filter('get_post_metadata', array(static::class, 'fill_meta'), 10, 3);
    add_filter('show_admin_bar', '__return_false');
    add_action('wp_loaded', array(static::class, 'check_access'));
    add_action('wp_enqueue_scripts', array(static::class, 'disable_links'), 20);
  }

  public static function check_access(): void
  {
    if (get_post_type(self::$folio_id) !== 'enrove_folio' || !current_user_can('edit_post', self::$folio_id)) {
      static::refuse();
    }
  }

  public static function refuse(): void
  {
    wp_die(
      esc_html__('This preview has expired. Reload the page to see it.', 'enrove-folios'),
      esc_html__('Preview', 'enrove-folios'),
      array('response' => 403)
    );
  }

  /** What Folio::save_folio() would store for these fields. */
  private static function read_meta(int $folio_id, array $sent): array
  {
    $meta = Catalog::is_wp_theme_folio($folio_id) ? Design::get_meta($folio_id, Catalog::get_folio_theme($folio_id), $sent) : array();

    if (isset($sent['header_font'])) {
      $meta['header_font'] = Utils::normalize_primary_font_key(sanitize_key($sent['header_font']));
    }
    if (isset($sent['body_font'])) {
      $meta['body_font'] = Utils::normalize_primary_font_key(sanitize_key($sent['body_font']));
      $meta['fonts'] = $meta['body_font'];
    }
    if (isset($sent['on_this_page_label'])) {
      $meta['on_this_page_label'] = Utils::sanitize_on_this_page_label($sent['on_this_page_label']);
    }

    return $meta;
  }

  /**
   * @param mixed  $value   Null, for what is stored to be read.
   * @param int    $post_id
   * @param string $key     '' asks for all of the post's meta.
   */
  public static function fill_meta($value, $post_id, $key)
  {
    if ($value !== null || (int) $post_id !== self::$folio_id) {
      return $value;
    }
    if ($key !== '') {
      return array_key_exists($key, self::$meta) ? array(self::$meta[$key]) : $value;
    }

    remove_filter('get_post_metadata', array(static::class, 'fill_meta'), 10);
    $all = get_post_meta($post_id);
    add_filter('get_post_metadata', array(static::class, 'fill_meta'), 10, 3);
    foreach (self::$meta as $meta_key => $single) {
      $all[$meta_key] = array(maybe_serialize($single));
    }

    return $all;
  }

  /**
   * The address of the folio or one of its pages inside the preview, with the
   * same choices, or '' for any other post.
   */
  public static function get_url(int $post_id): string
  {
    if (!self::$folio_id) {
      return '';
    }

    $args = array();
    if ($post_id !== self::$folio_id && !Catalog::is_folio_home($post_id)) {
      if ((int) get_post_meta($post_id, 'folio_id', true) !== self::$folio_id) {
        return '';
      }
      $args = array('folio_id' => false, 'p' => $post_id, 'post_type' => 'enrove_folio_page');
    }

    return add_query_arg($args + array_map('rawurlencode', self::$sent), static::get_base_url(self::$folio_id));
  }

  /** The folio's own menu works. Nothing leads out of the preview, or prints it. */
  public static function disable_links(): void
  {
    wp_register_style('enrove-customize-preview', false, array(), ENROVE_VERSION);
    wp_enqueue_style('enrove-customize-preview');
    wp_add_inline_style(
      'enrove-customize-preview',
      'a[href]:not([href^="#"]):not([href*="' . self::ARG . '="]), a[href*="enrove_print="] { pointer-events: none; cursor: default; }'
    );
  }
}
