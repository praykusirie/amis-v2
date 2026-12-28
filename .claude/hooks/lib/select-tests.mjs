// Pure selection of the tests a push needs. No git, no disk: the caller passes the changed paths and an `exists` check.
// Anything this file does not recognise falls back to the FULL suite (fail safe).

export const MODULES = ['Assessment', 'Attendance', 'Core', 'Identity', 'Imports', 'Legacy', 'Reporting'];
export const MAX_MODULES = 3; // a branch touching more modules than this runs the full suite
// Modules whose tests also run when the key changes ('*' = everything). Approved by the owner 2026-12-28.
export const ALSO = { Assessment: ['Reporting', 'Attendance'], Reporting: ['Attendance'], Core: '*' };
// Always run for any PHP-affecting push (measured about 82 s, 103 tests).
export const CORE_SET = [
  'tests/Feature/Permissions/RouteSweepTest.php',
  'tests/Feature/Permissions/PermissionMatrixTest.php',
  'tests/Feature/AppShellTest.php',
  'tests/Feature/Security',
  'tests/Feature/Auth/AuthenticationTest.php',
  'tests/Feature/AppServiceProviderTest.php',
  'tests/Feature/FortifyConfigTest.php',
  'tests/Unit/TestDatabaseGuardTest.php',
  'tests/Unit/Identity',
];

const NONE = /^(docs|\.claude|\.github|\.githooks|public|storage)\/|\.(md|txt|png|jpe?g|svg|ico)$|^\.[\w.-]+$|^(LICENSE|README)/;
const JS = /^resources\/(js|css)\/|^(package(-lock)?\.json|vite\.config\.\w+|tsconfig[\w.]*\.json|eslint\.config\.\w+|\.?prettierrc[\w.]*|components\.json)$/;
const FULL = /^(database\/(migrations|seeders|factories)|bootstrap|config|routes|app\/Providers|lang)\/|^(composer\.(json|lock)|phpunit\.xml|artisan)$|^tests\/(Support|Fixtures)\/|^tests\/(TestCase|Pest)\.php$/;
const VIEW_MODULE = { reports: 'Reporting' };

/**
 * @param {string[]} paths changed paths (renames: pass old and new; deleted files: pass the old path)
 * @param {{ exists?: (p: string) => boolean, full?: boolean }} opts
 * @returns {{ mode: 'none'|'js'|'related'|'full', forced?: boolean, paths: string[], js: boolean, modules: string[], why: string[] }}
 */
export function selectTests(paths, { exists = () => true, full = false } = {}) {
  const full_ = (why, forced = false) => ({ mode: 'full', forced, paths: [], js: false, modules: [], why: [why] });
  if (full) return full_('forced full suite (PREPUSH_FULL=1 or --full)', true);

  const changed = new Set();
  const tests = new Set();
  const why = [];
  let js = false;
  let php = false;
  for (const raw of paths) {
    const p = raw.replace(/\\/g, '/');
    if (NONE.test(p) && !/^app\/|^tests\/|^database\/|^resources\/views\//.test(p)) continue;
    if (FULL.test(p)) return full_(`${p}: shared code, runs everything`);
    if (JS.test(p)) { js = true; continue; }
    let m;
    if ((m = /^app\/Modules\/(\w+)\//.exec(p))) {
      if (!MODULES.includes(m[1])) return full_(`${p}: unknown module`);
      changed.add(m[1]); php = true; continue;
    }
    if ((m = /^resources\/views\/(\w+)\//.exec(p)) && VIEW_MODULE[m[1]]) { changed.add(VIEW_MODULE[m[1]]); php = true; continue; }
    if (/^tests\/(Feature|Unit)\/.+\.php$/.test(p)) {
      php = true;
      if (exists(p)) { tests.add(p); continue; }
      const dir = /^(tests\/(?:Feature|Unit)\/\w+)\//.exec(p)?.[1]; // a deleted test: run its module folder
      if (!dir || !exists(dir)) return full_(`${p}: deleted test with no folder left`);
      tests.add(dir); continue;
    }
    return full_(`${p}: not recognised`);
  }

  if (!php) return { mode: js ? 'js' : 'none', paths: [], js, modules: [], why: [js ? 'only front-end files changed' : 'nothing the PHP suite can see changed'] };
  if (changed.size > MAX_MODULES) return full_(`${changed.size} modules changed (limit ${MAX_MODULES}): ${[...changed].sort().join(', ')}`);

  const run = new Set(changed);
  for (const m of changed) {
    const extra = ALSO[m];
    if (extra === '*') return full_(`${m} is foundational, runs everything`);
    for (const e of extra ?? []) if (!run.has(e)) { run.add(e); why.push(`${e} (also runs with ${m})`); }
  }
  for (const m of [...changed].sort()) why.unshift(`${m} (changed)`);
  const out = new Set(CORE_SET);
  for (const m of [...run].sort()) for (const d of [`tests/Feature/${m}`, `tests/Unit/${m}`]) if (exists(d)) out.add(d);
  for (const t of tests) out.add(t);
  // a path inside a directory that is already selected is redundant
  const list = [...out].filter((p) => ![...out].some((q) => q !== p && p.startsWith(`${q}/`))).sort();
  if (tests.size) why.push(`${tests.size} changed test file(s)`);
  why.push('core set');
  return { mode: 'related', paths: list, js, modules: [...run].sort(), why };
}

/**
 * What a push runs locally when selectTests says `full` and nobody forced it: the core set plus any changed test files that still exist.
 * The whole suite then runs in CI only (owner decision 2026-12-28; the full local run no longer fits the 900 s ceiling).
 */
export function coreAndChanged(paths, { exists = () => true } = {}) {
  const tests = paths.map((p) => p.replace(/\\/g, '/')).filter((p) => /^tests\/(Feature|Unit)\/.+\.php$/.test(p) && exists(p));
  const out = new Set([...CORE_SET, ...tests]);
  return [...out].filter((p) => ![...out].some((q) => q !== p && p.startsWith(`${q}/`))).sort();
}
