# Build context is the repository root (see docker-compose.yml).
FROM composer:2 AS vendor
WORKDIR /app
COPY code/composer.json code/composer.lock ./
RUN composer install --no-dev --prefer-dist --no-progress --no-interaction --ignore-platform-req=ext-mysqli

FROM php:8.4-apache
RUN docker-php-ext-install mysqli \
    && apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends cron \
    && rm -rf /var/lib/apt/lists/*

# Older versions of lmutil needs this.  Future versions of Debian may need this line tweaked.
RUN ln -sf /lib64/ld-linux-x86-64.so.2 /lib64/ld-lsb-x86-64.so.3
COPY --chmod=755 docker/httpd/lmutil /usr/local/bin/lmutil

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/httpd/php.ini "$PHP_INI_DIR/conf.d/zz-phplw.ini"
COPY docker/httpd/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY code ./code
COPY web ./web
COPY --from=vendor /app/vendor ./code/vendor
COPY docker/httpd/config.php ./config.php
RUN mkdir -p /var/cache/phplw && chown www-data:www-data /var/cache/phplw

COPY docker/httpd/crontab /etc/cron.d/phplw
RUN chmod 644 /etc/cron.d/phplw
COPY --chmod=755 docker/httpd/entrypoint.sh /usr/local/bin/phplw-entrypoint
CMD ["phplw-entrypoint"]
