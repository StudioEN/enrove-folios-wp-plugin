<?php
/**
 * Writes blueprints/blueprint.json, the Live Preview on WordPress.org, from the
 * two preview-*.php files beside this one. Run it after changing either:
 *
 *   php .wordpress-org/build-blueprint.php
 *
 * The file goes in the SVN repository's assets/blueprints/. Nothing in this
 * folder ships in the plugin. The preview installs the released plugin, so the
 * classes the seed uses must exist in the version that is live.
 */
$blueprint = array(
	'$schema'     => 'https://playground.wordpress.net/blueprint-schema.json',
	'landingPage' => '/wp-admin/index.php?enrove-preview=1',
	// For Download Fonts, Download Photos and Add a Font, when pressed.
	'features'    => array('networking' => true),
	'login'       => true,
	'steps'       => array(
		array(
			'step'       => 'installPlugin',
			'pluginData' => array('resource' => 'wordpress.org/plugins', 'slug' => 'enrove-folios'),
			'options'    => array('activate' => true),
		),
		array(
			'step'      => 'installTheme',
			'themeData' => array('resource' => 'wordpress.org/themes', 'slug' => 'twentytwentyfour'),
			'options'   => array('activate' => false),
		),
		array('step' => 'runPHP', 'code' => file_get_contents(__DIR__ . '/preview-seed.php')),
		array('step' => 'mkdir', 'path' => '/wordpress/wp-content/mu-plugins'),
		array(
			'step' => 'writeFile',
			'path' => '/wordpress/wp-content/mu-plugins/enrove-preview.php',
			'data' => file_get_contents(__DIR__ . '/preview-open.php'),
		),
	),
);

$json = json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
file_put_contents(__DIR__ . '/blueprints/blueprint.json', $json);
echo 'Wrote blueprints/blueprint.json, ' . strlen($json) . " bytes (the limit is 100 KB).\n";
