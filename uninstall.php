<?php
/**
 * Uninstall Juslintek Events.
 *
 * Removes all plugin options, transients, events, event categories, and post meta
 * cleanly on both SQLite and MariaDB/MySQL (including legacy pre-rebrand identifiers).
 */

defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;

// Remove plugin options, transients, and rate-limit transients (current + legacy).
$juslintek_events_option_patterns = [
    'juslintek!_events!_%',
    '!_transient!_juslintek!_events!_%',
    '!_transient!_timeout!_juslintek!_events!_%',
    '!_transient!_juslintek!_ev!_rsvp!_%',
    '!_transient!_timeout!_juslintek!_ev!_rsvp!_%',
    'gratis!_events!_%',
    '!_transient!_gratis!_events!_%',
    '!_transient!_timeout!_gratis!_events!_%',
    '!_transient!_gratis!_ev!_rsvp!_%',
    '!_transient!_timeout!_gratis!_ev!_rsvp!_%',
];
foreach ($juslintek_events_option_patterns as $juslintek_events_pattern) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '!'", $juslintek_events_pattern));
}

// Remove event posts (current + legacy CPT) and orphaned post meta / term relationships.
foreach (['jltek_event', 'gratis_event'] as $juslintek_events_cpt) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete($wpdb->posts, ['post_type' => $juslintek_events_cpt], ['%s']);
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ESCAPE '!'", '!_juslintek!_events!_%'));
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query("DELETE FROM {$wpdb->term_relationships} WHERE object_id NOT IN (SELECT ID FROM {$wpdb->posts})");

// Remove event category taxonomy terms (SQLite + MariaDB safe, no DELETE ... JOIN).
foreach (['juslintek_event_category', 'event_category'] as $juslintek_events_tax) {
    if (function_exists('taxonomy_exists') && taxonomy_exists($juslintek_events_tax) && function_exists('get_terms') && function_exists('wp_delete_term')) {
        $juslintek_events_term_ids = get_terms([
            'taxonomy'   => $juslintek_events_tax,
            'hide_empty' => false,
            'fields'     => 'ids',
        ]);
        if (is_array($juslintek_events_term_ids)) {
            foreach ($juslintek_events_term_ids as $juslintek_events_term_id) {
                wp_delete_term((int) $juslintek_events_term_id, $juslintek_events_tax);
            }
        }
        continue;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $juslintek_events_term_ids = $wpdb->get_col($wpdb->prepare("SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $juslintek_events_tax));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $juslintek_events_tt_ids = $wpdb->get_col($wpdb->prepare("SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $juslintek_events_tax));
    if (is_array($juslintek_events_tt_ids)) {
        foreach ($juslintek_events_tt_ids as $juslintek_events_tt_id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($wpdb->term_relationships, ['term_taxonomy_id' => (int) $juslintek_events_tt_id], ['%d']);
        }
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete($wpdb->term_taxonomy, ['taxonomy' => $juslintek_events_tax], ['%s']);
    if (is_array($juslintek_events_term_ids)) {
        foreach ($juslintek_events_term_ids as $juslintek_events_term_id) {
            $juslintek_events_tid = (int) $juslintek_events_term_id;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $juslintek_events_remaining = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $juslintek_events_tid));
            if (0 === $juslintek_events_remaining) {
                if (!empty($wpdb->termmeta)) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->delete($wpdb->termmeta, ['term_id' => $juslintek_events_tid], ['%d']);
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete($wpdb->terms, ['term_id' => $juslintek_events_tid], ['%d']);
            }
        }
    }
}
