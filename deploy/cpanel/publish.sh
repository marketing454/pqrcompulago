#!/usr/bin/env bash
set -euo pipefail

release_dir=$1
port=${CPANEL_PORT:-22}
if [[ ! ${CPANEL_HOST:-} =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ ]] ||
   [[ ! ${CPANEL_USER:-} =~ ^[a-zA-Z][a-zA-Z0-9_-]*$ ]] ||
   [[ ! $port =~ ^[0-9]{1,5}$ ]] || (( 10#$port < 1 || 10#$port > 65535 )) ||
   [[ ! ${CPANEL_DOCUMENT_ROOT:-} =~ ^(/[A-Za-z0-9_][A-Za-z0-9_./-]*)$ ]] ||
   [[ "/${CPANEL_DOCUMENT_ROOT}/" == *"/../"* ]] ||
   [[ ! ${PQR_SITE_URL:-} =~ ^https://[A-Za-z0-9.-]+/?$ ]] ||
   [[ -z ${CPANEL_SSH_KEY:-} || -z ${CPANEL_KNOWN_HOSTS:-} ]]; then
    echo 'Revisa las variables y los secretos de GitHub Actions para cPanel.' >&2
    exit 1
fi

auth_dir=$(mktemp -d)
trap 'rm -f -- "$auth_dir/key" "$auth_dir/known_hosts" "$auth_dir/headers"; rmdir -- "$auth_dir"' EXIT
umask 077
printf '%s\n' "$CPANEL_SSH_KEY" > "$auth_dir/key"
printf '%s\n' "$CPANEL_KNOWN_HOSTS" > "$auth_dir/known_hosts"
unset CPANEL_SSH_KEY CPANEL_KNOWN_HOSTS

ssh_opts=(
    -p "$port"
    -i "$auth_dir/key"
    -o BatchMode=yes
    -o IdentitiesOnly=yes
    -o ConnectTimeout=15
    -o StrictHostKeyChecking=yes
    -o "UserKnownHostsFile=$auth_dir/known_hosts"
)
target="$CPANEL_USER@$CPANEL_HOST"

ssh "${ssh_opts[@]}" "$target" sh -s -- "$CPANEL_DOCUMENT_ROOT" <<'REMOTE'
set -eu
directory=$(realpath -e -- "$1")
account=$(realpath -e -- "$HOME")
if [ "$(dirname "$directory")" != "$account" ] || [ ! -d "$directory" ] || [ ! -w "$directory" ]; then
    echo 'La raíz del portal debe ser una carpeta propia directamente dentro de la cuenta cPanel.' >&2
    exit 1
fi
if [ ! -r "$account/pqr-config.php" ]; then
    echo 'Falta la configuración privada pqr-config.php en la carpeta de la cuenta.' >&2
    exit 1
fi
command -v rsync >/dev/null
REMOTE

printf -v rsync_ssh '%q ' ssh "${ssh_opts[@]}"
umask 022
rsync -a --delay-updates --no-owner --no-group --exclude='public/uploads/***' \
    -e "$rsync_ssh" "$release_dir/" "$target:${CPANEL_DOCUMENT_ROOT%/}/"

health_url="${PQR_SITE_URL%/}/health.php"
status=$(curl --silent --show-error --connect-timeout 10 --max-time 20 \
    --retry 3 --retry-delay 2 --retry-all-errors \
    --dump-header "$auth_dir/headers" \
    --output /dev/null --write-out '%{http_code}' "$health_url")
if [[ $status != 204 ]]; then
    echo "El portal respondió HTTP $status en health.php tras actualizar." >&2
    exit 1
fi
revision=$(awk 'tolower($1) == "x-pqr-revision:" { sub(/\r$/, "", $2); print $2 }' "$auth_dir/headers" | tail -n 1)
if [[ $revision != "$GITHUB_SHA" ]]; then
    echo 'El portal respondió, pero no está sirviendo el commit recién publicado.' >&2
    exit 1
fi
echo 'Portal actualizado y verificado por HTTPS.'
