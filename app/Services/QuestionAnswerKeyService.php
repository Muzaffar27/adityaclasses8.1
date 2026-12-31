<?php

namespace App\Services;

use App\Models\QuestionAnswerKey;
use App\Models\QuestionReview;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuestionAnswerKeyService
{
    public const RECOVERY_GENERATOR = 'local-recovery-v1';
    private const AUTO_APPROVAL_GENERATOR = 'auto-verified-exact-v1';
    private const ONE_MARK_GENERATOR = 'one-mark-draft-v1';

    public function __construct(private QuestionReviewService $reviews, private ExactMathAnswerService $maths, private WorkersAiAnswerService $ai) {}

    public function authorize(User $actor): void
    {
        abort_unless(in_array($actor->role, ['tutor', 'admin'], true), 403);
        abort_unless(Schema::hasTable('question_answer_keys'), 503, 'Answer key setup is pending.');
    }

    public function contentHash(array $content): string
    {
        $canonical = function ($value) use (&$canonical) {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value);
            return array_map($canonical, $value);
        };
        return hash('sha256', json_encode($canonical($content), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function currentQuestion(string $id): array
    {
        $review = QuestionReview::findOrFail($id);
        abort_unless($review->status === 'approved', 409, 'The question must be approved before preparing its answer key.');
        $questions = $this->reviews->currentQuestions(questionIds: [$id]);
        abort_unless(isset($questions[$id]), 409, 'The question source changed or is unavailable.');
        $q = $questions[$id];
        abort_unless((int) $q['grade_id'] === (int) $review->grade_id && (int) $q['subject_id'] === (int) $review->subject_id, 409, 'Question classification changed.');
        return $q;
    }

    public function generate(User $actor, string $id, ?string $aiExpectedHash = null, bool $background = false): array
    {
        $this->authorize($actor);
        $local = DB::transaction(function () use ($actor, $id, $aiExpectedHash) {
            QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            $q = $this->currentQuestion($id);
            $hash = $this->contentHash($q['content']);
            abort_if($aiExpectedHash !== null && !hash_equals($hash, $aiExpectedHash), 409, 'The question changed. Reload it before trying AI.');
            [$published, $draft] = $this->reviewVersions($id, $hash);
            if ($existing = $published ?? $draft) return ['reused' => true, 'key' => $existing];
            $suggestion = $this->maths->suggest($q['content']);
            if (!$suggestion['supported']) return ['needs_tutor' => true, 'reason' => $suggestion['reason'],
                'ai_eligible' => $this->ai->eligibleFor($q['content']), 'ai_available' => $this->ai->availableFor($q['content'])];
            $request = hash('sha256', $suggestion['generator'].':'.$hash);
            $existing = QuestionAnswerKey::where('question_id', $id)->where('request_key', $request)->first();
            if ($existing) return ['reused' => true, 'key' => $existing];
            $suggestion['answer']['marks'] = '1.00';
            if (isset($suggestion['rubric_description'])) {
                $suggestion['answer']['rubric'] = [['description' => $suggestion['rubric_description'], 'marks' => '1.00']];
            }
            return ['reused' => false, 'key' => $this->create($actor, $q, $suggestion['answer'], $request, $suggestion['generator'])];
        }, 3);
        return $aiExpectedHash !== null && !empty($local['ai_available']) ? $this->generateAi($actor, $id, $aiExpectedHash, $background) : $local;
    }

    private function generateAi(User $actor, string $id, string $expectedHash, bool $background): array
    {
        $result = Cache::lock('answer-ai:'.$id, 60)->get(function () use ($actor, $id, $expectedHash, $background) {
            $q = $this->currentQuestion($id);
            abort_unless(hash_equals($this->contentHash($q['content']), $expectedHash), 409, 'The question changed. Reload it before trying AI.');
            [$published, $draft] = $this->reviewVersions($id, $expectedHash);
            $existing = $published ?? $draft;
            if ($existing) return ['reused' => true, 'key' => $existing];

            $answer = $this->ai->suggest($q['content'], $background);
            if ($answer === null) return ['needs_tutor' => true, 'ai_available' => false,
                'reason' => 'The AI could not draft an answer from the saved question. Check whether any context is missing or enter the answer.'];

            return DB::transaction(function () use ($actor, $id, $expectedHash, $answer) {
                QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
                $q = $this->currentQuestion($id);
                abort_unless(hash_equals($this->contentHash($q['content']), $expectedHash), 409, 'The question changed. Reload it before trying AI.');
                [$published, $draft] = $this->reviewVersions($id, $expectedHash);
                $existing = $published ?? $draft;
                if ($existing) return ['reused' => true, 'key' => $existing];
                $request = (string) Str::uuid();
                return ['reused' => false, 'key' => $this->create($actor, $q, $answer, $request, WorkersAiAnswerService::VERSION)];
            }, 3);
        });
        abort_if($result === false, 409, 'An AI draft for this question is already being prepared.');
        return $result;
    }

    public function reviewVersions(string $id, string $hash): array
    {
        $keys = QuestionAnswerKey::where('question_id', $id)->orderByDesc('version');
        $reviewed = (clone $keys)->whereNotNull('approved_at')->first();
        $published = $reviewed?->status === 'approved' && $reviewed->question_content_hash === $hash ? $reviewed : null;
        $draft = $keys->where('status', 'draft')->where('question_content_hash', $hash)
            ->where('version', '>', $reviewed?->version ?? 0)->first();
        return [$published, $draft];
    }

    /** The exact solver supplies the answer, required form and working for automatic approval. */
    public function oneMarkPlan(array $content, array $draft): array
    {
        $suggestion = $this->maths->suggest($content);
        if ($suggestion['supported'] && empty($content['diagrams'])) {
            $answer = $suggestion['answer'];
            $comparison = $answer;
            if ($answer['marking_method'] === 'exact_numeric') $comparison['answer_form'] = 'equivalent_numeric';
            // The extended source rules compute a new complete solution (including units and
            // symbolic form), so a prior draft with different wording or an error can be superseded.
            if ($suggestion['generator'] === SourceMathAnswerRules::VERSION
                || (empty($draft['unit']) && $this->maths->matchesFinalAnswer($draft['final_answer'], $comparison))) {
                $answer['marks'] = '1.00';
                if (isset($suggestion['rubric_description'])) {
                    $answer['rubric'] = [['description' => $suggestion['rubric_description'], 'marks' => '1.00']];
                }
                return ['action' => 'approve', 'answer' => $answer];
            }
        }
        if ((float) ($draft['marks'] ?? 0) !== 1.0 || ($draft['marking_method'] === 'tutor_review' && empty($draft['rubric']))) {
            $draft['marks'] = '1.00';
            if (!empty($draft['rubric'])) {
                $description = implode(' / ', array_column($draft['rubric'], 'description'));
                $draft['rubric'] = [['description' => mb_substr($description, 0, 500), 'marks' => '1.00']];
            } elseif ($draft['marking_method'] === 'tutor_review') {
                $draft['rubric'] = [['description' => 'Correct complete answer in the required form.', 'marks' => '1.00']];
            }
            return ['action' => 'normalize', 'answer' => $draft];
        }
        return ['action' => 'review'];
    }

    /** Upgrade only when every reviewed answer agrees with an independent solution in the required form. */
    public function verifiedAutomaticUpgrade(array $content, array $answer): ?array
    {
        if (($answer['marking_method'] ?? null) !== 'tutor_review' || (float) ($answer['marks'] ?? 0) !== 1.0) return null;
        $suggestion = $this->maths->suggest($content);
        if (!($suggestion['supported'] ?? false)) return null;
        if (!empty($content['diagrams']) && ($suggestion['generator'] ?? null) !== VerifiedDiagramAnswerRules::VERSION) return null;
        $verified = ($suggestion['answer']['marking_method'] ?? null) === 'exact_numeric' ? $suggestion['answer']
            : (new AutomaticAlgebraAnswer($this->maths))->verifiedKey($content, $suggestion);
        if (!$verified) return null;
        if (($verified['answer_form'] ?? '') === 'verified_proof') {
            return (new VerifiedProofAnswerRules())->matchesReviewed($content, $answer, $verified) ? array_replace($verified, ['marks'=>'1.00']) : null;
        }
        if (($verified['answer_form'] ?? '') === 'progression_proof') {
            return (new ProgressionProofRules())->matchesReviewed($content, $answer, $verified) ? array_replace($verified, ['marks'=>'1.00']) : null;
        }
        if (($verified['answer_form'] ?? '') === 'graph_sketch') {
            $graphs=new GraphSketchAnswerRules();
            foreach ([$answer['final_answer'], ...($answer['accepted_answers'] ?? [])] as $reference) {
                if (!$graphs->matchesReference($reference,$verified['final_answer'])) return null;
            }
            return array_replace($verified,['marks'=>'1.00']);
        }
        $comparison = $verified['marking_method'] === 'exact_numeric' && $verified['answer_form'] !== 'approximate_numeric' ? array_replace($verified, ['answer_form' => 'equivalent_numeric']) : $verified;
        foreach ([$answer['final_answer'], ...($answer['accepted_answers'] ?? [])] as $accepted) {
            if (!$this->maths->matchesReviewedAnswer($accepted, $comparison, $suggestion['reviewed_variable'] ?? null)) return null;
        }
        return array_replace($verified, ['marks' => '1.00']);
    }

    /** Keep the reviewed version and reject stale plans or newer tutor drafts. */
    public function upgradeApprovedAutomatic(User $actor, string $id, string $expectedHash, string $expectedKey): ?QuestionAnswerKey
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($actor, $id, $expectedHash, $expectedKey) {
            QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            $question = $this->currentQuestion($id);
            if (!hash_equals($this->contentHash($question['content']), $expectedHash)) return null;
            $latest = QuestionAnswerKey::where('question_id', $id)->orderByDesc('version')->lockForUpdate()->first();
            if (!$latest || $latest->id !== $expectedKey || $latest->status !== 'approved' || !$latest->approved_at
                || !hash_equals($latest->question_content_hash, $expectedHash)) return null;
            $answer = $this->verifiedAutomaticUpgrade($question['content'], $latest->answer);
            if ($answer === null) return null;
            $request = hash('sha256', self::AUTO_APPROVAL_GENERATOR.':upgrade:'.$latest->id.':'.$expectedHash);
            $new = $this->create($actor, $question, $answer, $request, self::AUTO_APPROVAL_GENERATOR);
            return $this->approve($actor, $new->id, $expectedHash);
        }, 3);
    }

    /** Recheck current source and draft under lock; preserve old versions and reviewed history. */
    public function applyOneMarkPlan(User $actor, string $id, string $expectedHash, string $expectedDraft): ?array
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($actor, $id, $expectedHash, $expectedDraft) {
            QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            $q = $this->currentQuestion($id);
            if (!hash_equals($this->contentHash($q['content']), $expectedHash)) return null;
            $latest = QuestionAnswerKey::where('question_id', $id)->orderByDesc('version')->lockForUpdate()->first();
            if (!$latest || $latest->generator === self::RECOVERY_GENERATOR || $latest->id !== $expectedDraft || $latest->status !== 'draft'
                || !hash_equals($latest->question_content_hash, $expectedHash)
                || QuestionAnswerKey::where('question_id', $id)->whereNotNull('approved_at')->exists()) return null;
            $plan = $this->oneMarkPlan($q['content'], $latest->answer);
            if ($plan['action'] === 'review') return null;
            $generator = $plan['action'] === 'approve' ? self::AUTO_APPROVAL_GENERATOR : self::ONE_MARK_GENERATOR;
            $request = hash('sha256', $generator.':'.$latest->id.':'.$expectedHash);
            $key = $this->create($actor, $q, $plan['answer'], $request, $generator);
            if ($plan['action'] === 'approve') $key = $this->approve($actor, $key->id, $expectedHash);
            return ['action' => $plan['action'], 'key' => $key];
        }, 3);
    }

    public function draft(User $actor, string $id, string $request, string $expectedHash, array $answer, ?string $importGenerator = null): QuestionAnswerKey
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($actor, $id, $request, $expectedHash, $answer, $importGenerator) {
            QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            $q = $this->currentQuestion($id);
            abort_unless(hash_equals($this->contentHash($q['content']), $expectedHash), 409, 'The question changed. Reload it before saving.');
            if ($importGenerator !== null) {
                abort_if(QuestionAnswerKey::where('question_id', $id)->exists(), 409, 'An answer key already exists. Preserve its history.');
            }
            return $this->create($actor, $q, $answer, $request, $importGenerator ?? 'tutor');
        }, 3);
    }

    private function create(User $actor, array $q, array $answer, string $request, string $generator): QuestionAnswerKey
    {
        $answer = $this->validateAnswer($answer);
        $validation = $this->validateMaths($q['content'], $answer);
        if ($generator === self::AUTO_APPROVAL_GENERATOR) {
            $validation['method'] = 'independent_exact_solver_agrees';
            $validation['human_approval_required'] = false;
        }
        $hash = $this->contentHash($q['content']);
        $requestHash = $this->contentHash(['question' => $hash, 'answer' => $answer, 'generator' => $generator]);
        $existing = QuestionAnswerKey::where('question_id', $q['id'])->where('request_key', $request)->first();
        if ($existing) {
            abort_unless(hash_equals($existing->request_hash, $requestHash), 409, 'This request key belongs to another answer draft.');
            return $existing;
        }
        return QuestionAnswerKey::create(['id' => (string) Str::uuid(), 'question_id' => $q['id'],
            'version' => (int) QuestionAnswerKey::where('question_id', $q['id'])->max('version') + 1,
            'request_key' => $request, 'request_hash' => $requestHash, 'question_content_hash' => $hash,
            'question_snapshot' => $q['content'], 'answer' => $answer, 'validation' => $validation,
            'generator' => $generator, 'status' => 'draft', 'created_by' => $actor->id]);
    }

    public function approve(User $actor, string $id, string $expectedHash): QuestionAnswerKey
    {
        $this->authorize($actor);
        $initial = QuestionAnswerKey::findOrFail($id);
        return DB::transaction(function () use ($actor, $initial, $expectedHash) {
            QuestionReview::whereKey($initial->question_id)->lockForUpdate()->firstOrFail();
            $key = QuestionAnswerKey::whereKey($initial->id)->lockForUpdate()->firstOrFail();
            $q = $this->currentQuestion($key->question_id);
            abort_unless(hash_equals($key->question_content_hash, $expectedHash)
                && hash_equals($expectedHash, $this->contentHash($q['content'])), 409, 'This question version changed.');
            abort_unless(in_array($key->status, ['draft', 'approved'], true), 409, 'A revoked answer key cannot be approved again.');
            if ($key->status === 'approved') return $key;
            $newer = QuestionAnswerKey::where('question_id', $key->question_id)->where('version', '>', $key->version)->whereNotNull('approved_at')->exists();
            abort_if($newer, 409, 'A newer reviewed answer version exists. Create a new draft instead.');
            $this->validateMaths($q['content'], $key->answer);
            abort_unless($key->answer['marks'] !== null, 422, 'Set the marks in a new draft before approving this answer key.');
            abort_unless($key->answer['marking_method'] !== 'tutor_review' || $key->answer['rubric'], 422, 'A tutor-reviewed answer needs a marking rubric before approval.');
            $key->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()]);
            return $key;
        }, 3);
    }

    public function revoke(User $actor, string $id, string $reason): QuestionAnswerKey
    {
        $this->authorize($actor);
        $initial = QuestionAnswerKey::findOrFail($id);
        return DB::transaction(function () use ($actor, $initial, $reason) {
            QuestionReview::whereKey($initial->question_id)->lockForUpdate()->firstOrFail();
            $key = QuestionAnswerKey::whereKey($initial->id)->lockForUpdate()->firstOrFail();
            if ($key->status === 'revoked') return $key;
            $key->update(['status' => 'revoked', 'revoked_by' => $actor->id, 'revoked_at' => now(), 'revocation_reason' => $reason]);
            return $key;
        }, 3);
    }

    /** Current bank must already be source-validated by the caller. No student data here. */
    public function approvedFor(array $questions): array
    {
        if (!$questions || !Schema::hasTable('question_answer_keys')) return [];
        $rows = QuestionAnswerKey::whereIn('question_id', array_keys($questions))->whereIn('status', ['approved', 'revoked'])->whereNotNull('approved_at')
            ->orderByDesc('version')->get()->unique('question_id');
        $result = [];
        foreach ($rows as $key) if ($key->status === 'approved' && hash_equals($key->question_content_hash, $this->contentHash($questions[$key->question_id]['content']))) {
            $result[$key->question_id] = $key;
        }
        return $result;
    }

    public function validateAnswer(array $answer): array
    {
        $data = Validator::make($answer, ['final_answer' => 'required|string|max:2000', 'accepted_answers' => 'present|array|max:20',
            'accepted_answers.*' => 'required|string|max:200', 'working' => 'required|array|min:1|max:40', 'working.*' => 'required|string|max:2000',
            'marks' => ['present', 'nullable', 'numeric', 'min:0.01', 'max:1000', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
            'marking_method' => 'required|in:exact_numeric,exact_symbolic,tutor_review',
            'answer_form' => 'required|in:equivalent_numeric,lowest_terms_fraction,decimal,approximate_numeric,tutor_review,'.implode(',', AutomaticAlgebraAnswer::FORMS), 'unit' => 'present|nullable|string|max:30',
            'unit_optional' => 'sometimes|boolean',
            'rubric' => 'present|array|max:20', 'rubric.*.description' => 'required|string|max:500',
            'rubric.*.marks' => ['required', 'numeric', 'min:0.01', 'max:1000', 'regex:/^\d+(?:\.\d{1,2})?$/D']])->validate();
        foreach (['accepted_answers', 'working', 'rubric'] as $field) {
            if (!array_is_list($data[$field])) throw ValidationException::withMessages([$field => ['Use an ordered list.']]);
        }
        if ($data['marks'] !== null) $data['marks'] = number_format((float) $data['marks'], 2, '.', '');
        $data['rubric'] = array_map(fn ($item) => ['description' => $item['description'], 'marks' => number_format((float) $item['marks'], 2, '.', '')], $data['rubric']);
        if ($data['rubric'] && ($data['marks'] === null || array_sum(array_map(fn ($r) => (int) round((float) $r['marks'] * 100), $data['rubric'])) !== (int) round((float) $data['marks'] * 100))) {
            throw ValidationException::withMessages(['rubric' => ['Rubric marks must add up to total marks.']]);
        }
        return $data;
    }

    private function validateMaths(array $content, array $answer): array
    {
        $suggestion = $this->maths->suggest($content);
        try {
            if ($answer['marking_method'] === 'exact_symbolic') {
                $verified = (new AutomaticAlgebraAnswer($this->maths))->verifiedKey($content, $suggestion);
                if (!$verified || $answer['answer_form'] !== $verified['answer_form'] || ($answer['unit'] ?? null) !== ($verified['unit'] ?? null)
                    || (bool) ($answer['unit_optional'] ?? false) !== (bool) ($verified['unit_optional'] ?? false)) {
                    throw new DomainException('The question does not have a verified solution in this automatic marking form.');
                }
                if ($answer['answer_form'] === 'graph_sketch') {
                    $graphs = new GraphSketchAnswerRules();
                    foreach ([$answer['final_answer'], ...$answer['accepted_answers']] as $reference) {
                        if (!$graphs->matchesReference($reference,$verified['final_answer'])) throw new DomainException('The graph reference must agree with the verified source.');
                    }
                    return ['method'=>'exact_algebra_agrees','solver_version'=>$suggestion['generator'],'human_approval_required'=>true];
                }
                $keyComparison = $answer['answer_form'] === 'pi_multiple' ? array_replace($verified, ['unit_optional' => true]) : $verified;
                $savedComparison = $answer['answer_form'] === 'pi_multiple' ? array_replace($answer, ['unit_optional' => true]) : $answer;
                foreach ([$answer['final_answer'], ...$answer['accepted_answers']] as $accepted) {
                    if (!$this->maths->matchesFinalAnswer($accepted, $keyComparison)) throw new DomainException('The proposed answer disagrees with the verified solution or required form.');
                }
                if (!$this->maths->matchesFinalAnswer($answer['final_answer'], $savedComparison)
                    || !$this->maths->matchesFinalAnswer($verified['final_answer'], $savedComparison)) throw new DomainException('The final answer must contain the complete verified marking form.');
                return ['method' => 'exact_algebra_agrees', 'solver_version' => $suggestion['generator'], 'human_approval_required' => true];
            }
            if (($answer['unit_optional'] ?? false) && ($answer['marking_method'] !== 'exact_numeric'
                || empty($answer['unit']) || !($suggestion['answer']['unit_optional'] ?? false)
                || $suggestion['answer']['unit'] !== $answer['unit'])) {
                throw new DomainException('A unit may be optional only when the verified question specifies the target unit.');
            }
            if ($answer['answer_form'] === 'approximate_numeric' && (($suggestion['answer']['answer_form'] ?? null) !== 'approximate_numeric' || $answer['unit'] !== $suggestion['answer']['unit'])) {
                throw new DomainException('A rounded measurement requires a verified approximate source calculation.');
            }
            $final = $answer['marking_method'] === 'exact_numeric' ? $this->maths->literal($answer['final_answer']) : null;
            if ($final && !$this->maths->acceptsForm($answer['final_answer'], $answer['answer_form'])) throw new DomainException('Final answer does not meet its required answer form.');
            if (!$final && $answer['answer_form'] !== 'tutor_review') throw new DomainException('Tutor-reviewed answers need the tutor_review answer form and rubric guidance.');
            if ($suggestion['supported'] && $answer['marking_method'] === 'exact_numeric'
                && (!isset($suggestion['exact_value'])
                    || $final !== [$suggestion['exact_value']['numerator'], $suggestion['exact_value']['denominator']])) {
                throw new DomainException('The proposed answer disagrees with exact arithmetic.');
            }
            if ($final) foreach ($answer['accepted_answers'] as $accepted) {
                if ($this->maths->literal($accepted) !== $final || !$this->maths->acceptsForm($accepted, $answer['answer_form'])) {
                    throw new DomainException('Accepted numerical answers must have the same value and meet the required answer form.');
                }
            }
        } catch (DomainException $e) { throw ValidationException::withMessages(['answer' => [$e->getMessage()]]); }
        return ['method' => $suggestion['supported'] && $answer['marking_method'] === 'exact_numeric' ? 'exact_arithmetic_agrees' : 'tutor_verification_required',
            'solver_version' => $suggestion['generator'], 'human_approval_required' => true];
    }
}
