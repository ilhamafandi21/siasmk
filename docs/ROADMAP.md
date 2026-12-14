# SIASMK Delivery Roadmap

## R0 — Repository and runtime foundation
- Monorepo structure, environment templates, Compose services, health checks, CI.
- Laravel API bootstrap and React application bootstrap.
- Platform database and tenant registry migrations.

## R1 — Identity, tenancy, and authorization
- Login, sessions, MFA-ready design, password hashing, rate limits.
- Tenant membership resolution and isolated DB connections.
- RBAC/permissions, organizational scope, audit trail.
- Automated cross-tenant isolation tests.

## R2 — School setup and academic core
- School profile, organizational units, programs, academic year/semester, calendar, curriculum history.
- Scheduling, rooms, teacher assignment, conflict detection, publish workflow.

## R3 — Student lifecycle and learning
- Admissions, student master, guardians, transfers, promotion, graduation, alumni.
- Attendance, assessment, report cards, assignments, exams, remedial/enrichment, PKL/UKK/PjBL/portfolio.

## R4 — Administration and operations
- TU correspondence/archive, HR, finance/accounting, payment integrations, assets, facilities, library, communication.

## R5 — Integrations and portals
- Student and guardian portals, official WhatsApp Business integration, Dapodik import/export through supported mechanisms.

## R6 — Hardening and release
- Security review, privacy workflows, accessibility WCAG 2.2 AA, load testing, backup/PITR and restore drills.
- Migration rehearsals, documentation, release packaging, Docker deployment and acceptance tests.

## Definition of done
A milestone is complete only when implementation, migrations, authorization, automated tests, documentation, and a clean-environment verification are all present. A module listed in this roadmap is planned, not implemented, until its acceptance tests pass.
