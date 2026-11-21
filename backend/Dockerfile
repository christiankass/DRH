# Image de l'API SIGRH (contexte de construction : racine du dépôt, pour inclure database/schema).
FROM php:8.3-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev unzip git \
    && docker-php-ext-install pdo_pgsql pgsql intl zip bcmath pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app/backend
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY backend/ ./
COPY database/schema /app/database/schema
RUN composer dump-autoload --optimize --no-dev && php artisan package:discover

USER www-data
EXPOSE 8000
# Développement : serveur intégré. Production : PHP-FPM + Nginx (ou Octane), voir docs/architecture.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
