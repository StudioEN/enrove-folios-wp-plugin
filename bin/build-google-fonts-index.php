<?php
/**
 * Enrove Folios — build the Google Fonts family index.
 *
 * Writes assets/data/google-fonts.json: every Google Fonts family with its
 * category and the styles it has, so Settings → Fonts can find a family an
 * administrator names, and ask Google only for styles that exist, without a
 * request until the administrator presses Add. Run it before a release to
 * pick up new families; the plugin itself never fetches the list.
 *
 * The source is the collection WordPress.org publishes for core's own Font
 * Library, so the list is the one WordPress itself offers.
 *
 * Usage:
 *   php bin/build-google-fonts-index.php [--from=<file>] [--url=<url>]
 *
 *   --from=<file>  Read a copy of the collection already on disk.
 *   --url=<url>    Fetch from another address (default: SOURCE_URL below).
 *
 * Not shipped: the package script leaves it out, as it does every bin/ tool.
 *
 * @package Enrove
 */

if (PHP_SAPI !== 'cli') {
  header('HTTP/1.1 403 Forbidden');
  exit('This script can only be run from the command line.');
}

const SOURCE_URL = 'https://s.w.org/images/fonts/wp-6.7/collections/google-fonts-with-preview.json';
const CATEGORIES = ['sans-serif', 'serif', 'display', 'handwriting', 'monospace'];

$options = getopt('', ['from:', 'url:', 'help']);
if (isset($options['help'])) {
  fwrite(STDOUT, "Usage: php bin/build-google-fonts-index.php [--from=<file>] [--url=<url>]\n");
  exit(0);
}

$source = isset($options['from']) ? (string) $options['from'] : (isset($options['url']) ? (string) $options['url'] : SOURCE_URL);
$context = stream_context_create(['http' => ['timeout' => 60, 'user_agent' => 'Enrove Folios index builder']]);
$raw = @file_get_contents($source, false, $context);
if ($raw === false || $raw === '') {
  fwrite(STDERR, "Could not read $source\n");
  exit(1);
}

$collection = json_decode($raw, true);
if (!is_array($collection) || !isset($collection['font_families']) || !is_array($collection['font_families'])) {
  fwrite(STDERR, "$source is not a font collection.\n");
  exit(1);
}

$families = [];
$skipped = [];

foreach ($collection['font_families'] as $item) {
  $settings = $item['font_family_settings'] ?? [];
  $name = (string) ($settings['name'] ?? '');
  $category = (string) (($item['categories'] ?? [])[0] ?? '');

  // The same rule Added_Fonts holds every name to, so nothing listed here
  // can be refused when it is added.
  if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,62}$/', $name) || !in_array($category, CATEGORIES, true)) {
    $skipped[] = $name !== '' ? $name : '(unnamed)';
    continue;
  }

  $styles = [];
  foreach ((array) ($settings['fontFace'] ?? []) as $face) {
    $weight = (string) ($face['fontWeight'] ?? '');
    if (!preg_match('/^[1-9]00$/', $weight)) {
      continue;
    }
    $styles[$weight . (($face['fontStyle'] ?? '') === 'italic' ? 'i' : '')] = true;
  }

  if (empty($styles)) {
    $skipped[] = $name;
    continue;
  }

  // Uprights first, each by weight: the order the css2 API asks for.
  // array_keys() gives '400' back as an integer.
  $styles = array_map('strval', array_keys($styles));
  usort($styles, static function ($a, $b) {
    $italic = (int) (substr($a, -1) === 'i') - (int) (substr($b, -1) === 'i');
    return $italic !== 0 ? $italic : (int) $a - (int) $b;
  });

  $families[$name] = [$name, $category, $styles];
}

ksort($families, SORT_NATURAL | SORT_FLAG_CASE);

$index = [
  'source' => isset($options['from']) ? SOURCE_URL : $source,
  'built' => gmdate('Y-m-d'),
  'families' => array_values($families),
];

$target = dirname(__DIR__) . '/assets/data/google-fonts.json';
if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
  fwrite(STDERR, 'Could not create ' . dirname($target) . "\n");
  exit(1);
}

$json = json_encode($index, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($json === false || file_put_contents($target, $json . "\n") === false) {
  fwrite(STDERR, "Could not write $target\n");
  exit(1);
}

fwrite(STDOUT, sprintf("Wrote %d families (%s KB) to assets/data/google-fonts.json.\n", count($families), number_format(strlen($json) / 1024, 1)));
if (!empty($skipped)) {
  fwrite(STDOUT, 'Skipped ' . count($skipped) . ': ' . implode(', ', $skipped) . "\n");
}
