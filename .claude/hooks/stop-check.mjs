// Stop hook, tier 1: cheap checks on what this turn changed. Exit 2 sends stderr back to the agent as the reason
// it cannot finish; exit 0 lets it stop. The full test suite is NOT run here: tier 2 runs it once before
// `git push` / `gh pr create` (pre-push-check.mjs), and CI stays the final gate.
//
//  - No dirty PHP/TS files: exit 0 at once (planning, docs and notes turns are never blocked).
//  - Order: smoke (app boots) -> pint (dirty PHP only) -> phpstan -> only the dirty or new test files; lint:check and types for TS.
//  - Blocks on ANY failure. Releases only when the same failure signature repeats 3 times in a row with no file change;
//    it then prints a visible "stuck" notice and tells the agent to list that failing check in its end-of-task report.
import { readFileSync, writeFileSync, existsSync, mkdirSync, rmSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { run, tail, dirtyFiles, isIgnoredDir, contentHash, loadOverride, argValue } from './lib/run.mjs';

try { readFileSync(0, 'utf8'); } catch { /* hook input is unused */ }

const RELEASE_AFTER = 3;
const STATE = '.claude/.stop-state.json';
const CHECK_TIMEOUT_MS = Number(argValue('timeout-ms') ?? 240000);

const commands = {
  smoke: ['php', 'artisan', 'route:list'],
  pint: ['php', 'vendor/bin/pint', '--test'],
  phpstan: ['php', 'vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'],
  tests: ['php', 'artisan', 'test', '--compact'],
  lint: ['npm', 'run', 'lint:check'],
  types: ['npm', 'run', 'types'],
  ...loadOverride(),
};
if (process.argv.includes('--print-commands')) { console.log(JSON.stringify(commands)); process.exit(0); }

const all = dirtyFiles();
if (all === null) process.exit(0); // not a git repo: nothing to compare against
const files = all.filter((f) => !isIgnoredDir(f));
const php = files.filter((f) => /\.php$/.test(f));
const ts = files.filter((f) => /\.(tsx?|css)$/.test(f));
if (!php.length && !ts.length) { rmSync(STATE, { force: true }); process.exit(0); }

const testFiles = php.filter((f) => /^tests\/.*Test\.php$/.test(f) && existsSync(f));
const pintFiles = php.filter((f) => existsSync(f));

const check = async (name, extra = []) => {
  const [bin, ...args] = commands[name];
  const r = await run(bin, [...args, ...extra], { timeoutMs: CHECK_TIMEOUT_MS });
  return r.code === 0 ? null : { name, out: r.timedOut ? `timed out\n${r.out}` : r.out };
};

const phpGroup = async () => {
  if (!php.length) return [];
  const smoke = await check('smoke'); // cheap boot check first: a broken app makes every later check noise
  if (smoke) return [smoke];
  const results = [];
  if (pintFiles.length) results.push(await check('pint', pintFiles));
  results.push(await check('phpstan'));
  if (testFiles.length) results.push(await check('tests', testFiles));
  return results;
};
const tsGroup = async () => (ts.length ? Promise.all([check('lint'), check('types')]) : []);

const failures = (await Promise.all([phpGroup(), tsGroup()])).flat().filter(Boolean);

if (!failures.length) { rmSync(STATE, { force: true }); process.exit(0); }

// A failure's identity: which check, plus its first error line (file:line or message), digits in timings ignored.
const firstError = (out) => {
  const lines = out.split('\n').map((l) => l.trim()).filter(Boolean);
  return (lines.find((l) => /(\.(php|tsx?|css)):\d+|FAILED|Failed asserting|error|Exception/i.test(l)) ?? lines[0] ?? '').replace(/\d+(\.\d+)?\s?(ms|s)\b/g, '');
};
const signature = createHash('sha1')
  .update(failures.map((f) => `${f.name}:${firstError(f.out)}`).sort().join('\n'))
  .digest('hex');
const filesHash = contentHash(files);

let prev = {};
try { prev = JSON.parse(readFileSync(STATE, 'utf8')); } catch { /* first failure */ }
const count = prev.signature === signature && prev.filesHash === filesHash ? (prev.count ?? 0) + 1 : 1;
mkdirSync('.claude', { recursive: true });
writeFileSync(STATE, JSON.stringify({ signature, filesHash, count }));

const report = failures.map((f) => `${f.name} failed:\n${tail(f.out)}`).join('\n\n');

if (count >= RELEASE_AFTER) {
  const names = failures.map((f) => f.name).join(', ');
  process.stdout.write(JSON.stringify({
    systemMessage: `STUCK, human needed: the same failure (${names}) repeated ${count} times in a row with no file change. The Stop hook is letting this turn end. List this failing check in your end-of-task report.`,
  }));
  process.exit(0);
}

process.stderr.write(`Not done yet. Fix these, then try again (attempt ${count} of ${RELEASE_AFTER - 1} before the hook reports "stuck"):\n\n${report}\n`);
process.exit(2);
