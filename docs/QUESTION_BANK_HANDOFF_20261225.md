# Question bank handoff | 25 December 2026

**Resume with source review for lessons 547, 558, 559 and 560.** Use the [private comparison and review lists](../work/development-workflow/bank-dec25/index.md). Keep lesson 560 pages 3 to 5 on hold. Never replace the application bank with a clean extraction or the recovery preview.

## Isolated comparison | 25 December morning

The 09:55 Mauritius read-only monitor showed 310 linked PDFs, 14 flagged lessons, 86 extraction issues and 1,502 current questions (1,427 approved and 75 pending). Of the approved questions, 795 had approved keys, 160 had drafts only and 472 had no key. These figures supersede the earlier snapshot. No production writes, deployment, import or publication took place during the comparison.

| Run on the same 310 verified PDF revisions | Active unique questions | Issue records |
|---|---:|---:|
| Clean extraction at `fa9125fa` | 1,429 | 300 |
| Clean extraction at `b214ec89` | 1,444 | 242 |
| Clean extraction with local diagram fix | 1,444 | 242 |
| Local fix replayed on a copy of the live bank | 1,502 | 86 |

- A clean run of the deployed parser changed eight approved diagram IDs to text on lessons 399 and 590. The live records still had their original IDs. The local guard in `practice-text-recovery.mjs` keeps Quadratic Curve Sketching on the diagram path. The corrected clean run preserved every old ID and its origins, verified 197 distinct diagram hashes and gained 15 IDs across lessons 748, 552 and 553.
- A clean rebuild still omits 130 approved IDs across 40 PDF slots, including 54 with answer history and 57 with corrections. Those gaps predate this parser change. The seeded replay rescanned 15 incomplete slots, retained all question records and issue evidence, then skipped all 310 on repeat. Review and attempt tables were never rewritten.
- The isolated SQLite worker reproduced all 25 IDs on those five lessons. An unchanged repeat claimed no jobs. Replacing one worksheet with another existing worksheet reprocessed one slot and reused five IDs. The local checks passed 37 Node tests and 68 PHP tests (695 assertions). Authenticated browser checks remain open.
- Of 44 saved PDF candidates, 15 are current (five approved and ten pending), nine parse beyond the cap and 20 need source review. The 27 original supplements stayed separate. The updated answer comparison found 445 matching proposals without key history, 15 now with drafts and 22 holds. Of the previous 165 drafts, 20 now have newer approved versions and 145 retain their draft version. Recheck before any future import.

## Release update | 25 December at 00:11 Mauritius time

Production moved from `fa9125fa` to `b214ec89478f1e88ec825d1ac5e9c2cce73abf3a` on `release/live-classroom-20261224` via verified bundle from local branch `release/qbank-20261225`. No GitHub push. The development checkout remains separate and contains unrelated edits. Compare against the deployed revision before further releases.

The release included extraction, answer safeguards, factorisation checks and topic practice rules. The private importer, monitor and recovery files stayed local. No manual publication, import, PDF reprocessing or migrations ran. The production scheduler remains active.

- Validated backup directory on Hostinger `/home/u539496203/deploy-backups/adityaclasses/20261225-0007-qbank/`. Protected checksums including the announcement and build manifests matched after deployment.
- Release tests passed on the isolated checkout, covering 62 PHP tests with 8,256 assertions and two Node tests. HTTPS homepage and both linked assets returned 200. Authenticated tutor and student checks remain open.
- Post-release monitor at 00:11:42 showed 2,490 pending practice candidates, 4,560 published questions, 152 ready topics, 385 source questions ready and zero factorisation warnings. The 17 flagged lessons remain. Answer dry run found 15 local and 140 AI candidates. Refresh before importing any proposals.

## Where to resume

The [recovery index](../work/development-workflow/recovery-dec24/index.md) links to the private review files. The directory and the [import manifest](../storage/app/question-bank-worker/recovery-dec24.json) are ignored by Git. Keep them on this machine or in a private backup. A fresh checkout will not contain them.

Run these checks from the project root in PowerShell. The first two check local files. The last command reads production and refreshes the local snapshot.

```powershell
git status --short
Push-Location work/development-workflow/recovery-dec24
try { node verify.cjs } finally { Pop-Location }
node scripts/collect-live-monitor.cjs
```

Compare the [local monitor](http://localhost:8080/tutorSpace?tool=liveMonitor) with the baseline below. Recheck current source revisions, question IDs, content hashes and answer versions separately before any import. The local verification script only compares saved exports.

## Pre-deployment production baseline

The snapshot captured at 00:03:55 Mauritius time on 25 December 2026 showed the following.

| Area | Recorded state |
|---|---|
| PDFs | 310 linked, 17 flagged lessons, 144 extraction issues |
| Questions | 1,422 approved and 65 awaiting review |
| Answer keys | 775 approved, 165 draft only, 482 missing |
| Variation generation | 381 ready, 390 without rules, 647 waiting for approved answers, 4 requiring review |
| Published practice | 4,560 questions across 152 of 235 topics. 83 topics below the five-question minimum |

The 647 waiting for answers are the same 165 draft-only and 482 missing records. Avoid counting them twice.

## Remaining work in priority order

### 1. Integrate recovery without losing existing work

- [x] Run both versions in disposable copies, compare source hashes, IDs, page labels, diagrams, corrections and unresolved issues, and verify the local fix. Keep historical gaps protected during any future integration.
- [ ] Review the [44 PDF candidates](../work/development-workflow/recovery-dec24/review.md) and [27 original supplements](../work/development-workflow/recovery-dec24/coverage.md). The two supplements for lesson 560 are already included in the 27. Keep original questions separate from PDF transcriptions. Match by source, page and content before adding anything the new parser can now recover.
- [ ] Check the 75 pending questions and verify starter availability in the authenticated Question Review **Issues** filter. Thirteen lessons were below five starters at 09:55. Lesson 594 already had five. A lesson can remain red because of extraction issues even after its starter shortage is resolved.
- [ ] Reconcile the local and production question sets in isolation. Use the [updated answer check](../work/development-workflow/bank-dec25/trial-answer-check.json) to exclude 15 new drafts from the 460 original proposals. The earlier local preview saved only two one-mark tutor drafts and skipped those two on repeat, plus 220 unapproved questions, 238 unmatched questions and 22 holds.
- [ ] Design and test a selective production import plan separately. The command `assessments:import-recovery-answers` is local/testing only. It previews by default, refuses existing history and keeps imported drafts out of automatic approval. Deploying code alone will not transfer these records.

### 2. Improve PDF extraction

- [x] Verify the complete worker flow on lessons 748, 553 and 552. Match equivalent `x` and `1x` on lesson 553 page 4 question 6 during comparison only.
- [ ] Inspect missing exercise headings, scans, diagrams and detached superscripts. Prioritize Grade 13 Pure Mathematics, which accounted for 110 of 144 flags. Check lesson 547 logarithms and lessons 558–560 progressions. Keep lesson 560 pages 3–5 on hold until the source conflicts are resolved.
- [ ] Separate covers, notes and worked examples from missed exercises. Retain evidence for every unresolved page. Verify a new upload, a replacement and a repeat run without changes.

### 3. Finish diagram answers

- [ ] Check the [322 diagram proposals and 18 holds](../work/development-workflow/recovery-dec24/diagram-review.md) against the original figures. Resolve conflicting units, incomplete cash books, chart scales and ambiguous wording with the tutor.
- [ ] Extend automatic drafting beyond the current square, triangle and rectangle area prompts with explicit dimensions. Retain tutor review whenever the image is necessary. Check that missing or contradictory dimensions cannot silently produce an approved key.

### 4. Verify answers and AI drafting

- [ ] Filter the [original draft audit](../work/development-workflow/recovery-dec24/draft-audit.md) through [current versions](../work/development-workflow/bank-dec25/draft-versions.json) before reviewing the 145 unchanged drafts. Check working, units, acceptable alternatives and one-mark rubrics before approval. Save corrections as new versions.
- [ ] Verify [138 text proposals and 4 holds](../work/development-workflow/recovery-dec24/text-review.md). Together with the diagram records these cover the 482 answers missing at the original export. Recheck any answers generated since then.
- [ ] Test the AI guard for contradictory equations, incorrect arithmetic and unsupported assumptions. Check application quota, provider backoff and successful saves separately. Cloudflare usage analytics previously lacked Account Analytics Read permission. Do not change credentials or permissions without approval.

### 5. Validate practice and test the student workflow

- [ ] Recreate the [practice preview](../work/development-workflow/recovery-dec24/practice.md) against current topics. The local preview produced 30 candidates for each of 83 topics. The app verified 750 and marked 1,740 for review. All 2,490 remain unpublished. Check Biology facts and keep mixed revision clearly distinguished from past papers.
- [ ] Verify the four factorisation alerts against the updated solver. Recount unsupported formats, starting with making a variable the subject and quadratic factorisation. New independent practice does not resolve every missing source rule.
- [ ] In an isolated environment, check tutor review, rejection, approval and student practice availability. Verify the five-question threshold, 30-question target, topic grouping, marking, saved attempts and repeat publication. Check desktop and mobile with Playwright.

### 6. Improve the local monitor

- [ ] Distinguish newly uploaded PDFs from replacements and reprocessing. Record grade, subject, topic, lesson, time and processing state. Add unread activity, job stalls and answer-generation outcomes. Verify with controlled local examples.
- [ ] Keep the Live Server Monitor entirely local. Exclude its controller, scripts, documentation, API route, Tutor Space imports and navigation, component and compiled assets from every production release.

## Verification and release boundary

The earlier importer checks left both local records as drafts. The isolated full-bank comparison is complete. Authenticated browser acceptance and any authorized production integration remain outstanding.

Key files include `ImportRecoveryAnswers.php`, `ApproveVerifiedAnswers.php`, `QuestionAnswerKeyService.php`, `ExactMathAnswerService.php`, `WorkersAiAnswerService.php`, `scripts/questions/practice-text-recovery.mjs`, `GenerationReport.php`, `SourceMathAnswerRules.php`, `IndependentTopicPractice.php` and `ExtendedTopicPractice.php`. Check untracked files as well as tracked diffs. New tests include `WorksheetRecovery.test.mjs`, `RecoveredFactorisationTest.php` and `ExtendedTopicPracticeTest.php`.

Before any approved release, follow the [release skill](../.agents/skills/aditya-release/SKILL.md) and [Hostinger runbook](../HOSTINGER_DEPLOYMENT_RUNBOOK.md). Build from a scoped isolated checkout. Verify backups, restoration and a rollback that preserves newer records. Preserve live-only settings and announcements. Obtain explicit authorization for push, deployment and production data changes separately. After each approved phase, compare live counts and student access with the pre-release baseline.
