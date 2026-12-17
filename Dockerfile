# Stage 1: Build Frontend Assets (React 19 + Vite 6 + Tailwind v4)
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci
COPY resources/ resources/
COPY public/ public/
COPY vite.config.js tsconfig.json ./
RUN npm run build

# Stage 2: PHP 8.3 FPM Application Runtime
FROM php:8.3-fpm-alpine AS app
WORKDIR /var/www/html

RUN apk add --no-cache \
    bash \
    icu-dev \
    libpng-dev \
    libzip-dev \
    mysql-client \
    oniguruma-dev \
    tzdata \
    && cp /usr/share/zoneinfo/Asia/Kolkata /etc/localtime \
    && echo "Asia/Kolkata" > /etc/timezone \
    && docker-php-ext-install pdo_mysql mbstring bcmath intl zip gd opcache \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY . .
COPY --from=frontend /app/public/build public/build
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-ledgercraft.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV CONTAINER_ROLE=app
EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

# Stage 3: Nginx Web Server with Baked Static & Built Vite Assets
FROM nginx:1.27-alpine AS web
WORKDIR /var/www/html
COPY public/ /var/www/html/public/
COPY --from=frontend /app/public/build /var/www/html/public/build
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
