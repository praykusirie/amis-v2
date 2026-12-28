#!/bin/bash
# Builds release.tar.gz and its checksum for the TEST site.
# Run after `composer install --no-dev` and `npm run build`, with HTPASSWD_PATH set.
# usage: assemble.sh <output folder>
# Only committed files are taken (git archive), never the working folder: it can hold .env or real school data.
set -euo pipefail

out=${1:?usage: assemble.sh <output folder>}
: "${HTPASSWD_PATH:?}"
[[ $HTPASSWD_PATH =~ ^/[A-Za-z0-9._/-]+$ && $HTPASSWD_PATH != *..* ]] || {
    echo "DEPLOY_HTPASSWD_PATH must be a full server path without spaces, such as /home/name/.htpasswds/folder/passwd" >&2
    exit 1
}
cd "$(dirname "$0")/.."
[ -f vendor/autoload.php ] && [ -f public/build/manifest.json ] || {
    echo "Run composer install and npm run build first." >&2
    exit 1
}

rm -rf "$out/release"
mkdir -p "$out/release"
git archive HEAD app bootstrap config database resources/views routes artisan composer.json composer.lock \
    public/index.php public/.htaccess public/favicon.png public/logo.svg public/robots.txt | tar -x -C "$out/release"
cp -R vendor "$out/release/"
cp -R public/build "$out/release/public/"
{
    sed "s|__HTPASSWD_PATH__|$HTPASSWD_PATH|" deploy/htaccess-staging-auth
    git show HEAD:public/.htaccess
} >"$out/release/public/.htaccess"

tar -czf "$out/release.tar.gz" -C "$out/release" .
(cd "$out" && sha256sum release.tar.gz >release.tar.gz.sha256)
