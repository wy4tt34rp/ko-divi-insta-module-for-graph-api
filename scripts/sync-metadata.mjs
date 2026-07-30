import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.join(root, 'src/components/instagram-feed/module.json');
const destinationDirectory = path.join(root, 'modules-json/instagram-feed');
const destination = path.join(destinationDirectory, 'module.json');

fs.mkdirSync(destinationDirectory, { recursive: true });
fs.copyFileSync(source, destination);
