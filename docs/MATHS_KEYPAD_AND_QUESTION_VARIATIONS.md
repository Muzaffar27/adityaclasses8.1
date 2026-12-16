# Test papers • Mobile maths keypad and question variations

16 December 2026 · **Keyboard implemented — verification pending** · Question generation pending

K1–K4 are implemented locally. Physical-device and installed-PWA checks are still open. When question generation is selected, begin with **V1**. Complete and verify one numbered step at a time. Record results in the log below and the local `ADDITIONAL_FEATURES_IMPLEMENTATION_BACKLOG.md` when available. Keep unfinished checks visible. This plan extends [smart test papers](SMART_TEST_PAPERS_IMPLEMENTATION_PLAN.md) and the [answer key workflow](QUESTION_ANSWER_KEYS.md).

| Order | Work | Ready to move on when |
|---|---|---|
| K1–K4 | Make the keypad easier to use on phones and add the symbols | Students can type, correct, save and submit complete answers on small and large screens. Uncertain marking stays pending. |
| V1 | Audit the existing questions and answers | We know which patterns actually recur and have reliable keys. |
| V2–V3 | Build a local, rule-based generator | One pattern produces verified questions, answers and working in a private preview. |
| T1–T2 | Give tutors control over variations | Only reviewed, current variations with their own approved keys are eligible. |
| P1–P2 | Use approved variations in papers and revision | Exposure, marks, permissions and past papers remain correct. |

The layouts and pilot below are proposed defaults. Confirm decisions listed under **Before student use** before changing assessment policy. The audit and generator can be tested independently of the keyboard. No AI, external processing or paid service is needed.

## K1 — Improve the existing keypad before adding keys

**Student goal** — Keep the question and the line being edited in view. Reach any common function with a tab and a tap. Never need a precise long press, a swipe or a physical keyboard.

- [x] Measure the pre-change keypad on the demo using a synthetic student session. It was 279 px high at 320×568 and 390×844, and 283 px on desktop. The real paper baseline was not captured separately.
- [x] In `resources/js/components/common/MathsAnswerEditor.vue`, keep the shared Working and Final answer editor, handwriting for Working, and read-only review. Move Delete into the permanent footer. Keep Space, both arrows, Done and the Working line break accessible. Preserve physical keyboard entry, Escape and visible focus.
- [x] Keep the panel docked on phones and inline on larger screens when it fits. Replace the fixed 290 px clearance with the measured panel height including safe areas. Recalculate on open, resize, rotation, font changes and field changes. Clean up observers on close and unmount.
- [x] Scroll only enough to reveal the active caret and some surrounding working. For a long expression, keep any horizontal scrolling inside the field. Allow the student to scroll back to the question. Tapping Done must leave the answer and page position intact.
- [x] Base layout on available **width and height**. Avoid a second keyboard opening behind the maths keypad. Keep existing local fonts, manual MathLive keyboard policy and lazy assessment loading.

### Proposed phone layout

Example with Trig selected. The focused answer stays directly above the panel. Only the middle two rows change.

```text
  Q3 · Final answer                       Done
  [ 123 ] [ Maths ] [ Vars ] [ Trig ] [ More ]

  [ sin ] [ cos ] [ tan ] [ cot   ] [ sec ]
  [sin⁻¹] [cos⁻¹] [tan⁻¹] [ cosec ] [  θ  ]

  [ Space ]      [ ← ]      [ → ]      [ ⌫ ]
```

| Available space | Behaviour to implement and test |
|---|---|
| Small portrait phones, including 320 px | Use at least 44×44 CSS px per touch target, preferably 48 px or larger. With 8 px side padding and 4 px gaps, six short keys fit at about 47 px each. Use five columns for Trig and four for More. Keep tab names on one line when they fit. |
| Narrower containers or enlarged text | Reflow by measured space. If the grid cannot fit, split it into labelled pages with visible Previous and Next controls. Keep every function reachable. Allow the tab row to wrap. Preserve zoom and full accessible names. |
| Short screens and landscape | If docking hides the active line, use an inline panel or compact split layout that keeps the field visible. Remove excess spacing first. Allow vertical scrolling where needed. Always leave a reachable Done button. |
| Tablets, split screen and desktop | Size to the answer column, cap the keypad width and centre it. Keep familiar key order, mouse and keyboard navigation. Check both sides of the existing 640 px breakpoint. |

**Pass K1** when existing questions can be completed at the smallest and largest test sizes, with no covered caret, page overflow, clipped controls, lost drafts or second keypad. Keep the default portrait height within the measured baseline where the target sizes fit.

## K2 — Add the five key groups and editable templates

- [x] Define named key groups and accessible labels in `resources/js/utils/mathsKeypad.mjs`. Render them in the common editor. Keep positions stable across questions. Open on 123 for a new question and preserve the current tab while editing the same answer.
- [x] Give the selected tab a visible border or underline and a programmatic selected state. Show symbols large enough to read. Announce meaningful names such as “inverse sine”, “logarithm with base” and “delete previous character”.

| Tab | First row | Second row |
|---|---|---|
| 123 | 7 · 8 · 9 · 4 · 5 · 6 | 1 · 2 · 3 · 0 · decimal · minus |
| Maths | + · − · × · ÷ · = · % | fraction · power · √ · (□) · [□] · {□} |
| Vars | x · y · a · b · c · θ | α · π · e · ° · n · ABC |
| Trig | sin · cos · tan · cot · sec | sin⁻¹ · cos⁻¹ · tan⁻¹ · cosec · θ |
| More | ln □ · lg □ · log₍□₎ □ · eˣ | ∫ □ dx · dy/dx · nCr · nPr |

- [x] ABC opens a paged letter grid in the same space. Retain every existing variable, especially m, p, q, r and t. Provide a visible way back. Keep editing individual opening and closing brackets possible, including around existing text. The keypad uses θ (theta) for “pheta”.
- [x] Implement insertion in `resources/js/components/common/MathsEntryField.vue` using the installed MathLive API and existing fraction/power pattern. Store the current delimited LaTeX format and preserve older plain-text responses. The boxes below are editable slots, never literal square characters.

| Tap | Expected behaviour |
|---|---|
| ( ), [ ], { } | Wrap the selection or put the caret inside a matched pair. Render braces visibly. Right arrow exits the pair. |
| Trig including inverses, ln, lg | Insert the named function with a selected argument slot. Keep inverse sine distinct from reciprocal sine. Preserve the student's chosen notation. |
| log base a of b | Select the base first, then the argument. Let the student enter 2 then 8 to get log₂(8). |
| e, eˣ, θ, α | Insert a constant or letter directly, or select the exponent for eˣ. |
| Integral and derivative | Start with an indefinite integral with editable integrand and differential variable defaulting to x. Insert a formatted dy/dx fraction with editable variables. |
| nCr and nPr | Fill n then r in the displayed combination or permutation. Keep both positions editable, including multi-digit values. |

- [x] Make the first empty slot active after insertion. Provide a visible **Next** action when slots remain, reusing footer space without hiding Delete or arrows. Preserve the existing quick return to digits after fraction and power. Test switching tabs mid-expression without losing the selection.
- [x] Verify nested entry, selection replacement, single-step deletion, editing in the middle, leaving a completed template and restoring a saved draft. Reject over-limit changes without erasing the last accepted value.

**Pass K2** when a phone user can type and edit sin⁻¹(½), log₂(8), {α, θ}, an integral and a combination in the demo, then reproduce them in a local attempt. Include a comma on the ABC page for sets.

## K3 — Protect drafts, submission and marking

- [x] Capture actual MathLive output for empty slots, partially filled templates, paired empty brackets, legacy answers and completed expressions. Use the same fixtures in JavaScript and PHP. Keep autosave permissive so unfinished work survives reload.
- [x] Replace the final-answer whitespace-only check in `TestPapersPage.vue` and `TestPaperResponseService::submit()` with matching completeness checks. Block confirmed empty or unfinished templates, including direct API submissions. Ignore incomplete Working. Keep valid zero answers. Distinguish an unfinished slot from a valid expression the marker cannot interpret.
- [x] List affected **displayed question numbers** across pages. Take the student to the first incomplete field and preserve every other draft. Test failed save, revision conflict, retry, resume and immutable submission.
- [x] Review `TestPaperResponseService::automaticResult()` and `ExactMathAnswerService::matchesFinalAnswer()`. The latter returns a boolean today. Introduce an explicit unsupported result before a new form can be graded. Keep existing supported numeric, fraction and algebra checks. Route unsupported comparisons through pending review so a correct unfamiliar form cannot receive an automatic zero.
- [ ] Add marking support one mathematical family at a time, with accepted equivalents and counterexamples. First verify numeric answers to questions involving advanced notation. Leave symbolic identities, angle conventions, log domains, rounding and constants of integration for explicit rules and tests. Never evaluate arbitrary submitted code.

**Pass K3** when unfinished templates save but cannot be submitted, complete unsupported expressions await review, and existing supported answers retain their scores. Verify student ownership and read-only tutor views.

## K4 — Screen and interaction acceptance

- [x] Extend `tests/Frontend/MathsKeypad.test.mjs` and the isolated saved-paper and exact-maths tests. Update `scripts/assessments/check-browser.mjs` to locate keys by group and accessible name. Exercise actual MathLive rendering as well as utility functions.
- [x] Run focused tests and a frontend build. Use Playwright MCP on the local demo and paper reader. Check console errors, failed requests, page width, button bounds, focus and the caret after every resize. Record screenshots and failures by viewport.
- [ ] Cover 320×568, 360×640, 390×844, 430×932, 568×320, 844×390, 640/641 px widths, 768×1024, 1024×768 and 1440×900. Resize continuously between sizes, test 200% zoom, enlarged text, touch, mouse and keyboard. Verify every tab, the first and last question, page changes and rotating with a half-filled expression.
- [ ] On real Android and iPhone devices, verify browser and installed PWA behaviour, safe areas, toolbar changes, resume and draft recovery. Record unavailable device checks as **verification pending**. Browser emulation alone cannot close these checks.

## Student topic practice — current implementation, 16 December 2026

The student requests a test from Test papers → Practise a topic. This replaces plans to automatically assign generated questions or mix them into official papers. Leave Starter readiness and school grades unchanged.

1. In Question Review, choose Generated under Question status and open an orange topic card. Its numeric badge counts pending generated pairs across the source lessons in that grade, subject and topic. Each question identifies its source lesson. Yellow cards remain for pending Starter questions. Rules cover selected decimal and BODMAS expressions, fractions and mixed numbers, integer and algebraic HCF/LCM pairs, bracketed linear equations, negative like terms, percentage increase and discount reversal. Each source requires an independently approved matching answer. Opening the report rechecks source and key approval. New topics using these formats become available for review on the next check.
2. Review the prompt, answer and working. Select variations and approve or reject them. Drafts are rebuilt on demand using bounded scale factors. Approved and rejected pairs retain the original reference, answer key ID, rule version, reviewer and snapshot. Rejections allow replacements within the rule limits. The target is 30 distinct variations per topic when enough valid combinations exist.
3. At five approvals, students with access can start a five-question test. Unfinished tests resume. Repeats prioritise the least seen questions. With 30 eligible variations, a new student can complete six five-question tests before repeats. Students enter numeric or fractional answers, or a single product of terms for algebraic HCF/LCM. Results and incorrect-answer feedback stay in practice.
4. Local migration 2026_12_16_000001_create_topic_practice.php adds two tables. Production has not been changed. Do not auto-approve drafts. Device testing and tutor acceptance remain pending.

The later planning sections describe potential follow-up work. Review generated pairs inline using topic cards and Previous/Next. Keep the standalone Answer Approval view for originals. Leave automatic assignment and scheduling disabled.

## Local coverage check — 16 December 2026

45 of 46 keyed sources passed. Thirty distinct private drafts per Grade 8 Mathematics topic for Decimal Numbers, Fractions, HCF & LCM, BODMAS, Equation, Percentage and Factorisation. The two price rules recognise the reviewed chair and laptop wording only. Equation and Factorisation each rely on one source pattern. Check difficulty and breadth before approval. One factorisation needs tutor review and 37 originals await keys. No automatic publication.

## V1 — Audit existing questions and approved answers

**Partial — 16 December 2026.** Academics → Generation shows only missing rules and failed checks. Pending original answers remain in Answer Approval. Opening or rechecking performs a read-only audit. The initial local run found 83 current approved questions, 46 current approved answers and 9 sources passing three private checks each (four HCF, three LCM and two fraction sums). The remaining 37 keyed questions have no matching rule. Another 37 await approved answers. Counts are per check. Sample scaling validates these limited patterns only. Difficulty controls and additional mathematical rules remain pending.

- [ ] Run the existing read-only `php artisan assessments:bank-readiness --json` locally. Trace `TestPaperReadinessService`, `QuestionReviewService::currentQuestions()` and approved key lookup. Do not synchronize, import, approve or change real records during this audit.
- [ ] Produce a private summary by grade, subject, topic and distinct question ID. Separate Starter drafts, current approved originals, compatible approved keys, recognised patterns and unsupported items. Record reasons such as diagram, ambiguous text, missing key or multiple interpretations.
- [ ] Compare a proposed rule against the original prompt and key, including answer form, units and marks. Flag disagreements for tutor review. Five source questions can represent fewer than five different skills. Report measured coverage before estimating the number of usable variants.

**Pass V1** with a ranked list of patterns, counts and one representative reviewed example per candidate. Pick one recurring, unambiguous pattern for V2. If none qualify, stop at the report.

## V2 — Implement one deterministic generator in preview only

- [ ] Start with simple fraction addition if V1 supports it. Keep pattern recognition, parameter selection, rendering and checking in a small server-side service. Allow only explicitly supported structured inputs. Skip ambiguous matches. Avoid global number replacement in text.
- [ ] Define a versioned rule with eligible grades, skill, source ID and content hash, parameter limits, answer form and difficulty constraints. Use a reproducible seed for tests. Keep the actual chosen parameters and generated content so replay never depends on a later algorithm.
- [ ] Produce separate student content and a private key with the exact result, accepted forms, units if relevant, marks, working and rule version. Reuse the existing structured question renderer and `ExactMathAnswerService::suggest()` where supported. Never copy the original answer onto a changed question.

**Example pilot** — For “Add and simplify 1/4 + 2/4”, keep equal denominators. Pick a denominator from 3 to 12 and two positive numerators with a sum below the denominator. Preserve any requirement to practise reduction. For 2/8 + 4/8 the working is (2 + 4)/8 = 6/8 = 3/4. Check the reduced result by cross multiplication and require coprime terms. Reject zero denominators and out-of-range values.

- [ ] Canonicalise the prompt for duplicate checks, including swapped addends for this rule. Compare with the original, existing variants and the current batch. Do not discard different questions merely because their answers match. Cap attempts and return an honest shortage when exhausted.
- [ ] Build a local preview with no writes or assignments. Show the source, generated prompt, answer, working and any skipped reason side by side. Verify the sample by hand and with an independent check. A second call to the same generator is insufficient.

**Pass V2** when the full small parameter space has been tested for correct answers, reduced form, valid working, deterministic replay, duplicate handling and bounded exhaustion. Include an invalid source and a deliberately mismatched approved key.

## V3 — Expand only after the pilot passes

- [ ] Add one tested rule family per work unit, prioritised by V1 coverage. Keep a table of supported formats, unsupported cases, examples and test results.

| Candidate | Construction and independent check |
|---|---|
| BODMAS, HCF and LCM | Restrict operator depth and value ranges. Check order of operations, exact division and factor relationships. |
| Linear equations | Choose x, nonzero a and b, then compute c = ax + b. Substitute the answer back. Example 5x + 3 = 38 gives x = 7. |
| Indices and logs | Choose a positive integer base greater than one and a bounded exponent. Build the argument by exponentiation. Check log₂(8) = 3. |
| Combinations and permutations | Limit growth and enforce 0 ≤ r ≤ n. Check small cases by enumeration. |
| Trigonometry and calculus | Defer until domain, units, notation, accepted forms and marking are agreed. Keep diagrams and proofs for manual preparation until specifically supported. |

## T1 — Store private drafts and approval history

- [ ] Inspect existing review, answer-key and source constraints first. Keep generated items separate from PDF extraction and Starter counts. Reuse compatible services. Add only the minimum additive schema if needed, with indexed source, status and deduplication lookups.
- [ ] Store parent ID and source hash, rule and version, parameters, canonical content fingerprint, scope, prompt, private key and working, status and reviewer history. Enforce duplicate protection in the database and make generation retries idempotent. Preserve prior approved versions.
- [ ] Require tutor/admin authorization and course scope on every preview, create, edit, approve and reject action. Validate requested counts, parameters and marks server-side. Edits invalidate approval. A removed or changed parent prevents new use until revalidated.

**Pass T1** using isolated database tests for duplicate concurrent requests, rejected edits, stale sources, unauthorized access, approval and key privacy. No preview may create a live paper.

## T2 — Question Review → Question status → Generated

- [ ] Keep the existing lesson tiles. On an eligible approved original, show the recognised pattern and a **Generate variations** action. For unsupported sources, explain why and offer normal review.
- [ ] Let the tutor choose a supported difficulty and count, preview prompt, working and answer together, regenerate selected rows, save drafts, reject or approve selected pairs. Make the selected count and any shortage visible. Preserve the selection and corrections on failed save.
- [ ] Revalidate source, content and key at approval. Keep drafts and rejected items invisible to students. Show original and generated counts separately. Verify phone and desktop behaviour, loading, empty, failure, retry and stale-review states.

**Pass T2** when a tutor can review one generated pair from start to finish and a student cannot fetch its draft, answer, working or generation metadata.

## Before student use — decisions to confirm

| Decision | Recommended starting point |
|---|---|
| Where should generated questions appear first? | Tutor-requested revision only. Leave main papers unchanged until separately agreed. |
| What counts towards readiness? | Keep the five approved originals threshold for automatic topic readiness. Keep the selector's distinct minimum of three and target of five per topic. Variations never fill an original shortage. |
| Who approves generated content? | Tutor approval for each prompt and key pair. Approving a whole rule for automatic use would require a separate decision. |
| How much repetition is acceptable? | Prefer unseen prompts. For revision, allow the same skill with new values. Confirm family limits, repeats, revision length and timing before automation. |
| How do results count? | Keep practice and main-paper scores separate. Agree any effect on grades or parent reports first. |

## P1 — Issue an approved variation safely

- [ ] Start with an isolated fixture and the agreed paper purpose. Trace `TestPaperSelector`, `SavedTestPaperService`, `AutomaticAssessmentService` and `TestPaperResponseService`. Preserve the existing 15-question, three-topic main blueprint and prior exposure checks.
- [ ] Give each variation its own stable identity compatible with the selector's 64-character hexadecimal IDs. Keep parent identity separately. Verify the paper and source uniqueness constraint. A variant must never inherit its parent's answer through late key lookup or rechecking.
- [ ] Revalidate approval, source, grade, subject, topic, student eligibility and prior exposure inside issuance. Freeze prompt, private key, marks, working and provenance in the issued snapshot. Keep answers and generator parameters out of student payloads before submission. Preserve existing feedback rules afterwards.
- [ ] Test duplicate issuance, shortage, source withdrawal, crossing accounts, resume, retry, submission, correct and incorrect results and rechecking. Change the rule and parent afterwards and prove that issued content and historical marks stay unchanged.

**Pass P1** with an isolated end-to-end attempt and unchanged original-only regression results. Keep any main-paper mixing disabled until the policy is approved.

## P2 — Personalised revision

- [ ] Use only marked incorrect answers with reliable skill mappings. Select an approved unseen variation for that skill. Exclude pending, disputed and unmarked answers. Explain the selection to the tutor.
- [ ] Show a separate revision activity and results. Keep original scores intact. Handle an empty pool explicitly and report shortages to staff. Prevent repeated requests from creating duplicate assignments.
- [ ] Test two isolated students with different mistakes, one student with no eligible mistakes and an exhausted pool. Verify privacy, history, dashboard visibility and mobile completion. Leave scheduling, messages and report changes disabled pending decisions.

**Pass P2** when only the intended student receives appropriate practice and their original paper, grade and history remain intact.

## Verification and handoff

Use the narrowest applicable checks in the local app environment. Run PHP tests only with the project's isolated test database. Extend the relevant suites as each step lands.

```text
node --test tests/Frontend/MathsKeypad.test.mjs
php artisan test --filter="ExactMathAnswerTest|SavedTestPaperTest|AutomaticAssessmentTest"
php artisan test --filter="QuestionReviewTest|QuestionAnswerKeyTest|TestPaperReadinessTest"
npm run build
node scripts/assessments/check-browser.mjs http://localhost:8080
```

For frontend changes also inspect the running local application with Playwright MCP. Record browser fixtures, real backend tests, installed-device checks and tutor acceptance separately. Keep production, external messages and paid processing outside this work.

| Date | Step | Evidence and next action |
|---|---|---|
| 16 Dec 2026 | Planning | Existing editor, submission, marking and selection paths inspected. Implementation and runtime verification pending. Begin K1 with baseline measurements. |
| 16 Dec 2026 | K1–K3 | Five tabs, paired brackets, letter pages, editable templates, Next slot and permanent editing controls implemented. Saved drafts may contain slots. Incomplete submissions take the student to the first affected displayed number. Unrecognised advanced comparisons wait for review. No migration. |
| 16 Dec 2026 | K4 | Build and Docker asset sync passed. PHP syntax clean, 71 isolated PHP tests with 1,229 assertions and five keypad Node tests passed. Browser fixtures and Playwright MCP covered the demo and reader. Portrait measured 268 px and short landscape 194 px. Verified 280–1440 px, 2× pinch zoom, enlarged text, keyboard, touch, handwriting, rotation, reload, conflicts, retry, incomplete answers and submission. Physical phones and installed PWA still pending.  |
