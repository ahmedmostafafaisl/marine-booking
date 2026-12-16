<?php

namespace Tests\Feature\Chat;

use App\Models\MessageAttachment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\TestCase;

/** `chat:prune-orphaned-attachments`: removes only old files that no message refers to. */
class PruneOrphanedChatAttachmentsTest extends TestCase
{
    use BuildsCustomerAppScenarios;
    use RefreshDatabase;

    private array $a;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->pinTime();
        $this->a = $this->approvedProvider();
        [, , $this->token] = $this->signedInCustomer();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A file on the chat disk, made `$hoursOld` hours old. */
    private function file(string $path, int $hoursOld): string
    {
        Storage::disk('local')->put($path, 'x');
        touch(Storage::disk('local')->path($path), now()->subHours($hoursOld)->getTimestamp());

        return $path;
    }

    private function realAttachment(): string
    {
        $c = $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->token])->post("/api/v1/customer-app/conversations/{$c}/messages", ['attachments' => [UploadedFile::fake()->image('p.png')]])->assertCreated();

        return MessageAttachment::firstOrFail()->path;
    }

    public function test_an_old_file_nothing_refers_to_is_removed_and_one_that_is_used_stays(): void
    {
        $used = $this->realAttachment();
        touch(Storage::disk('local')->path($used), now()->subDays(10)->getTimestamp());
        $orphan = $this->file('chat/999/orphan.png', 48);

        $this->artisan('chat:prune-orphaned-attachments')->expectsOutputToContain('removed 1')->assertSuccessful();

        Storage::disk('local')->assertMissing($orphan);
        Storage::disk('local')->assertExists($used);
        $this->assertDatabaseCount('message_attachments', 1);
    }

    public function test_a_file_inside_the_grace_period_is_never_touched(): void
    {
        $young = $this->file('chat/999/just-uploaded.png', 2);

        $this->artisan('chat:prune-orphaned-attachments')->assertSuccessful();

        Storage::disk('local')->assertExists($young);
    }

    public function test_the_grace_period_can_be_changed_but_never_below_one_hour(): void
    {
        $f = $this->file('chat/999/three-hours.png', 3);

        $this->artisan('chat:prune-orphaned-attachments', ['--grace' => 0])->assertExitCode(2);
        Storage::disk('local')->assertExists($f);

        $this->artisan('chat:prune-orphaned-attachments', ['--grace' => 2])->assertSuccessful();
        Storage::disk('local')->assertMissing($f);
    }

    public function test_a_dry_run_lists_and_removes_nothing(): void
    {
        $orphan = $this->file('chat/999/orphan.png', 72);

        $this->artisan('chat:prune-orphaned-attachments', ['--dry-run' => true])->expectsOutputToContain('would remove chat/999/orphan.png')->assertSuccessful();

        Storage::disk('local')->assertExists($orphan);
    }

    public function test_files_outside_the_chat_folder_are_never_touched(): void
    {
        $other = $this->file('provider-documents/passport.pdf', 500);

        $this->artisan('chat:prune-orphaned-attachments')->assertSuccessful();

        Storage::disk('local')->assertExists($other);
    }

    public function test_a_row_whose_file_is_missing_is_reported_and_left_alone(): void
    {
        $path = $this->realAttachment();
        Storage::disk('local')->delete($path);

        $this->artisan('chat:prune-orphaned-attachments')->expectsOutputToContain('1 attachment row(s) point to a file that is missing')->assertSuccessful();

        $this->assertDatabaseCount('message_attachments', 1);
    }

    public function test_an_emptied_conversation_folder_is_removed(): void
    {
        $this->file('chat/888/old.png', 100);

        $this->artisan('chat:prune-orphaned-attachments')->assertSuccessful();

        $this->assertSame([], Storage::disk('local')->directories('chat'));
    }
}
