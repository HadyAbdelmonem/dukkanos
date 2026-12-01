# DukkanOS app image — PHP 8.4-FPM (gate decision G15; Baseline §2).
# Local dev mounts the repo over /var/www/html, so this image does NOT copy
# the application code in. A production image that copies the code in is
# deployment work (F1.7 / Phase 12), not part of the F1.1 scaffold.
FROM php:8.4-fpm

# System packages needed by the PHP extensions below.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
        libpng-dev \
        libonig-dev \
        libxml2-dev \
        curl \
    && docker-php-ext-configure intl \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        pdo_mysql \
        bcmath \
        gd \
        zip \
        pcntl \
        opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer (from the official image, pinned to the 2.x line).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

EXPOSE 9000

CMD ["php-fpm"]
