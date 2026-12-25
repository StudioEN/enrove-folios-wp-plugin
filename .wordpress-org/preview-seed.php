<?php
// The example folios in the Live Preview on WordPress.org, made from the
// plugin's own sample content. build-blueprint.php puts this in blueprint.json.
require '/wordpress/wp-load.php';

use Enrove\Themes\Themes_Manager;
use Enrove\Wp_Themes\Catalog;
use Enrove\Wp_Themes\Starters;

$admin = get_user_by( 'login', 'admin' );
wp_update_user( array( 'ID' => $admin->ID, 'display_name' => 'Your Name' ) );
wp_set_current_user( $admin->ID );

// The setup dialog waits behind Finish setup. Nothing is downloaded unasked.
update_user_option( $admin->ID, 'enrove_setup_prompted', 1 );

// Nor does the block editor's welcome guide cover the first page opened.
update_user_meta( $admin->ID, $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', array(
	'core/edit-post' => array( 'welcomeGuide' => false ),
	'_modified'      => gmdate( 'c' ),
) );

function enrove_preview_add_folio( $title, $meta, $pages ) {
	$folio_id = wp_insert_post( wp_slash( array(
		'post_type'   => 'enrove_folio',
		'post_status' => 'publish',
		'post_title'  => $title,
		// The examples have no logo, and a placeholder for one is not part of the show.
		'meta_input'  => array( 'show_logo' => '0' ) + $meta + array( 'use_folio' => '1' ),
	) ) );
	foreach ( $pages as $index => $page ) {
		// The sample photos are not on the site, so their blocks are left out.
		$blocks = array_filter( parse_blocks( $page['content'] ), function ( $block ) {
			return ! in_array( $block['blockName'], array( 'core/image', 'enrove-ebook/plate' ), true );
		} );
		wp_insert_post( wp_slash( array(
			'post_type'    => 'enrove_folio_page',
			'post_status'  => 'publish',
			'post_title'   => $page['title'],
			'post_content' => serialize_blocks( array_values( $blocks ) ),
			'menu_order'   => $index + 1,
			'meta_input'   => array( 'folio_id' => $folio_id ),
		) ) );
	}
	return $folio_id;
}

Catalog::set_is_allowed( 'twentytwentyfour', true );
enrove_preview_add_folio(
	'Drawing by Hand',
	array( 'theme_id' => Catalog::THEME_ID, Catalog::META_THEME => 'twentytwentyfour' ) + Starters::get_folio_meta( Starters::LANDING ),
	Starters::get_pages( Starters::LANDING )
);

foreach ( array( 'enrove-ebook' => 'The Slow Page', 'enrove-proposal' => 'Website Proposal' ) as $theme_id => $title ) {
	$sample = Themes_Manager::get_sample_content( $theme_id );
	$first  = enrove_preview_add_folio(
		$title,
		array( 'theme_id' => $theme_id, 'subtitle' => $sample['subtitle'] ) + $sample['folio_meta'],
		$sample['pages']
	);
}

// The preview opens on the last one, the proposal. See preview-open.php.
update_option( 'enrove_preview_folio', $first );
