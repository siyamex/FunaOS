#!/usr/bin/env bash
set -euo pipefail

if [ $# -lt 1 ]; then
  echo "Usage: $0 <path-to-backup.sql.gz>"
  exit 1
fi

BACKUP_FILE="$1"
if [ ! -f "${BACKUP_FILE}" ]; then
  echo "Backup file not found: ${BACKUP_FILE}"
  exit 1
fi

if [ -f "${BACKUP_FILE}.sha256" ]; then
  echo "[FunaOS] Verifying backup checksum..."
  sha256sum -c "${BACKUP_FILE}.sha256"
fi

echo "[FunaOS] Restoring ${BACKUP_FILE} into PostgreSQL..."
gunzip -c "${BACKUP_FILE}" | docker compose exec -T postgres psql -U "${DB_USERNAME:-funaos}" -d "${DB_DATABASE:-funaos}"
echo "[FunaOS] Restore complete. Run 'docker compose exec backend php artisan migrate --force' if upgrading."
