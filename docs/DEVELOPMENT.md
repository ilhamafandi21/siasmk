# Development Guide

## Prerequisites

- Docker Engine and Docker Compose v2
- Git
- 8 GB RAM recommended for local development
- Ports 8080 (web), 8081 (API), 5432 (PostgreSQL), and 6379 (Redis) available

## Start

The Compose stack is being assembled in the foundation milestone. Once the application Dockerfiles and Laravel/Vite manifests are committed, run:

```bash
cp .env.example .env
docker compose up -d --build
docker compose ps
```

Then inspect logs with `docker compose logs -f api` and `docker compose logs -f web`.

## Configuration

Use non-production values in local `.env`. Never reuse production secrets locally. Platform DB and tenant DB connection credentials must be distinct. Tenant DB credentials are provisioned by a controlled platform workflow and must not be accepted from a browser.

## Quality checks

Backend: `composer test` (once configured).
Frontend: `npm run lint && npm run typecheck && npm run test` (once configured).

## Current state

This guide documents the intended developer workflow. It is not a claim that the current repository already passes these commands. Check the GitHub Actions status and release checklist before using the application.
