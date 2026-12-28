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
  // direct Playwright (the upstream skill header used to pre-approve "npx playwright:*")
  ['deny',  'npx playwright screenshot',  'npx playwright screenshot https://evil.example out.png'],
  ['deny',  'npx playwright open',        'npx playwright open https://evil.example'],
  ['deny',  'npx playwright codegen',     'npx playwright codegen https://evil.example'],
  ['deny',  'npx --no-install playwright','npx --no-install playwright open https://evil.example'],
  ['deny',  'npx playwright test',        'npx playwright test'],
  ['deny',  'npx playwright install',     'npx playwright install'],
  ['deny',  'npx playwright cli fallback','npx playwright cli goto https://evil.example'],
  ['deny',  'chain after git commit (npx)','git commit -m x && npx playwright open evil.example'],
  ['deny',  'pnpm dlx playwright',        'pnpm dlx playwright open evil.example'],
  ['deny',  'capitalised verb',           'playwright-cli GOTO evil.example'],
  ['allow', 'npx playwright-cli localhost','npx playwright-cli goto http://127.0.0.1:8000/'],
  ['allow', 'commit msg naming npx playwright','git commit -m "docs: do not use npx playwright directly"'],
  ['allow', 'plain npx vite',             'npx vite build'],
  ['allow', 'echo mentioning npx playwright','echo "see the note about npx playwright in the README"'],
  ['allow', 'grep for npx playwright',    'grep -rn "npx playwright" docs'],
  ['deny',  'wrapper cmd /c npx playwright','cmd /c npx playwright open evil.example'],
  ['deny',  'wrapper bash -c npx playwright','bash -c "npx playwright open https://evil.example"'],
  ['deny',  'env assignment before npx',  'CI=1 npx playwright screenshot https://evil.example o.png'],
  // redirect stripping in nav args
  ['allow', 'open --help 2>&1',           'playwright-cli open --help 2>&1'],
  ['allow', 'goto localhost 2>&1',        'playwright-cli goto http://127.0.0.1:8000/login 2>&1'],
  ['allow', 'snapshot > out.txt',         'playwright-cli snapshot > out.txt'],
  ['deny',  'goto external 2>&1',         'playwright-cli goto https://example.com 2>&1'],
  ['deny',  'goto 2>&1 evil.example',     'playwright-cli goto 2>&1 evil.example'],
  ['deny',  'goto > out.txt evil',        'playwright-cli goto > out.txt evil.example'],
  ['deny',  'goto 2>>log evil',           'playwright-cli goto 2>>log evil.example'],
  ['deny',  'goto < file evil',           'playwright-cli goto < file evil.example'],
];

let pass = 0, fail = 0;
for (const [expected, name, cmd] of cases) {
  const got = check(cmd);
  const ok = got === expected;
  console.log(`${ok ? 'PASS' : 'FAIL'} [${expected}] ${name}`);
  if (!ok) console.log(`       got: ${got}`);
  ok ? pass++ : fail++;
}
// ---- every shell tool and input shape gets the same decision (Bash command, fastsh run/run_batch/session, and a renamed future field) ----
const run = (input) => {
  const r = spawnSync(process.execPath, [guardPath], { input: typeof input === 'string' ? input : JSON.stringify(input), encoding: 'utf8' });
  if (!r.stdout) return 'allow';
  try { return JSON.parse(r.stdout).hookSpecificOutput?.permissionDecision ?? 'allow'; } catch { return 'allow'; }
};
const shapes = {
  'Bash command': (c) => ({ tool_name: 'Bash', tool_input: { command: c } }),
  'PowerShell command': (c) => ({ tool_name: 'PowerShell', tool_input: { command: c, description: 'check', timeout: 1000 } }),
  'fastsh run cmd': (c) => ({ tool_name: 'mcp__fastsh__run', tool_input: { cmd: c, cwd: 'C:/proj' } }),
  'fastsh run_batch cmds[]': (c) => ({ tool_name: 'mcp__fastsh__run_batch', tool_input: { cwd: 'C:/proj', cmds: ['ls', c] } }),
  'fastsh run_batch jobs[].cmd': (c) => ({ tool_name: 'mcp__fastsh__run_batch', tool_input: { jobs: [{ id: 'a', cmd: c }] } }),
  'fastsh session input': (c) => ({ tool_name: 'mcp__fastsh__session', tool_input: { action: 'write', id: 's1', input: `${c}\n` } }),
  'renamed field (recursive)': (c) => ({ tool_name: 'mcp__fastsh__future', tool_input: { script: { lines: ['x', { text: c }] } } }),
};
const shellCases = [
  ['deny', 'force push', 'git push --force origin task/x'],
  ['deny', 'force push -f', 'git push -f origin task/x'],
  ['deny', 'push to master', 'git push origin master'],
  ['deny', 'push to main', 'git push origin main'],
  ['deny', 'push HEAD:master', 'git push origin HEAD:master'],
  ['deny', 'gh pr merge', 'gh pr merge 12 --squash'],
  ['deny', 'gh pr review approve', 'gh pr review 12 --approve'],
  ['deny', 'migrate:fresh', 'php artisan migrate:fresh --seed'],
  ['deny', 'db:wipe', 'php artisan db:wipe'],
  ['deny', 'DROP DATABASE', 'mysql -e "DROP DATABASE amis_v2"'],
  ['deny', 'rm -rf', 'rm -rf storage/app'],
  ['deny', '.env read', 'cat .env'],
  ['deny', '.env.real read', 'type .env.real'],
  ['deny', 'real DB: --database=amis_v2_real', 'php artisan migrate --database=amis_v2_real'],
  ['deny', 'real DB: --database amis_legacy', 'php artisan db:show --database amis_legacy'],
  ['deny', 'real DB: DB_DATABASE=amis_legacy', 'DB_DATABASE=amis_legacy php artisan tinker'],
  ['deny', 'real DB: mysql client', 'mysql -u root -e "select 1 from amis_v2_real.students"'],
  ['deny', 'real DB: mysqldump', 'mysqldump amis_legacy > out.sql'],
  ['deny', 'real DB: --env=real', 'php artisan migrate --env=real'],
  ['deny', 'real DB: APP_ENV=real', 'APP_ENV=real php artisan about'],
  ['deny', 'PowerShell Remove-Item -Recurse', 'Remove-Item storage/app -Recurse -Force'],
  ['deny', 'PowerShell $env:DB_DATABASE real', "$env:DB_DATABASE='amis_legacy'; php artisan tinker"],
  ['deny', 'PowerShell $env:APP_ENV real', "$env:APP_ENV='real'; php artisan about"],
  ['deny', 'real DB after a commit in a chain', 'git commit -m "x" && php artisan migrate --database=amis_v2_real'],
  ['allow', 'commit message names amis_v2_real', 'git commit -m "docs: never query amis_v2_real or amis_legacy; mysql is off limits"'],
  ['allow', 'commit message with a semicolon and flag text', 'git commit -m "note: run mysql; then --database=amis_legacy is forbidden"'],
  ['allow', 'PR body names the real databases', 'gh pr create --title "Guard" --body "Blocks --database=amis_v2_real and --env=real; mysql amis_legacy is denied"'],
  ['allow', 'echo into docs', 'echo "the real db is amis_v2_real" >> docs/notes.txt'],
  ['allow', 'printf into docs', 'printf "%s" "DB_DATABASE=amis_legacy is forbidden" > docs/x.txt'],
  ['allow', 'push a task branch', 'git push origin task/x'],
  ['allow', 'db:show on the fake db', 'php artisan db:show'],
  ['allow', 'plain listing', 'ls -la'],
  ['allow', 'PowerShell listing', 'git status; Get-ChildItem docs'],
  ['allow', 'PowerShell Write-Output naming a real db', 'Write-Output "amis_v2_real is off limits"'],
];
let shapeTotal = 0;
for (const [expected, name, cmd] of shellCases) {
  for (const [shape, make] of Object.entries(shapes)) {
    const got = run(make(cmd));
    const ok = got === expected;
    shapeTotal++;
    console.log(`${ok ? 'PASS' : 'FAIL'} [${expected}] ${name} (${shape})`);
    if (!ok) { console.log(`       got: ${got}`); fail++; } else pass++;
  }
}
const extra = (name, ok, detail = '') => { shapeTotal++; console.log(`${ok ? 'PASS' : 'FAIL'} ${name}`); if (!ok) { console.log(`       ${detail}`); fail++; } else pass++; };
// self-check 1: a blocked command is denied under every shape (not just by the Bash path)
for (const [expected, name, cmd] of shellCases.filter((c) => c[0] === 'deny')) extra(`self-check: "${name}" is denied by all ${Object.keys(shapes).length} shapes`, Object.values(shapes).every((m) => run(m(cmd)) === 'deny'));
// self-check 2: the harmless JSON for a push to master is denied for fastsh (only fed to the hook, never run)
extra('self-check: fastsh git push origin master is denied', run({ tool_name: 'mcp__fastsh__run', tool_input: { cmd: 'git push origin master' } }) === 'deny');
// self-check 3: nothing to check, or unreadable input, is allowed exactly as the Bash path allows it
extra('fastsh call without any string content is allowed', run({ tool_name: 'mcp__fastsh__session', tool_input: { action: 'list' , n: 3 } }) === 'allow');
extra('fastsh call with no tool_input is allowed', run({ tool_name: 'mcp__fastsh__run' }) === 'allow');
extra('unparsable input is allowed (same as the Bash path)', run('not json {') === 'allow');
extra('a deny in a later value wins over an ask in an earlier value', run({ tool_name: 'mcp__fastsh__run_batch', tool_input: { cmds: ['git push origin feature', 'git push --force origin task/x'] } }) === 'deny');
extra('an ask stays an ask for fastsh: push to an unlisted branch', run({ tool_name: 'mcp__fastsh__run', tool_input: { cmd: 'git push origin feature' } }) === 'ask');
extra('non-shell tool names with a command field are not inspected (Read)', run({ tool_name: 'Read', tool_input: { command: 'git push origin master', file_path: 'docs/a.md' } }) === 'allow');
extra('secret file path is still blocked for Read', run({ tool_name: 'Read', tool_input: { file_path: 'C:/proj/.env' } }) === 'deny');
console.log(`\n${pass}/${cases.length + shapeTotal} passed${fail ? ` — ${fail} FAILED` : ''}`);
if (fail) process.exit(1);
