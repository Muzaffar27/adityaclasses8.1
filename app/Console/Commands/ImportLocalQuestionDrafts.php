<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\QuestionCorrectionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ImportLocalQuestionDrafts extends Command
{
    protected $signature = 'question-bank:import-local-drafts {manifest} {--reviewer=} {--apply}';
    protected $description = 'Validate or import source-checked drafts from a private local manifest';

    public function handle(QuestionCorrectionService $corrections): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('Draft imports are local-only.');
            return self::FAILURE;
        }

        $name = $this->argument('manifest');
        $root = realpath(Storage::disk('local')->path('question-bank-worker'));
        $file = $root && preg_match('/^[a-zA-Z0-9_-]+\.json$/D', $name) ? realpath($root . DIRECTORY_SEPARATOR . $name) : false;
        $reviewerId = $this->option('reviewer');
        if (!$file || dirname($file) !== $root || !is_file($file) || filesize($file) > 2 * 1024 * 1024
            || !is_string($reviewerId) || !ctype_digit($reviewerId)
            || !User::whereKey((int) $reviewerId)->whereIn('role', ['admin', 'tutor'])->exists()) {
            $this->error('Supply a private manifest and a local tutor or admin reviewer ID.');
            return self::FAILURE;
        }

        try {
            $rows = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $drafts = Validator::validate(['drafts' => $rows], [
                'drafts' => ['required', 'array', 'max:150'],
                'drafts.*.source_id' => ['required', 'integer', 'min:1'],
                'drafts.*.revision' => ['required', 'integer', 'min:1'],
                'drafts.*.page' => ['required', 'integer', 'min:1'],
                'drafts.*.label' => ['required', 'string', 'max:50'],
                'drafts.*.content' => ['required', 'array:instructions,text,math'],
                'drafts.*.crops' => ['sometimes', 'array', 'max:12'],
                'drafts.*.crops.*' => ['string', 'regex:/^[a-f0-9]{64}$/D'],
            ])['drafts'];
        } catch (\JsonException | \Illuminate\Validation\ValidationException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
        if (!array_is_list($drafts)) {
            $this->error('The manifest must contain a list of drafts.');
            return self::FAILURE;
        }

        $apply = $this->option('apply');
        DB::beginTransaction();
        $count = 0;
        try {
            foreach ($drafts as $draft) {
                $corrections->createFromLessonSource((int) $draft['source_id'], (int) $draft['revision'],
                    (int) $draft['page'], $draft['label'], $draft['content'], (int) $reviewerId,
                    $draft['crops'] ?? [], checkOpenDrafts: true);
                $count++;
            }
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $exception) {
            DB::rollBack();
            $this->error('Draft ' . ($count + 1) . ' failed. ' . $exception->getMessage());
            return self::FAILURE;
        }

        $this->info($apply ? "Saved or matched {$count} drafts." : "Validated {$count} drafts. Add --apply to save.");
        return self::SUCCESS;
    }
}
