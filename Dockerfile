# Dockerfile
FROM php:8.2-fpm-alpine

LABEL maintainer="Khaled Alam <khaledalam.net@gmail.com>"

WORKDIR /var/www/html

# System deps for PHP extensions
RUN apk add --no-cache \
    bash git curl shadow supervisor \
    icu-dev libzip-dev oniguruma-dev \
    libpng-dev libjpeg-turbo-dev freetype-dev \
    zlib-dev \
    && apk add --no-cache --virtual .phpize-deps $PHPIZE_DEPS

# Install Redis PHP extension via PECL, then remove build deps
RUN pecl install redis \
  && docker-php-ext-enable redis \
  && apk del .phpize-deps

# PHP extensions
RUN docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j$(nproc) \
    pdo_mysql \
    bcmath \
    intl \
    zip \
    gd \
    pcntl \
    opcache

# Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# PHP production ini
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# www-data uid mapping for host volume
RUN usermod -u 1000 www-data


# Supervisor config (php-fpm + horizon etc.)
COPY .docker/supervisord.conf /etc/supervisord.conf
COPY .docker/supervisor.d /etc/supervisor.d

# comment this line to disable horizon
RUN mv /etc/supervisor.d/horizon.conf.default /etc/supervisor.d/horizon.conf

# make supervisor dirs
RUN mkdir -p /var/log/supervisor /var/run \
 && chown -R root:root /var/log/supervisor /var/run


# App code
COPY . .
RUN chown -R www-data:www-data .

USER www-data

ENV ENABLE_CRONTAB=1
ENV ENABLE_HORIZON=1


ENTRYPOINT ["sh", "/var/www/html/.docker/docker-entrypoint.sh"]
CMD ["supervisord","-n","-c","/etc/supervisord.conf"]
