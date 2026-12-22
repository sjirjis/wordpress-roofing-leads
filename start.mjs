// Starts the demo: real WordPress in WordPress Playground, with this folder's theme and plugins mounted.
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const pkg = createRequire(import.meta.url).resolve('@wp-playground/cli/package.json', { paths: [here] });
const cli = join(dirname(pkg), 'wp-playground.js');
const port = Number(process.env.PORT || 4320);

const args = ['server', `--port=${port}`, `--site-url=http://localhost:${port}`, '--php=8.3', '--wp=latest', `--blueprint=${join(here, 'blueprint.json')}`];
for (const [dir, target] of [
  ['plugins/lsr-leads', 'plugins/lsr-leads'],
  ['plugins/lsr-sitecare', 'plugins/lsr-sitecare'],
  ['themes/larkspur-slate', 'themes/larkspur-slate'],
]) args.push('--mount-dir-before-install', join(here, 'wp-content', dir), `/wordpress/wp-content/${target}`);

// Optional settings are passed from the environment into PHP. Nothing is written to disk.
for (const name of ['LSR_HUBSPOT_KEY', 'LSR_HUBSPOT_BASE', 'LSR_PORTFOLIO_URL', 'LSR_UPWORK_URL']) {
  if (process.env[name]) args.push('--define', name, process.env[name]);
}
for (const name of ['LSR_LIMIT_VISITOR', 'LSR_LIMIT_IP']) {
  if (process.env[name]) args.push('--define-number', name, process.env[name]);
}

// Run the CLI inside this process, so stopping this one process stops the whole server.
process.chdir(here);
process.argv = [process.argv[0], cli, ...args];
await import(pathToFileURL(cli).href);
