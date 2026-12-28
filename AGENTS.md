# Aditya Classes development

Laravel / Vue, Windows PowerShell, local Docker at http://localhost:8080. Follow the current user request. The former additional-features backlog is retired history. Do not resume its remaining items.

## Efficient development

- Identify the desired outcome and focused acceptance checks. For small changes, proceed directly. For complex work, keep a short plan.
- Find the relevant route, component, service or test first. Use targeted rg searches and line ranges; batch independent reads and commands. Limit large outputs, avoid broad scans, generated assets, vendor, node_modules, logs and old histories unless necessary.
- Reuse existing behavior and services. Preserve unrelated working-tree changes, avoid speculative refactoring and unnecessary dependencies.
- Batch related edits before building and browser checks. Diagnose failures before retrying; repeat only checks affected by the fix. Honor requests to defer builds; report verification gaps.
- For substantial work, work in bounded stages (e.g. implement ordering, then investigate extraction, then authorized release). Keep results between stages and avoid expanding a stage into exhaustive recovery.
- Use a compact usage checkpoint after roughly 20 model/tool steps, 10 minutes, or before a costly new stage, whichever comes first. Record task start; run `node scripts/dev-usage.cjs --checkpoint --since <start ISO timestamp>` (current thread ID by default). At `REVIEW_SCOPE`, reduce unnecessary steps; at `PAUSE_AT_SAFE_BOUNDARY`, finish essential checks or stabilize any started release, save a handoff and ask before further expensive work. Unknown readings are not proof of available allowance. See the workflow guide for interpretation.
- Avoid rapid polling: use a single meaningful wait (up to 60 seconds), then wait again only if useful. Batch independent commands; capture large results locally and return counts, errors and targeted excerpts (normally under 2,000 output tokens). Read full results only when needed for correctness. Reuse deterministic scripts for repeated scans, transformations and validation.
- For longer tasks or a fresh chat, record a brief handoff in the ignored work/development-workflow/handoff.md: goal, state, changed files, checks, next step. No paperwork for trivial tasks.

## Verification

Use .agents/skills/aditya-verify/SKILL.md for project commands and check selection. Run targeted syntax/feature tests and diff checks as appropriate. For UI/CSS, forms, navigation and frontend interactions, build as needed, then use Playwright MCP on the affected local page. Test the relevant interactions, browser errors and responsive layout. Backend-only and documentation tasks do not require browser checks. Report actual results; mocks cannot prove real account, Vimeo, network, installed-PWA or production behavior.

## Safety and delivery

- Enforce student ownership and staff permissions server-side; protect secrets and personal data. Preserve historical attempts, approvals and drafts.
- Use isolated test databases. Never reset, truncate or destructively roll back app data. Migrations should be additive; production migrations only through approved /admin/migrate.
- Student-facing work must preserve mobile, desktop and installed PWA behavior, loading/error states and low-data performance.
- Local edits are authorized within the request. Push, merge, remote branch mutations, deployment, production modifications, real WhatsApp and paid processing require explicit authorization. Keep requested commits feature-scoped; push and deploy are separate. For releases use .agents/skills/aditya-release/SKILL.md and HOSTINGER_DEPLOYMENT_RUNBOOK.md.
- Stop for a missing business decision, unavailable essential verification, external permission or destructive action. Report changed files, checks, result and remaining verification. Do not automatically start another task.

Read docs/DEVELOPMENT_WORKFLOW.md on demand for project map, handoffs and usage measurement. Use single-session checkpoints for substantial tasks; do not scan unrelated chat histories on ordinary coding requests.

## Local-only Live Server Monitor

- The Live Server Monitor is exclusively for the developer's local environment. Exclude its controller, Vue component, collection/snapshot scripts, documentation, API route, Tutor Space imports/navigation and compiled assets from every production release. Check the scoped release diff and build from an isolated checkout without these additions. Never deploy it unless the user explicitly reverses this rule.
