# Architecture Overview

## System shape

SIASMK uses a modular monolith: one Laravel application with bounded modules and explicit internal contracts. This reduces deployment complexity while retaining module boundaries.

## School data model

- Each installation configures one school with its own PostgreSQL database and dedicated database role. The first platform administrator creates it once from the UI; provisioning creates the database, runs school migrations, and stores its credentials encrypted in the platform registry.
- The platform database stores the single school locator, user accounts, memberships, and platform audit records.
- Platform administrators have full access to the configured school's modules. Other accounts require an active membership in that school.
- Tenant connection configuration is assembled from server-side secrets. Connection pools are purged/reconnected for each request.
- Tenant context is cleared in middleware finally blocks and queue-job lifecycle hooks.

## Request flow

1. Authenticate user against platform identity.
2. Resolve the configured school and verify the user's membership or platform administrator role.
3. Authorize action using role, permission, organizational scope, assignment, and data classification.
4. Establish tenant DB connection.
5. Execute module service and record audit event for sensitive mutations.
6. Clear tenant connection/context even on exceptions.

## Bounded modules

Platform: single-school registry, identity, platform audit.
School: organization, academic calendar, curriculum, admissions, scheduling, attendance, assessment, learning, student/guardian portals, HR, correspondence, finance/accounting, payments, assets, facilities, library, communications, Dapodik exchange, reporting.

## Operational principles

- API contracts are versioned.
- Migrations are forward-only in production; rollback is an application release rollback plus a separately planned data recovery, not blind destructive schema rollback.
- Redis is used for cache, rate limiting, and queue transport; PostgreSQL remains the source of truth.
- Files use private object storage and short-lived signed URLs, with malware scanning and tenant-scoped metadata.
- All secrets are externalized; no credentials are committed.
