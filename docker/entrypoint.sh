#!/bin/sh
set -e

[ -f .env ] || { echo "File .env tidak ditemukan. Salin dari .env.example lalu isi." >&2; exit 1; }

php artisan migrate --force

# data awal hanya diisi saat database masih kosong
if [ "$DB_SEED" = "true" ]; then
    if [ "$(php artisan tinker --execute='echo \App\Models\Role::count();')" = "0" ]; then
        php artisan db:seed --force
    fi
fi

[ -e public/storage ] || php artisan storage:link

chown -R www-data:www-data storage bootstrap/cache public/dokumen-spo public/foto_mahasiswa

exec "$@"
