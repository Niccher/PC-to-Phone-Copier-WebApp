# Changelog

All notable changes to the P2P Copier Web Application are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.2.0] - 2026-12-03

### Added
- Option A production container stack: Caddy 2.8 edge reverse proxy (`Caddyfile`), PHP 8.3-FPM Alpine with OPcache (`docker/php/`), Redis 7 (`RedisService`) for pairing codes, rate limiting, and SSE Pub/Sub, MinIO S3 storage, MySQL 8.4 LTS, and Dozzle log monitor (`/logs/`).
- Automated end-to-end smoke test script (`scripts/smoke-test.sh`).
- Public text QR sharing route (`GET /text/view/{uuid}`) and browser batch-delete endpoint (`POST /api/v1/files/web-batch-delete`).

### Security & Hardening
- Enforced strict session ownership (IDOR prevention) across `FileManager`, `Download`, `FilesApi`, `TextsApi`, and `TypeText`, and removed cross-session `'general'` bleed.
- Hardened device identification (`ModDevice::device_check_print`) to match unique device fingerprints/serials instead of generic `(brand, model, manufacturer)`.
- Enabled CodeIgniter `secureheaders` filter globally, rate-limited `POST /api/v1/auth/reactivate`, capped negative `ApiDeviceAuth` cache to 15s, and enforced 5-minute pairing code TTL with Redis consumption.
- Redirected unauthenticated browser navigations to `/` in `SessionAuth` while keeping JSON `401` for API/AJAX requests.

### Fixed
- Fixed browser upload crash (`system_name` NOT NULL violation, dropped metadata/expiration fields, and undefined `$upload_path` cleanup).
- Fixed Android upload crash (`Undefined variable $sess_id` in `FilesApi::upload`) and Android download crash (`file_get_uploaded_files_by_uuid` → `file_get_uploaded_by_file_uuid`).
- Fixed missing `use App\Models\ModVisitors` in `Upload.php`, logout redirect crash (`auth/login.php`), and broken text delete/view links in `TypeText.php`.
- Excluded `/api/v1/events/stream` from Caddy `encode zstd gzip` so SSE events flush immediately; added runtime `writable/` and `public/assets/media/` permission enforcement to `entrypoint.sh`; removed deprecated `opcache.fast_shutdown=1` and legacy `docker-entrypoint.sh`.
- Made file/text soft-deletes transactional without primary-key collisions and streamed downloads/ZIPs directly to prevent PHP memory exhaustion.

## [2.1.0] - 2026-10-22

### Added
- Root `VERSION` file as the single source of truth for application and API versioning.
- Public `GET /api/v1/version` endpoint for client-server compatibility handshakes.
- Global `p2p_version()` helper function.
- Dynamic version badge in the application footer.

### Security & Compatibility
- Pinned Docker base image to `php:8.3.36-apache`, fully patched against critical RCE vulnerabilities CVE-2026-109618 and CVE-2026-109619.
- Eliminated CodeIgniter 4.3.6 fatal crash caused by PHP 8.4 `DateTimeImmutable::createFromTimestamp()` method signature conflict.

### Fixed
- Exempted `api/v1/auth/pair` from strict pre-session `X-Device-UUID` header check in `ApiDeviceAuth.php` to prevent premature 401 rejections during initial device registration.

## [2.0.0] - 2026-10-15

### Added
- Standardized REST API v1 architecture with JSON response envelope.
- S3 / MinIO integration for persistent file attachments.
- Production and development environment profiles with dynamic host IP configuration.
- Dockerized deployment pipeline with health checks.

## [1.0.0] - 2026-08-10

### Added
- Initial release of P2P Copier WebApp running CodeIgniter 4 and Apache HTTPD.
