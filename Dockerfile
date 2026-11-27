FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip libzip-dev libpng-dev \
    && docker-php-ext-install pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

# DocumentRoot ke folder public Laravel
RUN a2enmod rewrite \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/laravel.conf \
    && a2enconf laravel \
    && printf 'upload_max_filesize=10M\npost_max_size=12M\n' > /usr/local/etc/php/conf.d/silk.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# dependency dipisah agar tidak diunduh ulang setiap kode berubah
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize \
    && mkdir -p public/dokumen-spo public/foto_mahasiswa \
    && chown -R www-data:www-data storage bootstrap/cache public/dokumen-spo public/foto_mahasiswa

COPY docker/entrypoint.sh /usr/local/bin/silk-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/silk-entrypoint && chmod +x /usr/local/bin/silk-entrypoint

ENTRYPOINT ["silk-entrypoint"]
CMD ["apache2-foreground"]
