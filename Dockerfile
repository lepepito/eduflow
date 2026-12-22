# syntax=docker/dockerfile:1

# --- PHP et ses extensions, communs à toutes les étapes
FROM php:8.4-fpm-bookworm AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl opcache pcntl pdo_mysql zip \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

# --- Dépendances PHP
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# --- Interface : le module Vite lit les routes de Laravel, il lui faut donc PHP et Node
FROM vendor AS assets
COPY --from=node:24-bookworm-slim /usr/local /usr/local
COPY package.json package-lock.json .npmrc* ./
RUN npm ci
COPY . .
ARG VITE_REVERB_APP_KEY=eduflow-local-key
ARG VITE_REVERB_PORT=8000
ARG VITE_REVERB_SCHEME=http
RUN composer dump-autoload --no-dev --no-scripts \
    && cp .env.example .env && php artisan key:generate \
    && VITE_APP_NAME=EduFlow VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY VITE_REVERB_PORT=$VITE_REVERB_PORT VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME npm run build

# --- L'application : la même image sert les pages, les files, le temps réel et l'horloge
FROM base AS app
COPY docker/php.ini /usr/local/etc/php/conf.d/eduflow.ini
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && mkdir -p storage/app/private storage/fonts storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
ENTRYPOINT ["entrypoint"]
USER www-data
CMD ["php-fpm"]

# --- Le serveur web : les fichiers publics, et le relais vers PHP et le WebSocket
FROM nginx:1.29-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=app /app/public /app/public
