<?php
namespace Enrove\Themes;

use Enrove\Pages\Add_New;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * A folio theme's finished example, whole and with its menu working, before
 * anyone makes a folio of it: what Pages\Start shows when a choice is pressed.
 *
 * It is the folio Add_New::create_folio() would make, rendered by the plugin's
 * own route (folio-preview-template.php) from an Unsaved_Folio, so the preview
 * and the draft cannot differ. Plugin::read_theme_preview_request() has checked
 * the user, the nonce and the theme before start() runs.
 *
 * @since 1.1.0
 */
class Example_Preview
{
  /** `enrove_preview_view` of this preview. `enrove_preview_page` is 0 for the cover, then counts the pages. */
  const VIEW = 'example';

  private static $theme_id = '';

  /** @return bool False when the theme has no example, or the example no such page. */
  public static function start(string $theme_id, int $page): bool
  {
    $sample = Themes_Manager::get_sample_content($theme_id);
    if ($sample === null || $page > count($sample['pages'])) {
      return false;
    }

    self::$theme_id = $theme_id;
    Unsaved_Folio::start();
    Unsaved_Folio::set_folio(Add_New::get_new_folio_title($theme_id), Add_New::get_new_folio_meta($theme_id, $sample));
    Unsaved_Folio::set_pages($sample['pages']);

    // The route reads the folio or page from the query vars.
    if ($page > 0) {
      set_query_var('p', Unsaved_Folio::get_page_id($page - 1));
      set_query_var('post_type', 'enrove_folio_page');
    } else {
      set_query_var('folio_id', Unsaved_Folio::ID);
    }

    add_action('wp_enqueue_scripts', array(static::class, 'disable_links'), 20);

    return true;
  }

  /** The address of the folio or one of its pages inside the preview, or '' for any other post. */
  public static function get_url(int $post_id): string
  {
    if (self::$theme_id === '' || !Unsaved_Folio::has($post_id)) {
      return '';
    }

    return add_query_arg(array(
      'enrove_theme_preview' => self::$theme_id,
      'enrove_preview_view' => self::VIEW,
      'enrove_preview_page' => $post_id - Unsaved_Folio::ID,
      '_wpnonce' => wp_create_nonce('enrove_theme_preview'),
    ), site_url('/'));
  }

  /** The folio's menu works, and links within the page. Nothing leads out of the preview. */
  public static function disable_links(): void
  {
    wp_register_style('enrove-example-preview', false, array(), ENROVE_VERSION);
    wp_enqueue_style('enrove-example-preview');
    wp_add_inline_style(
      'enrove-example-preview',
      'a[href]:not([href^="#"]):not([href*="enrove_theme_preview="]), a[href*="enrove_print="] { pointer-events: none; cursor: default; }'
    );
  }
}
