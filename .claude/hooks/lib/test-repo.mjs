// Test helper for the hook validation scripts: a throwaway git repo with a fake tool that logs its calls.
import { mkdtempSync, writeFileSync, readFileSync, existsSync, mkdirSync, rmSync } from 'node:fs';
import { execFileSync, spawnSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const hooksDir = join(dirname(fileURLToPath(import.meta.url)), '..');
const FAKE = `import { appendFileSync, readFileSync, existsSync } from 'node:fs';
const [name, ...rest] = process.argv.slice(2);
appendFileSync('calls.log', [name, ...rest].join(' ') + '\\n');
const f = existsSync('fail.json') ? JSON.parse(readFileSync('fail.json', 'utf8')) : {};
if (f[name] === '__hang__') setInterval(() => {}, 1000);
else if (f[name]) { console.log(f[name]); process.exit(1); }
`;
const NAMES = ['smoke', 'pint', 'phpstan', 'tests', 'lint', 'types', 'related'];

export function makeRepo() {
  const dir = mkdtempSync(join(tmpdir(), 'hookrepo-'));
  const git = (...a) => execFileSync('git', a, { cwd: dir, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
  git('init', '-q', '-b', 'master');
  git('config', 'user.email', 't@example.com');
  git('config', 'user.name', 't');
  git('config', 'commit.gpgsign', 'false');
  const write = (p, c = 'x\n') => { mkdirSync(dirname(join(dir, p)), { recursive: true }); writeFileSync(join(dir, p), c); };
  write('fake.mjs', FAKE);
  write('.gitignore', 'calls.log\nfail.json\n.claude/.stop-state.json\n.claude/.prepush-pass.json\n');
  const override = Object.fromEntries([...NAMES, 'suite'].map((n) => [n, ['node', 'fake.mjs', n]]));
  write('override.json', JSON.stringify(override));
  write('app/Seed.php', '<?php\n');
  write('tests/OldTest.php', '<?php\n');
  write('resources/js/a.ts', 'export {};\n');
  write('README.md', '# r\n');
  git('add', '-A'); git('commit', '-q', '-m', 'init');
  git('update-ref', 'refs/remotes/origin/master', 'HEAD');
  const api = {
    dir, git, write,
    fail: (o) => write('fail.json', JSON.stringify(o)),
    calls: () => (existsSync(join(dir, 'calls.log')) ? readFileSync(join(dir, 'calls.log'), 'utf8').trim().split('\n').filter(Boolean) : []),
    clearCalls: () => rmSync(join(dir, 'calls.log'), { force: true }),
    runHook(script, input = '{}', extra = []) {
      const t = Date.now();
      const r = spawnSync(process.execPath, [join(hooksDir, script), `--override=${join(dir, 'override.json')}`, ...extra], { cwd: dir, input, encoding: 'utf8', timeout: 60000 });
      return { code: r.status, stdout: r.stdout, stderr: r.stderr, ms: Date.now() - t };
    },
    cleanup: () => rmSync(dir, { recursive: true, force: true }),
  };
  return api;
}

export function harness() {
  let pass = 0, fail = 0;
  return {
    test(name, fn) {
      const repo = makeRepo();
      try { fn(repo); console.log(`PASS ${name}`); pass++; } catch (e) { console.log(`FAIL ${name}\n       ${e.message}`); fail++; } finally { repo.cleanup(); }
    },
    eq(a, b, m = '') { if (JSON.stringify(a) !== JSON.stringify(b)) throw new Error(`${m} expected ${JSON.stringify(b)}, got ${JSON.stringify(a)}`); },
    ok(c, m) { if (!c) throw new Error(m); },
    done() { console.log(`\n${pass}/${pass + fail} passed${fail ? ` — ${fail} FAILED` : ''}`); process.exit(fail ? 1 : 0); },
  };
}
