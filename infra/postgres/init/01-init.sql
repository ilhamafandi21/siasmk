-- Runs once on a fresh PostgreSQL data volume as the bootstrap superuser.
-- The application role is deliberately not a superuser and cannot create roles/databases.
\getenv platform_user PLATFORM_DB_USERNAME
\getenv platform_password PLATFORM_DB_PASSWORD
\getenv platform_database PLATFORM_DB_DATABASE

SELECT format(
    'CREATE ROLE %I LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT',
    :'platform_user',
    :'platform_password'
) \gexec

SELECT format(
    'CREATE DATABASE %I OWNER %I',
    :'platform_database',
    :'platform_user'
) \gexec
