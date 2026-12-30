-- PostgreSQL 16 Enterprise HIS Bootstrap
-- Creates required extensions and a dedicated NOBYPASSRLS application role
-- so FORCE ROW LEVEL SECURITY cannot be accidentally bypassed by runtime queries.

CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE EXTENSION IF NOT EXISTS btree_gist;

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'his_app') THEN
        CREATE ROLE his_app WITH LOGIN PASSWORD 'his_app_dev_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;
END
$$;

GRANT CONNECT ON DATABASE his_enterprise TO his_app;
GRANT USAGE ON SCHEMA public TO his_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO his_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO his_app;

-- Create dedicated isolated test database for Pest automated suites
SELECT 'CREATE DATABASE his_enterprise_test OWNER his_admin'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'his_enterprise_test')\gexec

\connect his_enterprise_test
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE EXTENSION IF NOT EXISTS btree_gist;
GRANT CONNECT ON DATABASE his_enterprise_test TO his_app;
GRANT USAGE ON SCHEMA public TO his_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO his_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO his_app;
