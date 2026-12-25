<?php
namespace Enrove\Themes;

use Enrove\Contents\FolioPage\Publishing;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The pictures that stand in for a folio's logo and cover image until it has
 * its own.
 *
 * In the folio editor's fields they are always shown. On the folio itself a
 * placeholder marks a place that is otherwise empty, so it is for the person
 * putting the folio together and never for a reader: is_for_editing().
 *
 * @since 1.1.0
 */
class Placeholders
{
  /** Its height is 7/22 of its width, and it has no margin of its own. */
  const LOGO_WIDTH = 176;
  const LOGO_HEIGHT = 56;

  public static function get_logo_url(): string
  {
    return ENROVE_URL . 'assets/images/logo-placeholder.svg';
  }

  /** The picture .g-folio__cover-fallback paints on a cover with no photo. */
  public static function get_cover_url(): string
  {
    return ENROVE_URL . 'assets/images/cover-stand-in.jpg';
  }

  /**
   * Whether this request may show placeholders on the folio: someone who can
   * edit it, looking at it before it is published or in the Customize tab. A
   * published folio looks the same to its editors as to everyone else, and an
   * example (Unsaved_Folio) is shown finished.
   */
  public static function is_for_editing(int $folio_id): bool
  {
    if ($folio_id <= 0 || Unsaved_Folio::has($folio_id) || !current_user_can('edit_post', $folio_id)) {
      return false;
    }

    return Customize_Preview::is_active()
      || !in_array(get_post_status($folio_id), Publishing::LIVE_FOLIO_STATUSES, true);
  }
}
