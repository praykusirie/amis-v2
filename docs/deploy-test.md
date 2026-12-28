# The test site: v2test.arushameru.sc.tz

This site holds **fake data only**. Never put real students, staff or marks in it, and never copy the old gradebook's database into it.

**Words used here**

- **cPanel**: the school's hosting control panel.
- **File Manager**: the cPanel tool that shows the files on the server.
- **The app folder**: `v2test`, in your **home folder** (`/home/CPUSER/v2test`). It holds the program, your private settings and the logs. It is **not** inside `public_html`, so nobody can open it from the internet.
- **The shortcut**: `public_html/v2test-web`. It is not a real folder but a pointer (a "symlink") to `v2test/public`, the only part visitors may see.
- **CPUSER**: your cPanel user name. Where you see `CPUSER`, type yours.

**Rules**

- Never send anyone a password, the `.env` file or a secret. Not by email, not in a chat.
- Change only the `v2test` folder, plus the two things this guide tells you to do in `public_html`: the shortcut `v2test-web`, and removing the old `v2test` folder there. The old gradebook is running on the same account.
- Never put `v2test`, or a copy of it, inside `public_html`. This server hands out ordinary files there to anyone, whatever password or protection file you add.
- Do the steps in order.

---

## Part 1. Set up once

### 1.1 Show hidden files (files whose name starts with a dot)

1. In cPanel, open **File Manager**.
   *You should see:* a list of folders on the left.
2. Click **Settings** (top right).
   *You should see:* a small window called Preferences.
3. Tick **Show Hidden Files (dotfiles)** and click **Save**.
   *You should see:* names that start with a dot now appear.

### 1.2 Make the app folder

1. In File Manager, click your home folder (`/home/CPUSER`) at the top of the left list.
   *You should see:* `public_html` among the folders.
2. Click **+ Folder**, type `v2test`, and click **Create New Folder**. Check the box says it will be created in `/home/CPUSER`.
   *You should see:* `v2test` next to `public_html`, not inside it.
3. Open `v2test`, click **+ Folder**, type `public`, and create it.
   *You should see:* `public` inside `v2test`.

### 1.3 Check the database

1. In cPanel, open **MySQL Databases** and look at "Current Databases".
   *You should see:* the new test database, with only the new test user next to it.
2. In the same list, check that the test user is not listed beside any other database.
   *You should see:* the test user appears once only. This is what keeps the old gradebook safe.

### 1.4 Make the shortcut

The job below is safe to run again. An old shortcut with this name is removed (only the pointer, never what it points to), and a real folder or file with this name is moved out of `public_html` into your home folder, as `old-v2test-web-` and a number.

1. In cPanel, open **Cron Jobs**.
   *You should see:* "Add New Cron Job" and a list of jobs. Leave the old gradebook's jobs alone.
2. Under **Common Settings**, choose **Once Per Minute**.
   *You should see:* a `*` in each of the five time boxes.
3. Paste this into **Command**, replace **every** `CPUSER`, then click **Add New Cron Job**:
   ```
   cd /home/CPUSER && { [ -L public_html/v2test-web ] && rm public_html/v2test-web; [ -e public_html/v2test-web ] && mv public_html/v2test-web old-v2test-web-$$; ln -sfn /home/CPUSER/v2test/public /home/CPUSER/public_html/v2test-web; ls -lad /home/CPUSER/public_html/v2test-web; } > /home/CPUSER/v2test/ln-result.txt 2>&1
   ```
   *You should see:* the new job in the list.
4. Wait two minutes. In File Manager, open `v2test`, right-click `ln-result.txt` and choose **View**.
   *You should see:* **exactly one line**, starting with `l` and ending `v2test-web -> /home/CPUSER/v2test/public`. Anything else: delete the job and send the developer the text.
5. Go back to **Cron Jobs** and delete this job.
   *You should see:* only the old jobs left. From the first deployment on, the site looks after the shortcut itself.

### 1.5 Point the web address at the shortcut

Do this only after 1.4, or cPanel makes a real folder with that name.

1. In cPanel, open **Domains**, find `v2test.arushameru.sc.tz` and click **Manage**.
   *You should see:* a box for the **Document Root**, starting with `/public_html/`.
2. Make the box read `v2test-web` after `public_html/`, and save.
   *You should see:* the document root ends in `public_html/v2test-web`. If it ends in `public_html/v2test`, **stop** and correct it.

### 1.6 Set PHP again

PHP settings belong to the web folder, so they must be set again after 1.5.

1. Open **MultiPHP Manager**, tick `v2test.arushameru.sc.tz`, choose PHP 8.3 (`ea-php83`), and click **Apply**.
   *You should see:* `ea-php83` next to the domain.
2. Open **MultiPHP INI Editor**, choose `v2test.arushameru.sc.tz`, set `upload_max_filesize` to `20M`, `post_max_size` to `25M` and `max_execution_time` to `60`, and click **Apply**.
   *You should see:* a success message.
3. In File Manager, open `v2test`, then `public`. If there is a `.htaccess`, right-click it, choose **View**, and send the developer its text.
   *You should see:* either no file, or lines between `BEGIN cPanel-generated` and `END cPanel-generated`. Those lines are kept by every deployment.

### 1.7 Remake the FTP account

1. Open **FTP Accounts**, find the `v2deploy` account and click **Delete**. If asked, delete the **account only**, not its files.
   *You should see:* `v2deploy` gone from the list.
2. Under **Add FTP Account**, type `v2deploy` as the user, a new long password, and in **Directory** replace whatever is there with `v2test`. Click **Create FTP Account** and save the password in your password manager.
   *You should see:* `v2deploy@arushameru.sc.tz` with the directory `/home/CPUSER/v2test`, with no `public_html` in it.

### 1.8 Remove the old folder from public_html

1. In File Manager, open `public_html`, then `v2test` if it is there.
   *You should see:* the old test folder. If there is none, go to step 4.
2. Show hidden files (1.1) and look for a `.env` that holds real settings. If there is one, change the test database user's password and use a **new** key in 1.13.
   *You should see:* whether such a file is there.
3. Go back to `public_html`, right-click the old `v2test` folder (**not** `v2test-web`), choose **Delete**, and tick **Skip the trash**.
   *You should see:* `v2test-web` still there, `v2test` gone.
4. Open **Cron Jobs** and delete every job whose command mentions `public_html/v2test`. There may be up to three from the earlier attempt.
   *You should see:* no such job.

### 1.9 Test that the app folder is closed

The files in this test are harmless decoys. **If `v2test` already has a `.env` with settings in it (you are repeating this test after 1.13), do not create, change or delete `.env`.** Leave it out of steps 1 and 8; step 4 still opens `/.env`.

1. In File Manager, open `v2test`, click **+ File**, and create `secret-test.txt`, `.env` and `test.log`. In each, choose **Edit**, type `hidden`, and save.
   *You should see:* the new files next to `public`.
2. Open `v2test`, then `public`, create `visible-test.txt`, edit it to say `visible`, and save.
   *You should see:* the file inside `public`.
3. Open `https://v2test.arushameru.sc.tz/visible-test.txt`.
   *You should see:* the word `visible`. If you do not, **stop** and send the developer what you see: the web address is not reaching the shortcut.
4. Open `https://v2test.arushameru.sc.tz/secret-test.txt`, then `/test.log`, then `/.env` on the same address.
   *You should see:* "not found", "forbidden" or "not acceptable" each time. **Never** the word `hidden`.
5. Open `https://arushameru.sc.tz/v2test-web/visible-test.txt`.
   *You should see:* the word `visible`. That is expected: the public part can be reached this way too.
6. Open `https://arushameru.sc.tz/secret-test.txt`, `https://arushameru.sc.tz/test.log` and `https://arushameru.sc.tz/v2test/secret-test.txt`.
   *You should see:* "not found" (or the main website's own page) each time. **Never** the word `hidden`.
7. **STOP** if the word `hidden` appeared anywhere. Do not do the next parts; tell the developer which address showed it.
   *You should see:* nothing to stop for.
8. Delete only the files you made in this test: `secret-test.txt`, `test.log`, `public/visible-test.txt` and the decoy `.env` (the one that says `hidden`, never a `.env` with settings). Delete `ln-result.txt` too.
   *You should see:* none of those files left.

### 1.10 Force HTTPS

1. In cPanel, open **Domains**.
   *You should see:* a list that includes `v2test.arushameru.sc.tz`.
2. Switch **Force HTTPS Redirect** on for that line.
   *You should see:* the switch shows On.

### 1.11 Make the site password

If you already made this on the earlier attempt, keep it and do only steps 5 and 6.

1. In File Manager, go to your home folder (`/home/CPUSER`) and click **+ Folder**. Name it `privacy-throwaway`.
   *You should see:* the new folder in your home folder, outside `public_html` and `v2test`.
2. In cPanel, open **Directory Privacy**, and click the folder name `privacy-throwaway` (use **Edit**).
   *You should see:* a page with "Password protect this directory".
3. Tick **Password protect this directory**, type any label, and click **Save**.
   *You should see:* a success message.
4. Go back, and under **Create User** type a user name and a long password you invent, then click **Save**. Write them in your password manager.
   *You should see:* the user listed under "Authorized Users".
5. In File Manager, open `/home/CPUSER/.htpasswds`, then `privacy-throwaway`.
   *You should see:* a file called `passwd`.
6. Write down its full path. It looks like `/home/CPUSER/.htpasswds/privacy-throwaway/passwd`.
   *You should see:* the folder names in File Manager's address bar match the path you wrote.

Do not delete the `privacy-throwaway` or `.htpasswds` folders later: the test site reads this password file.

### 1.12 Mark the folder as the deployment target

1. In File Manager, open the `v2test` folder. Check the address bar says `/home/CPUSER/v2test` with no `public_html`.
   *You should see:* `public` inside it.
2. Click **+ File**, type `.deploy-target`, and click **Create New File**.
   *You should see:* `.deploy-target` in the list. It stays empty.

The upload refuses to start without this file, so a wrong FTP setting cannot write into another site.

### 1.13 Create the settings file (.env)

1. On your own computer, in the project folder, run `php artisan key:generate --show` (or ask the developer to show you how).
   *You should see:* one line starting `base64:`. This is the key. Keep it private.
2. In File Manager, open `v2test`, click **+ File**, type `.env`, and create it.
   *You should see:* `.env` in the list, next to `.deploy-target` (not inside `public`).
3. Right-click `.env`, choose **Edit**, and paste the text below.
   *You should see:* the editor with your text.
4. Replace the parts in `<angle brackets>` with your own values, then click **Save Changes**.
   *You should see:* "saved" message.
5. Right-click `.env`, choose **Change Permissions**, set the number to `600`, and save.
   *You should see:* `0600` in the Permissions column.

```
APP_NAME=AMIS
APP_ENV=staging
APP_KEY=<the base64 line from step 1>
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=https://v2test.arushameru.sc.tz

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=debug

DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<the new empty test database>
DB_USERNAME=<the new test database user>
DB_PASSWORD="<that user's password>"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=log
RODSMS_ENABLED=false
```

`MAIL_MAILER=log` means no email is ever sent: it is written into a log file. Do not add SMS, WhatsApp, Resend, cloud-config or old-database settings to this file.

If you change `.env` later, run the workflow again (Part 2) so the site reads the new values.

### 1.14 Add the five secrets in GitHub

1. On github.com, open the `amis-v2` project and click **Settings** (the tab at the top).
   *You should see:* a menu on the left.
2. Click **Secrets and variables**, then **Actions**.
   *You should see:* "Actions secrets and variables" and a green **New repository secret** button.
3. Click **New repository secret**, type the name, paste the value, and click **Add secret**. Do this five times. If a name is already listed, click its pencil and enter the new value instead:

   | Name | Value |
   |---|---|
   | `DEPLOY_FTP_HOST` | the FTP server name that is on the host's certificate (see cPanel **FTP Accounts**, **Configure FTP Client**) |
   | `DEPLOY_FTP_USER` | `v2deploy@arushameru.sc.tz` |
   | `DEPLOY_FTP_PASSWORD` | its password |
   | `DEPLOY_FTP_PATH` | `/` (one slash and nothing else: that FTP account already starts in `v2test`) |
   | `DEPLOY_HTPASSWD_PATH` | the full path from 1.11 step 6 |

   *You should see:* all five names listed. GitHub never shows the values again.

---

## Part 2. Deploy

### 2.1 The first run (safe: it only copies files)

Do this **before** adding any cron job. Nothing is installed until a cron job exists, so you can check where the files went.

1. On github.com, open the project and click **Actions**.
   *You should see:* a list of workflows on the left.
2. Click **deploy-test**, then **Run workflow** (right side), leave the box empty, and click the green **Run workflow**.
   *You should see:* a new line in the list with a yellow spinning dot.
3. Wait until the dot turns into a green tick.
   *You should see:* a green tick. A red cross means nothing was installed: click it, open the red step, and send the developer the red text.
4. In File Manager, open `v2test`.
   *You should see:* new items `deploy`, `deploy-incoming` and `.deploy-pending`.
5. Open `public_html` and your home folder.
   *You should see:* nothing new there (`v2test-web` is the shortcut from 1.4). If you see new items, stop and tell the developer.

**If it fails with a message about the certificate:** do not try to switch checking off (there is no such setting). Look up which server name is on the host's FTP certificate (ask the host), and put that name in `DEPLOY_FTP_HOST`.

### 2.2 Add the three cron jobs

Only after the test in 1.9 passed.

1. In cPanel **Cron Jobs**, choose **Once Per Minute**, paste this command (change `CPUSER`), and click **Add New Cron Job**:
   ```
   /bin/bash /home/CPUSER/v2test/deploy/post-deploy.sh /opt/cpanel/ea-php83/root/usr/bin/php >/dev/null 2>&1
   ```
   *You should see:* the job in the list.
2. Add a second job the same way:
   ```
   cd /home/CPUSER/v2test && /usr/bin/flock -n storage/queue.lock /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 >/dev/null 2>&1
   ```
   *You should see:* two new jobs. This host has `/usr/bin/flock`, which stops two copies running at once.
3. Add a third job the same way:
   ```
   cd /home/CPUSER/v2test && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >/dev/null 2>&1
   ```
   *You should see:* three new jobs.

### 2.3 Read the result and check the password box

1. Wait three minutes. In File Manager, open `v2test`, `storage`, `logs`, right-click `deploy.log` and choose **View**.
   *You should see:* a line ending `linked ...` may appear, and a last line like `2027-01-05 10:12:01 OK deploy 1a2b3c...`.
2. Open a **private** (incognito) window and go to `https://v2test.arushameru.sc.tz/`.
   *You should see:* a box asking for a user name and password, **before** any page. If the sign-in page appears without that box, **stop**: in File Manager rename `v2test/public/index.php` to `index.off` (this takes the site offline at once), delete the three cron jobs, and tell the developer.
3. Close that window, open a new private window and go to `https://v2test.arushameru.sc.tz/build/manifest.json`.
   *You should see:* either the password box or a page of text. Both are acceptable (it is only a list of program files). Tell the developer which you saw.
4. If you saw text, find a name ending `.js` in it, and open `https://v2test.arushameru.sc.tz/build/` followed by that name.
   *You should see:* code, or the password box. Tell the developer which.
5. Open `https://v2test.arushameru.sc.tz/.env`.
   *You should see:* "not found", "forbidden" or the password box. If you see settings text, **stop** and tell the developer at once.
6. If the last line of `deploy.log` says `FAILED` or `STOPPED`, send that line to the developer.
   *You should see:* nothing else to do. A failed deployment is not retried by itself.

A damaged upload leaves the previous version running. A failure after installation has started normally leaves the site showing "Service Unavailable" until a good deployment.

### 2.4 Add the fake data and the test administrator

1. In File Manager, open `v2test`, click **+ File**, type `.seed-pending`, and create it.
   *You should see:* `.seed-pending` in the list.
2. Wait two minutes, then view `storage/logs/deploy.log`.
   *You should see:* `OK seed`.

### 2.5 Sign in for the first time

The test administrator is `admin@example.test`. It has no password until you set one.

1. Open `https://v2test.arushameru.sc.tz` in your browser.
   *You should see:* the browser asking for a user name and password. Type the ones from 1.11.
2. On the sign-in page, click **Forgot password**, type `admin@example.test`, and submit.
   *You should see:* "A reset link will be sent if the account exists."
3. In File Manager, open `v2test`, `storage`, `logs`. Right-click `laravel.log` and choose **View** (not Download).
   *You should see:* a long text. The newest entries are at the bottom.
4. Scroll to the bottom and look for an address containing `/reset-password/`. Copy the whole address, from `https` to the end of `example.test`. Choose a copy **without** `&amp;` in it.
   *You should see:* one long address.
5. Paste it into your browser and set a password (at least 8 characters, with a capital letter, a small letter and a number).
   *You should see:* the sign-in page again. The link works for 60 minutes.
6. Sign in with `admin@example.test` and your new password.
   *You should see:* the **two-factor authentication** page. This is compulsory for administrators.
7. Install an authenticator app on your phone (Google Authenticator or Microsoft Authenticator), click the button to switch two-factor on, and type your password again if asked.
   *You should see:* a square QR code.
8. Scan the code with the app, then type the six digits the app shows.
   *You should see:* two-factor switched on, and a list of recovery codes.
9. Save the recovery codes in your password manager.
   *You should see:* you can now open the dashboard.

If you lose the phone and the codes, wipe and reseed (2.7).

### 2.6 Go back to an earlier version

1. On github.com, click **Commits** (the clock icon on the project page), find a version that worked, and click the copy button next to it.
   *You should see:* "Copied".
2. Run the workflow as in 2.1, but paste that ID into the box.
   *You should see:* a green tick, then `OK deploy` with that ID in `deploy.log`.

This brings back the old program, not the old database. If the site misbehaves afterwards, wipe and reseed (2.7). You can only go back to versions made after the site moved to the shortcut layout. The server also keeps the previous version in `v2test/releases/previous` for the developer.

### 2.7 Wipe the fake database and start again

This deletes **everything** in the test database. It cannot reach the old gradebook, because the test database user has no rights to it.

1. In File Manager, open `v2test`, click **+ File**, type `.wipe-pending`, and create it.
   *You should see:* `.wipe-pending` in the list. Nothing happens while it is empty.
2. Right-click it, choose **Edit**, type the test database name exactly as in `.env` (`DB_DATABASE`), and click **Save Changes**.
   *You should see:* "saved" message.
3. Wait three minutes, then view `storage/logs/deploy.log`.
   *You should see:* `OK wipe database`. Then repeat 2.5.

### 2.8 If something is stuck

| What you see | What to do |
|---|---|
| A file ending `-failed` in `v2test` | Read the last line of `deploy.log` and send it to the developer. Delete the file only when asked. |
| A file ending `-running` for more than 30 minutes | The server stopped the job half way. Delete that file. For a deployment, run the workflow again; for seeding or wiping, create the file from 2.4 or 2.7 again. |
| `deploy.log` says `public/.htaccess was changed outside cPanel's marked blocks` | Something else (often a cPanel setting) wrote into that file. Send the developer its text. Do not delete it. |
| `deploy.log` says `STOPPED:` and mentions `v2test-web` | The shortcut was replaced by something else. Do 1.4 again, then tell the developer. Do not just rename it: anything left in `public_html` can be opened from the internet. Nothing is deployed until this is fixed. |
| `deploy.log` says `STOPPED:` and `inside public_html` | The app folder is in the wrong place. Delete the three cron jobs and tell the developer. |
| "Internal Server Error" after you type the site password | Check that `DEPLOY_HTPASSWD_PATH` is exactly the path from 1.11, then run the workflow again. |

### 2.9 Server check (only if the developer asks)

1. In **Cron Jobs**, add this **Once Per Minute** job (change `CPUSER`):
   ```
   (/opt/cpanel/ea-php83/root/usr/bin/php -r 'echo PHP_VERSION,"\n",implode(",",get_loaded_extensions()),"\ndisabled: ",ini_get("disable_functions"),"\n";'; command -v flock || echo "flock: NOT FOUND"; curl -sIL http://v2test.arushameru.sc.tz/ | grep -i '^server:') > /home/CPUSER/v2test/php-check.txt 2>&1
   ```
   *You should see:* the job in the list.
2. Wait two minutes, then view `v2test/php-check.txt`.
   *You should see:* `8.3.` and a number, a list of extensions, `disabled:`, a line ending `flock` and a `Server:` line.
3. Delete the job, send the developer the text (it holds no passwords), and delete `php-check.txt`.
   *You should see:* the job and the file gone.

### 2.10 Temporary extension check (only if the developer asks)

1. In File Manager, create `v2test/public/ext-check.php` with this text:
   ```php
   <?php foreach (['gd','zip','intl','mbstring','pdo_mysql','fileinfo','xml','curl','bcmath','Zend OPcache','openssl','tokenizer','ctype','dom'] as $e) { echo $e, ': ', extension_loaded($e) ? 'yes' : 'NO', "<br>\n"; }
   ```
   *You should see:* the file in `public`.
2. Open `https://v2test.arushameru.sc.tz/ext-check.php`.
   *You should see:* a list of yes/NO.
3. Delete `ext-check.php` straight away.
   *You should see:* it is gone from `public`.

---

## For developers

- How it works: `.github/workflows/deploy-test.yml` builds with PHP 8.3, `deploy/assemble.sh` packs committed files plus `vendor` and `public/build`, `deploy/upload.sh` sends it with `curl --ssl-reqd`, and `deploy/post-deploy.sh` installs it from cron. `.github/workflows/deploy-check.yml` rehearses all of it on pull requests.
- Layout: the app is in `~/v2test`, and `~/public_html/v2test-web` is a symlink to `~/v2test/public`, because the host forces document roots under `public_html` and nginx serves files there without reading `.htaccess`. `post-deploy.sh` creates the link, repairs one that points inside the app folder, and stops at anything else.
- A deploy replaces only the paths listed in `ITEMS` in `post-deploy.sh`. `.env`, `storage/`, `public/.user.ini`, `public/php.ini` and `public/.well-known` are never replaced.
- Static files under `public/` may be served by nginx without the staging password. Nothing private belongs there.
- **With SSH later:** `rsync` the assembled folder and run the post-deploy steps directly instead of waiting for cron.
- **Production would differ:** Habari must allow a document root outside `public_html`, or it needs this same symlink layout; its own workflow and secrets; a database backup before migrating; no staging password lines or `StagingAdminSeeder`; `APP_ENV=production`; opcache on.
