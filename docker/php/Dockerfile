# Image PHP multi-stage. Contexte de build : racine du projet.
#   --target dev  : outillage de développement (code monté en volume, voir compose.yaml)
#   --target prod : image autonome (code, vendor sans dev, assets compilés, cache chaud), voir compose.prod.yaml
# Versions épinglées au patch ; à mettre à jour volontairement.

FROM composer:2.11.3 AS composer-bin

# ---------------------------------------------------------------- base
FROM php:8.5.13-fpm-bookworm AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer-bin /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---------------------------------------------------------------- dev
FROM base AS dev

ARG UID=1000
ARG GID=1000

COPY docker/php/conf.d/dev.ini /usr/local/etc/php/conf.d/dev.ini

# Utilisateur non-root aligné sur l'hôte (droits des fichiers sous WSL)
RUN (getent group ${GID} || groupadd -g ${GID} app) \
    && useradd -m -u ${UID} -g ${GID} -s /bin/bash app 2>/dev/null || true

ENV COMPOSER_HOME=/home/app/.composer
USER ${UID}:${GID}

# ---------------------------------------------------------------- build-prod (jetable)
FROM base AS build-prod

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

# Dépendances d'abord (couche mise en cache tant que composer.lock ne change pas)
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY translations ./translations
COPY assets ./assets
COPY importmap.php .env ./

# Valeur factice, uniquement pour amorcer le noyau pendant le build : AUCUN secret dans l'image.
# Le vrai APP_SECRET est fourni à l'exécution (.env.prod.local).
# importmap:install télécharge les paquets JS déclarés dans importmap.php (assets/vendor, ignoré par git).
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && APP_SECRET=build-only-not-a-secret php bin/console importmap:install \
    && APP_SECRET=build-only-not-a-secret php bin/console tailwind:build --minify \
    && APP_SECRET=build-only-not-a-secret php bin/console asset-map:compile \
    && APP_SECRET=build-only-not-a-secret php bin/console cache:warmup \
    && rm -rf var/tailwind \
    && chmod -R go-w /var/www/html

# ---------------------------------------------------------------- prod
FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

COPY docker/php/conf.d/prod.ini /usr/local/etc/php/conf.d/prod.ini

COPY --from=build-prod /var/www/html /var/www/html

# Seuls var/, public/uploads/products/, public/media/ et les sessions sont inscriptibles ; le reste du code reste en lecture seule (root).
# Les miniatures Liip vont dans public/media/cache.
RUN mkdir -p var/cache var/log public/uploads/products public/media/cache /var/lib/php/sessions \
    && chown www-data:www-data /var/lib/php/sessions && chmod 700 /var/lib/php/sessions \
    && chown root:root /var/www/html && chmod 755 /var/www/html \
    && chown -R www-data:www-data var public/uploads/products public/media \
    && chmod -R u=rwX,go=rX var public/uploads/products public/media

USER www-data

HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=5 \
    CMD php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);'

# ---------------------------------------------------------------- nginx-prod
# Nginx de production : embarque public/ (assets compilés, index.php) ; le code PHP n'est pas copié.
# uploads/ et media/ sont montés depuis des volumes partagés avec le conteneur php.
FROM nginx:1.27.5-alpine AS nginx-prod

COPY docker/nginx/prod.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY --from=build-prod /var/www/html/public /var/www/html/public

RUN rm -rf /var/www/html/public/uploads /var/www/html/public/media \
    && mkdir -p /var/www/html/public/uploads/products /var/www/html/public/media/cache

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=5 \
    CMD wget -q -O /dev/null http://127.0.0.1/healthz || exit 1
