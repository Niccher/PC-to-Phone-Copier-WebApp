# Pragmatic Stack Evolution & Architecture Enhancements

This document details the architectural evolution of the **P2P Copier** ecosystem. By embracing **Option A: Project-Dedicated Architecture**, the system achieves high concurrency, sub-millisecond pairing, real-time event broadcasting, and container log observability with minimal resource overhead.

---

## 1. Realized Production Architecture (Option A)

```mermaid
flowchart TD
    subgraph Clients["Clients"]
        B["💻 Web Browser"]
        P["📱 Android Client"]
    end

    subgraph Edge["Edge Gateway (:80 / :443)"]
        GW["🌐 p2p-gateway\n(Caddy 2.8 Alpine Auto-TLS)"]
    end

    subgraph Stack["Isolated Compose Network (hosts-shared-network)"]
        GW -->|"Static Assets (.js, .css)"| FS["Volume: /var/www/html/public\n(Direct Caddy File Server)"]
        GW -->|"FastCGI :9000 (flush_interval -1)"| FPM["⚡ p2p-webapp\n(PHP 8.3 FPM Alpine + OPcache)"]
        GW -->|"Reverse Proxy /logs/*"| DZ["📊 p2p-monitor\n(Dozzle Log Engine)"]
        GW -->|"Reverse Proxy /s3/*"| S3["📦 p2p-storage\n(MinIO S3 Engine)"]

        FPM <-->|"TTL Pairing & SSE Pub/Sub (:6379)"| RD[("⚡ p2p-cache\n(Redis 7 Alpine)")]
        FPM <-->|"Metadata & Audit (:3306)"| DB[("🗄️ p2p-db\n(MySQL 8.4 LTS)")]
        FPM <-->|"Object Storage API (:9000)"| S3
        DZ -.->|"Read Container Logs"| SOCK["/var/run/docker.sock:ro"]
    end

    B <-->|HTTP / SSE| GW
    P <-->|REST API| GW
```

---

## 2. Implemented Technologies & Benefits

### A. Caddy Gateway (`p2p-gateway`)
- **Image**: `caddy:2.8-alpine`
- **Role**: Edge reverse proxy, static file server, and TLS manager.
- **Port Collision Solution**: Only ports `80` and `443` are exposed to the host OS. All backend services (`p2p-webapp`, `p2p-db`, `p2p-cache`, `p2p-storage`, `p2p-monitor`) communicate internally on `hosts-shared-network`.
- **Dynamic Routing**:
  - `/` & `/api/*`: FastCGI dispatch to `p2p-webapp:9000`.
  - `/logs/*`: Reverse-proxied to Dozzle (`p2p-monitor:8080`).
  - `/s3/*`: Reverse-proxied to MinIO S3 API (`p2p-storage:9000`).
  - `/minio-console/*`: Reverse-proxied to MinIO Admin (`p2p-storage:9001`).

### B. PHP 8.3 FPM Alpine + OPcache (`p2p-webapp`)
- **Image**: Built from `php:8.3-fpm-alpine`.
- **Performance**:
  - Replaced Apache `mod_php` processes (~120–150 MB RAM) with lightweight asynchronous PHP-FPM workers (~30 MB RAM).
  - Configured OPcache in `docker/php/opcache.ini` (`opcache.enable=1`, `opcache.memory_consumption=128`, `opcache.max_accelerated_files=10000`). Pre-compiles PHP scripts to bytecode in RAM for up to 70% latency reduction.
- **Security & CVE Hardening**:
  - Pinned to Alpine security tracks for upstream CVE mitigations (CVE-2024-4577, CVE-2024-8925/8926/8927, CVE-2024-9026).
  - Hardened in `docker/php/security.ini` with `expose_php = Off`, `session.cookie_httponly = 1`, and `session.cookie_samesite = "Lax"`.

### C. Redis 7 In-Memory Engine (`p2p-cache`)
- **Image**: `redis:7-alpine`
- **Role**: Ephemeral pairing code store and real-time SSE Pub/Sub event bus.
- **Key Workloads**:
  1. **5-Minute Pairing Codes**: `SETEX p2p:pairing:<code> 300 <session_uuid>` ensures codes automatically expire without table locks or database bloat.
  2. **Sub-Millisecond SSE Push**: Replaces the CPU-heavy 2-second MySQL polling loop in `Events.php` with native Redis `SUBSCRIBE` on channel `p2p:events:<session_uuid>`. File and text operations publish reload events instantly.
  3. **Brute-Force Rate Limiting**: `checkRateLimit($clientIp)` enforces a maximum of 20 pairing attempts per minute per IP.
  4. **Graceful Fallback**: If Redis is offline, `RedisService.php` seamlessly delegates pairing operations to MySQL `tbl_pairing_codes`.

### D. Dozzle Container Log Monitor (`p2p-monitor`)
- **Image**: `amir20/dozzle:latest`
- **Role**: Zero-configuration, real-time streaming container log viewer.
- **Resource Footprint**: Consumes $<10$ MB of RAM and negligible CPU.
- **Access**: Available at `http://<IP>/logs/` via Caddy reverse proxy without opening separate host ports.

### E. MinIO S3 Storage (`p2p-storage`)
- **Image**: `minio/minio:latest`
- **Role**: S3-compatible binary storage for uploaded files and QR codes.
- **Persistence**: Data isolated to `minio-data` Docker volume.

### F. MySQL 8.4 LTS Database (`p2p-db`)
- **Image**: `mysql:8.4`
- **Role**: Authoritative relational data store for device pairing history, security audit records, and file metadata.
- **Persistence**: Data isolated to `mysql-data` Docker volume.

---

## 3. Standardized Port & Routing Matrix

| Container | Image | Internal Port | Host Port | Route |
| :--- | :--- | :--- | :--- | :--- |
| **`p2p-gateway`** | `caddy:2.8-alpine` | `80`, `443` | **`80`, `443`** | `http://<IP>` / `https://<DOMAIN>` |
| **`p2p-webapp`** | `p2p-copier-webapp` | `9000` | *Internal* | FastCGI via Gateway |
| **`p2p-monitor`** | `amir20/dozzle:latest` | `8080` | *Internal* | `http://<IP>/logs/` |
| **`p2p-storage`** | `minio/minio:latest` | `9000`, `9001` | *Internal* | `http://<IP>/s3/` & `/minio-console/` |
| **`p2p-cache`** | `redis:7-alpine` | `6379` | *Internal* | `p2p-cache:6379` |
| **`p2p-db`** | `mysql:8.4` | `3306` | *Internal* | `p2p-db:3306` |
