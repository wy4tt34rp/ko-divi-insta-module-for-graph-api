=== KO: Divi Insta Module for Graph API ===
Contributors: ko
Tags: divi, divi 5, instagram
Requires at least: 6.8
Requires PHP: 7.4
Stable tag: 1.8.0
License: GPLv2 or later

A native Divi 5 Instagram feed module using secure server-side Meta Graph API access.

== Description ==

Adds the KO: Divi Insta Module for Graph API module to Divi 5. The published
page is rendered on the server from a configured Instagram professional
account. Feed data is cached, and the access token is never sent to the
browser.

Configuration is available under Settings > KO: Divi Insta Module for Graph API.
The account field requires Meta's numeric Instagram Business Account ID, not
an @accountname or Instagram profile URL.

For production, define these values in wp-config.php or the hosting
environment:

define( 'KO_DIVI_INSTA_GRAPH_USER_ID', 'the-instagram-business-account-id' );
define( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN', 'the-page-access-token' );

To enable the administrator-only assisted server exchange, define:

define( 'KO_DIVI_INSTA_GRAPH_APP_ID', 'the-meta-app-id' );
define( 'KO_DIVI_INSTA_GRAPH_APP_SECRET', 'the-meta-app-secret' );

The App ID and App Secret remain in secure configuration. The submitted and
intermediate User tokens are used only during that request and are not saved
to WordPress. Meta's documented exchange places the App Secret and submitted
User token in a server-side request URL, so HTTP request debugging or logging
should be disabled during the exchange. Meta still requires interactive login
after expired or revoked User authorization.

The Settings screen can inspect a Page token with Meta's debug-token endpoint.
The Page token must appear in that server-side request URL, so HTTP request
debugging or logging should also be disabled during an expiration check. For
that inspection, the App ID and App Secret are used only in the Authorization
header. The plugin stores only normalized validity and expiration status, not
Meta's raw response.
Assisted exchange performs this inspection once after saving a new Page token.
The daily health job evaluates the saved deadlines locally and continues using
a fresh Instagram media request to detect revocation or permission failures.

The settings screen can also store the Instagram account ID and Page token.
Constants always take precedence. The App ID and App Secret are never stored
in WordPress options. The plugin ships without an account ID or token.
An option-stored fallback token can be removed explicitly from the same screen.

== Changelog ==

= 1.8.0 =
* Added an upgrade-safe Fill Width With Preview setting for aligning partial card previews with the module's right edge.
* Preserved the established compact preview layout for existing modules unless the new setting is enabled.
* Kept full-width preview sizing synchronized between the Visual Builder and published page across responsive container changes.

= 1.7.0 =
* Added an Image Fit control for fixed-ratio cards with Crop to Fill and Fit Entire Image options.
* Kept Crop to Fill as the upgrade-safe default for existing modules.
* Allowed horizontal posts to remain fully visible inside consistent card frames without changing carousel navigation or responsive sizing.
* Disabled image zoom in Fit Entire Image mode so image edges remain visible on hover and keyboard focus.

= 1.6.1 =
* Kept routine 30-day expiration reminders on the plugin Settings page instead of displaying them throughout WordPress administration.
* Preserved site-wide administrator alerts during the final seven days and whenever Meta rejects or invalidates the connection.
* Removed the duplicate global alert from the plugin Settings page while retaining its full connection status and deadlines.

= 1.6.0 =
* Added a Natural / Fit Width image mode that preserves each image's original proportions without cropping.
* Preserved all existing fixed-ratio crop modes and their upgrade-safe Portrait 3:4 default.
* Kept responsive card widths, counts, previews, gaps, navigation, captions, links, and accessibility behavior unchanged.

= 1.5.0 =
* Replaced fixed carousel width thresholds with native responsive Divi card-count and next-card-preview settings.
* Applied card layout and arrow visibility through every enabled or customized Divi breakpoint.
* Added upgrade-safe responsive defaults without reusing the legacy wide-desktop card field.
* Preserved container resize detection, touch scrolling, keyboard navigation, and accessible carousel status.

= 1.4.1 =
* Recalculated carousel dimensions when a Divi column or viewport grows between breakpoint previews.
* Preserved the intentional partial-card preview and existing carousel navigation behavior.

= 1.4.0 =
* Added a responsive Show Navigation Arrows module setting for desktop, tablet, and phone.
* Preserved swipe, touch scrolling, and keyboard navigation when arrows are hidden.

= 1.3.1 =
* Added administrator-triggered Meta token validity and expiration inspection.
* Added separate Page-token and data-access expiration reporting with 30-day and 7-day administrator warnings.
* Added local daily deadline evaluation without sending the Page token through the debug endpoint each day.
* Preserved the last successful expiration metadata when Meta is temporarily unavailable.
* Moved the one-time User-token exchange higher on the Settings screen and collapsed replacement controls after a healthy connection.
* Renamed the exchange field to One-Time Meta User Token and clarified when it is needed.

= 1.3.0 =
* Redesigned the Settings screen to match the Vela Link Manager admin presentation.
* Added optional wp-config.php App ID and App Secret constants for an assisted server-side token exchange.
* Added an administrator-only workflow that validates and saves only the derived durable Page token.
* Added bounded Page-list pagination and specific, credential-safe exchange troubleshooting notices.
* Documented the server-side request-logging precaution required by Meta's exchange URL.
* Clarified that secure app credentials simplify exchange but cannot remove Meta's interactive reauthorization requirement.

= 1.2.0 =
* Added a guided durable Page-token workflow with direct links to Meta tools and documentation.
* Clarified why server-side auto-renew cannot recover from expiration or revocation without an interactive Meta login.
* Linked token rejection notices directly to the replacement instructions.

= 1.1.0 =
* Added matching previous and next carousel arrows with one-post looping navigation.
* Added swipe, keyboard, and scroll-snap navigation.
* Added a responsive partial-card preview beginning at 1384px.
* Increased the default feed size from three to six posts.

= 1.0.1 =
* Moved connection configuration from Tools to Settings.
* Clarified that the account field requires a numeric Meta ID, not an @accountname.
* Reset verification health whenever effective credentials change, including secure configuration constants.
* Added explicit removal for a stored fallback token.

= 1.0.0 =
* Initial public release.
