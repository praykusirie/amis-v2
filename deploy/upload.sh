#!/bin/bash
# Uploads the package by FTPS with plain curl. Needs FTP_HOST, FTP_USER, FTP_PASSWORD, FTP_PATH, RELEASE_ID.
# usage: upload.sh <folder holding release.tar.gz and release.tar.gz.sha256>
# Never add -v/--verbose or --insecure: the first would print the password, the second turns off certificate checking.
set -euo pipefail

pkg=${1:?usage: upload.sh <package folder>}
here=$(cd "$(dirname "$0")" && pwd)
: "${FTP_HOST:?}" "${FTP_USER:?}" "${FTP_PASSWORD:?}" "${FTP_PATH:?}" "${RELEASE_ID:?}"

case "/$FTP_PATH/" in
*/../* | *[!A-Za-z0-9._/-]*)
    echo "DEPLOY_FTP_PATH must be a plain folder path without '..'." >&2
    exit 1
    ;;
esac
path=${FTP_PATH#/}
path=${path%/}
path=${path:+$path/}
base="ftp://$FTP_HOST/$path"

# The login goes to curl through stdin, so it never appears in the process list or the log.
ftp() {
    local login="$FTP_USER:$FTP_PASSWORD"
    login=${login//\\/\\\\}
    login=${login//\"/\\\"}
    printf 'user = "%s"\nssl-reqd\nsilent\nshow-error\nconnect-timeout = 30\n' "$login" | curl -K - "$@"
}

code=0
ftp "${base}.deploy-target" -o /dev/null || code=$?
if [ "$code" = 60 ]; then
    echo "The server's certificate does not match DEPLOY_FTP_HOST. Nothing was uploaded." >&2
    echo "Do not turn checking off: ask the host which name is on the FTP certificate." >&2
    exit 1
elif [ "$code" != 0 ]; then
    echo "Could not read .deploy-target in the target folder (curl error $code). Nothing was uploaded." >&2
    exit 1
fi

# A marker left from an earlier run must not start a job while files are still arriving.
ftp "$base" -Q "*DELE ${path}.deploy-pending" -o /dev/null

ftp -T "$pkg/release.tar.gz" --ftp-create-dirs "${base}deploy-incoming/release.tar.gz"
ftp -T "$pkg/release.tar.gz.sha256" "${base}deploy-incoming/release.tar.gz.sha256"
# Uploaded beside the running script, then renamed over it.
ftp -T "$here/post-deploy.sh" --ftp-create-dirs "${base}deploy/post-deploy.sh.new" \
    -Q "-RNFR post-deploy.sh.new" -Q "-RNTO post-deploy.sh"

marker=$(mktemp)
trap 'rm -f "$marker"' EXIT
echo "$RELEASE_ID" >"$marker"
ftp -T "$marker" "${base}.deploy-pending"
echo "Uploaded $RELEASE_ID. The server installs it within a minute."
