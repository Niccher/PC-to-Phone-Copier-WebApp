# P2P Copier WebApp

[![Status](https://img.shields.io/badge/Status-Work_in_Progress-orange.svg)](CONTRIBUTING.md)
[![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3_FPM_%7C_CI4-777BB4.svg)](composer.json)
[![Caddy](https://img.shields.io/badge/Caddy-2.8-1F88C0.svg)](Caddyfile)
[![Docker](https://img.shields.io/badge/Docker-6_Containers-2496ED.svg)](docker-compose.yml)
[![Companion App](https://img.shields.io/badge/Android_Client-P2P--Copier--App-3DDC84.svg)](https://github.com/Niccher/PC-to-Phone-Copier-App)

> **Status: Work in Progress (WIP) · Hobby Project (Built to Scale) · Contributors Welcome!**  
> P2P Copier started as a personal hobby project, but its containerized stack (Caddy, PHP-FPM, MySQL 8.4, Redis 7, MinIO S3) is engineered to scale cleanly for larger file volumes and multi-device workloads. Fellow coders are very welcome to help — see [CONTRIBUTING.md](CONTRIBUTING.md) (`dev` → `main` workflow).

A **CodeIgniter 4** backend relay server and web UI pairing desktop browsers with the [P2P Copier Android App](https://github.com/Niccher/PC-to-Phone-Copier-App) for bidirectional file, text, OCR, and QR data sharing over local networks or cloud hosts.

**If you only need to deploy and run the system, this page is enough.**  
Software engineers & contributors: see [docs/README.md](docs/README.md) and [AGENTS.md](AGENTS.md).

---

## Key Capabilities & Feature Matrix

| Capability | Details | Status |
| :--- | :--- | :---: |
| **1-Tap QR Device Pairing** | Landing page renders an expiring Redis-backed pairing QR code scanned by the Android client | Implemented |
| **Real-Time Browser Updates (SSE)** | Redis 7 Pub/Sub + Server-Sent Events push newly uploaded files, text snippets, and OCR extractions live to browsers | Implemented |
| **S3-Backed File Relay** | Uploads stream to MinIO S3 (`p2p-storage`) with Caddy reverse-proxying `/s3` downloads | Implemented |
| **Rate Limiting & Session TTL** | Redis 7 manages pairing token expiration, API rate limits, and lightweight session state | Implemented |
| **Unified Caddy Edge Proxy** | Single entry point (`:80` / `:443`) routing Web UI, `/api/v1/*`, `/s3`, and `/logs/` cleanly | Implemented |
| **Automated Smoke Testing** | Includes `scripts/smoke-test.sh` and baseline PHPUnit config/routing tests | Implemented |

---

## High-Level Two-Repo Architecture

```mermaid
flowchart LR
    subgraph Clients["Clients"]
        Browser["Desktop Browser\nWeb UI · SSE Live Feed"]
        Phone["P2P-Copier-App (Android)\nRetrofit · ZXing QR · ML Kit OCR"]
    end

    Caddy["p2p-gateway (:80 / :443)\nCaddy 2.8 Edge Reverse Proxy"]

    subgraph Backend["Container Services (hosts-shared-network)"]
        CI4["p2p-webapp (:9000)\nPHP 8.3-FPM + CodeIgniter 4"]
        Redis[("p2p-cache (:6379)\nRedis 7 TTL, Rate Limits & SSE")]
        MinIO[("p2p-storage (:9000/:9001)\nMinIO S3 Object Storage")]
        MySQL[("p2p-db (:3306)\nMySQL 8.4 LTS · db_p2p_copier")]
        Dozzle["p2p-monitor (:8080)\nDozzle v8.12.2 (/logs/)"]
    end

    Browser <-->|"HTTP / SSE"| Caddy
    Phone <-->|"REST /api/v1/*"| Caddy
    Caddy -->|"FastCGI :9000"| CI4
    Caddy -->|"Proxy /s3"| MinIO
    Caddy -->|"Proxy /logs/"| Dozzle
    CI4 <-->|"Pub/Sub & Cache"| Redis
    CI4 <-->|"PDO :3306"| MySQL
    CI4 <-->|"S3 SDK"| MinIO
```

> **Strict Boundary:** `P2P_Copier_App` communicates **exclusively** through `p2p-gateway` → `p2p-webapp` (`/api/v1/*`). Internal `p2p-db`, `p2p-cache`, and `p2p-storage` containers are never exposed directly to mobile clients.

---

## Tech Stack Summary

| Layer | Technology | Role |
| :--- | :--- | :--- |
| **Edge Proxy** | Caddy `2.8-alpine` (`p2p-gateway`) | TLS termination, FastCGI routing, `/s3` and `/logs/` reverse proxy |
| **Web & API** | PHP 8.3-FPM + CodeIgniter 4 (`p2p-webapp`) | Web UI, QR pairing, `/api/v1/*` mobile relay, S3 upload/download |
| **Database** | MySQL 8.4 LTS (`p2p-db`) | Relational metadata for paired devices, text items, and file records |
| **Cache & SSE** | Redis 7 Alpine (`p2p-cache`) | Pairing token TTL, rate limiting, and SSE Pub/Sub fan-out |
| **Object Storage** | MinIO (`RELEASE.2024-06-13T22-53-53Z`, `p2p-storage`) | S3-compatible file storage for transferred payloads |
| **Container Logs** | Dozzle (`v8.12.2`, `p2p-monitor`) | Real-time browser container log stream at `/logs/` |

---

## Prerequisites

- **Git**, **Docker Engine 24+**, and **Docker Compose v2** (Linux, macOS, or Windows WSL2)

---

## Quick Start & Deployment

```bash
# 1. Clone the repository
git clone https://github.com/Niccher/PC-to-Phone-Copier-WebApp.git
cd PC-to-Phone-Copier-WebApp

# 2. Initialize environment configuration
cp .env.example .env

# 3. Deploy and start all 6 containers
bash scripts/deploy.sh

# 4. Verify containers are running and healthy
docker compose ps
curl -s http://localhost/api/v1/ping
```

5. Open `http://localhost` in your desktop browser and scan the displayed QR code using [P2P Copier Android App](https://github.com/Niccher/PC-to-Phone-Copier-App).
6. Stop cleanly when finished:
   ```bash
   docker compose down
   ```

---

## Configuration & Ports Reference

| Core Component | Container | Endpoint / Port | Role / Health Check |
| :--- | :--- | :--- | :--- |
| **Web UI & QR Pairing** | `p2p-gateway` | `http://localhost` (`:80` / `:443`) | Caddy edge proxy & QR landing page |
| **REST API** | `p2p-webapp` | `http://localhost/api/v1/ping` | Returns JSON `{"status": "online"}` |
| **S3 Storage** | `p2p-storage` | `http://localhost/s3` & `/minio-console` | S3 object store & admin console |
| **Cache / SSE** | `p2p-cache` | Internal `:6379` | `redis-cli ping` → `PONG` |
| **Database** | `p2p-db` | Internal `:3306` | MySQL 8.4 database `db_p2p_copier` |
| **Container Logs** | `p2p-monitor` | `http://localhost/logs/` | Real-time Dozzle log viewer |

| Key Environment Variable | Default | Purpose |
| :--- | :--- | :--- |
| `CI_ENVIRONMENT` | `development` | Runtime mode (`development` / `production`) |
| `app.baseURL` | `http://localhost/` | Public application base URL |
| `database.default.hostname` | `p2p-db` | Internal MySQL service hostname |
| `redis.hostname` | `p2p-cache` | Internal Redis service hostname |
| `s3.endpoint` / `s3.public_endpoint` | `http://p2p-storage:9000` / `http://localhost/s3` | Internal vs. public S3 URLs |

Full configuration reference: [docs/user/configuration.md](docs/user/configuration.md).

---

## Verification & Testing Commands

Run these checks locally before committing or opening a pull request:

```bash
# Validate Composer & PHP syntax
composer validate --no-check-publish
find app tests -name '*.php' -print0 | xargs -0 -r -n1 php -l

# Run PHPUnit suite (includes baseline config & routing smoke tests)
./vendor/bin/phpunit

# Run live stack smoke test (when containers are up)
bash scripts/smoke-test.sh

# Validate Compose & documentation
docker compose config --quiet
python3 scripts/lint-docs.py
mkdocs build --strict
```

---

## Troubleshooting Quick Reference

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| Port `80` or `443` in use | Conflicting host Apache/Nginx server | Stop conflicting web server before starting `p2p-gateway` |
| Database connection refused on first boot | MySQL still initializing volume | Wait ~20 seconds and retry `docker compose ps` |
| Upload/cache permission denied | `writable/` directory permissions | Run `chmod -R 775 writable` (or fix ownership inside `p2p-webapp`) |

Detailed troubleshooting: [docs/user/troubleshooting.md](docs/user/troubleshooting.md).

---

## Project Layout & Documentation Map

```text
P2P Copier WebApp/
├── app/                  # CodeIgniter 4 controllers, models, S3/Redis services, views
├── public/               # Webroot & static assets
├── tests/                # PHPUnit test suite (unit/HealthAndConfigTest.php)
├── docker/               # Supporting container configs
├── scripts/              # deploy.sh, smoke-test.sh, bump-version.sh, lint-docs.py
├── docs/                 # Architecture, API contract, pairing flows, ADRs, user guides
├── Caddyfile             # Edge proxy routing for WebApp, /s3, and /logs/
├── docker-compose.yml    # 6-container orchestration on hosts-shared-network
└── AGENTS.md             # Ground-truth boundaries & commands for AI coding agents
```

| Audience | Document |
| :--- | :--- |
| **Engineers (Start Here)** | [docs/README.md](docs/README.md) · [AGENTS.md](AGENTS.md) |
| **Architecture & Pairing** | [docs/architecture/overview.md](docs/architecture/overview.md) · [docs/architecture/communication.md](docs/architecture/communication.md) |
| **API Contract** | [docs/api/contract.md](docs/api/contract.md) |
| **Paired Android Client** | [PC-to-Phone-Copier-App](https://github.com/Niccher/PC-to-Phone-Copier-App) |
| **Governance & Releases** | [CONTRIBUTING.md](CONTRIBUTING.md) · [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) · [SECURITY.md](SECURITY.md) · [CHANGELOG.md](CHANGELOG.md) |

---

## Roadmap, Contributing & License

- **Branch Workflow:** Stage Pull Requests against `dev` (`dev` → `main` for tagged releases).
- **License:** Released under the [MIT License](LICENSE).
