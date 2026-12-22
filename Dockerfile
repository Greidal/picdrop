# syntax=docker/dockerfile:1

# --- Composer dependencies (no dev tools in the final image) -----------------
FROM composer:2 AS vendor

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --classmap-authoritative \
    --ignore-platform-reqs

# --- Runtime -----------------------------------------------------------------
# Pinned to the patch release so Dependabot proposes PHP security updates.
FROM php:8.5.14-apache

SHELL ["/bin/bash", "-o", "pipefail", "-c"]

# $savedAptMark is split into package names on purpose (same as the official php image).
# hadolint ignore=SC2086
RUN set -eux; \
    savedAptMark="$(apt-mark showmanual)"; \
    apt-get update; \
    apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" exif gd mysqli zip; \
    # keep only the shared libraries the extensions actually link against
    apt-mark auto '.*' > /dev/null; \
    apt-mark manual $savedAptMark; \
    find /usr/local -type f -executable -exec ldd '{}' ';' \
        | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
        | sort -u | xargs -r dpkg-query --search | grep -v '^diversion' \
        | cut -d: -f1 | tr ',' '\n' | tr -d ' ' | sort -u | xargs -r apt-mark manual; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    rm -rf /var/lib/apt/lists/*; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    a2enmod headers; \
    # unprivileged port so Apache can run without root
    sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf; \
    sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf; \
    # no setuid/setgid binaries in the image
    find / -xdev -perm /6000 -type f -exec chmod a-s {} +

COPY docker/php.ini "$PHP_INI_DIR/conf.d/99-picdrop.ini"
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-picdrop.conf
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/picdrop-entrypoint

# Everything outside /var/www/html is not reachable via HTTP.
# Code is owned by root and read-only for the web server user; only uploads/ is writable.
COPY --from=vendor /app/vendor /var/www/vendor
COPY db/migrations /var/www/db/migrations
COPY src/ /var/www/html/

# Release version for the update check; set by the release workflow, "dev" for other builds.
ARG APP_VERSION=dev
ENV APP_VERSION=$APP_VERSION

RUN mkdir -p /var/www/html/uploads \
    && chown www-data:www-data /var/www/html/uploads \
    && chmod 0750 /var/www/html/uploads

# www-data (numeric so orchestrators can verify runAsNonRoot)
USER 33:33

VOLUME ["/var/www/html/uploads"]
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD ["curl", "-fsS", "-o", "/dev/null", "http://localhost:8080/healthz.php"]

ENTRYPOINT ["picdrop-entrypoint"]
CMD ["apache2-foreground"]
