#!/bin/sh
# Database terpisah untuk `php artisan test` (isinya dihapus setiap test).
mysql -uroot -p"$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS silk_test;
GRANT ALL PRIVILEGES ON silk_test.* TO '$MYSQL_USER'@'%';
SQL
