# AMIS v2 – First-time setup on Windows (VS Code + Claude Code)

Do these once, in order. Commands are for PowerShell.

## 1. Clean the project folder
The folder `C:\Users\DELL\Desktop\AMIS-GRADEBOOK-NEW-V2` must be empty before the Laravel app is created.
Earlier draft files (CLAUDE.md, docs\PRD.md, docs\PLAN.md, docs\AI-CODING-GUIDE.md, .claude\, .gitignore)
are replaced by this kit, so delete them:
```
cd C:\Users\DELL\Desktop\AMIS-GRADEBOOK-NEW-V2
Get-ChildItem -Force   # check: only those draft files should be here
Remove-Item CLAUDE.md, .gitignore -ErrorAction SilentlyContinue
Remove-Item docs, .claude -Recurse -ErrorAction SilentlyContinue
```

## 2. Create the Laravel app (React starter kit: Inertia + React + TypeScript + shadcn/ui + Tailwind)
```
cd C:\Users\DELL\Desktop\AMIS-GRADEBOOK-NEW-V2
composer create-project laravel/react-starter-kit .
npm install
npm run build
```
If `create-project` complains, install the Laravel installer and use it instead:
`composer global require laravel/installer` then `laravel new amis-v2` (choose React, Pest) and use the new
`amis-v2` folder as the project from now on.

## 3. Copy this kit into the project
Unzip `amis-v2-kit.zip` and copy its contents (CLAUDE.md, SETUP.md, docs\, .claude\) into the project
folder. Merge with what the starter kit created; replace if asked about CLAUDE.md.
Then add these lines to the project's `.gitignore`:
```
CLAUDE.local.md
.claude/settings.local.json
*.sql
!docs/legacy/v1_schema_structure_only.sql
```

## 4. Database (MariaDB, matching live 10.11)
Create a database and an app user in MariaDB (HeidiSQL, DBeaver or the mysql client), with your own password:
```sql
CREATE DATABASE amis_v2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'amis_app'@'localhost' IDENTIFIED BY 'choose-a-long-password';
GRANT ALL PRIVILEGES ON amis_v2.* TO 'amis_app'@'localhost';
CREATE DATABASE amis_v2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON amis_v2_test.* TO 'amis_app'@'localhost';
```
Edit `.env` yourself (Claude is not allowed to read it):
```
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3307        # the port your MariaDB listens on
DB_DATABASE=amis_v2
DB_USERNAME=amis_app
DB_PASSWORD=your-password
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
APP_TIMEZONE=UTC
```
Then: `php artisan migrate` and `composer run dev`, and open the URL it prints.

## 5. Git
```
git init
git add .
git commit -m "Start AMIS v2 from Laravel React starter kit"
```
Create a **private** GitHub repository (for example `amis-v2`) and push to it.

## 6. Laravel Boost (Laravel's official AI helper)
```
composer require laravel/boost --dev
php artisan boost:install
```
Choose Claude Code when asked. If Boost rewrites CLAUDE.md, keep our project sections (stack, rules,
security) at the top and Boost's Laravel guidelines below.

## 7. Claude Code plugins (inside VS Code)
Open the project: `code .`, open the Claude Code panel (Spark icon), then type:
```
/plugin marketplace add anthropics/claude-plugins-official
/plugin install superpowers@claude-plugins-official
/plugin install frontend-design@claude-plugins-official
```
Choose **project** scope when asked. In the VS Code panel you can also type `/plugins` and use the
Plugins tab. If superpowers is not found:
```
/plugin marketplace add obra/superpowers-marketplace
/plugin install superpowers@superpowers-marketplace
```
Then `/reload-plugins` (or restart VS Code) and check with `/context` that they loaded.
Don't install more than you use; each plugin costs context in every session.

## 8. First session with Claude Code
```
/clear
Read CLAUDE.md, docs/01-prd.md, docs/02-design.md and docs/03-plan.md.
Then do task 0.4 in docs/03-plan.md. Use plan mode first.
```
Read docs/04-ai-coding-guide.md once; it explains the daily routine.
