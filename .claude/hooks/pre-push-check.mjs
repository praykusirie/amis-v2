// PreToolUse hook on Bash, tier 2: the full test suite runs once before `git push` or `gh pr create`.
// CI stays the final gate. On failure or timeout the command is denied with a message; this hook never hangs.
//
//  - Only fires when a command segment starts with `git push` or `gh pr create` (text inside echo/commit messages does not).
//  - Skips the suite when nothing PHP-relevant differs from the base branch (docs, skills, hook scripts only).
//  - A pass is cached against HEAD plus the content of dirty files, so a repeated push right after a green run is free.
//  - The suite runs in parallel (--parallel --processes=4, one amis_v2_test_<n> database per worker; the owner granted amis_app rights on amis_v2_test_%). Measured 2026-12-24 on the dev PC: 657 to 717 s for 1,965 tests (sequential: 780 s). php.ini caps memory at 128M and a run peaks near 200 MB, so the command passes memory_limit=512M (same value as phpunit.xml). The limit is 800 s (user: the 900 s of 2026-12-23 was temporary); do not raise it without asking. The settings.json hook timeout (830 s) must stay above it.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { run, tail, dirtyFiles, isIgnoredDir, contentHash, loadOverride, argValue } from './lib/run.mjs';

export const SUITE_TIMEOUT_MS = 800000;
const CACHE = '.claude/.prepush-pass.json';

let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch { process.exit(0); }
if (input.tool_name !== 'Bash') process.exit(0);
const cmd = String(input.tool_input?.command ?? '');

const isPush = cmd.split(/&&|\|\||;|\||\n/).some((seg) => /^(git\s+push|gh\s+pr\s+create)\b/.test(seg.trim()));
if (!isPush) process.exit(0);

const deny = (reason) => {
  process.stdout.write(JSON.stringify({ hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: 'deny', permissionDecisionReason: reason } }));
  process.exit(0);
};

const suite = loadOverride().suite ?? ['php', '-d', 'memory_limit=512M', 'artisan', 'test', '--parallel', '--processes=4', '--compact'];
const timeoutMs = Number(argValue('timeout-ms') ?? SUITE_TIMEOUT_MS);
const git = (...a) => { try { return execFileSync('git', a, { encoding: 'utf8' }).trim(); } catch { return null; } };

// Skip when nothing the suite can see has changed against the base branch.
const base = git('merge-base', 'HEAD', 'origin/master');
const relevant = (f) => /\.php$|^composer\.(json|lock)$|^phpunit\.xml$|^package(-lock)?\.json$/.test(f);
const dirty = (dirtyFiles() ?? []).filter((f) => !isIgnoredDir(f));
const changed = base ? (git('diff', '--name-only', `${base}...HEAD`) ?? '').split('\n').filter(Boolean) : null;
if (changed && ![...changed, ...dirty].some(relevant)) process.exit(0);

const key = createHash('sha1').update(`${git('rev-parse', 'HEAD')}\0${contentHash(dirty)}`).digest('hex');
try { if (JSON.parse(readFileSync(CACHE, 'utf8')).key === key) process.exit(0); } catch { /* no cached pass */ }

const [bin, ...args] = suite;
const r = await run(bin, args, { timeoutMs });
if (r.timedOut) deny(`Full test suite did not finish within ${Math.round(timeoutMs / 1000)} s (measured: 657 to 717 s on the dev PC at 1,965 tests, run in parallel), so the push was not allowed. Run it yourself and look for a hang: php artisan test --parallel --processes=4 --compact`);
if (r.code !== 0) deny(`Full test suite failed, push blocked. Fix these, then push again:\n\n${tail(r.out)}`);

mkdirSync('.claude', { recursive: true });
writeFileSync(CACHE, JSON.stringify({ key }));
process.exit(0);
