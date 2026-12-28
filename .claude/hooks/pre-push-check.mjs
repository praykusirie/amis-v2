// PreToolUse hook, tier 2: before `git push` or `gh pr create` the tests RELATED to the change run once. CI stays the final gate.
// On failure or timeout the command is denied with a message; this hook never hangs.
//
//  - Registered for `Bash|PowerShell|mcp__fastsh__.*`: the command is read from `command` (Bash) or `cmd`, `cmds[]`, `jobs[].cmd`, `input` (fastsh run, run_batch, session).
//  - Only fires when a command segment starts with `git push` or `gh pr create` (text inside echo/commit messages does not).
//  - What runs is chosen by lib/select-tests.mjs (pure, tested in pre-push-validate.mjs): nothing for docs/hooks, `npm run lint:check` + `types` for front-end only,
//    the core set plus the changed modules' folders (and their "also" modules) for module code. For shared code (migrations, seeders, config, routes,
//    providers, composer, phpunit.xml, tests/Support|Fixtures), an unknown path, a deleted test with no folder, a Core change or more than 3 modules the
//    selector says `full`, and the hook runs only the core set plus the changed test files ("core+changed"): the whole suite runs in CI, the gate. It never times out on that path.
//  - Force the whole suite locally with PREPUSH_FULL=1 (environment, or written in front of the command) or the hook argument --full (900 s ceiling; on a timeout push after a manual run or rely on CI).
//  - The line "pre-push: ..." says what ran and why. A pass is cached against HEAD, the mode and the content of dirty files.
//  - Full suite time is about 850 s on the dev PC (2,030 tests, 2026-12-24); the limit is 900 s (TEMPORARY, accepted by the user 2026-12-23; do not raise it without asking) and the settings.json hook timeout (930 s) must stay above it. The dev PC php.ini caps memory at 128M, so the suite command passes memory_limit=512M (same as phpunit.xml).
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { selectTests, coreAndChanged } from './lib/select-tests.mjs';
import { existsSync } from 'node:fs';
import { run, tail, dirtyFiles, isIgnoredDir, contentHash, loadOverride, argValue } from './lib/run.mjs';

export const SUITE_TIMEOUT_MS = 900000;
const CACHE = '.claude/.prepush-pass.json';

let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch { process.exit(0); }
if (!/^(Bash|PowerShell|mcp__fastsh__.+)$/.test(input.tool_name ?? '')) process.exit(0);
const ti = input.tool_input ?? {};
const cmd = [ti.command, ti.cmd, ...(ti.cmds ?? []), ...(ti.jobs ?? []).map((j) => j?.cmd), ti.input].filter((x) => typeof x === 'string').join('\n');

const isPush = cmd.split(/&&|\|\||;|\||\n/).some((seg) => /^(?:\w+=\S+\s+)*(git\s+push|gh\s+pr\s+create)\b/.test(seg.trim()));
if (!isPush) process.exit(0);

const deny = (reason) => {
  process.stdout.write(JSON.stringify({ hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: 'deny', permissionDecisionReason: reason } }));
  process.exit(0);
};

const suite = loadOverride().suite ?? ['php', '-d', 'memory_limit=512M', 'artisan', 'test', '--compact'];
const related = loadOverride().related ?? ['php', '-d', 'memory_limit=512M', 'vendor/bin/pest', '--compact'];
const timeoutMs = Number(argValue('timeout-ms') ?? SUITE_TIMEOUT_MS);
const git = (...a) => { try { return execFileSync('git', a, { encoding: 'utf8' }).trim(); } catch { return null; } };
const forceFull = process.env.PREPUSH_FULL === '1' || /\bPREPUSH_FULL=1\b|\$env:PREPUSH_FULL\s*=\s*['"]?1\b/.test(cmd) || process.argv.includes('--full');
const say = (msg) => { process.stderr.write(`${msg}\n`); process.stdout.write(JSON.stringify({ systemMessage: msg })); };

// Changed paths against the base branch (renames give old and new), plus dirty files. No base: run everything.
const base = git('merge-base', 'HEAD', 'origin/master');
const dirty = (dirtyFiles() ?? []).filter((f) => !isIgnoredDir(f));
const diff = base ? git('diff', '--name-status', '-M', `${base}...HEAD`) : null;
const changed = diff === null ? null : diff.split('\n').filter(Boolean).flatMap((l) => l.split('\t').slice(1));
const sel = changed === null ? { mode: 'full', paths: [], js: false, modules: [], why: ['no base branch to compare with'] } : selectTests([...changed, ...dirty], { exists: existsSync, full: forceFull });
const coreOnly = sel.mode === 'full' && !sel.forced && changed !== null; // no base branch stays a real full run (fail safe)
const label = coreOnly ? 'core+changed (full suite runs in CI)' : sel.mode + (sel.mode === 'related' ? ` (${sel.modules.join(', ') || 'core set only'})` : '');
const plan = `pre-push: ${label}${sel.js ? ' + front-end checks' : ''} - ${sel.why.join('; ')}`;
if (sel.mode === 'none') { say(`${plan} - nothing to run`); process.exit(0); }

const key = createHash('sha1').update(`${git('rev-parse', 'HEAD')}\0${label}${sel.js}${sel.paths.join(',')}\0${contentHash(dirty)}`).digest('hex');
try { if (JSON.parse(readFileSync(CACHE, 'utf8')).key === key) { say(`${plan} - cached pass, nothing rerun`); process.exit(0); } } catch { /* no cached pass */ }

const started = Date.now();
const steps = [];
if (sel.mode === 'full' && !coreOnly) steps.push([suite, 'Full test suite']);
if (coreOnly) steps.push([[...related, ...coreAndChanged([...changed, ...dirty], { exists: existsSync })], 'Core set and changed tests']);
if (sel.mode === 'related') steps.push([[...related, ...sel.paths], 'Related tests']);
if (sel.js) steps.push([loadOverride().lint ?? ['npm', 'run', 'lint:check'], 'npm run lint:check'], [loadOverride().types ?? ['npm', 'run', 'types'], 'npm run types']);
for (const [[bin, ...args], label] of steps) {
  const left = timeoutMs - (Date.now() - started);
  const r = await run(bin, args, { timeoutMs: Math.max(left, 1000) });
  if (r.timedOut) deny(`${label} did not finish within ${Math.round(timeoutMs / 1000)} s, so the push was not allowed (${plan}). Push after a manual run (php artisan test --compact) or rely on CI, which runs the whole suite.`);
  if (r.code !== 0) deny(`${label} failed, push blocked (${plan}). Fix these, then push again:\n\n${tail(r.out)}`);
}

mkdirSync('.claude', { recursive: true });
writeFileSync(CACHE, JSON.stringify({ key }));
say(`${plan} - passed in ${Math.round((Date.now() - started) / 1000)} s`);
process.exit(0);
