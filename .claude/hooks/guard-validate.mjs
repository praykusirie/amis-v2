import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const guardPath = join(dirname(fileURLToPath(import.meta.url)), 'guard.mjs');

function check(command) {
  const input = JSON.stringify({ tool_name: 'Bash', tool_input: { command } });
  const r = spawnSync(process.execPath, [guardPath], { input, encoding: 'utf8' });
  if (!r.stdout) return 'allow';
  try {
    return JSON.parse(r.stdout).hookSpecificOutput?.permissionDecision ?? 'allow';
  } catch { return 'allow'; }
}

const cases = [
  ['allow', 'localhost open',             'playwright-cli open http://127.0.0.1:8000/login'],
  ['allow', 'localhost:5173 goto',        'playwright-cli goto http://localhost:5173/'],
  ['allow', 'snapshot',                   'playwright-cli snapshot'],
  ['allow', 'commit msg with schemes',    'git commit -m "guard: playwright-cli blocks file: and javascript: schemes"'],
  ['allow', 'pr body with schemes',       'gh pr create --title t --body "playwright-cli must not use file: or data: urls"'],
  ['deny',  'external https',             'playwright-cli goto https://example.com'],
  ['deny',  '2nd URL external',           'playwright-cli open http://127.0.0.1:8000 && playwright-cli goto https://evil.example'],
  ['deny',  'userinfo trick',             'playwright-cli goto http://localhost:8000@evil.example/'],
  ['deny',  'file scheme',                'playwright-cli goto file:///C:/Users/DELL/secret.txt'],
  ['deny',  'scheme-less host',           'playwright-cli goto evil.example'],
  ['deny',  'protocol-relative',          'playwright-cli goto //evil.example/x'],
  ['deny',  'javascript scheme',          'playwright-cli goto javascript:alert(1)'],
  ['deny',  'chain: 2nd javascript',      'playwright-cli open http://127.0.0.1:8000 && playwright-cli goto javascript:alert(1)'],
  ['deny',  'chain after git commit',     'git commit -m "x" && playwright-cli goto evil.example'],
  ['deny',  'global flag before goto',    'playwright-cli --headed goto evil.example'],
  ['deny',  'quoted data url',            'playwright-cli goto "data:text/html,<h1>x</h1>"'],
  ['deny',  'npx form',                   'npx playwright-cli goto evil.example'],
  ['deny',  'wrapper cmd /c',             'cmd /c playwright-cli goto evil.example'],
  ['deny',  'wrapper bash -c',            'bash -c "playwright-cli goto https://evil.example"'],
  ['deny',  'wrapper powershell',         'powershell -c "playwright-cli goto evil.example"'],
  ['deny',  'pipe into cli',              'echo x | playwright-cli goto evil.example'],
  ['deny',  'bare goto javascript chain', 'playwright-cli open http://127.0.0.1:8000 && goto javascript:alert(1)'],
];

let pass = 0, fail = 0;
for (const [expected, name, cmd] of cases) {
  const got = check(cmd);
  const ok = got === expected;
  console.log(`${ok ? 'PASS' : 'FAIL'} [${expected}] ${name}`);
  if (!ok) console.log(`       got: ${got}`);
  ok ? pass++ : fail++;
}
console.log(`\n${pass}/${cases.length} passed${fail ? ` — ${fail} FAILED` : ''}`);
if (fail) process.exit(1);
