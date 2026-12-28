#!/bin/bash
# Fails if the package holds something that must never reach the server, or misses the staging password block.
# usage: verify-release.sh <release.tar.gz>
set -euo pipefail

package=${1:?usage: verify-release.sh <release.tar.gz>}
repo=$(cd "$(dirname "$0")/.." && pwd)
die() {
    echo "Package rejected: $1" >&2
    exit 1
}

list=$(tar -tzf "$package" | sed 's|^\./||')
forbidden='^\.env|/\.env$|(^|/)\.git/|^(tests|docs|\.claude|node_modules|storage|deploy)/|^public/hot$|^resources/(database|report_cards|js)/|^vendor/(phpunit|pestphp|fakerphp|larastan|mockery)/|^vendor/laravel/(boost|pint|sail|pail)/|^vendor/barryvdh/laravel-debugbar/'
if bad=$(grep -E "$forbidden" <<<"$list"); then
    die "it contains: $(head -n 5 <<<"$bad")"
fi
for needed in vendor/autoload.php public/build/manifest.json public/index.php database/seeders/StagingAdminSeeder.php; do
    grep -qxF "$needed" <<<"$list" || die "$needed is missing"
done

htaccess=$(tar -xzOf "$package" ./public/.htaccess)
normal=$(git -C "$repo" show HEAD:public/.htaccess)
grep -q '^AuthType Basic$' <<<"$htaccess" || die "no password protection in public/.htaccess"
grep -q '^AuthUserFile "/' <<<"$htaccess" || die "AuthUserFile is not a full path"
grep -q '__HTPASSWD_PATH__' <<<"$htaccess" && die "the password file path was not filled in"
[[ $htaccess == *"$normal" ]] || die "the normal Laravel rules are not at the end of public/.htaccess"
grep -q 'AuthType' <<<"$normal" && die "the repository's public/.htaccess (used by production) must not ask for a password"
echo "Package is clean."
