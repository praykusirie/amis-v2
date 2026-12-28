#!/bin/bash
# Self-check for post-deploy.sh and upload.sh. No PHP, database or network: both are stubbed.
# Run: bash deploy/test-deploy.sh
# Test functions are called by name from the loop at the end, and `bash -c` expands its own $1.
# shellcheck disable=SC2016,SC2329
set -u
HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(mktemp -d)
trap 'rm -rf "$ROOT"' EXIT
FAILED=0

check() { # check "description" command...
    local what=$1
    shift
    if ! "$@" >/dev/null 2>&1; then
        echo "  FAIL: $what"
        FAILED=1
    fi
}
absent() { [ ! -e "$1" ]; }
has() { grep -qF -- "$2" "$1"; }
lacks() { ! grep -qF -- "$2" "$1"; }
times() { test "$(grep -cF -- "$2" "$1")" = "$3"; }

# Git Bash on Windows copies instead of linking. There, servers get no public_html (so the script
# leaves the link alone) and the link tests are skipped; CI runs them.
ln -s "$ROOT" "$ROOT/link-probe" 2>/dev/null
CAN_LINK=
[ -L "$ROOT/link-probe" ] && CAN_LINK=1
rm -rf "$ROOT/link-probe"
needs_links() {
    [ -n "$CAN_LINK" ] && return 0
    echo "  skipped: this system cannot make symlinks"
    return 1
}

cat >"$ROOT/php" <<'EOF'
#!/bin/bash
echo "$*" >>"$STUB_LOG"
[[ -n "${STUB_FAIL:-}" && "$*" == *"$STUB_FAIL"* ]] && exit 1
exit 0
EOF
chmod +x "$ROOT/php"
export STUB_LOG="$ROOT/php.log"

CPANEL_HANDLER='# php -- BEGIN cPanel-generated handler, do not edit
<IfModule mime_module>
  AddHandler application/x-httpd-ea-php83 .php
</IfModule>
# php -- END cPanel-generated handler, do not edit'

# make_release <server> <version>: a package like the one assemble.sh builds.
make_release() {
    local s=$1 v=$2 src="$ROOT/src-$2"
    mkdir -p "$src"/{app,bootstrap/cache,config,database,resources/views,routes,vendor,public/build} "$s/deploy-incoming"
    local f
    for f in app/v bootstrap/v config/v database/v resources/v routes/v vendor/v public/build/v artisan composer.json composer.lock public/index.php public/favicon.png public/logo.svg public/robots.txt; do
        echo "$v" >"$src/$f"
    done
    printf 'AuthType Basic\nRewriteEngine On\n# release %s\n' "$v" >"$src/public/.htaccess"
    tar -czf "$s/deploy-incoming/release.tar.gz" -C "$src" .
    (cd "$s/deploy-incoming" && sha256sum release.tar.gz >release.tar.gz.sha256)
}

# The second block cPanel writes: PHP limits.
CPANEL_INI='# BEGIN cPanel-generated php ini directives, do not edit
<IfModule php8_module>
   php_value upload_max_filesize 20M
</IfModule>
# END cPanel-generated php ini directives, do not edit'

# new_server <name>: what the owner sets up by hand, plus the cron script.
new_server() {
    local s="$ROOT/$1/v2test"
    mkdir -p "$s/deploy" "$s/public/.well-known" "$s/storage/app/private"
    [ -z "$CAN_LINK" ] || mkdir -p "$ROOT/$1/public_html"
    cp "$HERE/post-deploy.sh" "$s/deploy/"
    printf 'APP_ENV=staging\nDB_DATABASE=fake_db\n' >"$s/.env"
    : >"$s/.deploy-target"
    echo keep >"$s/storage/app/private/upload.txt"
    echo keep >"$s/public/.user.ini"
    echo keep >"$s/public/php.ini"
    echo keep >"$s/public/.well-known/token"
    printf '%s\n' "$CPANEL_HANDLER" >"$s/public/.htaccess"
    echo "$s"
}

deploy() { # deploy <server> <version>
    make_release "$1" "$2"
    echo "$2" >"$1/.deploy-pending"
    cron "$1"
}
cron() { : >"$STUB_LOG"; bash "$1/deploy/post-deploy.sh" "$ROOT/php"; }

test_first_deploy() {
    local s
    s=$(new_server first)
    deploy "$s" v1
    check "code is in place" has "$s/app/v" v1
    check "marker is gone" absent "$s/.deploy-pending"
    check "nothing marked failed" absent "$s/.deploy-failed"
    check "migrates" has "$STUB_LOG" "artisan migrate --force"
    check "site comes back up" has "$STUB_LOG" "artisan up"
    check "one OK line" has "$s/storage/logs/deploy.log" "OK deploy v1"
}

test_cpanel_handler_block_survives() {
    local s
    s=$(new_server block)
    printf '%s\n' "$CPANEL_INI" >>"$s/public/.htaccess"
    deploy "$s" v1
    deploy "$s" v2
    check "new htaccess is in place" has "$s/public/.htaccess" "# release v2"
    check "handler kept" has "$s/public/.htaccess" "AddHandler application/x-httpd-ea-php83 .php"
    check "PHP limits kept" has "$s/public/.htaccess" "php_value upload_max_filesize 20M"
    check "two BEGIN markers" times "$s/public/.htaccess" "BEGIN cPanel-generated" 2
    check "two END markers" times "$s/public/.htaccess" "END cPanel-generated" 2
}

test_unknown_htaccess_lines_are_not_overwritten() {
    local s
    s=$(new_server foreign)
    deploy "$s" v1
    echo 'RewriteRule ^ https://example.test [R]' >>"$s/public/.htaccess"
    deploy "$s" v2
    check "old release kept" has "$s/app/v" v1
    check "their line kept" has "$s/public/.htaccess" "example.test"
    check "marked failed" test -e "$s/.deploy-failed"
    check "maintenance never started" lacks "$STUB_LOG" "artisan down"
}

test_unclosed_cpanel_block_is_not_overwritten() {
    local s
    s=$(new_server unclosed)
    echo '# php -- BEGIN cPanel-generated handler, do not edit' >"$s/public/.htaccess"
    deploy "$s" v1
    check "refused" test -e "$s/.deploy-failed"
    check "file untouched" test "$(wc -l <"$s/public/.htaccess")" -eq 1
}

test_hand_made_files_are_untouched() {
    local s
    s=$(new_server untouched)
    cp "$s/.env" "$ROOT/env.before"
    deploy "$s" v1
    deploy "$s" v2
    check ".env unchanged" cmp "$s/.env" "$ROOT/env.before"
    local f
    for f in storage/app/private/upload.txt public/.user.ini public/php.ini public/.well-known/token; do
        check "$f unchanged" has "$s/$f" keep
    done
    check "previous release kept" has "$s/releases/previous/app/v" v1
}

test_checksum_mismatch_keeps_old_release() {
    local s
    s=$(new_server checksum)
    deploy "$s" v1
    make_release "$s" v2
    echo damaged >>"$s/deploy-incoming/release.tar.gz"
    echo v2 >"$s/.deploy-pending"
    cron "$s"
    check "old release kept" has "$s/app/v" v1
    check "marked failed" test -e "$s/.deploy-failed"
    check "maintenance never started" lacks "$STUB_LOG" "artisan down"
    check "readable log line" has "$s/storage/logs/deploy.log" "FAILED deploy v2"
    cron "$s"
    check "no retry by itself" test ! -s "$STUB_LOG"
}

test_bad_package_keeps_old_release() {
    local s
    s=$(new_server unpack)
    deploy "$s" v1
    echo "not a tar file" >"$s/deploy-incoming/release.tar.gz"
    (cd "$s/deploy-incoming" && sha256sum release.tar.gz >release.tar.gz.sha256)
    echo v2 >"$s/.deploy-pending"
    cron "$s"
    check "old release kept" has "$s/app/v" v1
    check "marked failed" test -e "$s/.deploy-failed"
}

test_migration_failure_stays_in_maintenance() {
    local s
    s=$(new_server migrate)
    STUB_FAIL="migrate --force" deploy "$s" v1
    check "stays down" lacks "$STUB_LOG" "artisan up"
    check "marked failed" test -e "$s/.deploy-failed"
    check "running marker gone" absent "$s/.deploy-running"
    check "log names the step" has "$s/storage/logs/deploy.log" "at step 'migrate'"
    deploy "$s" v2
    check "a new deploy recovers" absent "$s/.deploy-failed"
}

test_refuses_when_not_staging() {
    local s
    s=$(new_server production)
    echo 'APP_ENV=production' >"$s/.env"
    deploy "$s" v1
    check "nothing installed" absent "$s/app"
    check "no artisan call" test ! -s "$STUB_LOG"
    check "says why" has "$s/storage/logs/deploy.log" "APP_ENV is not staging"
}

test_refuses_without_deploy_target() {
    local s
    s=$(new_server notarget)
    rm "$s/.deploy-target"
    deploy "$s" v1
    check "nothing installed" absent "$s/app"
}

test_seed_and_wipe() {
    local s
    s=$(new_server seed)
    deploy "$s" v1
    : >"$s/.seed-pending"
    cron "$s"
    check "reference data" has "$STUB_LOG" "artisan db:seed --force"
    check "staging admin" has "$STUB_LOG" "--class=StagingAdminSeeder"
    check "no wipe on seed" lacks "$STUB_LOG" "migrate:fresh"
    : >"$s/.wipe-pending"
    cron "$s"
    check "empty wipe file waits" test -e "$s/.wipe-pending"
    check "empty wipe file does nothing" test ! -s "$STUB_LOG"
    echo other_db >"$s/.wipe-pending"
    cron "$s"
    check "wrong name is refused" lacks "$STUB_LOG" "migrate:fresh"
    printf 'fake_db\r\n' >"$s/.wipe-pending"
    cron "$s"
    check "right name wipes" has "$STUB_LOG" "artisan migrate:fresh --force"
    check "then reseeds" has "$STUB_LOG" "--class=StagingAdminSeeder"
}

test_wipe_after_failed_deploy_stays_down() {
    local s
    s=$(new_server wipefailed)
    STUB_FAIL="migrate --force" deploy "$s" v1
    echo fake_db >"$s/.wipe-pending"
    cron "$s"
    check "database wiped" has "$STUB_LOG" "artisan migrate:fresh --force"
    check "site stays down" lacks "$STUB_LOG" "artisan up"
}

test_wipe_after_refused_package_brings_the_site_back() {
    local s
    s=$(new_server wiperefused)
    deploy "$s" v1
    make_release "$s" v2
    echo damaged >>"$s/deploy-incoming/release.tar.gz"
    echo v2 >"$s/.deploy-pending"
    cron "$s"
    echo fake_db >"$s/.wipe-pending"
    cron "$s"
    check "old release was never touched, so it comes back up" has "$STUB_LOG" "artisan up"
}

test_seed_and_wipe_read_the_current_env() {
    local s
    s=$(new_server freshenv)
    deploy "$s" v1
    echo fake_db >"$s/.wipe-pending"
    cron "$s"
    check "config rebuilt before the wipe" bash -c 'grep -m1 -E "config:cache|migrate:fresh" "$1" | grep -q config:cache' _ "$STUB_LOG"
}

test_maintenance_holds_even_if_artisan_down_fails() {
    local s
    s=$(new_server downfails)
    deploy "$s" v1
    STUB_FAIL="down" deploy "$s" v2
    check "down file written anyway" test -e "$s/storage/framework/down"
}

test_retry_keeps_the_last_good_release() {
    local s
    s=$(new_server retry)
    deploy "$s" v1
    STUB_FAIL="migrate --force" deploy "$s" v2
    STUB_FAIL="migrate --force" deploy "$s" v3
    check "last good release kept" has "$s/releases/previous/app/v" v1
}

# The job can be killed between replacing public/.htaccess and recording what was shipped.
test_interrupted_htaccess_swap_does_not_block_later_deploys() {
    local s
    s=$(new_server killed)
    deploy "$s" v1
    printf 'AuthType Basic\nRewriteEngine On\nOptions -Indexes\n' >"$s/public/.htaccess"
    cp "$s/public/.htaccess" "$s/releases/htaccess.next"
    deploy "$s" v2
    check "installs" has "$s/app/v" v2
}

# The subdomain's document root: <home>/public_html/v2test-web, a link to <app>/public.
web_link() { echo "${1%/*}/public_html/v2test-web"; }
log_of() { echo "$1/storage/logs/deploy.log"; }

test_link_is_created_when_missing() {
    needs_links || return 0
    local s link
    s=$(new_server linkmissing)
    link=$(web_link "$s")
    cron "$s"
    check "it is a link" test -L "$link"
    check "it points at public" test "$link" -ef "$s/public"
    cron "$s"
    check "logged once" times "$(log_of "$s")" "v2test-web" 1
}

test_correct_link_is_left_alone() {
    needs_links || return 0
    local s link
    s=$(new_server linkok)
    link=$(web_link "$s")
    ln -s "$s/public" "$link"
    deploy "$s" v1
    check "same target" test "$(readlink "$link")" = "$s/public"
    check "nothing said about it" lacks "$(log_of "$s")" "v2test-web"
    check "the deploy ran" has "$s/app/v" v1
    check "served through the link" has "$link/index.php" v1
}

test_wrong_link_inside_app_folder_is_repaired() {
    needs_links || return 0
    local s link
    s=$(new_server linkwrong)
    link=$(web_link "$s")
    ln -s "$s/storage" "$link"
    cron "$s"
    check "repaired" test "$link" -ef "$s/public"
    check "no link made inside the old target" absent "$s/storage/public"
    check "logged" has "$(log_of "$s")" "v2test-web"
}

test_link_to_the_app_folder_itself_is_repaired() {
    needs_links || return 0
    local s link
    s=$(new_server linkself)
    link=$(web_link "$s")
    ln -s "$s" "$link"
    cron "$s"
    check "only the public folder is served" test "$link" -ef "$s/public"
}

test_link_outside_app_folder_is_not_replaced() {
    needs_links || return 0
    local s link
    s=$(new_server linkoutside)
    link=$(web_link "$s")
    mkdir -p "${s%/*}/other-site"
    ln -s "${s%/*}/other-site" "$link"
    deploy "$s" v1
    cron "$s"
    check "left as it was" test "$link" -ef "${s%/*}/other-site"
    check "no job ran" absent "$s/app"
    check "job still waiting" test -e "$s/.deploy-pending"
    check "said once" times "$(log_of "$s")" "STOPPED" 1
}

test_real_folder_is_not_replaced() {
    local s link
    s=$(new_server linkfolder)
    link=$(web_link "$s")
    mkdir -p "$link"
    echo keep >"$link/index.html"
    deploy "$s" v1
    cron "$s"
    check "folder untouched" has "$link/index.html" keep
    check "nothing made inside it" absent "$link/public"
    check "no job ran" absent "$s/app"
    check "said once" times "$(log_of "$s")" "STOPPED" 1
}

test_app_folder_inside_public_html_is_refused() {
    local s="$ROOT/inside/public_html/v2test"
    mkdir -p "$s/deploy"
    cp "$HERE/post-deploy.sh" "$s/deploy/"
    printf 'APP_ENV=staging\n' >"$s/.env"
    : >"$s/.deploy-target"
    deploy "$s" v1
    check "no job ran" absent "$s/app"
    check "says why" has "$(log_of "$s")" "inside public_html"
}

# upload.sh with a stub curl that records its arguments and config, and can fail on the sentinel check.
test_upload() {
    local bin="$ROOT/bin" pkg="$ROOT/pkg"
    mkdir -p "$bin" "$pkg"
    echo x >"$pkg/release.tar.gz"
    echo x >"$pkg/release.tar.gz.sha256"
    cat >"$bin/curl" <<'EOF'
#!/bin/bash
echo "$*" >>"$CURL_LOG"
cat >>"$CURL_CFG"
[[ -n "${CURL_FAIL:-}" && "$*" == *"$CURL_FAIL"* ]] && exit "${CURL_CODE:-78}"
exit 0
EOF
    chmod +x "$bin/curl"
    export CURL_LOG="$ROOT/curl.log" CURL_CFG="$ROOT/curl.cfg"
    up() {
        : >"$CURL_LOG"
        : >"$CURL_CFG"
        PATH="$bin:$PATH" FTP_HOST=ftp.example.test FTP_USER=u FTP_PASSWORD='p"w\d' FTP_PATH="${P-/}" RELEASE_ID=abc123 \
            bash "$HERE/upload.sh" "$pkg" >"$ROOT/upload.out" 2>&1
    }
    check "uploads" up
    check "password not an argument" lacks "$CURL_LOG" 'p"w'
    check "password escaped in config" has "$CURL_CFG" 'user = "u:p\"w\\d"'
    check "TLS required" has "$CURL_CFG" "ssl-reqd"
    check "certificate checking on" lacks "$CURL_CFG" "insecure"
    check "marker is last" bash -c 'tail -n 1 "$1" | grep -q "\.deploy-pending"' _ "$CURL_LOG"
    check "sentinel is first" bash -c 'head -n 1 "$1" | grep -q "\.deploy-target"' _ "$CURL_LOG"
    CURL_FAIL=.deploy-target up
    check "no sentinel, nothing else sent" test "$(wc -l <"$CURL_LOG")" -eq 1
    CURL_FAIL=.deploy-target CURL_CODE=60 up
    check "certificate error says so" has "$ROOT/upload.out" "certificate"
    P='/a/../public_html' up
    check "dot-dot path refused" test ! -s "$CURL_LOG"
    P='' up
    check "empty path refused" test ! -s "$CURL_LOG"
    P=/sites/v2test/ up
    check "path is used" has "$CURL_LOG" "ftp://ftp.example.test/sites/v2test/.deploy-target"
}

for t in $(declare -F | awk '{print $3}' | grep '^test_' | grep "${1:-}"); do
    before=$FAILED
    FAILED=0
    echo "$t"
    "$t"
    [ "$FAILED" = 0 ] && echo "  ok"
    FAILED=$((FAILED | before))
done
exit "$FAILED"
