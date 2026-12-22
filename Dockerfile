# syntax=docker/dockerfile:1

# ---- PHP dependencies (tests and dev tooling are kept out by .dockerignore and --no-dev)
# (--platform=$BUILDPLATFORM: PHP libraries and built CSS/JS are the same on every CPU, so a multi-architecture build runs these two stages natively, not under emulation)
FROM --platform=$BUILDPLATFORM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---- Front-end assets (bundled locally: the app needs no CDN at runtime).
#      Built on the whole app tree and its PHP libraries: the JavaScript imports Livewire from vendor/, and Tailwind
#      reads the classes used in the PHP files as well as in the views.
FROM --platform=$BUILDPLATFORM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY --from=vendor /app ./
RUN npm run build

# ---- Shared base: PHP with its extensions, the app and its built assets
FROM php:8.3-fpm-alpine AS base
RUN apk add --no-cache icu-libs libzip libpng freetype libjpeg-turbo \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip gd opcache bcmath \
    && apk del .build
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app ./
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
RUN mkdir -p storage/app/pack storage/framework/cache storage/framework/sessions storage/framework/views storage/logs /var/www/public-shared \
    && chown -R www-data:www-data /var/www/html storage bootstrap/cache /var/www/public-shared

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
COPY docker/demo-entrypoint.sh /usr/local/bin/demo-entrypoint
RUN chmod +x /usr/local/bin/entrypoint /usr/local/bin/demo-entrypoint

# ---- "Try it in a minute": ONE container, SQLite, the fictional demo company, a known password. Never for a real company.
#      docker build --target demo -t mon-o-lith-demo .  &&  docker run --rm -p 127.0.0.1:8000:8000 mon-o-lith-demo
FROM base AS demo
LABEL org.opencontainers.image.title="mon-o-lith demo" \
      org.opencontainers.image.description="The Hub with a fictional company, for trying it out. Not for production." \
      org.opencontainers.image.licenses="Apache-2.0"
USER www-data
EXPOSE 8000
# The base image says CMD ["php-fpm"]; the demo has no command (that would be handed to the entrypoint, which runs it).
ENTRYPOINT ["demo-entrypoint"]
CMD []

# ---- Production (last on purpose: a plain `docker build .` and docker-compose.yml make THIS image, never the demo)
FROM base AS runtime
USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
