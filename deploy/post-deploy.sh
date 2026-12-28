#!/bin/bash
# TEST SITE ONLY. Run by a cPanel cron job every minute:
#   /bin/bash /home/CPUSER/v2test/deploy/post-deploy.sh /opt/cpanel/ea-php83/root/usr/bin/php
# It keeps <home>/public_html/v2test-web (the subdomain's document root) linked to <app>/public.
# Otherwise it does nothing until one of these files exists in the app folder:
#   .deploy-pending  (uploaded by the GitHub workflow)  install the uploaded package
#   .seed-pending    (made by the owner)                add reference data and the test admin
#   .wipe-pending    (made by the owner, holds the database name)  empty the database, then seed
# A job that fails leaves .<job>-failed and is never retried by itself.
set -u
umask 022

PHP=${1:?usage: post-deploy.sh /path/to/php}
cd "$(dirname "$0")/.." || exit 1

LOG=storage/logs/deploy.log
DETAIL=storage/logs/deploy-detail.log
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >>"$LOG"; }

# A problem only a person can fix: say it once, not every minute, and run nothing.
stop() {
    mkdir -p storage/logs
    [ "$(tail -n 1 "$LOG" 2>/dev/null | cut -c 21-)" = "STOPPED: $1" ] || log "STOPPED: $1"
    exit 1
}

# The app must stay outside public_html: nginx there serves plain files without asking anyone.
# The only way in is the subdomain's document root, a link to public/.
link_document_root() {
    local app=$PWD link target
    case "$app/" in */public_html/*) stop "the app folder is inside public_html; move it to the home folder" ;; esac
    link=${app%/*}/public_html/v2test-web
    [ -d "${link%/*}" ] || return 0
    [ "$link" -ef "$app/public" ] && return 0
    if [ -L "$link" ]; then
        target=$(readlink "$link")
        case "$target" in
        *..*) stop "public_html/v2test-web points outside the app folder; not replaced" ;;
        "$app" | "$app"/*) ;;
        *) stop "public_html/v2test-web points outside the app folder; not replaced" ;;
        esac
    elif [ -e "$link" ]; then
        stop "public_html/v2test-web is a real folder or file, not a link; not replaced"
    fi
    mkdir -p public storage/logs
    ln -sfn "$app/public" "$link" || stop "could not create the link public_html/v2test-web"
    log "linked public_html/v2test-web to the app's public folder"
}
[ ! -f .deploy-target ] || link_document_root
# The only paths a deploy replaces. public/.htaccess comes before public/index.php: the password first.
ITEMS="app bootstrap config database resources routes vendor artisan composer.json composer.lock
public/build public/.htaccess public/index.php public/favicon.png public/logo.svg public/robots.txt"

# One job at a time. A leftover .<job>-running means the server stopped it half way: see the runbook.
for job in deploy seed wipe; do
    [ -e ".$job-running" ] && exit 0
done
JOB=
for job in deploy seed wipe; do
    if [ -e ".$job-pending" ]; then
        # File Manager creates an empty file first; wait until the name has been typed and saved.
        [ "$job" = wipe ] && [ ! -s .wipe-pending ] && continue
        JOB=$job
        break
    fi
done
[ -n "$JOB" ] || exit 0
mv ".$JOB-pending" ".$JOB-running" 2>/dev/null || exit 0

mkdir -p storage/logs
ID=$(head -n 1 ".$JOB-running" | tr -cd 'A-Za-z0-9._-' | cut -c 1-64)
STEP=start

fail() {
    log "FAILED $JOB $ID at step '$STEP': $1"
    mv -f ".$JOB-running" ".$JOB-failed"
    exit 1
}
trap 'fail "the script was interrupted"' HUP INT TERM
run() { "$@" >>"$DETAIL" 2>&1 || fail "see storage/logs/deploy-detail.log"; }
artisan() { run "$PHP" artisan "$@" --no-interaction; }
env_value() { sed -n "s/^$1=//p" .env | tail -n 1 | tr -d "\"' \r"; }
# Re-reads .env. The cached file holds the database password, so only this account may read it.
cache_config() {
    artisan config:cache
    [ ! -f bootstrap/cache/config.php ] || run chmod 600 bootstrap/cache/config.php
}

# cPanel writes its PHP settings into public/.htaccess between these markers.
cpanel_blocks() {
    awk '/^[[:space:]]*#.*BEGIN cPanel-generated/ {f=1} f {print} /^[[:space:]]*#.*END cPanel-generated/ {f=0} END {exit f}' "$1"
}
own_lines() {
    [ -f "$1" ] || return 0
    awk '/^[[:space:]]*#.*BEGIN cPanel-generated/ {f=1} /^[[:space:]]*#.*END cPanel-generated/ {f=0; next}
        f || /^[[:space:]]*(#|$)/ {next} {sub(/\r$/, ""); print}' "$1"
}

: >"$DETAIL"
STEP=checks
[ -f .deploy-target ] || fail ".deploy-target is missing in this folder"
[ -f .env ] || fail ".env is missing"
[ "$(env_value APP_ENV)" = staging ] || fail "APP_ENV is not staging"

seed() {
    STEP=seed
    artisan db:seed --force
    artisan db:seed --class=StagingAdminSeeder --force
}

deploy() {
    local next=releases/next old=releases/previous item blocks live
    # After a half-finished deploy, keep the older good copy in previous.
    [ ! -e releases/broken ] || old=releases/failed

    STEP=checksum
    rm -rf "$next" releases/incoming
    mkdir -p "$next" releases/incoming
    run cp deploy-incoming/release.tar.gz deploy-incoming/release.tar.gz.sha256 releases/incoming/
    (cd releases/incoming && sha256sum -c release.tar.gz.sha256) >>"$DETAIL" 2>&1 ||
        fail "the uploaded package is damaged; the old release is still running"

    STEP=unpack
    tar -xzf releases/incoming/release.tar.gz -C "$next" >>"$DETAIL" 2>&1 ||
        fail "the package could not be unpacked; the old release is still running"
    for item in $ITEMS; do
        [ -e "$next/$item" ] || fail "the package has no $item; the old release is still running"
    done

    STEP=htaccess
    if [ -f public/.htaccess ]; then
        blocks=$(cpanel_blocks public/.htaccess) ||
            fail "public/.htaccess has a cPanel BEGIN line without an END line; nothing was replaced"
        # htaccess.next: what an interrupted deploy had just put there.
        live=$(own_lines public/.htaccess)
        [ "$live" = "$(own_lines releases/htaccess.shipped)" ] || [ "$live" = "$(own_lines releases/htaccess.next)" ] ||
            fail "public/.htaccess was changed outside cPanel's marked blocks; nothing was replaced"
        [ -z "$blocks" ] || printf '\n%s\n' "$blocks" >>"$next/public/.htaccess"
    fi
    # What to compare with next time is the package's own file, without cPanel's blocks.
    tar -xzOf releases/incoming/release.tar.gz ./public/.htaccess >releases/htaccess.next

    STEP=maintenance
    # Tolerated: on the first deploy there is no app yet, and a broken one must still be replaceable.
    [ -f artisan ] && "$PHP" artisan down >>"$DETAIL" 2>&1
    mkdir -p storage/framework
    [ -e storage/framework/down ] || echo '{"status":503}' >storage/framework/down

    STEP=swap
    rm -rf "$old"
    mkdir -p "$old/public" public
    : >releases/broken
    for item in $ITEMS; do
        # A file is copied aside and then replaced in one step, so it is never missing.
        if [ -f "$item" ]; then
            run cp "$item" "$old/$item"
        elif [ -e "$item" ]; then
            run mv "$item" "$old/$item"
        fi
        run mv -f "$next/$item" "$item"
    done
    mv -f releases/htaccess.next releases/htaccess.shipped
    mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache

    STEP=maintenance
    artisan down
    STEP=discover
    artisan package:discover
    STEP=migrate
    artisan migrate --force
    STEP=cache
    cache_config
    artisan route:cache
    artisan view:cache
    STEP=storage-link
    [ -e public/storage ] || "$PHP" artisan storage:link >>"$DETAIL" 2>&1 ||
        log "WARNING storage:link failed (the site works; files on the public disk will not show)"
    STEP=up
    artisan up
    rm -rf "$next" releases/incoming releases/broken releases/failed
}

case $JOB in
deploy) deploy ;;
seed)
    [ -f artisan ] || fail "nothing is installed yet"
    cache_config
    seed
    ;;
wipe)
    STEP=checks
    [ -f artisan ] || fail "nothing is installed yet"
    [ "$(head -n 1 .wipe-running | tr -d ' \r')" = "$(env_value DB_DATABASE)" ] ||
        fail "the file does not contain the database name from .env; nothing was wiped"
    ID=database
    STEP=wipe
    cache_config
    artisan down
    artisan migrate:fresh --force
    seed
    STEP=up
    # A half-installed release (failed or killed after the swap began) stays down until a good deploy.
    [ -e releases/broken ] || artisan up
    ;;
esac

rm -f ".$JOB-running" ".$JOB-failed"
log "OK $JOB $ID"
