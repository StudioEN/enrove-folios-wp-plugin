<?php
namespace Enrove\Pages;
use Enrove\Fields\FolioFields;
use Enrove\Pages\Page;
use Enrove\Pages\Overview;
use Enrove\Menu\Menu_Manager;
use Enrove\Menu\Folio_Menu_Item;
use Enrove\List_Tables\Folio_Page_List_Table;
use Enrove\List_Tables\Folio_List_Table;
use Enrove\Themes\Default_Themes;
use Enrove\Contents\FolioPage\Content as Folio_Page_Content;
use Enrove\Contents\FolioPage\Publishing as Folio_Page_Publishing;
use Enrove\Contents\FolioPage\Import as Folio_Page_Import;
use Enrove\Utils\Request;
use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Identity;
use Enrove\Wp_Themes\Styles;



if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

class Folio extends Page
{
  const PAGE_ID = 'enrove-folio';
  const POST_TYPE = 'enrove_folio_page';
  /** save_folio() status for Save and autosave: whatever the folio has now. */
  const KEEP_STATUS = '__keep__';
  /** Nonce action of the folio form, per folio; see get_save_nonce_action(). */
  const SAVE_NONCE = 'enrove_save_folio';

  private $folio;
  private $fields;
  /** What the header's Publish/Unpublish confirms: kind and page count; see create_header_buttons(). */
  private $publish_confirm = null;

  public function __construct()
  {
    $this->add_post_action('save_enrove_folio_draft', 'save_folio_draft');
    $this->add_post_action('save_enrove_folio', 'save_folio_publish');
    $this->add_post_action('save_enrove_folio_manual', 'save_folio_manual');
    $this->add_post_action('save_enrove_folio_unpublish', 'save_folio_unpublish');
    $this->add_post_action('auto_save_enrove_folio', 'auto_save_folio');
    $this->add_post_action('enrove_import_pages', 'import_pages');

    add_action('wp_ajax_enrove_folio_inline_save', [$this, 'inline_save']);

    add_action('enrove/menu/register', function (Menu_Manager $menu) {
      $menu->register(static::PAGE_ID, new Folio_Menu_Item($this));
    }, Overview::MENU_PRIORITY + 20);

    add_action('current_screen', function () {
      global $plugin_page;
      if ($plugin_page !== static::PAGE_ID) {
        return;
      }

      // The folio is named only by a signed link (Utils\Request), and
      // get_folio_fields() opens it only for a user who may edit it. Anything
      // else (an old bookmark, an expired link) goes back to All Folios.
      if (!$this->get_folio_fields()) {
        $this->redirect_to_all_folios('folio_link');
      }

      $this->create_header_buttons((int) $this->folio->ID);

      // A bulk action redirects, so it runs before the admin header prints.
      if ($this->current_tab() === 'pages') {
        $this->process_pages_tab_bulk_action(
          (int) $this->folio->ID,
          $this->get_pages_tab_current_status(),
          $this->get_pages_tab_search_term(),
          $this->get_pages_tab_current_orderby(),
          $this->get_pages_tab_current_order(),
          $this->get_pages_tab_current_paged()
        );
      }
    });
  }

  /**
   * The signed URL of the folio editor for one folio.
   *
   * @param int   $folio_id
   * @param array $args     More query arguments (tab_key, list state).
   * @return string Unescaped; escape it where it is printed.
   */
  public static function get_edit_url($folio_id, array $args = array())
  {
    return Request::admin_url(static::PAGE_ID, array_merge(array('folio_id' => (int) $folio_id), $args));
  }

  /**
   * The folio form's nonce action. It names the folio, so a nonce issued for
   * one folio's form does not save another.
   *
   * @param int $folio_id
   * @return string
   */
  public static function get_save_nonce_action($folio_id)
  {
    return self::SAVE_NONCE . '_' . (int) $folio_id;
  }

  /**
   * The header's buttons for the open folio. Built on this screen only, from
   * the folio get_folio_fields() verified, not on every request.
   *
   * @param int $folio_id
   */
  private function create_header_buttons($folio_id)
  {
    $folio_copy_link = '';
    $is_published = false;
    if ($folio_id > 0) {
      $folio_post = get_post($folio_id);
      if ($folio_post && $folio_post->post_type === 'enrove_folio' && $folio_post->post_status === 'publish') {
        $is_published = true;
      }

      // A published folio shares its public URL. A draft has none that
      // works yet — its pretty URL is a 404 to everyone — so it shares the
      // preview URL, which opens for anyone signed in who can edit it.
      $folio_copy_link = $is_published ? (string) Utils::get_folio_permalink($folio_post, '') : '';
      if ($folio_copy_link === '') {
        $folio_copy_link = (string) Utils::get_folio_permalink_by_id($folio_id);
      }
    }

    $copy_link_label = $is_published
      ? __('Copy public link', 'enrove-folios')
      : __('Copy preview link (editors only)', 'enrove-folios');
    $copied_link_label = $is_published
      ? __('Link copied', 'enrove-folios')
      : __('Preview link copied', 'enrove-folios');

    $preview_text = $is_published ? __('View', 'enrove-folios') : __('Preview', 'enrove-folios');
    $preview_tooltip_text = $is_published ? __('View Folio', 'enrove-folios') : __('Preview Folio', 'enrove-folios');
    $preview_link = $is_published
      ? $folio_copy_link
      : Utils::get_folio_permalink_by_id($folio_id);
    $publish_button_type = $is_published ? 'secondary' : 'primary';
    $publish_button_action = $is_published ? 'save_enrove_folio_unpublish' : 'save_enrove_folio';
    if ($is_published) {
      $publish_button_text = __('Unpublish', 'enrove-folios');
      $publish_button_labels = array(__('Unpublishing...', 'enrove-folios'), __('Unpublished', 'enrove-folios'), __('Unpublish failed', 'enrove-folios'));
    } elseif (self::can_publish_folios()) {
      $publish_button_text = __('Publish', 'enrove-folios');
      $publish_button_labels = array(__('Publishing...', 'enrove-folios'), __('Published', 'enrove-folios'), __('Publish failed', 'enrove-folios'));
    } else {
      // save_folio() turns their Publish into Pending, so the button says so.
      $publish_button_text = __('Submit for Review', 'enrove-folios');
      $publish_button_labels = array(__('Submitting...', 'enrove-folios'), __('Submitted', 'enrove-folios'), __('Submit failed', 'enrove-folios'));
    }
    // What the button says while it works and after; read by enrove-main.js.
    $publish_button_attrs = array(
      'form' => 'g-folio-form',
      'data-saving-text' => $publish_button_labels[0],
      'data-saved-text' => $publish_button_labels[1],
      'data-error-text' => $publish_button_labels[2],
    );

    // Publishing and unpublishing change every page's status as well
    // (Contents\FolioPage\Publishing), so both ask first and say how many.
    // A Contributor's Submit for Review changes no page, and does not.
    if ($folio_id > 0 && ($is_published || self::can_publish_folios())) {
      $page_count = $is_published
        ? count(Folio_Page_Publishing::get_pages($folio_id, Folio_Page_Publishing::LIVE_PAGE_STATUSES))
        : count(Folio_Page_Publishing::get_pages_to_publish($folio_id));
      $this->publish_confirm = array(
        'kind' => $is_published ? 'unpublish' : 'publish',
        'count' => $page_count,
      );
      $publish_button_attrs['data-enrove-publish-confirm'] = '';
      $publish_button_attrs['aria-haspopup'] = 'dialog';
    }

    $this->left_button_items = [
      array(
        'text' => __('Add Page', 'enrove-folios'),
        'type' => '',
        // Carries the nonce that Folio_Page_Content::verify_add_page_link()
        // checks before the new page is linked to this folio.
        'link' => Folio_Page_Content::get_add_page_url($folio_id),
        // At phone width Add Page, its menu, Preview and Copy link go into the
        // More actions menu (Page::display_overflow_menu()); Save and Publish stay.
        'overflow' => true,
        // A split button (Page::print_split_button()): the other way to add pages.
        'menu_label' => __('More ways to add pages', 'enrove-folios'),
        'menu' => array(
          array(
            'text' => __('Import posts and pages…', 'enrove-folios'),
            // Opens the import dialog (display_import_dialog(), enrove-import.js).
            'action' => 'open_enrove_import',
            'attrs' => array(
              'id' => 'g-folio-import-open',
              'aria-haspopup' => 'dialog',
              'aria-controls' => 'g-import-modal',
            ),
          ),
        ),
      ),
    ];

    $this->right_button_items = [
      array(
        'text' => $preview_text,
        'type' => 'secondary',
        'ui' => 'wp',
        'link' => $preview_link,
        'overflow' => true,
        'class' => 'g-tooltip-button',
        'attrs' => array(
          'id' => 'g-folio-preview-link',
          'title' => $preview_tooltip_text,
          'data-tooltip-text' => $preview_tooltip_text,
          'aria-label' => $preview_tooltip_text,
        ),
      ),
      array(
        'text' => __('Save', 'enrove-folios'),
        'type' => 'secondary',
        'ui' => 'wp',
        'action' => 'save_enrove_folio_manual',
        'attrs' => array(
          'id' => 'g-folio-save',
          'form' => 'g-folio-form',
          'data-enrove-save-idle' => __('Nothing to save — every change is already saved.', 'enrove-folios'),
        ),
      ),
      array(
        'text' => $publish_button_text,
        'type' => $publish_button_type,
        'ui' => 'wp',
        'action' => $publish_button_action,
        'attrs' => $publish_button_attrs,
      ),
      array(
        'text' => __('Copy link', 'enrove-folios'),
        'type' => 'secondary',
        'ui' => 'wp',
        'action' => 'copy_enrove_folio_link',
        'button_type' => 'button',
        'icon' => 'dashicons-admin-links',
        'overflow' => true,
        'menu_text' => $copy_link_label,
        'class' => 'g-tooltip-button',
        'attrs' => array(
          'id' => 'g-copy-folio-link',
          'aria-label' => $copy_link_label,
          'data-copy-link' => $folio_copy_link,
          'data-copy-text' => $copy_link_label,
          'data-copied-text' => $copied_link_label,
          'data-tooltip-text' => $copy_link_label,
        ),
      )
    ];

    // The other way to hand the folio on: Copy link's menu, so that it adds no
    // button to a header that is full at tablet width.
    $print_url = $folio_id > 0 ? Utils::get_folio_print_url($folio_id) : '';
    if ($print_url !== '') {
      $this->right_button_items[3]['menu_label'] = __('More ways to share', 'enrove-folios');
      $this->right_button_items[3]['menu'] = array(
        array(
          'text' => __('Save as PDF…', 'enrove-folios'),
          'link' => $print_url,
          'attrs' => array(
            'target' => '_blank',
            'rel' => 'noopener',
          ),
        ),
      );
    }
  }

  public function inline_save()
  {
    global $mode;

    check_ajax_referer('inlineeditnonce', '_inline_edit');

    if (!isset($_POST['post_ID']) || !intval(wp_unslash($_POST['post_ID']))) {
      wp_die();
    }

    $post_id = intval(wp_unslash($_POST['post_ID']));


    $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : '';
    if ('page' === $post_type) {
      if (!current_user_can('edit_page', $post_id)) {
        wp_die(esc_html__('Sorry, you are not allowed to edit this page.', 'enrove-folios'));
      }
    } else {
      if (!current_user_can('edit_post', $post_id)) {
        wp_die(esc_html__('Sorry, you are not allowed to edit this post.', 'enrove-folios'));
      }
    }

    $last = wp_check_post_lock($post_id);
    if ($last) {
      $last_user = get_userdata($last);
      $last_user_name = $last_user ? $last_user->display_name : __('Someone', 'enrove-folios');

      /* translators: %s: User's display name. */
      $msg_template = __('Saving is disabled: %s is currently editing this post.', 'enrove-folios');

      if ('page' === $post_type) {
        /* translators: %s: User's display name. */
        $msg_template = __('Saving is disabled: %s is currently editing this page.', 'enrove-folios');
      }

      printf(esc_html($msg_template), esc_html($last_user_name));
      wp_die();
    }

    $post = get_post($post_id, ARRAY_A);

    // The fields Quick Edit sends, each read as what it is, never the whole
    // request. Content and excerpt come from the database: Quick Edit does not
    // change them.
    $data = array(
      'post_ID' => $post_id,
      'content' => $post['post_content'],
      'excerpt' => $post['post_excerpt'],
      'user_ID' => get_current_user_id(),
    );
    foreach (array('post_title', 'post_password', 'page_template') as $key) {
      if (isset($_POST[$key])) {
        $data[$key] = sanitize_text_field(wp_unslash($_POST[$key]));
      }
    }
    if (isset($_POST['post_name'])) {
      $data['post_name'] = sanitize_title(wp_unslash($_POST['post_name']));
    }
    foreach (array('_status', 'keep_private', 'comment_status', 'ping_status', 'post_format', 'sticky', 'edit_date') as $key) {
      if (isset($_POST[$key])) {
        $data[$key] = sanitize_key(wp_unslash($_POST[$key]));
      }
    }
    foreach (array('post_author', 'post_parent') as $key) {
      if (isset($_POST[$key])) {
        $data[$key] = absint(wp_unslash($_POST[$key]));
      }
    }
    if (isset($_POST['menu_order'])) {
      $data['menu_order'] = intval(wp_unslash($_POST['menu_order']));
    }
    // touch_time()'s fields, and the hidden copies core compares them with to
    // see whether the date was changed.
    foreach (array('aa', 'mm', 'jj', 'hh', 'mn', 'ss') as $unit) {
      foreach (array($unit, 'hidden_' . $unit) as $key) {
        if (isset($_POST[$key])) {
          $data[$key] = (string) absint(wp_unslash($_POST[$key]));
        }
      }
    }
    if (isset($_POST['post_category']) && is_array($_POST['post_category'])) {
      $data['post_category'] = array_map('absint', wp_unslash($_POST['post_category']));
    }
    // A hierarchical taxonomy sends term IDs, a flat one a comma-separated
    // list of names.
    if (isset($_POST['tax_input']) && is_array($_POST['tax_input'])) {
      $data['tax_input'] = array();
      foreach (map_deep(wp_unslash($_POST['tax_input']), 'sanitize_text_field') as $taxonomy => $terms) {
        $data['tax_input'][sanitize_key($taxonomy)] = is_array($terms) ? array_map('absint', $terms) : $terms;
      }
    }

    if (isset($data['post_parent'])) {
      $data['parent_id'] = $data['post_parent'];
    }

    // Status.
    if (isset($data['keep_private']) && 'private' === $data['keep_private']) {
      $data['visibility'] = 'private';
      $data['post_status'] = 'private';
    } elseif (isset($data['_status'])) {
      $data['post_status'] = $data['_status'];
    }

    // A page goes live with its folio (Contents\FolioPage\Publishing), which
    // would save this as a draft; the row says why instead.
    $requested_status = isset($data['post_status']) ? $data['post_status'] : '';
    if (
      $post['post_type'] === 'enrove_folio_page'
      && in_array($requested_status, Folio_Page_Publishing::LIVE_PAGE_STATUSES, true)
      && !Folio_Page_Publishing::is_folio_live((int) get_post_meta($post_id, 'folio_id', true))
    ) {
      esc_html_e('Publish the folio first. Its pages go live with it.', 'enrove-folios');
      wp_die();
    }

    if (empty($data['comment_status'])) {
      $data['comment_status'] = 'closed';
    }

    if (empty($data['ping_status'])) {
      $data['ping_status'] = 'closed';
    }

    // Exclude terms from taxonomies that are not supposed to appear in Quick Edit.
    if (!empty($data['tax_input'])) {
      foreach ($data['tax_input'] as $taxonomy => $terms) {
        $tax_object = get_taxonomy($taxonomy);
        /** This filter is documented in wp-admin/includes/class-wp-posts-list-table.php */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own Quick Edit filter, applied exactly as wp_ajax_inline_save() does so other plugins' settings are honoured.
        if (!apply_filters('quick_edit_show_taxonomy', $tax_object->show_in_quick_edit, $taxonomy, $post['post_type'])) {
          unset($data['tax_input'][$taxonomy]);
        }
      }
    }

    // Hack: wp_unique_post_slug() doesn't work for drafts, so we will fake that our post is published.
    if (!empty($data['post_name']) && in_array($post['post_status'], array('draft', 'pending'), true)) {
      $post['post_status'] = 'publish';
      $data['post_name'] = wp_unique_post_slug($data['post_name'], $post['ID'], $post['post_status'], $post['post_type'], $post['post_parent']);
    }

    // Update the post. edit_post() expects slashed data, as $_POST is.
    edit_post(wp_slash($data));

    $saved_post = get_post($post_id);
    $saved_post_type = $saved_post ? $saved_post->post_type : static::POST_TYPE;

    if ($saved_post_type === 'enrove_folio') {
      $table = new Folio_List_Table($this, 'enrove_folio');
    } else {
      $table = new Folio_Page_List_Table($this, static::POST_TYPE);
    }

    $post_view = isset($_POST['post_view']) ? sanitize_key(wp_unslash($_POST['post_view'])) : '';
    $mode = 'excerpt' === $post_view ? 'excerpt' : 'list';

    $level = 0;
    if (is_post_type_hierarchical($table->screen->post_type)) {
      $request_post = array($saved_post);
      $parent = $request_post[0]->post_parent;

      while ($parent > 0) {
        $parent_post = get_post($parent);
        $parent = $parent_post->post_parent;
        $level++;
      }
    }

    $table->ajax_rows(array($saved_post), $level);

    wp_die();
  }

  public function get_fields()
  {
    return $this->get_folio_fields();
  }

  public function get_folio_fields()
  {
    if ($this->folio === null) {
      $id = Request::int('folio_id');
      $post = $id > 0 ? get_post($id) : null;

      // The screen needs only edit_posts, so a Contributor reaches it; as in
      // core, they may open only folios they can edit, not others' drafts.
      if (
        $post instanceof \WP_Post
        && $post->post_type === 'enrove_folio'
        && in_array($post->post_status, array('draft', 'publish', 'pending', 'private'), true)
        && current_user_can('edit_post', $post->ID)
      ) {
        $this->folio = $post;
        $this->fields = new FolioFields($this->folio);
      }
    }

    return $this->fields;
  }

  /**
   * The open folio's ID, once get_folio_fields() has verified it; else 0.
   *
   * @return int
   */
  public function get_folio_id()
  {
    $this->get_folio_fields();

    return $this->folio instanceof \WP_Post ? (int) $this->folio->ID : 0;
  }

  /**
   * The open tab: one this folio has, or Setup.
   *
   * @return string
   */
  private function current_tab()
  {
    return Request::choice('tab_key', array_keys((array) $this->get_tabs()), 'setup');
  }

  /**
   * @param string $notice All_Folios notice to show there, e.g. 'folio_link'.
   */
  public function redirect_to_all_folios($notice = '')
  {
    wp_safe_redirect(Request::admin_url(All_Folios::PAGE_ID, array('enrove_notice' => $notice)));
    exit;
  }

  /**
   * The Import posts and pages dialog's form: copies the posts it names into this
   * folio as draft pages (Contents\FolioPage\Import), then opens the Pages
   * tab, which reports how many (queue_pages_tab_bulk_toast()).
   */
  public function import_pages()
  {
    // The nonce names the folio, so its ID is read first.
    $folio_id = isset($_POST['folio_id']) ? absint(wp_unslash($_POST['folio_id'])) : 0;
    check_admin_referer(Folio_Page_Import::get_form_nonce_action($folio_id), Folio_Page_Import::FORM_NONCE_FIELD);

    if (!$folio_id || get_post_type($folio_id) !== 'enrove_folio' || !current_user_can('edit_post', $folio_id)) {
      wp_die(
        esc_html__('Sorry, you are not allowed to add a page to that folio.', 'enrove-folios'),
        '',
        array('response' => 403, 'back_link' => true)
      );
    }

    $form = Folio_Page_Import::read_form(Folio_Page_Import::get_form_nonce_action($folio_id), Folio_Page_Import::FORM_NONCE_FIELD);
    $page_ids = Folio_Page_Import::create_pages($folio_id, $form['items'], 'draft');
    $skipped = $form['refused'] + count($form['items']) - count($page_ids);

    wp_safe_redirect($this->build_pages_tab_url($folio_id, array(
      'bulk_action' => 'import',
      'bulk_count' => count($page_ids),
      'bulk_skipped' => $skipped > 0 ? $skipped : null,
    )));
    exit;
  }

  public function save_folio_draft()
  {
    $this->save_folio('draft');
  }

  public function save_folio_publish()
  {
    $this->save_folio('publish');
  }

  public function save_folio_unpublish()
  {
    $this->save_folio('draft');
  }

  public function save_folio_manual()
  {
    $this->save_folio(self::KEEP_STATUS);
  }

  public function auto_save_folio()
  {
    $this->save_folio(self::KEEP_STATUS);
  }

  private function get_current_folio_status($id, $fallback_status = 'draft')
  {
    if (!$id) {
      return $fallback_status;
    }

    $post = get_post($id);
    if (!$post || $post->post_type !== 'enrove_folio') {
      return $fallback_status;
    }

    $status = get_post_status($post);
    if (!is_string($status) || $status === '' || $status === 'trash') {
      return $fallback_status;
    }

    return $status;
  }

  public function save_folio($post_status = 'publish')
  {
    if (!is_string($post_status) || empty($post_status)) {
      $post_status = 'publish';
    }

    // The nonce is the folio's own, so its ID is read first; nothing else is
    // read before the check.
    $id = isset($_POST['folio_id']) ? absint(wp_unslash($_POST['folio_id'])) : 0;
    check_admin_referer(self::get_save_nonce_action($id), 'enrove_nonce');

    if (!$id) {
      wp_send_json(array('code' => 400, 'message' => __('Missing folio ID.', 'enrove-folios')));
      return;
    }

    if (!current_user_can('edit_post', $id)) {
      wp_send_json(array('code' => 403, 'message' => __('Sorry, you are not allowed to edit this folio.', 'enrove-folios')));
      return;
    }

    $folio_post = get_post($id);
    if (!$folio_post || $folio_post->post_type !== 'enrove_folio') {
      wp_send_json(array('code' => 404, 'message' => __('Folio not found.', 'enrove-folios')));
      return;
    }

    // Save and autosave keep the status the folio has. It is looked up only
    // now, once the nonce and the user's right to edit this folio are checked.
    if ($post_status === self::KEEP_STATUS) {
      $post_status = $this->get_current_folio_status($id, 'draft');
    }

    // edit_post is not permission to publish. As in core, a Contributor's
    // Publish is a submission for review, and their pages stay as they are.
    if ($post_status === 'publish' && !self::can_publish_folios()) {
      $post_status = 'pending';
    }

    $fields = new FolioFields($folio_post);

    $post_title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : $fields->title;
    $post_author = $fields->author;
    $subtitle = isset($_POST['subtitle']) ? sanitize_text_field(wp_unslash($_POST['subtitle'])) : $fields->subtitle;
    // Fields a folio on a WordPress theme does not show are not sent, and keep
    // what they hold: with "Hide byline" chosen, that is 0.
    $stored_byline = (string) $fields->show_byline === '0' ? 0 : (int) $fields->byline;
    $byline = isset($_POST['byline']) ? intval(wp_unslash($_POST['byline'])) : $stored_byline;
    if ($byline <= 0) {
      $byline = 0;
      $show_byline = '0';
    } elseif (!get_userdata($byline)) {
      $byline = $post_author;
      $show_byline = '1';
    } else {
      $show_byline = '1';
    }
    $copyright = isset($_POST['copyright']) ? sanitize_text_field(wp_unslash($_POST['copyright'])) : $fields->copyright;
    $use_folio = isset($_POST['use_folio']) ? sanitize_key(wp_unslash($_POST['use_folio'])) : $fields->use_folio;
    $use_folio = $use_folio === '1' ? '1' : '0';
    $show_logo = isset($_POST['show_logo']) ? sanitize_key(wp_unslash($_POST['show_logo'])) : $fields->show_logo;
    $show_logo = $show_logo === '1' ? '1' : '0';
    $show_pdf_link = isset($_POST['show_pdf_link']) ? sanitize_key(wp_unslash($_POST['show_pdf_link'])) : $fields->show_pdf_link;
    $show_pdf_link = $show_pdf_link === '1' ? '1' : '0';
    $theme_choice = isset($_POST['theme_id']) ? sanitize_text_field(wp_unslash($_POST['theme_id'])) : '';
    $stored_wp_theme = Catalog::get_folio_theme($id);
    $wp_theme = $theme_choice !== '' ? Catalog::read_choice($theme_choice) : $stored_wp_theme;
    // A folio keeps a theme that has become unusable until it is given another.
    if ($wp_theme !== '' && $wp_theme !== $stored_wp_theme && Catalog::get_problem($wp_theme) !== '') {
      wp_send_json(array('code' => 403, 'message' => __('That theme cannot be used for folios. Reload the page and choose another.', 'enrove-folios')));
      return;
    }
    if ($wp_theme !== '') {
      $theme_id = Catalog::THEME_ID;
    } else {
      $theme_id = $theme_choice !== '' ? sanitize_key($theme_choice) : $fields->theme_id;
    }
    $header_font = isset($_POST['header_font']) ? sanitize_key(wp_unslash($_POST['header_font'])) : $fields->header_font;
    $header_font = Utils::normalize_primary_font_key($header_font);
    $body_font = isset($_POST['body_font']) ? sanitize_key(wp_unslash($_POST['body_font'])) : $fields->body_font;
    $body_font = Utils::normalize_primary_font_key($body_font);
    $on_this_page_label = isset($_POST['on_this_page_label']) ? sanitize_text_field(wp_unslash($_POST['on_this_page_label'])) : $fields->on_this_page_label;
    $on_this_page_label = Utils::sanitize_on_this_page_label($on_this_page_label);
    $proposal_version = isset($_POST['proposal_version']) ? sanitize_text_field(wp_unslash($_POST['proposal_version'])) : (string) ($fields->proposal_version ?? '');

    // Auto-increment version on explicit publish if the user didn't manually change it.
    $is_explicit_publish = isset($_POST['action']) && sanitize_key(wp_unslash($_POST['action'])) === 'save_enrove_folio';
    $stored_version = (string) ($fields->proposal_version ?? '');
    if ($is_explicit_publish && $proposal_version === $stored_version && preg_match('/^(v?)(\d+)\.(\d+)$/', $proposal_version, $m)) {
      $proposal_version = $m[1] . $m[2] . '.' . ((int) $m[3] + 1);
    }

    $proposal_status = $this->get_folio_status_label($post_status);
    $proposal_prepared_for = isset($_POST['proposal_prepared_for']) ? sanitize_text_field(wp_unslash($_POST['proposal_prepared_for'])) : (string) ($fields->proposal_prepared_for ?? '');
    $proposal_prepared_by = isset($_POST['proposal_prepared_by']) ? sanitize_text_field(wp_unslash($_POST['proposal_prepared_by'])) : (string) ($fields->proposal_prepared_by ?? '');
    $proposal_contact_email = isset($_POST['proposal_contact_email']) ? sanitize_email(wp_unslash($_POST['proposal_contact_email'])) : (string) ($fields->proposal_contact_email ?? '');
    $proposal_contact_name = isset($_POST['proposal_contact_name']) ? sanitize_text_field(wp_unslash($_POST['proposal_contact_name'])) : (string) ($fields->proposal_contact_name ?? '');
    $proposal_contact_role = isset($_POST['proposal_contact_role']) ? sanitize_text_field(wp_unslash($_POST['proposal_contact_role'])) : (string) ($fields->proposal_contact_role ?? '');
    $proposal_contact_phone = isset($_POST['proposal_contact_phone']) ? sanitize_text_field(wp_unslash($_POST['proposal_contact_phone'])) : (string) ($fields->proposal_contact_phone ?? '');
    $proposal_contact_linkedin = isset($_POST['proposal_contact_linkedin']) ? esc_url_raw(wp_unslash($_POST['proposal_contact_linkedin'])) : (string) ($fields->proposal_contact_linkedin ?? '');
    $proposal_contacts = isset($_POST['proposal_contacts']) ? sanitize_textarea_field(wp_unslash($_POST['proposal_contacts'])) : (string) ($fields->proposal_contacts ?? '');
    $proposal_client_name = isset($_POST['proposal_client_name']) ? sanitize_text_field(wp_unslash($_POST['proposal_client_name'])) : (string) ($fields->proposal_client_name ?? '');
    $proposal_client_logo_url = isset($_POST['proposal_client_logo_url']) ? esc_url_raw(wp_unslash($_POST['proposal_client_logo_url'])) : (string) ($fields->proposal_client_logo_url ?? '');
    $proposal_date = isset($_POST['proposal_date']) ? sanitize_text_field(wp_unslash($_POST['proposal_date'])) : (string) ($fields->proposal_date ?? '');
    if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $proposal_date)) {
      $proposal_date = '';
    }
    $proposal_show_in_page_nav = isset($_POST['proposal_show_in_page_nav']) ? sanitize_key(wp_unslash($_POST['proposal_show_in_page_nav'])) : (string) ($fields->proposal_show_in_page_nav ?? '1');
    $proposal_show_in_page_nav = $proposal_show_in_page_nav === '0' ? '0' : '1';
    $proposal_color_scheme = isset($_POST['proposal_color_scheme']) ? sanitize_key(wp_unslash($_POST['proposal_color_scheme'])) : (string) ($fields->proposal_color_scheme ?? 'default');
    $proposal_color_scheme = $proposal_color_scheme === 'dynamic' ? 'dynamic' : 'default';
    $proposal_open_text = isset($_POST['proposal_open_text']) ? sanitize_text_field(wp_unslash($_POST['proposal_open_text'])) : (string) ($fields->proposal_open_text ?? '');
    // A missing field means 'keep existing', like the images below: the Pages
    // tab publishes without the Setup fields, and must not clear the tags.
    $collection_tag_names = null;
    if (isset($_POST['collection_tags'])) {
      $collection_tags_raw = sanitize_text_field(wp_unslash($_POST['collection_tags']));
      $collection_tag_names = array_values(array_unique(array_filter(array_map('trim', explode(',', $collection_tags_raw)))));
    }

    // feature_image_id: empty-string means 'clear image', positive int means 'set image'.
    // A missing or null field means 'keep existing' — we do NOT delete in that case.
    $feature_image_id = isset($_POST['feature_image_id']) ? intval(wp_unslash($_POST['feature_image_id'])) : -1;
    $logo_id = isset($_POST['logo_id']) ? intval(wp_unslash($_POST['logo_id'])) : -1;

    // Derive slug from title and ensure it is unique for this post.
    $desired_slug = sanitize_title($post_title);
    $post_name = wp_unique_post_slug(
      $desired_slug,
      $id,
      $post_status,
      'enrove_folio',
      0
    );

    $update_args = array(
      'ID' => $id,
      'post_status' => $post_status,
      // post_password is left out on purpose, so a password set in Quick Edit
      // stays: this screen has no field for it, and sending an empty one here
      // made a protected folio public on its next save.
      'post_title' => $post_title,
      'post_name' => $post_name,
      'post_author' => $post_author,
      'post_content' => '',
      'meta_input' => array(
        'theme_id' => $theme_id,
        'subtitle' => $subtitle,
        'byline' => $byline,
        'show_byline' => $show_byline,
        'copyright' => $copyright,
        'use_folio' => $use_folio,
        'show_logo' => $show_logo,
        'show_pdf_link' => $show_pdf_link,
        // Keep legacy `fonts` synced for existing theme CSS/older installs.
        'fonts' => $body_font,
        'header_font' => $header_font,
        'body_font' => $body_font,
        'on_this_page_label' => $on_this_page_label,
        'proposal_version' => $proposal_version,
        'proposal_status' => $proposal_status,
        'proposal_prepared_for' => $proposal_prepared_for,
        'proposal_prepared_by' => $proposal_prepared_by,
        'proposal_contact_email' => $proposal_contact_email,
        'proposal_contact_name' => $proposal_contact_name,
        'proposal_contact_role' => $proposal_contact_role,
        'proposal_contact_phone' => $proposal_contact_phone,
        'proposal_contact_linkedin' => $proposal_contact_linkedin,
        'proposal_contacts' => $proposal_contacts,
        'proposal_client_name' => $proposal_client_name,
        'proposal_client_logo_url' => $proposal_client_logo_url,
        'proposal_date' => $proposal_date,
        'proposal_show_in_page_nav' => $proposal_show_in_page_nav,
        'proposal_color_scheme' => $proposal_color_scheme,
        'proposal_open_text' => $proposal_open_text,
      )
    );

    if ($wp_theme !== '') {
      $update_args['meta_input'] += array(Catalog::META_THEME => $wp_theme) + $this->read_wp_theme_fields($id, $stored_wp_theme);
    }

    $folio_result = wp_update_post($update_args);

    if (!is_wp_error($folio_result) && $collection_tag_names !== null) {
      wp_set_object_terms($id, $collection_tag_names, 'enrove_collection_tag', false);
    }

    // Record a revision log entry on explicit publish.
    if ($is_explicit_publish && !is_wp_error($folio_result)) {
      $revision_log_raw = get_post_meta($id, 'proposal_revision_log', true);
      $revision_log = is_string($revision_log_raw) && $revision_log_raw !== '' ? json_decode($revision_log_raw, true) : array();
      if (!is_array($revision_log)) {
        $revision_log = array();
      }

      $revision_note = isset($_POST['proposal_revision_note']) ? sanitize_text_field(wp_unslash($_POST['proposal_revision_note'])) : '';
      $current_user = wp_get_current_user();

      $revision_log[] = array(
        'version' => $proposal_version,
        'status'  => $proposal_status,
        'date'    => gmdate('c'),
        'user'    => $current_user->display_name ?: $current_user->user_login,
        'note'    => $revision_note,
      );

      // Cap at 50 entries, keeping the most recent.
      if (count($revision_log) > 50) {
        $revision_log = array_slice($revision_log, -50);
      }

      update_post_meta($id, 'proposal_revision_log', wp_json_encode($revision_log));
    }

    if ($feature_image_id === 0) {
      // Explicitly cleared (value was sent as empty string -> 0).
      delete_post_thumbnail($id);
    } elseif ($feature_image_id > 0) {
      set_post_thumbnail($id, $feature_image_id);
    }
    // $feature_image_id === -1 means field was not sent; keep existing thumbnail.

    if ($logo_id === 0) {
      delete_post_meta($id, 'logo_id');
    } elseif ($logo_id > 0) {
      update_post_meta($id, 'logo_id', $logo_id);
    }
    // $logo_id === -1 means field was not sent; keep existing logo.

    // Newsletter colors are now generated per-visitor from local time.
    delete_post_meta($id, 'newsletter_theme_preset');

    // Its pages follow the folio's status change, from whatever made it
    // (Contents\FolioPage\Publishing::follow_folio_status()).

    if (!is_wp_error($folio_result)) {
      // The JS button handler uses AJAX and expects JSON {code:0} to trigger location.reload().
      wp_send_json(array(
        'code' => 0,
        'post_id' => $id,
        'slug' => $post_name,
        // A published folio's link follows its slug, so a rename moves it.
        'copy_link' => $post_status === 'publish' ? (string) Utils::get_folio_permalink(get_post($id), '') : '',
      ));
    } else {
      wp_send_json(array(
        'code' => 500,
        'message' => $folio_result->get_error_message(),
      ));
    }
  }

  /**
   * The Setup fields of a folio on a WordPress theme that the form sent, as
   * folio meta. One it did not send, or sent half typed, keeps what it holds.
   *
   * @param int    $folio_id
   * @param string $theme    The theme the form was printed for, whose styles it lists.
   */
  private function read_wp_theme_fields(int $folio_id, string $theme): array
  {
    // save_folio() has checked this already; here it is beside what it guards.
    check_admin_referer(self::get_save_nonce_action($folio_id), 'enrove_nonce');

    $meta = array();

    foreach (array(
      Identity::META_HEADER => array('wp_header', Identity::PARTS),
      Identity::META_FOOTER => array('wp_footer', Identity::PARTS),
      Identity::META_TITLES => array('wp_titles', Identity::TITLES),
      Identity::META_MENU => array('wp_menu', array('0', '1')),
    ) as $meta_key => $field) {
      $value = isset($_POST[$field[0]]) ? sanitize_key(wp_unslash($_POST[$field[0]])) : '';
      if (in_array($value, $field[1], true)) {
        $meta[$meta_key] = $value;
      }
    }

    foreach (array(
      Styles::META_BACKGROUND => 'wp_background',
      Styles::META_TEXT => 'wp_text',
      Styles::META_ACCENT => 'wp_accent',
    ) as $meta_key => $field) {
      $value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : null;
      if ($value === '' || ($value !== null && sanitize_hex_color($value))) {
        $meta[$meta_key] = $value;
      }
    }

    if ($theme !== '' && isset($_POST['wp_variation'])) {
      $variation = sanitize_title(wp_unslash($_POST['wp_variation']));
      if ($variation === '' || isset(Styles::get_variations(wp_get_theme($theme))[$variation])) {
        $choices = get_post_meta($folio_id, Styles::META_VARIATION, true);
        $meta[Styles::META_VARIATION] = array_filter(array_merge(is_array($choices) ? $choices : array(), array($theme => $variation)));
      }
    }

    return $meta;
  }

  /** The WordPress theme the open folio is set to use, usable or not, or ''. */
  private function get_wp_theme(): string
  {
    return Catalog::get_folio_theme($this->get_folio_id());
  }

  public function get_title()
  {
    $fields = $this->get_folio_fields();
    if ($fields && !empty($fields->title)) {
      return $fields->title;
    }

    return esc_html__('Folio', 'enrove-folios');
  }

  protected function shows_setup_entry()
  {
    return false;
  }

  /**
   * A line under the font pickers when the fonts they name are not what a
   * reader will see: not downloaded yet, or the site uses system fonts.
   */
  /**
   * A font picker's choices: the fonts every site has, then the ones an
   * administrator added, under their own heading so they are easy to find.
   * The Add a font dialog adds to that group in place (enrove-fonts.js).
   *
   * @param string $selected The folio's font key for this role.
   */
  private function display_font_options($selected)
  {
    foreach (Utils::get_builtin_primary_fonts() as $font_key => $font) {
      ?>
                  <option value="<?php echo esc_attr($font_key); ?>" <?php selected($selected, $font_key); ?>><?php echo esc_html($font['label']); ?></option>
      <?php
    }

    $added = \Enrove\Themes\Added_Fonts::fonts();
    if (empty($added)) {
      return;
    }
    ?>
                  <optgroup label="<?php esc_attr_e('Added fonts', 'enrove-folios'); ?>" data-enrove-added-fonts>
    <?php foreach ($added as $font_key => $font): ?>
                    <option value="<?php echo esc_attr($font_key); ?>" <?php selected($selected, $font_key); ?>><?php echo esc_html($font['label']); ?></option>
    <?php endforeach; ?>
                  </optgroup>
    <?php
  }

  private function display_font_availability_hint()
  {
    $system = \Enrove\Themes\Font_Library::source() === \Enrove\Themes\Font_Library::SOURCE_SYSTEM;
    $missing = !$system && !empty(\Enrove\Themes\Font_Library::status()['missing']);

    if (!$system && !$missing) {
      return;
    }

    $can_manage = current_user_can('manage_options');
    $fonts_url = Request::admin_url(Settings::PAGE_ID, array('tab_key' => 'fonts'));
    // The setup dialog is on this screen while fonts are unsettled; the link
    // opens it there and falls back to the Fonts tab without script.
    $opens_setup = $missing && \Enrove\Setup\First_Run::should_offer();
    ?>
    <p class="g-font-hint"<?php echo $opens_setup ? ' data-enrove-setup-entry' : ''; ?>>
      <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
      <span>
        <?php
        if ($system) {
          esc_html_e('This site uses system fonts, so folios show the fonts the WordPress dashboard uses rather than these.', 'enrove-folios');
        } else {
          esc_html_e('These fonts are not on this site yet, so folios show system fonts for now.', 'enrove-folios');
        }
        ?>
        <?php if ($can_manage): ?>
        <a href="<?php echo esc_url($fonts_url); ?>"<?php echo $opens_setup ? ' data-enrove-setup-open' : ''; ?>>
          <?php
          if ($system) {
            esc_html_e('Change in Settings', 'enrove-folios');
          } else {
            esc_html_e('Download fonts', 'enrove-folios');
          }
          ?>
        </a>
        <?php endif; ?>
      </span>
    </p>
    <?php
  }

  private function get_collection_tag_names($folio_id)
  {
    $terms = get_the_terms((int) $folio_id, 'enrove_collection_tag');
    if (is_wp_error($terms) || empty($terms)) {
      return array();
    }

    return array_values(array_filter(array_map(function ($term) {
      return $term instanceof \WP_Term ? (string) $term->name : '';
    }, $terms)));
  }

  public function create_tabs()
  {
    $fields = $this->get_fields();
    $is_proposal_theme = (string) ($fields->theme_id ?? '') === 'enrove-proposal';

    $tabs = [
      'setup' => [
        'label' => esc_html__('Setup', 'enrove-folios'),
      ],
      'pages' => [
        'label' => esc_html__('Pages', 'enrove-folios'),
      ]
    ];

    if ($is_proposal_theme) {
      $tabs['proposal'] = [
        'label' => esc_html__('Proposal', 'enrove-folios'),
        'attrs' => ['data-theme-target' => 'enrove-proposal'],
      ];
    }

    return $tabs;
  }

  public function display_content()
  {
    $tabs = $this->get_tabs();
    $tab_key = $this->current_tab();
    ?>
    <div class="g-top-bar-tabs-content">
      <?php
      foreach ($tabs as $tab_id => $tab) {
        $style = 'display: none';

        if ($tab_key === $tab_id) {
          $style = 'display: block';
        }

        echo '<div data-tab-content-id="' . esc_attr($tab_id) . '" style="' . esc_attr($style) . '">';

        if ('setup' === $tab_id) {
          $this->display_tab_fields();
        } elseif ('proposal' === $tab_id) {
          $this->display_tab_proposal();
        } else {
          $this->display_tab_pages();
        }
        echo "</div>";
      }
      ?>
    </div>
    <?php
  }

  public function display_tab_fields()
  {
    $fields = $this->get_folio_fields();
    ?>
    <div class="mt-6 grid grid-cols-1 lg:grid-cols-3 gap-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <input hidden name="folio_id" value="<?php echo esc_attr($fields->ID) ?>" />
      <div class="lg:col-span-2 space-y-6">
        <?php $this->display_essentials() ?>
        <?php
        if ($this->get_wp_theme() !== '') {
          $this->display_page_layout();
        }
        ?>
      </div>

      <div class="space-y-6">
        <?php $this->display_customization() ?>
        <?php $this->display_publishing() ?>
      </div>
    </div>
    <?php
  }

  public function display_tab_proposal()
  {
    $fields = $this->get_fields();
    $proposal_version          = (string) ($fields->proposal_version ?? '');
    $proposal_status           = $this->get_folio_status_label((string) ($this->folio->post_status ?? 'draft'));
    $proposal_prepared_for     = (string) ($fields->proposal_prepared_for ?? '');
    $proposal_contact_email    = (string) ($fields->proposal_contact_email ?? '');
    $proposal_contact_name     = (string) ($fields->proposal_contact_name ?? '');
    $proposal_contact_role     = (string) ($fields->proposal_contact_role ?? '');
    $proposal_contact_phone    = (string) ($fields->proposal_contact_phone ?? '');
    $proposal_contact_linkedin = (string) ($fields->proposal_contact_linkedin ?? '');
    $proposal_contacts         = (string) ($fields->proposal_contacts ?? '');
    $proposal_client_name      = (string) ($fields->proposal_client_name ?? '');
    $proposal_client_logo_url  = (string) ($fields->proposal_client_logo_url ?? '');
    $proposal_date             = (string) ($fields->proposal_date ?? '');
    $proposal_show_in_page_nav = (string) ($fields->proposal_show_in_page_nav ?? '1') !== '0';
    $proposal_color_scheme     = (string) ($fields->proposal_color_scheme ?? 'default');
    $proposal_color_scheme     = $proposal_color_scheme === 'dynamic' ? 'dynamic' : 'default';
    $proposal_open_text        = (string) ($fields->proposal_open_text ?? '');
    ?>
    <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

      <!-- Left column: Document + Client -->
      <div class="min-w-0 space-y-6">

        <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
            <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Document', 'enrove-folios'); ?></h3>
          </div>
          <div class="p-4 space-y-4">
            <div>
              <label for="proposal_version" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Version', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_version" name="proposal_version"
                value="<?php echo esc_attr($proposal_version); ?>"
                placeholder="v1.0"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
              <p class="mt-1 mb-0 text-xs text-gray-400"><?php esc_html_e('Auto-increments on publish. Edit to override.', 'enrove-folios'); ?></p>
              <button
                type="button"
                class="button-link mt-2"
                data-version-history-open>
                <?php esc_html_e('View version history', 'enrove-folios'); ?>
              </button>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Status', 'enrove-folios'); ?></label>
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-md bg-gray-100 px-2.5 py-1 text-sm font-medium text-gray-700"><?php echo esc_html($proposal_status ?: __('Draft', 'enrove-folios')); ?></span>
              </div>
              <p class="mt-1 mb-0 text-xs text-gray-400"><?php esc_html_e('Read-only. Mirrors the folio publish status.', 'enrove-folios'); ?></p>
            </div>
            <div>
              <label for="proposal_date" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Date', 'enrove-folios'); ?></label>
              <input type="date" id="proposal_date" name="proposal_date"
                value="<?php echo esc_attr($proposal_date); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
            <div>
              <label for="proposal_revision_note" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Revision Note', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_revision_note" name="proposal_revision_note"
                value=""
                placeholder="<?php esc_attr_e('Optional note for this version', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
              <p class="mt-1 mb-0 text-xs text-gray-400"><?php esc_html_e('Included in version history when you publish. Not saved between sessions.', 'enrove-folios'); ?></p>
            </div>
          </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
            <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Client', 'enrove-folios'); ?></h3>
          </div>
          <div class="p-4 space-y-4">
            <div>
              <label for="proposal_client_name" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Client Name', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_client_name" name="proposal_client_name"
                value="<?php echo esc_attr($proposal_client_name); ?>"
                placeholder="<?php esc_attr_e('Client Name', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Client Logo', 'enrove-folios'); ?></label>
              <?php
                $client_logo_preview = $proposal_client_logo_url !== '' ? esc_url_raw($proposal_client_logo_url) : '';
              ?>
              <input type="hidden" id="proposal_client_logo_url" name="proposal_client_logo_url"
                value="<?php echo esc_attr($proposal_client_logo_url); ?>" />
              <div class="g-folio__media-field">
                <div class="g-folio__media-preview-frame flex items-center justify-center rounded border border-gray-200 bg-gray-50 p-2 <?php echo $client_logo_preview === '' ? 'hidden' : ''; ?>"
                  id="g-client-logo-preview-frame">
                  <img id="g-client-logo-preview" class="g-folio__media-preview-image"
                    src="<?php echo esc_url($client_logo_preview); ?>" />
                </div>
                <div class="g-folio__media-actions">
                  <button type="button" id="g-client-logo-select" class="button button-secondary"><?php echo $client_logo_preview !== '' ? esc_html__('Replace logo', 'enrove-folios') : esc_html__('Select logo', 'enrove-folios'); ?></button>
                  <button type="button" id="g-client-logo-remove"
                    class="button-link text-red-600 <?php echo $client_logo_preview === '' ? 'hidden' : ''; ?>"><?php esc_html_e('Remove', 'enrove-folios'); ?></button>
                </div>
              </div>
            </div>
            <div>
              <label for="proposal_prepared_for" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">
                <?php esc_html_e('Prepared For', 'enrove-folios'); ?>
                <span class="font-normal text-gray-400 normal-case tracking-normal ml-1">(<?php esc_html_e('legacy', 'enrove-folios'); ?>)</span>
              </label>
              <input type="text" id="proposal_prepared_for" name="proposal_prepared_for"
                value="<?php echo esc_attr($proposal_prepared_for); ?>"
                placeholder="<?php esc_attr_e('Client Name', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
              <p class="mt-1 mb-0 text-xs text-gray-400"><?php esc_html_e('Superseded by Client Name above when set.', 'enrove-folios'); ?></p>
            </div>
          </div>
        </div>

      </div>

      <!-- Right column: Contact + Additional Contacts + Behaviour -->
      <div class="min-w-0 space-y-6">

        <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
            <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Primary Contact', 'enrove-folios'); ?></h3>
          </div>
          <div class="p-4 space-y-4">
            <div>
              <label for="proposal_contact_name" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Name', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_contact_name" name="proposal_contact_name"
                value="<?php echo esc_attr($proposal_contact_name); ?>"
                placeholder="<?php echo esc_attr_x('Alex Morgan', 'example contact name', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
            <div>
              <label for="proposal_contact_role" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Role', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_contact_role" name="proposal_contact_role"
                value="<?php echo esc_attr($proposal_contact_role); ?>"
                placeholder="<?php echo esc_attr_x('Engagement Lead', 'example contact role', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
            <div>
              <label for="proposal_contact_email" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Email', 'enrove-folios'); ?></label>
              <input type="email" id="proposal_contact_email" name="proposal_contact_email"
                value="<?php echo esc_attr($proposal_contact_email); ?>"
                placeholder="hello@example.com"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
            <div>
              <label for="proposal_contact_phone" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Phone', 'enrove-folios'); ?></label>
              <input type="text" id="proposal_contact_phone" name="proposal_contact_phone"
                value="<?php echo esc_attr($proposal_contact_phone); ?>"
                placeholder="+1 (555) 123-4567"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
            </div>
          </div>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
            <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Additional Contacts', 'enrove-folios'); ?></h3>
          </div>
          <div class="p-4">
            <textarea id="proposal_contacts" name="proposal_contacts" rows="5"
              class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
              placeholder="<?php echo esc_attr__('Name | Role | email@example.com | +1 555-555-5555 | https://linkedin.com/in/username', 'enrove-folios') . '&#10;' . esc_attr__('Name | Role | email@example.com', 'enrove-folios'); ?>"><?php echo esc_textarea($proposal_contacts); ?></textarea>
            <p class="mt-2 mb-0 text-xs text-gray-500">
              <?php esc_html_e('Optional. One contact per line using pipes: Name | Role | Email | Phone | LinkedIn URL. When set, replaces the primary contact above.', 'enrove-folios'); ?>
            </p>
          </div>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg shadow-sm">
          <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
            <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Behaviour', 'enrove-folios'); ?></h3>
          </div>
          <div class="p-4 space-y-4">
            <div>
              <label for="proposal_open_text" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">
                <?php esc_html_e('Cover CTA Text', 'enrove-folios'); ?>
              </label>
              <input type="text" id="proposal_open_text" name="proposal_open_text"
                value="<?php echo esc_attr($proposal_open_text); ?>"
                placeholder="<?php esc_attr_e('Open proposal', 'enrove-folios'); ?>"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
              <p class="mt-2 mb-0 text-xs text-gray-500">
                <?php esc_html_e('Optional. Defaults to “Open proposal” on the cover CTA.', 'enrove-folios'); ?>
              </p>
            </div>
            <div>
              <label for="proposal_color_scheme" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">
                <?php esc_html_e('Color Scheme', 'enrove-folios'); ?>
              </label>
              <select id="proposal_color_scheme" name="proposal_color_scheme"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                <option value="default" <?php selected($proposal_color_scheme, 'default'); ?>><?php esc_html_e('Default', 'enrove-folios'); ?></option>
                <option value="dynamic" <?php selected($proposal_color_scheme, 'dynamic'); ?>><?php esc_html_e('Dynamic (from feature image)', 'enrove-folios'); ?></option>
              </select>
              <p class="mt-2 mb-0 text-xs text-gray-500">
                <?php esc_html_e('Dynamic mode extracts accent colors from the folio feature image and applies them across cover and pages.', 'enrove-folios'); ?>
              </p>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">
                <?php esc_html_e('In-Page Navigation', 'enrove-folios'); ?>
              </label>
              <div class="flex items-center gap-2">
                <input type="hidden" name="proposal_show_in_page_nav" value="0" />
                <input type="checkbox" id="g-proposal-show-in-page-nav" name="proposal_show_in_page_nav" value="1"
                  class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                  <?php echo checked($proposal_show_in_page_nav, true, false); ?> />
                <label for="g-proposal-show-in-page-nav" class="text-sm text-gray-700">
                  <?php esc_html_e('Show in-page section navigation', 'enrove-folios'); ?>
                </label>
              </div>
              <p class="mt-2 mb-0 text-xs text-gray-500"><?php esc_html_e('When enabled, an "On this page" sidebar shows links to sections within each page.', 'enrove-folios'); ?></p>
            </div>
          </div>
        </div>

      </div>
    </div>
    <?php $this->display_version_history(); ?>
    <?php
  }

  public function display_version_history()
  {
    $fields = $this->get_fields();
    $log_raw = (string) ($fields->proposal_revision_log ?? '[]');
    $revision_log = json_decode($log_raw, true);
    if (!is_array($revision_log)) {
      $revision_log = array();
    }
    // Show newest first.
    $revision_log = array_reverse($revision_log);
    $total = count($revision_log);
    $visible_limit = 10;
    ?>
    <div
      id="g-version-history-modal"
      class="g-theme-picker-modal hidden"
      aria-hidden="true">
      <div class="g-theme-picker-modal__backdrop" data-version-history-close></div>
      <div class="g-theme-picker-modal__frame g-version-history-modal__frame">
        <div class="g-theme-picker-modal__header">
          <div class="g-theme-picker-modal__heading">
            <h3 class="g-theme-picker-modal__title"><?php esc_html_e('Version History', 'enrove-folios'); ?></h3>
            <p class="g-theme-picker-modal__subtitle"><?php esc_html_e('History is recorded each time you publish the proposal.', 'enrove-folios'); ?></p>
          </div>
          <button
            type="button"
            class="g-theme-picker-modal__close"
            data-version-history-close
            aria-label="<?php esc_attr_e('Close version history', 'enrove-folios'); ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
            </svg>
          </button>
        </div>
        <div class="g-theme-picker-modal__body">
        <?php if ($total === 0) : ?>
          <p class="text-sm text-gray-400 m-0"><?php esc_html_e('No version history yet. History is recorded when you publish.', 'enrove-folios'); ?></p>
        <?php else : ?>
          <table class="w-full text-sm text-left">
            <thead>
              <tr class="border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase tracking-wide">
                <th class="pb-2 pr-3"><?php esc_html_e('Version', 'enrove-folios'); ?></th>
                <th class="pb-2 pr-3"><?php esc_html_e('Status', 'enrove-folios'); ?></th>
                <th class="pb-2 pr-3"><?php esc_html_e('Date', 'enrove-folios'); ?></th>
                <th class="pb-2 pr-3"><?php esc_html_e('By', 'enrove-folios'); ?></th>
                <th class="pb-2"><?php esc_html_e('Note', 'enrove-folios'); ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($revision_log as $i => $entry) :
                $hidden = $i >= $visible_limit && $total > $visible_limit;
                $version = $entry['version'] ?? '';
                $status = $entry['status'] ?? '';
                $date_raw = $entry['date'] ?? '';
                $date_display = $date_raw ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($date_raw)) : '';
                $user = $entry['user'] ?? '';
                $note = $entry['note'] ?? '';
              ?>
                <tr class="border-b border-gray-100 <?php echo $hidden ? 'g-revision-row-hidden hidden' : ''; ?>">
                  <td class="py-1.5 pr-3 font-medium text-gray-800"><?php echo esc_html($version); ?></td>
                  <td class="py-1.5 pr-3 text-gray-600"><?php echo esc_html($status); ?></td>
                  <td class="py-1.5 pr-3 text-gray-500 whitespace-nowrap"><?php echo esc_html($date_display); ?></td>
                  <td class="py-1.5 pr-3 text-gray-500"><?php echo esc_html($user); ?></td>
                  <td class="py-1.5 text-gray-500"><?php echo esc_html($note); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php if ($total > $visible_limit) : ?>
            <button type="button"
              class="mt-2 text-xs text-indigo-600 hover:text-indigo-800 font-medium cursor-pointer bg-transparent border-0 p-0"
              data-enrove-revisions-toggle
              aria-expanded="false"
              data-show-all="<?php esc_attr_e('Show all', 'enrove-folios'); ?>"
              data-show-less="<?php esc_attr_e('Show less', 'enrove-folios'); ?>">
              <?php esc_html_e('Show all', 'enrove-folios'); ?>
            </button>
          <?php endif; ?>
        <?php endif; ?>
        </div>
        <div class="g-theme-picker-modal__footer">
          <button
            type="button"
            class="g-theme-picker-modal__done"
            data-version-history-close>
            <?php esc_html_e('Done', 'enrove-folios'); ?>
          </button>
        </div>
      </div>
    </div>
    <?php
  }

  /**
   * Two or three answers side by side, one of them chosen.
   *
   * @param string   $name    Field name.
   * @param string   $label   What is asked.
   * @param string[] $options Value => label.
   */
  private function display_segmented_field(string $name, string $label, array $options, string $selected)
  {
    ?>
    <div>
      <span id="<?php echo esc_attr($name . '-label'); ?>" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php echo esc_html($label); ?></span>
      <div class="g-import__types" role="radiogroup" aria-labelledby="<?php echo esc_attr($name . '-label'); ?>">
        <?php foreach ($options as $value => $option_label): ?>
          <label class="g-import__type">
            <input type="radio" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($selected, $value); ?> />
            <span><?php echo esc_html($option_label); ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
  }

  /** What a folio on a WordPress theme puts around its pages. */
  private function display_page_layout()
  {
    $folio_id = $this->get_folio_id();
    $parts = array(
      'enrove' => __('Simple', 'enrove-folios'),
      'theme' => __('From the theme', 'enrove-folios'),
    );
    $has_menu = (string) get_post_meta($folio_id, Identity::META_MENU, true) !== '0';
    ?>
    <div class="bg-white border mb-5 border-gray-200 rounded-lg shadow-sm">
      <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
        <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Page Layout', 'enrove-folios'); ?></h3>
      </div>
      <div class="p-4 space-y-4">
        <div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <?php
            $this->display_segmented_field('wp_header', __('Header', 'enrove-folios'), $parts, Identity::get_part_choice($folio_id, 'header'));
            $this->display_segmented_field('wp_footer', __('Footer', 'enrove-folios'), $parts, Identity::get_part_choice($folio_id, 'footer'));
            ?>
          </div>
          <div class="mt-2 text-xs text-gray-500"><?php esc_html_e('Simple shows the folio’s logo, title and menu at the top, and its title and the year at the foot.', 'enrove-folios'); ?></div>
        </div>
        <div class="flex items-center">
          <input type="hidden" name="wp_menu" value="0" />
          <input type="checkbox" id="wp_menu" name="wp_menu" value="1"
            class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" <?php checked($has_menu); ?> />
          <label for="wp_menu" class="ml-2 block text-sm text-gray-900"><?php esc_html_e('Show a menu of the folio’s pages', 'enrove-folios'); ?></label>
        </div>
        <?php
        $this->display_segmented_field('wp_titles', __('Page titles', 'enrove-folios'), array(
          'inner' => __('After the first page', 'enrove-folios'),
          'all' => __('On every page', 'enrove-folios'),
          'none' => __('Hidden', 'enrove-folios'),
        ), Identity::get_titles_choice($folio_id));
        ?>
      </div>
    </div>
    <?php
  }

  /** The look a folio puts on its WordPress theme, beside the two fonts. */
  private function display_wp_theme_look(string $wp_theme)
  {
    $folio_id = $this->get_folio_id();
    $variations = Styles::get_variations(wp_get_theme($wp_theme));
    $selected = Styles::get_variation($folio_id, $wp_theme);
    $colors = array(
      Styles::META_BACKGROUND => array('wp_background', __('Background', 'enrove-folios')),
      Styles::META_TEXT => array('wp_text', __('Text', 'enrove-folios')),
      Styles::META_ACCENT => array('wp_accent', __('Accent', 'enrove-folios')),
    );
    ?>
    <?php if ($variations): ?>
    <div>
      <label for="g-wp-variation" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Style', 'enrove-folios'); ?></label>
      <select id="g-wp-variation" name="wp_variation"
        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
        <option value=""><?php esc_html_e('Theme default', 'enrove-folios'); ?></option>
        <?php foreach ($variations as $key => $variation): ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($selected, (string) $key); ?>><?php echo esc_html($variation['title']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div role="group" aria-labelledby="g-wp-colors-label">
      <span id="g-wp-colors-label" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Colors', 'enrove-folios'); ?></span>
      <div class="g-colors">
        <?php foreach ($colors as $meta_key => $color):
          $value = (string) sanitize_hex_color((string) get_post_meta($folio_id, $meta_key, true));
          ?>
        <div class="g-colors__row" data-color-field>
          <label for="<?php echo esc_attr($color[0]); ?>"><?php echo esc_html($color[1]); ?></label>
          <?php /* A color input always holds a color, so the text field is the
                   value and this only picks one (enrove-main.js). */ ?>
          <input type="color" class="g-colors__swatch<?php echo $value === '' ? ' is-empty' : ''; ?>" value="<?php echo esc_attr($value !== '' ? $value : '#ffffff'); ?>"
            data-color-swatch aria-label="<?php
              /* translators: %s: which color, e.g. Background */
              echo esc_attr(sprintf(__('Pick a color: %s', 'enrove-folios'), $color[1]));
            ?>" />
          <input type="text" id="<?php echo esc_attr($color[0]); ?>" name="<?php echo esc_attr($color[0]); ?>" value="<?php echo esc_attr($value); ?>"
            class="g-colors__value" maxlength="7" spellcheck="false" autocomplete="off" placeholder="<?php esc_attr_e('Theme', 'enrove-folios'); ?>" data-color-value />
        </div>
        <?php endforeach; ?>
      </div>
      <div class="mt-2 text-xs text-gray-500"><?php esc_html_e('Accent colors buttons and links. Leave a color empty to use the theme’s.', 'enrove-folios'); ?></div>
    </div>
    <?php
  }

  public function display_customization()
  {
    $fields = $this->get_fields();
    $header_font = Utils::normalize_primary_font_key($fields->header_font);
    $body_font = Utils::normalize_primary_font_key($fields->body_font);
    $on_this_page_label = isset($fields->on_this_page_label) ? (string) $fields->on_this_page_label : '';
    $on_this_page_placeholder = Utils::get_default_on_this_page_label();
    $all_themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $current_id = (string) ($fields->theme_id ?? '');
    $wp_theme = $this->get_wp_theme();
    $wp_theme_problem = $wp_theme !== '' ? Catalog::get_problem($wp_theme) : '';
    if ($wp_theme !== '') {
      $current_id = Catalog::get_choice($wp_theme);
      $current_theme = $wp_theme_problem === 'not_installed'
        ? array('name' => $wp_theme, 'thumbnail_url' => '')
        : Catalog::describe(wp_get_theme($wp_theme));
      if ($wp_theme_problem !== '') {
        $current_theme['description'] = Catalog::get_problem_message($this->get_folio_id());
      }
    } else {
      if ($current_id === '' || !isset($all_themes[$current_id])) {
        $current_id = !empty($all_themes) ? (string) array_key_first($all_themes) : '';
      }
      $current_theme = $current_id !== '' && isset($all_themes[$current_id]) ? $all_themes[$current_id] : null;
    }
    ?>
    <div class="bg-white border mb-5 border-gray-200 rounded-lg shadow-sm">
      <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
        <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Customization', 'enrove-folios'); ?></h3>
      </div>
      <div class="p-4 space-y-4">
        <div>
          <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Theme', 'enrove-folios'); ?></label>
          <div class="g-theme-picker-summary">
            <div class="g-theme-picker-summary__layout">
              <div class="g-theme-picker-summary__thumb">
                <img
                  src="<?php echo esc_url($current_theme['thumbnail_url'] ?? ''); ?>"
                  alt="<?php echo esc_attr($current_theme['name'] ?? __('Selected theme', 'enrove-folios')); ?>"
                  class="g-theme-picker-summary__thumb-image"
                  data-theme-summary-thumbnail />
              </div>
              <div class="g-theme-picker-summary__content">
                <p class="g-theme-picker-summary__name" data-theme-summary-name><?php echo esc_html($current_theme['name'] ?? __('No theme selected', 'enrove-folios')); ?></p>
                <p class="g-theme-picker-summary__description<?php echo $wp_theme_problem !== '' ? ' g-theme-note--problem' : ''; ?>" data-theme-summary-description><?php echo esc_html($current_theme['description'] ?? ''); ?></p>
                <button
                  type="button"
                  class="button button-secondary g-theme-picker-summary__button"
                  data-theme-picker-open>
                  <?php esc_html_e('Change theme', 'enrove-folios'); ?>
                </button>
              </div>
            </div>
          </div>
          <input type="hidden" name="theme_id" id="g-active-theme-id" value="<?php echo esc_attr($current_id); ?>" />
        </div>
        <?php
        if ($wp_theme !== '' && $wp_theme_problem !== 'not_installed') {
          $this->display_wp_theme_look($wp_theme);
        }
        ?>
        <div class="space-y-4">
          <div>
            <label for="g-header-font" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Primary font', 'enrove-folios'); ?></label>
            <div class="flex items-center gap-2">
              <select id="g-header-font" name="header_font"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                <option value=""><?php esc_html_e('Theme default', 'enrove-folios'); ?></option>
                <?php $this->display_font_options($header_font); ?>
              </select>
              <button type="button" id="g-reset-header-font"
                class="g-tooltip-button inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                aria-label="<?php esc_attr_e('Reset font', 'enrove-folios'); ?>"
                data-tooltip-text="<?php esc_attr_e('Reset font', 'enrove-folios'); ?>">
                <span class="dashicons dashicons-undo" aria-hidden="true"></span>
              </button>
            </div>
          </div>
          <div>
            <label for="g-body-font" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Secondary font', 'enrove-folios'); ?></label>
            <div class="flex items-center gap-2">
              <select id="g-body-font" name="body_font"
                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                <option value=""><?php esc_html_e('Theme default', 'enrove-folios'); ?></option>
                <?php $this->display_font_options($body_font); ?>
              </select>
              <button type="button" id="g-reset-body-font"
                class="g-tooltip-button inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                aria-label="<?php esc_attr_e('Reset font', 'enrove-folios'); ?>"
                data-tooltip-text="<?php esc_attr_e('Reset font', 'enrove-folios'); ?>">
                <span class="dashicons dashicons-undo" aria-hidden="true"></span>
              </button>
            </div>
          </div>
          <p class="m-0 text-xs text-gray-500"><?php esc_html_e('Primary font styles titles and headings. Secondary font styles the body text.', 'enrove-folios'); ?></p>
          <?php if (Font_Dialog::can_add()): ?>
          <div class="g-font-pickers__add">
            <button type="button" class="button-link" data-enrove-font-open aria-haspopup="dialog"><?php esc_html_e('Not listed? Add a font', 'enrove-folios'); ?></button>
          </div>
          <?php endif; ?>
          <?php $this->display_font_availability_hint(); ?>
        </div>
        <?php if ($wp_theme === ''): ?>
        <div>
          <label for="g-on-this-page-label"
            class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('“On this page” label', 'enrove-folios'); ?></label>
          <input type="text" id="g-on-this-page-label" name="on_this_page_label"
            value="<?php echo esc_attr($on_this_page_label); ?>"
            placeholder="<?php echo esc_attr($on_this_page_placeholder); ?>"
            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php $this->display_theme_selection(); ?>
    <?php
  }


  public function display_publishing()
  {
    $fields = $this->get_fields();

    $is_using_folio = $fields->use_folio !== '0';

    $permalink = isset($fields->permalink) ? $fields->permalink : '';
    $base_slug = \Enrove\Utils\Utils::get_folio_base_slug();
    ?>
    <div class="bg-white border mb-5 border-gray-200 rounded-lg shadow-sm">
      <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
        <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Publishing', 'enrove-folios'); ?></h3>
      </div>
      <div class="p-4 space-y-4">
        <?php /* A WordPress theme has no cover, and no print layout to save. */ ?>
        <?php if ($this->get_wp_theme() === ''): ?>
        <div class="flex items-center">
          <input type="hidden" name="use_folio" value="0" />
          <input type="checkbox" id="use_folio" name="use_folio" value="1"
            class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" <?php echo checked($is_using_folio, true, false) ?> />
          <label for="use_folio" class="ml-2 block text-sm text-gray-900"><?php esc_html_e('Use folio cover', 'enrove-folios'); ?></label>
        </div>
        <div>
          <div class="flex items-center">
            <input type="hidden" name="show_pdf_link" value="0" />
            <input type="checkbox" id="show_pdf_link" name="show_pdf_link" value="1"
              class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" <?php checked((string) $fields->show_pdf_link, '1'); ?> />
            <label for="show_pdf_link" class="ml-2 block text-sm text-gray-900"><?php esc_html_e('Let readers save as PDF', 'enrove-folios'); ?></label>
          </div>
          <div class="mt-1 ml-6 text-xs text-gray-500"><?php esc_html_e('Adds a Save as PDF button to the folio\'s contents menu, on the cover and on every page.', 'enrove-folios'); ?></div>
        </div>
        <?php endif; ?>
        <div>
          <label for="permalink" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Permalink (read-only)', 'enrove-folios'); ?></label>
          <div class="mt-1 flex rounded-md shadow-sm">
            <span
              class="inline-flex items-center rounded-l-md border border-r-0 border-gray-300 bg-gray-50 px-3 text-gray-500 sm:text-sm">/<?php echo esc_html($base_slug); ?>/</span>
            <input disabled type="text" id="permalink" name="permalink" value="<?php echo esc_attr($fields->name) ?>"
              class="block w-full min-w-0 flex-1 rounded-none rounded-r-md border-gray-300 px-3 py-2 bg-gray-100 text-gray-500 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
          </div>
        </div>
      </div>
    </div>
    <?php
  }

  public function display_essentials()
  {
    $fields = $this->get_fields();
    $selected_author = get_post_field('post_author', $fields->ID);

    $feature_image = isset($fields->feature_image) ? $fields->feature_image : '';
    $logo = isset($fields->logo) ? $fields->logo : '';

    $subtitle = isset($fields->subtitle) ? $fields->subtitle : '';
    $copyright = isset($fields->copyright) ? $fields->copyright : '';
    $collection_tags = implode(', ', $this->get_collection_tag_names((int) $fields->ID));
    $all_collection_tags_terms = get_terms(array('taxonomy' => 'enrove_collection_tag', 'hide_empty' => false));
    $all_collection_tag_names_list = is_wp_error($all_collection_tags_terms) ? [] : array_map(function ($t) {
      return $t->name;
    }, $all_collection_tags_terms);
    $collection_tags_settings_url = Request::admin_url(Settings::PAGE_ID, array('tab_key' => 'collections'));

    // Get current theme info for default image fallback
    $all_themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $current_theme = $all_themes[$fields->theme_id] ?? reset($all_themes);
    $theme_cover_url = $current_theme["cover_url"] ?? '';
    $feature_image_src = ($feature_image instanceof \WP_Post && !empty($feature_image->guid)) ? $feature_image->guid : $theme_cover_url;
    // No logo unless one is chosen: the theme's own is the plugin's wordmark,
    // which never appears on a folio.
    $logo_image_src = ($logo instanceof \WP_Post && !empty($logo->guid)) ? $logo->guid : '';
    $show_logo = (string) ($fields->show_logo ?? '1') !== '0';
    // The rest are for a folio theme's cover and pages; their values are kept.
    $is_wp_theme = $this->get_wp_theme() !== '';
    ?>
    <div class="bg-white border mb-5 border-gray-200 rounded-lg shadow-sm">
      <div class="px-4 py-3 border-b border-gray-200 bg-gray-50/50 rounded-t-lg">
        <h3 class="text-sm font-semibold text-gray-800 m-0"><?php esc_html_e('Essentials', 'enrove-folios'); ?></h3>
      </div>
      <div class="p-4 space-y-4">
        <?php wp_nonce_field(self::get_save_nonce_action((int) $fields->ID), 'enrove_nonce'); ?>
        <div>
          <label for="title" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Title', 'enrove-folios'); ?></label>
          <input type="text" id="title" name="title" value="<?php echo esc_attr($fields->title) ?>"
            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
        </div>
        <div>
          <label for="subtitle"
            class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Subtitle', 'enrove-folios'); ?></label>
          <input placeholder="<?php esc_attr_e('Optional', 'enrove-folios'); ?>" type="text" id="subtitle" name="subtitle" value="<?php echo esc_attr($subtitle) ?>"
            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
          <?php if ($is_wp_theme): ?>
          <div class="mt-1 text-xs text-gray-500"><?php esc_html_e('Shown in the browser tab, and wherever the theme prints a tagline.', 'enrove-folios'); ?></div>
          <?php endif; ?>
        </div>
        <div>
          <label for="collection_tags"
            class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Collection Tags', 'enrove-folios'); ?></label>
          <input type="text" id="collection_tags" name="collection_tags" value="<?php echo esc_attr($collection_tags) ?>"
            placeholder="<?php esc_attr_e('Magazine, 2026, Weekly', 'enrove-folios'); ?>"
            autocomplete="off"
            data-tags="<?php echo esc_attr(wp_json_encode($all_collection_tag_names_list)); ?>"
            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
          <p class="mt-1 mb-0 text-xs text-gray-400">
            <?php esc_html_e('Comma-separated tags. Manage available tags from Settings.', 'enrove-folios'); ?>
            <?php if (current_user_can('manage_options')): ?>
              <a href="<?php echo esc_url($collection_tags_settings_url); ?>"><?php esc_html_e('Open Collections settings', 'enrove-folios'); ?></a>
            <?php endif; ?>
          </p>
        </div>
        <div class="g-folio__media-row">
          <?php if (!$is_wp_theme): ?>
          <div class="g-folio__media-col">
            <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Feature image', 'enrove-folios'); ?></label>
            <input value="<?php echo $feature_image instanceof \WP_Post ? (int) $feature_image->ID : ''; ?>" type="hidden"
              name="feature_image_id" id="feature-media-id">
            <div class="g-folio__media-field">
              <div
                class="g-folio__media-preview-frame flex items-center justify-center rounded border border-gray-200 bg-gray-50 p-2">
                <img id="feature-preview" class="g-folio__media-preview-image" src="<?php echo esc_url($feature_image_src); ?>" />
              </div>
              <div class="g-folio__media-actions">
                <button type="button" id="feature-image" class="button button-secondary"><?php esc_html_e('Replace image', 'enrove-folios'); ?></button>
                <button type="button" data-default-url="<?php echo esc_url($theme_cover_url); ?>" id="use-default-image"
                  class="button-link"><?php esc_html_e('Use default', 'enrove-folios'); ?></button>
              </div>
            </div>
          </div>
          <?php endif; ?>
          <div class="g-folio__media-col">
            <label class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Logo', 'enrove-folios'); ?></label>
            <input value="<?php echo $logo instanceof \WP_Post ? (int) $logo->ID : ''; ?>" type="hidden" name="logo_id"
              id="logo-media-id">
            <div class="g-folio__media-field">
              <div
                class="g-folio__media-preview-frame flex items-center justify-center rounded border border-gray-200 bg-gray-50 p-2">
                <img id="logo-preview" class="g-folio__media-preview-image" src="<?php echo esc_url($logo_image_src); ?>" />
              </div>
              <div class="g-folio__media-actions">
                <button type="button" id="logo-image" class="button button-secondary"><?php esc_html_e('Replace image', 'enrove-folios'); ?></button>
                <button type="button" data-default-url="" id="use-default-logo"
                  class="button-link"><?php esc_html_e('Remove', 'enrove-folios'); ?></button>
              </div>
            </div>
            <div class="mt-3 flex items-center">
              <input type="hidden" name="show_logo" value="0" />
              <input type="checkbox" id="show_logo" name="show_logo" value="1"
                class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" <?php echo checked($show_logo, true, false); ?> />
              <label for="show_logo" class="ml-2 block text-sm text-gray-900"><?php esc_html_e('Include logo', 'enrove-folios'); ?></label>
            </div>
          </div>
        </div>
        <?php
        if ($is_wp_theme) {
          echo '</div></div>';
          return;
        }
        $selected_byline = isset($fields->byline) ? (int) $fields->byline : (int) $selected_author;
        if (isset($fields->show_byline) && (string) $fields->show_byline === '0') {
          $selected_byline = 0;
        } elseif ($selected_byline <= 0) {
          $selected_byline = (int) $selected_author;
        }
        ?>
        <div>
          <label for="byline" class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Byline', 'enrove-folios'); ?></label>
          <?php
          wp_dropdown_users(array(
            'name' => 'byline',
            'id' => 'byline',
            'selected' => $selected_byline,
            'class' => 'block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm',
            'show_option_none' => __('Hide byline', 'enrove-folios'),
            'option_none_value' => '0',
          ));
          ?>
        </div>
        <div>
          <label for="copyright"
            class="block text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide"><?php esc_html_e('Copyright', 'enrove-folios'); ?></label>
          <input placeholder="<?php esc_attr_e('Optional', 'enrove-folios'); ?>" type="text" id="copyright" name="copyright" value="<?php echo esc_attr($copyright) ?>"
            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
        </div>
      </div>
    </div>
    <?php
  }

  /**
   * What each theme would stop showing on this folio if the folio left it.
   *
   * Switching theme deletes nothing: page content is untouched and theme meta
   * survives every save. What a switch does lose is what readers see, and that
   * is what the Change theme dialog confirms. Keyed by the theme being left,
   * each entry is a list of finished sentences, since enrove-main.js has no
   * translation functions of its own:
   *
   * Blocks that theme registered (`<theme-id>/…`): every theme's blocks are
   * registered on every request, so they still render under another theme,
   * but their styles live only in their own theme.css. Proposal details, the
   * one theme-only setting, are checked separately (has_proposal_details()).
   *
   * @return array<string, string[]>
   */
  private function get_theme_switch_impact(): array
  {
    $this->get_fields();
    $folio_id = $this->folio ? (int) $this->folio->ID : 0;
    if (!$folio_id) {
      return array();
    }

    $all_themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $theme_ids = array_map('strval', array_keys($all_themes));

    $page_ids = get_posts(array(
      'post_type' => 'enrove_folio_page',
      'post_status' => array('publish', 'draft', 'pending', 'private', 'future'),
      'posts_per_page' => -1,
      'fields' => 'ids',
      'no_found_rows' => true,
      'orderby' => array('menu_order' => 'ASC', 'ID' => 'ASC'),
      'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- folio_id meta is the only link from a page to its folio.
        array(
          'key' => 'folio_id',
          'value' => $folio_id,
          'compare' => '=',
          'type' => 'NUMERIC',
        ),
      ),
    ));

    // theme id => ['count' => blocks, 'pages' => titles]
    $blocks = array();
    foreach ($page_ids as $page_id) {
      $content = (string) get_post_field('post_content', $page_id);
      if (strpos($content, '<!-- wp:') === false) {
        continue;
      }

      $counts = array();
      self::count_theme_blocks(parse_blocks($content), $theme_ids, $counts);
      foreach ($counts as $theme_id => $count) {
        // Raw, not get_the_title(): the sentence is set as text, so texturised
        // entities would show literally, and a "Private:" prefix is noise here.
        $title = trim((string) get_post_field('post_title', $page_id, 'raw'));
        $blocks[$theme_id]['count'] = ($blocks[$theme_id]['count'] ?? 0) + $count;
        $blocks[$theme_id]['pages'][] = $title !== '' ? $title : __('(no title)', 'enrove-folios');
      }
    }

    $impact = array();
    foreach ($blocks as $theme_id => $found) {
      $titles = array_slice($found['pages'], 0, 5);
      $more = count($found['pages']) - count($titles);
      $page_list = implode(', ', $titles);
      if ($more > 0) {
        /* translators: 1: comma-separated page titles, 2: number of further pages */
        $page_list = sprintf(__('%1$s and %2$s more', 'enrove-folios'), $page_list, number_format_i18n($more));
      }
      $impact[$theme_id][] = sprintf(
        /* translators: 1: number of blocks, 2: theme name, 3: comma-separated page titles */
        _n(
          '%1$s %2$s block loses its styling, on: %3$s.',
          '%1$s %2$s blocks lose their styling, on: %3$s.',
          $found['count'],
          'enrove-folios'
        ),
        number_format_i18n($found['count']),
        $all_themes[$theme_id]['name'] ?? $theme_id,
        $page_list
      );
    }

    return $impact;
  }

  /**
   * What readers lose when the folio goes from a folio theme to a WordPress
   * theme ('to_wordpress') or back ('to_folio'), as sentences.
   *
   * @return array<string, string[]>
   */
  private function get_theme_kind_impact(): array
  {
    $folio_id = $this->get_folio_id();
    $fields = $this->get_fields();

    $first_page = get_post(Utils::get_first_folio_page_id($folio_id));
    $first_title = $first_page ? trim((string) $first_page->post_title) : '';
    $to_wordpress = array();
    if (!$first_page) {
      $to_wordpress[] = __('The folio shows nothing until it has a page.', 'enrove-folios');
    } elseif ((string) $fields->use_folio !== '0') {
      $to_wordpress[] = $first_title !== ''
        /* translators: %s: title of the folio's first page */
        ? sprintf(__('The folio opens on its first page, %s. The cover, byline and copyright stop showing.', 'enrove-folios'), $first_title)
        : __('The folio opens on its first page. The cover, byline and copyright stop showing.', 'enrove-folios');
    } else {
      $to_wordpress[] = __('The byline and copyright stop showing.', 'enrove-folios');
    }
    if ((string) $fields->show_pdf_link === '1') {
      $to_wordpress[] = __('Readers can no longer save it as a PDF.', 'enrove-folios');
    }

    return array(
      'to_wordpress' => $to_wordpress,
      'to_folio' => array(
        (string) $fields->use_folio !== '0'
          ? __('The folio opens on a cover.', 'enrove-folios')
          : __('The folio gets the pages of its new theme.', 'enrove-folios'),
        __('The header, footer, menu, style and colors set for it stop showing.', 'enrove-folios'),
      ),
    );
  }

  /**
   * Proposal meta that readers see only under Enrove Proposal, and that the
   * Change theme dialog warns about leaving behind. Left out: version, status,
   * scheme and the nav toggle, which are derived or only matter once there is
   * something to show; and prepared_by and the revision log, which no theme
   * displays (the log is written on every publish, whatever the theme).
   */
  private const PROPOSAL_DETAIL_KEYS = array(
    'proposal_client_name', 'proposal_client_logo_url', 'proposal_prepared_for',
    'proposal_date', 'proposal_open_text',
    'proposal_contact_name', 'proposal_contact_role', 'proposal_contact_email',
    'proposal_contact_phone', 'proposal_contact_linkedin', 'proposal_contacts',
  );

  /**
   * Whether this folio has stored proposal details. enrove-main.js prefers the
   * Proposal tab's live fields when the tab is on the page, since they hold
   * whatever was typed or cleared since load.
   */
  private function has_proposal_details(): bool
  {
    $fields = $this->get_fields();
    foreach (self::PROPOSAL_DETAIL_KEYS as $key) {
      $value = trim((string) ($fields->$key ?? ''));
      if ($value !== '') {
        return true;
      }
    }

    return false;
  }

  /**
   * Count blocks named `<theme-id>/…`, inner blocks included, per theme.
   *
   * @param array $blocks    parse_blocks() output.
   * @param string[] $theme_ids Registered theme IDs.
   * @param array<string, int> $counts Filled in place.
   */
  private static function count_theme_blocks(array $blocks, array $theme_ids, array &$counts): void
  {
    foreach ($blocks as $block) {
      $owner = \Enrove\Themes\Theme_Blocks::get_owner((string) ($block['blockName'] ?? ''), $theme_ids);
      if ($owner !== '') {
        $counts[$owner] = ($counts[$owner] ?? 0) + 1;
      }
      if (!empty($block['innerBlocks'])) {
        self::count_theme_blocks($block['innerBlocks'], $theme_ids, $counts);
      }
    }
  }

  public function display_theme_selection()
  {
    $fields = $this->get_fields();
    $all_themes = \Enrove\Themes\Themes_Manager::get_all_themes();
    $wp_theme = $this->get_wp_theme();
    $current_id = $wp_theme !== '' ? Catalog::get_choice($wp_theme) : (string) ($fields->theme_id ?? '');
    if ($wp_theme === '' && !isset($all_themes[$current_id])) {
      $current_id = !empty($all_themes) ? (string) array_key_first($all_themes) : '';
    }
    ?>
    <?php /* The same shell and cards as the Add New dialog on All Folios
             (g-add-new-modal, Add_New::display_theme_card()), so changing a
             folio's theme looks like choosing one did. Picking a card only
             stages it: theme_id autosaves the moment it changes, so the
             change waits for Switch theme, and for a confirmation when the
             theme being left would take something off the folio. */ ?>
    <div id="g-theme-picker-modal" class="g-add-new-modal" role="dialog" aria-modal="true"
      aria-labelledby="g-theme-picker-modal-title" hidden
      data-theme-switch-impact="<?php echo esc_attr(wp_json_encode($this->get_theme_switch_impact())); ?>"
      data-theme-kind-impact="<?php echo esc_attr(wp_json_encode($this->get_theme_kind_impact())); ?>">
      <div class="g-add-new-modal__backdrop" data-theme-picker-close></div>
      <div class="g-add-new-modal__dialog">
        <div class="g-add-new-modal__header">
          <h2 id="g-theme-picker-modal-title" class="g-add-new-modal__title">
            <?php esc_html_e('Change theme', 'enrove-folios'); ?>
          </h2>
          <button type="button" class="g-add-new-modal__close" data-theme-picker-close
            aria-label="<?php esc_attr_e('Close', 'enrove-folios'); ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75"
                stroke-linecap="round" />
            </svg>
          </button>
        </div>
        <div class="g-add-new-modal__body">
          <?php /* Two screens in one frame: pick, then — only when leaving the
                   current theme would take something off the folio — confirm.
                   The confirm screen takes the pick screen's height, so the
                   dialog does not jump between them. */ ?>
          <div class="g-dialog-screen" data-theme-switch-pick data-theme-kinds>
            <?php Add_New::display_theme_picker($current_id, false); ?>
            <div class="g-folio__theme-button">
              <button type="button" class="button button-secondary" data-theme-picker-close>
                <?php esc_html_e('Cancel', 'enrove-folios'); ?>
              </button>
              <button type="button" class="button button-primary" data-theme-switch-apply disabled>
                <?php esc_html_e('Switch theme', 'enrove-folios'); ?>
              </button>
            </div>
          </div>

          <?php /* Filled in by enrove-main.js from data-theme-switch-impact:
                   which theme is being left, and what of it is on this folio. */ ?>
          <div class="g-dialog-screen g-dialog-confirm" data-theme-switch-confirm hidden role="group"
            aria-labelledby="g-theme-switch-confirm-lead" aria-describedby="g-theme-switch-confirm-list g-theme-switch-confirm-note"
            data-lead="<?php echo esc_attr(
              /* translators: %s: theme name. Keep the placeholder as %s. */
              __('Leaving %s changes what readers of this folio see:', 'enrove-folios')); ?>"
            data-note="<?php echo esc_attr(
              /* translators: %s: theme name. Keep the placeholder as %s. */
              __('Nothing is deleted. Switch back to %s and it all shows again.', 'enrove-folios')); ?>"
            data-title="<?php echo esc_attr(
              /* translators: %s: theme name. Keep the placeholder as %s. */
              __('Switch to %s?', 'enrove-folios')); ?>"
            data-proposal-details="<?php esc_attr_e('The proposal details stop showing: client, contacts, date and cover button text.', 'enrove-folios'); ?>"
            data-proposal-details-stored="<?php echo $this->has_proposal_details() ? '1' : '0'; ?>"
            data-proposal-detail-fields="<?php echo esc_attr(implode(',', self::PROPOSAL_DETAIL_KEYS)); ?>">
            <div class="g-dialog-confirm__subject" aria-hidden="true">
              <figure class="g-dialog-confirm__figure">
                <img alt="" class="g-dialog-confirm__thumb" data-theme-switch-from-thumb />
                <figcaption data-theme-switch-from-name></figcaption>
              </figure>
              <span class="g-dialog-confirm__arrow dashicons dashicons-arrow-right-alt"></span>
              <figure class="g-dialog-confirm__figure">
                <img alt="" class="g-dialog-confirm__thumb" data-theme-switch-to-thumb />
                <figcaption data-theme-switch-to-name></figcaption>
              </figure>
            </div>
            <div class="g-dialog-confirm__notice">
              <p id="g-theme-switch-confirm-lead" class="g-dialog-confirm__lead" data-theme-switch-confirm-lead></p>
              <ul id="g-theme-switch-confirm-list" class="g-dialog-confirm__list" data-theme-switch-confirm-list></ul>
              <p id="g-theme-switch-confirm-note" class="g-dialog-confirm__note" data-theme-switch-confirm-note></p>
            </div>
            <div class="g-folio__theme-button g-dialog-confirm__actions">
              <button type="button" class="button button-secondary" data-theme-switch-back>
                <?php esc_html_e('Back', 'enrove-folios'); ?>
              </button>
              <button type="button" class="button button-primary" data-theme-switch-confirm-apply>
                <?php esc_html_e('Switch theme', 'enrove-folios'); ?>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php
  }

  public function display_tabs()
  {
    $tabs = $this->get_tabs();
    $tab_key = $this->current_tab();
    ?>
    <nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e('Folio tabs', 'enrove-folios'); ?>">
      <?php
      foreach ($tabs as $tab_id => $tab) {
        $active_class = $tab_key === $tab_id ? ' nav-tab-active' : '';
        $tab_url = self::get_edit_url((int) $this->folio->ID, array('tab_key' => $tab_id));
        echo '<a href="' . esc_url($tab_url) . '" class="nav-tab' . esc_attr($active_class) . '"';
        $this->print_attributes(isset($tab['attrs']) ? $tab['attrs'] : array());
        echo '>' . esc_html($tab['label']) . '</a>';
      }
      ?>
    </nav>
    <?php
  }

  private function get_pages_tab_current_status()
  {
    return Request::choice('post_status', array('all', 'publish', 'draft', 'pending', 'private', 'trash'), 'all');
  }

  private function get_pages_tab_search_term()
  {
    return Request::text('s');
  }

  private function get_pages_tab_current_paged()
  {
    return max(1, Request::int('paged', 1));
  }

  private function get_pages_tab_current_orderby()
  {
    return Request::choice('orderby', array('title', 'menu_order', 'modified'), 'modified');
  }

  private function get_pages_tab_current_order()
  {
    return strtoupper(Request::key('order')) === 'ASC' ? 'ASC' : 'DESC';
  }

  private function build_pages_tab_url($folio_id, $args = array())
  {
    return self::get_edit_url($folio_id, array_merge(array('tab_key' => 'pages'), $args));
  }

  private function get_pages_tab_status_label($status)
  {
    switch ($status) {
      case 'publish':
        return esc_html__('Published', 'enrove-folios');
      case 'draft':
        return esc_html__('Draft', 'enrove-folios');
      case 'pending':
        return esc_html__('Pending', 'enrove-folios');
      case 'private':
        return esc_html__('Private', 'enrove-folios');
      case 'trash':
        return esc_html__('Trash', 'enrove-folios');
      default:
        return esc_html__('All', 'enrove-folios');
    }
  }

  /**
   * Whether the current user may publish folios: the post type's
   * publish_posts cap, which Contributors lack.
   *
   * The constructor asks before the post types are registered (Plugin::init()
   * runs on init priority 0, the CPTs on 10), so without the type object this
   * falls back to publish_posts, which is what capability_type 'post' maps to.
   *
   * @return bool
   */
  public static function can_publish_folios()
  {
    $post_type = get_post_type_object('enrove_folio');

    return current_user_can($post_type ? $post_type->cap->publish_posts : 'publish_posts');
  }

  private function get_folio_status_label($status)
  {
    switch ($status) {
      case 'publish':
        return esc_html__('Published', 'enrove-folios');
      case 'draft':
      case 'auto-draft':
        return esc_html__('Draft', 'enrove-folios');
      case 'pending':
        return esc_html__('Pending', 'enrove-folios');
      case 'private':
        return esc_html__('Private', 'enrove-folios');
      case 'trash':
        return esc_html__('Trash', 'enrove-folios');
      default:
        $status = is_string($status) ? trim($status) : '';
        if ($status === '') {
          return esc_html__('Draft', 'enrove-folios');
        }

        return esc_html(ucwords(str_replace(array('-', '_'), ' ', $status)));
    }
  }

  private function get_pages_tab_status_counts($folio_id)
  {
    global $wpdb;

    $folio_id = (int) $folio_id;
    if ($folio_id <= 0) {
      return array(
        'all' => 0,
        'publish' => 0,
        'draft' => 0,
        'pending' => 0,
        'private' => 0,
        'trash' => 0,
      );
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Per-status page counts for one folio, which no WP API provides (wp_count_posts() cannot filter by meta); prepared, and must reflect pages changed a moment ago.
    $rows = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT p.post_status, COUNT(*) AS num_posts
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
         WHERE p.post_type = %s
           AND pm.meta_key = %s
           AND CAST(pm.meta_value AS UNSIGNED) = %d
         GROUP BY p.post_status",
        static::POST_TYPE,
        'folio_id',
        $folio_id
      )
    );

    $counts = array(
      'publish' => 0,
      'draft' => 0,
      'pending' => 0,
      'private' => 0,
      'future' => 0,
      'trash' => 0,
    );

    foreach ((array) $rows as $row) {
      if (!isset($row->post_status, $row->num_posts)) {
        continue;
      }
      $status = (string) $row->post_status;
      if (array_key_exists($status, $counts)) {
        $counts[$status] = (int) $row->num_posts;
      }
    }

    return array(
      'all' => $counts['publish'] + $counts['draft'] + $counts['pending'] + $counts['private'] + $counts['future'],
      'publish' => $counts['publish'],
      'draft' => $counts['draft'],
      'pending' => $counts['pending'],
      'private' => $counts['private'],
      'trash' => $counts['trash'],
    );
  }

  private function get_pages_tab_results($folio_id, $status, $search, $paged, $orderby, $order, $per_page = 20)
  {
    $query_args = array(
      'post_type' => static::POST_TYPE,
      'post_status' => $status === 'all' ? array('publish', 'draft', 'pending', 'private', 'future') : $status,
      'posts_per_page' => $per_page,
      'paged' => $paged,
      'order' => $order,
      'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- folio_id meta is the page-to-folio link; the Pages tab lists one folio's pages.
        array(
          'key' => 'folio_id',
          'value' => (int) $folio_id,
          'compare' => '=',
          'type' => 'NUMERIC',
        ),
      ),
    );

    if ($orderby === 'menu_order') {
      $query_args['orderby'] = 'menu_order title';
    } elseif ($orderby === 'title') {
      $query_args['orderby'] = 'title';
    } else {
      $query_args['orderby'] = 'modified';
    }

    if ($search !== '') {
      $query_args['s'] = $search;
    }

    $query = new \WP_Query($query_args);

    return array(
      'posts' => (array) $query->posts,
      'total_items' => (int) $query->found_posts,
      'total_pages' => (int) $query->max_num_pages,
    );
  }

  private function get_pages_tab_sort_url($folio_id, $column, $current_orderby, $current_order, $status, $search)
  {
    $next_order = 'ASC';
    if ($column === $current_orderby && $current_order === 'ASC') {
      $next_order = 'DESC';
    }

    return $this->build_pages_tab_url(
      $folio_id,
      array_filter(array(
        'post_status' => $status !== 'all' ? $status : null,
        's' => $search !== '' ? $search : null,
        'orderby' => $column,
        'order' => $next_order,
      ), function ($value) {
        return $value !== null;
      })
    );
  }

  private function get_pages_tab_available_bulk_actions($status)
  {
    if ($status === 'trash') {
      return array(
        'untrash' => esc_html__('Restore', 'enrove-folios'),
        'delete' => esc_html__('Delete Permanently', 'enrove-folios'),
      );
    }

    return array(
      'trash' => esc_html__('Move to Trash', 'enrove-folios'),
    );
  }

  private function process_pages_tab_bulk_action($folio_id, $status, $search, $orderby, $order, $paged)
  {
    // Only the list form carries this nonce. It is verified before the chosen
    // action or the selected pages are read.
    if (!isset($_REQUEST['_enrove_bulk_nonce'])) {
      return;
    }
    check_admin_referer('enrove_bulk_pages_action', '_enrove_bulk_nonce');

    $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '-1';
    if ($action === '-1') {
      $action = isset($_REQUEST['action2']) ? sanitize_key(wp_unslash($_REQUEST['action2'])) : '-1';
    }
    $available_actions = $this->get_pages_tab_available_bulk_actions($status);
    if (!isset($available_actions[$action])) {
      return;
    }

    $post_ids = isset($_REQUEST['post']) ? array_map('intval', (array) wp_unslash($_REQUEST['post'])) : array();
    $post_ids = array_values(array_filter($post_ids));
    if (empty($post_ids)) {
      return;
    }

    $updated_count = 0;
    foreach ($post_ids as $post_id) {
      if (get_post_type($post_id) !== static::POST_TYPE) {
        continue;
      }

      $page_folio_id = (int) get_post_meta($post_id, 'folio_id', true);
      if ($page_folio_id !== (int) $folio_id) {
        continue;
      }

      if (!current_user_can('delete_post', $post_id)) {
        continue;
      }

      switch ($action) {
        case 'trash':
          if (wp_trash_post($post_id)) {
            $updated_count++;
          }
          break;
        case 'untrash':
          if (wp_untrash_post($post_id)) {
            $updated_count++;
          }
          break;
        case 'delete':
          if (wp_delete_post($post_id, true)) {
            $updated_count++;
          }
          break;
      }
    }

    $redirect_args = array_filter(array(
      'post_status' => $status !== 'all' ? $status : null,
      's' => $search !== '' ? $search : null,
      'orderby' => $orderby !== 'modified' ? $orderby : null,
      'order' => $order !== 'DESC' ? $order : null,
      'paged' => $paged > 1 ? $paged : null,
      'bulk_action' => $action,
      'bulk_count' => $updated_count,
    ), function ($value) {
      return $value !== null;
    });

    wp_safe_redirect($this->build_pages_tab_url($folio_id, $redirect_args));
    exit;
  }

  /**
   * Report the outcome of a Pages tab bulk action as a toast.
   *
   * Matches All Folios: the page list stays put and the count is reported over
   * it. Removals report as info rather than success.
   */
  private function queue_pages_tab_bulk_toast()
  {
    $action = Request::key('bulk_action');
    $count = Request::int('bulk_count');
    if ($action === 'import') {
      $this->queue_pages_tab_import_toast($count, Request::int('bulk_skipped'), Request::int('bulk_live') === 1);
      return;
    }
    if ($action === '' || $count < 1) {
      return;
    }

    $message = '';
    $type = \Enrove\Toast::SUCCESS;

    switch ($action) {
      case 'trash':
        $message = sprintf(
          /* translators: %s: number of pages moved to trash */
          _n('%s page moved to Trash.', '%s pages moved to Trash.', $count, 'enrove-folios'),
          number_format_i18n($count)
        );
        $type = \Enrove\Toast::INFO;
        break;
      case 'untrash':
        $message = sprintf(
          /* translators: %s: number of pages restored */
          _n('%s page restored.', '%s pages restored.', $count, 'enrove-folios'),
          number_format_i18n($count)
        );
        break;
      case 'delete':
        $message = sprintf(
          /* translators: %s: number of pages deleted */
          _n('%s page deleted permanently.', '%s pages deleted permanently.', $count, 'enrove-folios'),
          number_format_i18n($count)
        );
        $type = \Enrove\Toast::INFO;
        break;
    }

    if ($message === '') {
      return;
    }

    \Enrove\Toast::add($message, $type, array('bulk_action', 'bulk_count'));
  }

  /**
   * Report an import: how many pages it added, and how many of the posts it
   * named it could not copy (deleted, or no longer the user's to edit, since
   * the dialog listed them). Into an existing folio (import_pages()) the
   * pages come as drafts; a new folio's (Add_New::create_folio()) take its
   * status, so a published one's are live.
   *
   * @param int  $count
   * @param int  $skipped
   * @param bool $live Whether the pages went live.
   */
  private function queue_pages_tab_import_toast($count, $skipped, $live = false)
  {
    $consumed = array('bulk_action', 'bulk_count', 'bulk_skipped', 'bulk_live');
    $not_copied = $skipped > 0
      ? sprintf(
        /* translators: %s: number of posts that could not be copied into the folio */
        _n('%s post could not be copied.', '%s posts could not be copied.', $skipped, 'enrove-folios'),
        number_format_i18n($skipped)
      )
      : '';

    if ($count < 1) {
      if ($not_copied !== '') {
        \Enrove\Toast::error(__('No pages were added.', 'enrove-folios') . ' ' . $not_copied, $consumed);
      }
      return;
    }

    $added = $live
      ? sprintf(
        /* translators: %s: number of pages added to the folio */
        _n('%s page added.', '%s pages added.', $count, 'enrove-folios'),
        number_format_i18n($count)
      )
      : sprintf(
        /* translators: %s: number of pages added to the folio */
        _n('%s page added as a draft.', '%s pages added as drafts.', $count, 'enrove-folios'),
        number_format_i18n($count)
      );

    if ($not_copied !== '') {
      \Enrove\Toast::warning($added . ' ' . $not_copied, $consumed);
      return;
    }
    \Enrove\Toast::success($added, $consumed);
  }

  private function get_pages_tab_last_modified_by($post_id)
  {
    $last_editor_id = (int) get_post_meta($post_id, '_edit_last', true);
    if ($last_editor_id > 0) {
      $user = get_userdata($last_editor_id);
      if ($user) {
        return $user->display_name;
      }
    }

    $author = get_userdata((int) get_post_field('post_author', $post_id));
    return $author ? $author->display_name : esc_html__('Unknown user', 'enrove-folios');
  }

  public function display_tab_pages()
  {
    $folio_id = (int) $this->folio->ID;
    $status = $this->get_pages_tab_current_status();
    $search = $this->get_pages_tab_search_term();
    $paged = $this->get_pages_tab_current_paged();
    $orderby = $this->get_pages_tab_current_orderby();
    $order = $this->get_pages_tab_current_order();

    $status_counts = $this->get_pages_tab_status_counts($folio_id);
    $bulk_actions = $this->get_pages_tab_available_bulk_actions($status);
    $results = $this->get_pages_tab_results($folio_id, $status, $search, $paged, $orderby, $order);
    $posts = (array) $results['posts'];
    $total_items = (int) $results['total_items'];
    $total_pages = (int) $results['total_pages'];
    $quick_edit_table = new Folio_Page_List_Table($this, static::POST_TYPE);
    ?>
    <?php $this->queue_pages_tab_bulk_toast(); ?>
    <form id="pages-filter" method="get">
      <input type="hidden" name="page" value="<?php echo esc_attr(static::PAGE_ID); ?>" />
      <input type="hidden" name="tab_key" value="pages" />
      <input type="hidden" name="folio_id" value="<?php echo esc_attr((string) $folio_id); ?>" />
      <input type="hidden" name="post_status" class="post_status_page" value="<?php echo esc_attr($status); ?>" />
      <input type="hidden" name="orderby" value="<?php echo esc_attr($orderby); ?>" />
      <input type="hidden" name="order" value="<?php echo esc_attr($order); ?>" />
      <?php wp_nonce_field('enrove_bulk_pages_action', '_enrove_bulk_nonce'); ?>
      <?php Request::nonce_field(); ?>

      <ul class="subsubsub">
        <?php
        $total_statuses = count($status_counts);
        $status_index = 0;
        foreach ($status_counts as $status_key => $count) {
          $status_index++;
          $is_active = $status_key === $status;
          $status_url = $this->build_pages_tab_url(
            $folio_id,
            array_filter(array(
              'post_status' => $status_key,
              's' => $search !== '' ? $search : null,
              'orderby' => $orderby !== 'modified' ? $orderby : null,
              'order' => $order !== 'DESC' ? $order : null,
            ), function ($value) {
              return $value !== null;
            })
          );
          ?>
          <li class="<?php echo esc_attr($status_key); ?>">
            <a href="<?php echo esc_url($status_url); ?>" class="<?php echo esc_attr($is_active ? 'current' : ''); ?>">
              <?php echo esc_html($this->get_pages_tab_status_label($status_key)); ?>
              <span class="count">(<?php echo esc_html(number_format_i18n($count)); ?>)</span>
            </a>
            <?php if ($status_index < $total_statuses): ?>
              |
            <?php endif; ?>
          </li>
          <?php
        }
        ?>
      </ul>

      <p class="search-box">
        <label class="screen-reader-text"
          for="post-search-input"><?php esc_html_e('Search folio pages', 'enrove-folios'); ?>:</label>
        <input type="search" id="post-search-input" name="s" value="<?php echo esc_attr($search); ?>" />
        <input type="submit" id="search-submit" class="button"
          value="<?php esc_attr_e('Search Folio Pages', 'enrove-folios'); ?>" />
      </p>

      <div class="tablenav top">
        <div class="alignleft actions bulkactions">
          <label for="bulk-action-selector-top"
            class="screen-reader-text"><?php esc_html_e('Select bulk action', 'enrove-folios'); ?></label>
          <select name="action" id="bulk-action-selector-top">
            <option value="-1"><?php esc_html_e('Bulk actions', 'enrove-folios'); ?></option>
            <?php foreach ($bulk_actions as $action_key => $action_label): ?>
              <option value="<?php echo esc_attr($action_key); ?>"><?php echo esc_html($action_label); ?></option>
            <?php endforeach; ?>
          </select>
          <input type="submit" id="doaction" class="button action" value="<?php esc_attr_e('Apply', 'enrove-folios'); ?>" />
        </div>
        <div class="tablenav-pages">
          <?php if ($total_pages > 1): ?>
            <?php
            $base_url = $this->build_pages_tab_url(
              $folio_id,
              array_filter(array(
                'post_status' => $status !== 'all' ? $status : null,
                's' => $search !== '' ? $search : null,
                'orderby' => $orderby !== 'modified' ? $orderby : null,
                'order' => $order !== 'DESC' ? $order : null,
                'paged' => '%#%',
              ), function ($value) {
                return $value !== null;
              })
            );
            $pagination_links = paginate_links(array(
              'base' => $base_url,
              'format' => '',
              'current' => $paged,
              'total' => $total_pages,
              'type' => 'array',
              'prev_text' => '&lsaquo;',
              'next_text' => '&rsaquo;',
            ));
            ?>
            <span class="displaying-num">
              <?php
              printf(
                /* translators: %s: number of items */
                esc_html(_n('%s item', '%s items', $total_items, 'enrove-folios')),
                esc_html(number_format_i18n($total_items))
              );
              ?>
            </span>
            <span class="pagination-links">
              <?php echo wp_kses_post(implode(' ', (array) $pagination_links)); ?>
            </span>
          <?php else: ?>
            <span class="displaying-num">
              <?php
              printf(
                /* translators: %s: number of items */
                esc_html(_n('%s item', '%s items', $total_items, 'enrove-folios')),
                esc_html(number_format_i18n($total_items))
              );
              ?>
            </span>
          <?php endif; ?>
        </div>
        <br class="clear" />
      </div>

      <table class="wp-list-table widefat striped table-view-list pages">
        <thead>
          <tr>
            <th scope="col" id="cb" class="manage-column column-cb check-column">
              <label class="screen-reader-text"
                for="cb-select-all-1"><?php esc_html_e('Select all pages', 'enrove-folios'); ?></label>
              <input id="cb-select-all-1" type="checkbox" />
            </th>
            <th scope="col"
              class="manage-column column-primary <?php echo esc_attr($orderby === 'title' ? 'sorted ' . strtolower($order) : 'sortable desc'); ?>">
              <a
                href="<?php echo esc_url($this->get_pages_tab_sort_url($folio_id, 'title', $orderby, $order, $status, $search)); ?>">
                <span><?php esc_html_e('Page Name', 'enrove-folios'); ?></span>
                <span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span
                    class="sorting-indicator desc" aria-hidden="true"></span></span>
              </a>
            </th>
            <th scope="col"
              class="manage-column <?php echo esc_attr($orderby === 'menu_order' ? 'sorted ' . strtolower($order) : 'sortable desc'); ?>">
              <a
                href="<?php echo esc_url($this->get_pages_tab_sort_url($folio_id, 'menu_order', $orderby, $order, $status, $search)); ?>">
                <span><?php esc_html_e('Menu Position', 'enrove-folios'); ?></span>
                <span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span
                    class="sorting-indicator desc" aria-hidden="true"></span></span>
              </a>
            </th>
            <th scope="col" class="manage-column"><?php esc_html_e('Publish Status', 'enrove-folios'); ?></th>
            <th scope="col"
              class="manage-column <?php echo esc_attr($orderby === 'modified' ? 'sorted ' . strtolower($order) : 'sortable desc'); ?>">
              <a
                href="<?php echo esc_url($this->get_pages_tab_sort_url($folio_id, 'modified', $orderby, $order, $status, $search)); ?>">
                <span><?php esc_html_e('Last Updated', 'enrove-folios'); ?></span>
                <span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span
                    class="sorting-indicator desc" aria-hidden="true"></span></span>
              </a>
            </th>
          </tr>
        </thead>
        <tbody id="the-list">
          <?php if (!empty($posts)): ?>
            <?php foreach ($posts as $post): ?>
              <?php
              $post_id = (int) $post->ID;
              $post_status = (string) get_post_status($post_id);
              $title = get_the_title($post_id);
              $post_title = $title !== '' ? $title : esc_html__('(no title)', 'enrove-folios');
              $edit_url = get_edit_post_link($post_id, '');
              if (!$edit_url) {
                $edit_url = add_query_arg(
                  array(
                    'post' => $post_id,
                    'action' => 'edit',
                  ),
                  admin_url('post.php')
                );
              }
              $view_url = Utils::get_folio_permalink_by_id($post_id);
              if (!$view_url) {
                $view_url = get_permalink($post_id);
              }
              $is_preview_status = in_array($post_status, array('draft', 'pending', 'future'), true);
              $row_view_url = $view_url;
              $row_view_label = $is_preview_status ? esc_html__('Preview', 'enrove-folios') : esc_html__('View', 'enrove-folios');
              $modified_label = sprintf(
                /* translators: 1: date/time value, 2: user display name */
                esc_html__('%1$s by %2$s', 'enrove-folios'),
                get_the_modified_date(get_option('date_format') . ' ' . get_option('time_format'), $post_id),
                $this->get_pages_tab_last_modified_by($post_id)
              );
              $quick_edit_aria_label = sprintf(
                /* translators: %s: Page title. */
                esc_attr__('Quick edit "%s" inline', 'enrove-folios'),
                wp_strip_all_tags($post_title)
              );
              ?>
              <tr id="post-<?php echo esc_attr((string) $post_id); ?>">
                <th scope="row" class="check-column">
                  <label class="screen-reader-text"
                    for="cb-select-<?php echo esc_attr((string) $post_id); ?>"><?php esc_html_e('Select page', 'enrove-folios'); ?></label>
                  <input id="cb-select-<?php echo esc_attr((string) $post_id); ?>" type="checkbox" name="post[]"
                    value="<?php echo esc_attr((string) $post_id); ?>" />
                </th>
                <td class="title column-title has-row-actions column-primary page-title"
                  data-colname="<?php esc_attr_e('Page Name', 'enrove-folios'); ?>">
                  <strong class="g-folio__title-wrap">
                    <a class="row-title g-folio__truncate-text" href="<?php echo esc_url($edit_url); ?>"
                      title="<?php echo esc_attr($post_title); ?>">
                      <?php echo esc_html($post_title); ?>
                    </a>
                  </strong>
                  <div class="row-actions">
                    <span class="edit"><a href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Edit', 'enrove-folios'); ?></a>
                      |</span>
                    <?php if ($post_status !== 'trash'): ?>
                      <span class="inline hide-if-no-js">
                        <button type="button" class="button-link editinline"
                          aria-label="<?php echo esc_attr($quick_edit_aria_label); ?>"
                          aria-expanded="false"><?php esc_html_e('Quick Edit', 'enrove-folios'); ?></button> |
                      </span>
                    <?php endif; ?>
                    <span class="view"><a href="<?php echo esc_url($row_view_url); ?>" target="_blank"
                        rel="noopener noreferrer"><?php echo esc_html($row_view_label); ?></a> |</span>
                    <?php if ($post_status === 'trash'): ?>
                      <span class="untrash"><a
                          href="<?php echo esc_url(wp_nonce_url(admin_url('post.php?action=untrash&post=' . $post_id), 'untrash-post_' . $post_id)); ?>"><?php esc_html_e('Restore', 'enrove-folios'); ?></a>
                        |</span>
                      <span class="delete"><a class="submitdelete"
                          href="<?php echo esc_url(get_delete_post_link($post_id, '', true)); ?>"><?php esc_html_e('Delete Permanently', 'enrove-folios'); ?></a></span>
                    <?php else: ?>
                      <span class="trash"><a class="submitdelete"
                          href="<?php echo esc_url(get_delete_post_link($post_id)); ?>"><?php esc_html_e('Trash', 'enrove-folios'); ?></a></span>
                    <?php endif; ?>
                  </div>
                  <?php
                  if (function_exists('get_inline_data')) {
                    get_inline_data(get_post($post_id));
                  }
                  ?>
                  <button type="button" class="toggle-row"><span
                      class="screen-reader-text"><?php esc_html_e('Show more details', 'enrove-folios'); ?></span></button>
                </td>
                <td data-colname="<?php esc_attr_e('Menu Position', 'enrove-folios'); ?>">
                  <?php echo esc_html((string) (int) get_post_field('menu_order', $post_id)); ?>
                </td>
                <td data-colname="<?php esc_attr_e('Publish Status', 'enrove-folios'); ?>">
                  <?php
                  $status_object = get_post_status_object($post_status);
                  echo esc_html($status_object && !empty($status_object->label) ? (string) $status_object->label : ucfirst($post_status));
                  ?>
                </td>
                <td data-colname="<?php esc_attr_e('Last Updated', 'enrove-folios'); ?>">
                  <?php echo esc_html($modified_label); ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr class="no-items">
              <td class="colspanchange" colspan="5">
                <?php esc_html_e('No pages found for the current filters.', 'enrove-folios'); ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
        <tfoot>
          <tr>
            <td class="manage-column column-cb check-column">
              <label class="screen-reader-text"
                for="cb-select-all-2"><?php esc_html_e('Select all pages', 'enrove-folios'); ?></label>
              <input id="cb-select-all-2" type="checkbox" />
            </td>
            <th scope="col" class="manage-column column-primary"><?php esc_html_e('Page Name', 'enrove-folios'); ?></th>
            <th scope="col" class="manage-column"><?php esc_html_e('Menu Position', 'enrove-folios'); ?></th>
            <th scope="col" class="manage-column"><?php esc_html_e('Publish Status', 'enrove-folios'); ?></th>
            <th scope="col" class="manage-column"><?php esc_html_e('Last Updated', 'enrove-folios'); ?></th>
          </tr>
        </tfoot>
      </table>

      <?php if (!empty($posts)): ?>
        <?php
        $quick_edit_post = get_post((int) $posts[0]->ID);
        if ($quick_edit_post instanceof \WP_Post) {
          setup_postdata($quick_edit_post);
        }
        $quick_edit_table->inline_edit();
        if ($quick_edit_post instanceof \WP_Post) {
          wp_reset_postdata();
        }
        ?>
      <?php endif; ?>

      <?php if ($total_pages > 1): ?>
        <div class="tablenav bottom">
          <div class="alignleft actions bulkactions">
            <label for="bulk-action-selector-bottom"
              class="screen-reader-text"><?php esc_html_e('Select bulk action', 'enrove-folios'); ?></label>
            <select name="action2" id="bulk-action-selector-bottom">
              <option value="-1"><?php esc_html_e('Bulk actions', 'enrove-folios'); ?></option>
              <?php foreach ($bulk_actions as $action_key => $action_label): ?>
                <option value="<?php echo esc_attr($action_key); ?>"><?php echo esc_html($action_label); ?></option>
              <?php endforeach; ?>
            </select>
            <input type="submit" id="doaction2" class="button action" value="<?php esc_attr_e('Apply', 'enrove-folios'); ?>" />
          </div>
          <div class="tablenav-pages">
            <span class="displaying-num">
              <?php
              printf(
                /* translators: %s: number of items */
                esc_html(_n('%s item', '%s items', $total_items, 'enrove-folios')),
                esc_html(number_format_i18n($total_items))
              );
              ?>
            </span>
            <?php
            $bottom_base_url = $this->build_pages_tab_url(
              $folio_id,
              array_filter(array(
                'post_status' => $status !== 'all' ? $status : null,
                's' => $search !== '' ? $search : null,
                'orderby' => $orderby !== 'modified' ? $orderby : null,
                'order' => $order !== 'DESC' ? $order : null,
                'paged' => '%#%',
              ), function ($value) {
                return $value !== null;
              })
            );
            echo wp_kses_post(
              paginate_links(array(
                'base' => $bottom_base_url,
                'format' => '',
                'current' => $paged,
                'total' => $total_pages,
                'type' => 'plain',
                'prev_text' => '&lsaquo;',
                'next_text' => '&rsaquo;',
              ))
            );
            ?>
          </div>
          <br class="clear" />
        </div>
      <?php else: ?>
        <div class="tablenav bottom">
          <div class="alignleft actions bulkactions">
            <label for="bulk-action-selector-bottom"
              class="screen-reader-text"><?php esc_html_e('Select bulk action', 'enrove-folios'); ?></label>
            <select name="action2" id="bulk-action-selector-bottom">
              <option value="-1"><?php esc_html_e('Bulk actions', 'enrove-folios'); ?></option>
              <?php foreach ($bulk_actions as $action_key => $action_label): ?>
                <option value="<?php echo esc_attr($action_key); ?>"><?php echo esc_html($action_label); ?></option>
              <?php endforeach; ?>
            </select>
            <input type="submit" id="doaction2" class="button action" value="<?php esc_attr_e('Apply', 'enrove-folios'); ?>" />
          </div>
          <br class="clear" />
        </div>
      <?php endif; ?>
    </form>
    <?php
  }

  public function display_page()
  {
    $tab_key = $this->current_tab();

    $folio_id = (int) $this->folio->ID;

    if ($tab_key === 'pages') {
      // The Pages tab holds its own list form, and forms cannot nest, so the
      // header's Save and Publish point at this empty one through their form
      // attribute. It carries no Setup fields; save_folio() keeps what is stored.
      ?>
      <form id="g-folio-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <?php wp_nonce_field(self::get_save_nonce_action($folio_id), 'enrove_nonce'); ?>
        <input type="hidden" name="folio_id" value="<?php echo esc_attr($folio_id); ?>" />
      </form>
      <?php
      // Save stays in the header so it does not move between tabs, but there
      // is nothing on this tab for it to save.
      $original_right_buttons = $this->right_button_items;
      foreach ($this->right_button_items as &$item) {
        if (isset($item['action']) && $item['action'] === 'save_enrove_folio_manual') {
          $item['class'] = 'disabled';
          $item['attrs']['aria-disabled'] = 'true';
          $item['attrs']['data-enrove-save-idle'] = __('Nothing to save here — pages save in the page editor.', 'enrove-folios');
        }
      }
      unset($item);

      parent::display_page();
      $this->display_publish_dialog();
      $this->display_import_dialog();

      $this->right_button_items = $original_right_buttons;
      return;
    }
    ?>
    <form id="g-folio-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
      <?php wp_nonce_field(self::get_save_nonce_action($folio_id), 'enrove_nonce'); ?>
      <input type="hidden" name="folio_id" value="<?php echo esc_attr($folio_id); ?>" />
      <?php parent::display_page() ?>
    </form>
    <?php
    $this->display_publish_dialog();
    // Outside #g-folio-form: it carries a form of its own.
    $this->display_import_dialog();
  }

  /** The Import posts and pages dialog for the open folio; see render_import_dialog(). */
  private function display_import_dialog()
  {
    static::render_import_dialog((int) $this->folio->ID);
  }

  /**
   * The Import posts and pages dialog: search the posts and pages the user may
   * edit and pick some, in order. Its footer is a form: the picks are copied
   * into the folio as draft pages (import_pages()), the classic ones converted
   * to blocks on the way. enrove-import.js fills the list.
   */
  public static function render_import_dialog($folio_id)
  {
    $folio_id = (int) $folio_id;
    ?>
    <div id="g-import-modal" class="g-theme-details g-import" role="dialog" aria-modal="true"
      aria-labelledby="g-import-title" data-enrove-import data-mode="folio"
      data-folio-id="<?php echo esc_attr($folio_id); ?>" hidden>
      <div class="g-theme-details__backdrop" data-enrove-import-close></div>
      <div class="g-theme-details__dialog g-import__dialog" tabindex="-1">
        <div class="g-theme-details__header">
          <h2 id="g-import-title" class="g-theme-details__title"><?php esc_html_e('Import posts and pages', 'enrove-folios'); ?></h2>
          <button type="button" class="g-theme-details__close" data-enrove-import-close
            aria-label="<?php esc_attr_e('Close', 'enrove-folios'); ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
            </svg>
          </button>
        </div>
        <?php static::display_import_picker(); ?>
        <form class="g-theme-details__footer g-import__footer" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
          <?php wp_nonce_field(Folio_Page_Import::get_form_nonce_action($folio_id), Folio_Page_Import::FORM_NONCE_FIELD); ?>
          <input type="hidden" name="action" value="enrove_import_pages" />
          <input type="hidden" name="folio_id" value="<?php echo esc_attr($folio_id); ?>" />
          <p class="g-import__status" data-enrove-import-status><?php esc_html_e('Each one is copied as a draft page, in the order you select them.', 'enrove-folios'); ?></p>
          <button type="button" class="button button-secondary" data-enrove-import-close><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
          <button type="submit" class="button button-primary" data-enrove-import-submit disabled><?php esc_html_e('Import pages', 'enrove-folios'); ?></button>
        </form>
      </div>
    </div>
    <?php
  }

  /**
   * The same picker for a folio still to be created: the Add New dialog's
   * second screen, not a dialog of its own, so picking posts happens in the
   * frame the theme was picked in (the dialog-screens pattern in
   * enrove-main.css). Done returns to the themes with the selection, Cancel
   * with the one it opened on; only the themes screen's Continue creates the
   * folio, through the picker's create form (Add_New::create_folio()).
   */
  public static function render_import_screen()
  {
    ?>
    <div class="g-dialog-screen g-import g-import--screen" data-enrove-import data-mode="new" data-folio-id="0"
      data-title="<?php esc_attr_e('Import posts and pages', 'enrove-folios'); ?>" hidden>
      <?php static::display_import_picker(); ?>
      <div class="g-folio__theme-button g-import__actions">
        <p class="g-import__status" data-enrove-import-status><?php esc_html_e('Each one is copied as a page of the new folio, in the order you select them.', 'enrove-folios'); ?></p>
        <button type="button" class="button button-secondary" data-enrove-import-cancel><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
        <button type="button" class="button button-primary" data-enrove-import-submit><?php esc_html_e('Done', 'enrove-folios'); ?></button>
      </div>
    </div>
    <?php
  }

  /** The search, the type filter and the list, shared by the dialog and the screen. */
  private static function display_import_picker()
  {
    $types = array();
    foreach (Folio_Page_Import::get_post_types() as $type) {
      $object = get_post_type_object($type);
      $types[$type] = $object ? (string) $object->labels->name : $type;
    }
    ?>
    <div class="g-import__controls">
      <label class="screen-reader-text" for="g-import-search"><?php esc_html_e('Search posts and pages', 'enrove-folios'); ?></label>
      <input type="search" id="g-import-search" class="g-import__search" autocomplete="off"
        placeholder="<?php esc_attr_e('Search posts and pages', 'enrove-folios'); ?>" />
      <?php if (count($types) > 1) : ?>
      <div class="g-import__types" role="radiogroup" aria-label="<?php esc_attr_e('Show', 'enrove-folios'); ?>">
        <label class="g-import__type"><input type="radio" name="g-import-type" value="" checked /><span><?php esc_html_e('All', 'enrove-folios'); ?></span></label>
        <?php foreach ($types as $type => $label) : ?>
        <label class="g-import__type"><input type="radio" name="g-import-type" value="<?php echo esc_attr($type); ?>" /><span><?php echo esc_html($label); ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="g-theme-details__body g-import__body">
      <ul class="g-import__list" aria-label="<?php esc_attr_e('Posts and pages', 'enrove-folios'); ?>"></ul>
      <p class="g-import__empty" data-enrove-import-empty hidden></p>
      <button type="button" class="button g-import__more" data-enrove-import-more hidden><?php esc_html_e('Show more', 'enrove-folios'); ?></button>
      <p class="screen-reader-text" aria-live="polite" data-enrove-import-live></p>
    </div>
    <?php
  }

  /**
   * The confirmation behind the header's Publish or Unpublish: what happens
   * to the folio's pages. enrove-main.js opens it, and its confirm button
   * runs the save the header button would have.
   */
  private function display_publish_dialog()
  {
    if (!$this->publish_confirm) {
      return;
    }

    $count = (int) $this->publish_confirm['count'];
    if ($this->publish_confirm['kind'] === 'unpublish') {
      $title = __('Unpublish this folio?', 'enrove-folios');
      $lead = $count > 0
        ? sprintf(
          /* translators: %s: number of published, private or scheduled pages. */
          _n('The folio goes offline, and its %s live page goes back to draft.', 'The folio goes offline, and its %s live pages go back to draft.', $count, 'enrove-folios'),
          number_format_i18n($count)
        )
        : __('The folio goes offline.', 'enrove-folios');
      $notes = array(
        __('While the folio is unpublished, its pages can’t be published on their own.', 'enrove-folios'),
        __('Publishing the folio again puts them back as they were, and publishes its other draft and pending pages.', 'enrove-folios'),
      );
      $confirm = __('Unpublish folio', 'enrove-folios');
    } else {
      $title = __('Publish this folio?', 'enrove-folios');
      $lead = $count > 0
        ? sprintf(
          /* translators: %s: number of pages. */
          _n('The folio goes live, and its %s page is published with it.', 'The folio goes live, and its %s pages are published with it.', $count, 'enrove-folios'),
          number_format_i18n($count)
        )
        : __('The folio goes live.', 'enrove-folios');
      $notes = array(
        __('Once it’s live, each page can be unpublished or published on its own.', 'enrove-folios'),
        __('Unpublishing the folio later returns its live pages to draft until it’s published again.', 'enrove-folios'),
      );
      $confirm = __('Publish folio', 'enrove-folios');
    }
    ?>
    <div id="g-publish-modal" class="g-theme-details g-publish" role="dialog" aria-modal="true"
      aria-labelledby="g-publish-title" aria-describedby="g-publish-desc" hidden>
      <div class="g-theme-details__backdrop" data-enrove-publish-close></div>
      <div class="g-theme-details__dialog g-publish__dialog" tabindex="-1">
        <div class="g-theme-details__header">
          <h2 id="g-publish-title" class="g-theme-details__title"><?php echo esc_html($title); ?></h2>
          <button type="button" class="g-theme-details__close" data-enrove-publish-close
            aria-label="<?php esc_attr_e('Close', 'enrove-folios'); ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
            </svg>
          </button>
        </div>
        <div id="g-publish-desc" class="g-theme-details__body g-dialog-confirm">
          <p class="g-dialog-confirm__lead"><?php echo esc_html($lead); ?></p>
          <ul class="g-dialog-confirm__list">
            <?php foreach ($notes as $note): ?>
              <li><?php echo esc_html($note); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="g-theme-details__footer">
          <button type="button" class="button button-secondary" data-enrove-publish-close><?php esc_html_e('Cancel', 'enrove-folios'); ?></button>
          <button type="button" class="button button-primary" data-enrove-publish-go><?php echo esc_html($confirm); ?></button>
        </div>
      </div>
    </div>
    <?php
  }
}
