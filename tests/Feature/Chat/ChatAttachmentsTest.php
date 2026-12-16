<?php

namespace Tests\Feature\Chat;

use App\Events\Chat\MessageSent;
use App\Models\Message;
use App\Models\MessageAttachment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\TestCase;

/** Pictures and files on chat messages: sending, who sees them, the signed links, and what is refused. */
class ChatAttachmentsTest extends TestCase
{
    use BuildsCustomerAppScenarios;
    use RefreshDatabase;

    private array $a;

    private string $token;

    private string $providerToken;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->pinTime();
        $this->a = $this->approvedProvider();
        [, , $this->token] = $this->signedInCustomer();
        $this->providerToken = $this->tokenFor($this->a['provider']->user, 'provider');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function send(string $who, int $c, array $data)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $base = $who === 'customer' ? '/api/v1/customer-app' : '/api/v1/provider';

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.($who === 'customer' ? $this->token : $this->providerToken)])->post("{$base}/conversations/{$c}/messages", $data);
    }

    private function open(): int
    {
        return $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->json('data.id');
    }

    public function test_a_customer_sends_a_picture_with_a_text_and_the_provider_sees_it(): void
    {
        $c = $this->open();

        $r = $this->send('customer', $c, ['text' => 'This is the boat I saw', 'attachments' => [UploadedFile::fake()->image('boat.png', 40, 30)]])->assertCreated();
        $att = $r->json('data.attachments.0');

        $this->assertSame(['image', 'boat.png', 'image/png', 40, 30], [$att['kind'], $att['name'], $att['mime'], $att['width'], $att['height']]);
        $this->assertSame('This is the boat I saw', $r->json('data.text'));
        $this->assertCount(1, Storage::disk('local')->allFiles("chat/{$c}"));

        // The provider's list says there is an attachment, and the messages carry the link.
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->providerToken, 'Accept' => 'application/json'])->getJson('/api/v1/provider/conversations')->assertJsonPath('data.0.last_message.attachments_count', 1);
        $theirs = $this->withHeaders(['Authorization' => 'Bearer '.$this->providerToken, 'Accept' => 'application/json'])->getJson("/api/v1/provider/conversations/{$c}/messages")->assertOk();
        $this->assertSame('boat.png', $theirs->json('data.0.attachments.0.name'));
        $this->assertStringContainsString('signature=', $theirs->json('data.0.attachments.0.url'));
    }

    public function test_the_signed_link_opens_the_file_without_a_token_and_nothing_else_does(): void
    {
        $c = $this->open();
        $url = $this->send('customer', $c, ['attachments' => [UploadedFile::fake()->image('boat.png')]])->json('data.attachments.0.url');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $open = $this->get($url)->assertOk();
        $this->assertSame('image/png', $open->headers->get('Content-Type'));
        $this->assertSame('nosniff', $open->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $open->headers->get('Content-Disposition'));

        // Another id, a changed signature, no signature and an expired link are all refused.
        $id = MessageAttachment::first()->id;
        $this->get(preg_replace('/signature=[^&]+/', 'signature=forged', $url))->assertForbidden();
        $this->get("/api/v1/public/chat/attachments/{$id}")->assertForbidden();
        $other = $this->send('customer', $c, ['attachments' => [UploadedFile::fake()->image('second.png')]])->json('data.attachments.0.id');
        $this->get(str_replace("/attachments/{$id}", "/attachments/{$other}", $url))->assertForbidden();
        Carbon::setTestNow(now()->addMinutes(121));
        $this->get($url)->assertForbidden();
    }

    public function test_a_document_downloads_and_a_message_can_be_only_files(): void
    {
        $c = $this->open();

        $r = $this->send('provider', $c, ['attachments' => [UploadedFile::fake()->create('Itinerary.pdf', 120, 'application/pdf')]]);
        // the provider cannot write in a conversation nobody started with a message? It can: the customer opened it.
        $r->assertCreated();
        $this->assertSame(['', 'file', 'Itinerary.pdf', null], [$r->json('data.text'), $r->json('data.attachments.0.kind'), $r->json('data.attachments.0.name'), $r->json('data.attachments.0.width')]);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->assertStringContainsString('attachment', $this->get($r->json('data.attachments.0.url'))->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_a_message_with_neither_text_nor_files_is_refused(): void
    {
        $c = $this->open();

        $this->send('customer', $c, ['text' => '   '])->assertStatus(422);
        $this->send('customer', $c, [])->assertStatus(422);
        $this->assertSame(0, Message::count());
    }

    private function realUpload(string $name, string $content, string $claimedMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'chat');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $claimedMime, null, true);
    }

    public function test_what_is_not_a_picture_or_a_plain_document_is_refused(): void
    {
        $c = $this->open();

        $bad = [
            'svg' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'php' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            'html' => UploadedFile::fake()->createWithContent('page.html', '<html><script>1</script></html>'),
            'exe' => UploadedFile::fake()->create('setup.exe', 10, 'application/x-msdownload'),
            // a script that only CLAIMS to be a picture: a real upload, so its content is looked at, not its name
            'disguised' => $this->realUpload('photo.png', '<?php system($_GET["c"]);', 'image/png'),
            'disguised_html' => $this->realUpload('doc.pdf', '<html><script>alert(1)</script></html>', 'application/pdf'),
            'big' => UploadedFile::fake()->create('huge.pdf', 10241, 'application/pdf'),
        ];

        foreach ($bad as $name => $file) {
            $this->assertSame(422, $this->send('customer', $c, ['text' => 'hi', 'attachments' => [$file]])->status(), "{$name} was accepted");
        }

        $six = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.png"), range(1, 6));
        $this->assertSame(422, $this->send('customer', $c, ['text' => 'hi', 'attachments' => $six])->status(), 'six files were accepted');

        $this->assertSame(0, Message::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_up_to_five_files_go_in_one_message(): void
    {
        $c = $this->open();
        $five = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 5));

        $this->send('customer', $c, ['attachments' => $five])->assertCreated()->assertJsonCount(5, 'data.attachments');
        $this->assertCount(5, Storage::disk('local')->allFiles("chat/{$c}"));
    }

    public function test_the_attachments_go_through_pusher_too_and_the_old_json_text_still_works(): void
    {
        Event::fake([MessageSent::class]);
        $c = $this->open();

        $this->send('customer', $c, ['text' => 'look', 'attachments' => [UploadedFile::fake()->image('a.png')]])->assertCreated();
        Event::assertDispatched(MessageSent::class, fn ($e) => count($e->message['attachments']) === 1 && $e->message['attachments'][0]['kind'] === 'image' && $e->message['text'] === 'look');

        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'plain json'])->assertCreated()->assertJsonPath('data.attachments', []);
    }

    public function test_the_chat_list_shows_how_many_attachments_the_last_message_has(): void
    {
        $c = $this->open();
        $this->send('customer', $c, ['text' => 'two pictures', 'attachments' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]])->assertCreated();

        $this->ca($this->token, 'GET', '/conversations')->assertJsonPath('data.0.last_message.attachments_count', 2)->assertJsonPath('data.0.last_message.text', 'two pictures');
    }
}
