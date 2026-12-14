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
- Authentication, platform roles, tenant membership, isolated school database provisioning and migrations.
- School profile, academic master data, curriculum approval, staff/class/subject assignments and timetable conflict checks.
- Student/staff profiles, PPDB, promotion/transfer/graduation workflows, attendance QR, assessment locking and report cards.
- Verified student and guardian portals with access scoped to linked records.
- Double-entry journal posting checks, student invoices, manual payment recording and signed payment webhook processing.
- HR contracts, leave requests and manual payroll workflow; asset register, inventory transactions, procurement requests and maintenance work orders.
- TU correspondence, private local archive file storage, retention metadata and legal holds; library catalogue, copies and loans.
- WhatsApp Business Cloud API configuration per school, consent checks, approved template queueing and delivery callbacks.
- Data subject requests, consent records, security incident records and a configurable CSV-based Dapodik mapping/import/export adapter.

This is **not yet production-complete**. Provider-specific payment checkout adapters, official Dapodik format certification, MFA, full exams/assignments/PKL/UKK, accounting reports, statutory payroll integrations, S3 storage, malware scanning, backup/restore drills, monitoring, accessibility certification and complete operational UI are still pending. See [delivery roadmap](docs/ROADMAP.md).

## Quick start

See [Development Guide](docs/DEVELOPMENT.md) for Windows PowerShell and Docker instructions.

## API contract

See [API Overview](docs/API.md). API base path is `/api/v1`.

## Security

Do not commit `.env`, real secrets, student data, or production exports. Do not use production school data until the security, privacy, migration, backup, and release checklists are complete.
