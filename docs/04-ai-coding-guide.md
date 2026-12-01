# How to Code AMIS v2 with Claude Code in VS Code

Research findings (December 2026), turned into a working method for this project. Sources are listed at the end.
Where a source is a blog rather than official docs, it says so.

## 1. The core idea
Official Anthropic guidance boils down to one constraint: **the context window fills up fast and quality
drops as it fills**. Almost every good practice is a way to keep Claude's context small, focused and
checkable. The official best-practices page groups failures into four kinds, and each has a fix:

| Failure | Fix |
|---|---|
| Claude built the wrong thing | Tell it what it can't see: PRD, design, exact task, examples |
| Claude said "done" when it wasn't | Give it a check it can run: tests, linter, type check, screenshot |
| Claude broke a must-never rule | Enforce it with hooks and deny rules, not just words |
| Claude was right but cost too much | Change defaults: `/clear`, smaller context, cheaper model for easy work |

## 2. The workflow: spec → plan → tasks → code → verify
This is the spec-driven approach used by GitHub Spec Kit, JetBrains Junie and Anthropic's own docs.

1. **PRD** (`docs/01-prd.md`): what and why, users, acceptance criteria. Done.
2. **Design** (`docs/02-design.md`): how: data model, architecture, security. Draft done.
3. **Plan** (`docs/03-plan.md`): phases and small tasks with exit criteria. Draft done.
4. **Per task**, in a fresh session:
   - `/clear` then: "Do task 1.2 in docs/03-plan.md. Read the PRD and design sections it needs first."
   - Switch to **plan mode** (Shift+Tab, or type `/plan` in the VS Code panel). Claude explores and writes a plan
     without editing. VS Code opens the plan as a Markdown document where you can comment inline.
   - Approve or correct the plan. Then let it implement.
   - Ask for **evidence**, not claims: "Run the tests for this task and show me the output."
   - Run the `code-reviewer` agent on the diff ("use the code-reviewer agent"), fix, commit.
5. **Review gate** between every step. The most common failure of spec-driven work is treating the spec as
   paperwork: when reality changes, update the doc in the same commit.

A useful official trick when a feature is unclear: "Interview me until you could write the spec, then
write it to docs/specs/<feature>.md." Then start a new session to build from that spec.

## 3. The pieces of Claude Code and how this project uses them
| Piece | What it is | In this project |
|---|---|---|
| **CLAUDE.md** | Instructions loaded every session | Root `CLAUDE.md`: stack, commands, rules. Keep under ~200 lines |
| **CLAUDE.local.md** | Your private notes, gitignored | Optional, for personal preferences |
| **`.claude/rules/`** | Rules loaded only for matching paths | `frontend.md` (TS/TSX), `backend.md` (PHP) |
| **Path pointers** | CLAUDE.md names a file (`docs/01-prd.md`) and Claude reads it only when the task needs it; `@file` imports would load it in full every session, so we avoid them | PRD, design and plan are pointers, not imports |
| **Skills** | `.claude/skills/<name>/SKILL.md`, loaded only when relevant; callable as `/name` | `new-module`, `legacy-import` |
| **Subagents** | `.claude/agents/<name>.md`, own context window, limited tools | `code-reviewer`, `security-auditor`, `test-writer` |
| **Hooks** | Scripts that always run at set points (before/after a tool) | `guard.mjs` blocks secrets and destructive commands; `format.mjs` runs Pint/Prettier |
| **Permissions** | allow / ask / deny rules in `.claude/settings.json` | Tests and lint allowed; installs and pushes ask; `.env` and wipes denied |
| **MCP servers** | Extra tools for Claude | Laravel Boost (docs search, DB schema, logs, tinker) |
| **Plugins** | Bundles of skills, agents, hooks from a marketplace | Superpowers, frontend-design, others (section 6) |
| **Checkpoints** | Rewind Claude's edits (`/rewind`) | Safety net; does NOT undo shell commands, so commit often |

Key facts from the docs:
- CLAUDE.md is guidance (followed most of the time); **hooks and deny rules are guaranteed**. Put
  must-never rules in hooks too. Our `guard.mjs` duplicates the critical deny rules because
  community reports say deny rules have had gaps in some versions.
- Subagents only load the tools you list; a read-only reviewer can't break anything. Use `model: haiku`
  or `sonnet` for simple jobs to save tokens.
- Unknown frontmatter fields are silently ignored, so spell them exactly.
- `/init` writes a starter CLAUDE.md; `/doctor` suggests cuts; `/context` shows what fills the context.

## 4. Laravel-specific: Laravel Boost
Laravel's official AI package. Install in the app: `composer require laravel/boost --dev` then
`php artisan boost:install`. It adds:
- Version-correct Laravel guidelines for Claude (it writes into CLAUDE.md; keep our project section),
- An MCP server so Claude can search the Laravel docs for your exact versions, read the DB schema,
  read logs and run tinker,
- On-demand skills for Laravel patterns.
If Claude Code doesn't detect it, run: `claude mcp add laravel-boost -- php artisan boost:mcp`.
Custom project guidelines can go in `.ai/guidelines/*.blade.php` and are merged on `boost:install`.

## 5. Saving tokens (and money)
1. `/clear` between unrelated tasks. One task per session.
2. Keep CLAUDE.md short; move long procedures into skills (they cost almost nothing until used).
3. Don't install every plugin you find. Each enabled plugin and MCP server adds to every session.
   Check with `/context`; disable what you don't use.
4. Use subagents for exploration ("use a subagent to find where X is handled"); only the summary
   comes back to your main session.
5. `/compact Focus on <current task>` when a session gets long, before quality drops.
6. Pick the model and effort for the job: a strong model for planning and hard bugs, a cheaper one for
   routine edits and tests (`/model`, `/effort`).
7. Be specific: file names, the symptom, what "done" means. Vague prompts cause long explorations.
8. If you correct Claude twice on the same thing, stop: `/clear` and write a better prompt.
9. Don't use ALL CAPS or "IMPORTANT" everywhere; the docs say it doesn't help.

## 6. Plugins to install (in VS Code)
In the Claude Code panel type `/plugins` (VS Code) or `/plugin` (terminal).
- If the Marketplaces tab is empty: `/plugin marketplace add anthropics/claude-plugins-official`
- Then install, choosing **project** scope so the team shares them:
  - `superpowers` (brainstorming, writing-plans, executing-plans, TDD, systematic debugging, verification)
  - `frontend-design` (Anthropic; better-looking UI)
- Optional, only if you'll use them: a design/accessibility review plugin, a security-review plugin.
- If `superpowers` isn't in the official marketplace on your version:
  `/plugin marketplace add obra/superpowers-marketplace` then `/plugin install superpowers@superpowers-marketplace`
Plugins run code with your user rights: install only from marketplaces you trust.

## 7. Security: keeping the site and your PC safe
### 7.1 The app (OWASP Top 10 for a Laravel school system)
See `docs/05-security-checklist.md`. The non-negotiables are already in CLAUDE.md and `backend.md`.
### 7.2 AI-specific risks
- **Prompt injection**: OWASP ranks it the #1 LLM risk for 2026. Text inside a web page, a GitHub issue,
  a PDF or a package README can contain instructions. Our CLAUDE.md tells Claude to treat that as data,
  and hooks block the dangerous actions anyway. Don't paste untrusted text and say "do what it says".
- **Slopsquatting**: AI tools invent package names; attackers register them with malware. Our hook
  asks before any `composer require` / `npm install`. Check the package on packagist.org / npmjs.com
  (age, downloads, maintainer) before approving. Commit `composer.lock` and `package-lock.json`.
- **Secrets**: never paste passwords or keys into chat. `.env` is denied to Claude by settings + hook.
- **Real data**: develop with factories/fake data. Real student data only on the production server
  and during the final migration.
- **Review**: AI code looks confident. Every diff gets the `code-reviewer` agent; every phase gets
  the `security-auditor` agent before merge.
- **Permission mode**: stay in the default mode in VS Code. Never use bypass mode on your real PC.

## 8. Daily routine
1. `git pull`, open VS Code, open the Claude Code panel.
2. `/clear`. "Do task X.Y in docs/03-plan.md." Plan mode → review → implement.
3. "Run the tests for this and show me the output." Then "use the code-reviewer agent".
4. Commit (small). Tick the task. Push at the end of the day (CI runs).
5. Once per phase: "use the security-auditor agent on app/Modules/<Module>".

## Sources
Official:
- Claude Code best practices: https://code.claude.com/docs/en/best-practices
- Memory / CLAUDE.md: https://code.claude.com/docs/en/memory
- Skills: https://code.claude.com/docs/en/skills
- Subagents: https://code.claude.com/docs/en/sub-agents
- Hooks: https://code.claude.com/docs/en/hooks and https://code.claude.com/docs/en/hooks-guide
- Plugins: https://code.claude.com/docs/en/plugins and https://code.claude.com/docs/en/discover-plugins
- Security and settings: https://code.claude.com/docs/en/security and https://code.claude.com/docs/en/settings
- VS Code extension: https://code.claude.com/docs/en/vs-code
- Anthropic team tips: https://support.claude.com/en/articles/14554000-claude-code-power-user-tips
- Laravel Boost: https://laravel.com/docs/12.x/boost
- OWASP Laravel Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html
- OWASP Top 10 for Agentic Applications: https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/
- GitHub Spec Kit: https://github.blog/ai-and-ml/generative-ai/spec-driven-development-with-ai-get-started-with-a-new-open-source-toolkit
Community / vendor (useful, not authoritative):
- Microsoft Learn on spec-driven development: https://learn.microsoft.com/en-us/training/modules/spec-driven-development-github-spec-kit-enterprise-developers/2-review-spec-driven-development-approach
- Token saving: https://claude.com/blog/maximizing-the-value-of-your-claude-code-sessions , https://composio.dev/blog/ways-to-cut-token-consumption-in-claude-code
- Deny-rule reliability report: https://github.com/anthropics/claude-code/issues/6699
- Slopsquatting: https://www.kaspersky.com/blog/ai-slopsquatting-supply-chain-risk/53327/ , https://www.techtarget.com/it-strategy/feature/Slopsquatting-explained-When-AI-code-turns-malicious
- Laravel production security checklist: https://dev.to/deploynix/a-laravel-developers-production-security-checklist-2026-edition-406c
