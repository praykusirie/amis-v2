// Shared helpers for the Stop and pre-push hooks: run a command with a hard timeout, git status, config overrides.
import { spawn, spawnSync, execFileSync } from 'node:child_process';
import { readFileSync, existsSync } from 'node:fs';
import { createHash } from 'node:crypto';

export const win = process.platform === 'win32';

/** Run a command, capture output, kill the whole process tree after timeoutMs. Never rejects. */
export function run(bin, args, { timeoutMs = 240000, cwd = process.cwd() } = {}) {
  return new Promise((resolve) => {
    let out = '';
    let timedOut = false;
    let child;
    try {
      child = win && bin === 'npm'
        ? spawn(`npm ${args.join(' ')}`, { cwd, shell: true, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] }) // npm is npm.cmd on Windows; args here are constant
        : spawn(bin, args, { cwd, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] }); // no stdin: tools must never wait on it
    } catch (e) {
      resolve({ code: 127, out: String(e), timedOut: false });
      return;
    }
    const timer = setTimeout(() => {
      timedOut = true;
      if (win) spawnSync('taskkill', ['/pid', String(child.pid), '/T', '/F'], { stdio: 'ignore' });
      else child.kill('SIGKILL');
    }, timeoutMs);
    child.stdout?.on('data', (d) => { out += d; });
    child.stderr?.on('data', (d) => { out += d; });
    child.on('error', (e) => { clearTimeout(timer); resolve({ code: 127, out: out + String(e), timedOut }); });
    child.on('close', (code) => { clearTimeout(timer); resolve({ code: timedOut ? 124 : code ?? 1, out, timedOut }); });
  });
}

export const tail = (text, n = 40) => text.trim().split('\n').slice(-n).join('\n');

/** Paths that are modified, staged or untracked (every file, not just directories). Null if not a git repo. */
export function dirtyFiles(cwd = process.cwd()) {
  let raw;
  try {
    raw = execFileSync('git', ['status', '--porcelain=v1', '-z', '--untracked-files=all'], { cwd, encoding: 'utf8' });
  } catch { return null; }
  const parts = raw.split('\0').filter(Boolean);
  const files = [];
  for (let i = 0; i < parts.length; i++) {
    const status = parts[i].slice(0, 2);
    files.push(parts[i].slice(3));
    if (status[0] === 'R' || status[0] === 'C') i++; // next entry is the old path
  }
  return files.map((f) => f.replace(/\\/g, '/'));
}

export const isIgnoredDir = (f) => /^(vendor|node_modules|public|storage|bootstrap\/cache)\//.test(f);

/** Hash of the dirty files' current contents: changes whenever the agent edits any of them. */
export function contentHash(files, cwd = process.cwd()) {
  const h = createHash('sha1');
  for (const f of [...files].sort()) {
    h.update(f + '\0');
    try { h.update(readFileSync(`${cwd}/${f}`)); } catch { h.update('<missing>'); }
  }
  return h.digest('hex');
}

/** Test-only: `--override=<json file>` replaces entries of the command table. Hooks never get this argument in settings.json. */
export function loadOverride(argv = process.argv) {
  const a = argv.find((x) => x.startsWith('--override='));
  if (!a) return {};
  const file = a.slice('--override='.length);
  return existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : {};
}

export const argValue = (name, argv = process.argv) => argv.find((x) => x.startsWith(`--${name}=`))?.slice(name.length + 3);
