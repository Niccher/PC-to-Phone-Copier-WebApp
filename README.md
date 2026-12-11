# P2P Copier WebApp

> **Status: Work in Progress (WIP) · Hobby Project (Built to Scale) · Contributors Welcome!**  
> P2P Copier started as a personal hobby project, but its containerized stack (Caddy, PHP-FPM, MySQL 8.4, Redis 7, MinIO S3) is engineered to scale cleanly for larger file volumes and multi-device workloads. Fellow coders are very welcome to help — see [CONTRIBUTING.md](CONTRIBUTING.md) (`dev` → `main` workflow).

A CodeIgniter 4 backend relay server pairing desktop browsers with the [P2P Copier Android App](https://github.com/Niccher/PC-to-Phone-Copier-App) for peer-to-peer file, text, OCR, and QR data sharing over local networks or cloud hosts.

**Tech Stack:** Caddy 2.8 (Edge Proxy) · PHP 8.3-FPM + CodeIgniter 4 (API & Web UI) · MySQL 8.4 LTS (Metadata) · Redis 7 (Pairing TTL, Rate Limits & SSE Pub/Sub) · MinIO S3 (Object Storage) · Dozzle (Live Container Logs).

```mermaid
flowchart LR
    subgraph Clients["Clients"]
        Browser["Desktop Browser<br/>(Web UI / SSE)"]
        Phone["Android Client<br/>(Retrofit / ML Kit)"]
    end
    subgraph Gateway["Edge Reverse Proxy (:80 / :443)"]
        Caddy["p2p-gateway<br/>(Caddy 2.8)"]
    end
    subgraph Backend["Container Services (hosts-shared-network)"]
        CI4["p2p-webapp<br/>(PHP 8.3-FPM + CI4)"]
        Redis["p2p-cache<br/>(Redis 7 TTL & SSE)"]
        Dozzle["p2p-monitor<br/>(Dozzle /logs/)"]
        MinIO["p2p-storage<br/>(MinIO S3 /s3/)"]
        MySQL[("p2p-db<br/>(MySQL 8.4 LTS)")]
    end
    Browser <-->|HTTP / SSE| Caddy
    Phone <-->|REST API v1| Caddy
    Caddy -->|FastCGI :9000| CI4
    Caddy -->|Proxy :8080| Dozzle
    Caddy -->|Proxy :9000/:9001| MinIO
    CI4 <-->|Pub/Sub & Cache| Redis
    CI4 <-->|PDO :3306| MySQL
    CI4 <-->|S3 SDK| MinIO
```

**If you only need to run the system, this page is enough.**  
Software engineers: [docs/README.md](docs/README.md).

## What “running” looks like

| Component | Container | URL / Endpoint | Port | Role / Health Check |
|-----------|-----------|----------------|------|---------------------|
| Web UI | `p2p-gateway` | http://localhost | 80 | Caddy edge proxy & QR pairing landing page |
| REST API | `p2p-webapp` | http://localhost/api/v1/ping | 80 | Returns JSON `status: "online"` |
| Container Logs | `p2p-monitor` | http://localhost/logs/ | 80 | Real-time streaming container logs (Dozzle) |
| S3 Storage | `p2p-storage` | http://localhost/s3 | 80 | S3-compatible object storage proxy (MinIO) |
| MinIO Console | `p2p-storage` | http://localhost/minio-console | 80 | Default: `minio_admin` / `minio_secure_password` |
| Cache / SSE | `p2p-cache` | Internal Docker (`p2p-cache`) | 6379 | `redis-cli ping` → `PONG` |
| Database | `p2p-db` | Internal Docker (`p2p-db`) | 3306 | Internal MySQL DB: `db_p2p_copier` |

## Prerequisites

- Git
- Docker Engine & Docker Compose v2 (or Docker Desktop)
- Linux / macOS / Windows with WSL2

## Setup and run

From a fresh machine, numbered, copy-pasteable:

1. Clone the repository:
   ```bash
   git clone https://github.com/Niccher/PC-to-Phone-Copier-WebApp.git
   cd PC-to-Phone-Copier-WebApp
   ```
2. Copy the environment configuration template:
   ```bash
   cp .env.example .env
   ```
3. Deploy and start all 6 containers:
   ```bash
   bash scripts/deploy.sh
   ```
4. Verify containers are running and healthy:
   ```bash
   docker compose ps
   ```
5. Open [http://localhost](http://localhost) and scan the QR code with the Android app.
6. Stop the stack when finished:
   ```bash
   docker compose down
   ```

## Configuration users may change

| Variable | Default | Purpose |
|----------|---------|---------|
| `CI_ENVIRONMENT` | `development` | Environment mode (`development` / `production`) |
| `app.baseURL` | `http://localhost/` | Web application base URL |
| `database.default.hostname` | `p2p-db` | MySQL container hostname |
| `redis.hostname` | `p2p-cache` | Redis container hostname |
| `s3.endpoint` | `http://p2p-storage:9000` | Internal S3 endpoint for container-to-container I/O |
| `s3.public_endpoint` | `http://localhost/s3` | Public S3 endpoint for browser/mobile downloads |

Full configuration reference: [docs/user/configuration.md](docs/user/configuration.md).

## Something went wrong?

- **Port 80 or 443 in use**: Stop conflicting web servers (Apache/Nginx) before launching Caddy.
- **Database connection failure**: Wait ~20s on first boot while MySQL initializes its volume.
- **Upload/cache permission denied**: Run `chmod -R 775 writable`.

Detailed troubleshooting: [docs/user/troubleshooting.md](docs/user/troubleshooting.md).

## Sibling Ecosystem Repositories

| Component | Responsibility | Repository | Documentation |
|-----------|----------------|------------|---------------|
| **Web App** | CodeIgniter 4 Relay Server, Web UI & Container Stack | [PC-to-Phone-Copier-WebApp](https://github.com/Niccher/PC-to-Phone-Copier-WebApp) | [docs/](docs/README.md) |
| **Android App** | Kotlin/Java Client (ML Kit OCR, ZXing QR, Room, Retrofit) | [PC-to-Phone-Copier-App](https://github.com/Niccher/PC-to-Phone-Copier-App) | [docs/](https://github.com/Niccher/PC-to-Phone-Copier-App/tree/main/docs) |

## Software engineers & Contributors

- Master Index: [docs/README.md](docs/README.md)
- Architecture & Containers: [docs/architecture/overview.md](docs/architecture/overview.md)
- Communication & Pairing: [docs/architecture/communication.md](docs/architecture/communication.md)
- API Contract: [docs/api/contract.md](docs/api/contract.md)
- Contributing (`dev` → `main`): [CONTRIBUTING.md](CONTRIBUTING.md) · [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) · [SECURITY.md](SECURITY.md) · [LICENSE](LICENSE) (MIT)
