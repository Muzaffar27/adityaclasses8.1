---
name: aditya-release
description: Prepare or perform explicitly authorized Aditya Classes Git releases, scoped production hotfixes and Hostinger deployments while preserving live data and unrelated local work.
---

Read relevant sections of `HOSTINGER_DEPLOYMENT_RUNBOOK.md`. Verify branch, working tree, remote and actual deployed revision.

- Keep feature commits focused; review staged diff and exclude unrelated edits, generated reports and secrets. Push and deployment require separate authorization.
- For production-only fixes use an isolated checkout based on verified production revision. Back up app, public assets and database via the runbook before authorized deployment. Verify recoverability; preserve newer records on rollback.
- Use established deploy/asset procedures. Production migrations go through approved `/admin/migrate`. Preserve live configuration and uploads; never destructively modify DB data.
- Verify deployed revision, assets and affected live behavior once. Report actual-account/PWA or human verification pending. No real WhatsApp or paid jobs without explicit authorization.

- Live Server Monitor is local-only. Exclude its controller, Vue component, collection/snapshot scripts, documentation, API route, Tutor Space integration and compiled assets from production. Build from a scoped checkout without the monitor and verify the release diff.
