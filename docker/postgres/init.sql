-- =====================================================================
-- PostgreSQL bootstrap script.
-- Runs automatically ONLY on first initialization of an empty data volume
-- (docker-entrypoint-initdb.d). The database/user/password themselves are
-- created by the official image from POSTGRES_* environment variables.
-- =====================================================================

-- Useful extensions for a Symfony/Doctrine application.
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "unaccent";
CREATE EXTENSION IF NOT EXISTS "pg_trgm";

-- Sensible defaults for the application database (runs against POSTGRES_DB).
DO $$
BEGIN
    EXECUTE format('ALTER DATABASE %I SET timezone TO ''UTC''', current_database());
END
$$;
