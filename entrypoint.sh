#!/bin/sh
set -e

# Ensure CI4 runtime writable directories and QR media folder exist with proper permissions
mkdir -p /var/www/html/writable/cache \
         /var/www/html/writable/logs \
         /var/www/html/writable/session \
         /var/www/html/writable/debugbar \
         /var/www/html/writable/uploads \
         /var/www/html/public/assets/media
chown -R www-data:www-data /var/www/html/writable /var/www/html/public/assets/media 2>/dev/null || true
chmod -R 775 /var/www/html/writable /var/www/html/public/assets/media 2>/dev/null || true

# Wait for MySQL to be fully ready (beyond just ping)
echo "Waiting for MySQL to accept connections..."
max_retries=30
DB_HOST="${database_default_hostname:-${DB_HOST:-p2p-db}}"
DB_PASS="${database_default_password:-${DB_PASSWORD:-root_password}}"
count=0
while ! php -r "new PDO('mysql:host=$DB_HOST;port=3306', 'root', '$DB_PASS');" 2>/dev/null; do
    count=$((count + 1))
    if [ "$count" -ge "$max_retries" ]; then
        echo "ERROR: MySQL did not become ready in time. Starting PHP-FPM without migrations."
        exec php-fpm
    fi
    echo "MySQL not ready yet... retrying ($count/$max_retries)"
    sleep 2
done

echo "MySQL is ready!"

# Ensure Composer dependencies (including CodeIgniter framework & AWS S3 SDK) are installed
if [ ! -f "/var/www/html/vendor/codeigniter4/framework/system/bootstrap.php" ]; then
    echo "Installing/updating Composer dependencies..."
    cd /var/www/html
    composer install --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs || echo "WARNING: Composer install encountered an issue."
fi

# Run migrations (safe to run multiple times — only applies pending migrations)
echo "Running database migrations..."
cd /var/www/html
php spark migrate --all 2>&1 || echo "WARNING: Migration encountered an issue. Check logs."

# Ensure S3 / MinIO storage bucket exists and has download policy
echo "Ensuring S3 bucket and download policy are initialized..."
php -r '
require "/var/www/html/vendor/autoload.php";
try {
    $s3Host = getenv("s3.endpoint") ?: "http://p2p-storage:9000";
    $s3 = new Aws\S3\S3Client([
        "version"                 => "latest",
        "region"                  => "us-east-1",
        "endpoint"                => $s3Host,
        "use_path_style_endpoint" => true,
        "credentials"             => [
            "key"    => getenv("s3.access_key") ?: "minio_admin",
            "secret" => getenv("s3.secret_key") ?: "minio_secure_password",
        ],
    ]);
    $bucket = getenv("s3.bucket") ?: "p2p-copier-files";
    if (!$s3->doesBucketExist($bucket)) {
        $s3->createBucket(["Bucket" => $bucket]);
        echo "Created bucket: $bucket\n";
    }
    $policy = json_encode([
        "Version"   => "2012-10-17",
        "Statement" => [[
            "Effect"    => "Allow",
            "Principal" => "*",
            "Action"    => ["s3:GetObject"],
            "Resource"  => ["arn:aws:s3:::$bucket/*"]
        ]]
    ]);
    $s3->putBucketPolicy(["Bucket" => $bucket, "Policy" => $policy]);
    echo "S3 bucket $bucket verified and ready.\n";
} catch (\Throwable $e) {
    echo "Notice: S3 init check: " . $e->getMessage() . "\n";
}
' 2>&1 || true

echo "Initialization complete. Starting PHP-FPM..."
exec php-fpm
