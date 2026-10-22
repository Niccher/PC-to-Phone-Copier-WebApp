# Changelog

All notable changes to the P2P Copier Web Application are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
