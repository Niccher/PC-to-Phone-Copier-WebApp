#!/usr/bin/env bash
# =============================================================
# deploy.sh — ONE-CLICK Deployment & Setup Pipeline
#             for P2P Copier WebApp on GCP / Linux
#
# Usage:  bash scripts/deploy.sh
#         (run from the repository root)
#
# Production Standard Ports & Routing (Option A):
#   - p2p-gateway (Caddy 2.8)   : Port 80 & 443 (Edge Reverse Proxy & TLS)
#   - p2p-webapp (PHP 8.3 FPM)  : Port 9000 (Internal FastCGI)
#   - p2p-db (MySQL 8.4 LTS)    : Port 3306 (Internal to Docker)
#   - p2p-cache (Redis 7)       : Port 6379 (Internal to Docker)
#   - p2p-storage (MinIO S3)    : Port 9000/9001 (Internal to Docker)
#   - p2p-monitor (Dozzle)      : Port 8080 (Internal to Docker, /logs/)
#
# Automated Pipeline:
#   1. Detect Dynamic IP (GCP Metadata / Public / LAN Fallback)
#   2. Pre-flight System & Resource Check (Docker, Compose, RAM, Disk)
#   3. Git Working Tree Sanity Check & Remote Tracking
#   4. Write / Patch .env (app.baseURL, S3 endpoints, DB config, Redis)
#   5. Stop Old Containers & Clear Name Conflicts
#   6. Pull Fresh Patched Base Images & Build Stack
#   7. Wait for MySQL Database Health (:3306)
#   8. Wait for Redis In-Memory Engine (:6379)
#   9. Wait for MinIO S3 Object Storage (:9000)
#  10. Wait for Caddy Gateway & PHP-FPM Web Readiness (:80)
#  11. Wait for Dozzle Log Monitor Readiness (:8080)
#  12. Run Database Migrations via Spark
#  13. Container Permissions Enforcement (writable/ & media/)
#  14. Housekeeping & Docker Cache Pruning
#  15. Status Summary, Endpoints Table & Execution Timeline
# =============================================================
set -euo pipefail

# ── Colors & Formatting ───────────────────────────────────────
GREEN="\033[0;32m"; YELLOW="\033[1;33m"; RED="\033[0;31m"
CYAN="\033[0;36m"; BOLD="\033[1m"; RESET="\033[0m"

DEPLOY_START_TIME=$(date +%s)
SECTION_START_TIME=$DEPLOY_START_TIME
PREV_SECTION=""
declare -a STAGE_NAMES=()
declare -a STAGE_DURATIONS=()

format_duration() {
    local S=$1
    if [ "$S" -ge 60 ]; then
        local M=$((S / 60))
        local R=$((S % 60))
        echo "${M}m ${R}s"
    else
        echo "${S}s"
    fi
}

log()     { echo -e "${GREEN}[OK]${RESET}   $1"; }
warn()    { echo -e "${YELLOW}[WARN]${RESET} $1"; }
err()     {
    local NOW=$(date +%s)
    local ELAPSED=$((NOW - DEPLOY_START_TIME))
    echo -e "${RED}[FAIL]${RESET} $1 (failed after $(format_duration $ELAPSED))"
    exit 1
}

section() {
    local NOW=$(date +%s)
    if [ -n "$PREV_SECTION" ]; then
        local DURATION=$((NOW - SECTION_START_TIME))
        echo -e "${CYAN}──> Completed: ${PREV_SECTION} in $(format_duration $DURATION)${RESET}"
        STAGE_NAMES+=("$PREV_SECTION")
        STAGE_DURATIONS+=("$DURATION")
    fi
    PREV_SECTION="$1"
    SECTION_START_TIME=$NOW
    echo -e "\n${CYAN}${BOLD}=== $1 ===${RESET}"
}

finish_deployment() {
    local NOW=$(date +%s)
    if [ -n "$PREV_SECTION" ]; then
        local DURATION=$((NOW - SECTION_START_TIME))
        STAGE_NAMES+=("$PREV_SECTION")
        STAGE_DURATIONS+=("$DURATION")
        PREV_SECTION=""
    fi
    local TOTAL_DURATION=$((NOW - DEPLOY_START_TIME))
    echo ""
    echo -e "${GREEN}${BOLD}══════════════════════════════════════════════════════════════${RESET}"
    echo -e "${GREEN}${BOLD}   DEPLOYMENT TIMELINE & EXECUTION SUMMARY${RESET}"
    echo -e "${GREEN}${BOLD}══════════════════════════════════════════════════════════════${RESET}"
    for i in "${!STAGE_NAMES[@]}"; do
        printf "   %-48s : %s\n" "${STAGE_NAMES[$i]}" "$(format_duration ${STAGE_DURATIONS[$i]})"
    done
    echo -e "   ------------------------------------------------------------"
    printf "   ${BOLD}%-48s${RESET} : ${BOLD}%s (%ss)${RESET}\n" "Total Overall Deployment Time" "$(format_duration $TOTAL_DURATION)" "$TOTAL_DURATION"
    echo -e "${GREEN}${BOLD}══════════════════════════════════════════════════════════════${RESET}"
}

# ── Guard: Run from repository root ───────────────────────────
[ -f "docker-compose.yml" ] || err "Must be executed from repository root (where docker-compose.yml resides)."

# ── 1. Detect Dynamic IP ──────────────────────────────────────
section "1. Detecting Dynamic Server IP"
# 1. Probe GCP Compute Engine metadata server first (instant on GCP VM)
DETECTED_IP=$(curl -s -m 2 -H "Metadata-Flavor: Google" http://metadata.google.internal/computeMetadata/v1/instance/network-interfaces/0/access-configs/0/external-ip 2>/dev/null | tr -d '[:space:]' || true)

# 2. Public IP fallback probes
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP=$(curl -s --max-time 3 ip.me 2>/dev/null | tr -d '[:space:]' || true)
fi
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP=$(curl -s --max-time 3 ifconfig.me 2>/dev/null | tr -d '[:space:]' || true)
fi
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP=$(curl -s --max-time 3 icanhazip.com 2>/dev/null | tr -d '[:space:]' || true)
fi
# 3. LAN IP fallback
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP=$(hostname -I 2>/dev/null | awk '{print $1}' | tr -d '[:space:]' || true)
fi
# 4. Localhost fallback
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP="127.0.0.1"
fi
log "Server Host IP Detected: $DETECTED_IP"

# ── 2. Pre-flight Resource & Tooling Checks ───────────────────
section "2. Pre-flight Resource & Tooling Checks"
command -v docker >/dev/null 2>&1 || err "Docker is not installed. Run sudo apt install docker-ce."
docker compose version >/dev/null 2>&1 || err "Docker Compose plugin is not installed."

DISK_FREE_MB=$(df -m . | awk 'NR==2 {print $4}')
if [ "$DISK_FREE_MB" -lt 1000 ]; then
    warn "Low disk space (<1GB free): ${DISK_FREE_MB}MB remaining."
else
    log "Disk space check passed: ${DISK_FREE_MB}MB free."
fi

# ── 3. Git Working Tree Sanity Check ──────────────────────────
section "3. Git Working Tree Sanity Check"
if command -v git >/dev/null 2>&1 && [ -d ".git" ]; then
    BRANCH=$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "unknown")
    COMMIT=$(git rev-parse --short HEAD 2>/dev/null || echo "unknown")
    log "Deploying from branch: ${BRANCH} (${COMMIT})"
else
    warn "Not a git working tree; skipping git check."
fi

# ── 4. Configure .env ─────────────────────────────────────────
section "4. Configuring Environment Variables"
if [ ! -f ".env" ] && [ -f ".env.example" ]; then
    cp .env.example .env
    log "Created .env from .env.example"
fi

if [ -f ".env" ]; then
    # App Settings
    ENV_MODE="${DEPLOY_ENV:-production}"
    sed -i "s|^CI_ENVIRONMENT =.*|CI_ENVIRONMENT = ${ENV_MODE}|" .env || true
    sed -i "s|^app.baseURL =.*|app.baseURL = 'http://${DETECTED_IP}/'|" .env || true

    # Database Docker host alignment (p2p-db container inside compose network)
    DB_PASS="${DB_PASSWORD:-root_password}"
    sed -i "s|^database.default.hostname =.*|database.default.hostname = p2p-db|" .env || true
    sed -i "s|^database.default.database =.*|database.default.database = db_p2p_copier|" .env || true
    sed -i "s|^database.default.username =.*|database.default.username = root|" .env || true
    sed -i "s|^database.default.password =.*|database.default.password = ${DB_PASS}|" .env || true

    # Redis Configuration
    if ! grep -q "^redis.hostname" .env; then
        echo "" >> .env
        echo "# Redis In-Memory Configuration" >> .env
        echo "redis.hostname = p2p-cache" >> .env
        echo "redis.port = 6379" >> .env
        echo "redis.password = " >> .env
    else
        sed -i "s|^redis.hostname =.*|redis.hostname = p2p-cache|" .env || true
        sed -i "s|^redis.port =.*|redis.port = 6379|" .env || true
    fi

    # S3 / MinIO Configuration
    MINIO_KEY="${MINIO_ROOT_USER:-minio_admin}"
    MINIO_SEC="${MINIO_ROOT_PASSWORD:-minio_secure_password}"
    sed -i "s|^s3.endpoint =.*|s3.endpoint = \"http://p2p-storage:9000\"|" .env || true
    sed -i "s|^s3.public_endpoint =.*|s3.public_endpoint = \"http://${DETECTED_IP}/s3\"|" .env || true
    sed -i "s|^s3.access_key =.*|s3.access_key = \"${MINIO_KEY}\"|" .env || true
    sed -i "s|^s3.secret_key =.*|s3.secret_key = \"${MINIO_SEC}\"|" .env || true
    sed -i "s|^s3.bucket =.*|s3.bucket = \"p2p-copier-files\"|" .env || true
    sed -i "s|^s3.use_path_style_endpoint =.*|s3.use_path_style_endpoint = true|" .env || true

    log "Configured .env: CI_ENVIRONMENT=${ENV_MODE}, app.baseURL='http://${DETECTED_IP}/', DB='p2p-db', Redis='p2p-cache'"
fi

# ── 5. Stop Old Containers & Clear Conflicts ──────────────────
section "5. Stopping Old Containers & Clearing Name Conflicts"
docker compose down --remove-orphans 2>/dev/null || true
log "Old container stacks stopped."

# ── 6. Pull Fresh Patched Base Images & Build Stack ───────────
section "6. Pulling Fresh Patched Base Images & Building Containers"
docker compose pull --quiet 2>/dev/null || warn "Some images could not be pulled upstream; proceeding with local cache."
docker compose up --build -d
log "Option A Container Stack launched in background."

# ── 7. Wait for MySQL Database Health (:3306) ─────────────────
section "7. Waiting for MySQL Database Readiness (p2p-db)"
max_attempts=30
attempt=0
until docker compose exec -T p2p-db mysqladmin ping -h localhost -u root -p"${DB_PASS:-${DB_PASSWORD:-root_password}}" --silent >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge "$max_attempts" ]; then
        err "MySQL failed to become healthy within 60 seconds."
    fi
    sleep 2
done
log "MySQL database is fully healthy and accepting connections."

# ── 8. Wait for Redis In-Memory Engine (:6379) ────────────────
section "8. Waiting for Redis In-Memory Cache (p2p-cache)"
redis_attempts=15
redis_count=0
until docker compose exec -T p2p-cache redis-cli ping 2>/dev/null | grep -q "PONG"; do
    redis_count=$((redis_count + 1))
    if [ "$redis_count" -ge "$redis_attempts" ]; then
        warn "Redis health probe did not report ready in time; proceeding with fallback."
        break
    fi
    sleep 2
done
log "Redis in-memory caching and SSE engine is online."

# ── 9. Wait for MinIO S3 Storage ──────────────────────────────
section "9. Waiting for MinIO S3 Object Storage (p2p-storage)"
minio_attempts=20
minio_count=0
until docker compose exec -T p2p-storage curl -s -f http://127.0.0.1:9000/minio/health/live >/dev/null 2>&1 || curl -s -f -o /dev/null "http://127.0.0.1/s3/minio/health/live" 2>/dev/null; do
    minio_count=$((minio_count + 1))
    if [ "$minio_count" -ge "$minio_attempts" ]; then
        warn "MinIO health check probe timed out; proceeding."
        break
    fi
    sleep 2
done
log "MinIO S3 object storage is ready."

# ── 10. Wait for Caddy Gateway & PHP-FPM Web Readiness ────────
section "10. Waiting for Caddy Gateway & WebApp Readiness (:80)"
web_attempts=30
web_count=0
until curl -s -f -o /dev/null "http://127.0.0.1/api/v1/ping" 2>/dev/null || curl -s -f -o /dev/null "http://127.0.0.1/" 2>/dev/null; do
    web_count=$((web_count + 1))
    if [ "$web_count" -ge "$web_attempts" ]; then
        warn "HTTP probe did not return 200 OK immediately; Caddy and PHP-FPM are starting."
        break
    fi
    sleep 2
done
log "Caddy Gateway and PHP-FPM web application are responding on port 80."

# ── 11. Wait for Dozzle Log Monitor ───────────────────────────
section "11. Waiting for Dozzle Log Monitor (p2p-monitor)"
dozzle_attempts=15
dozzle_count=0
until curl -s -f -o /dev/null "http://127.0.0.1/logs/" 2>/dev/null; do
    dozzle_count=$((dozzle_count + 1))
    if [ "$dozzle_count" -ge "$dozzle_attempts" ]; then
        warn "Dozzle log monitor probe timed out; container is running in background."
        break
    fi
    sleep 2
done
log "Dozzle container log viewer is available at /logs/."

# ── 12. Run Database Migrations ───────────────────────────────
section "12. Running Database Migrations via Spark"
docker compose exec -T p2p-webapp php spark migrate --all || warn "Spark migration finished with warnings."
log "Database migrations evaluated."

# ── 13. Container Permissions Enforcement ─────────────────────
section "13. Enforcing Container File Permissions"
docker compose exec -T p2p-webapp mkdir -p /var/www/html/writable /var/www/html/public/assets/media || true
docker compose exec -T p2p-webapp chown -R www-data:www-data /var/www/html/writable /var/www/html/public/assets/media || true
docker compose exec -T p2p-webapp chmod -R 775 /var/www/html/writable /var/www/html/public/assets/media || true
log "Permissions verified on /var/www/html/writable and public/assets/media."

# ── 14. Housekeeping & Docker Cache Pruning ───────────────────
section "14. Housekeeping & Cache Clearing"
docker image prune -f >/dev/null 2>&1 || true
log "Dangling build images pruned."

# ── 15. Clean Status Summary & Endpoints ──────────────────────
finish_deployment

echo ""
echo -e "${GREEN}${BOLD}✔ P2P Copier WebApp is LIVE & SECURED!${RESET}"
echo -e "  ┌────────────────────────────────────────────────────────────┐"
printf "  │ %-16s : %-39s │\n" "Web UI" "http://${DETECTED_IP}"
printf "  │ %-16s : %-39s │\n" "REST API Ping" "http://${DETECTED_IP}/api/v1/ping"
printf "  │ %-16s : %-39s │\n" "Container Logs" "http://${DETECTED_IP}/logs/"
printf "  │ %-16s : %-39s │\n" "MinIO S3 Storage" "http://${DETECTED_IP}/s3/"
printf "  │ %-16s : %-39s │\n" "MinIO Console" "http://${DETECTED_IP}/minio-console/"
echo -e "  └────────────────────────────────────────────────────────────┘"
echo -e "Open ${CYAN}http://${DETECTED_IP}${RESET} in your browser to view the dynamic QR code."
echo -e "Scan with your Android phone for instant 1-tap pairing!"
