# Security incident — APP_KEY leaked in public repo (2026-11-29)

## What happened

The GitHub repository `linducip2208/invoice` was **public** and contained a
tracked archive `invocely.zip` (55.4 MB, added in the initial commit
2026-10-10). Inside it:

- `.env` with the **live `APP_KEY`** (identical to the local `.env`)
- `vendor/`, `node_modules/`, `storage/logs/`
- a second archive `updatesql/invocely.zip` with a SQL dump that included
  `sessions`, `cache` and `audit_logs` data

An exposed `APP_KEY` allows decrypting everything encrypted with it (payment
gateway credentials, 2FA secrets, the Web Push VAPID private key) and forging
encrypted cookies/sessions.

Exposure window: 2026-10-10 → 2026-11-29. Repository had 0 forks, 0 stars,
0 watchers at the time of the audit, so the practical exposure is small — but
it must be treated as compromised.

## Remediation performed (2026-11-29)

| # | Action | Evidence |
|---|---|---|
| 1 | `APP_KEY` rotated (`php artisan key:generate --force`) | new key in `.env`; all sessions/encrypted values from before are invalid |
| 2 | Web Push VAPID key regenerated on next `pwa:vapid` / first subscribe (old private key was encrypted with the old APP_KEY) | `php artisan pwa:vapid` in deploy checklist |
| 3 | `invocely.zip` and `updatesql/invocely.zip` removed from **all 50 commits** (`git filter-branch --index-filter`), reflog expired, `git gc --prune=now` | `git rev-list --objects --all \| grep invocely.zip` → 0 hits; pack size 58 MB → 4.6 MB |
| 4 | Force-pushed rewritten `main` | `git rev-parse HEAD` == `git rev-parse origin/main` |
| 5 | `.gitignore`: `*.zip`, `*.bundle`, `/updatesql/*.sql`, `/database/*.sqlite` | future archives/dumps cannot be committed accidentally |
| 6 | Stale SQL dump removed from the repo; install flow now uses migrations + seeders (`updatesql/README.md`) | no sessions/cache/audit data ships |
| 7 | Dependencies updated (Laravel 13.8 → 13.44.1, Guzzle, CommonMark, dompdf, phpseclib) | `composer audit` → **0 advisories** (was 63 across 13 packages, incl. critical CVE-2026-114509) |

## Residual risk & follow-ups

- **GitHub may keep unreachable objects** after a force-push. If that matters,
  delete and recreate the repository (or ask GitHub Support to purge), then
  push the clean history.
- **Rotate anything that lived in the old `.env`** if it held real values:
  database password, SMTP password, gateway API keys. Rotating `APP_KEY` makes
  the encrypted copies unusable, but the provider-side keys themselves should
  still be reissued if they were real.
- **2FA**: users enrolled before the rotation must re-enroll (their secrets
  were encrypted with the old key).
- **Payment gateways**: re-enter credentials in each workspace after rotation.
- Keep the repo **private** until the release is packaged for sale.

## Verification checklist

```bash
# no banned artifacts anywhere in history
git rev-list --objects --all | grep -Ei 'invocely\.zip|\.env$' # expect: nothing
# dependencies clean
composer audit                                                # expect: no advisories
# only .env.example is tracked
git ls-files | grep -E '(^|/)\.env'                           # expect: .env.example
# local and remote in sync
git rev-parse HEAD && git rev-parse origin/main
```
