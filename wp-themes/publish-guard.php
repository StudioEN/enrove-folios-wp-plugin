<?php
namespace Enrove\Wp_Themes;

use Enrove\Contents\FolioPage\Publishing;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * A folio goes live only in a theme it can use.
 *
 * On a WordPress theme that is not allowed, not installed or not supported, its
 * readers would meet a notice. So it cannot be published or scheduled until its
 * theme can be used or it has another, whichever way it is saved. As with a
 * page and its folio (Contents\FolioPage\Publishing), the rule is kept where a
 * post is written, and the screens and the REST API say why.
 *
 * Only going live is held. A published folio whose theme goes missing stays
 * published: installing the theme again brings it back.
 *
 * @since 1.0.0
 */
class Publish_Guard
{
	/** Open to readers, now or on the folio's date. */
	const STATUSES = array('publish', 'future');

	public static function register(): void
	{
		add_filter('wp_insert_post_data', array(static::class, 'hold_folio'), 10, 2);
		add_filter('rest_pre_insert_enrove_folio', array(static::class, 'refuse_rest_publish'), 20);
		// Before Publishing::follow_folio_status() brings its pages live.
		add_action('transition_post_status', array(static::class, 'take_back_folio'), 5, 3);
	}

	/**
	 * Why saving a folio in this status is refused, as get_problem() names it,
	 * or '' when it is not.
	 *
	 * @param int    $folio_id 0 for one being created.
	 * @param string $status   The status asked for.
	 * @param array  $meta     Folio meta saved with it, which may change the theme.
	 */
	public static function get_problem(int $folio_id, string $status, array $meta = array()): string
	{
		// As it is already: published, or scheduled and staying so, which
		// take_back_folio() sees to on its date.
		$stored = $folio_id > 0 ? get_post_status($folio_id) : '';
		if (!in_array($status, self::STATUSES, true) || $stored === 'publish' || $stored === $status) {
			return '';
		}

		return static::get_theme_problem($folio_id, $meta);
	}

	private static function get_theme_problem(int $folio_id, array $meta = array()): string
	{
		$theme_id = $meta['theme_id'] ?? ($folio_id > 0 ? get_post_meta($folio_id, 'theme_id', true) : '');
		if ($theme_id !== Catalog::THEME_ID) {
			return '';
		}
		$slug = $meta[Catalog::META_THEME] ?? ($folio_id > 0 ? get_post_meta($folio_id, Catalog::META_THEME, true) : '');

		return Catalog::get_problem(Catalog::sanitize_slug($slug));
	}

	/**
	 * Keeps the folio in the status it has.
	 *
	 * @param array $data    Slashed, sanitised post data about to be written.
	 * @param array $postarr
	 * @return array
	 */
	public static function hold_folio($data, $postarr)
	{
		// An import writes posts before their meta.
		if (!is_array($data) || ($data['post_type'] ?? '') !== 'enrove_folio' || (defined('WP_IMPORTING') && WP_IMPORTING)) {
			return $data;
		}

		$folio_id = isset($postarr['ID']) ? (int) $postarr['ID'] : 0;
		$meta = isset($postarr['meta_input']) && is_array($postarr['meta_input']) ? $postarr['meta_input'] : array();
		if (static::get_problem($folio_id, (string) ($data['post_status'] ?? ''), $meta) !== '') {
			$status = $folio_id > 0 ? get_post_status($folio_id) : '';
			$data['post_status'] = in_array($status, array('pending', 'private'), true) ? $status : 'draft';
		}

		return $data;
	}

	/**
	 * @param \stdClass|\WP_Error $prepared_post
	 * @return \stdClass|\WP_Error
	 */
	public static function refuse_rest_publish($prepared_post)
	{
		if (is_wp_error($prepared_post) || !isset($prepared_post->post_status)) {
			return $prepared_post;
		}
		$folio_id = isset($prepared_post->ID) ? (int) $prepared_post->ID : 0;
		if (static::get_problem($folio_id, (string) $prepared_post->post_status) === '') {
			return $prepared_post;
		}

		return new \WP_Error('enrove_folio_theme', Catalog::get_problem_message($folio_id), array('status' => 409));
	}

	/**
	 * A scheduled folio's date, and anything else that calls wp_publish_post(),
	 * writes the status straight to the database, past hold_folio().
	 *
	 * @param string   $new_status
	 * @param string   $old_status
	 * @param \WP_Post $post
	 */
	public static function take_back_folio($new_status, $old_status, $post)
	{
		if (
			$new_status !== 'publish'
			|| $old_status === 'publish'
			|| !$post instanceof \WP_Post
			|| $post->post_type !== 'enrove_folio'
			|| (defined('WP_IMPORTING') && WP_IMPORTING)
			|| static::get_theme_problem($post->ID) === ''
		) {
			return;
		}

		Publishing::update_keeping_text($post->ID, array('post_status' => 'draft'));
	}
}
