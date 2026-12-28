// Validation for pre-push-check.mjs. Run: node .claude/hooks/pre-push-validate.mjs
import { readFileSync } from 'node:fs';
import { harness } from './lib/test-repo.mjs';
import { selectTests, coreAndChanged, CORE_SET, ALSO } from './lib/select-tests.mjs';

const { test, eq, ok, done } = harness();
const hook = (r, command, extra = []) => r.runHook('pre-push-check.mjs', JSON.stringify({ tool_name: 'Bash', tool_input: { command } }), extra);
const decision = (o) => (o.stdout ? JSON.parse(o.stdout).hookSpecificOutput?.permissionDecision ?? 'allow' : 'allow');
const message = (o) => (o.stdout ? JSON.parse(o.stdout).systemMessage ?? '' : '');
const localRuns = (r) => r.calls().filter((c) => c === 'suite' || c.startsWith('related')).length;
const relatedRuns = (r) => r.calls().filter((c) => c.startsWith('related')).length;
const suiteRuns = (r) => r.calls().filter((c) => c === 'suite').length;
const changePhp = (r) => { r.write('app/Seed.php', '<?php // edit\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'edit'); };

for (const [name, cmd] of [
  ['git status', 'git status'],
  ['echo mentioning git push', 'echo "do not git push yet"'],
  ['commit message mentioning push', 'git commit -m "docs: git push rules"'],
  ['gh pr view', 'gh pr view 1'],
  ['grep for gh pr create', 'grep -rn "gh pr create" docs'],
]) test(`not a push, suite not run: ${name}`, (r) => { changePhp(r); const o = hook(r, cmd); eq(decision(o), 'allow'); eq(suiteRuns(r), 0); });

test('git push origin task/x with PHP changes: suite runs once and passes', (r) => { changePhp(r); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(localRuns(r), 1); eq(suiteRuns(r), 0); });
test('gh pr create triggers the suite', (r) => { changePhp(r); hook(r, 'gh pr create --base master --title t --body b'); eq(localRuns(r), 1); eq(suiteRuns(r), 0); });
test('chained: git add && git push triggers the suite', (r) => { changePhp(r); hook(r, 'git add -A && git push -u origin task/x'); eq(localRuns(r), 1); eq(suiteRuns(r), 0); });
test('forced full: suite failure denies the push and shows the failure', (r) => {
  changePhp(r); r.fail({ suite: 'Tests: 1 failed' }); const o = hook(r, 'PREPUSH_FULL=1 git push origin task/x');
  eq(decision(o), 'deny'); ok(JSON.parse(o.stdout).hookSpecificOutput.permissionDecisionReason.includes('1 failed'), o.stdout);
});
test('forced full: timeout denies, says to push after a manual run or rely on CI, and returns (never hangs)', (r) => {
  changePhp(r); r.fail({ suite: '__hang__' }); const o = hook(r, 'PREPUSH_FULL=1 git push origin task/x', ['--timeout-ms=1500']);
  eq(decision(o), 'deny'); ok(/did not finish within/.test(o.stdout) && /rely on CI/.test(o.stdout), o.stdout); ok(o.ms < 20000, `took ${o.ms} ms`);
});
test('core+changed failure denies the push', (r) => { changePhp(r); r.fail({ related: 'Tests: 3 failed' }); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'deny'); ok(o.stdout.includes('3 failed'), o.stdout); });
test('core+changed timeout denies and returns', (r) => { changePhp(r); r.fail({ related: '__hang__' }); const o = hook(r, 'git push origin task/x', ['--timeout-ms=1500']); eq(decision(o), 'deny'); ok(/rely on CI/.test(o.stdout), o.stdout); });
test('a pass is cached: second push at the same commit does not rerun the suite', (r) => {
  changePhp(r); hook(r, 'git push origin task/x'); hook(r, 'git push origin task/x'); eq(localRuns(r), 1);
});
test('a new commit invalidates the cached pass', (r) => {
  changePhp(r); hook(r, 'git push origin task/x'); r.write('app/Seed.php', '<?php // edit 2\n'); r.git('commit', '-qam', 'more'); hook(r, 'git push origin task/x'); eq(localRuns(r), 2);
});
test('a failure is not cached', (r) => {
  changePhp(r); r.fail({ related: 'Tests: 1 failed' }); hook(r, 'git push origin task/x'); r.fail({}); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(localRuns(r), 2);
});
test('docs/hook-only change against the base branch: suite skipped', (r) => {
  r.write('README.md', 'docs\n'); r.write('.claude/skills/x/SKILL.md', 's\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'docs');
  const o = hook(r, 'git push origin task/x'); eq(decision(o), 'allow'); eq(suiteRuns(r), 0);
});
test('a dirty PHP file alone still triggers the suite', (r) => { r.write('app/Seed.php', '<?php // dirty\n'); hook(r, 'git push origin task/x'); eq(localRuns(r), 1); eq(suiteRuns(r), 0); });
test('a changed test file runs the related set (core set plus that file), not the full suite', (r) => {
  r.write('tests/Feature/OldTest.php', '<?php // t\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); const o = hook(r, 'git push origin task/x');
  eq(suiteRuns(r), 0); eq(relatedRuns(r), 1); ok(r.calls()[0].includes('tests/Feature/OldTest.php') && r.calls()[0].includes('tests/Feature/AppShellTest.php'), r.calls()[0]); ok(/^pre-push: related/.test(message(o)), message(o));
});
test('missing base ref: runs the suite (fail safe)', (r) => { r.git('update-ref', '-d', 'refs/remotes/origin/master'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 1); });
const fastsh = (r, input) => r.runHook('pre-push-check.mjs', JSON.stringify(input));
test('fastsh run (cmd field) is checked like Bash', (r) => { changePhp(r); fastsh(r, { tool_name: 'mcp__fastsh__run', tool_input: { cmd: 'cd x && git push origin task/x' } }); eq(localRuns(r), 1); });
test('fastsh run_batch (cmds and jobs) is checked', (r) => { changePhp(r); fastsh(r, { tool_name: 'mcp__fastsh__run_batch', tool_input: { cmds: ['ls', 'gh pr create --title t'] } }); eq(localRuns(r), 1); });
test('fastsh session write of a push is checked', (r) => { changePhp(r); fastsh(r, { tool_name: 'mcp__fastsh__session', tool_input: { action: 'write', input: 'git push origin task/x\n' } }); eq(localRuns(r), 1); });
test('PowerShell push is checked like Bash', (r) => { changePhp(r); fastsh(r, { tool_name: 'PowerShell', tool_input: { command: 'git add -A; git push origin task/x' } }); eq(localRuns(r), 1); });
test('PowerShell gh pr create is checked', (r) => { changePhp(r); fastsh(r, { tool_name: 'PowerShell', tool_input: { command: 'gh pr create --title t' } }); eq(localRuns(r), 1); });
test('PowerShell command that is not a push is ignored', (r) => { changePhp(r); const o = fastsh(r, { tool_name: 'PowerShell', tool_input: { command: 'git status; Get-ChildItem' } }); eq(decision(o), 'allow'); eq(localRuns(r), 0); });
test('PowerShell text mentioning a push is ignored', (r) => { changePhp(r); fastsh(r, { tool_name: 'PowerShell', tool_input: { command: 'Write-Output "git push soon"' } }); eq(localRuns(r), 0); });
test('PowerShell $env:PREPUSH_FULL forces the full suite', (r) => { r.write('tests/Feature/OldTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); fastsh(r, { tool_name: 'PowerShell', tool_input: { command: "$env:PREPUSH_FULL='1'; git push origin task/x" } }); eq(suiteRuns(r), 1); });
test('PowerShell docs-only push runs nothing', (r) => { r.write('README.md', 'd\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'd'); fastsh(r, { tool_name: 'PowerShell', tool_input: { command: 'git push origin task/x' } }); eq(r.calls(), []); });
test('fastsh command that is not a push is ignored', (r) => { changePhp(r); const o = fastsh(r, { tool_name: 'mcp__fastsh__run', tool_input: { cmd: 'git log --oneline' } }); eq(decision(o), 'allow'); eq(suiteRuns(r), 0); });
test('docs-only push prints that nothing ran', (r) => { r.write('README.md', 'd\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'd'); const o = hook(r, 'git push origin task/x'); eq(r.calls(), []); ok(/nothing to run/.test(message(o)), message(o)); });
test('front-end only push runs lint and types, no PHP', (r) => { r.write('resources/js/a.ts', 'export const a = 1;\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'js'); hook(r, 'git push origin task/x'); eq(r.calls().map((c) => c.split(' ')[0]), ['lint', 'types']); });
test('one module push runs the related set with its folders', (r) => { r.write('app/Modules/Reporting/X.php', '<?php // e\n'); r.write('tests/Feature/Reporting/ATest.php', '<?php\n'); r.write('tests/Feature/Attendance/BTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'm'); hook(r, 'git push origin task/x'); eq(suiteRuns(r), 0); const c = r.calls()[0]; ok(c.includes('tests/Feature/Reporting') && c.includes('tests/Feature/Attendance'), c); });
test('a migration push no longer runs the whole suite: core set plus changed tests, line says CI runs the rest', (r) => {
  r.write('database/migrations/2026_01_01_000000_x.php', '<?php\n'); r.write('tests/Feature/NewTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'mig'); const o = hook(r, 'git push origin task/x');
  eq(suiteRuns(r), 0); eq(relatedRuns(r), 1); const c = r.calls()[0]; ok(c.includes('tests/Feature/AppShellTest.php') && c.includes('tests/Feature/NewTest.php'), c);
  ok(/^pre-push: core\+changed \(full suite runs in CI\) - database\/migrations/.test(message(o)), message(o));
});
test('a migration push with PREPUSH_FULL=1 still runs the whole suite', (r) => { r.write('database/migrations/2026_01_01_000000_x.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 'mig'); hook(r, 'PREPUSH_FULL=1 git push origin task/x'); eq(suiteRuns(r), 1); eq(relatedRuns(r), 0); });
test('PREPUSH_FULL=1 in the command forces the full suite', (r) => { r.write('tests/Feature/OldTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); hook(r, 'PREPUSH_FULL=1 git push origin task/x'); eq(suiteRuns(r), 1); });
test('--full hook argument forces the full suite', (r) => { r.write('tests/Feature/OldTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); hook(r, 'git push origin task/x', ['--full']); eq(suiteRuns(r), 1); });
test('a related failure denies the push', (r) => { r.write('tests/Feature/OldTest.php', '<?php\n'); r.git('add', '-A'); r.git('commit', '-q', '-m', 't'); r.fail({ related: 'Tests: 2 failed' }); const o = hook(r, 'git push origin task/x'); eq(decision(o), 'deny'); ok(JSON.parse(o.stdout).hookSpecificOutput.permissionDecisionReason.includes('2 failed'), o.stdout); });
test('non-Bash tool input is ignored', (r) => { const o = r.runHook('pre-push-check.mjs', JSON.stringify({ tool_name: 'Read', tool_input: { command: 'git push' } })); eq(decision(o), 'allow'); eq(suiteRuns(r), 0); });
test('default suite memory limit matches phpunit.xml', () => {
  const here = (f) => readFileSync(new URL('../../' + f, import.meta.url), 'utf8');
  const xml = here('phpunit.xml').match(/<ini name="memory_limit" value="([^"]+)"/)?.[1];
  const hookLimit = here('.claude/hooks/pre-push-check.mjs').match(/'-d', 'memory_limit=([^']+)'/)?.[1];
  ok(xml !== undefined, 'phpunit.xml has no memory_limit ini');
  eq(hookLimit, xml);
});

// selectTests: table-driven (pure function, no repo needed)
const has = new Set(['tests/Feature/Reporting', 'tests/Feature/Attendance', 'tests/Feature/Assessment', 'tests/Unit/Assessment', 'tests/Feature/Core', 'tests/Feature/Identity', 'tests/Feature/Imports', 'tests/Feature/Legacy', 'tests/Feature/Permissions/OverrideLogicTest.php', 'tests/Feature/Reporting/ReportCardsTest.php']);
const exists = (p) => has.has(p);
const S = (paths, o = {}) => selectTests(paths, { exists, ...o });
const T = (name, paths, mode, check = () => {}, o) => test(`select: ${name}`, () => { const s = S(paths, o); eq(s.mode, mode, JSON.stringify(s)); check(s); });
const folders = (s) => s.paths.filter((p) => !CORE_SET.includes(p));
T('docs only', ['docs/03-plan.md', 'README.md', '.claude/hooks/x.mjs', 'CLAUDE.md'], 'none');
T('empty change list', [], 'none');
T('front-end only', ['resources/js/pages/a.tsx', 'package.json'], 'js', (s) => ok(s.js && !s.paths.length));
T('one module', ['app/Modules/Reporting/Support/X.php'], 'related', (s) => eq(folders(s), ['tests/Feature/Attendance', 'tests/Feature/Reporting']));
T('module with a Unit folder', ['app/Modules/Assessment/A.php'], 'related', (s) => eq(folders(s), ['tests/Feature/Assessment', 'tests/Feature/Attendance', 'tests/Feature/Reporting', 'tests/Unit/Assessment']));
T('module code plus front-end', ['app/Modules/Imports/A.php', 'resources/js/a.ts'], 'related', (s) => ok(s.js && folders(s).includes('tests/Feature/Imports')));
T('Reporting blade view maps to Reporting', ['resources/views/reports/cards/secondary.blade.php'], 'related', (s) => ok(folders(s).includes('tests/Feature/Reporting')));
T('other blade view is unknown', ['resources/views/app.blade.php'], 'full');
T('Core is full', ['app/Modules/Core/Models/Student.php'], 'full', (s) => ok(!s.forced));
T('forced full is marked forced', ['docs/a.md'], 'full', (s) => ok(s.forced), { full: true });
T('Core runs everything', ['app/Modules/Core/Models/Student.php'], 'full');
T('unknown module', ['app/Modules/Nope/A.php'], 'full');
T('changed test runs itself', ['tests/Feature/Permissions/OverrideLogicTest.php'], 'related', (s) => ok(s.paths.includes('tests/Feature/Permissions/OverrideLogicTest.php') && !s.modules.length));
T('changed test inside a selected folder is not listed twice', ['app/Modules/Reporting/A.php', 'tests/Feature/Reporting/ReportCardsTest.php'], 'related', (s) => ok(!s.paths.includes('tests/Feature/Reporting/ReportCardsTest.php')));
T('deleted test with its folder left runs the folder', ['tests/Feature/Reporting/GoneTest.php'], 'related', (s) => ok(s.paths.includes('tests/Feature/Reporting')));
T('deleted top-level test falls back to full', ['tests/Feature/GoneTest.php'], 'full');
T('renamed module file counts both paths', ['app/Modules/Imports/Old.php', 'app/Modules/Identity/New.php'], 'related', (s) => eq(s.modules, ['Identity', 'Imports']));
T('deleted module file still selects its module', ['app/Modules/Imports/Gone.php'], 'related', (s) => eq(s.modules, ['Imports']));
for (const f of ['database/migrations/2026_x.php', 'database/seeders/A.php', 'database/factories/A.php', 'bootstrap/app.php', 'config/app.php', 'routes/web.php', 'app/Providers/A.php', 'composer.lock', 'phpunit.xml', 'tests/Support/W.php', 'tests/Fixtures/m.csv', 'tests/TestCase.php', 'tests/Pest.php']) T(`shared path runs full: ${f}`, [f], 'full');
T('unknown path falls back to full', ['app/Http/Foo.php'], 'full');
T('unknown top-level file falls back to full', ['weird.bin'], 'full');
T('four modules run full', ['app/Modules/Imports/A.php', 'app/Modules/Identity/A.php', 'app/Modules/Legacy/A.php', 'app/Modules/Attendance/A.php'], 'full');
T('three modules stay related', ['app/Modules/Imports/A.php', 'app/Modules/Identity/A.php', 'app/Modules/Legacy/A.php'], 'related');
T('forced full', ['docs/a.md'], 'full', () => {}, { full: true });
T('Windows slashes are normalised', ['app\\Modules\\Reporting\\A.php'], 'related');
test('coreAndChanged: core set plus changed existing tests, no dir twice, deleted tests dropped', () => {
  const c = coreAndChanged(['database/migrations/x.php', 'tests/Feature/Reporting/ReportCardsTest.php', 'tests/Feature/Security/SecurityHeadersTest.php', 'tests/Feature/GoneTest.php', 'app/Modules/Core/A.php'], { exists });
  ok(c.includes('tests/Feature/Reporting/ReportCardsTest.php')); ok(!c.includes('tests/Feature/GoneTest.php')); ok(!c.includes('tests/Feature/Security/SecurityHeadersTest.php')); ok(c.includes('tests/Feature/Security')); for (const x of CORE_SET) ok(c.includes(x), x);
});
test('select: the core set always runs for PHP changes', () => { const s = S(['app/Modules/Imports/A.php']); for (const c of CORE_SET) ok(s.paths.includes(c), c); });
test('select: Reporting imports Attendance, so the ALSO map keeps it', () => ok(ALSO.Reporting.includes('Attendance')));
done();
