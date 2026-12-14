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
