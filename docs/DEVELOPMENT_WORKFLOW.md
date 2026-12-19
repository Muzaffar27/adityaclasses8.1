# Development workflow

The owner closed the additional-features programme on 18 December 2026. New work begins with current requests. The retired backlog is historical evidence.

For small tasks, locate, edit, verify and report. For longer tasks, use a brief handoff in `work/development-workflow/handoff.md` with goal, expected behavior, current state, files, actual checks and next step. Replace it for the next independent task. Start a fresh chat when switching independent work or carrying excessive history. Use Git diff for detailed implementation evidence.

## Project map

| Area | Starting points |
|---|---|
| Shared navigation/mobile | `resources/js/components/common/Layout.vue`, `resources/sass/app.scss` |
| Student dashboard | `Dashboard.vue`, `DashboardPerformance.vue`, `DashboardTestPapers.vue` |
| Lesson/video | `LessonPage.vue`, `LessonProgressTest`, `LessonAccessScopesTest` |
| Tutor tools | `TutorSpace.vue`, `resources/js/components/tutor/` |
| Question review/answers | `QuestionReviewPanel.vue`, `QuestionReviewPage.vue`, `QuestionReviewTest`, `QuestionAnswerKeyTest`, `docs/QUESTION_CORRECTION_RUNBOOK.md` |
| Papers | `TestPapersPage.vue`, `tutor/TestPaperManagement.vue`, `SavedTestPaperTest`, `AutomaticAssessmentTest`, `docs/SAVED_TEST_PAPERS.md` |
| Profile/registration | `tutor/RegistrationPanel.vue`, `RegistrationManagementTest`, `StudentProfilePermissionsTest` |
| Parent reports | `WeeklyWhatsAppReportTest` |
| Release | `HOSTINGER_DEPLOYMENT_RUNBOOK.md` |

Use targeted `rg` in `routes`, `app`, `resources/js`, and `tests` to locate the current implementation.

## Measure efficiency

### Live checkpoints

On substantial tasks record an ISO task-start timestamp (`Get-Date -Format o`) and use `node scripts/dev-usage.cjs --checkpoint --since <start ISO timestamp>`. It defaults to the current `CODEX_THREAD_ID`; an explicit `--session` is supported. Only the matching session is read. The command returns one compact JSON line.

| Signal | Action |
|---|---|
| CONTINUE | Continue the focused stage. |
| REVIEW_SCOPE | At 20 calls or 15 observed percentage points used, reassess scope, repeated checks and output sizes. Complete necessary work with fewer steps. |
| PAUSE_AT_SAFE_BOUNDARY | At 25 observed percentage points used on this task in the current window or 20% five-hour allowance remaining, stabilize the current stage, perform essential checks, record a handoff and obtain direction before more costly work. An active production operation must be brought to a safe state. |
| UNKNOWN_ALLOWANCE | Snapshot absent or over 10 minutes old. Do not assume budget is available; use call count and scope to reassess. |

Check after about 20 model/tool steps, 10 minutes, or before a costly stage. A task start may precede the first logged snapshot, so the observed change is a lower-bound proxy, not an exact task charge. A reset can change the window; the checkpoint measures only the current window. The thresholds are starting defaults, subject to adjustment after actual task samples. They do not interrupt the model or enforce a provider quota. Preserve required permission, data-safety and browser checks.

Today's incident (19 Dec 2026): 258 calls across three turns, 53 tool waits plus 19 command polls, about 3.6M characters of tool results, and observed five-hour usage rising from 0% to 95%. Prefer longer meaningful waits, local output files with concise summaries, and bounded stages when investigating data issues. Avoid recurring scans or rebuilding repeatedly when the evidence has not changed.

Run `node scripts/dev-usage.cjs --session <session UUID> --since <ISO timestamp>` to summarize a task interval. Add `--until <ISO timestamp>` for a completed interval. The helper reads matching local log files, emits aggregate calls, tokens, cache reuse, model mix and allowance snapshots, and does not print message text. Account allowance snapshots can include other activity. Compare similar tasks by calls per completed turn, uncached input, output, elapsed time and acceptance outcomes; raw tokens include repeatedly reused cached input. No exact billing rate follows from the log. Baseline: local `work/session-usage/REPORT.md` (Dec 11–18). Review a few real development tasks before expanding automation. Keep usage artifacts local.

## Design sources

- [OpenAI — Rethinking skills and prompts](https://developers.openai.com/blog/rethinking-skills-and-prompts-for-gpt-6-astra)
- [OpenAI — Skills in repository maintenance](https://developers.openai.com/blog/skills-agents-sdk)
- [OpenAI — Iterating development workflows](https://developers.openai.com/cookbook/examples/codex/iterating-development-workflows-with-codex)

Our setup uses compact always-loaded guidance, two focused skills, existing verification commands and a read-only usage helper. Add instructions or automation only when actual work reveals a repeatable issue.
