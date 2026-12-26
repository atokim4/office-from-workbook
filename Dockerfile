# The public demo (DEMO=1): made-up data, no uploads, one copy of the database per visitor. Needs APP_KEY and PORT when it runs.
FROM node:22.24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --ignore-scripts
COPY resources resources
COPY public public
RUN npm run build

FROM dunglas/frankenphp:1.14-php8.4-bookworm
RUN install-php-extensions zip gd opcache && setcap -r /usr/local/bin/frankenphp
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
COPY --from=assets /app/public/build public/build
ENV APP_ENV=production APP_DEBUG=false DEMO=1 DB_CONNECTION=sqlite SESSION_DRIVER=database SESSION_SECURE_COOKIE=true LOG_CHANNEL=stderr XDG_CONFIG_HOME=/tmp XDG_DATA_HOME=/tmp
RUN composer install --no-dev --classmap-authoritative --no-interaction --no-progress \
	&& php -d memory_limit=512M artisan demo:prepare && php artisan route:cache && php artisan view:cache \
	&& chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["frankenphp", "run", "--config", "deploy/Caddyfile"]
