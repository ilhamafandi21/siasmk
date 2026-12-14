# SIASMK API Overview

Base path: `/api/v1`. JSON is used for request and response bodies. Protected routes require `Authorization: Bearer <token>`. School routes also require `X-Tenant-Slug: <school-slug>`; this header only selects a tenant. The API verifies the authenticated user's active membership in the platform database before opening the isolated school database.

## Authentication

- `POST /auth/login` — `identifier` (username or email), `password`, optional `device_name`.
- `GET /auth/me` — current authenticated user.
- `POST /auth/logout` — revoke current Sanctum token.
- `GET /school/context` — verified active school context.

## School setup and academic master data

- `GET /school/profile`, `PUT /school/profile`.
- `GET|POST /school/academic/{resource}`.
- `GET|PUT|PATCH|DELETE /school/academic/{resource}/{id}`.

Supported resource names: `organization-units`, `study-programs`, `academic-years`, `semesters`, `subjects`, `rooms`, `classes`, `calendar-events`.

Curriculum endpoints: `GET|POST /school/curriculum`, `POST /school/curriculum/{id}/submit`, `POST /school/curriculum/{id}/review`, `POST /school/curriculum/{id}/activate`. Review order is Vice Principal Curriculum then Principal.

## People, PPDB and lifecycle

- `GET|POST /school/students`, `GET /school/students/{id}`, `PATCH /school/students/{id}`.
- `POST /school/students/{id}/enrollments`, `POST /school/students/{id}/guardians`.
- `GET|POST /school/staff`.
- `GET|POST /school/admission/periods`, `PATCH /school/admission/periods/{id}/status`.
- `GET|POST /school/admission/applications`, `POST /school/admission/applications/{id}/review`.
- `POST /school/students/{id}/promotion-cases`, `POST /school/promotion-cases/{id}/review`.
- `GET|POST /school/student-transfers`, `POST /school/student-transfers/{id}/review`.
- `GET|POST /school/graduation-records`, `POST /school/graduation-records/{id}/approve`.

## Scheduling, attendance and assessment

- `GET|POST /school/staff-assignments`, `DELETE /school/staff-assignments/{id}`.
- `GET|POST /school/schedule`, `PATCH /school/schedule/{id}`, `POST /school/schedule/{id}/publish`, `POST /school/schedule/{id}/unpublish`, `DELETE /school/schedule/{id}`.
- `GET|POST /school/attendance/sessions`, `POST /school/attendance/sessions/{id}/qr`, `POST /school/attendance/sessions/{id}/records`, `POST /school/attendance/sessions/{id}/close`.
- `POST /school/attendance/qr/check-in` — student self-check-in using verified student account, short-lived token, enrollment validation and optional GPS-radius signal.
- `GET|POST /school/assessments`, `GET|POST /school/assessment-components`, `POST /school/assessments/{id}/publish`, `POST /school/assessments/{id}/scores`, `POST /school/assessments/{id}/lock-grades`.
- `POST /school/grade-scores/{id}/change-requests`, `POST /school/grade-change-requests/{id}/review`.
- `GET /school/absence-requests`, `POST /school/absence-requests/{id}/review`.

## Student and guardian portals

- Student: `GET /school/student-portal/profile|attendance|grades|schedule`.
- Guardian: `GET /school/parent-portal/children`, `GET /school/parent-portal/children/{studentId}/attendance|grades`, `POST /school/parent-portal/children/{studentId}/absence-requests`.
- School staff creates a single-use invitation at `POST /school/portal/invitations`.
- An invited account claims it at `POST /school/portal/claim` using `X-Tenant-Slug` and the invitation token. The claim endpoint intentionally does not require an existing school membership; the one-time invitation is the authorization proof.

## Authorization notes

Roles are enforced on the server. Student and guardian endpoints require verified account-to-person mappings. Guardian data is returned only for verified guardian relationships with portal access enabled. Teacher operations are checked against active staff-to-class/subject assignments. Sensitive mutations write central platform audit events.

This is an evolving API contract. Endpoints for finance, HR/payroll, assets, correspondence, library, Dapodik and WhatsApp are not implemented yet.
