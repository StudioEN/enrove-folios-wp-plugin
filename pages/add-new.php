<?php
namespace Enrove\Pages;

use Enrove\Pages\Page;
use Enrove\Pages\Overview;
use Enrove\Menu\Menu_Manager;
use Enrove\Menu\Add_New_Menu_Item;
use Enrove\Utils\Request;
use Enrove\Contents\FolioPage\Import;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Starters;


if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}


class Add_New extends Page
{
  const PAGE_ID = 'enrove-add-new';
  const POST_TYPE = 'enrove_folio_page';

  public function __construct()
  {
    $this->add_post_action('enrove_create_folio', 'create_folio');

    add_action('enrove/menu/register', function (Menu_Manager $menu) {
      $menu->register(static::PAGE_ID, new Add_New_Menu_Item($this));
    }, Overview::MENU_PRIORITY + 20);

    add_action('admin_init', function () {
      global $plugin_page;
      if ($plugin_page !== static::PAGE_ID) {
        return;
      }
      wp_safe_redirect(Request::admin_url(All_Folios::PAGE_ID, array('open_add_new' => 1)));
      exit;
    });
  }

  public function create_folio()
  {
    // Hooked on admin_post_enrove_create_folio, so the action is already
    // known: the nonce is checked first, before any field is read.
    check_admin_referer('enrove_create_folio_action', 'enrove_nonce');

    if (!current_user_can('edit_posts')) {
      wp_die(esc_html__('You do not have permission to create folios.', 'enrove-folios'));
    }

    $themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    if (empty($themes)) {
      wp_die(esc_html__('No themes are available.', 'enrove-folios'));
    }

    $default_theme_id = (string) get_option('enrove_default_theme_id', '');
    if ($default_theme_id === '' || !isset($themes[$default_theme_id])) {
      $default_theme_id = (string) array_key_first($themes);
    }

    $choice = isset($_POST['themeId']) ? sanitize_text_field(wp_unslash($_POST['themeId'])) : $default_theme_id;
    $wp_theme = Catalog::read_choice($choice);
    $starter = $wp_theme !== '' && isset($_POST['starter']) ? sanitize_key(wp_unslash($_POST['starter'])) : Starters::BLANK;
    $theme_id = $wp_theme !== '' ? Catalog::THEME_ID : sanitize_key($choice);
    if ($wp_theme !== '' ? Catalog::get_problem($wp_theme) !== '' : !isset($themes[$theme_id])) {
      wp_die(esc_html__('Invalid theme selection.', 'enrove-folios'));
    }
    // Any theme shipping a sample-content.php can be seeded. The definition
    // is null for themes that ship none, which also disables the request.
    $sample_content = \Enrove\Themes\Themes_Manager::get_sample_content($theme_id);
    $starter_pages = Starters::get_pages($starter);
    if ($starter_pages) {
      $sample_content = array('subtitle' => '', 'folio_meta' => Starters::get_folio_meta($starter), 'pages' => $starter_pages);
    }
    // `seed_sample_content` is the current field; `seed_proposal_sample` is
    // the one this flow used while only enrove-proposal could be seeded, still
    // accepted so a form submitted from a cached page keeps working. The
    // paired hidden input means '0' arrives when the box is unticked.
    $seed_requested = !empty($starter_pages);
    foreach (array('seed_sample_content', 'seed_proposal_sample') as $field) {
      if (isset($_POST[$field]) && '1' === sanitize_key(wp_unslash($_POST[$field]))) {
        $seed_requested = true;
      }
    }
    $seed_sample_content = $sample_content !== null && $seed_requested;

    // Posts selected with Import posts and pages become the folio's pages, in the
    // place of sample content. The nonce checked above guards these fields
    // too; read_form() checks it again before it reads them.
    $import = isset($_POST['sources'])
      ? Import::read_form('enrove_create_folio_action', 'enrove_nonce')
      : array('items' => array(), 'refused' => 0);
    $importing = !empty($import['items']) || $import['refused'] > 0;
    if ($importing) {
      $seed_sample_content = false;
    }

    $default_status = (string) get_option('enrove_default_folio_status', 'draft');
    if (!in_array($default_status, ['draft', 'publish'], true)) {
      $default_status = 'draft';
    }

    // The default is a site setting, not permission to publish: a user who
    // may only edit (a Contributor) starts a draft, as core would give them.
    if ($default_status === 'publish' && !\Enrove\Pages\Folio::can_publish_folios()) {
      $default_status = 'draft';
    }

    // Seeded folios are scaffolding, not finished work. Even when the default
    // folio status is `publish`, starting from sample content forces a draft
    // so placeholder copy and stand-in imagery never go live by accident.
    // Applies to the folio and, via create_sample_pages(), to its pages.
    if ($seed_sample_content) {
      $default_status = 'draft';
    }

    // An explicit default folio title always wins. Left blank, the title comes
    // from the theme being created, so a magazine starts as "A New Issue" and
    // a proposal as "A New Proposal" rather than everything sharing one name.
    // Made from a single post, the folio is named after it.
    $title = trim((string) get_option('enrove_default_folio_title', ''));
    if ($title === '' && count($import['items']) === 1 && $import['items'][0]['post']->post_title !== '') {
      $title = $import['items'][0]['post']->post_title;
    }
    if ($title === '') {
      $title = $wp_theme !== '' ? Starters::get_folio_title($importing ? Starters::BLANK : $starter) : \Enrove\Themes\Themes_Manager::get_default_folio_title($theme_id);
    }

    $fields = array(
      'post_type' => 'enrove_folio',
      'post_status' => $default_status,
      'post_title' => $title,
      'post_name' => sanitize_title($title),
      'post_content' => '',
      'meta_input' => array(
        'theme_id' => $theme_id,
        'subtitle' => '',
        'use_folio' => '1',
        'show_logo' => '1',
        'copyright' => '',
      ),
    );

    if ($wp_theme !== '') {
      $fields['meta_input'][Catalog::META_THEME] = $wp_theme;
    }

    if ($theme_id === 'enrove-proposal') {
      $fields['meta_input']['proposal_show_in_page_nav'] = '1';
      $fields['meta_input']['proposal_color_scheme'] = 'default';
    }

    if ($seed_sample_content) {
      if ($sample_content['subtitle'] !== '') {
        $fields['meta_input']['subtitle'] = $sample_content['subtitle'];
      }
      foreach ($sample_content['folio_meta'] as $meta_key => $meta_value) {
        $fields['meta_input'][$meta_key] = $meta_value;
      }
    }

    // Slashed, as wp_insert_post() unslashes what it is given.
    $folio_id = wp_insert_post(wp_slash($fields));

    if (!is_wp_error($folio_id)) {
      if ($seed_sample_content) {
        $this->create_sample_pages((int) $folio_id, $default_status, $sample_content['pages']);
      }

      if ($importing) {
        // The pages take the folio's status: live with a published folio,
        // for a user who may publish them (Import::create_pages()).
        $page_ids = Import::create_pages((int) $folio_id, $import['items'], $default_status);
        $skipped = $import['refused'] + count($import['items']) - count($page_ids);
        wp_safe_redirect(Folio::get_edit_url((int) $folio_id, array(
          'tab_key' => 'pages',
          'bulk_action' => 'import',
          'bulk_count' => count($page_ids),
          'bulk_skipped' => $skipped > 0 ? $skipped : null,
          'bulk_live' => $page_ids && get_post_status($page_ids[0]) !== 'draft' ? 1 : null,
        )));
        exit;
      }

      wp_safe_redirect(Folio::get_edit_url((int) $folio_id));
      exit;
    }
    else {
      wp_die(esc_html($folio_id->get_error_message()));
    }
  }

  public function get_title()
  {
    return esc_html__('Add New', 'enrove-folios');
  }

  public function create_tabs()
  {
    return array();
  }

  /**
   * One theme card: thumbnail, name, Selected badge and a Preview link.
   *
   * Shared by the Add New picker and the folio editor's Change theme dialog,
   * so choosing a theme looks and behaves the same in both. Must sit inside a
   * `.g-folio__themes` radiogroup; enrove-main.js moves the selection.
   *
   * @param array $theme A Themes_Manager::get_all_themes() entry, or Catalog::describe().
   * @param bool  $is_tab_stop The one card Tab reaches: the selected one, or the first.
   */
  public static function display_theme_card(string $id, array $theme, bool $selected, bool $is_tab_stop): void
  {
    // Radius and border width are the stylesheet's — the inner corners are
    // derived from them there. Only the border colour changes per state, and
    // enrove-main.js swaps exactly these classes when the selection moves.
    $card_classes = 'g-folio__theme-option g-folio__theme-option--add-new relative cursor-pointer transition-all';
    $card_classes .= $selected ? ' border-indigo-600 ring-1 ring-indigo-600' : ' border-gray-200 hover:border-gray-300';
    echo '<div class="g-folio__theme-card-wrap">';
    echo '<button type="button" class="' . esc_attr($card_classes) . '"
               data-theme-id="' . esc_attr($id) . '"
               data-theme-name="' . esc_attr($theme['name']) . '"
               data-theme-thumbnail-url="' . esc_url($theme['thumbnail_url']) . '"
               data-theme-description="' . esc_attr($theme['description'] ?? '') . '"
               role="radio"
               aria-checked="' . ($selected ? 'true' : 'false') . '"
               tabindex="' . ($is_tab_stop ? '0' : '-1') . '">';
    echo '<div class="g-folio__theme-option-thumb overflow-hidden border-b border-gray-200">';
    if ($theme['thumbnail_url'] !== '') {
      echo '<img src="' . esc_url($theme['thumbnail_url']) . '" alt="" class="object-cover w-full h-full" loading="lazy" />';
    }
    echo '</div>';
    echo '<div class="g-folio__theme-option-name p-2 text-center text-sm font-medium text-gray-900 bg-gray-50/50">';
    echo esc_html($theme['name']);
    echo '</div>';
    echo '<span class="active-badge absolute -top-2 -right-2 inline-flex items-center rounded-full bg-indigo-600 px-2.5 py-0.5 text-xs font-medium text-white shadow-sm ring-2 ring-white ' . ($selected ? '' : 'hidden') . '">';
    echo esc_html__('Selected', 'enrove-folios');
    echo '</span>';
    echo '</button>';
    /* translators: %s: theme name */
    echo '<button type="button" class="g-theme-preview-btn" data-theme-id="' . esc_attr($id) . '" aria-label="' . esc_attr(sprintf(__('Preview %s theme', 'enrove-folios'), $theme['name'])) . '">';
    echo esc_html__('Preview', 'enrove-folios');
    echo '</button>';
    echo '</div>';
  }

  /**
   * Folio themes | WordPress themes. enrove-main.js shows the matching
   * [data-theme-kind-panel] elements of the same [data-theme-kinds].
   *
   * @param string $selected 'folio' or 'wordpress'.
   * @param array  $counts   Number of themes listed under each kind; a kind left out shows none.
   */
  public static function display_theme_kinds(string $selected, array $counts): void
  {
    $kinds = array(
      'folio' => __('Folio themes', 'enrove-folios'),
      'wordpress' => __('WordPress themes', 'enrove-folios'),
    );
    ?>
    <div class="g-import__types" role="radiogroup" data-theme-kind-control aria-label="<?php esc_attr_e('Kind of theme', 'enrove-folios'); ?>">
      <?php foreach ($kinds as $kind => $label): ?>
        <label class="g-import__type">
          <input type="radio" name="enrove_theme_kind" value="<?php echo esc_attr($kind); ?>" data-theme-kind <?php checked($selected, $kind); ?> />
          <span>
            <?php echo esc_html($label); ?>
            <?php if (isset($counts[$kind])): ?>
              <span class="g-import__type-count">(<?php echo esc_html(number_format_i18n($counts[$kind])); ?>)</span>
            <?php endif; ?>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <?php
  }

  /**
   * Both kinds of theme to choose from, behind display_theme_kinds(). Without
   * WordPress themes to offer, the folio themes alone.
   *
   * @param string $current      The chosen theme's card value; '' for none.
   * @param bool   $preselect_wp Select the first WordPress theme, so that its tab opens on a choice.
   */
  public static function display_theme_picker(string $current, bool $preselect_wp): void
  {
    $themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $kind = $current !== '' && !isset($themes[$current]) ? 'wordpress' : 'folio';
    $can_allow = current_user_can(Catalog::CAPABILITY);
    $wp_themes = array();
    foreach (Catalog::get_usable() as $slug => $theme) {
      $wp_themes[Catalog::get_choice((string) $slug)] = Catalog::describe($theme);
    }

    $has_kinds = $kind === 'wordpress' || $wp_themes || (Catalog::is_supported() && $can_allow);
    if ($has_kinds) {
      self::display_theme_kinds($kind, array('folio' => count($themes), 'wordpress' => count($wp_themes)));
    }

    $groups = array('folio' => $themes);
    if ($has_kinds) {
      $groups['wordpress'] = $wp_themes;
    }
    foreach ($groups as $group => $cards) {
      echo '<div data-theme-kind-panel="' . esc_attr($group) . '"' . ($group === $kind ? '' : ' hidden') . '>';
      if ($cards) {
        if ($group === 'wordpress') {
          echo '<p class="g-themes-kind__desc g-folio__themes-note">' . esc_html__('Save as PDF is not available with WordPress themes.', 'enrove-folios') . '</p>';
        }
        $first = (string) array_key_first($cards);
        $selected = isset($cards[$current]) ? $current : ($group === 'wordpress' && $preselect_wp ? $first : '');
        echo '<div class="g-folio__themes" role="radiogroup" aria-label="' . esc_attr($group === 'folio' ? __('Folio themes', 'enrove-folios') : __('WordPress themes', 'enrove-folios')) . '">';
        foreach ($cards as $id => $theme) {
          $id = (string) $id;
          self::display_theme_card($id, $theme, $id === $selected, $id === ($selected !== '' ? $selected : $first));
        }
        echo '</div>';
      } else {
        echo '<div class="g-themes-empty g-folio__themes-empty"><p>' . esc_html__('No WordPress themes are allowed for folios yet.', 'enrove-folios');
        if ($can_allow) {
          echo ' <a href="' . esc_url(Themes::get_kind_url('wordpress')) . '">' . esc_html__('Choose which to allow', 'enrove-folios') . '</a>';
        }
        echo '</p></div>';
      }
      echo '</div>';
    }
  }

  public function display__themes()
  {
    $themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $first_theme_id = '';
    if (!empty($themes)) {
      $saved_default = (string) get_option('enrove_default_theme_id', '');
      if ($saved_default !== '' && isset($themes[$saved_default])) {
        $first_theme_id = $saved_default;
      } else {
        $first_theme_id = (string) array_key_first($themes);
      }
    }

    if (empty($themes)) {
      echo '<p>' . esc_html__('No themes available. Please install a theme first.', 'enrove-folios') . '</p>';
      return;
    }

    // One toggle per theme that ships sample-content.php. Only the toggle for
    // the selected theme is visible; enrove-main.js swaps them on selection via
    // data-add-new-theme-target and re-enables the fields it un-hides.
    $sample_definitions = array();
    foreach (array_keys($themes) as $theme_id) {
      $definition = \Enrove\Themes\Themes_Manager::get_sample_content((string) $theme_id);
      if ($definition !== null) {
        $sample_definitions[(string) $theme_id] = $definition;
      }
    }
?>
<form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-enrove-import-target data-theme-kinds>
  <?php wp_nonce_field('enrove_create_folio_action', 'enrove_nonce'); ?>
  <input type="hidden" name="action" value="enrove_create_folio" />

  <?php self::display_theme_picker($first_theme_id, true); ?>
  <input type="hidden" id="g-add-new-theme-id" name="themeId" value="<?php echo esc_attr($first_theme_id)?>" />
  <div class="g-folio__theme-button">
    <?php
    // A WordPress.org install has no sample photos until they are downloaded
    // (see \Enrove\Pexels\Library). Seeding without them still works: inline
    // images fill in once the photos arrive, but page featured images are only
    // attached at seed time. Say so where the choice is made.
    $photos_missing = !empty(\Enrove\Pexels\Library::status()['missing']);
    foreach ($sample_definitions as $sample_theme_id => $sample) :
      $is_selected_theme = ($sample_theme_id === $first_theme_id);
      if ($photos_missing) {
        $sample['description'] = trim($sample['description'] . ' ' . __('The sample photos are not on this site yet. Download them from Settings → Imagery first to get the full sample, including each page’s featured image.', 'enrove-folios'));
      }
      // Fields in a hidden section start disabled so a no-JS submit cannot seed
      // the wrong theme's content; enrove-main.js re-enables the visible one.
      $field_disabled = !$is_selected_theme;
      $field_id = 'seed_sample_content_' . sanitize_key($sample_theme_id);
      ?>
    <div class="g-folio__sample-toggle<?php echo $is_selected_theme ? '' : ' hidden'; ?>"
      data-add-new-theme-target="<?php echo esc_attr($sample_theme_id); ?>" data-disable-hidden-fields="1">
      <label for="<?php echo esc_attr($field_id); ?>" class="g-folio__sample-label">
        <input type="hidden" name="seed_sample_content" value="0"<?php echo $field_disabled ? ' disabled="disabled"' : ''; ?> />
        <input type="checkbox" id="<?php echo esc_attr($field_id); ?>" name="seed_sample_content" value="1"
          class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"<?php echo $field_disabled ? ' disabled="disabled"' : ''; ?> />
        <?php echo esc_html($sample['label']); ?>
      </label>
      <?php if ($sample['description'] !== '') : ?>
      <?php /* The full sentence would crowd the footer, so it waits behind the
               icon. aria-label carries the same text as the bubble, so the
               description survives even when the tooltip script has not run. */ ?>
      <button type="button" class="g-folio__sample-info g-tooltip-button g-tooltip-button--wrap"
        aria-label="<?php echo esc_attr($sample['description']); ?>"
        data-tooltip-text="<?php echo esc_attr($sample['description']); ?>"<?php echo $field_disabled ? ' disabled="disabled"' : ''; ?>>
        <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
      </button>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php /* What a folio on a WordPress theme starts with, where a folio theme
             has its sample content. */ ?>
    <div class="g-folio__sample-toggle" data-theme-kind-panel="wordpress" hidden>
      <div class="g-import__types" role="radiogroup" aria-label="<?php esc_attr_e('Start with', 'enrove-folios'); ?>">
        <?php foreach (Starters::get_labels() as $starter => $label): ?>
        <label class="g-import__type">
          <input type="radio" name="starter" value="<?php echo esc_attr($starter); ?>" <?php checked($starter, Starters::BLANK); ?> />
          <span><?php echo esc_html($label); ?></span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if (Import::get_post_types()) : ?>
    <?php /* Starting from existing posts takes the sample toggle's place once
             they are selected: a folio starts one way or the other.
             enrove-import.js fills the summary and the sources[] fields. */ ?>
    <p class="g-folio__import-summary" data-enrove-import-summary hidden>
      <span data-enrove-import-summary-text></span>
      <button type="button" class="button-link" data-enrove-import-change><?php esc_html_e('Change', 'enrove-folios'); ?></button>
      <button type="button" class="button-link" data-enrove-import-clear><?php esc_html_e('Remove', 'enrove-folios'); ?></button>
    </p>
    <button type="button" class="button button-secondary" id="g-add-new-import-open"><?php esc_html_e('Import posts and pages…', 'enrove-folios'); ?></button>
    <div hidden data-enrove-import-fields></div>
    <?php endif; ?>
    <button type="submit" class="button button-primary">
      <?php echo esc_html__('Continue', 'enrove-folios'); ?>
    </button>
  </div>
</form>
<?php
  }

  /**
   * Create the folio pages defined by a theme's sample-content.php.
   *
   * @param string $status  Post status inherited from the new folio.
   * @param array  $pages   Normalised pages from Themes_Manager::get_sample_content().
   */
  private function create_sample_pages(int $folio_id, string $status, array $pages): void
  {
    $status = in_array($status, array('draft', 'publish', 'private', 'pending'), true) ? $status : 'draft';

    foreach ($pages as $index => $page) {
      // wp_insert_post() unslashes what it is given; the sample content is
      // not slashed, so a backslash in a block's attributes would be lost.
      $page_id = wp_insert_post(wp_slash(array(
        'post_type' => 'enrove_folio_page',
        'post_status' => $status,
        'post_title' => $page['title'],
        'post_content' => $page['content'],
        'menu_order' => $index + 1,
        'meta_input' => array(
          'folio_id' => $folio_id,
        ),
      )));

      if (is_wp_error($page_id) || !$page_id || empty($page['feature_image'])) {
        continue;
      }

      // Themes that build a hero from the featured image (magazine, newsletter)
      // ask for one by slug. Silently skipped when the placeholder pool has not
      // been curated yet — the page still gets its body content.
      $attachment_id = $this->get_sample_image_attachment_id((string) $page['feature_image']);
      if ($attachment_id > 0) {
        set_post_thumbnail((int) $page_id, $attachment_id);
      }
    }
  }

  /**
   * Attachment ID for a curated placeholder slug, importing it once if needed.
   *
   * The placeholder pool lives on disk rather than in the media library, so the
   * first seed that wants one copies it into uploads and tags the attachment
   * with `_enrove_pexels_slug` so later seeds reuse it instead of duplicating.
   *
   * @param string $slug  Manifest slug, e.g. 'ph-cityscape'.
   * @return int          0 when the file has not been curated or the import failed.
   */
  private function get_sample_image_attachment_id(string $slug): int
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

    $source = \Enrove\Themes\Themes_Manager::sample_image_path($slug);
    if ($source === '' || !is_readable($source)) {
      return 0; // Curation has not run — the page simply has no featured image.
    }

    $existing = get_posts(array(
      'post_type' => 'attachment',
      'post_status' => 'inherit',
      'posts_per_page' => 1,
      'fields' => 'ids',
      'no_found_rows' => true,
      'meta_key' => '_enrove_pexels_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-row lookup of an imported sample image, run only while seeding a new folio.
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

    update_post_meta((int) $attachment_id, '_enrove_pexels_slug', $slug);

    // Alt text comes from the Pexels manifest when it exists; never fatal when
    // the integration or credits.json is absent.
    if (class_exists('\Enrove\Pexels\Credits')) {
      $credit = \Enrove\Pexels\Credits::get($slug);
      $alt = is_array($credit) && !empty($credit['alt']) ? sanitize_text_field((string) $credit['alt']) : '';
      if ($alt !== '') {
        update_post_meta((int) $attachment_id, '_wp_attachment_image_alt', $alt);
      }
    }

    $resolved[$slug] = (int) $attachment_id;

    return $resolved[$slug];
  }

  /**
   * Never reached: admin_init sends this retired screen to All Folios, whose
   * Add New dialog renders display__themes().
   */
  public function display_content()
  {
  }
}
