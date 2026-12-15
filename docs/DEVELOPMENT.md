# Development Guide

## Prerequisites

- Docker Engine and Docker Compose v2
- Git
- 8 GB RAM recommended for local development
- Ports 8080, 5432, and 6379 available

## First run (Windows PowerShell)

Clone the repository:

```powershell
git clone https://github.com/ilhamafandi21/siasmk.git
cd siasmk
Copy-Item .env.example .env
```

Review `.env` and replace every local placeholder password. `POSTGRES_USER`/`POSTGRES_PASSWORD` are the local bootstrap superuser used only during first-volume initialization; the application connects with the separate least-privilege `PLATFORM_DB_USERNAME`/`PLATFORM_DB_PASSWORD`. Do not make the application role a superuser.

Generate an application key:

```powershell
docker compose build
docker compose run --rm api php artisan key:generate --show
```

Copy the printed `base64:...` value into `APP_KEY` in `.env`, then start the stack:

```powershell
docker compose up -d
docker compose ps
docker compose logs -f api
```

Open the UI at http://localhost:8080 and API health at http://localhost:8080/api/v1/health.

## Services

- Nginx: http://localhost:8080
- React UI: served behind Nginx
- Laravel API: proxied under `/api`
- PostgreSQL: localhost:5432
- Redis: localhost:6379
- Queue worker and scheduler: background containers

## Database setup

On a fresh PostgreSQL volume, the init script creates the platform database and least-privilege application role. After the first start, run platform migrations:

```powershell
docker compose exec api php artisan migrate --force
```

No default administrator account is seeded. Create the first administrator once with a unique username, email, and strong password:

```powershell
docker compose --profile tools run --rm provisioner php artisan siasmk:platform-admin --name="School Administrator" --username=admin --email=admin@example.sch.id
```

The command prompts for a hidden password. Sign in at http://localhost:8080, enter the school's name and code once, and SIASMK creates the only school database before opening the workspace. Do not use shared or predictable credentials.

The API container requires the PostgreSQL bootstrap credentials to provision this database from the setup form. Keep those credentials limited to the API service; do not add them to the worker or scheduler.

For future school schema releases, migrate the configured school:

```powershell
docker compose exec api php artisan siasmk:tenant-migrate --tenant=1
```

Use the configured school's registry ID if it is not `1`. Review the command output before reopening application traffic.

## Authentication API

- `POST /api/v1/auth/login` with `identifier` (username or email), `password`, and optional `device_name`.
- `POST /api/v1/auth/password/forgot` with `email`; `POST /api/v1/auth/password/reset` with `email`, emailed `token`, `password`, and `password_confirmation`. The token expires after 60 minutes and successful reset revokes all sessions.
- Configure `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, and `MAIL_FROM_ADDRESS` in the root `.env` for real email delivery. Local development can use `MAIL_MAILER=log` to inspect messages in API logs; do not use the log mailer in production.
- `GET /api/v1/auth/me` with a Bearer token.
- `POST /api/v1/auth/logout` with a Bearer token.
- `GET /api/v1/auth/school/context` with a Bearer token and `X-Tenant-Slug`; the platform administrator can access the configured school, while other accounts require an active membership.

## Quality checks

Backend:

```powershell
docker compose exec api php artisan test
docker compose exec api php artisan route:list
```

Frontend:

```powershell
docker compose build web
```

## Resetting local data

The PostgreSQL init script runs only when the data volume is empty. If you change bootstrap or application database credentials after the volume has already been initialized, the existing database roles are not automatically changed. For a disposable local environment only, you can recreate the volume with `docker compose down -v` and then start again. **This deletes all local database data. Never use this command against valuable data or production.**

## Security notes

- Never commit `.env`, production credentials, or personal data.
- Tenant DB credentials are encrypted at rest using Laravel encryption. Set a stable, private `APP_KEY` before creating tenant registry entries.
- The tenant resolver is middleware for tenant-scoped routes; routes must explicitly apply authentication and tenant resolution.
- Tenant provisioning uses a separate one-shot CLI container with PostgreSQL bootstrap credentials. Do not inject those credentials into the API, queue worker or scheduler containers.
- Schools can submit a public registration request. Platform administrators approve/reject requests; actual database provisioning and initial administrator creation remain trusted CLI operations. Contact details are not treated as verified until an operator completes the school's onboarding checks.
- Production still needs managed secret storage, TLS, backup/PITR, restore drills, verified SMTP delivery, security monitoring, and a reviewed tenant provisioning workflow.

## Current state

This is an actively developed foundation with multiple initial module workflows. It is not production-complete. Check `docs/ROADMAP.md` for remaining feature tests, security controls, operational integrations and acceptance gates. Do not use production school data until the release checklist is satisfied.

## Create the first platform administrator

After the platform migrations complete, create the initial platform super administrator interactively. The password prompt is hidden and requires at least 12 characters:

```powershell
docker compose exec api php artisan siasmk:platform-admin
```

The command creates a user with the `platform_super_admin` role and writes an append-only platform audit event. Run it only for trusted administrators.
