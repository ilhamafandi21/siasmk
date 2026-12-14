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

No default administrator account is seeded. Do not deploy with shared or predictable credentials. An audited platform bootstrap flow and tenant provisioning workflow are required before onboarding real schools.


## Provision a school tenant

Tenant provisioning runs in a one-shot container that receives the PostgreSQL bootstrap credentials. Those credentials are not injected into the long-running API, worker, or scheduler containers.

```powershell
docker compose --profile tools run --rm provisioner php artisan siasmk:tenant-provision "SMK Negeri 1" smkn1
```

The command creates a restricted PostgreSQL role and a separate database, stores the database password encrypted in the platform registry, runs the initial school schema migrations, and only then activates the tenant. The generated tenant password is never printed.

For a school that has submitted a registration request and received platform approval, pass the request ID so the provisioning command records the completed onboarding step:

```powershell
docker compose --profile tools run --rm provisioner php artisan siasmk:tenant-provision "SMK Negeri 1" smkn1 --registration-request=12
```

For manually created schools, omit the option. After provisioning the tenant, create or attach the first school administrator from a trusted operator shell. This is a CLI-only bootstrap action; the long-running API does not receive PostgreSQL bootstrap credentials:

```powershell
docker compose --profile tools run --rm provisioner php artisan siasmk:school-admin smkn1 --name="School Administrator" --username=admin-smkn1 --email=admin@example.sch.id
```

The command prompts for a password if the account does not already exist. If the email and username identify an existing active user, it attaches the school administrator membership without changing that user's password. Replace the sample tenant slug and email with real values.

For future tenant schema releases, migrate all active tenants:

```powershell
docker compose exec api php artisan siasmk:tenant-migrate
```

Or migrate one tenant by its registry ID:

```powershell
docker compose exec api php artisan siasmk:tenant-migrate --tenant=1
```

After deploying a release that adds or changes tenant migrations, run the tenant migration command before using the new feature. For the role-permission override release, this creates the per-school `role_permission_overrides` table:

```powershell
docker compose exec api php artisan siasmk:tenant-migrate
```

The command iterates active tenants and reports failures; verify its exit code and logs before reopening application traffic.

## Authentication API

- `POST /api/v1/auth/login` with `identifier` (username or email), `password`, optional `device_name`, and `mfa_code` when MFA is enabled.
- `POST /api/v1/auth/password/forgot` with `email`; `POST /api/v1/auth/password/reset` with `email`, emailed `token`, `password`, and `password_confirmation`. The token expires after 60 minutes and successful reset revokes all sessions.
- Configure `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, and `MAIL_FROM_ADDRESS` in the root `.env` for real email delivery. Local development can use `MAIL_MAILER=log` to inspect messages in API logs; do not use the log mailer in production.
- `GET /api/v1/auth/me` with a Bearer token.
- `POST /api/v1/auth/logout` with a Bearer token.
- `GET /api/v1/auth/school/context` with a Bearer token and `X-Tenant-Slug`; the slug is only a selector and an active membership is always verified in the platform database.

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
- Production still needs managed secret storage, TLS, backup/PITR, restore drills, MFA enforcement policy, verified SMTP delivery, security monitoring, and a reviewed tenant provisioning workflow.

## Current state

This is an actively developed foundation with multiple initial module workflows. It is not production-complete. Check `docs/ROADMAP.md` for remaining feature tests, security controls, operational integrations and acceptance gates. Do not use production school data until the release checklist is satisfied.

## Create the first platform administrator

After the platform migrations complete, create the initial platform super administrator interactively. The password prompt is hidden and requires at least 12 characters:

```powershell
docker compose exec api php artisan siasmk:platform-admin
```

The command creates a user with the `platform_super_admin` role and writes an append-only platform audit event. Run it only for trusted administrators.
