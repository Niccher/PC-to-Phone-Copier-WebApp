# Architecture Overview

This document describes the high-level system architecture, C4 container model, and trust boundaries of the P2P Copier ecosystem.

---

## 1. System Context & Containers

The P2P Copier system consists of two primary applications: the **CodeIgniter 4 WebApp** (relay server and web interface) and the **Android Native App** client.

```mermaid
flowchart LR
    subgraph Clients["Client Tier"]
        Browser["Desktop Web Browser\n(HTML5 / JS / SSE)"]
        Android["Android Device / Emulator\n(Retrofit / ML Kit)"]
    end

    subgraph Gateway["Edge Proxy (:80 / :443)"]
        Caddy["p2p-gateway\n(Caddy 2.8)"]
    end

    subgraph Backend["Relay Server Tier (hosts-shared-network)"]
        CI4["p2p-webapp\n(PHP 8.3-FPM + OPcache)"]
        Redis["p2p-cache\n(Redis 7 Pub/Sub & Cache)"]
        Dozzle["p2p-monitor\n(Dozzle Logs /logs/)"]
    end

    subgraph Storage["Persistence Tier"]
        DB[("p2p-db\n(MySQL 8.4 LTS)")]
        S3[("p2p-storage\n(MinIO S3 /s3/)")]
    end

    Browser -->|HTTP / SSE| Caddy
    Android -->|REST API v1| Caddy
    Caddy -->|FastCGI| CI4
    Caddy -->|Proxy| Dozzle
    Caddy -->|Proxy| S3
    CI4 <-->|Pub/Sub & TTL| Redis
    CI4 -->|MySQLi / PDO| DB
    CI4 -->|AWS S3 SDK| S3
```

---

## 2. Container Inventory & Runtime Mapping

| Container / Component | Repository / Folder | Runtime / Base Image | Published Port | Responsibility |
|---|---|---|---|---|
| `p2p-gateway` | `Caddyfile` | `caddy:2.8-alpine` | `80:80`, `443:443` | Edge reverse proxy, static file serving, FastCGI gateway, and route proxy for `/logs/`, `/s3/`, and `/minio-console/`. |
| `p2p-webapp` | `.` (Root) | `php:8.3-fpm-alpine` (`Dockerfile`) | Internal `:9000` | Serves CodeIgniter 4 UI, REST API v1 endpoints, session pairing, and SSE updates. |
| `p2p-db` | Volume `mysql-data` | `mysql:8.4` | Internal `:3306` | Relational storage for devices, paired sessions, uploaded file metadata, text entries, and audit logs. |
| `p2p-cache` | Volume `redis-data` | `redis:7-alpine` | Internal `:6379` | Ephemeral pairing code TTLs, IP rate limiting, and real-time SSE Pub/Sub broadcasting. |
| `p2p-storage` | Volume `minio-data` | `minio/minio:latest` | Internal `:9000`, `:9001` | S3-compatible object storage for active and trashed file payloads. |
| `p2p-monitor` | Docker Socket (RO) | `amir20/dozzle:latest` | Internal `:8080` | Real-time container log viewer proxied at `/logs/`. |
| `P2P_Copier_App` | Sibling repo (`P2P_Copier_App`) | Android SDK 24–35 (JVM 11) | N/A (Client) | Mobile client providing on-device ML Kit OCR, ZXing QR scanning, biometrics, and file/text transfers. |

---

## 3. Trust Boundaries & Security Model

```mermaid
flowchart TD
    subgraph PublicUntrusted["Public / Local Network Tier"]
        BrowserUI["Web Browser Client"]
        PhoneApp["Android App Client"]
    end

    subgraph GatewayBoundary["Authentication Boundary"]
        SessionFilter["session_auth Filter\n(Cookie Session Gate)"]
        DeviceFilter["device_auth Filter\n(Device UUID & Pairing Check)"]
    end

    subgraph ProtectedCore["Protected Application Core"]
        FilesService["File Upload & Stream Management"]
        TextsService["Text & OCR Sync Engine"]
        StorageEngine["MySQL 8.4 + MinIO S3 + Redis 7"]
    end

    BrowserUI -->|Session Cookie| SessionFilter
    PhoneApp -->|X-Device-UUID / POST dev_uuid| DeviceFilter
    SessionFilter --> ProtectedCore
    DeviceFilter --> ProtectedCore
    ProtectedCore --> StorageEngine
```

1. **Browser Trust Boundary (`session_auth`)**:
   - The desktop browser navigates to `/`, which issues a secure PHP session.
   - Access to `/home`, `/api/v1/events/stream`, and `/saved/*` requires an active session cookie.
2. **Android Trust Boundary (`device_auth`)**:
   - The mobile client registers its hardware fingerprint via `/api/v1/device/register` to acquire a `dev_uuid`.
   - Requests to `/api/v1/*` must submit valid device identity and active pairing tokens verified against `tbl_paired_sessions`.
3. **Data Isolation**:
   - Queries to `tbl_files` and `tbl_texts` are strictly scoped by `session_uuid`. Unpaired devices cannot read or modify another session's data.
