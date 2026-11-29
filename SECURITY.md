# Security Policy

## Supported versions

Only the latest release on `main` receives security fixes. Buyers running an
older snapshot should update before reporting an issue.

## Reporting a vulnerability

**Do not open a public issue.** Send a private report to the seller's support
address listed on the marketplace listing (or `security@invocely.test` in this
repository) with:

- affected version / commit,
- reproduction steps or proof of concept,
- impact assessment (data exposure, tenant isolation, payment flow, ...).

You will get an acknowledgement within 3 business days. Please allow time for
a fix and a coordinated disclosure before publishing details.

## In scope

- Cross-workspace data access (tenant isolation) — highest priority.
- Authentication / session / 2FA bypass.
- API token abuse, webhook signature forgery or replay.
- Payment flow manipulation (amount, status, idempotency).
- Injection (SQL, CSV/formula, XSS, XML/e-faktur), SSRF.
- Leakage of secrets (`APP_KEY`, gateway credentials, VAPID private key).

## Out of scope

- Denial of service through unrealistic payload sizes on self-hosted setups.
- Issues requiring a compromised admin account or physical device access.
- Third-party providers' own infrastructure (report to the provider).
- Missing hardening headers on non-HTTPS development installs.

## What we already do

- Workspace isolation enforced by global scope + explicit guards, covered by
  `IsolationTest` and per-resource negative tests.
- API tokens stored as SHA-256, scoped to one workspace, with ability/expiry
  checks and per-token rate limits.
- Webhook callbacks: optional provider signature verification, replay/amount
  guards, and HMAC-SHA256 on outbound tenant webhooks.
- `composer audit` and `npm audit` run in CI on every push.

## Disclosure history

- 2026-11-29 — `APP_KEY` leaked through a tracked archive in a public repo;
  key rotated, history purged, dependencies updated to zero advisories.
  Details: `docs/audit/SECURITY-INCIDENT-2026-11-29.md`.
