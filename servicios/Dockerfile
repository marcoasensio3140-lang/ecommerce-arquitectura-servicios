FROM php:8.2-fpm
RUN docker-php-ext-install pdo pdo_mysql
COPY php-fpm.conf /usr/local/etc/php-fpm.d/zz-pool.conf
