<?php
namespace Enrove\Pages;

use Enrove\Contents\FolioPage\Publishing;
use Enrove\Setup\First_Run;
use Enrove\Themes\Added_Fonts;
use Enrove\Themes\Customize_Preview;
use Enrove\Utils\Request;
use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Identity;
use Enrove\Wp_Themes\Parts;
use Enrove\Wp_Themes\Styles;
use Enrove\Wp_Themes\Swatches;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The folio editor's Customize tab: what a folio changes on its theme, beside
 * the folio itself, drawn again with each choice before it is saved
 * (Themes\Customize_Preview, enrove-customize.js).
 *
 * Its fields are in the folio's form, and Folio::save_folio() stores them.
 *
 * @since 1.0.0
 */
class Folio_Customize
{
  /** User option set once someone has answered the tip that points here, or opened the tab. Reset clears it. */
  const TIP_META = 'enrove_customize_tip_done';
  /** Its Ajax action, and the action of that request's nonce. */
  const TIP_ACTION = 'enrove_customize_tip';

  /** Styles and sets of colours shown before "Show all": three rows, and one. */
  const SHOWN_LOOKS = 9;
  const SHOWN_COLOR_SETS = 9;

  private $folio_id;
  private $fields;
  private $wp_theme;

  /** @param object $fields The folio's FolioFields. */
  public function __construct(int $folio_id, $fields)
  {
    $this->folio_id = $folio_id;
    $this->fields = $fields;
    $this->wp_theme = Catalog::get_folio_theme($folio_id);
  }

  /**
   * The tip on a new folio's Setup tab, as attributes of the Customize tab it
   * points to (enrove-customize.js). Empty once this person has answered it.
   *
   * @param string $wp_theme The folio's WordPress theme, or '' on a folio theme.
   * @return string[]
   */
  public static function get_tip_attributes(string $wp_theme): array
  {
    if (get_user_option(self::TIP_META)) {
      return array();
    }

    // Only a folio theme's Customize has the offer to download them.
    $missing = $wp_theme === '' && First_Run::should_offer() ? array_keys(First_Run::get_offered_items()) : array();
    if (count($missing) === 2) {
      $text = __('This theme’s fonts and photos aren’t on your site yet. Get them here.', 'enrove-folios');
    } elseif ($missing === array('fonts')) {
      $text = __('This theme’s fonts aren’t on your site yet. Get them here.', 'enrove-folios');
    } elseif ($missing === array('photos')) {
      $text = __('This theme’s photos aren’t on your site yet. Get them here.', 'enrove-folios');
    } else {
      $text = __('Change this folio’s fonts and look here, with a live preview.', 'enrove-folios');
    }

    return array(
      'data-enrove-tip' => $text,
      'data-enrove-tip-button' => __('Got it', 'enrove-folios'),
      'data-enrove-tip-nonce' => wp_create_nonce(self::TIP_ACTION),
    );
  }

  public static function ajax_answer_tip()
  {
    check_ajax_referer(self::TIP_ACTION, 'nonce');
    if (!current_user_can('edit_posts')) {
      wp_send_json_error(null, 403);
    }
    self::finish_tip();
    wp_send_json_success();
  }

  private static function finish_tip()
  {
    if (!get_user_option(self::TIP_META)) {
      update_user_option(get_current_user_id(), self::TIP_META, 1);
    }
  }

  public function display()
  {
    // Whoever has opened the tab needs no pointing to it.
    self::finish_tip();
    ?>
    <div class="g-customize" data-enrove-customize
      data-preview-url="<?php echo esc_url(Customize_Preview::get_base_url($this->folio_id)); ?>"
      data-preview-fields="<?php echo esc_attr(implode(',', Customize_Preview::get_field_names())); ?>">
      <div class="g-customize__panel">
        <?php
        if ($this->wp_theme !== '') {
          $this->display_wp_theme_sections(wp_get_theme($this->wp_theme));
        } else {
          if (First_Run::should_offer()) {
            First_Run::display_offer();
          }
          $this->display_section(__('Fonts', 'enrove-folios'), function () {
            $this->display_fonts(__('Theme default', 'enrove-folios'));
          });
          $this->display_section(__('Labels', 'enrove-folios'), array($this, 'display_labels'));
        }
        ?>
      </div>
      <div class="g-customize__preview">
        <div class="g-customize__bar">
          <span role="status" data-customize-status
            data-saved="<?php esc_attr_e('Preview', 'enrove-folios'); ?>"
            data-unsaved="<?php esc_attr_e('Preview. Not saved yet.', 'enrove-folios'); ?>"><?php esc_html_e('Preview', 'enrove-folios'); ?></span>
          <button type="button" class="button-link" data-customize-discard hidden><?php esc_html_e('Discard changes', 'enrove-folios'); ?></button>
          <div class="g-customize__widths" data-enrove-view-control>
            <?php
            $this->display_segmented_field('customize_width', __('Preview width', 'enrove-folios'), array(
              'desktop' => __('Desktop', 'enrove-folios'),
              'phone' => __('Phone', 'enrove-folios'),
            ), 'desktop');
            ?>
          </div>
        </div>
        <div class="g-customize__stage" data-customize-stage>
          <iframe src="<?php echo esc_url(Customize_Preview::get_base_url($this->folio_id)); ?>" title="<?php esc_attr_e('Folio preview', 'enrove-folios'); ?>"></iframe>
        </div>
      </div>
    </div>
    <?php
  }

  private function display_section(string $title, callable $display)
  {
    ?>
    <section class="g-customize__section">
      <h3 class="g-customize__title"><?php echo esc_html($title); ?></h3>
      <?php $display(); ?>
    </section>
    <?php
  }

  private function display_wp_theme_sections(\WP_Theme $theme)
  {
    $chosen = wp_list_pluck(Styles::get_chosen($this->folio_id, $theme), 'key') + array_fill_keys(Styles::KINDS, '');
    $sets = array_fill_keys(Styles::KINDS, array());
    foreach (Styles::get_variations($theme) as $key => $variation) {
      $sets[$variation['kind']][$key] = array('title' => (string) $variation['title']);
      if ($variation['kind'] !== Styles::FONTS) {
        $sets[$variation['kind']][$key] += Swatches::get($theme, $variation);
      }
    }
    $default = Swatches::get($theme);

    if ($sets[Styles::LOOK]) {
      $this->display_section(__('Style', 'enrove-folios'), function () use ($sets, $default, $chosen) {
        $this->display_looks(array('' => array('title' => __('Theme default', 'enrove-folios')) + $default) + $sets[Styles::LOOK], $chosen[Styles::LOOK]);
      });
    }

    $this->display_section(__('Colors', 'enrove-folios'), function () use ($sets, $default, $chosen) {
      $current = $sets[Styles::COLORS][$chosen[Styles::COLORS]] ?? $sets[Styles::LOOK][$chosen[Styles::LOOK]] ?? $default;
      if ($sets[Styles::COLORS]) {
        $own = array('title' => __('The style’s own colors', 'enrove-folios')) + ($sets[Styles::LOOK][$chosen[Styles::LOOK]] ?? $default);
        $this->display_color_sets(array('' => $own) + $sets[Styles::COLORS], $chosen[Styles::COLORS]);
      }
      $this->display_colors($current, $default);
    });

    $this->display_section(__('Fonts', 'enrove-folios'), function () use ($sets, $chosen) {
      if ($sets[Styles::FONTS]) {
        $options = array('' => __('From the style', 'enrove-folios')) + wp_list_pluck($sets[Styles::FONTS], 'title');
        $this->display_select('wp_font_set', __('Font set', 'enrove-folios'), $options, $chosen[Styles::FONTS]);
        $this->display_fonts(__('From the font set', 'enrove-folios'));
      } else {
        $this->display_fonts($sets[Styles::LOOK] ? __('From the style', 'enrove-folios') : __('Theme default', 'enrove-folios'));
      }
    });

    $this->display_section(__('Header and footer', 'enrove-folios'), function () use ($theme) {
      $this->display_part_select($theme, 'header', 'wp_header', __('Header', 'enrove-folios'));
      $this->display_part_select($theme, 'footer', 'wp_footer', __('Footer', 'enrove-folios'));
      ?>
      <div class="g-customize__check">
        <input type="hidden" name="wp_menu" value="0" />
        <input type="checkbox" id="wp_menu" name="wp_menu" value="1" <?php checked((string) get_post_meta($this->folio_id, Identity::META_MENU, true) !== '0'); ?> />
        <label for="wp_menu"><?php esc_html_e('Show a menu of the folio’s pages', 'enrove-folios'); ?></label>
      </div>
      <?php
    });

    $this->display_section(__('Page titles', 'enrove-folios'), function () {
      $this->display_segmented_field('wp_titles', __('Page titles', 'enrove-folios'), array(
        'inner' => __('After the first', 'enrove-folios'),
        'all' => __('Every page', 'enrove-folios'),
        'none' => __('Hidden', 'enrove-folios'),
      ), Identity::get_titles_choice($this->folio_id));
    });

    // Fonts the theme brings, for the letters on its styles.
    wp_register_style('enrove-swatch-fonts', false, array(), ENROVE_VERSION);
    wp_enqueue_style('enrove-swatch-fonts');
    wp_add_inline_style('enrove-swatch-fonts', wp_strip_all_tags(Swatches::get_font_css()));
  }

  /** @param array[] $looks Key => title and Swatches::get(). */
  private function display_looks(array $looks, string $selected)
  {
    $looks = $this->keep_selected_in_view($looks, $selected, self::SHOWN_LOOKS);
    $index = 0;
    ?>
    <div class="g-looks" id="g-looks" role="radiogroup" aria-label="<?php esc_attr_e('Style', 'enrove-folios'); ?>">
      <?php foreach ($looks as $key => $look): ?>
      <label class="g-look"<?php echo ++$index > self::SHOWN_LOOKS ? ' hidden' : ''; ?>>
        <input type="radio" name="wp_variation" value="<?php echo esc_attr($key); ?>" data-colors="<?php echo esc_attr($this->get_color_data($look)); ?>" <?php checked($selected, (string) $key); ?> />
        <span class="g-look__swatch" style="<?php echo esc_attr('background:' . $look['background'] . ';color:' . $look['heading'] . ';' . ($look['font'] !== '' ? 'font-family:' . $look['font'] : '')); ?>" aria-hidden="true">
          <span>Aa</span>
          <span class="g-look__dots">
            <?php foreach ($look['dots'] as $dot): ?>
            <i style="<?php echo esc_attr('background:' . $dot); ?>"></i>
            <?php endforeach; ?>
          </span>
        </span>
        <span class="g-look__name"><?php echo esc_html($look['title']); ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php
    $this->display_show_all('g-looks', count($looks), self::SHOWN_LOOKS);
  }

  private function display_color_sets(array $sets, string $selected)
  {
    $sets = $this->keep_selected_in_view($sets, $selected, self::SHOWN_COLOR_SETS);
    $index = 0;
    ?>
    <div class="g-color-sets" id="g-color-sets" role="radiogroup" aria-label="<?php esc_attr_e('Color set', 'enrove-folios'); ?>">
      <?php foreach ($sets as $key => $set):
        $other = in_array($set['accent'], array('', $set['background']), true) ? $set['text'] : $set['accent'];
        ?>
      <label class="g-color-set" title="<?php echo esc_attr($set['title']); ?>"<?php echo ++$index > self::SHOWN_COLOR_SETS ? ' hidden' : ''; ?>>
        <input type="radio" name="wp_color_set" value="<?php echo esc_attr($key); ?>" data-colors="<?php echo esc_attr($this->get_color_data($set)); ?>" <?php checked($selected, (string) $key); ?> />
        <span class="g-color-set__swatch" style="<?php echo esc_attr('--g-set-one:' . $set['background'] . ';--g-set-other:' . $other); ?>" aria-hidden="true"></span>
        <span class="screen-reader-text"><?php echo esc_html($set['title']); ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php
    $this->display_show_all('g-color-sets', count($sets), self::SHOWN_COLOR_SETS);
  }

  private function keep_selected_in_view(array $items, string $selected, int $shown): array
  {
    if (!isset($items[$selected]) || array_search($selected, array_map('strval', array_keys($items)), true) < $shown) {
      return $items;
    }

    // After the first, which is the theme's own.
    return array_slice($items, 0, 1, true) + array($selected => $items[$selected]) + $items;
  }

  private function display_show_all(string $id, int $count, int $shown)
  {
    if ($count <= $shown) {
      return;
    }
    ?>
    <button type="button" class="button-link g-customize__more" data-customize-show-all aria-controls="<?php echo esc_attr($id); ?>">
      <?php
      /* translators: %d: how many styles or sets of colors a theme has */
      echo esc_html(sprintf(__('Show all %d', 'enrove-folios'), $count));
      ?>
    </button>
    <?php
  }

  /** The three colours a field can show, as JSON. */
  private function get_color_data(array $swatch): string
  {
    $background = Swatches::get_hex($swatch['background']);

    return (string) wp_json_encode(array(
      'wp_background' => $background,
      'wp_text' => Swatches::get_hex($swatch['text'], $background),
      'wp_accent' => Swatches::get_hex($swatch['accent'], $background),
    ));
  }

  /**
   * The folio's own colours. An empty field shows, but does not hold, the colour
   * it leaves in place: the set's, or the style's.
   */
  private function display_colors(array $current, array $default)
  {
    $colors = json_decode($this->get_color_data($current), true);
    ?>
    <div class="g-colors" data-colors="<?php echo esc_attr($this->get_color_data($default)); ?>" data-empty-label="<?php esc_attr_e('Theme', 'enrove-folios'); ?>">
      <?php foreach (array(
        'wp_background' => array(Styles::META_BACKGROUND, __('Background', 'enrove-folios')),
        'wp_text' => array(Styles::META_TEXT, __('Text', 'enrove-folios')),
        'wp_accent' => array(Styles::META_ACCENT, __('Accent', 'enrove-folios')),
      ) as $name => $color):
        $value = (string) sanitize_hex_color((string) get_post_meta($this->folio_id, $color[0], true));
        $shown = Swatches::get_hex($value !== '' ? $value : $colors[$name]);
        ?>
      <div class="g-colors__row" data-color-field>
        <label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($color[1]); ?></label>
        <?php /* A color input always holds a color, so the text field is the
                 value and this only picks one (enrove-main.js). */ ?>
        <input type="color" class="g-colors__swatch<?php echo $shown === '' ? ' is-empty' : ''; ?>" value="<?php echo esc_attr($shown !== '' ? $shown : '#ffffff'); ?>"
          data-color-swatch aria-label="<?php
            /* translators: %s: which color, e.g. Background */
            echo esc_attr(sprintf(__('Pick a color: %s', 'enrove-folios'), $color[1]));
          ?>" />
        <input type="text" id="<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>"
          class="g-colors__value" maxlength="7" spellcheck="false" autocomplete="off" placeholder="<?php echo esc_attr($colors[$name] !== '' ? $colors[$name] : __('Theme', 'enrove-folios')); ?>" data-color-value />
      </div>
      <?php endforeach; ?>
    </div>
    <p class="g-customize__note"><?php esc_html_e('Accent colors buttons and links. Clear a color to go back to the theme’s.', 'enrove-folios'); ?></p>
    <?php
  }

  /** @param string[] $options Value => label. */
  private function display_select(string $name, string $label, array $options, string $selected)
  {
    ?>
    <div class="g-customize__field">
      <label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label>
      <select id="<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>">
        <?php foreach ($options as $value => $option): ?>
        <option value="<?php echo esc_attr($value); ?>" <?php selected($selected, (string) $value); ?>><?php echo esc_html($option); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php
  }

  private function display_part_select(\WP_Theme $theme, string $area, string $name, string $label)
  {
    $selected = Identity::get_part_choice($this->folio_id, $area);
    $parts = Parts::get_choices($theme, $area);
    // Chosen before, and kept until it is changed.
    if (!in_array($selected, array('enrove', 'none'), true) && !isset($parts[$selected])) {
      $parts = array($selected => __('As the theme has it', 'enrove-folios')) + $parts;
    }
    ?>
    <div class="g-customize__field">
      <label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label>
      <select id="<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>">
        <option value="enrove" <?php selected($selected, 'enrove'); ?>><?php esc_html_e('Simple', 'enrove-folios'); ?></option>
        <option value="none" <?php selected($selected, 'none'); ?>><?php esc_html_e('None', 'enrove-folios'); ?></option>
        <?php if ($parts): ?>
        <optgroup label="<?php
          /* translators: %s: a theme's name */
          echo esc_attr(sprintf(__('From %s', 'enrove-folios'), $theme->get('Name')));
        ?>">
          <?php foreach ($parts as $value => $title): ?>
          <option value="<?php echo esc_attr($value); ?>" <?php selected($selected, $value); ?>><?php echo esc_html($title); ?></option>
          <?php endforeach; ?>
        </optgroup>
        <?php endif; ?>
      </select>
    </div>
    <?php
  }

  /** @param string $default What a picker with nothing chosen says. */
  private function display_fonts(string $default)
  {
    foreach (array(
      'header_font' => array('g-header-font', __('Primary font', 'enrove-folios')),
      'body_font' => array('g-body-font', __('Secondary font', 'enrove-folios')),
    ) as $name => $picker) {
      ?>
      <div class="g-customize__field">
        <label for="<?php echo esc_attr($picker[0]); ?>"><?php echo esc_html($picker[1]); ?></label>
        <select id="<?php echo esc_attr($picker[0]); ?>" name="<?php echo esc_attr($name); ?>">
          <option value=""><?php echo esc_html($default); ?></option>
          <?php $this->display_font_options(Utils::normalize_primary_font_key($this->fields->$name)); ?>
        </select>
      </div>
      <?php
    }
    ?>
    <p class="g-customize__note"><?php esc_html_e('Primary font styles titles and headings. Secondary font styles the body text.', 'enrove-folios'); ?></p>
    <?php if (Font_Dialog::can_add()): ?>
    <div class="g-font-pickers__add">
      <button type="button" class="button-link" data-enrove-font-open aria-haspopup="dialog"><?php esc_html_e('Not listed? Add a font', 'enrove-folios'); ?></button>
    </div>
    <?php endif;
    $this->display_font_availability_hint();
  }

  private function display_labels()
  {
    ?>
    <div class="g-customize__field">
      <label for="g-on-this-page-label"><?php esc_html_e('“On this page” label', 'enrove-folios'); ?></label>
      <?php /* A cover does not show it, so the preview goes to a page that does. */ ?>
      <input type="text" id="g-on-this-page-label" name="on_this_page_label"
        value="<?php echo esc_attr((string) ($this->fields->on_this_page_label ?? '')); ?>"
        placeholder="<?php echo esc_attr(Utils::get_default_on_this_page_label()); ?>"
        data-customize-page="<?php echo esc_attr((string) $this->get_page_with_headings()); ?>" />
    </div>
    <?php
  }

  /** The first page long enough for "On this page", which takes two headings, or 0. */
  private function get_page_with_headings(): int
  {
    $pages = Publishing::get_pages($this->folio_id, Utils::get_listed_page_statuses($this->folio_id));
    foreach (wp_list_sort($pages, array('menu_order' => 'ASC', 'ID' => 'ASC')) as $page) {
      if (count(array_keys(array_column(parse_blocks($page->post_content), 'blockName'), 'core/heading', true)) >= 2) {
        return $page->ID;
      }
    }

    return 0;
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
      <span id="<?php echo esc_attr($name . '-label'); ?>" class="screen-reader-text"><?php echo esc_html($label); ?></span>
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

    $added = Added_Fonts::fonts();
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

  /**
   * A line under the font pickers when the fonts they name are not what a
   * reader will see: not downloaded yet, or the site uses system fonts.
   */
  private function display_font_availability_hint()
  {
    $system = \Enrove\Themes\Font_Library::source() === \Enrove\Themes\Font_Library::SOURCE_SYSTEM;
    $missing = !$system && !empty(\Enrove\Themes\Font_Library::status()['missing']);

    if (!$system && !$missing) {
      return;
    }

    // The offer at the top of the panel says so already, with the download.
    if ($missing && First_Run::should_offer()) {
      return;
    }

    $can_manage = current_user_can('manage_options');
    $fonts_url = Request::admin_url(Settings::PAGE_ID, array('tab_key' => 'fonts'));
    ?>
    <p class="g-font-hint">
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
        <a href="<?php echo esc_url($fonts_url); ?>">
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
}
