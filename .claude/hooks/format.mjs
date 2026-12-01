// PostToolUse formatter: runs Pint on edited PHP files and Prettier on edited TS/TSX/CSS files.
// Silent and non-blocking: if a tool is missing it does nothing.
import { readFileSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch { process.exit(0); }
const file = String(input.tool_input?.file_path || '');
if (!file || !existsSync(file)) process.exit(0);
const win = process.platform === 'win32';
try {
  if (/\.php$/.test(file) && existsSync('vendor/bin/pint')) {
    execFileSync(win ? 'php' : 'vendor/bin/pint', win ? ['vendor/bin/pint', file] : [file], { stdio: 'ignore' });
  } else if (/\.(tsx?|jsx?|css)$/.test(file) && existsSync('node_modules/.bin/prettier')) {
    execFileSync(win ? 'node_modules\\.bin\\prettier.cmd' : 'node_modules/.bin/prettier', ['--write', file], { stdio: 'ignore', shell: win });
  }
} catch { /* formatting is best effort */ }
process.exit(0);
