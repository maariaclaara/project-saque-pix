FROM hyperf/hyperf:8.2-alpine-v3.18-swoole

# Set working directory
WORKDIR /var/www

# Install required extensions and tools
RUN apk add --no-cache \
    curl \
    git \
    zlib \
    zlib-dev \
    libzip-dev \
    oniguruma-dev \
    bash \
    openssl-dev \
    && docker-php-ext-install pdo pdo_mysql zip

# Copy composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Copy project files
COPY . .

# Install PHP dependencies
RUN composer install --no-interaction --no-dev --prefer-dist

# Adjust permissions
RUN chown -R www-data:www-data /var/www

# Expose Hyperf default port
EXPOSE 9501

# Run Hyperf server
ENTRYPOINT ["php", "bin/hyperf.php", "start"]
