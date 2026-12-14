# SIASMK — Sistem Informasi Akademik dan Manajemen SMK

SIASMK is a modular monolith for Indonesian vocational schools, designed for multi-school operation with database-per-tenant isolation.

> **Development status:** active implementation. The repository currently includes the multi-tenant runtime, school academic master data, student lifecycle, admissions, scheduling, attendance, assessments, and verified student/guardian portals. Finance, HR/payroll, assets, TU, library, external integrations, and production hardening remain incomplete. Do not use production school data yet.

## Architecture

- Frontend: React + TypeScript + Vite.
- Backend: Laravel REST API (PHP 8.3+).
- Data: PostgreSQL platform database plus a dedicated database per school tenant. The local Compose bootstrap role is separate from the least-privilege platform application role.
- Runtime: Docker Compose, Nginx, Redis, queue worker, scheduler.
- Storage: S3-compatible object storage adapter (local development storage initially).

## Core security invariants

1. Tenant identity is derived from the authenticated principal and platform tenant registry, never trusted from request-supplied tenant identifiers.
2. Tenant database credentials are resolved server-side and use least privilege.
3. Tenant context is cleared after every HTTP request and queued job.
4. Cross-tenant support access requires explicit, scoped, expiring approval and an immutable audit event.
5. School-owned records are accessed through tenant-scoped services and authorization policies.

## Repository layout

```text
backend/       Laravel API
frontend/      React + TypeScript application
infra/         Nginx and deployment configuration
docs/          Architecture, ADRs, runbooks, release checklist
```

## Local development

See `docs/DEVELOPMENT.md`. Never commit real credentials, production data, or `.env` files.

## Release gates

- [ ] Fresh clone builds without manual source edits.
- [ ] Platform and tenant database migrations pass.
- [ ] Tenant isolation and authorization tests pass.
- [ ] API and frontend automated tests pass.
- [ ] Docker health checks pass for all services.
- [ ] Backup and restore procedure is verified.
- [ ] Security, accessibility (WCAG 2.2 AA), and performance reviews completed.

## License

MIT. See `LICENSE`.
