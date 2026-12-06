<?php declare(strict_types=1);

namespace Juslintek\Events;

defined('ABSPATH') || exit;

/**
 * Registers the event post type, taxonomy, meta, the RSVP REST endpoint and the
 * `[juslintek_events]` listing shortcode.
 */
final class EventPostType {

    public const POST_TYPE = 'jltek_event';
    public const TAXONOMY  = 'juslintek_event_category';

    public const META_START_DATE = '_juslintek_events_start_date';
    public const META_END_DATE   = '_juslintek_events_end_date';
    public const META_VENUE      = '_juslintek_events_venue';
    public const META_RECURRING  = '_juslintek_events_recurring';
    public const META_CAPACITY   = '_juslintek_events_capacity';
    public const META_RSVP_COUNT = '_juslintek_events_rsvp_count';

    /** Register the post type, taxonomy, meta and shortcodes. */
    public static function register(): void {
        register_post_type(self::POST_TYPE, [
            'labels'      => [
                'name'          => __('Events', 'juslintek-events'),
                'singular_name' => __('Event', 'juslintek-events'),
            ],
            'public'       => true,
            'show_in_rest' => true,
            'menu_icon'    => 'dashicons-calendar',
            'supports'     => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'],
            'has_archive'  => true,
            'rewrite'      => ['slug' => 'events'],
        ]);

        register_taxonomy(self::TAXONOMY, self::POST_TYPE, [
            'labels'       => ['name' => __('Event Categories', 'juslintek-events')],
            'hierarchical' => true,
            'public'       => true,
            'show_in_rest' => true,
        ]);

        $auth = static function ($allowed = false, string $meta_key = '', $object_id = 0): bool {
            unset($allowed, $meta_key);
            $post_id = (int) $object_id;
            return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('edit_posts');
        };

        $meta = [
            self::META_START_DATE => ['type' => 'string', 'sanitize' => 'sanitize_text_field'],
            self::META_END_DATE   => ['type' => 'string', 'sanitize' => 'sanitize_text_field'],
            self::META_VENUE      => ['type' => 'string', 'sanitize' => 'sanitize_text_field'],
            self::META_RECURRING  => ['type' => 'string', 'sanitize' => [__CLASS__, 'sanitizeRecurring']],
            self::META_CAPACITY   => ['type' => 'integer', 'sanitize' => 'absint'],
            self::META_RSVP_COUNT => ['type' => 'integer', 'sanitize' => 'absint'],
        ];
        foreach ($meta as $key => $config) {
            register_post_meta(self::POST_TYPE, $key, [
                'type'              => $config['type'],
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => $config['sanitize'],
                'auth_callback'     => $auth,
            ]);
        }

        add_shortcode('juslintek_events', [__CLASS__, 'shortcode']);
        add_shortcode('juslintek-events', [__CLASS__, 'shortcode']);
        // Legacy shortcode aliases for pre-rebrand content.
        add_shortcode('gratis_events', [__CLASS__, 'shortcode']);
        add_shortcode('gratis-events', [__CLASS__, 'shortcode']);
    }

    /** Sanitise recurrence cadence against the supported options. */
    public static function sanitizeRecurring($value): string {
        $value = sanitize_key((string) $value);
        return in_array($value, ['none', 'daily', 'weekly', 'monthly'], true) ? $value : 'none';
    }

    /** Register the RSVP REST route. */
    public static function registerAPI(): void {
        register_rest_route('juslintek-events/v1', '/rsvp/(?P<event_id>\d+)', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true',
            'callback'            => [__CLASS__, 'restRsvp'],
        ]);
    }

    /** Handle an RSVP, enforcing published status, rate limiting, and capacity. */
    public static function restRsvp(\WP_REST_Request $req): \WP_REST_Response {
        $event_id = (int) $req['event_id'];
        if (self::POST_TYPE !== get_post_type($event_id) || 'publish' !== get_post_status($event_id)) {
            return new \WP_REST_Response(['error' => __('Unknown event.', 'juslintek-events')], 404);
        }

        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';
        $ip       = (string) filter_var($ip, FILTER_VALIDATE_IP);
        $rate_key = 'juslintek_ev_rsvp_' . $event_id . '_' . substr(hash('sha256', wp_salt('nonce') . '|' . gmdate('Y-m-d') . '|' . $ip), 0, 12);
        if (get_transient($rate_key)) {
            return new \WP_REST_Response(['error' => __('You have already RSVPed for this event recently.', 'juslintek-events')], 429);
        }

        $raw      = (array) $req->get_json_params();
        $data     = [
            'name'  => sanitize_text_field((string) ($raw['name'] ?? '')),
            'email' => sanitize_email((string) ($raw['email'] ?? '')),
        ];
        $count    = (int) get_post_meta($event_id, self::META_RSVP_COUNT, true);
        $capacity = (int) get_post_meta($event_id, self::META_CAPACITY, true);

        if ($capacity && $count >= $capacity) {
            return new \WP_REST_Response(['error' => __('Event is full.', 'juslintek-events')], 400);
        }

        set_transient($rate_key, 1, HOUR_IN_SECONDS);
        update_post_meta($event_id, self::META_RSVP_COUNT, $count + 1);
        do_action('juslintek_event_rsvp', $event_id, $data);

        return new \WP_REST_Response(['success' => true, 'attendees' => $count + 1]);
    }

    /**
     * Render an upcoming-events list.
     *
     * @param array<string,mixed>|string $atts Shortcode attributes.
     */
    public static function shortcode($atts): string {
        $atts = shortcode_atts([
            'limit'    => 10,
            'category' => '',
            'past'     => 'no',
        ], $atts, 'juslintek_events');

        $args = [
            'post_type'      => self::POST_TYPE,
            'posts_per_page' => max(1, min(100, absint($atts['limit']))),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- ordering events by their date.
            'meta_key'       => self::META_START_DATE,
            'orderby'        => 'meta_value',
            'order'          => 'yes' === $atts['past'] ? 'DESC' : 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- date-window filter is the intended behaviour.
            'meta_query'     => [[
                'key'     => self::META_START_DATE,
                'value'   => gmdate('Y-m-d'),
                'compare' => 'yes' === $atts['past'] ? '<' : '>=',
            ],],
        ];

        if ('' !== $atts['category']) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- category-filtered event listing.
            $args['tax_query'] = [[
                'taxonomy' => self::TAXONOMY,
                'field'    => 'slug',
                'terms'    => sanitize_title((string) $atts['category']),
            ],];
        }

        $events = get_posts($args);
        if (empty($events)) {
            return '<p class="juslintek-events-empty">' . esc_html__('No upcoming events.', 'juslintek-events') . '</p>';
        }

        $out = '<ul class="juslintek-events-list">';
        foreach ($events as $event) {
            $start = (string) get_post_meta($event->ID, self::META_START_DATE, true);
            $venue = (string) get_post_meta($event->ID, self::META_VENUE, true);

            $out .= '<li class="juslintek-event">';
            $out .= '<a class="juslintek-event__title" href="' . esc_url((string) get_permalink($event->ID)) . '">' . esc_html($event->post_title) . '</a>';
            if ('' !== $start) {
                $out .= ' <span class="juslintek-event__date">' . esc_html(self::formatDate($start)) . '</span>';
            }
            if ('' !== $venue) {
                $out .= ' <span class="juslintek-event__venue">' . esc_html($venue) . '</span>';
            }
            $out .= '</li>';
        }
        $out .= '</ul>';

        return $out;
    }

    /** Format a stored date string using the site's date format. */
    public static function formatDate(string $value): string {
        $ts = strtotime($value);
        if (false === $ts) {
            return $value;
        }
        return wp_date(get_option('date_format', 'Y-m-d'), $ts) ?: $value;
    }
}
