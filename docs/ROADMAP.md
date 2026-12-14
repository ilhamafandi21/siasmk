# SIASMK Delivery Roadmap

## R0 — Runtime and repository foundation
- [x] Monorepo, Docker Compose, Nginx, PostgreSQL, Redis, worker, scheduler, CI.
- [x] Laravel API bootstrap and React application shell.
- [x] Platform database migrations and school database-per-tenant registry.
- [x] Automated clean-stack smoke test, platform migration, tenant provisioning, and tenant migration.

## R1 — Identity, tenancy, and authorization (partial)
- [x] Username/email login, Sanctum token authentication, rate-limited login.
- [x] Tenant membership verification, isolated PostgreSQL connections, scoped context cleanup.
- [x] Platform roles, school membership roles, append-only platform audit events.
- [x] Single-use portal invitations for student, guardian, and staff identities.
- [ ] MFA, password recovery lifecycle, full permission catalogue, organizational scopes, support grants and break-glass workflow.
- [ ] Queue tenant-context lifecycle hooks and comprehensive cross-tenant penetration tests.

## R2 — School setup and academic core (partial)
- [x] School profile, organizational units, vocational study programs, academic years, semesters, subjects, rooms, classes, calendar events.
- [x] Curriculum draft, Vice Principal Curriculum review, Principal approval, activation, and history retention.
- [x] Staff-to-class/subject assignment records.
- [x] Timetable create/edit/publish, class/teacher/room overlap checks.
- [ ] Timetable templates, drag-and-drop UI, substitution workflow, schedule version comparison, and full teacher assignment administration UI.

## R3 — Student lifecycle and learning (partial)
- [x] Student, guardian, staff profiles and enrollment records.
- [x] PPDB periods and application review; accepted applicants become enrolled students.
- [x] Promotion workflow: Homeroom Teacher → Vice Principal Curriculum → Principal.
- [x] Student transfer and graduation decision records.
- [x] Attendance sessions, expiring QR tokens, duplicate-check-in prevention, optional GPS-radius signal, manual attendance, absence-request approval.
- [x] Assessment setup, score entry, grade locking, and audited grade-change requests.
- [x] Verified student and guardian portals for profile, attendance, grades, schedule, children, and absence requests.
- [ ] Question bank, online/offline exams, assignments, remedial/enrichment, report cards, PKL/UKK/PjBL/portfolio and certification workflows.
- [ ] Guardian notification delivery and class/teacher assignment-level UI.

## R4 — Administration and operations (not yet complete)
- [ ] TU correspondence, document archive, retention policies, legal holds.
- [ ] HR, contracts, attendance, payroll, manual deductions and payroll approvals.
- [ ] Chart of accounts, budgeting, double-entry accounting, student invoices, receipts, refunds, payment gateway adapters and reconciliation.
- [ ] Assets, inventory, procurement, facilities and maintenance.
- [ ] Library catalogue, copies, loans, returns, reservations and fines.

## R5 — Integrations and portals (partial)
- [x] Authenticated student and guardian portal APIs.
- [ ] Official WhatsApp Business integration, delivery callbacks, templates and consent.
- [ ] Dapodik import/export using supported official mechanisms, mapping, conflict review and reconciliation.
- [ ] Email/SMS delivery adapters and notification preferences.

## R6 — Privacy, security and production release (not yet complete)
- [ ] MFA, secrets management, tenant-aware audit coverage, data classification, privacy requests, consent and incident response.
- [ ] S3-compatible object storage, malware scanning, signed URLs and legal hold.
- [ ] Backup/PITR, restore drills, disaster recovery, monitoring, SLO/RPO/RTO and load testing.
- [ ] WCAG 2.2 AA accessibility audit, localization QA, migration rehearsal and acceptance sign-off.

## Definition of done
A milestone is complete only when implementation, migrations, authorization, automated tests, documentation, and a clean-environment verification are present. A checked item indicates implemented code, not necessarily a production-certified feature. Items marked partial or pending must not be represented as complete.
