# REST API v1 Specification & Contract

This document provides the canonical API contract for the P2P Copier REST API (`/api/v1/`), aligned with `app/Config/Routes.php` and `app/Controllers/Api/v1/`.

---

## 1. Global Conventions

- **Base URL**: `http://<host>/api/v1/` (served via Caddy on port `80` / `443`)
- **Content-Type**: `application/json` (except file uploads which use `multipart/form-data`)
- **Authentication**:
  - **Android endpoints (`device_auth`)**: Identify the device via `X-Device-UUID` header (or `dev_uuid` / `var_dev_uuid` payload field) and scope data by `session_id` or `auth_code_id`.
  - **Browser endpoints (`session_auth`)**: Authenticate via PHP session cookie.

### Standard Response Envelope (`ApiController::respondSuccess`)

```json
{
  "success": true,
  "code": 200,
  "message": "Operation completed successfully",
  "data": {}
}
```

### Standard Error Envelope (`ApiController::respondError`)

```json
{
  "success": false,
  "code": 400,
  "message": "Validation failed or invalid session token",
  "errors": null
}
```

---

## 2. Device & Auth Endpoints

### Ping
- **Endpoint**: `GET /api/v1/ping` (alias: `GET /api/v1/device/ping`)
- **Auth**: None (exempt in `device_auth`)
- **Response (`200 OK`)**:
  ```json
  {
    "success": true,
    "code": 200,
    "message": "P2P Copier Server Ping OK",
    "data": {
      "status": "online",
      "app": "P2P Copier WebApp",
      "version": "2.2.0",
      "api_version": "v1",
      "timestamp": "2026-12-11 12:00:00"
    }
  }
  ```

### Version Info
- **Endpoint**: `GET /api/v1/version`
- **Auth**: None (exempt in `device_auth`)

### Device Registration
- **Endpoint**: `POST /api/v1/device/register`
- **Auth**: None (exempt in `device_auth`)
- **Payload**:
  ```json
  {
    "device_Fingerprint": "a1b2c3d4e5f6",
    "device_Model": "Pixel 8 Pro",
    "device_Brand": "Google",
    "device_Manufacturer": "Google"
  }
  ```
- **Response (`201 Created` / `200 OK` on recovery)**:
  ```json
  {
    "success": true,
    "code": 201,
    "message": "Device registered successfully",
    "data": {
      "dev_uuid": "a1b2c3d4e5f6g7h8",
      "dev_status": "success",
      "dev_message": "created",
      "dev_time": "2026-12-11 12:00:00"
    }
  }
  ```

### Session Pairing
- **Endpoint**: `POST /api/v1/auth/pair`
- **Auth**: `X-Device-UUID` (or `dev_uuid` / `var_dev_uuid`); Redis rate-limited (`20 req / 60s` per IP) with 5-minute code TTL.
- **Payload**:
  ```json
  {
    "dev_uuid": "a1b2c3d4e5f6g7h8",
    "auth_code": "847291",
    "auth_type": "qr_scan"
  }
  ```
- **Response (`200 OK`)**:
  ```json
  {
    "success": true,
    "code": 200,
    "message": "Pairing code verified successfully",
    "data": {
      "auth_status": "True",
      "auth_type": "qr_scan",
      "auth_auth_code": "847291",
      "auth_auth_code_id": "42",
      "auth_session_uuid": "e6a2b851-419b-44ec-9c76-2fef63402421",
      "auth_message": "authenticated",
      "auth_time": "2026-12-11 12:00:00"
    }
  }
  ```

### Session Status
- **Endpoint**: `POST /api/v1/auth/session-status`
- **Payload**: `{ "dev_uuid": "...", "auth_code_id": "42" }`
- **Response (`200 OK`)**: `{ "success": true, "code": 200, "message": "Session active and verified", "data": { "active": true, "auth_status": "True", "auth_code_id": "42", "session_uuid": "..." } }`

---

## 3. Content Transfer & Unified Feed

### Unified Uploaded Feed
- **Endpoint**: `GET|POST /api/v1/uploaded` (alias: `POST /api/v1/uploaded/list`)
- **Auth**: `device_auth`
- **Parameters**: `session_id` (or `auth_code_id` / `var_auth_code_id`)
- **Response (`200 OK`)**: Returns `{ "success": true, "code": 200, "message": "Uploaded items retrieved successfully", "data": { "items": [...], "count": 2 } }` combining files (`is_text: 0`) and texts/OCR/QR (`is_text: 1`) sorted by creation timestamp descending.

### Multipart File Upload
- **Android Client (`device_auth`)**: `POST /api/v1/files` (`Api\v1\FilesApi::upload`)
- **Desktop Browser (`session_auth`)**: `POST /api/v1/files/upload` (`Upload::file_uploaded_by_browser`)
- **Content-Type**: `multipart/form-data`
- **Fields**: `file` (binary payload), `session_id` (active session token), `X-Device-UUID` header (for Android).
- **Storage**: Payloads are streamed to MinIO S3 (`p2p-storage`) with metadata stored in MySQL (`tbl_files`) and a `content_updated` event published via Redis (`p2p-cache`).

### Text / OCR Submission
- **Endpoint**: `POST /api/v1/texts` (`Api\v1\TextsApi::create`)
- **Auth**: `device_auth`
- **Payload**: `{ "session_id": "...", "dev_uuid": "...", "text_content": "Extracted OCR text", "text_source": "OCR" }`

---

## 4. Server-Sent Events (SSE)

- **Endpoint**: `GET /api/v1/events/stream`
- **Auth**: `session_auth` (Browser PHP session cookie)
- **Headers**: `Accept: text/event-stream` (unbuffered via Caddy `flush_interval -1`, excluded from gzip/zstd compression)
- **Events Emitted** (backed by Redis 7 Pub/Sub):
  - `paired`: Emitted when Android pairs with the web session.
  - `content_updated`: Emitted whenever a file or text item is uploaded or deleted.
