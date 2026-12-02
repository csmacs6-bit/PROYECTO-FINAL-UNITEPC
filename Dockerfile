FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
COPY frontend/package.json ./frontend/package.json
RUN npm ci
COPY quasar.config.js index.html ./
COPY frontend ./frontend
COPY shared ./shared
RUN npm run build

FROM dunglas/frankenphp:1-php8.3-bookworm
RUN install-php-extensions pdo_sqlite mbstring zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app/backend
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction --optimize-autoloader
COPY backend ./
COPY shared /app/shared
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache
COPY --from=frontend /build/dist/spa/ ./public/
COPY deploy/Caddyfile /etc/caddy/Caddyfile
COPY deploy/start.sh /usr/local/bin/transport-start
COPY deploy /app/deploy
RUN chmod +x /usr/local/bin/transport-start
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=8080
EXPOSE 8080
CMD ["transport-start"]
