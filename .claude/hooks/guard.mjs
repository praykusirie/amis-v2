// PreToolUse guard: blocks secrets access and dangerous commands, asks before risky ones.
// Reads the hook JSON from stdin. Prints a JSON decision. Never prints file contents.
import { readFileSync } from 'node:fs';

let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch { process.exit(0); }
const tool = input.tool_name || '';
const ti = input.tool_input || {};

function decide(decision, reason) {
  process.stdout.write(JSON.stringify({
    hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: decision, permissionDecisionReason: reason },
  }));
  process.exit(0);
}

const path = String(ti.file_path || ti.path || '').replace(/\\/g, '/');
const secretFile = /(^|\/)\.env(\.(?!example$)[^/]*)?$|(^|\/)(id_rsa|id_ed25519)[^/]*$|\.(pem|key|p12|pfx)$|(^|\/)auth\.json$/i;
const dumpFile = /\.(sql|sql\.gz|dump)$/i;

if (['Read', 'Edit', 'Write', 'MultiEdit'].includes(tool) && path) {
  if (secretFile.test(path)) decide('deny', 'Secrets files (.env, keys, auth.json) are off limits. Use .env.example.');
  if (dumpFile.test(path) && !/docs\/legacy\/v1_schema_structure_only\.sql$/.test(path)) {
    decide('ask', 'Database dumps can contain student data. Confirm this file has no personal data.');
  }
  if (/(^|\/)\.github\/workflows\//.test(path)) {
    decide('ask', 'CI workflow change: confirm it does not skip, weaken or remove a check.');
  }
}

if (tool === 'Bash') {
  const cmd = String(ti.command || '');
  const deny = [
    [/\.env(?!\.example)\b/, 'Commands touching .env are blocked. Ask the human to change secrets.'],
    [/\b(migrate:fresh|migrate:reset|db:wipe)\b/, 'Destructive database commands are blocked.'],
    [/\bDROP\s+(DATABASE|TABLE)\b|\bTRUNCATE\s+TABLE\b/i, 'Destructive SQL is blocked.'],
    [/\brm\s+-[a-z]*r[a-z]*f|\brm\s+-[a-z]*f[a-z]*r|Remove-Item\b.*-Recurse/i, 'Recursive deletes are blocked.'],
    [/\bgit\s+(reset\s+--hard|push\s+(-f|--force)|clean\s+-[a-z]*f)/, 'History-destroying git commands are blocked.'],
    [/\bcurl\b[^|]*\|\s*(sh|bash|php|node)|\biwr\b.*\|\s*iex/i, 'Piping downloads into a shell is blocked.'],
    [/\bgh\s+(secret|variable|auth\s+token|repo\s+delete)\b/, 'GitHub secrets, tokens and repo deletion are off limits.'],
    [/\bgh\s+(repo\s+(edit|archive|rename)|gist)\b/, 'Changing repo visibility/settings or creating gists is off limits.'],
    [/\bgit\s+add\s+(.*\s)?(-f|--force)\b/, 'Force-adding ignored files is blocked (they may hold secrets or dumps).'],
  ];
  for (const [re, reason] of deny) if (re.test(cmd)) decide('deny', reason);
  if (/\b(composer\s+(require|update)|npm\s+(install|i)\s+\S|npx\s+\S+@)/.test(cmd)) {
    decide('ask', 'New or updated dependency: confirm the package is real, maintained and needed (slopsquatting check).');
  }
  if (/\bgit\s+push\b/.test(cmd)) {
    if (/(\s|:|refs\/heads\/)(master|main)(\s|$)/.test(cmd)) decide('deny', 'Claude never pushes to master/main. Push a task/ branch and open a PR; the human merges.');
    if (/^\s*git\s+push\s+(-u\s+)?origin\s+task\/[\w.-]+\s*$/.test(cmd)) process.exit(0);
    decide('ask', 'Push that is not "git push origin task/<name>". Confirm where it goes.');
  }
  if (/\bgh\s+pr\s+(merge|review)\b|\bgh\s+api\b.*\/merge\b/.test(cmd)) decide('deny', 'Only the human approves or merges pull requests.');

  // Direct Playwright (npx playwright ...): not needed, and not covered by the localhost-only browser config.
  // Deny it and use playwright-cli instead. The playwright-cli skill header pre-approves "npx playwright:*",
  // so this must be blocked here and not left to the permission lists.
  for (const seg of cmd.split(/&&|\|\||;|\||\n/)) {
    const s = seg.trim();
    if (/^(git\s+commit|gh\s+pr\s+(create|edit|comment))\b/.test(s)) continue;
    // Only when the runner is the command being executed (optionally behind env assignments or a shell wrapper),
    // so text in echo/grep/cat arguments that merely mentions "npx playwright" does not trip the guard.
    const lead = /^(?:(?:\w+=\S+|cmd(?:\.exe)?\s+\/[ck]|powershell(?:\.exe)?\s+(?:-\S+\s+)*-c(?:ommand)?|(?:ba|z)?sh\s+-\w*c|env|call|start|time|nohup)\s+["']?)*/i;
    const runnerSeg = s.replace(lead, '');
    if (/^(npx|bunx|pnpm\s+(dlx|exec)|yarn\s+dlx)\b[^\n&|;]*\bplaywright(?![-\w])/i.test(runnerSeg)) {
      decide('deny', 'Direct "npx playwright" is not allowed. Use playwright-cli (restricted to 127.0.0.1 and localhost).');
    }
  }

  // playwright-cli: enforce localhost-only URLs.
  // Checked per command segment so chained commands and wrappers (cmd /c, bash -c, npx, flags) are all covered.
  // Segments that are free-form text (commit messages, PR bodies) are skipped so mentioning a scheme does not trip the guard.
  const cmdHasPlaywrightCli = /\bplaywright-cli\b/.test(cmd);
  for (const seg of cmd.split(/&&|\|\||;|\|/)) {
    const s = seg.trim();
    if (/^(git\s+commit|gh\s+pr\s+(create|edit|comment))\b/.test(s)) continue;
    const segHasPlaywrightCli = /\bplaywright-cli\b/.test(s);
    // Also catch bare nav-verb segments (goto/open/tab-new without playwright-cli prefix) that
    // are chained after a playwright-cli invocation earlier in the same command.
    const isBareNavSeg = !segHasPlaywrightCli && cmdHasPlaywrightCli && /^(open|goto|tab-new)\s+\S/i.test(s);
    if (!segHasPlaywrightCli && !isBareNavSeg) continue;
    // 1. Dangerous schemes anywhere in the segment
    if (/(?:^|\s|=|["'])(file|javascript|data|blob|chrome|about):/i.test(s)) {
      decide('deny', 'playwright-cli: dangerous URL scheme (file:, javascript:, data:, blob:, chrome:, about:) is not allowed.');
    }
    if (!segHasPlaywrightCli) continue; // rules 2 and 3 require playwright-cli in this segment
    // 2. Every scheme:// URL must be http(s) on 127.0.0.1 or localhost, with no credentials
    for (const [match] of s.matchAll(/[a-zA-Z][a-zA-Z0-9+\-.]*:\/\/[^\s"'`]+/g)) {
      let parsed;
      try { parsed = new URL(match); } catch { decide('deny', 'playwright-cli: unparseable URL.'); }
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') decide('deny', 'playwright-cli: only http/https URLs are allowed.');
      if (parsed.username || parsed.password) decide('deny', 'playwright-cli: URLs with embedded credentials are not allowed.');
      if (parsed.hostname !== '127.0.0.1' && parsed.hostname !== 'localhost') {
        decide('deny', 'playwright-cli: URLs are restricted to 127.0.0.1 and localhost (got: ' + parsed.hostname + ').');
      }
    }
    // 3. For open/goto/tab-new, every non-flag argument must be a localhost URL
    const nm = s.match(/\bplaywright-cli\b((?:\s+-\S+)*)\s+(open|goto|tab-new)\s+(.+)/i);
    if (nm) {
      const navArgs = nm[3]
        .replace(/(^|\s)\d*>&\d+(?=\s|$)/g, ' ')
        .replace(/(^|\s)\d*(?:>>?|<)\s*\S+/g, ' ');
      for (const arg of navArgs.trim().split(/\s+/)) {
        if (!arg || arg.startsWith('-')) continue;
        if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?(\/\S*)?$/.test(arg.replace(/^["']|["']$/g, ''))) {
          decide('deny', 'playwright-cli: navigation target must be http(s)://127.0.0.1 or localhost (got: ' + arg + ').');
        }
      }
    }
  }

  // Block direct use of the upstream Playwright library (npx playwright / pnpm dlx playwright).
  // Only playwright-cli (the approved agent browser tool) may be used for navigation.
  // Skips git-commit, gh-pr-create, and read-only/print commands that mention playwright as text.
  const directPwRe = /\bnpx\s+(?:--[a-z][a-z-]*\s+)*playwright\b(?![-/]|cli)|(?:pnpm|yarn)\s+dlx\s+playwright\b(?![-/]|cli)/i;
  if (directPwRe.test(cmd)) {
    for (const seg of cmd.split(/&&|\|\||;|\|/)) {
      const s = seg.trim();
      if (/^(git\s+commit|gh\s+pr\s+(create|edit|comment)|echo|printf|grep|cat|awk)\b/.test(s)) continue;
      if (directPwRe.test(s)) {
        decide('deny', 'Use playwright-cli (the approved browser tool), not npx playwright or pnpm dlx playwright directly.');
      }
    }
  }
}
process.exit(0);
