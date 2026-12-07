FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist
COPY . .

# The build context has no .git (see .dockerignore), so the commit stamp for
# the footer (App\Version) comes in as a build argument instead.
ARG WAHL_VERSION=unbekannt
RUN printf '%s\n' "$WAHL_VERSION" > version

FROM php:8-apache
COPY --from=composer /app /var/www/html

# Votes live outside the document root and survive container restarts.
ENV WAHL_STORAGE_DIR=/var/lib/wahlsystem \
    WAHL_TWIG_CACHE=/var/www/html/.cache/twig \
    WAHL_APP_ENV=prod \
    WAHL_SECURE_COOKIES=1 \
    WAHL_RETENTION_DAYS=7 \
    APACHE_DOCUMENT_ROOT=/var/www/html

RUN mkdir -p "$WAHL_STORAGE_DIR" "$WAHL_TWIG_CACHE" \
 && chown -R www-data:www-data /var/www/html "$WAHL_STORAGE_DIR" \
 && chmod 700 "$WAHL_STORAGE_DIR" \
 && a2enmod headers

VOLUME ["/var/lib/wahlsystem"]
