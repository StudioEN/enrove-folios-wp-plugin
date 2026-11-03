<?php
namespace Enrove\Themes;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * The Google Fonts families an administrator can add, from the index that
 * ships in assets/data/google-fonts.json (built by
 * bin/build-google-fonts-index.php from WordPress.org's own collection).
 *
 * Matching is local, so naming a family sends nothing anywhere: the Add a
 * font dialog searches the same file in the browser, and the server checks
 * what it was sent against it here before Font_Library asks Google for
 * anything. Google's css2 API takes a family only as Google writes it
 * ('Space Grotesk', not 'space grotesk') and refuses a request for an italic
 * the family does not have, so the index's name and styles are the ones
 * used, never the request's.
 *
 * @since 0.8.0
 */
class Google_Fonts_Index
{
  /** The index, relative to the plugin root. */
  const FILE = 'assets/data/google-fonts.json';

  /** @var array<string, array{name: string, category: string, styles: string[]}>|null Lowercased name => family. */
  private static $families = null;

  /**
   * @return string Absolute path of the index.
   */
  public static function path(): string
  {
    return ENROVE_PATH . self::FILE;
  }

  /**
   * @return string Public URL of the index, versioned by its modification time.
   */
  public static function url(): string
  {
    $path = static::path();
    $version = file_exists($path) ? (string) filemtime($path) : ENROVE_VERSION;

    return add_query_arg('ver', $version, ENROVE_URL . self::FILE);
  }

  /**
   * Every family in the index.
   *
   * @return array<string, array{name: string, category: string, styles: string[]}>
   */
  public static function all(): array
  {
    if (static::$families !== null) {
      return static::$families;
    }

    static::$families = array();

    $path = static::path();
    $raw = is_readable($path) ? file_get_contents($path) : false;
    $index = is_string($raw) ? json_decode($raw, true) : null;

    foreach ((is_array($index) && isset($index['families']) && is_array($index['families'])) ? $index['families'] : array() as $row) {
      if (!is_array($row) || count($row) < 3 || !is_array($row[2])) {
        continue;
      }

      $name = (string) $row[0];
      static::$families[strtolower($name)] = array(
        'name' => $name,
        'category' => (string) $row[1],
        'styles' => array_values(array_map('strval', $row[2])),
      );
    }

    return static::$families;
  }

  /**
   * The family a name refers to, whatever its capitals and spacing.
   *
   * @param string $name e.g. 'space grotesk'.
   * @return array{name: string, category: string, styles: string[]}|null
   */
  public static function find(string $name): ?array
  {
    $key = strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));
    $families = static::all();

    return $key !== '' && isset($families[$key]) ? $families[$key] : null;
  }
}
