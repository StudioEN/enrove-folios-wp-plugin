<?php
namespace Enrove\Wp_Themes;

use Enrove\Pexels\Library;
use Enrove\Themes\Themes_Manager;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * What a new folio on a WordPress theme can start with, in place of a folio
 * theme's sample content.
 *
 * Core blocks only, with no colours, fonts or preset names, so a starter takes
 * the look of whichever theme it lands in.
 *
 * @since 1.0.0
 */
class Starters
{
	const BLANK = 'blank';
	const LANDING = 'landing';
	const MICROSITE = 'microsite';

	/** Photos come from this set, and only where they are on the site (Pexels\Library). */
	const IMAGE_SET = 'studio';

	/** @return string[] Key => label. */
	public static function get_labels(): array
	{
		return array(
			self::BLANK => __('Blank', 'enrove-folios'),
			self::LANDING => __('Landing page', 'enrove-folios'),
			self::MICROSITE => __('Microsite', 'enrove-folios'),
		);
	}

	public static function get_folio_title(string $starter): string
	{
		switch ($starter) {
			case self::LANDING:
				return __('A New Landing Page', 'enrove-folios');
			case self::MICROSITE:
				return __('A New Microsite', 'enrove-folios');
		}

		return __('A New Folio', 'enrove-folios');
	}

	/** Folio meta the starter needs: a landing page is one page, with a headline of its own. */
	public static function get_folio_meta(string $starter): array
	{
		return $starter === self::LANDING ? array(Identity::META_MENU => '0', Identity::META_TITLES => 'none') : array();
	}

	/** @return array[] Pages as Add_New::create_sample_pages() takes them. */
	public static function get_pages(string $starter): array
	{
		switch ($starter) {
			case self::LANDING:
				return array(
					static::page(__('Drawing by Hand', 'enrove-folios'), static::get_landing()),
				);
			case self::MICROSITE:
				return array(
					static::page(__('Home', 'enrove-folios'), static::get_home()),
					static::page(__('Work', 'enrove-folios'), static::get_work()),
					static::page(__('About', 'enrove-folios'), static::get_about()),
					static::page(__('Contact', 'enrove-folios'), static::get_contact()),
				);
		}

		return array();
	}

	private static function page(string $title, string $content): array
	{
		return array('title' => $title, 'content' => $content, 'feature_image' => '');
	}

	private static function get_landing(): string
	{
		return static::section(
			static::heading(__('Two days of drawing by hand', 'enrove-folios'), 1)
			. static::paragraph(__('A small workshop for people who plan spaces for a living and miss the pencil. Twelve places, all materials included.', 'enrove-folios'))
			. static::buttons(array(
				'#book' => __('Book a place', 'enrove-folios'),
				'#days' => __('See the two days', 'enrove-folios'),
			))
		)
		. static::image('hero', __('Drawings and tools laid out on an architect’s desk', 'enrove-folios'))
		. static::section(
			static::heading(__('What you leave with', 'enrove-folios'))
			. static::columns(array(
				static::heading(__('A steadier line', 'enrove-folios'), 3)
				. static::paragraph(__('Short exercises each morning, from loose to exact, that you can keep doing at your own desk.', 'enrove-folios')),
				static::heading(__('One finished drawing', 'enrove-folios'), 3)
				. static::paragraph(__('A measured section of the building we work in, drawn at 1:20 and yours to take home.', 'enrove-folios')),
				static::heading(__('A faster way to think', 'enrove-folios'), 3)
				. static::paragraph(__('Ways to test five ideas on paper in the time it takes to model one of them.', 'enrove-folios')),
			))
		)
		. static::section(
			static::heading(__('The two days', 'enrove-folios'), 2, 'days')
			. static::columns(array(
				static::heading(__('Saturday', 'enrove-folios'), 3)
				. static::paragraph(__('Line, tone and scale in the morning. After lunch we survey the building with tapes and start the section.', 'enrove-folios')),
				static::heading(__('Sunday', 'enrove-folios'), 3)
				. static::paragraph(__('We ink the sections, pin them up, and talk about what each drawing says that a render would not.', 'enrove-folios')),
			))
		)
		. static::quote(
			__('I have used something from that weekend in every project since.', 'enrove-folios'),
			__('Last year’s participant', 'enrove-folios')
		)
		. static::section(
			static::heading(__('Good to know', 'enrove-folios'))
			. static::details(__('Do I need to draw well already?', 'enrove-folios'), __('No. If you can hold a pencil and sit with a problem, you are ready.', 'enrove-folios'))
			. static::details(__('What should I bring?', 'enrove-folios'), __('Nothing. Paper, pencils, pens and lunch are on the table.', 'enrove-folios'))
			. static::details(__('Can I cancel?', 'enrove-folios'), __('Up to two weeks before, for a full refund. After that you can pass your place to someone else.', 'enrove-folios'))
		)
		. static::section(
			static::heading(__('Book a place', 'enrove-folios'), 2, 'book')
			. static::paragraph(__('Write to us with your name and the weekend you would like. We answer within a day.', 'enrove-folios'))
			. static::buttons(array('mailto:hello@example.com' => __('Email us', 'enrove-folios')))
		);
	}

	private static function get_home(): string
	{
		return static::section(
			static::heading(__('Rooms that work as hard as you do', 'enrove-folios'), 1)
			. static::paragraph(__('We design small workplaces: studios, clinics and shops, mostly under two hundred square metres.', 'enrove-folios'))
			. static::buttons(array('mailto:hello@example.com' => __('Start a project', 'enrove-folios')))
		)
		. static::image('scene', __('Shadow falling across a concrete stairwell', 'enrove-folios'))
		. static::section(
			static::heading(__('How we help', 'enrove-folios'))
			. static::columns(array(
				static::heading(__('Plan', 'enrove-folios'), 3)
				. static::paragraph(__('We measure how you use the space now, then draw what it could do instead.', 'enrove-folios')),
				static::heading(__('Build', 'enrove-folios'), 3)
				. static::paragraph(__('We run the site with makers we have worked with for years, on a fixed price.', 'enrove-folios')),
				static::heading(__('Tune', 'enrove-folios'), 3)
				. static::paragraph(__('We come back after three months and change what daily use has shown to be wrong.', 'enrove-folios')),
			))
		)
		. static::quote(
			__('They asked more about our mornings than about our budget. It shows in the room.', 'enrove-folios'),
			__('Clinic owner', 'enrove-folios')
		);
	}

	private static function get_work(): string
	{
		return static::paragraph(__('Three recent rooms, and what each one had to solve.', 'enrove-folios'))
		. static::image('process', __('Hands at work on a model in a workshop', 'enrove-folios'))
		. static::heading(__('A print studio in a former garage', 'enrove-folios'))
		. static::paragraph(__('Two presses, one door and no daylight. We cut a rooflight along the full length and hung the drying racks beneath it.', 'enrove-folios'))
		. static::heading(__('A clinic with nowhere to wait', 'enrove-folios'))
		. static::paragraph(__('The corridor became the waiting room: a long bench, low light, and a door between the desk and the conversation.', 'enrove-folios'))
		. static::heading(__('A shop that closes in ten minutes', 'enrove-folios'))
		. static::paragraph(__('Everything on wheels, everything behind one shutter. The owner timed it.', 'enrove-folios'));
	}

	private static function get_about(): string
	{
		return static::paragraph(__('We are four people: two architects, a joiner and a project manager who has never missed a handover date.', 'enrove-folios'))
		. static::heading(__('What we believe', 'enrove-folios'))
		. static::list_items(array(
			__('A room is finished when nobody mentions it any more.', 'enrove-folios'),
			__('Good materials cost less over ten years than cheap ones over three.', 'enrove-folios'),
			__('The people who use a place know more about it than we do.', 'enrove-folios'),
		))
		. static::image('detail', __('A ceramic vessel on a plain surface', 'enrove-folios'))
		. static::heading(__('Where we work', 'enrove-folios'))
		. static::paragraph(__('From a workshop with the kettle by the door. Visitors are welcome on Fridays.', 'enrove-folios'));
	}

	private static function get_contact(): string
	{
		return static::paragraph(__('Tell us about the space, how you use it, and when you would like it done.', 'enrove-folios'))
		. static::buttons(array('mailto:hello@example.com' => __('Email us', 'enrove-folios')))
		. static::section(static::columns(array(
			static::heading(__('Visit', 'enrove-folios'), 3)
			. static::paragraph(__('12 Example Street, open Fridays from nine to five.', 'enrove-folios')),
			static::heading(__('Call', 'enrove-folios'), 3)
			. static::paragraph(__('555 0100, weekdays before noon.', 'enrove-folios')),
		)));
	}

	private static function section(string $blocks): string
	{
		return '<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"3rem","bottom":"3rem"}}},"layout":{"type":"default"}} -->'
			. "\n" . '<div class="wp-block-group alignwide" style="padding-top:3rem;padding-bottom:3rem">' . $blocks . '</div>'
			. "\n<!-- /wp:group -->\n";
	}

	private static function heading(string $text, int $level = 2, string $anchor = ''): string
	{
		return '<!-- wp:heading' . ($level === 2 ? '' : ' {"level":' . $level . '}') . " -->\n"
			. '<h' . $level . ' class="wp-block-heading"' . ($anchor === '' ? '' : ' id="' . esc_attr($anchor) . '"') . '>' . esc_html($text) . '</h' . $level . '>'
			. "\n<!-- /wp:heading -->\n";
	}

	private static function paragraph(string $text): string
	{
		return "<!-- wp:paragraph -->\n<p>" . esc_html($text) . "</p>\n<!-- /wp:paragraph -->\n";
	}

	/** @param string[] $links Address => label. After the first, they are outlined. */
	private static function buttons(array $links): string
	{
		$html = '';
		foreach ($links as $url => $label) {
			$is_first = $html === '';
			$html .= '<!-- wp:button' . ($is_first ? '' : ' {"className":"is-style-outline"}') . " -->\n"
				. '<div class="wp-block-button' . ($is_first ? '' : ' is-style-outline') . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url($url) . '">' . esc_html($label) . '</a></div>'
				. "\n<!-- /wp:button -->\n";
		}

		return "<!-- wp:buttons -->\n" . '<div class="wp-block-buttons">' . $html . "</div>\n<!-- /wp:buttons -->\n";
	}

	/** @param string[] $columns Blocks of each. */
	private static function columns(array $columns): string
	{
		$html = '';
		foreach ($columns as $blocks) {
			$html .= "<!-- wp:column -->\n" . '<div class="wp-block-column">' . $blocks . "</div>\n<!-- /wp:column -->\n";
		}

		return "<!-- wp:columns -->\n" . '<div class="wp-block-columns">' . $html . "</div>\n<!-- /wp:columns -->\n";
	}

	private static function quote(string $text, string $source): string
	{
		// In a section, so that it lines up with the ones around it.
		return static::section("<!-- wp:quote -->\n" . '<blockquote class="wp-block-quote">' . static::paragraph($text)
			. '<cite>' . esc_html($source) . "</cite></blockquote>\n<!-- /wp:quote -->\n");
	}

	private static function details(string $question, string $answer): string
	{
		return "<!-- wp:details -->\n" . '<details class="wp-block-details"><summary>' . esc_html($question) . '</summary>'
			. static::paragraph($answer) . "</details>\n<!-- /wp:details -->\n";
	}

	/** @param string[] $items */
	private static function list_items(array $items): string
	{
		$html = '';
		foreach ($items as $item) {
			$html .= "<!-- wp:list-item -->\n<li>" . esc_html($item) . "</li>\n<!-- /wp:list-item -->\n";
		}

		return "<!-- wp:list -->\n" . '<ul class="wp-block-list">' . $html . "</ul>\n<!-- /wp:list -->\n";
	}

	/** A sample photo, or nothing where the photos are not on the site yet. */
	private static function image(string $role, string $alt): string
	{
		$slug = self::IMAGE_SET . '-' . $role;
		$url = Library::existing_url($slug);
		if ($url === '') {
			return '';
		}

		$credit = Themes_Manager::sample_image_credit_line($slug);

		return '<!-- wp:image {"sizeSlug":"large","linkDestination":"none","align":"wide"} -->' . "\n"
			. '<figure class="wp-block-image alignwide size-large"><img src="' . esc_url($url) . '" alt="' . esc_attr($alt) . '"/>'
			. ($credit === '' ? '' : '<figcaption class="wp-element-caption">' . $credit . '</figcaption>')
			. "</figure>\n<!-- /wp:image -->\n";
	}
}
