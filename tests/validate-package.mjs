import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const sourcePath = path.join(root, 'src/components/instagram-feed/module.json');
const builtPath = path.join(root, 'modules-json/instagram-feed/module.json');
const source = JSON.parse(fs.readFileSync(sourcePath, 'utf8'));
const built = JSON.parse(fs.readFileSync(builtPath, 'utf8'));
const pluginPhp = fs.readFileSync(path.join(root, 'ko-divi-insta-module-for-graph-api.php'), 'utf8');
const packageJson = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
const readme = fs.readFileSync(path.join(root, 'readme.txt'), 'utf8');
const adminPhp = fs.readFileSync(path.join(root, 'includes/class-ko-divi-insta-graph-admin.php'), 'utf8');
const apiPhp = fs.readFileSync(path.join(root, 'includes/class-ko-divi-insta-graph-api.php'), 'utf8');

if (!pluginPhp.includes('Version:           1.0.1')
  || !pluginPhp.includes("KO_DIVI_INSTA_GRAPH_VERSION', '1.0.1'")
  || packageJson.version !== '1.0.1'
  || !readme.includes('Stable tag: 1.0.1')) {
  throw new Error('Release version identifiers are not synchronized at 1.0.1.');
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

if (source.attributes.feedOptions.default.advanced.postCount.desktop.value !== '3') {
  throw new Error('The feed must default to three posts.');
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
  'assets/js/ko-divi-insta-module-for-graph-api-builder.js',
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

if (/access[_ -]?token/i.test(builder) || /@[a-z0-9._]{3,30}/i.test(builder) || /\b\d{15,20}\b/.test(builder)) {
  throw new Error('Credentials or account configuration leaked into the builder bundle.');
}

if (apiPhp.includes('DEFAULT_IG_USER_ID')) {
  throw new Error('The public plugin must not ship with a default Instagram account ID.');
}

if (!pluginPhp.includes("add_action( 'ko_divi_insta_graph_daily_health_check'")
  || !pluginPhp.includes("wp_schedule_event(")) {
  throw new Error('The daily token health check is not registered.');
}

if (!adminPhp.includes('render_token_refresh_notice')
  || !adminPhp.includes('remove_access_token')
  || !adminPhp.includes('add_options_page')
  || !adminPhp.includes("admin_url( 'options-general.php' )")
  || !adminPhp.includes('Numeric Instagram Business Account ID')
  || !adminPhp.includes('not @accountname')
  || !apiPhp.includes('mark_token_refresh_required')
  || !apiPhp.includes('mark_credentials_changed')
  || !apiPhp.includes('get_configuration_fingerprint')
  || !apiPhp.includes("array( 102, 190 )")) {
  throw new Error('The token lifecycle and refresh notice paths are incomplete.');
}

console.log('Generic Divi Instagram module metadata and package checks passed.');
