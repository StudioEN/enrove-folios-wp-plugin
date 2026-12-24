<?php
namespace Enrove\Themes;

use Enrove\Pexels\Library;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * A folio and its pages that exist for one request only, for a preview of
 * something nobody has made yet: a WordPress theme with a starter
 * (Wp_Themes\Preview), or a folio theme's example (Example_Preview).
 *
 * They are put where core and the plugin look posts up (the object cache, post
 * meta and queries), under IDs no site reaches, so everything that renders a
 * folio treats them as any other, and nothing is written to the database.
 *
 * The caller checks who is asking. One such folio a request.
 *
 * @since 1.1.0
 */
class Unsaved_Folio
{
  /** The folio's ID; its pages count up from it, and their photos after those. */
  const ID = PHP_INT_MAX - 100;
  const MAX_PAGES = 20;

  /** @var array[] Meta by post ID. A key that is not here reads as empty. */
  private static $meta = array();

  /** @var int[] The pages, in order. */
  private static $page_ids = array();

  /** @var int[] Every post put in the cache. */
  private static $post_ids = array();

  /** @var array[] URL, width and height, by the ID of the attachment. */
  private static $photos = array();

  public static function start(): void
  {
    add_filter('get_post_metadata', array(static::class, 'read_meta'), 10, 3);
    add_filter('posts_pre_query', array(static::class, 'fill_query'), 10, 2);
    add_filter('image_downsize', array(static::class, 'get_photo'), 10, 2);
    add_filter('show_admin_bar', '__return_false');
    add_action('shutdown', array(static::class, 'forget'));
  }

  public static function set_folio(string $title, array $meta): void
  {
    self::$meta[self::ID] = $meta;
    static::add_post(self::ID, 'enrove_folio', $title, '');
  }

  /**
   * @param array[] $pages As Add_New::create_sample_pages() takes them: title,
   *                       content and feature_image, a photo's slug.
   */
  public static function set_pages(array $pages): void
  {
    foreach (array_slice(array_values($pages), 0, self::MAX_PAGES) as $index => $page) {
      $id = static::get_page_id($index);
      static::add_post($id, 'enrove_folio_page', $page['title'], $page['content'], $index + 1);
      self::$page_ids[] = $id;
      self::$meta[$id] = array('folio_id' => (string) self::ID);

      // Only a photo that is here. A new folio copies it to the Media Library
      // (Sample_Images); a preview shows the file where it is.
      $path = empty($page['feature_image']) ? '' : Library::path((string) $page['feature_image']);
      $size = $path !== '' && is_readable($path) ? wp_getimagesize($path) : false;
      if ($size) {
        $photo_id = $id + self::MAX_PAGES;
        static::add_post($photo_id, 'attachment', $page['title'], '');
        self::$photos[$photo_id] = array(Library::url((string) $page['feature_image']), (int) $size[0], (int) $size[1], false);
        self::$meta[$id]['_thumbnail_id'] = (string) $photo_id;
      }
    }
  }

  /** A post on its own, for a caller that has to name one before its text can be written. */
  public static function add_post(int $id, string $type, string $title, string $content, int $order = 0): void
  {
    $now = current_time('mysql');
    $now_gmt = current_time('mysql', true);
    $post = new \WP_Post((object) array(
      'ID' => $id,
      'post_author' => (string) get_current_user_id(),
      'post_date' => $now,
      'post_date_gmt' => $now_gmt,
      'post_modified' => $now,
      'post_modified_gmt' => $now_gmt,
      'post_title' => $title,
      'post_name' => sanitize_title($title),
      'post_content' => $content,
      'post_status' => 'publish',
      'comment_status' => 'closed',
      'ping_status' => 'closed',
      'post_type' => $type,
      'menu_order' => $order,
      'filter' => 'raw',
    ));

    wp_cache_set($id, (object) $post->to_array(), 'posts', MINUTE_IN_SECONDS);
    self::$post_ids[] = $id;
  }

  /** The ID of a page by its place, from 0. */
  public static function get_page_id(int $index): int
  {
    return self::ID + 1 + $index;
  }

  /** Whether a post is the folio or one of its pages. */
  public static function has(int $post_id): bool
  {
    return $post_id === self::ID || in_array($post_id, self::$page_ids, true);
  }

  /** A persistent object cache would keep them. */
  public static function forget(): void
  {
    foreach (self::$post_ids as $id) {
      wp_cache_delete($id, 'posts');
    }
  }

  public static function read_meta($value, $post_id, $key)
  {
    if ($post_id < self::ID) {
      return $value;
    }

    // A page can be asked about before set_pages() has run (Resolver does).
    $meta = self::$meta[$post_id] ?? array('folio_id' => (string) self::ID);
    if ($key === '') {
      return array_map(static function ($single) {
        return array($single);
      }, $meta);
    }

    return array($meta[$key] ?? '');
  }

  /**
   * Answers the queries that look for the folio or its pages: by ID, or all of
   * the folio's pages.
   *
   * @param \WP_Post[]|null $posts
   * @param \WP_Query       $query
   */
  public static function fill_query($posts, $query)
  {
    if ($posts !== null || !in_array($query->get('post_type'), array('enrove_folio', 'enrove_folio_page'), true)) {
      return $posts;
    }

    $named = array_map('intval', array_merge(array($query->get('p')), (array) $query->get('post__in')));
    $ids = array_values(array_filter($named, array(static::class, 'has')));
    foreach ((array) $query->get('meta_query') as $clause) {
      if (is_array($clause) && ($clause['key'] ?? '') === 'folio_id' && (int) ($clause['value'] ?? 0) === self::ID) {
        $limit = (int) $query->get('posts_per_page');
        $ids = $limit > 0 ? array_slice(self::$page_ids, 0, $limit) : self::$page_ids;
      }
    }
    if (!$ids) {
      return $posts;
    }

    // Or core would look up, and keep, the meta and terms of posts that are not there.
    $query->set('cache_results', false);
    $query->set('update_post_meta_cache', false);
    $query->set('update_post_term_cache', false);

    return array_map('get_post', $ids);
  }

  /**
   * @param array|false $image
   * @param int         $id
   */
  public static function get_photo($image, $id)
  {
    return self::$photos[$id] ?? $image;
  }
}
