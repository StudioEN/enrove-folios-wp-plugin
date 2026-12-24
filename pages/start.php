<?php
namespace Enrove\Pages;

use Enrove\Setup\First_Run;
use Enrove\Themes\Example_Preview;
use Enrove\Themes\Themes_Manager;
use Enrove\Utils\Request;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Starters;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * "What do you want to make?": what All Folios shows while there are no folios,
 * and, once there are some, the same choices in a row above them.
 *
 * Each choice opens a preview over the whole screen: the finished example,
 * every page of it, with what there is to know about it beside it. Nothing is
 * made until Create draft is pressed there, which posts to
 * Add_New::create_folio(). A landing page or a microsite is on a WordPress
 * theme, chosen in the same panel. assets/js/enrove-start.js runs it.
 *
 * @since 1.1.0
 */
class Start
{
  /** View parameter naming a starter there is no WordPress theme for. */
  const ARG = 'start';

  /**
   * Whether All Folios should ask, rather than list folios there are none of.
   * Folios in the trash are not a list to come back to: the question has a link
   * to them, and the trash is the one view they are listed in.
   *
   * @param bool $is_trash Whether that view is the one asked for.
   */
  public static function is_needed(bool $is_trash = false): bool
  {
    if (static::get_starter() !== '') {
      return true;
    }

    return !static::has_folios() && !($is_trash && static::count_trash() > 0);
  }

  /** Folios this user would find in the list: not someone else's private ones. */
  public static function has_folios(): bool
  {
    foreach ((array) wp_count_posts('enrove_folio', 'readable') as $status => $count) {
      if ((int) $count > 0 && !in_array($status, array('trash', 'auto-draft'), true)) {
        return true;
      }
    }

    return false;
  }

  private static function count_trash(): int
  {
    return (int) (wp_count_posts('enrove_folio', 'readable')->trash ?? 0);
  }

  private static function get_starter(): string
  {
    return Request::choice(self::ARG, array(Starters::LANDING, Starters::MICROSITE), '');
  }

  /**
   * What there is to make, most asked for first.
   *
   * @return array[] title, desc, about, points, image, and either theme (a
   *                 folio theme's ID) or starter.
   */
  private static function get_choices(): array
  {
    $pdf = __('Saves as a PDF', 'enrove-folios');
    $choices = array(
      array(
        'title' => __('Ebook', 'enrove-folios'),
        'desc' => __('Chapters, a cover and numbered contents.', 'enrove-folios'),
        'about' => __('A short book to read online, chapter by chapter. Suits guides, reports and long reads.', 'enrove-folios'),
        'points' => array(
          __('Numbered contents beside every chapter', 'enrove-folios'),
          __('Seven book blocks, such as epigraphs, plates and pull quotes', 'enrove-folios'),
          $pdf,
        ),
        'theme' => 'enrove-ebook',
      ),
      array(
        'title' => __('Proposal', 'enrove-folios'),
        'desc' => __('Scope, pricing and timeline for a client.', 'enrove-folios'),
        'about' => __('Everything a client needs to say yes, on one link: the scope, the price, the timeline and who to contact.', 'enrove-folios'),
        'points' => array(
          __('Fourteen blocks, such as pricing tables, timelines and case studies', 'enrove-folios'),
          __('Client, version and contact details on the cover', 'enrove-folios'),
          __('Light and dark modes', 'enrove-folios'),
          $pdf,
        ),
        'theme' => 'enrove-proposal',
      ),
      array(
        'title' => __('Landing page', 'enrove-folios'),
        'desc' => __('One page, in a WordPress theme of its own.', 'enrove-folios'),
        'about' => __('One page with one job: an event, a launch or an offer.', 'enrove-folios'),
        'points' => array(
          __('No menu to lead people away', 'enrove-folios'),
          __('Made of core WordPress blocks', 'enrove-folios'),
          __('Its own colors, fonts, header and footer', 'enrove-folios'),
        ),
        'starter' => Starters::LANDING,
      ),
      array(
        'title' => __('Newsletter', 'enrove-folios'),
        'desc' => __('An issue to read online, story by story.', 'enrove-folios'),
        'about' => __('An issue with a page for each story. Send the link instead of the whole email.', 'enrove-folios'),
        'points' => array(
          __('A header image for each story', 'enrove-folios'),
          __('Colors that follow the reader’s time of day', 'enrove-folios'),
          $pdf,
        ),
        'theme' => 'enrove-newsletter',
      ),
      array(
        'title' => __('Magazine', 'enrove-folios'),
        'desc' => __('Feature stories, led by photographs.', 'enrove-folios'),
        'about' => __('An issue of feature stories, each opening on a large photograph.', 'enrove-folios'),
        'points' => array(
          __('Colors taken from each story’s photo', 'enrove-folios'),
          __('Light and dark modes', 'enrove-folios'),
          $pdf,
        ),
        'theme' => 'enrove-magazine',
      ),
      array(
        'title' => __('Microsite', 'enrove-folios'),
        'desc' => __('A few pages with their own menu.', 'enrove-folios'),
        'about' => __('A small site inside your site, for a project, a campaign or a client.', 'enrove-folios'),
        'points' => array(
          __('Four pages, with a name and menu of their own', 'enrove-folios'),
          __('Made of core WordPress blocks', 'enrove-folios'),
          __('Its own colors, fonts, header and footer', 'enrove-folios'),
        ),
        'starter' => Starters::MICROSITE,
      ),
      array(
        'title' => __('Portfolio', 'enrove-folios'),
        'desc' => __('Selected work, and a page about you.', 'enrove-folios'),
        'about' => __('Your work, how you work, and how to reach you, with nothing competing for attention.', 'enrove-folios'),
        'points' => array(
          __('Contents that stay in view from page to page', 'enrove-folios'),
          __('A plain, typographic layout that suits any subject', 'enrove-folios'),
          $pdf,
        ),
        'theme' => 'folio-starter',
      ),
    );

    $themes = Themes_Manager::get_all_themes();
    // Someone who can neither use a WordPress theme nor allow one has no use
    // for the two that need it.
    $has_starters = Catalog::is_supported() && (current_user_can(Catalog::CAPABILITY) || Catalog::get_usable());

    $available = array();
    foreach ($choices as $choice) {
      if (isset($choice['theme'])) {
        if (!isset($themes[$choice['theme']]) || !Themes_Manager::has_sample_content($choice['theme'])) {
          continue;
        }
        $choice['image'] = $themes[$choice['theme']]['thumbnail_url'];
      } elseif (!$has_starters) {
        continue;
      } else {
        $choice['image'] = ENROVE_ASSETS_URL . 'images/start-' . $choice['starter'] . '.svg';
      }
      $available[] = $choice;
    }

    return $available;
  }

  public static function display(): void
  {
    $wp_themes = Catalog::is_supported() ? Catalog::get_choosable() : array();
    $starter = static::get_starter();
    if ($starter !== '' && !$wp_themes) {
      static::display_no_themes($starter);
      return;
    }

    $choices = static::get_choices();
    static::print_preview_in_footer($choices, $wp_themes);
    $trashed = static::count_trash();
    ?>
<section class="g-start bg-white border border-gray-200 rounded-lg shadow-sm" aria-labelledby="g-start-title">
  <h2 id="g-start-title" class="g-start__title"><?php esc_html_e('What do you want to make?', 'enrove-folios'); ?></h2>
  <p class="g-start__intro"><?php esc_html_e('Look through a finished example. If it fits, start a draft from it and make it yours.', 'enrove-folios'); ?></p>
  <?php static::display_cards($choices, (bool) $wp_themes); ?>
  <div class="g-start__other">
    <p><?php esc_html_e('Rather start blank, or from posts and pages you already have?', 'enrove-folios'); ?></p>
    <button type="button" class="button button-secondary" aria-haspopup="dialog" data-enrove-open-add-new="1"><?php esc_html_e('Choose a theme', 'enrove-folios'); ?></button>
    <?php if ($trashed > 0): ?>
    <a class="g-start__trash" href="<?php echo esc_url(Request::admin_url(All_Folios::PAGE_ID, array('post_status' => 'trash'))); ?>"><?php
      /* translators: %s: number of folios */
      echo esc_html(sprintf(_n('%s folio in Trash', '%s folios in Trash', $trashed, 'enrove-folios'), number_format_i18n($trashed)));
    ?></a>
    <?php endif; ?>
  </div>
</section>
<?php
  }

  /**
   * The same choices for a site with folios: a row to scroll through, after the
   * way to the themes. Show all opens it out, with what each one is, in place of
   * the list.
   */
  public static function display_row(): void
  {
    $wp_themes = Catalog::is_supported() ? Catalog::get_choosable() : array();
    $choices = static::get_choices();
    static::print_preview_in_footer($choices, $wp_themes);
    ?>
<section class="g-start g-start--row bg-white border border-gray-200 rounded-lg shadow-sm" aria-labelledby="g-start-title" data-enrove-start-row>
  <div class="g-start__head">
    <h2 id="g-start-title" class="g-start__title"><?php esc_html_e('Start a new folio', 'enrove-folios'); ?></h2>
    <?php // The script shows it, where the row has more than fits. ?>
    <button type="button" class="g-start__toggle" data-enrove-start-toggle hidden
      data-more="<?php esc_attr_e('Show all', 'enrove-folios'); ?>" data-less="<?php esc_attr_e('Show less', 'enrove-folios'); ?>">
      <span><?php esc_html_e('Show all', 'enrove-folios'); ?></span>
      <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2 4l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
    </button>
  </div>
  <?php static::display_cards($choices, (bool) $wp_themes, true); ?>
</section>
<?php
  }

  /** Outside the page's own layout, which it covers. */
  private static function print_preview_in_footer(array $choices, array $wp_themes): void
  {
    add_action('admin_footer', static function () use ($choices, $wp_themes) {
      static::display_preview($choices, $wp_themes);
    });
  }

  /** @param bool $has_themes Whether to begin with the way to the themes, and a blank folio. */
  private static function display_cards(array $choices, bool $has_wp_themes, bool $has_themes = false): void
  {
    ?>
  <ul class="g-start__grid">
    <?php if ($has_themes): ?>
    <li>
      <button type="button" class="g-start__card" aria-haspopup="dialog" data-enrove-open-add-new="1">
        <span class="g-start__image g-start__image--blank">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 4v16M4 12h16" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
          </svg>
        </span>
        <span class="g-start__name"><?php esc_html_e('Choose a theme', 'enrove-folios'); ?></span>
        <span class="g-start__desc"><?php esc_html_e('Start blank, or from posts and pages you already have.', 'enrove-folios'); ?></span>
      </button>
    </li>
    <?php endif; ?>
    <?php foreach ($choices as $choice): ?>
    <li>
      <?php if (isset($choice['starter']) && !$has_wp_themes): ?>
      <a class="g-start__card" href="<?php echo esc_url(Request::admin_url(All_Folios::PAGE_ID, array(self::ARG => $choice['starter']))); ?>">
        <?php static::display_card($choice); ?>
      </a>
      <?php else: ?>
      <button type="button" class="g-start__card" aria-haspopup="dialog" data-enrove-start="<?php echo esc_attr($choice['theme'] ?? $choice['starter']); ?>">
        <?php static::display_card($choice); ?>
      </button>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
<?php
  }

  /** In place of the preview, where there is no WordPress theme to show it in. */
  private static function display_no_themes(string $starter): void
  {
    ?>
<section class="g-start bg-white border border-gray-200 rounded-lg shadow-sm" aria-labelledby="g-start-title">
  <p class="g-start__back"><a href="<?php echo esc_url(All_Folios::get_url()); ?>"><?php esc_html_e('Back', 'enrove-folios'); ?></a></p>
  <h2 id="g-start-title" class="g-start__title"><?php echo $starter === Starters::LANDING
    ? esc_html__('A landing page needs a WordPress theme', 'enrove-folios')
    : esc_html__('A microsite needs a WordPress theme', 'enrove-folios'); ?></h2>
  <p class="g-start__intro"><?php Add_New::display_no_wp_themes(); ?></p>
</section>
<?php
  }

  private static function display_card(array $choice): void
  {
    ?>
        <span class="g-start__image"><img src="<?php echo esc_url($choice['image']); ?>" alt="" /></span>
        <span class="g-start__name"><?php echo esc_html($choice['title']); ?></span>
        <span class="g-start__desc"><?php echo esc_html($choice['desc']); ?></span>
<?php
  }

  /**
   * The preview, once for every choice: the script shows the pressed one's
   * panel and pages. It looks as the theme picker's preview does (.g-tpp-*).
   *
   * @param array[]     $choices
   * @param \WP_Theme[] $wp_themes By folder name.
   */
  private static function display_preview(array $choices, array $wp_themes): void
  {
    ?>
<div id="g-start-preview" class="g-tpp-overlay g-start-preview" role="dialog" aria-modal="true" tabindex="-1" hidden
  data-url="<?php echo esc_url(site_url('/')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('enrove_theme_preview')); ?>">
  <div class="g-tpp-header">
    <nav class="g-tpp-tabs" aria-label="<?php esc_attr_e('Pages', 'enrove-folios'); ?>" data-enrove-start-pages></nav>
    <?php // Takes the panel's button's place while the panel is hidden. ?>
    <button type="submit" form="g-start-create" class="button button-primary g-start-preview__create" data-enrove-start-create><?php esc_html_e('Create draft', 'enrove-folios'); ?></button>
    <button type="button" class="g-tpp-close g-start-preview__toggle" data-enrove-start-info aria-expanded="true" aria-controls="g-start-preview-info"
      aria-label="<?php esc_attr_e('About this example', 'enrove-folios'); ?>" title="<?php esc_attr_e('About this example', 'enrove-folios'); ?>">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
        <circle cx="9" cy="9" r="7.25" stroke="currentColor" stroke-width="1.5" />
        <path d="M9 8.25v4.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
        <circle cx="9" cy="5.6" r="0.95" fill="currentColor" />
      </svg>
    </button>
    <button type="button" class="g-tpp-close" data-enrove-start-close aria-label="<?php esc_attr_e('Close preview', 'enrove-folios'); ?>" title="<?php esc_attr_e('Close preview', 'enrove-folios'); ?>">
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
      </svg>
    </button>
  </div>
  <div class="g-start-preview__main">
    <div class="g-tpp-iframe-wrap" data-enrove-start-stage>
      <div class="g-tpp-loader" aria-hidden="true"></div>
      <iframe class="g-tpp-iframe" src="about:blank" title="<?php esc_attr_e('Preview', 'enrove-folios'); ?>" sandbox="allow-scripts allow-same-origin"></iframe>
    </div>
    <section id="g-start-preview-info" class="g-start-preview__info" aria-label="<?php esc_attr_e('About this example', 'enrove-folios'); ?>">
      <div class="g-start-preview__body">
        <?php foreach ($choices as $choice) {
          static::display_panel($choice, $wp_themes);
        } ?>
      </div>
      <form id="g-start-create" class="g-start-preview__footer" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('enrove_create_folio_action', 'enrove_nonce', false); ?>
        <input type="hidden" name="action" value="enrove_create_folio" />
        <input type="hidden" name="seed_sample_content" value="1" />
        <input type="hidden" name="themeId" value="" />
        <input type="hidden" name="starter" value="" />
        <button type="submit" class="button button-primary" data-enrove-start-create data-busy="<?php esc_attr_e('Creating…', 'enrove-folios'); ?>"><?php esc_html_e('Create draft', 'enrove-folios'); ?></button>
        <p class="g-start-preview__note"><?php esc_html_e('Nothing is public until you publish it.', 'enrove-folios'); ?></p>
      </form>
    </section>
  </div>
</div>
<?php
  }

  /** What there is to know about one choice, and what the script needs to show it. */
  private static function display_panel(array $choice, array $wp_themes): void
  {
    $is_starter = isset($choice['starter']);
    if ($is_starter && !$wp_themes) {
      return;
    }

    $key = $is_starter ? $choice['starter'] : $choice['theme'];
    $pages = array_column($is_starter ? Starters::get_pages($key) : Themes_Manager::get_sample_content($key)['pages'], 'title');
    if (!$is_starter) {
      array_unshift($pages, __('Cover', 'enrove-folios'));
    }
    ?>
        <div data-enrove-start-panel="<?php echo esc_attr($key); ?>" data-title="<?php echo esc_attr($choice['title']); ?>"
          data-view="<?php echo esc_attr($is_starter ? $key : Example_Preview::VIEW); ?>"
          data-pages="<?php echo esc_attr((string) wp_json_encode($pages)); ?>" hidden>
          <h2 class="g-start-preview__title"><?php echo esc_html($choice['title']); ?></h2>
          <p class="g-start-preview__about"><?php echo esc_html($choice['about']); ?></p>
          <ul class="g-start-preview__points">
            <?php foreach ($choice['points'] as $point): ?>
            <li><?php echo esc_html($point); ?></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($is_starter): ?>
          <div class="g-start-preview__theme">
            <label for="g-start-theme-<?php echo esc_attr($key); ?>"><?php esc_html_e('WordPress theme', 'enrove-folios'); ?></label>
            <select id="g-start-theme-<?php echo esc_attr($key); ?>" data-enrove-start-theme>
              <?php foreach ($wp_themes as $slug => $theme): ?>
              <option value="<?php echo esc_attr(Catalog::get_choice((string) $slug)); ?>"><?php
                echo esc_html((string) $slug === get_stylesheet()
                  /* translators: %s: a WordPress theme's name */
                  ? sprintf(__('%s (your site’s theme)', 'enrove-folios'), (string) $theme->get('Name'))
                  : (string) $theme->get('Name'));
              ?></option>
              <?php endforeach; ?>
            </select>
            <p class="g-start-preview__note"><?php
              esc_html_e('Your site keeps the theme it has.', 'enrove-folios');
              if (current_user_can(Catalog::CAPABILITY)) {
                echo ' ' . esc_html__('Creating the draft allows this theme for folios, and its own code runs there.', 'enrove-folios');
              }
            ?></p>
          </div>
          <?php else: ?>
            <?php static::display_missing_note(); ?>
          <?php endif; ?>
        </div>
<?php
  }

  /** Why the example looks plainer than its picture, for whoever can do something about it. */
  private static function display_missing_note(): void
  {
    if (!First_Run::should_offer()) {
      return;
    }

    $missing = array_keys(array_filter(First_Run::status(), static function ($item) {
      return in_array($item['state'], array('pending', 'partial'), true);
    }));
    if (count($missing) === 2) {
      $note = __('Shown without its own fonts and photos, which are not on your site yet. You can download them beside your draft.', 'enrove-folios');
    } elseif ($missing === array('fonts')) {
      $note = __('Shown without its own fonts, which are not on your site yet. You can download them beside your draft.', 'enrove-folios');
    } else {
      $note = __('Shown without its photos, which are not on your site yet. You can download them beside your draft.', 'enrove-folios');
    }
    ?>
          <p class="g-start-preview__note g-start-preview__missing"><?php echo esc_html($note); ?></p>
<?php
  }
}
