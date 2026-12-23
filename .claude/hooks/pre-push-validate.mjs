// Validation for pre-push-check.mjs. Run: node .claude/hooks/pre-push-validate.mjs
import { readFileSync } from 'node:fs';
import { harness } from './lib/test-repo.mjs';

const { test, eq, ok, done } = harness();
const hook = (r, command, extra = []) => r.runHook('pre-push-check.mjs', JSON.stringify({ tool_name: 'Bash', tool_input: { command } }), extra);
const decision = (o) => (o.stdout ? JSON.parse(o.stdout).hookSpecificOutput.permissionDecision : 'allow');
const suiteRuns = (r) => r.calls().filter((c) => c === 'suite').length;
const changePhp = (r) => { r.write('app/Seed.php', '<?php // edit\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'edit'); };

for (const [name, cmd] of [
  ['git status', 'git status'],
  ['echo mentioning git push', 'echo "do not git push yet"'],
  ['commit message mentioning push', 'git commit -m "docs: git push rules"'],
  ['gh pr view', 'gh pr view 1'],
  ['grep for gh pr create', 'grep -rn "gh pr create" docs'],
]) test(`not a push, suite not run: ${name}`, (r) => { changePhp(r); const o = hook(r, cmd); eq(decision(o), 'allow'); eq(suiteRuns(r), 0); });

test('git push origin task/x with PHP changes: suite runs once and passes', (r) => { changePhp(r); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(suiteRuns(r), 1); });
test('gh pr create triggers the suite', (r) => { changePhp(r); hook(r, 'gh pr create --base master --title t --body b'); eq(suiteRuns(r), 1); });
test('chained: git add && git push triggers the suite', (r) => { changePhp(r); hook(r, 'git add -A && git push -u origin task/x'); eq(suiteRuns(r), 1); });
test('suite failure denies the push and shows the failure', (r) => {
  changePhp(r); r.fail({ suite: 'Tests: 1 failed' }); const o = hook(r, 'git push origin task/x');
  eq(decision(o), 'deny'); ok(JSON.parse(o.stdout).hookSpecificOutput.permissionDecisionReason.includes('1 failed'), o.stdout);
});
test('suite timeout denies with a message and returns (never hangs)', (r) => {
  changePhp(r); r.fail({ suite: '__hang__' }); const o = hook(r, 'git push origin task/x', ['--timeout-ms=1500']);
  eq(decision(o), 'deny'); ok(/did not finish within/.test(o.stdout), o.stdout); ok(o.ms < 20000, `took ${o.ms} ms`);
});
test('a pass is cached: second push at the same commit does not rerun the suite', (r) => {
  changePhp(r); hook(r, 'git push origin task/x'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 1);
});
test('a new commit invalidates the cached pass', (r) => {
  changePhp(r); hook(r, 'git push origin task/x'); r.write('app/Seed.php', '<?php // edit 2\n'); r.git('commit', '-qam', 'more'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 2);
});
test('a failure is not cached', (r) => {
  changePhp(r); r.fail({ suite: 'Tests: 1 failed' }); hook(r, 'git push origin task/x'); r.fail({}); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(suiteRuns(r), 2);
});
test('docs/hook-only change against the base branch: suite skipped', (r) => {
  r.write('README.md', 'docs\n'); r.write('.claude/skills/x/SKILL.md', 's\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'docs');
  const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(suiteRuns(r), 0);
});
test('a dirty PHP file alone still triggers the suite', (r) => { r.write('app/Seed.php', '<?php // dirty\n'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 1); });
test('a changed test file triggers the suite', (r) => { r.write('tests/OldTest.php', '<?php // t\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 1); });
test('missing base ref: runs the suite (fail safe)', (r) => { r.git('update-ref', '-d', 'refs/remotes/origin/master'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 1); });
test('non-Bash tool input is ignored', (r) => { const o = r.runHook('pre-push-check.mjs', JSON.stringify({ tool_name: 'Read', tool_input: { command: 'git push' } })); eq(decision(o), 'allow'); eq(suiteRuns(r), 0); });
test('default suite runs in parallel with 4 processes', () => {
  const src = readFileSync(new URL('../../.claude/hooks/pre-push-check.mjs', import.meta.url), 'utf8');
  ok(/'--parallel', '--processes=4'/.test(src), 'default suite is not parallel');
  ok(/SUITE_TIMEOUT_MS = 800000/.test(src), 'limit changed');
});
test('default suite memory limit matches phpunit.xml', () => {
  const here = (f) => readFileSync(new URL('../../' + f, import.meta.url), 'utf8');
  const xml = here('phpunit.xml').match(/<ini name="memory_limit" value="([^"]+)"/)?.[1];
  const hookLimit = here('.claude/hooks/pre-push-check.mjs').match(/'-d', 'memory_limit=([^']+)'/)?.[1];
  ok(xml !== undefined, 'phpunit.xml has no memory_limit ini');
  eq(hookLimit, xml);
});
done();
