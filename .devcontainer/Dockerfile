FROM php:8.6-trixie

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:26-trixie-slim /usr/local/ /usr/local/

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libpq-dev \
        libsqlite3-dev \
        libzip-dev \
        firebird-dev \
        unzip \
        zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j1 gd \
    && docker-php-ext-install -j1 intl \
    && docker-php-ext-install -j1 mbstring \
    && docker-php-ext-install -j1 exif \
    && docker-php-ext-install -j1 pdo_sqlite \
    && docker-php-ext-install -j1 pdo_mysql \
    && docker-php-ext-install -j1 pdo_pgsql \
    && docker-php-ext-install -j1 pdo_firebird \
    && docker-php-ext-install -j1 zip \
    && rm -rf /var/lib/apt/lists/*

RUN git config --system --add safe.directory /workspaces/webtrees

WORKDIR /workspaces/webtrees
