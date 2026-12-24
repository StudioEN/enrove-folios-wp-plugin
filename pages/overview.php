<?php
namespace Enrove\Pages;

use Enrove\Pages\Page;

if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

/**
 * The plugin's own item in the admin menu, which the other screens sit under.
 *
 * It was a screen until 1.1, when what it showed moved to All Folios, the
 * first screen in the menu and so where the item leads. Its address stays, for
 * bookmarks, and goes there too.
 */
class Overview extends Page
{
  const PAGE_ID = 'enrove-overview';
  const MENU_PRIORITY = 10;

  public function get_title()
  {
    return 'Enrove Folios';
  }

  public function create_tabs()
  {
    return array();
  }

  public function register_admin_menu()
  {
    $hook = add_menu_page(
      esc_html__('Enrove', 'enrove-folios'),
      esc_html__('Enrove Folios', 'enrove-folios'),
      'edit_posts',
      self::PAGE_ID,
    [$this, 'display_page'],
      $this->get_images_assets_url('logo.svg'),
      '58.5'
    );

    add_action('load-' . $hook, [$this, 'go_to_all_folios']);
    add_action('admin_menu', [$this, 'remove_own_submenu_item'], 200);
  }

  public function go_to_all_folios()
  {
    wp_safe_redirect(All_Folios::get_url());
    exit;
  }

  /** The one WordPress adds. Without it the menu item leads to the first screen under it. */
  public function remove_own_submenu_item()
  {
    remove_submenu_page(self::PAGE_ID, self::PAGE_ID);
  }

  public function __construct()
  {
    add_action('admin_menu', [$this, 'register_admin_menu'], 20);
    add_action('admin_enqueue_scripts', [$this, 'normalize_menu_icon_spacing']);
  }

  /**
   * Size the menu icon like core's dashicons. On every admin screen, since the
   * menu is, so it rides on a handle of its own rather than enrove-main's.
   */
  public function normalize_menu_icon_spacing()
  {
    wp_register_style('enrove-admin-menu', false, [], ENROVE_VERSION);
    wp_enqueue_style('enrove-admin-menu');
    wp_add_inline_style(
      'enrove-admin-menu',
      '#adminmenu #toplevel_page_enrove-overview .wp-menu-image img { width: 16px; height: 16px; padding: 9px 10px; box-sizing: content-box; }'
    );
  }
}
