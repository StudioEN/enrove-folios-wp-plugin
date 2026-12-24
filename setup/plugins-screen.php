<?php
namespace Enrove\Setup;

use Enrove\Pages\All_Folios;
use Enrove\Pages\Overview;
use Enrove\Pages\Start;
use Enrove\Utils\Request;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The way from the Plugins screen into Enrove: a "Create a folio" link on the
 * plugin's row, and the same link in one notice, the first time the screen
 * opens after the plugin is activated on a site with no folios. No redirect:
 * someone activating several plugins stays where they are.
 *
 * @since 1.1.0
 */
class Plugins_Screen
{
  /** Option set on activation, and spent by the notice. */
  const OPTION = 'enrove_just_activated';

  public static function register(): void
  {
    add_filter('plugin_action_links_' . plugin_basename(ENROVE__FILE__), array(static::class, 'add_link'));
    add_action('load-plugins.php', array(static::class, 'take_notice'));
  }

  public static function note_activation(): void
  {
    update_option(self::OPTION, 1, false);
  }

  /**
   * @param string[] $links
   * @return string[]
   */
  public static function add_link($links)
  {
    if (!current_user_can('edit_posts')) {
      return $links;
    }

    return array_merge(
      array('enrove-create' => '<a href="' . esc_url(static::get_url()) . '">' . esc_html__('Create a folio', 'enrove-folios') . '</a>'),
      (array) $links
    );
  }

  public static function take_notice(): void
  {
    if (!get_option(self::OPTION) || !current_user_can('edit_posts')) {
      return;
    }

    delete_option(self::OPTION);
    if (!Start::has_folios()) {
      add_action('admin_notices', array(static::class, 'display_notice'));
    }
  }

  public static function display_notice(): void
  {
    ?>
<div class="notice notice-info is-dismissible">
  <p>
    <?php esc_html_e('Enrove Folios is ready.', 'enrove-folios'); ?>
    <a href="<?php echo esc_url(static::get_url()); ?>"><?php esc_html_e('Create your first folio', 'enrove-folios'); ?></a>
  </p>
</div>
<?php
  }

  /** The start screen while it asks what to make, then the Add New dialog. */
  private static function get_url(): string
  {
    return Start::has_folios()
      ? Request::admin_url(All_Folios::PAGE_ID, array('open_add_new' => 1))
      : admin_url('admin.php?page=' . Overview::PAGE_ID);
  }
}
