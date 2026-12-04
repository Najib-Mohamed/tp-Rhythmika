FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY conf.d/ /usr/local/etc/php/conf.d/

# Utilisateur non-root aligné sur l'hôte (droits des fichiers sous WSL)
RUN (getent group ${GID} || groupadd -g ${GID} app) \
    && useradd -m -u ${UID} -g ${GID} -s /bin/bash app 2>/dev/null || true

ENV COMPOSER_HOME=/home/app/.composer
WORKDIR /var/www/html
USER ${UID}:${GID}
