# FunaOS — Deployment, Upgrade & Backup Guide

## 1. Production Docker Deployment

1. Copy `.env.example` to `.env` and set strong random credentials for `DB_PASSWORD`, `MEILISEARCH_KEY`, and `APP_KEY`.
2. Build and launch the stack:
   ```bash
   docker compose up -d --build
   docker compose exec backend php artisan key:generate
   docker compose exec backend php artisan migrate --force
   docker compose exec backend php artisan db:seed --class=CorePlatformSeeder
   ```
3. Place a TLS-terminating reverse proxy (Caddy or Nginx + Certbot) in front of port `8080`, enforcing HTTPS (`Strict-Transport-Security`), HTTP/2, and firewall rules restricting `5432` (PostgreSQL), `6379` (Redis), and `7700` (Meilisearch) to private Docker networks.

## 2. Automated Backup & Restore

- Create checksummed PostgreSQL backups:
  ```bash
  ./scripts/backup.sh
  ```
- Verify integrity and restore from backup:
  ```bash
  ./scripts/restore.sh ./backups/funaos_20261201_120000.sql.gz
  ```

## 3. Zero-Data-Loss Upgrade Procedure

1. Run `./scripts/backup.sh` before any upgrade.
2. Pull new release artifacts and rebuild containers (`docker compose build`).
3. Enable maintenance mode (`php artisan down`), run `php artisan migrate --force`, clear/warm caches (`php artisan optimize`), and bring the platform back online (`php artisan up`).
4. Verify `/api/v1/system/health` and `/api/v1/audit-logs/verify`.
