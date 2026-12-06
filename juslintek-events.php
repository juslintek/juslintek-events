<?php
/**
 * Plugin Name: Juslintek Events
 * Plugin URI: https://github.com/juslintek/juslintek-events
 * Description: Event management with upcoming/past event listings, RSVP endpoint, recurrence metadata, and iCal export.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Linas Jusys
 * Author URI: https://github.com/juslintek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: juslintek-events
 *
 * @package Juslintek\Events
 */

defined('ABSPATH') || exit;

define('JUSLINTEK_EVENTS_VERSION', '1.0.0');
define('JUSLINTEK_EVENTS_FILE', __FILE__);
define('JUSLINTEK_EVENTS_DIR', plugin_dir_path(__FILE__));
define('JUSLINTEK_EVENTS_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

add_action('init', [\Juslintek\Events\EventPostType::class, 'register']);
add_action('rest_api_init', [\Juslintek\Events\EventPostType::class, 'registerAPI']);
add_action('template_redirect', [\Juslintek\Events\ICal::class, 'maybeExport']);

add_action('add_meta_boxes', [\Juslintek\Events\MetaBox::class, 'register']);
add_action('save_post_' . \Juslintek\Events\EventPostType::POST_TYPE, [\Juslintek\Events\MetaBox::class, 'save'], 10, 2);

add_action('admin_menu', [\Juslintek\Events\Settings::class, 'register_menu']);
add_action('admin_init', [\Juslintek\Events\Settings::class, 'register_settings']);

add_action('plugins_loaded', function () {
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('juslintek-events', \Juslintek\Events\CLI\EventsCommand::class);
    }
});

/**
 * Inject Event JSON-LD on the events archive page via the Juslintek SEO graph filter.
 * Emits a schema.org/Event ItemList for upcoming events with start/end dates.
 */
add_filter('juslintek_seo_schema_graph', function (array $graph): array {
    if (!is_post_type_archive(\Juslintek\Events\EventPostType::POST_TYPE)) {
        return $graph;
    }

    $events = get_posts([
        'post_type'      => \Juslintek\Events\EventPostType::POST_TYPE,
        'posts_per_page' => 50,
        'post_status'    => 'publish',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'orderby'        => 'meta_value',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'meta_key'       => \Juslintek\Events\EventPostType::META_START_DATE,
        'order'          => 'ASC',
    ]);

    if (empty($events)) {
        return $graph;
    }

    $items = [];
    foreach ($events as $position => $event) {
        $start  = (string) get_post_meta($event->ID, \Juslintek\Events\EventPostType::META_START_DATE, true);
        $end    = (string) get_post_meta($event->ID, \Juslintek\Events\EventPostType::META_END_DATE, true);
        $venue  = (string) get_post_meta($event->ID, \Juslintek\Events\EventPostType::META_VENUE, true);
        $url    = (string) get_permalink($event->ID);

        $item = [
            '@type'       => 'Event',
            'name'        => get_the_title($event->ID),
            'url'         => $url,
            'description' => wp_strip_all_tags(get_the_excerpt($event->ID)),
            'organizer'   => [
                '@type' => 'Organization',
                'name'  => (string) get_bloginfo('name'),
                'url'   => home_url('/'),
            ],
            'eventStatus'         => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/MixedEventAttendanceMode',
        ];

        if ('' !== $start) {
            $ts = strtotime($start);
            if (false !== $ts) {
                $item['startDate'] = gmdate('c', $ts);
            }
        }
        if ('' !== $end) {
            $ts = strtotime($end);
            if (false !== $ts) {
                $item['endDate'] = gmdate('c', $ts);
            }
        }
        if ('' !== $venue) {
            $item['location'] = [
                '@type' => 'Place',
                'name'  => $venue,
            ];
        }

        if (has_post_thumbnail($event->ID)) {
            $img = get_the_post_thumbnail_url($event->ID, 'large');
            if (is_string($img) && '' !== $img) {
                $item['image'] = $img;
            }
        }

        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position + 1,
            'item'     => $item,
        ];
    }

    $graph[] = [
        '@type'           => 'ItemList',
        'name'            => __('Community Events', 'juslintek-events'),
        'itemListElement' => $items,
    ];

    return $graph;
});
