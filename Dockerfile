FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --classmap-authoritative

FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql
COPY --from=dependencies /app/vendor /opt/guestmaster/vendor