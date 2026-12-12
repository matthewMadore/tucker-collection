# Production image: FrankenPHP serves the app and gets HTTPS certificates
# from Let's Encrypt automatically (Caddy is built in).

FROM dunglas/frankenphp:1-php8.5 AS base

RUN install-php-extensions pdo_pgsql pcntl intl zip bcmath opcache imagick \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"

WORKDIR /app

# Build stage: PHP packages, then the Vue/CSS bundle. The Wayfinder Vite
# plugin runs `php artisan`, so Node and PHP live in the same stage.
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules

# Final image: the built app without Node, Composer or node_modules.
FROM base

COPY --from=build /app /app

# Relative link, so uploaded images are served at /storage.
RUN ln -sfn ../storage/app/public public/storage
