<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    private string $directory;
    private const POST = '/api/announcement/save';
    private const MESSAGE = ['enabled' => true, 'title' => 'Reminder', 'body' => 'Class today'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/announcement-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
        $this->app->useConfigPath($this->directory);
    }

    protected function tearDown(): void
    {
        $file = $this->directory.'/announcement.json';
        if (is_file($file)) unlink($file);
        rmdir($this->directory);
        parent::tearDown();
    }

    private function login(string $role): void
    {
        Sanctum::actingAs((new User)->forceFill(['id' => 1, 'role' => $role]));
    }

    public function test_expiration_and_editor_recovery(): void
    {
        $this->login('tutor');
        foreach (['hours' => '01-31 13:00', 'days' => '02-01 12:00', 'months' => '02-28 12:00'] as $unit => $end) {
            $this->travelTo(Carbon::parse('2026-01-31 12:00:00', 'Indian/Mauritius'));
            $expiry = Carbon::parse("2026-$end", 'Indian/Mauritius');
            $this->postJson(self::POST, self::MESSAGE + ['unit' => $unit, 'duration' => 1, 'expires_at' => 'fake'])
                ->assertOk()->assertJsonPath('expires_at', $expiry->toISOString());
            $this->travelTo($expiry->copy()->subSecond());
            $this->getJson('/api/announcement')->assertOk()->assertJsonPath('enabled', true);
            $this->travelTo($expiry);
            $this->getJson('/api/announcement')->assertExactJson(['enabled' => false]);
            $this->getJson('/api/admin/announcement')->assertJsonPath('enabled', false)->assertJsonPath('body', 'Class today');
        }
    }

    public function test_legacy_and_indefinite_announcements_and_manual_hide(): void
    {
        file_put_contents($this->directory.'/announcement.json', json_encode(self::MESSAGE));
        $this->getJson('/api/announcement')->assertJsonPath('enabled', true);
        $this->login('admin');
        $this->postJson(self::POST, self::MESSAGE + ['unit' => 'none'])->assertOk();
        $this->travel(2)->years();
        $this->getJson('/api/announcement')->assertJsonPath('enabled', true);
        $this->postJson(self::POST, ['enabled' => false, 'unit' => 'none'])->assertOk();
        $this->getJson('/api/announcement')->assertExactJson(['enabled' => false]);
    }

    public function test_staff_only_and_input_validation(): void
    {
        $this->postJson(self::POST)->assertUnauthorized();
        $this->login('student');
        $this->postJson(self::POST)->assertForbidden();
        $this->getJson('/api/admin/announcement')->assertForbidden();
        $this->login('admin');
        foreach ([0, -1, 1.5, 1000, null] as $duration) {
            $this->postJson(self::POST, self::MESSAGE + ['unit' => 'days', 'duration' => $duration])->assertUnprocessable();
        }
        $this->postJson(self::POST, self::MESSAGE + ['unit' => 'weeks'])->assertUnprocessable();
        $this->getJson('/api/announcement')->assertExactJson(['enabled' => false]);
    }
}
