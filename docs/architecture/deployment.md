# Deployment & Container Topology

This document details container configuration, deployment orchestration, and volume persistence in P2P Copier WebApp.

---

## 1. Docker Compose Services

The production deployment relies on `docker-compose.yml` comprising six interconnected services on `hosts-shared-network`:

```mermaid
flowchart TD
    subgraph Network["hosts-shared-network"]
        Gateway["p2p-gateway (Caddy 2.8 :80 / :443)"]
        WebApp["p2p-webapp (PHP 8.3-FPM :9000)"]
        MySQL["p2p-db (MySQL 8.4 :3306)"]
        Redis["p2p-cache (Redis 7 :6379)"]
        MinIO["p2p-storage (MinIO S3 :9000 / :9001)"]
        Dozzle["p2p-monitor (Dozzle Logs :8080)"]
    end

    MySQLVol[("mysql-data Volume")]
    MinIOVol[("minio-data Volume")]
    RedisVol[("redis-data Volume")]

    Gateway -->|FastCGI| WebApp
    Gateway -->|Proxy /logs| Dozzle
    Gateway -->|Proxy /s3 & /minio-console| MinIO
    WebApp -->|Depends on healthy| MySQL
    WebApp -->|Depends on healthy| Redis
    WebApp -->|S3 SDK| MinIO
    MySQL --- MySQLVol
    MinIO --- MinIOVol
    Redis --- RedisVol
```

### Container Details

1. **`p2p-gateway`**:
   - Image: `caddy:2.8-alpine`.
   - Publishes host ports `80:80` and `443:443`.
   - Routes static assets, PHP FastCGI to `p2p-webapp:9000` (with SSE `flush_interval -1` and SSE excluded from `encode`), `/logs*` to Dozzle, and `/s3/*` & `/minio-console*` to MinIO.
2. **`p2p-webapp`**:
   - Built from local `Dockerfile` (`php:8.3-fpm-alpine` + OPcache + Redis + GD + Zip + MySQLi).
   - Entrypoint: executes `entrypoint.sh`, fixes `writable/` and `public/assets/media/` permissions, waits for `p2p-db`, runs `php spark migrate --all`, verifies MinIO bucket, then launches `php-fpm`.
3. **`p2p-db`**:
   - Image: `mysql:8.4` with `mysql-data` volume.
4. **`p2p-cache`**:
   - Image: `redis:7-alpine` with `redis-data` volume (pairing codes, rate limiting, SSE Pub/Sub).
5. **`p2p-storage`**:
   - Image: `minio/minio:latest` with `minio-data` volume.
6. **`p2p-monitor`**:
   - Image: `amir20/dozzle:latest` mounted read-only to `/var/run/docker.sock`.

---

## 2. Startup Lifecycle (`entrypoint.sh`)

```mermaid
sequenceDiagram
    participant Container as p2p-webapp Container
    participant Script as entrypoint.sh
    participant MySQL as p2p-db (MySQL 8.4)
    participant CI4 as Spark Migrations
    participant MinIO as p2p-storage (MinIO)
    participant FPM as PHP-FPM Daemon

    Container->>Script: Run entrypoint.sh on container boot
    Script->>Container: Enforce writable/ & public/assets/media/ permissions
    loop Wait for MySQL PDO readiness
        Script->>MySQL: new PDO('mysql:host=p2p-db;port=3306', ...)
        MySQL-->>Script: Connection accepted
    end
    Script->>CI4: php spark migrate --all
    CI4-->>Script: Migrations executed
    Script->>MinIO: Verify/create p2p-copier-files bucket
    Script->>FPM: exec php-fpm
```

---

## 3. Production Deployment Commands

### Start Deployment
```bash
docker compose up --build -d
```

### Inspect Container Logs
```bash
docker compose logs -f p2p-webapp
```

### Execute Database Migrations Manually
```bash
docker compose exec p2p-webapp php spark migrate --all
```

### Stop Deployment
```bash
docker compose down
```
