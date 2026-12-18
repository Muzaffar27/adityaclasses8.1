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

Run `node scripts/dev-usage.cjs --session <session UUID> --since <ISO timestamp>` to summarize a task interval. Add `--until <ISO timestamp>` for a completed interval. The helper reads matching local log files, emits aggregate calls, tokens, cache reuse, model mix and allowance snapshots, and does not print message text. Account allowance snapshots can include other activity. Compare similar tasks by calls per completed turn, uncached input, output, elapsed time and acceptance outcomes; raw tokens include repeatedly reused cached input. No exact billing rate follows from the log. Baseline: local `work/session-usage/REPORT.md` (Dec 11–18). Review a few real development tasks before expanding automation. Keep usage artifacts local.

## Design sources

- [OpenAI — Rethinking skills and prompts](https://developers.openai.com/blog/rethinking-skills-and-prompts-for-gpt-6-astra)
- [OpenAI — Skills in repository maintenance](https://developers.openai.com/blog/skills-agents-sdk)
- [OpenAI — Iterating development workflows](https://developers.openai.com/cookbook/examples/codex/iterating-development-workflows-with-codex)

Our setup uses compact always-loaded guidance, two focused skills, existing verification commands and a read-only usage helper. Add instructions or automation only when actual work reveals a repeatable issue.
