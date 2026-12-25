FROM php:8.1-fpm

RUN apt-get update \
    && apt-get install -y \
    libzip-dev \
    libfcgi-bin \
    libpng-dev  libjpeg-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install zip mysqli pdo pdo_mysql \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd

# above the 10 MB of an attachment, so the API itself answers when a file is too large
RUN printf 'upload_max_filesize = 20M\npost_max_size = 21M\n' > /usr/local/etc/php/conf.d/uploads.ini

ARG UID=1000
RUN usermod -u $UID www-data && groupmod -g $UID www-data

# attachments live outside /api, which ops/prod.conf serves as the web root; a new named volume
# mounted here starts with this owner
RUN mkdir /attachments && chown www-data:www-data /attachments

WORKDIR /api

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

HEALTHCHECK --interval=3s --timeout=1s \
    CMD cgi-fcgi -bind -connect 127.0.0.1:9000
