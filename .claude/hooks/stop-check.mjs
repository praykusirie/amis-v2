// Stop hook: blocks "done" until Pint, PHPStan and tests pass for changed PHP, and lint/types for changed TS.
// Exit 2 sends stderr back to the agent as the reason it cannot finish. Exit 0 lets it stop.
// Does nothing when no PHP/TS files changed, so planning-only turns are never blocked.
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

try { JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch { /* input unused */ }

const win = process.platform === 'win32';
const run = (cmd, args) => {
  try {
    execFileSync(cmd, args, { stdio: 'pipe', encoding: 'utf8', shell: win && cmd === 'npm', maxBuffer: 20 * 1024 * 1024 });
    return null;
  } catch (e) {
    const out = `${e.stdout || ''}${e.stderr || ''}`.trim().split('\n').slice(-40).join('\n');
    return `${cmd} ${args.join(' ')} failed:\n${out}`;
  }
};

let changed = '';
try {
  changed = execFileSync('git', ['status', '--porcelain'], { encoding: 'utf8' });
} catch { process.exit(0); }

const files = changed.split('\n').map((l) => l.slice(3).trim()).filter(Boolean);
const php = files.some((f) => /\.php$/.test(f));
const ts = files.some((f) => /\.(tsx?|css)$/.test(f));

const failures = [];
if (php) {
  const p = (script, args) => (win ? run('php', [script, ...args]) : run(script, args));
  failures.push(p('vendor/bin/pint', ['--test']));
  failures.push(p('vendor/bin/phpstan', ['analyse', '--no-progress', '--memory-limit=1G']));
  failures.push(run('php', ['artisan', 'test', '--compact']));
}
if (ts) {
  failures.push(run('npm', ['run', 'lint']));
  failures.push(run('npm', ['run', 'types']));
}

const bad = failures.filter(Boolean);
if (bad.length) {
  process.stderr.write(`Not done yet. Fix these, then try again:\n\n${bad.join('\n\n')}\n`);
  process.exit(2);
}
process.exit(0);
