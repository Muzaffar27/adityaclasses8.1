<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\WeeklyLearningReportService;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SendWeeklyWhatsAppReports extends Command
{
    protected $signature = 'whatsapp:weekly-reports
        {--student= : Preview one student or admin account by ID}
        {--test-send : Send this local admin preview to the configured test number}
        {--send : Send the scheduled weekly reports using the approved template}';

    protected $description = 'Preview or send weekly WhatsApp summaries from saved test papers';

    public function handle(WeeklyLearningReportService $reports, WhatsAppService $whatsApp): int
    {
        if (!$this->option('send')) {
            return $this->preview($reports, $whatsApp);
        }

        if ($this->option('student') || $this->option('test-send') || !config('services.whatsapp.weekly_enabled')
            || !preg_match('/^[a-z0-9_]+$/', (string) config('services.whatsapp.weekly_template'))
            || config('services.whatsapp.weekly_template') === 'hello_world'
            || blank(config('services.whatsapp.access_token'))
            || !preg_match('/^\d+$/', (string) config('services.whatsapp.phone_number_id'))
            || !preg_match('/^v?\d+\.\d+$/i', (string) config('services.whatsapp.graph_version'))) {
            $this->error('Enable weekly reporting with its approved template before sending.');
            return self::FAILURE;
        }

        $end = $reports->cutoff();
        $candidates = $reports->reportableAttempts($end)->select('batches.student_id');
        $counts = ['accepted' => 0, 'failed' => 0, 'uncertain' => 0];
        $users = User::query()->whereIn('role', ['student', 'admin'])->whereIn('id', $candidates)
            ->whereHas('studentProfile', fn ($q) => $q->whereNotNull('guardian_report_consent_at'));

        foreach ($users->lazyById() as $student) {
            $report = $reports->preview($student, $end);
            $lines = $reports->resultLines($report);
            if (!$lines) continue;

            $name = $report['student']['name'];
            $period = $reports->periodLabel($report);
            $parts = $this->splitResults($lines);
            DB::transaction(function () use ($student, $end, $name, $period, $parts) {
                // Serialize the first snapshot for a given recipient so concurrent runs use the same parts.
                User::whereKey($student->id)->lockForUpdate()->firstOrFail();
                $entries = DB::table('weekly_whatsapp_reports')->where('student_id', $student->id)
                    ->where('week_ending', $end->toDateString());
                if ($entries->exists()) return;

                foreach ($parts as $index => $part) {
                    $label = count($parts) > 1 ? $period.' ('.($index + 1).'/'.count($parts).')' : $period;
                    DB::table('weekly_whatsapp_reports')->insert([
                        'student_id' => $student->id, 'week_ending' => $end->toDateString(), 'part' => $index + 1,
                        'parameters' => json_encode([$name, $label, $part], JSON_THROW_ON_ERROR),
                        'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            });
            $this->sendPending($student, $end->toDateString(), $whatsApp, $counts);
        }

        $this->line(sprintf('Accepted: %d. Rejected: %d. Uncertain: %d.', ...array_values($counts)));
        return $counts['failed'] || $counts['uncertain'] ? self::FAILURE : self::SUCCESS;
    }

    private function preview(WeeklyLearningReportService $reports, WhatsAppService $whatsApp): int
    {
        $id = $this->option('student');
        if (!is_string($id) || !ctype_digit($id)) {
            $this->error('Provide a student ID with --student.');
            return self::FAILURE;
        }

        $student = User::whereIn('role', ['student', 'admin'])->find($id);
        if (!$student || ($this->option('test-send') && (!app()->isLocal() || $student->role !== 'admin'))) {
            $this->error('No eligible account. A live sample is available for an admin account from local only.');
            return self::FAILURE;
        }

        $report = $reports->preview($student);
        $lines = $reports->resultLines($report);
        if (!$lines) {
            $this->info('No test results or submissions in this reporting period.');
            return self::SUCCESS;
        }

        $text = $reports->whatsAppMessage($report);
        if (!$this->option('test-send')) {
            $this->line($text);
            return self::SUCCESS;
        }

        if (mb_strlen($text) > 4096) {
            $this->error('The preview exceeds the length of a single test message.');
            return self::FAILURE;
        }
        try {
            $whatsApp->sendTextMessage($text);
            $this->info('Meta accepted the sample report addressed to the configured test number.');
        } catch (RequestException|ConnectionException|RuntimeException) {
            $this->error('WhatsApp did not confirm acceptance. Check the test sender and token before retrying.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }

    private function splitResults(array $lines): array
    {
        $parts = [];
        $part = '';
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            foreach (mb_str_split($line, 480) as $piece) {
                $combined = $part === '' ? $piece : "$part | $piece";
                if (mb_strlen($combined) > 480) {
                    $parts[] = $part;
                    $combined = $piece;
                }
                $part = $combined;
            }
        }
        $parts[] = $part;
        return $parts;
    }

    private function sendPending(User $student, string $weekEnding, WhatsAppService $whatsApp, array &$counts): void
    {
        $entries = DB::table('weekly_whatsapp_reports')->where('student_id', $student->id)->where('week_ending', $weekEnding);
        foreach ($entries->orderBy('part')->get() as $entry) {
            if ($entry->status === 'accepted') continue;
            if ($entry->status !== 'pending') {
                $counts[$entry->status]++;
                break;
            }

            $profile = $student->studentProfile()->first();
            if (!$profile?->guardian_report_consent_at) break;
            $recipient = preg_replace('/\D+/', '', (string) $profile->guardian_phone);
            if (strlen($recipient) === 8 && !str_starts_with(trim($profile->guardian_phone), '+')) $recipient = '230'.$recipient;
            if (!preg_match('/^[1-9]\d{7,14}$/', $recipient)) break;

            $record = DB::table('weekly_whatsapp_reports')->where('id', $entry->id);
            if (!(clone $record)->where('status', 'pending')->update(['status' => 'uncertain', 'updated_at' => now()])) break;
            try {
                $messageId = $whatsApp->sendWeeklyTemplate($recipient, json_decode($entry->parameters, true, flags: JSON_THROW_ON_ERROR));
                $record->update(['status' => 'accepted', 'meta_message_id' => $messageId, 'updated_at' => now()]);
                $counts['accepted']++;
            } catch (RequestException $e) {
                if ($e->response->clientError()) {
                    $record->update(['status' => 'failed', 'updated_at' => now()]);
                    $counts['failed']++;
                } else {
                    $counts['uncertain']++;
                }
                break;
            } catch (ConnectionException|RuntimeException) {
                $counts['uncertain']++;
                break;
            }
        }
    }
}
