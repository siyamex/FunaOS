# FunaOS — Deployment, Upgrade & Backup Guide

## 1. Local Full-Stack Docker Development (`docker-compose.yml`)

For local container development with live Vite hot reload and editable volume mounts:

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate --force
docker compose exec backend php artisan db:seed --class=CorePlatformSeeder
```

## 2. Production Docker & Nginx Deployment (`docker-compose.prod.yml`)

The production stack compiles static React/Vite assets into an immutable Nginx container (`infrastructure/docker/nginx/Dockerfile.prod` + `infrastructure/nginx/prod.conf`), runs PHP 8.4-FPM with JIT + OPcache (`infrastructure/docker/php/Dockerfile.prod` + `opcache.ini`), and runs dedicated `worker` (Redis queue) and `scheduler` (`funaos:run-alerts`) services alongside PostgreSQL 17, Redis 7, Meilisearch, and MinIO over an isolated bridge network:

1. Create `.env` from the production template and generate strong random secrets for `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD`, `MEILISEARCH_KEY`, and `AWS_SECRET_ACCESS_KEY`:
   ```bash
   cp .env.production.example .env
   ```
2. Build and launch all production services:
   ```bash
   docker compose --env-file .env -f docker-compose.prod.yml up -d --build
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan migrate --force
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan db:seed --class=CorePlatformSeeder
   ```
3. Verify container health endpoints:
   - Nginx static + SPA healthcheck: `GET /healthz` (`200 ok`)
   - Laravel application healthcheck: `GET /up` & `GET /api/v1/system/health`
4. Place a TLS-terminating reverse proxy (Caddy or Nginx + Certbot) in front of `NGINX_PORT` (`8080` by default) enforcing HTTPS (`Strict-Transport-Security`), HTTP/2, and restricting database/cache ports (`5432`, `6379`, `7700`, `9000`) to the internal Docker network (`docker-compose.prod.yml` does not expose internal ports publicly).

## 3. Automated Backup & Restore

- Create checksummed PostgreSQL backups (pass `COMPOSE_FILE=docker-compose.prod.yml` in production):
  ```bash
  COMPOSE_FILE=docker-compose.prod.yml ./scripts/backup.sh
  ```
- Verify integrity and restore from backup:
  ```bash
  COMPOSE_FILE=docker-compose.prod.yml ./scripts/restore.sh ./backups/funaos_20261201_120000.sql.gz
  ```

## 4. Zero-Data-Loss Upgrade Procedure

1. Run `COMPOSE_FILE=docker-compose.prod.yml ./scripts/backup.sh` before any upgrade.
2. Pull the release commit and rebuild immutable images:
   ```bash
   docker compose --env-file .env -f docker-compose.prod.yml build
   ```
3. Enable maintenance mode, apply migrations, refresh caches, and restart services:
   ```bash
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan down
   docker compose --env-file .env -f docker-compose.prod.yml up -d
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan migrate --force
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan optimize
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan up
   ```
4. Verify `/healthz`, `/api/v1/system/health`, and `/api/v1/audit-logs/verify`.
