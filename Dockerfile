FROM php:8.3-fpm-alpine

# Use official precompiled PHP extension installer binary (no compiling from source)
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# Install precompiled PHP extensions & dependencies instantly (including Redis and OPcache)
RUN install-php-extensions intl mysqli pdo_mysql zip gd redis opcache

# Copy custom PHP OPcache and Security configurations
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/docker-php-ext-opcache.ini
COPY docker/php/security.ini /usr/local/etc/php/conf.d/security.ini

# Set working directory
WORKDIR /var/www/html

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Copy project files
COPY . /var/www/html

# Install Composer dependencies (bypass legacy lock requirements for PHP 8.4 runtime)
RUN composer update aws/aws-sdk-php --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs || composer install --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs

# Set permissions for writable directory (create it if not exists)
RUN mkdir -p /var/www/html/writable /var/www/html/public/assets/media \
    && chown -R www-data:www-data /var/www/html/writable /var/www/html/public/assets/media \
    && chmod -R 775 /var/www/html/writable /var/www/html/public/assets/media

# Copy and set entrypoint script
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
EXPOSE 9000
