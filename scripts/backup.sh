#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-./backups}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
FILENAME="${BACKUP_DIR}/funaos_${TIMESTAMP}.sql.gz"

mkdir -p "${BACKUP_DIR}"

echo "[FunaOS] Creating compressed PostgreSQL backup -> ${FILENAME}"
docker compose exec -T postgres pg_dump -U "${DB_USERNAME:-funaos}" "${DB_DATABASE:-funaos}" | gzip > "${FILENAME}"
sha256sum "${FILENAME}" > "${FILENAME}.sha256"

echo "[FunaOS] Backup complete and checksummed."
