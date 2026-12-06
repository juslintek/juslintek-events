<?php declare(strict_types=1);

namespace Juslintek\Events;

defined('ABSPATH') || exit;

/**
 * Per-event details meta box: dates, venue, capacity and recurrence.
 */
final class MetaBox {

    private const NONCE_ACTION = 'juslintek_events_save_meta';
    private const NONCE_FIELD  = 'juslintek_events_meta_nonce';

    /** Register the meta box. */
    public static function register(): void {
        add_meta_box(
            'juslintek-events-details',
            __('Event Details', 'juslintek-events'),
            [__CLASS__, 'render'],
            EventPostType::POST_TYPE,
            'normal',
            'high'
        );
    }

    /** Render the meta box. */
    public static function render(\WP_Post $post): void {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);

        $start     = (string) get_post_meta($post->ID, EventPostType::META_START_DATE, true);
        $end       = (string) get_post_meta($post->ID, EventPostType::META_END_DATE, true);
        $venue     = (string) get_post_meta($post->ID, EventPostType::META_VENUE, true);
        $capacity  = (int) get_post_meta($post->ID, EventPostType::META_CAPACITY, true);
        $rsvp      = (int) get_post_meta($post->ID, EventPostType::META_RSVP_COUNT, true);
        $recurring = (string) get_post_meta($post->ID, EventPostType::META_RECURRING, true) ?: 'none';

        $recurrences = [
            'none'    => __('Does not repeat', 'juslintek-events'),
            'daily'   => __('Daily', 'juslintek-events'),
            'weekly'  => __('Weekly', 'juslintek-events'),
            'monthly' => __('Monthly', 'juslintek-events'),
        ];

        echo '<table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="juslintek_events_start">' . esc_html__('Start date', 'juslintek-events') . '</label></th><td>';
        echo '<input type="datetime-local" id="juslintek_events_start" name="juslintek_events_start" value="' . esc_attr(self::toLocalInput($start)) . '"></td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_events_end">' . esc_html__('End date', 'juslintek-events') . '</label></th><td>';
        echo '<input type="datetime-local" id="juslintek_events_end" name="juslintek_events_end" value="' . esc_attr(self::toLocalInput($end)) . '"></td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_events_venue">' . esc_html__('Venue', 'juslintek-events') . '</label></th><td>';
        echo '<input type="text" id="juslintek_events_venue" class="regular-text" name="juslintek_events_venue" value="' . esc_attr($venue) . '"></td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_events_capacity">' . esc_html__('Capacity', 'juslintek-events') . '</label></th><td>';
        echo '<input type="number" min="0" id="juslintek_events_capacity" class="small-text" name="juslintek_events_capacity" value="' . esc_attr((string) $capacity) . '"> ';
        echo '<span class="description">' . esc_html__('0 = unlimited.', 'juslintek-events') . '</span></td></tr>';

        echo '<tr><th scope="row">' . esc_html__('RSVPs', 'juslintek-events') . '</th><td><strong>' . absint($rsvp) . '</strong></td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_events_recurring">' . esc_html__('Recurrence', 'juslintek-events') . '</label></th><td>';
        echo '<select id="juslintek_events_recurring" name="juslintek_events_recurring">';
        foreach ($recurrences as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($recurring, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '</tbody></table>';
    }

    /** Normalise a stored date to a value an `<input type="datetime-local">` accepts. */
    private static function toLocalInput(string $value): string {
        if ('' === $value) {
            return '';
        }
        $ts = strtotime($value);
        return false === $ts ? $value : gmdate('Y-m-d\TH:i', $ts);
    }

    /** Persist the meta box values. */
    public static function save(int $post_id, \WP_Post $post): void {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        $nonce = isset($_POST[self::NONCE_FIELD])
            ? sanitize_text_field(wp_unslash($_POST[self::NONCE_FIELD]))
            : '';
        if ('' === $nonce || !wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            return;
        }
        if (!current_user_can('edit_post', $post_id) || EventPostType::POST_TYPE !== $post->post_type) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified above.
        update_post_meta($post_id, EventPostType::META_START_DATE, isset($_POST['juslintek_events_start']) ? sanitize_text_field(wp_unslash($_POST['juslintek_events_start'])) : '');
        update_post_meta($post_id, EventPostType::META_END_DATE, isset($_POST['juslintek_events_end']) ? sanitize_text_field(wp_unslash($_POST['juslintek_events_end'])) : '');
        update_post_meta($post_id, EventPostType::META_VENUE, isset($_POST['juslintek_events_venue']) ? sanitize_text_field(wp_unslash($_POST['juslintek_events_venue'])) : '');
        update_post_meta($post_id, EventPostType::META_CAPACITY, isset($_POST['juslintek_events_capacity']) ? absint(wp_unslash($_POST['juslintek_events_capacity'])) : 0);

        $recurring = isset($_POST['juslintek_events_recurring'])
            ? sanitize_key(wp_unslash($_POST['juslintek_events_recurring']))
            : 'none';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        update_post_meta($post_id, EventPostType::META_RECURRING, EventPostType::sanitizeRecurring($recurring));
    }
}
