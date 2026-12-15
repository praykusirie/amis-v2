// Validation for stop-check.mjs. Run: node .claude/hooks/stop-check-validate.mjs
import { spawnSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { harness } from './lib/test-repo.mjs';

const { test, eq, ok, done } = harness();
const stop = (repo) => repo.runHook('stop-check.mjs');
const names = (repo) => repo.calls().map((c) => c.split(' ')[0]);

test('no changes: exit 0, nothing runs', (r) => { const o = stop(r); eq(o.code, 0); eq(r.calls(), []); });
test('docs-only change: exit 0, nothing runs', (r) => { r.write('README.md', 'changed\n'); r.write('.claude/notes/t.md', 'n\n'); const o = stop(r); eq(o.code, 0); eq(r.calls(), []); });
test('unrelated untracked file (public/hot.bak): nothing runs', (r) => { r.write('public/hot.bak', 'x'); eq(stop(r).code, 0); eq(r.calls(), []); });
test('dirty app PHP, no test file: smoke, pint on that file, phpstan; no tests', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); const o = stop(r);
  eq(o.code, 0); eq(r.calls(), ['smoke', 'pint app/Seed.php', 'phpstan']);
});
test('dirty test file plus app file: only the dirty test file runs', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.write('tests/OldTest.php', '<?php // edit\n'); stop(r);
  ok(r.calls().includes('tests tests/OldTest.php'), `calls: ${r.calls()}`);
  eq(r.calls().filter((c) => c.startsWith('tests ')).length, 1);
});
test('new untracked test file in a new directory is included', (r) => {
  r.write('tests/Feature/New/ThingTest.php', '<?php\n'); stop(r);
  ok(r.calls().includes('tests tests/Feature/New/ThingTest.php'), `calls: ${r.calls()}`);
});
test('smoke failure blocks and skips pint/phpstan/tests', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ smoke: 'Class "X" not found' }); const o = stop(r);
  eq(o.code, 2); ok(o.stderr.includes('smoke failed'), o.stderr); eq(names(r), ['smoke']);
});
test('pint failure blocks and names the check', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ pint: 'app/Seed.php: style' }); const o = stop(r);
  eq(o.code, 2); ok(o.stderr.includes('pint failed') && o.stderr.includes('app/Seed.php'), o.stderr);
});
test('TS change runs lint and types, not PHP checks', (r) => {
  r.write('resources/js/a.ts', 'export const a = 1;\n'); const o = stop(r);
  eq(o.code, 0); eq(names(r).sort(), ['lint', 'types']);
});
test('TS failure blocks', (r) => { r.write('resources/js/a.ts', 'export const a = 1;\n'); r.fail({ types: 'a.ts:1 error TS2322' }); eq(stop(r).code, 2); });
test('default commands: lint:check (never lint --fix), pint --test, route:list smoke', (r) => {
  const out = spawnSync(process.execPath, [join(dirname(fileURLToPath(import.meta.url)), 'stop-check.mjs'), '--print-commands'], { cwd: r.dir, encoding: 'utf8' });
  const c = JSON.parse(out.stdout);
  eq(c.lint, ['npm', 'run', 'lint:check']); eq(c.pint, ['php', 'vendor/bin/pint', '--test']);
  eq(c.smoke, ['php', 'artisan', 'route:list']); eq(c.tests, ['php', 'artisan', 'test', '--compact']);
});
test('a new, different failure still blocks and resets the counter', (r) => {
  r.write('app/Seed.php', '<?php // edit\n');
  r.fail({ pint: 'a.php:1 style' }); eq(stop(r).code, 2); eq(stop(r).code, 2);
  r.fail({ phpstan: 'b.php:9 error' }); eq(stop(r).code, 2);
  r.fail({ phpstan: 'b.php:9 error' }); eq(stop(r).code, 2); // 2nd repeat of the new signature
});
test('same failure 3 times in a row, no file change: blocks twice, then releases with a visible stuck notice', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ pint: 'app/Seed.php:3 style' });
  eq(stop(r).code, 2); eq(stop(r).code, 2);
  const o = stop(r);
  eq(o.code, 0); const msg = JSON.parse(o.stdout).systemMessage;
  ok(/STUCK, human needed/.test(msg) && msg.includes('pint') && /end-of-task report/.test(msg), msg);
});
test('same failure but a file changed in between: counter resets, still blocks', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ pint: 'app/Seed.php:3 style' });
  eq(stop(r).code, 2); eq(stop(r).code, 2);
  r.write('app/Seed.php', '<?php // edit 2\n'); eq(stop(r).code, 2); eq(stop(r).code, 2); eq(stop(r).code, 0);
});
test('pass after failure clears state: next identical failure starts again at 1', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ pint: 'app/Seed.php:3 style' });
  eq(stop(r).code, 2); eq(stop(r).code, 2);
  r.fail({}); eq(stop(r).code, 0);
  r.fail({ pint: 'app/Seed.php:3 style' }); eq(stop(r).code, 2); eq(stop(r).code, 2);
});
test('a check that hangs is killed at the timeout and counts as a failure (no hang)', (r) => {
  r.write('app/Seed.php', '<?php // edit\n'); r.fail({ smoke: '__hang__' });
  const o = r.runHook('stop-check.mjs', '{}', ['--timeout-ms=1500']);
  eq(o.code, 2); ok(o.stderr.includes('timed out'), o.stderr); ok(o.ms < 20000, `took ${o.ms} ms`);
});
done();
