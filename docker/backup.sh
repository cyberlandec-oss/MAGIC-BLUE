#!/bin/sh
# Database + uploads backup. Usage: backup.sh once | loop
# A dump is written under a temporary name, verified, and only then renamed, so
# an interrupted run never leaves something that looks like a good backup.
set -eu

BACKUP_ROOT="${BACKUP_ROOT:-/backups}"
STORAGE_ROOT="${STORAGE_ROOT:-/storage}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
umask 077

run_once() {
    stamp=$(date -u +%Y%m%dT%H%M%SZ)
    db="${BACKUP_ROOT}/db-${stamp}.dump"
    files="${BACKUP_ROOT}/storage-${stamp}.tar.gz"

    pg_dump --format=custom --no-owner --file="${db}.partial" || return 1
    pg_restore --list "${db}.partial" >/dev/null || return 1
    mv "${db}.partial" "${db}" || return 1

    # storage/app holds uploads; the oauth keys sign the API tokens.
    set -- app
    for key in oauth-private.key oauth-public.key; do
        if [ -f "${STORAGE_ROOT}/${key}" ]; then
            set -- "$@" "${key}"
        fi
    done
    tar -czf "${files}.partial" -C "${STORAGE_ROOT}" "$@" || return 1
    mv "${files}.partial" "${files}" || return 1

    # Prune only after a complete new backup exists.
    find "${BACKUP_ROOT}" -maxdepth 1 -type f \
        \( -name 'db-*.dump' -o -name 'storage-*.tar.gz' -o -name '*.partial' \) \
        -mtime "+${RETENTION_DAYS}" -exec rm -f {} +
    echo "[backup] ok ${stamp}"
}

case "${1:-once}" in
    once)
        run_once
        ;;
    loop)
        while true; do
            if run_once; then
                sleep 86400
            else
                echo "[backup] FAILED; retrying in 10 minutes" >&2
                sleep 600
            fi
        done
        ;;
    *)
        echo "usage: backup.sh once|loop" >&2
        exit 2
        ;;
esac
