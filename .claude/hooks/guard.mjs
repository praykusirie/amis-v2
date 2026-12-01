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
}
process.exit(0);
