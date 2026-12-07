FROM composer:2.8 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts

FROM php:8.3-cli-alpine
RUN apk add --no-cache curl-dev icu-dev libzip-dev oniguruma-dev mariadb-connector-c-dev $PHPIZE_DEPS \
    && docker-php-ext-install bcmath curl intl mbstring pdo_mysql zip \
    && addgroup -S procurepilot && adduser -S procurepilot -G procurepilot
WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY --chown=procurepilot:procurepilot . .
USER procurepilot
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
