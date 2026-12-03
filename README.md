# P2P Copier WebApp

A CodeIgniter 4 backend relay server pairing desktop browsers with the Android client for peer-to-peer file, text, OCR, and QR data sharing over local networks.

Stack: Caddy 2.8, PHP 8.3-FPM (Alpine), Redis 7, MinIO S3, MySQL 8.4 LTS, Dozzle.

```mermaid
flowchart LR
    subgraph Clients["Clients"]
        Browser["💻 Desktop Browser<br/>(Web UI / SSE)"]
        Phone["📱 Android Client<br/>(Retrofit / ML Kit)"]
    end

    subgraph Gateway["Edge Reverse Proxy (:80 / :443)"]
        Caddy["p2p-gateway<br/>(Caddy 2.8 Auto-TLS)"]
    end

    subgraph Backend["Container Services (hosts-shared-network)"]
        CI4["p2p-webapp<br/>(PHP 8.3 FPM + OPcache)"]
        Redis["p2p-cache<br/>(Redis 7 Ephemeral & SSE)"]
        Dozzle["p2p-monitor<br/>(Dozzle Logs /logs/)"]
        MinIO["p2p-storage<br/>(MinIO S3 /s3/)"]
        MySQL[("p2p-db<br/>(MySQL 8.4 LTS)")]
    end

    Browser <-->|HTTP / SSE| Caddy
    Phone <-->|REST API| Caddy
    Caddy -->|FastCGI| CI4
    Caddy -->|Proxy| Dozzle
    Caddy -->|Proxy| MinIO
    CI4 <-->|Pub/Sub & Cache| Redis
    CI4 <-->|PDO| MySQL
    CI4 <-->|S3 SDK| MinIO
```

**If you only need to run the system, this page is enough.**  
Software engineers: [docs/README.md](docs/README.md).

## What “running” looks like

| Component | Container Name | URL / Endpoint | Port | Health Check / Dev Login |
|-----------|----------------|----------------|------|--------------------------|
| Web UI | `p2p-gateway` | http://localhost | 80 | Landing pairing page with QR code |
| REST API | `p2p-webapp` | http://localhost/api/v1/ping | 80 | Returns JSON `status: "online"` |
| Container Logs | `p2p-monitor` | http://localhost/logs/ | 80 | Real-time streaming container logs |
| S3 Storage | `p2p-storage` | http://localhost/s3 | 80 | S3-compatible object storage proxy |
| MinIO Console | `p2p-storage` | http://localhost/minio-console | 80 | User: `minio_admin` / Pass: `minio_secure_password` |
| In-Memory Cache | `p2p-cache` | Internal Docker (:6379) | 6379 | `redis-cli ping` -> `PONG` |
| MySQL Database | `p2p-db` | Internal Docker (:3306) | 3306 | Internal DB: `db_p2p_copier` |

## Prerequisites

- Git
- Docker Engine & Docker Compose v2 (or Docker Desktop)
- Linux / macOS / Windows with WSL2

## Setup and run

From a fresh machine, numbered, copy-pasteable:

1. Clone the repository:
   ```bash
   git clone https://github.com/niccher/P2P_Copier_WebApp.git
   cd "P2P Copier WebApp"
   ```
2. Copy the environment configuration template:
   ```bash
   cp .env.example .env
   ```
3. One-click deploy and start the container stack:
   ```bash
   bash scripts/deploy.sh
   ```
4. Verify all containers are running and healthy:
   ```bash
   docker compose ps
   ```
5. Open the Web UI at [http://localhost](http://localhost) (Port 80).
6. When finished, stop the stack:
   ```bash
   docker compose down
   ```

## Configuration users may change

| Variable | Default | Purpose |
|----------|---------|---------|
| `CI_ENVIRONMENT` | `development` | Environment mode (`development` / `production`) |
| `app.baseURL` | `http://localhost/` | Web application base URL |
| `database.default.hostname` | `p2p-db` | MySQL service name (`p2p-db`) |
| `database.default.database` | `db_p2p_copier` | Active MySQL database name |
| `redis.hostname` | `p2p-cache` | Redis service name (`p2p-cache`) |
| `s3.endpoint` | `http://p2p-storage:9000` | S3 API endpoint for container communication |
| `s3.public_endpoint` | `http://localhost/s3` | Public S3 endpoint for direct downloads |

Full configuration reference: [docs/user/configuration.md](docs/user/configuration.md).

## Something went wrong?

- **Port 80 or 443 in use**: Stop conflicting web servers (e.g. system Apache or Nginx) before launching Caddy.
- **Database connection failure**: Wait 20 seconds on first run while MySQL initializes its storage volume and seeds tables.
- **Upload folder permission denied**: Ensure `writable/` is writable: `chmod -R 777 writable`.

Detailed troubleshooting: [docs/user/troubleshooting.md](docs/user/troubleshooting.md).

## Sibling Ecosystem Repositories

| Component | Responsibility | Repository URL | Documentation |
|---|---|---|---|
| **Android App** | Kotlin/Java Client (ML Kit OCR, ZXing QR) | [P2P_Copier_App](https://github.com/niccher/PC-to-Phone-Copier-App) | [docs/](https://github.com/niccher/PC-to-Phone-Copier-App/tree/main/docs) |
| **Web App** | CodeIgniter 4 Relay Server & Web UI | [P2P Copier WebApp](https://github.com/niccher/P2P_Copier_WebApp) | [docs/](docs/README.md) |

## Software engineers

- Master Index: [docs/README.md](docs/README.md)
- Architecture Overview: [docs/architecture/overview.md](docs/architecture/overview.md)
- Stack Evolution & Tradeoffs: [docs/architecture/stack-evolution.md](docs/architecture/stack-evolution.md)
- Communication & Pairing: [docs/architecture/communication.md](docs/architecture/communication.md)
- Database & Schemas: [docs/architecture/data-and-storage.md](docs/architecture/data-and-storage.md)
- API Contract: [docs/api/contract.md](docs/api/contract.md)
- CodeIgniter 4 Service Guide: [docs/services/codeigniter.md](docs/services/codeigniter.md)
- Making Changes Safely: [docs/engineering/making-changes.md](docs/engineering/making-changes.md)
