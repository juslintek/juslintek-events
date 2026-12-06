=== Juslintek Events ===
Contributors: juslintek
Tags: events, rsvp, event management, ical, calendar
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Event management with upcoming and past event listings, rate-limited RSVP endpoint, recurrence metadata, and iCal export.

== Description ==

Juslintek Events adds an Events post type and category taxonomy to WordPress with start/end dates, venue, capacity, recurrence metadata, RSVP endpoint, and iCal export.

**Features:**

* Events custom post type (`jltek_event`) and category taxonomy (`juslintek_event_category`)
* Start/end date, venue, capacity, and recurrence metadata
* Published-only, rate-limited REST RSVP endpoint (`juslintek-events/v1/rsvp/{id}`)
* Upcoming and past event listing shortcode (`[juslintek_events]` / `[juslintek-events]`)
* Single-event (`?juslintek_ical={id}`) and WP-CLI (`wp juslintek-events ical`) `.ics` export
* Optional Schema.org Event JSON-LD integration via `juslintek_seo_schema_graph`

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/juslintek-events/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Configure archive options under **Events -> Settings**.

== Frequently Asked Questions ==

= Does this plugin make external HTTP requests? =

No. This plugin runs entirely locally and does not phone home or send analytics.

= Where do I get support? =

Open an issue on the plugin's [GitHub repository](https://github.com/juslintek/juslintek-events).

== Changelog ==

= 1.0.0 =
* Initial public release.

== Upgrade Notice ==

= 1.0.0 =
Initial public release.
