#!/bin/sh
set -e

# =====================================================================
# Container bootstrap.
# Runs ONLY when starting the web server (CMD = frankenphp ...), so that
# `docker compose run app <other command>` is not slowed down.
#
# Frontend assets (public/build) are NOT built here: the "node" service
# handles them in dev, and the app_assets build stage handles them in prod.
# =====================================================================
if [ "$1" = "frankenphp" ] || [ -z "$1" ]; then

    : "${APP_ENV:=prod}"

    # 1. DEV only: install PHP deps if the bind-mounted source has no vendor yet.
    if [ "$APP_ENV" = "dev" ] && [ ! -f vendor/autoload_runtime.php ]; then
        echo "[entrypoint] Installing Composer dependencies..."
        composer install --no-interaction --prefer-dist
    fi

    if [ -n "$DATABASE_URL" ]; then
        # 2. Wait for the database SERVER (TCP), not the application database:
        #    on first boot that database may not exist yet, so we must not try
        #    to connect to it here.
        echo "[entrypoint] Waiting for the database server..."
        php -r '
            $p = parse_url(getenv("DATABASE_URL"));
            $host = $p["host"] ?? "127.0.0.1";
            $port = $p["port"] ?? 5432;
            for ($i = 0; $i < 60; $i++) {
                if ($c = @fsockopen($host, $port, $e, $s, 1)) { fclose($c); exit(0); }
                sleep(1);
            }
            fwrite(STDERR, "Database $host:$port unreachable after 60s\n");
            exit(1);
        '

        # 3. Create the database if it does not exist yet, then migrate.
        echo "[entrypoint] Ensuring database exists..."
        php bin/console doctrine:database:create --if-not-exists --no-interaction

        # Disable with AUTO_MIGRATE=0 (e.g. multi-replica deployments).
        if [ "${AUTO_MIGRATE:-1}" = "1" ]; then
            echo "[entrypoint] Running migrations..."
            php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
        fi
    fi

    # 4. Cache: rebuild in dev; the prod cache is already warmed at build time.
    if [ "$APP_ENV" = "dev" ]; then
        php bin/console cache:clear --no-interaction
    fi
    php bin/console cache:warmup --no-interaction

    echo "[entrypoint] Bootstrap complete — starting FrankenPHP."
fi

# Hand off to the FrankenPHP/PHP base entrypoint with the original command.
exec docker-php-entrypoint "$@"
