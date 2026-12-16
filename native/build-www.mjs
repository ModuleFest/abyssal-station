// Builds www/, the folder Capacitor packs into the iOS and Android apps.
// It copies the live game (index.html) unchanged except for three things:
//   1. Google Fonts link -> bundled fonts (the app must work offline)
//   2. adds the store-ID map (game-services.json) as window.FATHOM_GS
//   3. adds fathom-native.js (Game Center / Play Games + cloud save bridge)
// Run: npm run build:web   (npm run sync also runs it)
import { cpSync, existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const out = join(root, 'www');
const r = (...p) => join(root, ...p);

rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });

// Static files the game references
cpSync(r('manifest.webmanifest'), join(out, 'manifest.webmanifest'));
cpSync(r('icons', 'web'), join(out, 'icons', 'web'), { recursive: true });
cpSync(r('assets'), join(out, 'assets'), { recursive: true });
cpSync(r('native', 'fonts'), join(out, 'fonts'), { recursive: true });
cpSync(r('native', 'fathom-native.js'), join(out, 'fathom-native.js'));

// The licensed Artlist audio is not in the public repo. Copy it into assets/ locally
// (from the project files) before building a store release, or the app uses generated music.
const audio = ['ambient.mp3', 'music1.mp3', 'music2.mp3', 'music3.mp3', 'music4.mp3', 'music5.mp3'];
const missing = audio.filter(f => !existsSync(r('assets', f)));
if (missing.length) {
  console.warn(`\n⚠  Missing licensed audio in assets/: ${missing.join(', ')}\n   The app will fall back to generated music. Copy the files in before a store build.\n`);
}

let html = readFileSync(r('index.html'), 'utf8');
const before = html;
html = html.replace(/<link rel="preconnect" href="https:\/\/fonts\.googleapis\.com">\s*/, '');
html = html.replace(/<link href="https:\/\/fonts\.googleapis\.com\/css2[^>]*>/, '<link href="fonts/fonts.css" rel="stylesheet">');
if (html === before || html.includes('fonts.googleapis.com')) {
  console.warn('⚠  Could not swap the Google Fonts link for bundled fonts; check index.html <head>.');
}

const gs = JSON.parse(readFileSync(r('native', 'game-services.json'), 'utf8'));
delete gs._readme;
const inject = `<script>window.FATHOM_GS=${JSON.stringify(gs)}</script>\n<script src="fathom-native.js"></script>\n`;
// Must run before the game's own script so the save watcher is in place first.
const i = html.indexOf('<script>');
if (i < 0) throw new Error('index.html has no <script> tag to inject before');
html = html.slice(0, i) + inject + html.slice(i);

writeFileSync(join(out, 'index.html'), html);

const ver = (html.match(/v(\d+\.\d+\.\d+)/) || [])[1];
console.log(`www/ built from index.html${ver ? ` (game v${ver})` : ''}: ${readdirSync(out).join(', ')}`);
