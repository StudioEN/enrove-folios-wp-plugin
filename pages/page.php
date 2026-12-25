<?php

namespace Enrove\Pages;

use Enrove\Modules\Assets;
use Enrove\Utils\Request;

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

abstract class Page extends Assets
{

	const PAGE_ID = '';

	/** Path data of the icons in print_search_box(). */
	const SEARCH_ICON = 'M13.25 8a5.25 5.25 0 1 1-10.5 0 5.25 5.25 0 0 1 10.5 0zM12 12l3.5 3.5';
	const CLOSE_ICON = 'M4 4l10 10M14 4L4 14';

	public $tabs;
	public $left_button_items;

	public $right_button_items;

	abstract protected function create_tabs();
	abstract protected function get_title();

	final public static function get_url()
	{
		return admin_url('admin.php?page=' . static::PAGE_ID);
	}

	/**
	 * Register an admin-only POST action handler.
	 */
	final public function add_post_action($action, $handle_name)
	{
		add_action('admin_post_' . $action, [$this, $handle_name]);
	}

	final public function get_tabs()
	{
		$this->ensure_tabs();

		return $this->tabs;
	}

	public function display_page()
	{
		?>
		<div class="wrap">
			<?php $this->display_nav(); ?>
			<?php $this->display_content(); ?>
		</div>
		<?php
	}

	public function display_left_button_items()
	{
		$button_items = $this->left_button_items;
		$this->display_button_items($button_items);
	}

	public function display_right_button_items()
	{
		$button_items = $this->right_button_items;
		$this->display_button_items($button_items);
	}

	/**
	 * Print extra attributes, each escaped where it is printed. A name that is
	 * not a plain attribute name is skipped, as is a null or false value.
	 *
	 * @param array $attrs Attribute name => value.
	 */
	protected function print_attributes($attrs)
	{
		if (empty($attrs) || !is_array($attrs)) {
			return;
		}

		foreach ($attrs as $attr_name => $attr_value) {
			if (!is_string($attr_name) || !preg_match('/^[a-zA-Z_:][a-zA-Z0-9:._-]*$/', $attr_name)) {
				continue;
			}
			if ($attr_value === null || $attr_value === false) {
				continue;
			}

			echo ' ' . esc_attr($attr_name) . '="' . esc_attr((string) $attr_value) . '"';
		}
	}

	/**
	 * A header button's label: its text, or a dashicon with the text kept for
	 * screen readers.
	 *
	 * @param string   $text         Button text.
	 * @param string[] $icon_classes Sanitised icon classes; empty for a text button.
	 */
	protected function print_button_content($text, array $icon_classes)
	{
		if (empty($icon_classes)) {
			echo esc_html($text);
			return;
		}

		echo '<span class="' . esc_attr(implode(' ', $icon_classes)) . '" aria-hidden="true"></span>';
		if ($text !== '') {
			echo '<span class="screen-reader-text">' . esc_html($text) . '</span>';
		}
	}

	/**
	 * One header button, an <a> for a link item and a <button> for an action item.
	 *
	 * @param array    $button_item  The item.
	 * @param string   $classes      Its class list, unescaped.
	 * @param string   $text         Button text.
	 * @param string[] $icon_classes Sanitised icon classes; empty for a text button.
	 */
	protected function print_button_item($button_item, $classes, $text, array $icon_classes)
	{
		$attrs = isset($button_item['attrs']) ? $button_item['attrs'] : array();

		if (isset($button_item['link'])) {
			echo '<a href="' . esc_url($button_item['link']) . '" class="' . esc_attr($classes) . '"';
			$this->print_attributes($attrs);
			echo '>';
			$this->print_button_content($text, $icon_classes);
			echo '</a>';
			return;
		}

		if (!isset($button_item['action'])) {
			return;
		}

		$button_type = 'submit';
		if (isset($button_item['button_type']) && in_array($button_item['button_type'], array('submit', 'button'), true)) {
			$button_type = $button_item['button_type'];
		}

		echo '<button type="' . esc_attr($button_type) . '" name="action" value="' . esc_attr($button_item['action']) . '" class="' . esc_attr($classes) . '"';
		$this->print_attributes($attrs);
		echo '>';
		$this->print_button_content($text, $icon_classes);
		echo '</button>';
	}

	/**
	 * A split button: the item's own action, and beside it a chevron that
	 * opens a menu of related ones ('menu', each a link item or an action item
	 * with an id; 'menu_label' names the chevron). An action entry is a plain
	 * button for a script to bind by its id, not a form submit. enrove-main.js
	 * runs the menu (initMenu()).
	 *
	 * @param array    $button_item    The item, with 'menu'.
	 * @param string   $classes        The main button's class list, unescaped.
	 * @param string   $type_class     ' button-primary', ' button-secondary' or ''.
	 * @param string   $overflow_class ' g-page-header__overflow-item' or ''.
	 * @param string   $text           Button text.
	 * @param string[] $icon_classes   Sanitised icon classes; empty for a text button.
	 */
	protected function print_split_button($button_item, $classes, $type_class, $overflow_class, $text, array $icon_classes)
	{
		$menu_id = wp_unique_id('g-split-menu-');
		$menu_label = isset($button_item['menu_label']) ? (string) $button_item['menu_label'] : __('More actions', 'enrove-folios');
		?>
		<div class="g-split-button<?php echo esc_attr($overflow_class); ?>" data-enrove-menu>
			<?php $this->print_button_item($button_item, $classes . ' g-split-button__main', $text, $icon_classes); ?>
			<button type="button" class="<?php echo esc_attr('button button-compact g-split-button__toggle' . $type_class); ?>" data-enrove-menu-toggle
				aria-haspopup="menu" aria-expanded="false" aria-controls="<?php echo esc_attr($menu_id); ?>"
				aria-label="<?php echo esc_attr($menu_label); ?>" title="<?php echo esc_attr($menu_label); ?>">
				<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
			</button>
			<div class="g-menu" id="<?php echo esc_attr($menu_id); ?>" role="menu" aria-label="<?php echo esc_attr($menu_label); ?>" hidden>
				<?php foreach ($button_item['menu'] as $menu_item):
					$label = isset($menu_item['text']) ? (string) $menu_item['text'] : '';
					$attrs = isset($menu_item['attrs']) ? $menu_item['attrs'] : array();
					if (isset($menu_item['link'])): ?>
						<a class="g-menu__item" role="menuitem" tabindex="-1" href="<?php echo esc_url($menu_item['link']); ?>"<?php $this->print_attributes($attrs); ?>><?php echo esc_html($label); ?></a>
					<?php elseif (isset($menu_item['action'])): ?>
						<button type="button" class="g-menu__item" role="menuitem" tabindex="-1"<?php $this->print_attributes($attrs); ?>><?php echo esc_html($label); ?></button>
					<?php endif;
				endforeach; ?>
			</div>
		</div>
		<?php
	}

	// pages/folio.php display_tabs() loop body:

	public function display_button_items($button_items)
	{
		if (!empty($button_items)) {
			$button_count = count($button_items);
			$group_class = $button_count > 1 ? ' g-page-header__buttons-group' : '';
			echo '<div class="g-page-header__buttons' . esc_attr($group_class) . '">';
			foreach ($button_items as $button_item) {
				$type = isset($button_item['type']) ? $button_item['type'] : 'default';
				$ui = isset($button_item['ui']) ? $button_item['ui'] : 'wp';
				$text = isset($button_item['text']) ? (string) $button_item['text'] : '';
				$icon = isset($button_item['icon']) ? trim((string) $button_item['icon']) : '';
				$has_icon = $icon !== '';
				$icon_classes = array();
				if ($has_icon) {
					$icon_parts = preg_split('/\s+/', $icon);

					if (!empty($icon_parts)) {
						foreach ($icon_parts as $icon_part) {
							$sanitized_icon_part = sanitize_html_class($icon_part);
							if ($sanitized_icon_part !== '') {
								$icon_classes[] = $sanitized_icon_part;
							}
						}
					}

					if (!in_array('dashicons', $icon_classes, true)) {
						array_unshift($icon_classes, 'dashicons');
					}
				}

				$overflow_class = static::is_overflow_item($button_item) ? ' g-page-header__overflow-item' : '';

				if ($ui === 'wp') {
					$type_class = '';
					if ($type === 'primary') {
						$type_class = ' button-primary';
					} else if ($type === 'secondary') {
						$type_class = ' button-secondary';
					}
					// Compact is the size core gives the button beside a screen's title;
					// a plain one is 40px tall from WordPress 7.0.
					$wp_classes = 'button button-compact' . $overflow_class . $type_class;

					if ($has_icon) {
						$wp_classes .= ' g-page-header__icon-button';
					}

					if (!empty($button_item['class'])) {
						$class_parts = preg_split('/\s+/', (string) $button_item['class']);
						if (!empty($class_parts)) {
							foreach ($class_parts as $class_part) {
								$sanitized_class_part = sanitize_html_class($class_part);
								if ($sanitized_class_part !== '') {
									$wp_classes .= ' ' . $sanitized_class_part;
								}
							}
						}
					}

					if (!empty($button_item['menu'])) {
						$this->print_split_button($button_item, $wp_classes, $type_class, $overflow_class, $text, $icon_classes);
						continue;
					}

					$this->print_button_item($button_item, $wp_classes, $text, $icon_classes);
					continue;
				}

				$base_classes = 'inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-medium shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2';

				if ($type === 'primary') {
					$classes = $base_classes . ' border border-transparent bg-indigo-600 text-white hover:bg-indigo-700';
				} else {
					$classes = $base_classes . ' border border-gray-300 bg-white text-gray-700 hover:bg-gray-50';
				}
				$classes .= $overflow_class;

				$this->print_button_item($button_item, isset($button_item['link']) ? 'g-tailwind-link-reset ' . $classes : $classes, $text, $icon_classes);
			}
			echo '</div>';
		}
	}

	/**
	 * Whether a header item moves into the More actions menu at phone width
	 * ('overflow' => true). Only a link, or an action with an id for the menu
	 * item to press, can: anything else stays in the bar.
	 *
	 * @param array $button_item
	 * @return bool
	 */
	protected static function is_overflow_item($button_item)
	{
		if (empty($button_item['overflow'])) {
			return false;
		}

		return isset($button_item['link'])
			|| (isset($button_item['action']) && !empty($button_item['attrs']['id']));
	}

	/**
	 * The header items, left then right, that go into the More actions menu.
	 * A split button goes in whole: its own action, then each entry of its menu.
	 *
	 * @return array[]
	 */
	protected function get_overflow_items()
	{
		$items = array_merge((array) $this->left_button_items, (array) $this->right_button_items);
		$overflow = array();

		foreach ($items as $item) {
			if (!static::is_overflow_item($item)) {
				continue;
			}
			$overflow[] = $item;

			if (!empty($item['menu'])) {
				foreach ($item['menu'] as $menu_item) {
					if (static::is_overflow_item(array('overflow' => true) + $menu_item)) {
						$overflow[] = $menu_item;
					}
				}
			}
		}

		return $overflow;
	}

	/**
	 * The More actions menu: at phone width (enrove-main.css) it stands in for
	 * the header items that carry 'overflow', which are hidden there. A link
	 * is repeated as a link (re-read from the bar's copy when it has an id,
	 * data-enrove-menu-mirror); an action item's menu entry presses the real
	 * control (data-enrove-menu-proxy), so whatever script drives that control
	 * still does. enrove-main.js runs the menu.
	 *
	 * @param array[] $items From get_overflow_items().
	 */
	protected function display_overflow_menu(array $items)
	{
		if (empty($items)) {
			return;
		}

		$menu_id = 'g-page-header-menu';
		?>
		<div class="g-page-header__more" data-enrove-menu>
			<button type="button" class="button button-compact button-secondary g-page-header__icon-button" data-enrove-menu-toggle
				aria-haspopup="menu" aria-expanded="false" aria-controls="<?php echo esc_attr($menu_id); ?>"
				aria-label="<?php esc_attr_e('More actions', 'enrove-folios'); ?>">
				<span class="dashicons dashicons-ellipsis" aria-hidden="true"></span>
			</button>
			<div class="g-menu" id="<?php echo esc_attr($menu_id); ?>" role="menu" aria-label="<?php esc_attr_e('More actions', 'enrove-folios'); ?>" hidden>
				<?php foreach ($items as $item):
					$label = isset($item['menu_text']) ? (string) $item['menu_text'] : (isset($item['text']) ? (string) $item['text'] : '');
					if (isset($item['link'])): ?>
						<a class="g-menu__item" role="menuitem" tabindex="-1" href="<?php echo esc_url($item['link']); ?>"<?php echo !empty($item['attrs']['id']) ? ' data-enrove-menu-mirror="' . esc_attr($item['attrs']['id']) . '"' : ''; ?>><?php echo esc_html($label); ?></a>
					<?php else: ?>
						<button type="button" class="g-menu__item" role="menuitem" tabindex="-1" data-enrove-menu-proxy="<?php echo esc_attr($item['attrs']['id']); ?>"><?php echo esc_html($label); ?></button>
					<?php endif;
				endforeach; ?>
			</div>
		</div>
		<?php
	}

	public function display_tabs()
	{
	}

	/**
	 * Whether this screen's header carries the "Finish setup" button while
	 * first-run setup is unsettled. The folio editor keeps its header for the
	 * folio's own actions.
	 *
	 * @return bool
	 */
	protected function shows_setup_entry()
	{
		return true;
	}

	public function display_nav()
	{
		$tabs = $this->get_tabs();
		$setup_entry = $this->shows_setup_entry() && \Enrove\Setup\First_Run::should_offer();
		$overflow_items = $this->get_overflow_items();
		?>
		<div class="g-page-header">
			<div class="g-page-header__left">
				<h1 class="wp-heading-inline g-page-header__title"><?php echo esc_html($this->get_title()); ?></h1>
				<?php $this->display_left_button_items(); ?>
			</div>
			<?php if (!empty($this->right_button_items) || $setup_entry || !empty($overflow_items)): ?>
			<div class="g-page-header__right">
				<?php if ($setup_entry) { \Enrove\Setup\First_Run::display_header_entry(); } ?>
				<?php $this->display_right_button_items(); ?>
				<?php $this->display_overflow_menu($overflow_items); ?>
			</div>
			<?php endif; ?>
		</div>
		<hr class="wp-header-end">

		<?php
		if (!empty($tabs)) {
			$this->display_tabs();
		}
		?>
		<?php
	}

	/**
	 * The form a list's search field belongs to. It is apart from the list's own,
	 * so that Enter in the field searches: in the list's form it would press the
	 * first button there, which is Apply. Print it outside any other form.
	 *
	 * @param array $args The view searched in: query arguments, without the search.
	 */
	protected function print_search_form(string $form_id, array $args): void
	{
		?>
		<form id="<?php echo esc_attr($form_id); ?>" method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr(static::PAGE_ID); ?>" />
			<?php foreach ($args as $name => $value): ?>
				<?php foreach ((array) $value as $item): ?>
				<input type="hidden" name="<?php echo esc_attr(is_array($value) ? $name . '[]' : $name); ?>" value="<?php echo esc_attr((string) $item); ?>" />
				<?php endforeach; ?>
			<?php endforeach; ?>
			<?php Request::nonce_field(); ?>
		</form>
		<?php
	}

	/**
	 * The search field, for the list's toolbar. On a phone the field waits behind
	 * its icon, which opens it over the filters (enrove-main.js), and a search
	 * under way has the way out of it there instead.
	 *
	 * @param string $clear_url The view without the search.
	 */
	protected function print_search_box(string $form_id, string $label, string $search, string $clear_url): void
	{
		?>
				<p class="search-box" id="g-list-search">
					<label class="screen-reader-text" for="post-search-input"><?php echo esc_html($label); ?></label>
					<input type="search" id="post-search-input" name="s" form="<?php echo esc_attr($form_id); ?>" value="<?php echo esc_attr($search); ?>" enterkeyhint="search" />
					<button type="submit" id="search-submit" class="button" form="<?php echo esc_attr($form_id); ?>">
						<span><?php echo esc_html($label); ?></span>
						<?php $this->print_search_icon(static::SEARCH_ICON); ?>
					</button>
				</p>
				<?php if ($search !== ''): ?>
				<a class="g-list-filter__control g-list-search-toggle" href="<?php echo esc_url($clear_url); ?>" aria-label="<?php esc_attr_e('Clear search', 'enrove-folios'); ?>">
					<?php $this->print_search_icon(static::CLOSE_ICON); ?>
				</a>
				<?php else: ?>
				<button type="button" class="g-list-filter__control g-list-search-toggle" data-enrove-search-toggle aria-expanded="false" aria-controls="g-list-search"
					aria-label="<?php echo esc_attr($label); ?>">
					<?php $this->print_search_icon(static::SEARCH_ICON, 'g-list-search-toggle__open'); ?>
					<?php $this->print_search_icon(static::CLOSE_ICON, 'g-list-search-toggle__close'); ?>
				</button>
				<?php endif; ?>
		<?php
	}

	private function print_search_icon(string $path, string $class = ''): void
	{
		?>
					<svg class="<?php echo esc_attr($class); ?>" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true"><path d="<?php echo esc_attr($path); ?>" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" /></svg>
		<?php
	}

	/**
	 * A list's statuses as core's row of links.
	 *
	 * @param array[] $statuses Status => array('label', 'count', 'url', 'is_current').
	 */
	protected function print_status_links(array $statuses): void
	{
		$last = array_key_last($statuses);
		?>
			<ul class="subsubsub">
				<?php foreach ($statuses as $key => $status): ?>
				<li class="<?php echo esc_attr($key); ?>">
					<a href="<?php echo esc_url($status['url']); ?>"<?php echo $status['is_current'] ? ' class="current" aria-current="page"' : ''; ?>>
						<?php echo esc_html($status['label']); ?>
						<span class="count">(<?php echo esc_html(number_format_i18n($status['count'])); ?>)</span>
					</a>
					<?php echo $key !== $last ? '|' : ''; ?>
				</li>
				<?php endforeach; ?>
			</ul>
		<?php
	}

	/** The same statuses as a menu in the toolbar, which takes the links' place on a phone. */
	protected function print_status_filter(array $statuses): void
	{
		$current = '';
		$items = array();
		foreach ($statuses as $key => $status) {
			if ($key === 'all') {
				$status['label'] = __('All statuses', 'enrove-folios');
			} elseif ($status['is_current']) {
				$current = $status['label'];
			}
			$items[] = $status;
		}

		$this->print_filter_menu(
			'g-status-filter-menu',
			__('Filter by status', 'enrove-folios'),
			/* translators: %s: status, such as Draft */
			$current !== '' ? sprintf(__('Status: %s', 'enrove-folios'), $current) : __('All statuses', 'enrove-folios'),
			$current !== '' ? $current : __('Status', 'enrove-folios'),
			$current !== '',
			$items,
			'g-list-filter--phone'
		);
	}

	/**
	 * A filter in a list's toolbar: a button that says what it is set to, and a
	 * menu of links to choose from.
	 *
	 * @param string  $text   What the button says: the filter and its value.
	 * @param string  $short  What there is room for on a phone: the value, or the filter's name when it is not set.
	 * @param bool    $is_set Whether it narrows the list.
	 * @param array[] $items  Each array('label', 'count' (optional), 'url', 'is_current').
	 */
	protected function print_filter_menu(string $id, string $menu_label, string $text, string $short, bool $is_set, array $items, string $class = ''): void
	{
		?>
					<div class="<?php echo esc_attr(trim('g-list-filter ' . $class)); ?>" data-enrove-menu>
						<button type="button" class="g-list-filter__control<?php echo $is_set ? ' is-active' : ''; ?>" data-enrove-menu-toggle
							aria-label="<?php echo esc_attr($text); ?>" aria-haspopup="menu" aria-expanded="false" aria-controls="<?php echo esc_attr($id); ?>">
							<?php $this->print_filter_text($text, $short); ?>
							<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2 4l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
						</button>
						<div class="g-menu g-list-filter__menu" id="<?php echo esc_attr($id); ?>" role="menu" aria-label="<?php echo esc_attr($menu_label); ?>" hidden>
							<?php foreach ($items as $item): ?>
							<a class="g-menu__item" role="menuitem" tabindex="-1" href="<?php echo esc_url($item['url']); ?>"<?php echo $item['is_current'] ? ' aria-current="true"' : ''; ?>>
								<span class="g-list-filter__name"><?php echo esc_html($item['label']); ?></span>
								<?php if (isset($item['count'])): ?>
								<span class="g-list-filter__count"><?php echo esc_html(number_format_i18n($item['count'])); ?></span>
								<?php endif; ?>
							</a>
							<?php endforeach; ?>
						</div>
					</div>
		<?php
	}

	protected function print_filter_text(string $text, string $short): void
	{
		?>
							<span class="g-list-filter__text g-list-filter__text--full"><?php echo esc_html($text); ?></span>
							<span class="g-list-filter__text g-list-filter__text--short"><?php echo esc_html($short); ?></span>
		<?php
	}

	/**
	 * A row in a line, under its title on a phone while the row is closed.
	 *
	 * @param string[] $facts
	 */
	protected function print_row_summary(array $facts): void
	{
		?>
									<div class="g-row-summary"><?php echo esc_html(implode(' · ', $facts)); ?></div>
		<?php
	}

	/**
	 * A list's pager, once, under the table: how many items, and core's buttons
	 * around "1 of 2".
	 *
	 * @param string $url The view, without its page number.
	 */
	protected function print_pager(int $total_items, int $total_pages, int $paged, string $url): void
	{
		?>
				<div class="tablenav-pages g-list-pager">
					<span class="displaying-num">
						<?php
						printf(
							/* translators: %s: number of items */
							esc_html(_n('%s item', '%s items', $total_items, 'enrove-folios')),
							esc_html(number_format_i18n($total_items))
						);
						?>
					</span>
					<?php if ($total_pages > 1): ?>
					<span class="pagination-links">
						<?php
						// To the ends only where that is not the previous or next page.
						if ($total_pages > 2) {
							$this->print_pager_button('first-page', '«', __('First page', 'enrove-folios'), $paged > 1 ? add_query_arg('paged', 1, $url) : '');
						}
						$this->print_pager_button('prev-page', '‹', __('Previous page', 'enrove-folios'), $paged > 1 ? add_query_arg('paged', $paged - 1, $url) : '');
						?>
						<span class="paging-input">
							<span class="screen-reader-text"><?php esc_html_e('Current page', 'enrove-folios'); ?></span>
							<?php
							/* translators: 1: current page number, 2: number of pages */
							echo esc_html(sprintf(_x('%1$s of %2$s', 'paging', 'enrove-folios'), number_format_i18n($paged), number_format_i18n($total_pages)));
							?>
						</span>
						<?php
						$this->print_pager_button('next-page', '›', __('Next page', 'enrove-folios'), $paged < $total_pages ? add_query_arg('paged', $paged + 1, $url) : '');
						if ($total_pages > 2) {
							$this->print_pager_button('last-page', '»', __('Last page', 'enrove-folios'), $paged < $total_pages ? add_query_arg('paged', $total_pages, $url) : '');
						}
						?>
					</span>
					<?php endif; ?>
				</div>
		<?php
	}

	/** @param string $url '' where there is no such page. */
	private function print_pager_button(string $class, string $arrow, string $label, string $url): void
	{
		if ($url === ''): ?>
						<span class="tablenav-pages-navspan button disabled" aria-hidden="true"><?php echo esc_html($arrow); ?></span>
		<?php else: ?>
						<a class="<?php echo esc_attr($class); ?> button" href="<?php echo esc_url($url); ?>"><span class="screen-reader-text"><?php echo esc_html($label); ?></span><span aria-hidden="true"><?php echo esc_html($arrow); ?></span></a>
		<?php endif;
	}

	public function display_content()
	{

	}

	private function ensure_tabs()
	{
		if ($this->tabs === null) {
			$this->tabs = $this->create_tabs();
			$page_id = static::PAGE_ID;

			do_action("enrove/after_create_page/{$page_id}", $this);
		}
	}
}
