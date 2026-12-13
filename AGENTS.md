# P2P Copier WebApp — Agent Ground Truth

## Stack & Layout
- **Role:** Containerized CodeIgniter 4 web application and API gateway paired with `P2P_Copier_App`.
- **Layout:** `app/` (CodeIgniter 4), `public/`, `docker/`, `Caddyfile`, `scripts/` (`deploy.sh`, `bump-version.sh`, `lint-docs.py`, `smoke-test.sh`), `docs/` (`mkdocs.yml`).

## System Boundaries (Two-Repo Arrangement)
- **Core Services (`docker-compose.yml`):** `p2p-gateway` (Caddy), `p2p-webapp` (CI4 PHP-FPM), `p2p-db` (MySQL 8.4), `p2p-cache` (Redis 7), `p2p-storage` (MinIO S3), `p2p-monitor` (Dozzle) on `shared-network`.
- **Client Isolation:** `P2P_Copier_App` communicates **exclusively** through `p2p-gateway` → `p2p-webapp`; never expose `p2p-db`, `p2p-cache`, or `p2p-storage` directly to mobile clients.

## Verification Commands (Run Before Finishing)
- **PHP / CI4:** `composer validate --no-check-publish`, `php -l` on modified files, `./scripts/smoke-test.sh` (when stack is running)
- **Infra & Docs:** `docker compose config --quiet`, `python3 scripts/lint-docs.py`, `mkdocs build --strict`

## Repo-Specific Constraints
- Never commit `.env`, `dist/`, or `vendor/`.
