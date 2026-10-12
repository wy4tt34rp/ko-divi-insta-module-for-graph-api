import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const sourcePath = path.join(root, 'src/components/instagram-feed/module.json');
const builtPath = path.join(root, 'modules-json/instagram-feed/module.json');
const source = JSON.parse(fs.readFileSync(sourcePath, 'utf8'));
const built = JSON.parse(fs.readFileSync(builtPath, 'utf8'));
const legacyAttrs = JSON.parse(fs.readFileSync(
  path.join(root, 'tests/fixtures/v1.4.1-module-attrs.json'),
  'utf8',
));
const pluginPhp = fs.readFileSync(path.join(root, 'ko-divi-insta-module-for-graph-api.php'), 'utf8');
const packageJson = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
const readme = fs.readFileSync(path.join(root, 'readme.txt'), 'utf8');
const projectReadme = fs.readFileSync(path.join(root, 'README.md'), 'utf8');
const adminPhp = fs.readFileSync(path.join(root, 'includes/class-ko-divi-insta-graph-admin.php'), 'utf8');
const apiPhp = fs.readFileSync(path.join(root, 'includes/class-ko-divi-insta-graph-api.php'), 'utf8');
const modulePhp = fs.readFileSync(
  path.join(root, 'includes/class-ko-divi-insta-graph-module.php'),
  'utf8',
);
const carouselCss = fs.readFileSync(
  path.join(root, 'assets/css/ko-divi-insta-module-for-graph-api.css'),
  'utf8',
);
const adminCss = fs.readFileSync(
  path.join(root, 'assets/css/ko-divi-insta-module-for-graph-api-admin.css'),
  'utf8',
);
const frontendSource = fs.readFileSync(path.join(root, 'src/frontend.js'), 'utf8');
const builderSource = fs.readFileSync(path.join(root, 'src/index.jsx'), 'utf8');

if (!pluginPhp.includes('Version:           1.8.0')
  || !pluginPhp.includes("KO_DIVI_INSTA_GRAPH_VERSION', '1.8.0'")
  || packageJson.version !== '1.8.0'
  || !readme.includes('Stable tag: 1.8.0')) {
  throw new Error('Release version identifiers are not synchronized at 1.8.0.');
}

if (source.name !== 'ko/divi-insta-module-for-graph-api') {
  throw new Error('Wrong module name.');
}

if (source.title !== 'KO: Divi Insta Module for Graph API'
  || source.attributes.module.default.meta.adminLabel.desktop.value !== source.title) {
  throw new Error('The requested public module name is not synchronized.');
}

if (JSON.stringify(source) !== JSON.stringify(built)) {
  throw new Error('Generated module metadata is out of sync.');
}

for (const field of ['module', 'feedOptions', 'layoutOptions', 'caption']) {
  if (!source.attributes[field]) {
    throw new Error(`Missing ${field} attribute.`);
  }
}

if (source.attributes.feedOptions.default.advanced.postCount.desktop.value !== '6') {
  throw new Error('The carousel must default to six posts.');
}

const showArrowsDefault = source.attributes.feedOptions.default.advanced.showArrows;
const showArrowsSetting = source.attributes.feedOptions.settings.advanced.showArrows.item;

const diviDevices = [
  'desktop',
  'widescreen',
  'ultraWide',
  'tabletWide',
  'tablet',
  'phoneWide',
  'phone',
];

if (JSON.stringify(Object.keys(showArrowsDefault)) !== JSON.stringify(['desktop'])
  || showArrowsDefault?.desktop?.value !== 'on'
  || showArrowsSetting?.label !== 'Show Navigation Arrows'
  || showArrowsSetting?.features?.responsive !== true
  || showArrowsSetting?.component?.props?.defaultValue !== 'on') {
  throw new Error('The responsive navigation-arrow setting is incomplete.');
}

const columnsDefault = source.attributes.layoutOptions.default.advanced.fullCards;
const peekDefault = source.attributes.layoutOptions.default.advanced.cardPeek;
const columnsSetting = source.attributes.layoutOptions.settings.advanced.fullCards.item;
const peekSetting = source.attributes.layoutOptions.settings.advanced.cardPeek.item;
const fillPreviewDefault = source.attributes.layoutOptions.default.advanced.fillPreviewWidth;
const fillPreviewSetting = source.attributes.layoutOptions.settings.advanced.fillPreviewWidth.item;
const expectedColumns = {
  desktop: '2',
  widescreen: '3',
  ultraWide: '3',
  tabletWide: '2',
  tablet: '2',
  phoneWide: '1',
  phone: '1',
};
const expectedPeek = {
  desktop: '0.28',
  widescreen: '0',
  ultraWide: '0',
  tabletWide: '0.28',
  tablet: '0.28',
  phoneWide: '0.28',
  phone: '0.28',
};

if (diviDevices.some(
  (device) => columnsDefault?.[device]?.value !== expectedColumns[device]
    || peekDefault?.[device]?.value !== expectedPeek[device],
)
  || columnsSetting?.label !== 'Full Cards Before Preview'
  || columnsSetting?.attrName !== 'layoutOptions.advanced.fullCards'
  || columnsSetting?.features?.responsive !== true
  || peekSetting?.label !== 'Next Card Preview'
  || peekSetting?.features?.responsive !== true
  || peekSetting?.component?.props?.min !== 0
  || peekSetting?.component?.props?.max !== 0.5
  || peekSetting?.component?.props?.step !== 0.01
  || JSON.stringify(Object.keys(fillPreviewDefault)) !== JSON.stringify(['desktop'])
  || fillPreviewDefault?.desktop?.value !== 'off'
  || fillPreviewSetting?.label !== 'Fill Width With Preview'
  || fillPreviewSetting?.features?.responsive !== false
  || fillPreviewSetting?.component?.props?.defaultValue !== 'off'
  || !projectReadme.includes('Fill Width With Preview')) {
  throw new Error('The Divi-native responsive card layout settings are incomplete.');
}

if (legacyAttrs?.layoutOptions?.advanced?.columns?.desktop?.value !== '3'
  || legacyAttrs?.layoutOptions?.advanced?.fullCards !== undefined
  || source.attributes.layoutOptions.settings.advanced.columns !== undefined
  || !modulePhp.includes('DEFAULT_FULL_CARDS')
  || !modulePhp.includes('DEFAULT_CARD_PEEK')
  || !modulePhp.includes('DEFAULT_FILL_PREVIEW_WIDTH')
  || !modulePhp.includes('DEFAULT_SHOW_ARROWS')
  || !builderSource.includes('layoutDefaults.fullCards')
  || !builderSource.includes('layoutDefaults.cardPeek')
  || !builderSource.includes('layoutDefaults.fillPreviewWidth')
  || !builderSource.includes('feedDefaults.showArrows')) {
  throw new Error('The v1.4.1 saved-module compatibility contract is incomplete.');
}

if (source.attributes.layoutOptions.settings.advanced.horizontalGap.item.label !== 'Horizontal Gap'
  || source.attributes.layoutOptions.settings.advanced.verticalGap.item.label !== 'Vertical Gap') {
  throw new Error('Responsive gap controls use the wrong Divi labels.');
}

const forbiddenSourcePatterns = [
  /access[_ -]?token/i,
  /graph\.facebook\.com/i,
  /@[a-z0-9._]{3,30}/i,
  /\b\d{15,20}\b/,
];
const serializedMetadata = JSON.stringify(source);

for (const pattern of forbiddenSourcePatterns) {
  if (pattern.test(serializedMetadata)) {
    throw new Error(`Sensitive runtime configuration leaked into module metadata: ${pattern}`);
  }
}

for (const file of [
  'ko-divi-insta-module-for-graph-api.php',
  'includes/class-ko-divi-insta-graph-api.php',
  'includes/class-ko-divi-insta-graph-admin.php',
  'includes/class-ko-divi-insta-graph-module.php',
  'assets/css/ko-divi-insta-module-for-graph-api.css',
  'assets/css/ko-divi-insta-module-for-graph-api-admin.css',
  'assets/images/vela-logo-white.svg',
  'assets/js/ko-divi-insta-module-for-graph-api-builder.js',
  'assets/js/ko-divi-insta-module-for-graph-api-frontend.js',
  'src/frontend.js',
  'tests/test-admin-design.php',
  'tests/test-admin-notice-scope.php',
  'tests/test-admin-token-guide.php',
  'tests/test-assisted-token-exchange.php',
  'tests/test-responsive-arrows.php',
  'tests/test-natural-media.php',
  'tests/test-media-fit.php',
  'tests/test-responsive-resize.mjs',
  'tests/test-token-expiration.php',
  'uninstall.php',
]) {
  if (!fs.existsSync(path.join(root, file))) {
    throw new Error(`Missing ${file}.`);
  }
}

const builder = fs.readFileSync(
  path.join(root, 'assets/js/ko-divi-insta-module-for-graph-api-builder.js'),
  'utf8',
);
const frontend = fs.readFileSync(
  path.join(root, 'assets/js/ko-divi-insta-module-for-graph-api-frontend.js'),
  'utf8',
);

if ([builder, frontend].some((bundle) => (
  /access[_ -]?token/i.test(bundle)
  || /@[a-z0-9._]{3,30}/i.test(bundle)
  || /\b\d{15,20}\b/.test(bundle)
))) {
  throw new Error('Credentials or account configuration leaked into a browser bundle.');
}

if (apiPhp.includes('DEFAULT_IG_USER_ID')) {
  throw new Error('The public plugin must not ship with a default Instagram account ID.');
}

if (!pluginPhp.includes("add_action( 'ko_divi_insta_graph_daily_health_check'")
  || !pluginPhp.includes("wp_schedule_event(")) {
  throw new Error('The daily token health check is not registered.');
}

if (!adminPhp.includes('render_token_refresh_notice')
  || !adminPhp.includes('render_token_refresh_guide')
  || !adminPhp.includes('render_connection_details')
  || !adminPhp.includes('render_connection_status_panel')
  || !adminPhp.includes('render_exchange_tool')
  || !adminPhp.includes('format_health_time')
  || !adminPhp.includes('enqueue_admin_assets')
  || !adminPhp.includes('handle_generate_page_token')
  || !adminPhp.includes('handle_check_expiration')
  || !adminPhp.includes("check_admin_referer( 'ko_divi_insta_graph_check_expiration' )")
  || !adminPhp.includes('Check Token Expiration')
  || !adminPhp.includes("check_admin_referer( 'ko_divi_insta_graph_generate_page_token' )")
  || !adminPhp.includes("unset( $_POST['user_token'] )")
  || !adminPhp.includes('$page_token->get_error_code()')
  || !adminPhp.includes("'exchange-page-not-found'")
  || !adminPhp.includes('get_transient( $lock_key )')
  || !adminPhp.includes('remove_access_token')
  || !adminPhp.includes('add_options_page')
  || !adminPhp.includes("admin_url( 'options-general.php' )")
  || !adminPhp.includes('Numeric Instagram Business Account ID')
  || !adminPhp.includes('not @accountname')
  || !apiPhp.includes('mark_token_refresh_required')
  || !apiPhp.includes('mark_credentials_changed')
  || !apiPhp.includes('get_configuration_fingerprint')
  || !apiPhp.includes('create_durable_page_token')
  || !apiPhp.includes('inspect_token_expiration')
  || !apiPhp.includes('evaluate_stored_expiration')
  || !apiPhp.includes('/debug_token')
  || !apiPhp.includes('data_access_expires_at')
  || !apiPhp.includes('find_page_token_for_instagram_account')
  || !apiPhp.includes('PAGE_LOOKUP_PAGE_LIMIT')
  || !apiPhp.includes("$query['after']")
  || !apiPhp.includes('validate_page_token')
  || !apiPhp.includes('KO_DIVI_INSTA_GRAPH_APP_ID')
  || !apiPhp.includes('KO_DIVI_INSTA_GRAPH_APP_SECRET')
  || !apiPhp.includes("array( 102, 190 )")) {
  throw new Error('The token lifecycle and refresh notice paths are incomplete.');
}

for (const tokenGuideRequirement of [
  'https://developers.facebook.com/apps/',
  'https://developers.facebook.com/tools/explorer/',
  'https://developers.facebook.com/tools/debug/accesstoken/',
  'https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived/',
  'me/accounts?fields=id,name,access_token,instagram_business_account',
  'Create or replace a durable Page token',
  'What wp-config.php enables',
  'Assisted server exchange',
  'One-Time Meta User Token',
  'Check Token Expiration',
  'cannot create User authorization',
  'KO_DIVI_INSTA_GRAPH_APP_ID',
  'KO_DIVI_INSTA_GRAPH_APP_SECRET',
  'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN',
  'Generate and Save Durable Page Token',
  'HTTP request debugging or logging',
]) {
  if (!adminPhp.includes(tokenGuideRequirement)) {
    throw new Error(`Missing token refresh guidance: ${tokenGuideRequirement}`);
  }
}

if (!adminCss.includes('.ko-diig-hero')
  || !adminCss.includes('.ko-diig-grid')
  || !adminCss.includes('.ko-diig-panel')
  || !adminCss.includes('.ko-diig-guide-steps')
  || !adminCss.includes('.ko-diig-guide-steps > li')
  || !adminCss.includes('.ko-diig-wrap .notice')
  || !adminCss.includes('.ko-diig-disclosure')
  || !adminCss.includes('@media (max-width: 782px)')
  || !adminPhp.includes('assets/images/vela-logo-white.svg')
  || !adminPhp.includes('<ol class="ko-diig-guide-steps">')
  || !adminPhp.includes('aria-describedby="ko-divi-insta-graph-access-token-description"')
  || !adminPhp.includes('aria-describedby="ko-divi-insta-graph-user-token-description"')
  || !adminPhp.includes('https://velaagency.com')) {
  throw new Error('The Vela admin presentation is incomplete.');
}

const layoutKeyBlock = builderSource.match(
  /const layoutKey = JSON\.stringify\(\{([\s\S]*?)\}\);/,
)?.[1] ?? '';

if (!pluginPhp.includes('ko-divi-insta-module-for-graph-api-frontend')
  || !pluginPhp.includes("wp_script_add_data(")
  || !modulePhp.includes('data-ko-divi-insta-carousel')
  || !modulePhp.includes('--ko-divi-insta-graph-card-peek')
  || !modulePhp.includes('--ko-divi-insta-graph-fill-preview-width')
  || !modulePhp.includes('--ko-divi-insta-graph-show-arrows')
  || modulePhp.includes('responsive_toggle_values')
  || modulePhp.includes('data-ko-arrows-desktop')
  || !modulePhp.includes('class="ko_divi_insta_graph__controls"')
  || !modulePhp.includes('aria-roledescription="carousel"')
  || !modulePhp.includes('Previous Instagram post')
  || !modulePhp.includes('Next Instagram post')
  || !builderSource.includes('--ko-divi-insta-graph-card-peek')
  || !builderSource.includes('--ko-divi-insta-graph-fill-preview-width')
  || !builderSource.includes('--ko-divi-insta-graph-show-arrows')
  || builderSource.includes('responsiveToggleValues')
  || builderSource.includes('data-ko-arrows-desktop')
  || !builderSource.includes('className="ko_divi_insta_graph__controls"')
  || !builder.includes('--ko-divi-insta-graph-card-peek')
  || !builder.includes('--ko-divi-insta-graph-fill-preview-width')
  || !builder.includes('--ko-divi-insta-graph-show-arrows')
  || builder.includes('data-ko-arrows-desktop')
  || !frontendSource.includes("var CAROUSEL_SELECTOR = '[data-ko-divi-insta-carousel]'")
  || !frontendSource.includes('--ko-divi-insta-graph-card-peek')
  || !frontendSource.includes('--ko-divi-insta-graph-fill-preview-width')
  || !frontend.includes('--ko-divi-insta-graph-fill-preview-width')
  || !frontendSource.includes('--ko-divi-insta-graph-show-arrows')
  || frontendSource.includes("window.matchMedia('(max-width: 1384px)')")
  || frontendSource.includes("window.matchMedia('(max-width: 767px)')")
  || !frontendSource.includes('state.resizeObserver.observe(root)')
  || frontendSource.includes('state.resizeObserver.observe(feed)')
  || !frontendSource.includes("window.addEventListener('resize'")
  || !builderSource.includes("feed.closest('.ko_divi_insta_graph__carousel')")
  || !builderSource.includes('resizeObserver?.observe(carousel || feed)')
  || !layoutKeyBlock.includes('fullCards')
  || !layoutKeyBlock.includes('cardPeek')
  || !layoutKeyBlock.includes('fillPreviewWidth')
  || !layoutKeyBlock.includes('horizontalGap')
  || !layoutKeyBlock.includes('showArrows')
  || !frontendSource.includes('baseCardWidth')
  || !frontendSource.includes('clampHorizontalGap')
  || !builderSource.includes('clampHorizontalGap')
  || !frontendSource.includes("removeProperty('column-gap')")
  || !builderSource.includes("removeProperty('column-gap')")
  || !frontendSource.includes('maximumStartIndex')
  || !frontendSource.includes('updateCardVisibility')
  || carouselCss.includes('@media (max-width: 1384px)')
  || !carouselCss.includes('--ko-divi-insta-graph-feed-width')
  || !carouselCss.includes('--ko-divi-insta-graph-card-peek: 0.28')
  || !carouselCss.includes('--ko-divi-insta-graph-fill-preview-width: off')
  || !carouselCss.includes('--ko-divi-insta-graph-show-arrows: on')
  || carouselCss.includes('[data-ko-arrows-desktop="off"]')
  || !carouselCss.includes('[data-ko-columns="1"]')
  || !carouselCss.includes('.ko_divi_insta_graph__feed:focus-visible')
  || !carouselCss.includes('font-family: ETmodules')
  || !carouselCss.includes('scroll-snap-type: x proximity')) {
  throw new Error('The responsive accessible carousel implementation is incomplete.');
}

console.log('Generic Divi Instagram module metadata and package checks passed.');
