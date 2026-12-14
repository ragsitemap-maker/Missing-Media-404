=== Missing Media 404 ===
Requires at least: 6.0
Requires PHP: 7.4
Tested up to: 7.1
Stable tag: 0.5.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Return a lightweight 404 for missing local upload images, avoiding a full theme error page.

== Description ==

When a missing uploaded image reaches WordPress and WordPress has already determined
that it is a 404, this plugin can return a short plain-text response before the theme
error template is selected. GET returns "Not Found" plus a newline; HEAD has no body.
The status remains 404, with no-store/no-cache headers.

This is a normal standalone WordPress plugin. It does not require Elementor or LRE,
change Apache/Nginx rules, take over advanced-cache.php, or create a must-use plugin.
PHP, WordPress startup and the main query still run. The saving is full error-page
rendering; this plugin cannot prevent a request from entering PHP.

Admission requires all of the following:
* Frontend GET or HEAD, an existing WordPress 404 and HTTP status 404.
* A URL without query parameters, inside the current site's configured uploads URL.
* Uploads and the site's home URL have the same scheme, host and effective port.
* A local, traversable upload directory with no symlinks along the relative path.
* A missing image: jpg, jpeg, png, gif, webp, avif, svg, ico, bmp, tif or tiff.

Existing files, normal page 404s, other media, REST/AJAX/admin/cron/CLI/preview,
different-origin CDN URLs, stream wrappers, ambiguous paths and query-based image
transformations stay with WordPress. If the uploads root is unavailable, it also
leaves the request alone. Encoded separators and double encoding are not accepted.
On Multisite, nested sites/<number>/ storage inside the current uploads root is
left alone so the main blog does not take over another blog's missing media.

It does not restore the missing image. Restoring the real file or correcting its
reference is still how to fix the broken picture. No plugin cache needs clearing
when a file is restored. The plugin makes no external requests and stores no IP
addresses, cookies or user agents.

== Main feature switch ==

Tools > Missing Media 404 opens Overview. Lightweight 404 handling defaults to ON.
Use the switch and Save setting to enable or disable it. OFF returns eligible
requests to the site's original 404 handling; the independent scan tool remains
available. No scan is required for lightweight responses to work.

The per-site missing_media_404_enabled option is initialized with autoload enabled
and read through WordPress's existing option cache after request-context admission.
A missing option defaults to ON. A cold/missing cache can require a settings read;
visitor requests never write this option, scan rows or log files. Deactivation and
reactivation preserve the saved switch; uninstall removes it for each site.

== One-time content scan ==

Open Tools > Missing Media 404 > Missing image scan. Confirm
replacement of previous results and click Start scan. Five published posts/pages
are inspected per batch. Keep the admin page open; closing it stops after the
current batch. Reopen and click Resume scan. Completion stops the runner. Cancel
keeps partial results; Clear results cancels and removes the scan. No cron worker,
visitor logging, local capture buffer, telemetry or frontend HTTP crawling is used.

Scans stored post content, featured images, explicit core image/gallery IDs and
reusable blocks, plus image URL strings in Elementor JSON and serialized/text
custom fields. Only same-origin images inside this site's local uploads directory
are checked. Published password-protected posts are included. Drafts, private
posts, custom post types, shared theme templates, JavaScript, external CSS and
custom fields that contain only attachment IDs are outside this scan. Dynamic
shortcodes are not executed. Galleries without explicit IDs require manual review.

The report lists affected page IDs/titles, edit links, missing image paths and
locations such as post content, featured image or custom field key. Search an
image path to find all matching source pages; there is no 20-source cap. Results
are paginated at 25 pages, but no affected pages are evicted. Only missing or
unconfirmed items are saved, plus a small progress record. Normal pages are not
stored as individual results. Manual-review warnings are separate from confirmed
missing files, including unreadable/ambiguous paths and content limits.

A batch has limits: 2 MiB per text value, 6 MiB parsed text per page, 2,000 custom
fields, 1,000 distinct image paths and bounded nesting/nodes. Exceeding a limit
produces a review warning, not an all-clear result. Query parameters other than
ver/v require manual review; cache-version parameters can be ignored for a local
file check. This does not change the frontend handler's no-query admission rule.

Results are a snapshot of stored references, not proof of the final rendered
page. False positives can occur for images recovered/generated by integrations;
the existing missing_media_404_should_handle filter can exclude such paths.
A scan snapshots a maximum post ID and reads each eligible page when its batch
runs. New posts and subsequent edits/restored images need a new scan. Concurrent
changes to post status can change the number actually scanned. Complete with
review warnings means the batches ended, not that every reference was verified.

Only manage_options users can access scan data; all mutations require POST and a
nonce. Results remain until a new scan, explicit clear or plugin deletion. Paths
and custom field names may contain sensitive names. No IPs, referrers, cookies or
user agents are recorded. Each Multisite blog has independent tables and scans.

Upgrades stop retired diagnostic schedules and buffers; old log tables/options
are preserved but not imported into scans. They are removed with this plugin's
current data when WordPress deletes the plugin. Deactivation retains results and
cancels an idle scan; an in-flight batch may finish. There is no automatic resume.
Scanner modules are loaded only for admin/lifecycle operations. Ordinary visitor
404 handling has no scan SQL or capture file writes; it reads only the cached
main-feature option after request-context checks.

Both affected-page and ignored-page lists show each matching image URL directly
in its page row. Details show full URLs too. URLs use the current site origin
and saved path, without original query parameters or credentials. Review items
without paths show their reason; ambiguous encoded paths remain text only.
No image is loaded automatically. Existing results work without rescanning.

== Ignore and restore scan items ==

Use the checkboxes beside affected pages and Ignore current items on selected
pages to ignore those pages' currently scanned missing and manual-review items.
This includes items outside the current result filter. For a smaller selection,
open View image locations and select individual items. Select all applies only
to the displayed table/page, not every page in the scan.

Tools > Missing Media 404 > Ignored items lists the saved pages and items with
image paths, source locations and ignore times. Search and pagination work here
too. Restore selected pages or individual items to make matching current scan
results visible again. If results were cleared, scan again after restoring.

Ignore decisions are per site, page and image/review item. They survive new scans,
clearing scan results and deactivation. New items on the same page, or the same
image on another page, remain visible. Stored ignore details are snapshots from
when you ignored the item, not proof of a repair; deleted pages keep their saved
title and details until restored. The scan counters include ignored findings;
only the affected-pages list hides them. Ignoring does not alter page content,
images or lightweight 404 handling, and adds no visitor database reads/writes.

Only administrators with manage_options can view or change these records. Writes
require POST, an action-specific nonce and valid selections; a stale scan action
or database failure leaves the ignore list unchanged. Scan and ignore changes
share the existing transaction lock. Uninstall removes the per-site ignore table.

== Installation ==

1. Upload missing-media-404-0.5.1.zip through Plugins > Add New > Upload Plugin.
2. Activate Missing Media 404. Lightweight responses default to ON without a scan.
3. Use Overview to control the main feature; open Missing image scan when needed.
4. Keep that admin page open until completion, then use the affected-page list and
   edit links to repair references. Run another scan to verify the repairs.

Deactivation restores WordPress's original handling and stops subsequent batches,
retaining results. Deleting the plugin through WordPress removes its scan data and
retired diagnostic tables, options, schedules and known private buffer files.

== Compatibility ==

The configured WordPress home/uploads mapping follows the site when moved to another
host. Use normal WordPress URL migration procedures. This does not establish a Google
server or any other untested deployment as verified.

The response runs at the last template_redirect priority. Earlier redirect and media
recovery handlers remain available. A handler registered later at the same priority
may need to opt out explicitly. A same-origin remote/offload system cannot always be
distinguished from a local missing image, so sites using it must opt out for its paths.

Developer opt-out filter:

    add_filter( 'missing_media_404_should_handle', function ( $handle, $relative_path ) {
        return 0 === strpos( $relative_path, 'offloaded/' ) ? false : $handle;
    }, 10, 2 );

The second argument is the decoded, validated path relative to the current-blog
uploads root. Only boolean true permits a response. The filter is reached only after
all admission checks and cannot widen the accepted request scope.

== Changelog ==

= 0.5.1 =
* Show full image URLs in affected/ignored page rows and image details.
* Fetch listed references in one batch per report page; no visitor work.

= 0.5.0 =
* Add page/item checkboxes, select-all-on-page and bulk ignore/restore controls.
* Add a searchable, paginated ignored list with page and item snapshots.
* Preserve ignores across new scans/clear while showing newly found problems.
* Keep frontend lightweight responses unchanged; migrate existing scans in place.

= 0.4.2 =
* Add a default-on lightweight 404 switch with independent scan tools.
* Open on a main-feature Overview, with a separate Missing image scan tab.
* Keep the 0.4.1 tools-menu order and existing conservative response rules.


= 0.4.1 =
* Place the Tools entry immediately after Shortcode Rank Math when present.
* Preserve the relative order of all other Tools entries.


= 0.4.0 =
* Replace timed visitor diagnostics with a manual, finite content scan.
* List every affected published post/page and stored image location.
* Remove visitor capture, database imports and diagnostic cron jobs.
* Preserve the lightweight 404 response and original request admission rules.


= 0.3.1 =
* Fail silently when host filesystem restrictions or buffer I/O prevent diagnostics.

= 0.3.0 =
* Default to off; add expiring diagnostic sessions and bounded nonblocking local capture.
* Remove synchronous SQL from visitor capture; import with a transactional checkpoint.
* Show multiple sources, unknown-source counts and same-site editing links.
* Preserve older totals and label legacy source hints.

= 0.2.0 =
* Add Tools dashboard, plugin Settings link and Traditional Chinese translation.
* Aggregate handled image 404s with hit counts, times and a redacted referrer.
* Add search, sorting, pagination, logging controls, bounded retention and cleanup.
* Keep original response admission and HTTP behavior, including on logging failure.

= 0.1.0 =
* Initial lightweight 404 response for confirmed missing local upload images.
* Conservative request/path admission, custom uploads support and opt-out filter.
