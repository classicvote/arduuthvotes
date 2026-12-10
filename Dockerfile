FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --include=dev --legacy-peer-deps
COPY . .
RUN npm run build

FROM php:8.4-apache-bookworm
WORKDIR /var/www/html
RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libpq-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pdo_mysql mbstring gd zip opcache \
    && a2enmod rewrite headers setenvif \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/; s|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /var/www/html/public>' '    AllowOverride All' '    Require all granted' '</Directory>' 'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' > /etc/apache2/conf-available/laravel.conf \
    && a2enconf laravel
COPY --from=frontend /app/public/build ./public/build
RUN chmod 0755 /var/www/html/docker/render-entrypoint.sh /var/www/html/docker/render-start.sh \
    && sh -n /var/www/html/docker/render-entrypoint.sh \
    && sh -n /var/www/html/docker/render-start.sh \
    && php -r 'if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { exit(1); }'
EXPOSE 10000
ENTRYPOINT ["/var/www/html/docker/render-entrypoint.sh"]
CMD ["sh", "docker/render-start.sh"]
