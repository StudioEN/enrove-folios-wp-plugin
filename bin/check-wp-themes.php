<?php
/**
 * Checks, on a running site, that a folio on a WordPress theme shows that theme
 * and that nothing else does.
 *
 *   wp eval-file bin/check-wp-themes.php
 *
 * It fetches the home page and every published folio as a signed-out visitor,
 * and changes nothing. The site needs at least one folio of each kind for the
 * result to mean much: it says how many it found. Development only: the package
 * leaves it out.
 */
if (!defined('ABSPATH')) {
	echo "Run this inside WordPress: wp eval-file bin/check-wp-themes.php\n";
	exit(1);
}

use Enrove\Utils\Utils;
use Enrove\Wp_Themes\Catalog;

$enrove_check = static function () {
	$failures = array();
	$counts = array('folio theme' => 0, 'WordPress theme' => 0);
	$fetch = static function ($url) {
		$response = wp_remote_get($url, array('timeout' => 30, 'redirection' => 0));
		return array((int) wp_remote_retrieve_response_code($response), (string) wp_remote_retrieve_body($response));
	};
	// Leaves out what differs between two requests for one page.
	$steady = static function ($html) {
		return preg_replace(array('/\b[0-9a-f]{10}\b/', '/wp-(container|elements)-[\w-]+/', '/\d{10,}/'), 'X', $html);
	};
	$get_options = static function () {
		global $wpdb;
		return $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ('stylesheet', 'template', 'current_theme', 'site_logo') OR option_name LIKE 'theme\\_mods\\_%' ORDER BY option_name", ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read past every filter and cache, on purpose.
	};
	$count_styles = static function () {
		return array_sum((array) wp_count_posts('wp_global_styles'));
	};

	$active = get_option('stylesheet');
	list(, $home) = $fetch(home_url('/'));
	$options = $get_options();
	$styles = $count_styles();

	foreach (get_posts(array('post_type' => 'enrove_folio', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => -1)) as $folio) {
		$is_wp = Catalog::is_wp_theme_folio($folio->ID);
		$slug = Catalog::get_folio_theme($folio->ID);
		list($status, $html) = $fetch(home_url(Utils::get_folio_base_slug() . '/' . $folio->post_name));
		$fail = static function ($what) use (&$failures, $folio) {
			$failures[] = $folio->post_name . ': ' . $what;
		};

		if (!$is_wp) {
			++$counts['folio theme'];
			if (strpos($html, 'wp-block-template-part') !== false || strpos($html, 'class="wp-site-blocks"') !== false) {
				$fail('a folio on a folio theme was rendered by a WordPress theme');
			}
			continue;
		}
		if (Catalog::get_problem($slug) !== '' || !Utils::get_first_folio_page_id($folio->ID)) {
			if ($status !== 404) {
				$fail("its theme cannot be used, but it answered $status");
			}
			continue;
		}

		++$counts['WordPress theme'];
		$theme = wp_get_theme($slug);
		if ($status !== 200 || strpos($html, 'wp-theme-' . sanitize_html_class($theme->get_template())) === false) {
			$fail("did not show $slug (HTTP $status)");
		}
		if ($slug !== $active && $active !== $theme->get_template() && strpos($html, '/themes/' . $active . '/') !== false) {
			$fail("loads a file of the site's theme, $active");
		}
		$blogname = get_option('blogname');
		if ($blogname !== '' && strpos($html, $blogname) !== false && strpos($folio->post_title, $blogname) === false) {
			$fail("shows the site's name, $blogname");
		}
	}

	if ($get_options() !== $options) {
		$failures[] = "showing the folios changed the site's theme options";
	}
	if ($count_styles() !== $styles) {
		$failures[] = 'showing the folios made a Custom Styles post';
	}
	list(, $home_after) = $fetch(home_url('/'));
	if ($steady($home) !== $steady($home_after)) {
		$failures[] = 'the home page differs after showing the folios';
	}

	foreach ($failures as $failure) {
		echo '  ✗ ', $failure, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Terminal output.
	}
	foreach ($counts as $kind => $count) {
		echo '  ', (int) $count, ' folios on a ', $kind, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Terminal output.
	}
	echo $failures ? "\n  " . count($failures) . " failed\n" : "\n  All passed\n";

	return $failures ? 1 : 0;
};

if ($enrove_check()) {
	exit(1);
}
