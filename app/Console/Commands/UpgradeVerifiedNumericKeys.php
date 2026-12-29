<?php

namespace App\Console\Commands;

use App\Models\QuestionAnswerKey;
use App\Models\User;
use App\Services\QuestionAnswerKeyService;
use App\Services\TestPaperReadinessService;
use Illuminate\Console\Command;

class UpgradeVerifiedNumericKeys extends Command
{
    protected $signature = 'assessments:upgrade-verified-automatic-keys {--apply : Create approved versions of the verified keys} {--reviewer= : Tutor or admin account required when applying} {--limit=1000 : Maximum upgrades to apply}';
    protected $description = 'Preview independently verified automatic-marking upgrades for reviewed one-mark questions';

    public function handle(TestPaperReadinessService $readiness, QuestionAnswerKeyService $keys): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('Limit must be between 1 and 1000.');
            return self::FAILURE;
        }
        $actor = null;
        if ($this->option('apply')) {
            $actor = User::whereIn('role', ['admin', 'tutor'])->find($this->option('reviewer'));
            if (!$actor) {
                $this->error('Choose a tutor or admin reviewer when applying upgrades.');
                return self::FAILURE;
            }
        }
        $questions = array_column($readiness->snapshot()['approved'], null, 'id');
        $approved = $keys->approvedFor($questions);
        $latest = QuestionAnswerKey::whereIn('question_id', array_keys($approved))->orderByDesc('version')->get(['id', 'question_id'])->unique('question_id')->keyBy('question_id');
        $eligible = $applied = $skipped = 0;
        foreach ($approved as $id => $key) {
            if ($latest->get($id)?->id !== $key->id || !$keys->verifiedAutomaticUpgrade($questions[$id]['content'], $key->answer)) continue;
            $eligible++;
            if (!$actor || $applied + $skipped >= $limit) continue;
            $updated = $keys->upgradeApprovedAutomatic($actor, $id, $key->question_content_hash, $key->id);
            if ($updated) $applied++;
            else $skipped++;
        }
        $this->line(json_encode(['mode' => $actor ? 'apply' : 'preview', 'eligible' => $eligible, 'applied' => $applied, 'skipped' => $skipped], JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
