<?php
// Opens the Live Preview on the example's Customize tab. That address carries a
// nonce, so the blueprint cannot name it. Only ever runs in the Playground.
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'index.php' === $pagenow && isset( $_GET['enrove-preview'] ) && class_exists( 'Enrove\Pages\Folio' ) ) {
		wp_safe_redirect( Enrove\Pages\Folio::get_edit_url( (int) get_option( 'enrove_preview_folio' ), array( 'tab_key' => 'customize' ) ) );
		exit;
	}
} );
