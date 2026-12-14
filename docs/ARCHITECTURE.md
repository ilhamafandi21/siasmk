# Architecture Overview

## System shape

SIASMK uses a modular monolith: one Laravel application with bounded modules and explicit internal contracts. This reduces deployment complexity while retaining module boundaries.

## Tenancy model

- The platform database stores tenant registry, platform users, tenant database locator metadata, plans/features (without charging schools a platform subscription), support grants, and platform audit records.
- Each school has a separate PostgreSQL database and a dedicated database role. A one-shot provisioning container uses the PostgreSQL bootstrap credential to create the role/database, encrypts the tenant password into the platform registry, runs tenant migrations, and activates the tenant only after successful initialization. Long-running application containers do not receive the bootstrap credential.
- A central analytics store receives approved, minimized aggregates; it is not a back door to operational tenant data.
- The tenant resolver accepts a tenant selected by an authenticated membership/session and verifies it against the platform registry. A raw request header or body field is never sufficient proof of tenant membership.
- Tenant connection configuration is assembled from server-side secrets. Connection pools are purged/reconnected when switching tenants.
- Tenant context is cleared in middleware finally blocks and queue-job lifecycle hooks.

## Request flow

1. Authenticate user against platform identity.
2. Resolve active membership and tenant from trusted server-side state.
3. Authorize action using role, permission, organizational scope, assignment, and data classification.
4. Establish tenant DB connection.
5. Execute module service and record audit event for sensitive mutations.
6. Clear tenant connection/context even on exceptions.

## Bounded modules

Platform: tenant registry, identity, support grants, feature configuration, platform audit.
School: organization, academic calendar, curriculum, admissions, scheduling, attendance, assessment, learning, student/guardian portals, HR, correspondence, finance/accounting, payments, assets, facilities, library, communications, Dapodik exchange, reporting.

## Operational principles

- API contracts are versioned.
- Migrations are forward-only in production; rollback is an application release rollback plus a separately planned data recovery, not blind destructive schema rollback.
- Redis is used for cache, rate limiting, and queue transport; PostgreSQL remains the source of truth.
- Files use private object storage and short-lived signed URLs, with malware scanning and tenant-scoped metadata.
- All secrets are externalized; no credentials are committed.
