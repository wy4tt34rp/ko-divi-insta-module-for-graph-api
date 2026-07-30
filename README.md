# KO: Divi Insta Module for Graph API

Native Divi 5 module for displaying recent posts from a connected Instagram
professional account through the Meta Graph API.

The feed uses an accessible horizontal carousel with previous and next
controls, touch scrolling, keyboard navigation, and a partial-card preview on
narrower screens.

## Token lifecycle

Meta controls token lifetimes. The Settings screen includes a guided workflow
with direct links to Meta Apps, Graph API Explorer, Access Token Debugger, and
Meta's official long-lived token documentation.

The supported durable setup is:

1. Generate and extend a User token.
2. Use that long-lived User token to request the connected Page records.
3. Store the resulting Page access token, which Meta documents as having no
   scheduled expiration.

The plugin does not store a Meta App Secret or a User token. It does not claim
to silently auto-renew because Meta requires interactive login after expiration
or revocation. A daily health check continues to warn administrators if Meta
invalidates the configured Page token.

## Security model

- The Meta access token is read only by PHP.
- `wp-config.php` constants override stored development settings.
- The published page is server-rendered.
- The Visual Builder preview uses an authenticated WordPress REST endpoint.
- The REST response contains normalized public media fields only.
- Feed responses are cached to limit Meta API requests.
- A daily server-side health check warns administrators if Meta rejects the token.

## Configuration

Configure the Instagram Business Account ID and access token under
`Settings > KO: Divi Insta Module for Graph API`.
The account field requires Meta's numeric Instagram Business Account ID, not
an `@accountname` or Instagram profile URL.

For production, the values can instead be defined in secure site configuration:

```php
define( 'KO_DIVI_INSTA_GRAPH_USER_ID', 'the-instagram-business-account-id' );
define( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN', 'the-page-access-token' );
```

The plugin ships without an account ID or token.
The settings screen can explicitly remove an option-stored fallback token,
including while a secure configuration constant remains active.

## Development

```sh
npm install
npm run build
npm run validate
```

The build synchronizes `src/components/instagram-feed/module.json` to
`modules-json/instagram-feed/module.json` before compiling separate Visual
Builder and published-page bundles.
