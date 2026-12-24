FROM node:24-bookworm-slim AS ui
WORKDIR /ui
COPY react-frontend/package*.json ./
RUN npm ci --no-audit --no-fund
COPY react-frontend/ ./
RUN VITE_API_URL=/api npm run build

FROM php:8.4-apache-trixie AS php
RUN docker-php-ext-install pdo_mysql

FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip
WORKDIR /app
COPY laravel-api/ ./
RUN composer install --no-dev --prefer-dist --no-progress --no-interaction --optimize-autoloader

FROM php
RUN apt-get update && apt-get install -y --no-install-recommends python3-venv ca-certificates \
    && rm -rf /var/lib/apt/lists/* && python3 -m venv /opt/venv
COPY django-overdue/requirements.txt /opt/worker/
RUN /opt/venv/bin/pip install --no-cache-dir -r /opt/worker/requirements.txt
COPY django-overdue/ /opt/worker/
RUN /opt/venv/bin/python /opt/worker/manage.py check
WORKDIR /var/www/html
COPY --from=vendor /app/ ./
COPY --from=ui /ui/dist/ ./public/
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && a2enmod rewrite headers \
    && cp deploy/site.conf /etc/apache2/sites-available/000-default.conf \
    && echo 'Listen 8080' > /etc/apache2/ports.conf \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
ENV APP_ENV=production APP_DEBUG=false APP_NAME=Tasklane CACHE_STORE=file SESSION_DRIVER=array LOG_CHANNEL=stderr
EXPOSE 8080
CMD ["sh", "deploy/start.sh"]
