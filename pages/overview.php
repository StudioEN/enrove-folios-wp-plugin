<?php
namespace Enrove\Pages;

use Enrove\Pages\Page;
use Enrove\Setup\First_Run;
use Enrove\Utils\Request;


if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

class Overview extends Page
{
  const PAGE_ID = 'enrove-overview';
  const MENU_PRIORITY = 10;

  /** As many as fit beside the examples. */
  const FOLIOS_LISTED = 5;

  public function get_title()
  {
    return 'Overview';
  }

  public function create_tabs()
  {
    return array();
  }

  protected function shows_setup_entry()
  {
    return false;
  }

  public function register_admin_menu()
  {
    add_menu_page(
      esc_html__('Enrove', 'enrove-folios'),
      esc_html__('Enrove Folios', 'enrove-folios'),
      'edit_posts',
      self::PAGE_ID,
    [$this, 'display_page'],
      $this->get_images_assets_url('logo.svg'),
      '58.5'
    );

    add_action('admin_menu', [$this, 'change_overview_menu_name'], 200);
  }

  public function change_overview_menu_name()
  {
    global $submenu;

    $menu_slug = 'enrove-overview';
    $new_label = esc_html__('Overview', 'enrove-folios');

    if (isset($submenu[$menu_slug])) {
      $submenu[$menu_slug][0][0] = $new_label;
    }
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

  /**
   * The folios worked on last. What is not listed is counted under them, by
   * status, so a short list says everything once.
   */
  private function display_folios()
  {
    $folios = get_posts(array(
      'post_type' => 'enrove_folio',
      'post_status' => 'any',
      'posts_per_page' => self::FOLIOS_LISTED,
      'orderby' => 'modified',
      'order' => 'DESC',
    ));
    $counts = array_filter(array_intersect_key(
      array_map('intval', (array) wp_count_posts('enrove_folio')),
      array_flip(array('publish', 'future', 'draft', 'pending', 'private'))
    ));
    ?>
<section class="g-overview__folios bg-white border border-gray-200 rounded-lg shadow-sm" aria-labelledby="g-overview-folios-title">
  <div class="g-overview__head">
    <h2 id="g-overview-folios-title" class="g-overview__title"><?php esc_html_e('Your folios', 'enrove-folios'); ?></h2>
    <a href="<?php echo esc_url(admin_url('admin.php?page=' . All_Folios::PAGE_ID)); ?>"><?php esc_html_e('View all', 'enrove-folios'); ?></a>
  </div>
  <ul class="g-overview__list">
    <?php foreach ($folios as $folio): ?>
    <?php
      $title = get_the_title($folio);
      $status = get_post_status_object($folio->post_status);
      $modified = (int) get_post_timestamp($folio, 'modified');
    ?>
    <li>
      <a class="g-overview__folio" href="<?php echo esc_url(Folio::get_edit_url((int) $folio->ID)); ?>">
        <span class="g-overview__folio-title"><?php echo esc_html($title !== '' ? $title : __('(no title)', 'enrove-folios')); ?></span>
        <span class="g-overview__folio-meta">
          <?php echo esc_html($status ? $status->label : $folio->post_status); ?> ·
          <time datetime="<?php echo esc_attr(gmdate('c', $modified)); ?>" title="<?php echo esc_attr(get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $folio)); ?>"><?php
            /* translators: %s: a length of time, such as "5 minutes" */
            echo esc_html(sprintf(__('%s ago', 'enrove-folios'), human_time_diff($modified)));
          ?></time>
        </span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if (array_sum($counts) > count($folios)): ?>
  <ul class="g-overview__counts">
    <?php foreach ($counts as $status => $count): ?>
    <li><?php
      $status_object = get_post_status_object($status);
      $label = translate_nooped_plural($status_object->label_count, $count);
      printf(wp_kses($label, array('span' => array('class' => true))), esc_html(number_format_i18n($count)));
    ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php
  }

  /**
   * The outcome of a reset (Settings → Reset), which lands here: a fresh
   * install starts on Overview.
   */
  private function toast_reset_outcome()
  {
    // Set by the reset handler's own signed redirect (Utils\Request).
    $outcome = Request::key('enrove_reset');
    $folios = Request::int('enrove_reset_folios');
    $pages = Request::int('enrove_reset_pages');
    $tags = Request::int('enrove_reset_tags');

    $consumed = array('enrove_reset', 'enrove_reset_folios', 'enrove_reset_pages', 'enrove_reset_tags');

    if ($outcome === 'none') {
      \Enrove\Toast::success(__('Enrove Folios was reset.', 'enrove-folios'), $consumed);
    } elseif ($outcome === 'kept') {
      \Enrove\Toast::success(__('Enrove Folios was reset. Your folios were kept.', 'enrove-folios'), $consumed);
    } elseif ($outcome === 'deleted') {
      \Enrove\Toast::success(sprintf(
        /* translators: 1: number of folios, 2: number of folio pages, 3: number of collection tags — each already a phrase such as "3 folios". */
        __('Enrove Folios was reset. Deleted %1$s, %2$s and %3$s.', 'enrove-folios'),
        /* translators: %s: number of folios. */
        sprintf(_n('%s folio', '%s folios', $folios, 'enrove-folios'), number_format_i18n($folios)),
        /* translators: %s: number of folio pages. */
        sprintf(_n('%s page', '%s pages', $pages, 'enrove-folios'), number_format_i18n($pages)),
        /* translators: %s: number of collection tags. */
        sprintf(_n('%s collection tag', '%s collection tags', $tags, 'enrove-folios'), number_format_i18n($tags))
      ), $consumed);
    }
  }

  public function display_content()
  {
    $this->toast_reset_outcome();

    if (Start::is_needed()) {
      Start::display();
      return;
    }
    ?>
<div class="g-overview">
  <?php if (First_Run::should_offer()) {
    First_Run::display_overview_panel();
  } ?>
  <div class="g-overview__body">
    <div class="g-overview__columns">
      <?php Start::display_panel_for_more(); ?>
      <?php $this->display_folios(); ?>
    </div>
  </div>
  <?php // Already answered with a no, so it waits under what the page is for.
  if (First_Run::should_offer_return()) {
    First_Run::display_return_panel();
  } ?>
</div>
<?php
  }
}
