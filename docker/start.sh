#!/bin/sh
set -e

# ============================================================================
# SKRIP STARTUP CONTAINER RAILWAY (docker/start.sh)
# ============================================================================
# Urutan eksekusi otomatis tiap kali container Railway menyala:
#   1. Menyiapkan direktori & hak akses storage (aman saat Volume dipasang).
#   2. Menautkan symlink `public/storage` -> `storage/app/public`.
#   3. Merender konfigurasi Nginx dengan variabel $PORT milik Railway.
#   4. Menjalankan migrasi database & (opsional) seeder awal bila SEED_ON_BOOT=true.
#   5. Membangun cache produksi Laravel (`php artisan optimize`).
#   6. Menyalakan PHP-FPM dan Nginx.
# ============================================================================

export PORT="${PORT:-8080}"

mkdir -p \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/framework/cache/data \
    /app/storage/logs \
    /app/storage/app/public \
    /app/bootstrap/cache

chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Pastikan symlink storage publik aktif
php artisan storage:link --force || true

# Render konfigurasi Nginx dengan port dinamis Railway
envsubst '${PORT}' < /etc/nginx/http.d/default.conf.template > /etc/nginx/http.d/default.conf

# Jalankan migrasi otomatis dengan aman saat container boot
php artisan migrate --force

# Jalankan seeder master awal sekali saat deploy pertama jika SEED_ON_BOOT=true
if [ "${SEED_ON_BOOT:-false}" = "true" ]; then
    php artisan db:seed --force
fi

# Cache konfigurasi, rute, view, dan event memakai variabel lingkungan Railway aktif
php artisan optimize

# Jalankan PHP-FPM di background & Nginx di foreground
php-fpm -D
exec nginx -g "daemon off;"