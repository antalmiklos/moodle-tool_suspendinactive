# Changelog

## 1.0 (2026-12-09)

First release.

- Daily scheduled task that suspends users whose last site access is older than a configurable threshold.
- Optional suspension of never-accessed accounts, judged by account creation date.
- Exclusions for site administrators, the guest account, MNet users, chosen authentication methods and cohorts.
- Safeguards: ships disabled with dry run on, per-run maximum, safety limit on the share of active users, validated settings.
- Constant query count per run: one candidate query, one optional count, and one update plus one check per 1000 users.
