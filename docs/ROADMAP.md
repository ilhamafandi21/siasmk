# SIASMK Delivery Roadmap

A feature is considered implemented only when the code, migration, authorization, and automated verification exist. "Implemented" does not mean production-certified.

## R0 — Runtime and repository foundation
- [x] Monorepo, Docker Compose, Nginx, PostgreSQL, Redis, worker, scheduler, CI.
- [x] Laravel API bootstrap and React application shell.
- [x] Platform registry and database-per-tenant provisioning.
- [x] Automated clean-stack smoke test, platform migration, tenant provisioning and tenant migrations.

## R1 — Identity, tenancy and authorization (partial)
- [x] Username/email login, Sanctum tokens, rate-limited login.
- [x] Tenant membership verification, isolated PostgreSQL connections, request context cleanup.
- [x] Platform/school roles, append-only platform audit events.
- [x] Single-use invitations for student, guardian and staff accounts.
- [~] Public school registration requests, platform review UI/API, approved tenant provisioning CLI and first School Administrator bootstrap CLI. Contact verification, self-service provisioning and automated account invitation delivery remain outstanding.
- [x] TOTP MFA setup/confirmation/disable, one-time recovery codes, rate-limited password recovery and session revocation on reset.
- [~] Permission catalogue and role defaults for high-risk finance reporting, finance operations, Dapodik, privacy incidents, data-subject requests and consent-management actions, payroll management/approval/payment, curriculum management/activation, grading and procurement actions; tenant-scoped role overrides with an administrator matrix UI, audit events, and route-wiring regression coverage for 68 route/method/permission combinations across finance, privacy, HR, curriculum, assets, inventory, office, archive and library are implemented. Full endpoint coverage, authenticated tenant-isolation integration tests, organizational scopes and support grants/break-glass workflow remain outstanding.
- [ ] Queue tenant-context lifecycle hooks, tamper-evident external audit sink and cross-tenant penetration tests.

## R2 — School setup and academic core (partial)
- [x] School profile, organizational units, vocational programs, academic years, semesters, subjects, rooms, classes and calendar.
- [x] Curriculum review by Vice Principal Curriculum then Principal; activation and history.
- [x] Staff-to-class/subject assignments.
- [x] Timetable CRUD, publish/unpublish and class/teacher/room overlap checks.
- [x] Weighted report-card generation and approval/publish lifecycle.
- [ ] Timetable templates, drag-and-drop UI, substitution recommendations and full version comparison.

## R3 — Student lifecycle and learning (partial)
- [x] Student, guardian, staff profiles and enrollment records.
- [x] PPDB period and application review; accepted applicant enrollment.
- [x] Promotion workflow: Homeroom Teacher → Vice Principal Curriculum → Principal.
- [x] Student transfers and graduation decisions.
- [x] Attendance sessions, expiring QR, duplicate check-in prevention, optional GPS-radius signal, manual attendance and absence approval.
- [x] Assessment setup, score entry, grade locking and audited grade-change requests.
- [x] Verified student and guardian portals.
- [~] Initial backend migrations, APIs and web screens for assignments, question banks, exams, objective/essay grading, remedial/enrichment, PKL evaluation, UKK, portfolio review and certifications are present. Dedicated feature tests, offline exam handling, PjBL evidence workflows and full portal UX remain outstanding.
- [ ] More detailed report-card grading scales, comments, printable documents and notification delivery.

## R4 — Administration and operations (partial)
- [x] Chart of accounts, fiscal periods, journal entries with balanced debit/credit posting, student invoices, manual payments and refund approvals.
- [x] Signed, idempotent payment webhook receiver.
- [~] Staff contracts and leave requests are permission-gated for Principal/School TU; payroll viewing is limited to Principal/Treasurer and payroll mutation retains separate management/approval/payment permissions. Payroll runs still use manual earnings/deductions; statutory payroll compliance remains outstanding.
- [~] Asset register, asset assignment/return, inventory ledger with stock-negative prevention, procurement request review and maintenance work orders are implemented; granular permission gates now cover 27 asset, inventory, office, archive and library routes. Procurement receiving, vendor management, depreciation runs, maintenance completion and inventory stock counts remain outstanding.
- [x] Incoming/outgoing correspondence records, private local archive upload/download, retention metadata and legal holds, with granular office/archive permissions.
- [x] Library catalogue, copy tracking, loans and returns, with library-management permission gates.
- [~] Read-only trial balance, income statement and balance sheet APIs with date filters.
- [ ] Provider-specific payment checkout/settlement/refund adapters, bank reconciliation, budgets, closing entries and complete double-entry source automation.
- [ ] Payroll components, attendance-to-payroll integration, statutory PPh21/BPJS workflow (manual external deductions only for now).
- [ ] Procurement receiving, vendor management, depreciation runs, maintenance completion and inventory stock counts.
- [ ] Retention automation, S3-compatible storage, malware scanning, document preview and complete archive access policy.

## R5 — Integrations and portals (partial)
- [x] Student/guardian portals with server-side relationship verification.
- [x] Per-school encrypted WhatsApp Cloud API credentials, opt-in checks, approved template sending via queue and delivery callbacks.
- [x] Configurable Dapodik field ownership/mapping and CSV staging, validation, apply and export.
- [ ] Verify mappings against the school's exact official Dapodik export/import package and supported official mechanisms; this adapter is not a direct Dapodik API.
- [ ] Email/SMS providers, notification preferences, delivery retry dashboard and broader communication workflows.
- [ ] External payment gateway checkout adapters and reconciliation.

## R6 — Privacy, security and production release (partial)
- [x] Consent records, data-subject request tracking and security incident register.
- [x] Append-only platform audit events and encrypted tenant integration credentials.
- [ ] Automated privacy fulfilment/deletion workflow, data classification enforcement, DPIA/ROPA, incident playbooks and regulatory notification controls.
- [~] TOTP MFA and password recovery are implemented; enforceable MFA policy, secret rotation, malware scanning, TLS deployment, backup/PITR, restore drills, disaster recovery, monitoring, SLO/RPO/RTO and load testing remain outstanding.
- [ ] WCAG 2.2 AA audit, localization QA, migration rehearsal, security review and formal acceptance.

## Definition of done

A milestone is complete only after implementation, authorization, automated tests, documentation and a clean-environment verification. Remaining items must not be represented as complete or production-certified.
