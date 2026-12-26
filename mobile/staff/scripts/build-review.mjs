// Builds the full app as one HTML file for review, in deploy/admin-app-review/index.html:  npm run build:review
import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const app = join(dirname(fileURLToPath(import.meta.url)), '..'), out = join(app, '../../deploy/admin-app-review'), tmp = mkdtempSync(join(tmpdir(), 'review-'));
execFileSync('npx', ['expo', 'export', '--platform', 'web', '--output-dir', tmp], { cwd: app, stdio: 'inherit', env: { ...process.env, EXPO_PUBLIC_FULL_APP: '1', EXPO_NO_TELEMETRY: '1' } });
const js = join(tmp, '_expo/static/js/web'), files = readdirSync(js).filter(f => f.endsWith('.js'));
if (files.length !== 1) throw new Error('Expected one script, found ' + files.length);
const code = readFileSync(join(js, files[0]), 'utf8').replace(/<\/script/gi, '<\\/script').replace(/<!--/g, '<\\!--');
if (/api\/v1\/staff/.test(code)) throw new Error('The review build must not contain the server calls.');
const icon = readFileSync(join(app, 'assets/favicon.png')).toString('base64');
const html = readFileSync(join(tmp, 'index.html'), 'utf8')
  .replace(/<title>.*?<\/title>/, '<title>Repair Access</title>\n    <meta name="claude:search" content="Clickable test version of the full POS admin phone app for a made-up shop that you can switch between parts, repairs and phone sales. Sales, prices, stock, customers, reports, connectors and every other POS page. Works upright and sideways.">\n    <meta name="robots" content="noindex, nofollow">')
  .replace(/<link rel="icon"[^>]*>/, `<link rel="icon" href="data:image/png;base64,${icon}">`)
  .replace(/<script src="[^"]*"[^>]*><\/script>/, () => `<script>${code}</script>`);
if (html.includes('src="/_expo') || !html.includes('data:image/png')) throw new Error('index.html has changed shape: update build-review.mjs.');
mkdirSync(out, { recursive: true });
writeFileSync(join(out, 'index.html'), html);
rmSync(tmp, { recursive: true });
console.log(`deploy/admin-app-review/index.html: ${Math.round(html.length / 1024)} KB`);
