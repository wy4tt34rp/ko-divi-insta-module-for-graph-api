=== KO: Divi Insta Module for Graph API ===
Contributors: ko
Tags: divi, divi 5, instagram
Requires at least: 6.8
Requires PHP: 7.4
Stable tag: 1.2.0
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

The settings screen can also store either value. Constants always take
precedence. The plugin ships without an account ID or token.
An option-stored fallback token can be removed explicitly from the same screen.

== Changelog ==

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
