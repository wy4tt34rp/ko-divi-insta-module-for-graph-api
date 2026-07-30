# KO: Divi Insta Module for Graph API

Native Divi 5 module for displaying recent posts from a connected Instagram
professional account through the Meta Graph API.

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
`Tools > KO: Divi Insta Module for Graph API`.

For production, the values can instead be defined in secure site configuration:

```php
define( 'KO_DIVI_INSTA_GRAPH_USER_ID', 'the-instagram-business-account-id' );
define( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN', 'the-page-access-token' );
```

The plugin ships without an account ID or token.

## Development

```sh
npm install
npm run build
npm run validate
```

The build synchronizes `src/components/instagram-feed/module.json` to
`modules-json/instagram-feed/module.json` before compiling the Visual Builder
bundle.
