# Release Train & Version Compatibility Matrix

This document defines the release cycle, compatibility matrix, and deprecation policies across the P2P Copier polyrepo ecosystem.

---

## 1. Ecosystem Version Matrix

| Component | Repository | Current Version | Compatibility Target | Notes |
|---|---|---|---|---|
| **Web Relay Application** | `PC-to-Phone-Copier-WebApp` | `v2.2.0` | API `/api/v1/` | Caddy 2.8, PHP 8.3-FPM / CodeIgniter 4, Redis 7, MinIO S3 |
| **Android Mobile Client** | `PC-to-Phone-Copier-App` | `v2.1.0` | API `/api/v1/` | SDK 24–35 / Kotlin 1.9 / Java 11 / Room / ML Kit |
| **Database Schema** | `db_p2p_copier` | Latest Migrations | WebApp `v2.2.0` | MySQL 8.4 LTS InnoDB |

---

## 2. Compatibility Guarantees

1. **Forward Compatibility**:
   - The Android client ignores unexpected fields in JSON responses via Gson's lenient parsing.
   - The WebApp server accepts extra telemetry keys without failing requests.
2. **Breaking Change Protocol**:
   - Any modification that removes or renames a field in `docs/api/contract.md` constitutes a breaking change.
   - Breaking changes require bumping the API prefix to `/api/v2/`.
   - The backend must maintain `/api/v1/` routes until active Android client releases transition.

---

## 3. Release Checklist (`dev` → `main`)

Before merging `dev` into `main` and tagging a release:

1. [ ] **Migrations Tested**: Forward and rollback migrations verified via `php spark migrate --all`.
2. [ ] **Verification Passed**: `vendor/bin/phpunit` and `bash scripts/smoke-test.sh` pass cleanly.
3. [ ] **Contract Validated**: `docs/api/contract.md` and `docs/api/openapi.yaml` match `app/Config/Routes.php`.
4. [ ] **Doc Linter Verified**: `python3 scripts/lint-docs.py .` passes with zero errors.
5. [ ] **Version Tagged**: After merging `dev` → `main`, tag the release (`git tag -a v2.2.0 -m "Release v2.2.0"`).
