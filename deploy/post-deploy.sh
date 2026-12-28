#!/bin/bash
# TEST SITE ONLY. Run by a cPanel cron job every minute:
#   /bin/bash /home/CPUSER/v2test/deploy/post-deploy.sh /opt/cpanel/ea-php83/root/usr/bin/php
# It does nothing until one of these files exists in the app folder:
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
# The only paths a deploy replaces. public/.htaccess stays last (see swap).
ITEMS="app bootstrap config database resources routes vendor artisan composer.json composer.lock
public/build public/index.php public/favicon.png public/logo.svg public/robots.txt public/.htaccess"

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

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >>"$LOG"; }
fail() {
    log "FAILED $JOB $ID at step '$STEP': $1"
    mv -f ".$JOB-running" ".$JOB-failed"
    exit 1
}
trap 'fail "the script was interrupted"' HUP INT TERM
run() { "$@" >>"$DETAIL" 2>&1 || fail "see storage/logs/deploy-detail.log"; }
artisan() { run "$PHP" artisan "$@" --no-interaction; }
env_value() { sed -n "s/^$1=//p" .env | tail -n 1 | tr -d "\"' \r"; }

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
    local next=releases/next old=releases/previous item blocks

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
    cp "$next/public/.htaccess" releases/htaccess.next
    if [ -f public/.htaccess ]; then
        blocks=$(cpanel_blocks public/.htaccess) ||
            fail "public/.htaccess has a cPanel BEGIN line without an END line; nothing was replaced"
        [ "$(own_lines public/.htaccess)" = "$(own_lines releases/htaccess.shipped)" ] ||
            fail "public/.htaccess was changed outside cPanel's marked blocks; nothing was replaced"
        [ -z "$blocks" ] || printf '\n%s\n' "$blocks" >>"$next/public/.htaccess"
    fi

    STEP=maintenance
    # Tolerated: on the first deploy there is no app yet, and a broken one must still be replaceable.
    [ -f artisan ] && "$PHP" artisan down >>"$DETAIL" 2>&1

    STEP=swap
    rm -rf "$old"
    mkdir -p "$old/public" public
    for item in $ITEMS; do
        if [ -e "$item" ]; then run mv "$item" "$old/$item"; fi
        run mv "$next/$item" "$item"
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
    artisan config:cache
    artisan route:cache
    artisan view:cache
    STEP=storage-link
    [ -e public/storage ] || "$PHP" artisan storage:link >>"$DETAIL" 2>&1 ||
        log "WARNING storage:link failed (the site works; files on the public disk will not show)"
    STEP=up
    artisan up
    rm -rf "$next" releases/incoming
}

case $JOB in
deploy) deploy ;;
seed)
    [ -f artisan ] || fail "nothing is installed yet"
    seed
    ;;
wipe)
    STEP=checks
    [ -f artisan ] || fail "nothing is installed yet"
    [ "$(head -n 1 .wipe-running | tr -d ' \r')" = "$(env_value DB_DATABASE)" ] ||
        fail "the file does not contain the database name from .env; nothing was wiped"
    ID=database
    STEP=wipe
    artisan down
    artisan migrate:fresh --force
    seed
    STEP=up
    artisan up
    ;;
esac

rm -f ".$JOB-running" ".$JOB-failed"
log "OK $JOB $ID"
