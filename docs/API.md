# SIASMK API Overview

Base path: `/api/v1`. Protected routes require `Authorization: Bearer <token>`. School routes also require `X-Tenant-Slug: <school-slug>`. The slug selects a tenant only; the API verifies active membership in the platform database before opening the school's isolated database.

## School registration and platform administration

- Public registration request: `POST /public/school-registration-requests` (rate limited; creates a pending request only).
- Platform administrators: `GET /platform/tenant-registration-requests?status=pending`, `POST /platform/tenant-registration-requests/{id}/review` with `decision=approve|reject` and a rejection reason when rejecting.
- Approved requests are provisioned from a trusted operator shell using `siasmk:tenant-provision {school_name} {slug} --registration-request={id}`. The command validates the approved request and marks it provisioned only after the tenant database and schema are active.
- Initial school administrator: `siasmk:school-admin {slug} --name=... --username=... --email=...` (trusted CLI only; prompts for a hidden password for a new user).

## Authentication and platform

- `POST /auth/login` — `identifier` (username/email), `password`, optional `device_name`.
- `GET /auth/me`, `POST /auth/logout`, `GET /auth/sessions`, `DELETE /auth/sessions/{tokenId}` (only the authenticated user's tokens), `POST /auth/password` (requires current password, confirmed strong new password; revokes other sessions).
- MFA: `POST /auth/mfa/setup` returns a temporary TOTP secret and otpauth URI (10-minute setup window); `POST /auth/mfa/confirm` verifies the authenticator code and returns one-time recovery codes; `POST /auth/mfa/disable` requires the current password and a valid TOTP or unused recovery code. Login requires `mfa_code` when MFA is enabled. Recovery codes are stored as hashes and consumed once.
- Password recovery: `POST /auth/password/forgot` accepts `email` and sends a 64-character one-time token by email; response is deliberately generic to avoid account enumeration. `POST /auth/password/reset` accepts `email`, `token`, `password`, and `password_confirmation`. Tokens expire after 60 minutes, are single-use, and successful reset revokes all existing API sessions. Configure SMTP before using this flow.
- `GET /platform/status` — platform administrator only.
- `POST /school/portal/claim` — authenticated user claims a single-use school invitation using `X-Tenant-Slug`.

## School setup and academic core

- `GET /school/profile`, `PUT /school/profile`.
- `GET|POST /school/academic/{resource}`; `GET|PUT|PATCH|DELETE /school/academic/{resource}/{id}`.
- Resources: `organization-units`, `study-programs`, `academic-years`, `semesters`, `subjects`, `rooms`, `classes`, `calendar-events`.
- Curriculum: `GET|POST /school/curriculum`, `POST /school/curriculum/{id}/submit|review|activate`. Review order is Vice Principal Curriculum then Principal.
- Timetable: `GET|POST /school/schedule`, `PATCH /school/schedule/{id}`, `POST /school/schedule/{id}/publish|unpublish`, `DELETE /school/schedule/{id}`.
- Staff assignments: `GET|POST /school/staff-assignments`, `DELETE /school/staff-assignments/{id}`.
- Report cards: `GET|POST /school/report-cards`, `GET /school/report-cards/{id}`, `POST /school/report-cards/generate`, `POST /school/report-cards/{id}/submit|review|approve|publish`.

## People, PPDB and student lifecycle

- `GET|POST /school/students`, `GET /school/students/{id}`, `PATCH /school/students/{id}`.
- `POST /school/students/{id}/enrollments`, `POST /school/students/{id}/guardians`.
- `GET|POST /school/staff`.
- `GET|POST /school/admission/periods`, `PATCH /school/admission/periods/{id}/status`.
- `GET|POST /school/admission/applications`, `POST /school/admission/applications/{id}/review`.
- `POST /school/students/{id}/promotion-cases`, `POST /school/promotion-cases/{id}/review`. Approval order is Homeroom Teacher → Vice Principal Curriculum → Principal.
- `GET|POST /school/student-transfers`, `POST /school/student-transfers/{id}/review`.
- `GET|POST /school/graduation-records`, `POST /school/graduation-records/{id}/approve`.

## Attendance, assessment and portals

- Attendance: `GET|POST /school/attendance/sessions`, `POST /school/attendance/sessions/{id}/qr|records|close`, `POST /school/attendance/qr/check-in`.
- Assessment: `GET|POST /school/assessments`, `GET|POST /school/assessment-components`, `POST /school/assessments/{id}/publish|scores|lock-grades`, `POST /school/grade-scores/{id}/change-requests`, `POST /school/grade-change-requests/{id}/review`.
- Absence: `GET /school/absence-requests`, `POST /school/absence-requests/{id}/review`.
- Student portal: `GET /school/student-portal/profile|report-cards|attendance|grades|schedule`.
- Guardian portal: `GET /school/parent-portal/children`, `GET /school/parent-portal/children/{studentId}/attendance|grades|report-cards`, `POST /school/parent-portal/children/{studentId}/absence-requests`.
- Portal invitations: `POST /school/portal/invitations`; claims use the single-use token.

## Learning, assessment and vocational SMK

- Assignments: `GET|POST /school/learning/assignments`, `POST /school/learning/assignments/{id}/publish`, `GET /school/learning/assignments/{id}/submissions`, `POST /school/learning/submissions/{id}/grade`.
- Question banks: `GET|POST /school/learning/question-banks`, `POST /school/learning/question-banks/{id}/questions`.
- Exams: `GET|POST /school/learning/exams`, `POST /school/learning/exams/{id}/publish`, `POST /school/learning/exam-answers/{id}/grade`.
- Student exam flow: `GET /school/student-portal/assignments|exams`, `POST /school/student-portal/assignments/{id}/submit`, `POST /school/student-portal/exams/{id}/start`, `POST /school/student-portal/exam-attempts/{id}/answers|submit`.
- Remedial/enrichment: `POST /school/learning/remedial|enrichment`.
- PKL/UKK: `GET|POST /school/pkl/placements`, `POST /school/pkl/placements/{id}/evaluations`, `POST /school/ukk-assessments`.
- Portfolio/certification: `GET|POST /school/portfolio/items`, `POST /school/portfolio/items/{id}/review`, `GET|POST /school/certifications`.

The learning and vocational APIs have an initial implementation, including assignment publication/submission, question bank creation, exam snapshots and attempts, objective auto-marking, manual essay grading, remedial/enrichment records, PKL evaluation, UKK records, portfolio review and certification records. The teacher scope is enforced against active class/subject assignments; school leadership roles have broader school-level access. These workflows still require dedicated feature tests, full user-interface coverage, and operational acceptance before being treated as complete.

## Finance and accounting

- `GET|POST /school/finance/accounts`.
- Read-only reports: `GET /school/finance/reports/trial-balance?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD`, `GET /school/finance/reports/income-statement?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD`, `GET /school/finance/reports/balance-sheet?as_of=YYYY-MM-DD`.
- `GET|POST /school/finance/fiscal-periods`, `POST /school/finance/fiscal-periods/{id}/close`.
- `GET|POST /school/finance/journal-entries`, `POST /school/finance/journal-entries/{id}/lines|post`.
- `GET|POST /school/finance/invoices`, `POST /school/finance/payments`.
- `POST /school/finance/payments/{id}/refunds`, `POST /school/finance/refunds/{id}/review`.
- Signed provider callbacks: `POST /webhooks/payments/{provider}` with `X-Payment-Signature`. Current implementation has manual payment recording and a generic webhook receiver; provider checkout adapters are still pending.

## HR, assets, TU and library

- HR: `GET|POST /school/hr/contracts`, `GET|POST /school/hr/leave-requests`, `POST /school/hr/leave-requests/{id}/review`, `GET|POST /school/hr/payroll-periods`, `GET|POST /school/hr/payroll-runs`, `POST /school/hr/payroll-runs/{id}/submit|approve|paid`. Payroll additions/deductions are manually supplied; PPh21/BPJS calculations are not integrated.
- Assets: `GET|POST /school/assets`, `POST /school/assets/categories`, `POST /school/assets/{id}/assignments`, `POST /school/assets/assignments/{id}/return`, `POST /school/assets/{id}/maintenance`.
- Inventory: `GET|POST /school/inventory/items`, `POST /school/inventory/items/{id}/transactions`, `GET|POST /school/inventory/procurement-requests`, `POST /school/inventory/procurement-requests/{id}/review`.
- TU: `GET|POST /school/office/correspondence`, `GET|POST /school/office/retention-policies`, `GET /school/office/archive-documents`, `POST /school/office/archive-documents` (multipart file upload), `GET /school/office/archive-documents/{id}/download`, `POST /school/office/legal-holds`, `POST /school/office/legal-holds/{id}/release`. Current archive storage is private local disk; S3 and malware scanning remain pending.
- Library: `GET|POST /school/library/books`, `POST /school/library/books/{id}/copies`, `GET|POST /school/library/loans`, `POST /school/library/loans/{id}/return`.

## Privacy and security operations

- `GET|POST /school/privacy/consents`, `POST /school/privacy/consents/{id}/withdraw`.
- `GET|POST /school/privacy/data-subject-requests`, `POST /school/privacy/data-subject-requests/{id}/update`.
- `GET|POST /school/privacy/security-incidents`, `PATCH /school/privacy/security-incidents/{id}`.
- WhatsApp opt-in: `GET|POST /school/privacy/whatsapp-consents`, `POST /school/privacy/whatsapp-consents/{id}/withdraw`.

## WhatsApp Business Cloud API

Each school configures its own encrypted credentials:
- `GET|PUT /school/integrations/whatsapp/config`
- `POST /school/integrations/whatsapp/verify`
- `POST /school/integrations/whatsapp/templates`, `POST /school/integrations/whatsapp/templates/{id}/approve` (after approval in Meta Business Manager)
- `POST /school/integrations/whatsapp/messages`, `GET /school/integrations/whatsapp/outbox`
- Meta webhook: `GET|POST /webhooks/whatsapp/{tenantSlug}`; webhook POST is verified using the configured Meta App Secret.
Sending requires active opt-in for the recipient and purpose, an approved template, and a verified integration. Configure the Meta webhook callback URL with the school's slug.

## Dapodik file exchange adapter

- `GET|POST /school/dapodik/mappings`
- `GET /school/dapodik/jobs`
- `POST /school/dapodik/imports/students` (CSV upload)
- `POST /school/dapodik/jobs/{id}/validate|apply`
- `GET /school/dapodik/exports/students` (CSV download)

The adapter uses administrator-configured field mappings and respects field ownership when applying imports. It is a generic CSV exchange/staging adapter, not a direct Dapodik API or a certified parser for every official Dapodik export format. Validate mappings against the school's actual official export package before operational use.

## Authorization and production caveats

Roles are enforced server-side. Student and guardian data requires verified account-to-person mappings. Teacher operations require active class/subject assignments. Sensitive mutations write platform audit events. The current implementation is a development foundation; production readiness still requires full automated authorization coverage, MFA, S3/malware scanning, backup/restore tests, accessibility review, security testing, monitoring and formal acceptance.
