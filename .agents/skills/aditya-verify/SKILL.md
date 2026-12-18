---
name: aditya-verify
description: Select and run focused local validation for Aditya Classes Laravel/Vue changes, including Docker asset sync, isolated PHP tests and Playwright browser checks.
---

Select checks from the task acceptance criteria and changed files. Batch independent checks.

- Documentation/workflow: review changed text, validate changed scripts, run `git diff --check -- <paths>`.
- PHP: check changed files with `docker compose exec -T app php -l <path>` if host PHP is unavailable. Choose existing tests by behavior. Confirm isolation first: `UsesIsolatedLearningDatabase` uses private SQLite, but phpunit.xml alone does not guarantee isolation. For a confirmed isolated test use `docker compose exec -T --user www-data -e CACHE_DRIVER=array app php artisan test --filter=StudentProfilePermissionsTest` (replace with relevant class).
- Frontend: after grouping edits use `npm run build:local` once. It builds and syncs Docker assets; do not also run `npm run build`. Check localhost:8080 with Playwright MCP, including the relevant action, browser errors and desktop/phone layout. Reuse browser sessions and focused snapshots. Inspect served manifest/sync if assets are stale instead of rebuilding blindly.
- Cross-cutting feature: include ownership, role, compatibility and adjacent regressions where relevant. Required installed-PWA or external acceptance needs the actual environment.

Honor no-build requests; record pending runtime checks. Diagnose failure before retrying. Record evidence once and rerun only affected checks.
