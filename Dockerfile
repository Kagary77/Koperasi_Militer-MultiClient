# ============================================================================
# MULTI-STAGE PRODUCTION DOCKERFILE — SIKOPMAS (Laravel 13 + Livewire 4 + Railway)
# ============================================================================
# Stage 1 (php-base)       : PHP 8.4 FPM Alpine + ekstensi lengkap (GD WebP, PDO MySQL, Intl) + Nginx
# Stage 2 (vendor-builder) : Instalasi dependensi Composer produksi (--no-dev)
# Stage 3 (asset-builder)  : Build Vite + Tailwind v4 (membaca vendor Flux CSS & app/Modules)
# Stage 4 (production)     : Image akhir ramping, aman, siap jalan di Railway ($PORT dinamis)
# ============================================================================

FROM php:8.4-fpm-alpine AS php-base

RUN apk add --no-cache \
    nginx \
    gettext \
    icu-dev \
    libzip-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    libwebp-dev \
    freetype-dev \
    oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        gd \
        intl \
        zip \
        bcmath \
        exif \
        opcache \
    && mkdir -p /run/nginx /var/log/nginx

WORKDIR /app

# ----------------------------------------------------------------------------
# Stage 2: Instalasi Vendor Composer (Produksi)
# ----------------------------------------------------------------------------
FROM php-base AS vendor-builder

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --optimize-autoloader

# ----------------------------------------------------------------------------
# Stage 3: Kompilasi Aset Vite + Tailwind CSS v4 (Membutuhkan vendor Flux UI)
# ----------------------------------------------------------------------------
FROM node:22-alpine AS asset-builder

WORKDIR /app

COPY package.json package-lock.json* ./
RUN if [ -f package-lock.json ]; then npm ci; else npm install; fi

COPY vite.config.* ./
COPY resources ./resources
COPY app/Modules ./app/Modules
COPY public ./public
COPY --from=vendor-builder /app/vendor ./vendor

RUN npm run build

# ----------------------------------------------------------------------------
# Stage 4: Image Produksi Final (Nginx + PHP-FPM)
# ----------------------------------------------------------------------------
FROM php-base AS production

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Salin kode aplikasi, hasil composer, dan hasil build Vite
COPY . /app
COPY --from=vendor-builder /app/vendor /app/vendor
COPY --from=asset-builder /app/public/build /app/public/build

# Salin konfigurasi PHP, Nginx, & skrip startup
COPY docker/php.ini /usr/local/etc/php/conf.d/99-sikopmas.ini
COPY docker/nginx.conf.template /etc/nginx/http.d/default.conf.template
COPY docker/start.sh /usr/local/bin/start.sh

# Normalisasi CRLF Windows -> LF Linux pada skrip startup & optimalkan autoloader
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh \
    && rm -f /etc/nginx/http.d/default.conf \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs storage/app/public bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080

CMD ["/usr/local/bin/start.sh"]