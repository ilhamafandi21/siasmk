# School authorization model

SIASMK uses two authorization layers on school APIs:

1. The platform administrator role or an active school membership establishes that the signed-in user may access the configured school. Platform administrators have full school access.
2. Fine-grained permission middleware gates selected sensitive actions using the active role set for that tenant.

Permissions are additive across a user's active memberships in the same tenant. A membership in another tenant is never considered. Unknown roles and permission keys are denied. The School Administrator default role is granted every permission in the current catalogue.

## Current high-risk permission defaults

| Role | Granted sensitive actions |
|---|---|
| School Administrator | All permissions in the catalogue |
| Principal | Finance reports and period close; refund approval; Dapodik import apply; security incident management; payroll approval; report-card approval/publication; grade lock/change review; curriculum activation; procurement review |
| School Treasurer | Finance reports; journal posting; payment recording; fiscal-period close; payroll paid-state recording |
| School TU | Procurement request review |
| Vice Principal Curriculum | Report-card approval/publication; grade lock/change review |
| Teacher, Homeroom Teacher, Student, Parent/Guardian | No additional permissions in this high-risk catalogue; existing route role checks and domain-level scopes still apply |

## Enforced endpoints

- Finance: trial balance, income statement, balance sheet, fiscal-period close, journal posting, payment recording and refund approval.
- Dapodik: applying a validated student import.
- Privacy: updating a security incident.
- HR: approving a payroll run and marking it paid.
- Academics: approving/publishing report cards, locking grades, reviewing grade-change requests and activating curriculum.
- Inventory: reviewing procurement requests.

## Deliberate limitations

This is the first enforcement slice, not a complete permission-management product. Most lower-risk CRUD endpoints still rely on their existing role middleware and controller/domain checks. Permission defaults are code-configured; there is not yet a school-specific override table or administration screen. Organizational-unit scopes, delegated support access, break-glass grants, and an auditable permission-change workflow remain future work.

Before production, review the role matrix with school management, accounting, TU and curriculum owners; add integration tests for each protected route; and run tenant-isolation and privilege-escalation security tests.


## School-specific permission overrides

Each tenant has its own `role_permission_overrides` table. Only an active `school_administrator` can inspect or change the matrix through:

- `GET /api/v1/school/access-control/role-permissions`
- `PUT /api/v1/school/access-control/role-permissions/{roleKey}/{permissionKey}` with JSON `{"granted": true|false}`

An override replaces the configured default for that role/permission pair. Grants from another active role remain additive. Every change is written to the platform audit event stream with the tenant ID and actor. The permission catalogue is intentionally code-defined; administrators can only configure known roles and permission keys. This endpoint is API-ready; a dedicated administration UI and automated route-level matrix tests remain outstanding.


## Deployment note

After deploying the tenant permission override migration, run `php artisan siasmk:tenant-migrate` for all active schools before enabling the new permission checks. Review command output and confirm every active tenant migrated successfully. New tenants receive the table automatically during provisioning.
