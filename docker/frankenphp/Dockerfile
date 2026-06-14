# syntax=docker/dockerfile:1

###########################################################################
# Base image — shared layers between dev and prod
# FrankenPHP (Caddy + PHP) — pinned to a stable PHP LTS line for Symfony 7.4
###########################################################################
FROM dunglas/frankenphp:1-php8.3-bookworm AS app_base

# Default to prod; the dev stage overrides these.
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    # FrankenPHP / Caddy
    SERVER_NAME=:80 \
    # Composer
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

WORKDIR /app

# OS packages needed at runtime (curl is used by the healthcheck).
RUN apt-get update && apt-get install -y --no-install-recommends \
        acl \
        file \
        gettext \
        git \
        curl \
        unzip \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions required by the Symfony stack.
# `install-php-extensions` ships with the FrankenPHP image and is a no-op
# for extensions already compiled into the base image.
RUN install-php-extensions \
        intl \
        pdo_pgsql \
        opcache \
        zip \
        gd \
        bcmath \
        redis \
        mbstring \
        xml \
        curl \
        @composer

# Production-oriented PHP configuration (OPcache, limits, ...).
COPY docker/frankenphp/php.ini       $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/frankenphp/Caddyfile     /etc/caddy/Caddyfile

# Container bootstrap entrypoint (db create, migrations, cache, assets).
# Overriding ENTRYPOINT drops the base image's baked-in "frankenphp run",
# so we set it back explicitly as the default CMD.
COPY docker/frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
RUN chmod +x /usr/local/bin/docker-entrypoint
ENTRYPOINT ["docker-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

# Allow FrankenPHP to bind privileged ports (80/443) as a non-root user,
# and let the runtime user write Caddy's data/config dirs.
RUN setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && useradd --uid 1000 --create-home --shell /bin/bash app \
    && mkdir -p /app/var /data /config \
    && chown -R app:app /app /data /config

# Caddy/FrankenPHP healthcheck. start-period is generous to cover the
# entrypoint bootstrap (composer install / migrations) on first boot.
HEALTHCHECK --interval=15s --timeout=5s --start-period=120s --retries=5 \
    CMD curl --fail --silent http://127.0.0.1:80/healthz || exit 1

###########################################################################
# Development image
#  - Xdebug (off by default, toggled via XDEBUG_MODE)
#  - dev php.ini overrides + full Composer (dev) deps installed at runtime
#  - source code is bind-mounted by docker-compose.dev.yml
###########################################################################
FROM app_base AS app_dev

ENV APP_ENV=dev \
    APP_DEBUG=1 \
    XDEBUG_MODE=off

# Match the container user to the host user so the bind-mounted source
# (var/, vendor/, ...) stays writable regardless of the host UID/GID.
ARG USER_ID=1000
ARG GROUP_ID=1000

#RUN install-php-extensions xdebug

# Dev PHP overrides (relaxed opcache, larger limits, xdebug defaults).
COPY docker/frankenphp/php.dev.ini   $PHP_INI_DIR/conf.d/zzz-app-dev.ini

RUN set -eux; \
    if [ "$GROUP_ID" != "$(id -g app)" ]; then groupmod -g "$GROUP_ID" app; fi; \
    if [ "$USER_ID"  != "$(id -u app)" ]; then usermod  -u "$USER_ID" app; fi; \
    chown -R app:app /home/app /data /config /app

# Source code is bind-mounted by docker-compose.dev.yml.
USER app

###########################################################################
# Vendor build stage (prod) — install deps without the source noise so the
# Composer layer is cached as long as composer.json/lock don't change.
###########################################################################
FROM app_base AS app_vendor

COPY composer.json composer.lock symfony.lock ./

RUN --mount=type=cache,target=/root/.composer \
    composer install \
        --no-dev \
        --no-scripts \
        --no-progress \
        --prefer-dist \
        --no-autoloader

###########################################################################
# Asset build stage (prod) — compile Webpack Encore assets with Node
###########################################################################
FROM node:22-bookworm-slim AS app_assets

WORKDIR /app

# Install JS deps first for layer caching (npm ci when a lockfile exists).
COPY package.json package-lock.json* ./
RUN npm ci 2>/dev/null || npm install

# Build the production bundles into public/build.
COPY webpack.config.js ./
COPY assets ./assets
RUN npm run build

###########################################################################
# Production image — optimized, no dev deps, non-root, cache warmed up
###########################################################################
FROM app_base AS app_prod

# Bring in the already-resolved vendor directory.
COPY --from=app_vendor /app/vendor ./vendor

# Copy the application source (respecting .dockerignore).
COPY . .

# Bring in the compiled Webpack Encore assets (manifest.json + public/build).
COPY --from=app_assets /app/public/build ./public/build

# Finalize: authoritative autoloader, run Flex auto-scripts (assets:install),
# warm the cache.
RUN composer dump-autoload --no-dev --classmap-authoritative --optimize \
    && composer run-script --no-dev post-install-cmd \
    && php bin/console cache:clear --env=prod --no-debug \
    && php bin/console cache:warmup --env=prod --no-debug \
    && chown -R app:app /app/var /app/public

USER app

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
