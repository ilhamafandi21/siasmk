# SIASMK

School Information & Academic Management System for Indonesian vocational schools (SMK).

## Architecture

- Frontend: React + TypeScript
- Backend: Laravel REST API
- Data: PostgreSQL platform database plus a separate PostgreSQL database for each school tenant
- Runtime: Docker Compose, Nginx, Redis, queue worker and scheduler
- Design: modular monolith with server-side RBAC and tenant resolution

## Current implementation

The repository contains working development foundations and initial vertical slices for:
- Authentication with TOTP MFA, one-time recovery codes, email password recovery, session revocation, platform roles, tenant membership, isolated school database provisioning and migrations; public school registration requests, platform review console and first school administrator bootstrap.
- School profile, academic master data, curriculum approval, staff/class/subject assignments and timetable conflict checks.
- Student/staff profiles, PPDB, promotion/transfer/graduation workflows, attendance QR, assessment locking and report cards.
- Verified student and guardian portals with access scoped to linked records; initial assignment submission and online exam attempts with objective auto-marking and manual essay grading.
- Double-entry journal posting checks, trial balance, income statement and balance sheet reports, student invoices, manual payment recording and signed payment webhook processing.
- HR contracts, leave requests and manual payroll workflow; asset register, inventory transactions, procurement requests and maintenance work orders.
- TU correspondence, private local archive file storage, retention metadata and legal holds; library catalogue, copies and loans.
- Initial vocational workflows for PKL placements/evaluation, UKK records, student portfolios and certifications.
- WhatsApp Business Cloud API configuration per school, consent checks, approved template queueing and delivery callbacks.
- Data subject requests, consent records, security incident records and a configurable CSV-based Dapodik mapping/import/export adapter.

This is **not yet production-complete**. Dedicated learning/vocational feature tests, offline exam workflows, PjBL evidence, provider-specific payment checkout adapters, official Dapodik format certification, MFA policy enforcement and verified production SMTP delivery, accounting closing/reconciliation, statutory payroll integrations, S3 storage, malware scanning, backup/restore drills, monitoring, accessibility certification and complete operational UI are still pending. See [delivery roadmap](docs/ROADMAP.md).

## Quick start

See [Development Guide](docs/DEVELOPMENT.md) for Windows PowerShell and Docker instructions.

## API contract

See [API Overview](docs/API.md). API base path is `/api/v1`.

## Security

Do not commit `.env`, real secrets, student data, or production exports. Do not use production school data until the security, privacy, migration, backup, and release checklists are complete.

## Development progress log

### 2026-12-15 — Tenant role permission management

- Audited the existing tenant permission resolver, school access-control controller, route middleware and delivery roadmap.
- Implemented tenant-scoped role permission override handling in the school database, preserving the original `created_at` value when an existing override is updated.
- Added an explicit tenant-schema readiness response before an administrator changes a permission.
- Kept configured role defaults active when the override table is not yet present during tenant migration rollout.
- Recorded the previous effective permission and new grant/deny value in the school audit event.
- Added regression tests for role/permission pair isolation, explicit deny behavior, empty role lists and unknown permission catalogue entries.
- Corrected the permission configuration comment so it describes the implemented tenant override behavior.
- Existing administrator permission matrix UI remains the entry point; backend authorization remains authoritative.
- Known security work still open: permission middleware is not yet applied to every sensitive endpoint, and organizational scopes, cross-tenant penetration tests, support grants/break-glass and external tamper-evident audit storage are not complete.
- Verification for commit `d6f81140f80d4da5b050af5e59b40211ce5fb597`: backend tests passed and frontend typecheck/build passed. Docker integration was still running at the time of this log. A new CI run is triggered by the subsequent README/config documentation commit; check the Actions result before merging the pull request.
- Work is tracked in [PR #1](https://github.com/ilhamafandi21/siasmk/pull/1). This branch is not merged into `main` and is not production-certified.

### 2026-12-15 — Sensitive route authorization regression coverage
- Added `SchoolSensitiveRouteAuthorizationTest` to assert that 18 high-risk school API routes retain their expected permission middleware (finance, report cards, privacy incidents, Dapodik apply, procurement review, payroll approval/payment, and curriculum activation).
- This is a route-configuration regression test: it protects middleware wiring but does not replace authenticated tenant-isolation/integration tests or a full endpoint authorization audit.
- The change is committed to `feature/tenant-permission-management`; CI must complete on the resulting branch head before this test is considered verified.

### 2026-12-15 — Privacy incident creation authorization
- Applied the existing `privacy.incidents.manage` permission to both creation and update of security incidents. Previously, incident updates were permission-gated but creation relied only on the surrounding school-role middleware.
- Extended the route-wiring regression test to cover the incident creation endpoint as well.
- This closes a specific authorization inconsistency; it does not certify all privacy/data-governance endpoints or replace authenticated tenant-isolation tests.

### 2026-12-15 — Data subject request authorization
- Added the catalogued `privacy.data_subject_requests.manage` permission and granted it by default to the Principal role; School Administrator retains access through the wildcard default.
- Protected data-subject request creation and status/response handling with the new permission.
- Extended the route-wiring regression test to cover both endpoints. This narrows the authorization gap for privacy-rights request handling, but does not certify all consent, retention, archive, or privacy workflows.


### 2026-12-15 — Consent mutation authorization
- Added the missing `privacy.data_subject_requests.manage` entry to the permission catalogue and removed a duplicated Principal default entry found during the follow-up audit.
- Added `privacy.consents.manage` to the permission catalogue and Principal defaults.
- Protected school consent grant/withdraw and WhatsApp consent opt-in/opt-out mutation routes with the consent-management permission; read-only consent routes remain role-gated.
- Extended the route-wiring regression test from 18 to 22 protected high-risk routes. This remains a route-configuration check, not authenticated tenant-isolation proof.


### 2026-12-15 — Finance mutation authorization
- Added `finance.operations.manage` to the permission catalogue and the Principal and School Treasurer defaults; School Administrator retains wildcard access.
- Protected account creation, fiscal-period creation, journal-entry drafting/line entry, invoice creation and refund requests with the new permission. Posting, payment recording, period closing and refund approval retain their separate existing permissions.
- Expanded route-wiring regression coverage from 22 to 28 protected endpoints. Authenticated tenant authorization and business-rule integration tests remain separate work.


### 2026-12-15 — Payroll lifecycle authorization
- Added `hr.payroll.manage` to the permission catalogue and Principal/School Treasurer defaults.
- Protected payroll-period creation, payroll-run creation and payroll submission. Approval and marking-paid retain their separate permissions to preserve the approval/payment separation.
- Added role-default tests proving the permission is available to Principal and Treasurer but not School TU or Teacher.
- Expanded route-wiring regression coverage from 28 to 31 protected endpoints. Payroll calculation, statutory compliance and authenticated tenant tests remain outstanding.


### 2026-12-15 — Curriculum lifecycle authorization
- Added `academics.curriculum.manage` to the permission catalogue and Principal/Vice Principal Curriculum defaults.
- Protected curriculum creation, submission for review and review decisions; curriculum activation retains its separate Principal-only permission.
- Added role-default tests and expanded route-wiring regression coverage from 31 to 34 protected endpoints.


### 2026-12-15 — Operational module authorization
- Added catalogued permissions for assets, inventory, office correspondence/retention, archive read/write/legal holds and library operations.
- Applied permission middleware to asset and inventory access, stock transactions, correspondence, retention policies, archive listing/download/upload/metadata, legal-hold lifecycle, and library catalogue/loan routes.
- Preserved existing role middleware and existing procurement-review permission. Legal-hold management is intentionally limited to Principal and School Administrator defaults.
- Added role-default tests and expanded route-wiring regression coverage from 34 to 61 route/method/permission combinations.
- This does not replace future resource-level ownership checks or authenticated tenant-isolation tests.


### 2026-12-15 — HR and payroll read-access authorization
- Added `hr.staff.manage`, `hr.leave.manage` and `hr.payroll.view` to the permission catalogue and role defaults.
- Protected contract listing/creation, leave request listing/creation/review and payroll period/run reads.
- Kept payroll write, approval and payment permissions separate. Principal and School TU retain staff/leave access; payroll reads are limited to Principal and School Treasurer.
- Expanded route-wiring regression coverage from 61 to 68 route/method/permission combinations and added role-default assertions.

- Follow-up CI correction: registered the three HR permissions in the central catalogue and removed duplicated Principal entries after the test suite exposed the mismatch.
