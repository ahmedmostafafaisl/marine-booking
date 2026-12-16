<?php

namespace Tests\Feature\Chat;

use App\Contracts\Fcm\FcmGatewayInterface;
use App\Events\Chat\MessageSent;
use App\Jobs\Chat\SendChatMessagePush;
use App\Models\Message;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\TestCase;

/**
 * A push for a new chat message, on top of the live Pusher event: to the OTHER side only, to the right app only, once per device, never for a message already read, and never
 * able to fail the message itself. These use a recording stand-in for Firebase; the real FCM calls are in FcmGatewayTest.
 */
class ChatPushTest extends TestCase
{
    use BuildsCustomerAppScenarios;
    use RefreshDatabase;

    private array $a;

    private string $token;

    private string $providerToken;

    private $customerUser;

    private RecordingFcm $fcm;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Cache::flush();
        $this->pinTime();
        $this->a = $this->approvedProvider();
        [$this->customerUser, , $this->token] = $this->signedInCustomer();
        $this->providerToken = $this->tokenFor($this->a['provider']->user, 'provider');
        $this->fcm = new RecordingFcm();
        $this->app->instance(FcmGatewayInterface::class, $this->fcm);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function device($user, string $token, ?string $account)
    {
        return $user->devices()->create(['fcm_token' => $token, 'platform' => 'android', 'account' => $account]);
    }

    private function open(): int
    {
        return $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->json('data.id');
    }

    private function asCustomer(int $c, array $body)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->token])->post("/api/v1/customer-app/conversations/{$c}/messages", $body);
    }

    private function asProvider(int $c, array $body)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->providerToken])->post("/api/v1/provider/conversations/{$c}/messages", $body);
    }

    public function test_a_customer_message_goes_to_the_provider_devices_only(): void
    {
        $provider = $this->a['provider']->user;
        $this->device($provider, 'prov-phone', 'provider');
        $this->device($provider, 'prov-legacy', null);
        $this->device($provider, 'prov-as-customer-app', 'customer');
        $this->device($this->customerUser, 'cust-phone', 'customer');
        $c = $this->open();

        $this->asCustomer($c, ['text' => 'Is the boat free on Friday?'])->assertCreated();

        $this->assertEqualsCanonicalizing(['prov-phone', 'prov-legacy'], array_column($this->fcm->sent, 'token'));
        $first = $this->fcm->sent[0];
        $this->assertSame([$this->customerUser->name, 'Is the boat free on Friday?'], [$first['title'], $first['body']]);
        $this->assertSame(['chat.message', (string) $c, 'customer', 'provider'], [$first['data']['type'], (string) $first['data']['conversation_id'], $first['data']['sender'], $first['data']['account']]);
    }

    public function test_a_provider_message_goes_to_the_customer_app_devices_only(): void
    {
        $this->device($this->customerUser, 'cust-phone', 'customer');
        $this->device($this->customerUser, 'cust-in-provider-app', 'provider');
        $this->device($this->a['provider']->user, 'prov-phone', 'provider');
        $c = $this->open();

        $this->asProvider($c, ['text' => 'Yes, Friday 9am is free'])->assertCreated();

        $this->assertSame(['cust-phone'], array_column($this->fcm->sent, 'token'));
        $this->assertSame([$this->a['provider']->business_name, 'Yes, Friday 9am is free'], [$this->fcm->sent[0]['title'], $this->fcm->sent[0]['body']]);
    }

    public function test_the_sender_is_never_notified_even_with_several_devices(): void
    {
        $this->device($this->customerUser, 'cust-1', 'customer');
        $this->device($this->customerUser, 'cust-2', 'customer');
        $c = $this->open();

        $this->asCustomer($c, ['text' => 'hello'])->assertCreated();

        $this->assertSame([], $this->fcm->sent);
    }

    public function test_a_message_with_only_files_says_so_in_the_recipients_language(): void
    {
        $this->device($this->customerUser, 'cust-phone', 'customer');
        $c = $this->open();

        $this->asProvider($c, ['attachments' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]])->assertCreated();

        $this->assertSame('Sent you 2 attachments', $this->fcm->sent[0]['body']);
    }

    public function test_a_long_text_is_cut_short(): void
    {
        $this->device($this->a['provider']->user, 'prov-phone', 'provider');
        $c = $this->open();

        $this->asCustomer($c, ['text' => str_repeat('a', 400)])->assertCreated();

        $this->assertLessThanOrEqual(123, mb_strlen($this->fcm->sent[0]['body']));
    }

    public function test_the_same_message_is_never_sent_twice_to_a_device(): void
    {
        $this->device($this->a['provider']->user, 'prov-phone', 'provider');
        $c = $this->open();
        $this->asCustomer($c, ['text' => 'once'])->assertCreated();
        $message = Message::latest('id')->first();

        (new SendChatMessagePush($message->id))->handle($this->fcm);
        (new SendChatMessagePush($message->id))->handle($this->fcm);

        $this->assertCount(1, $this->fcm->sent);
    }

    public function test_a_message_that_was_already_read_is_not_pushed(): void
    {
        $this->device($this->a['provider']->user, 'prov-phone', 'provider');
        $c = $this->open();
        $this->fcm->sent = [];
        $message = Message::create(['conversation_id' => $c, 'sender_type' => 'customer', 'body' => 'read already', 'created_at' => now(), 'read_at' => now()]);

        (new SendChatMessagePush($message->id))->handle($this->fcm);

        $this->assertSame([], $this->fcm->sent);
    }

    public function test_a_retry_sends_only_to_the_devices_that_did_not_get_it(): void
    {
        $user = $this->a['provider']->user;
        $this->device($user, 'prov-a', 'provider');
        $this->device($user, 'prov-b', 'provider');
        $c = $this->open();
        $message = Message::create(['conversation_id' => $c, 'sender_type' => 'customer', 'body' => 'retry me', 'created_at' => now()]);

        $this->fcm->failFor = ['prov-b'];
        try {
            (new SendChatMessagePush($message->id))->handle($this->fcm);
            $this->fail('a device that did not accept it makes the job fail, so the queue tries again');
        } catch (\RuntimeException) {
        }
        $this->assertSame(['prov-a', 'prov-b'], array_column($this->fcm->attempts, 'token'));

        $this->fcm->failFor = [];
        $this->fcm->attempts = [];
        (new SendChatMessagePush($message->id))->handle($this->fcm);

        $this->assertSame(['prov-b'], array_column($this->fcm->attempts, 'token'), 'prov-a already had it');
    }

    public function test_a_push_that_fails_never_fails_the_message_and_pusher_still_fires(): void
    {
        Event::fake([MessageSent::class]);
        $this->device($this->a['provider']->user, 'prov-phone', 'provider');
        $this->fcm->failFor = ['prov-phone'];
        $c = $this->open();

        $this->asCustomer($c, ['text' => 'still saved'])->assertCreated();

        $this->assertDatabaseHas('messages', ['conversation_id' => $c, 'body' => 'still saved']);
        Event::assertDispatched(MessageSent::class);
    }

    public function test_a_device_registers_as_the_app_it_signed_in_with(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'])->postJson('/api/v1/customer/devices', ['fcm_token' => 'c-1', 'platform' => 'ios'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->providerToken, 'Accept' => 'application/json'])->postJson('/api/v1/provider/devices', ['fcm_token' => 'p-1', 'platform' => 'android'])->assertOk();

        $this->assertDatabaseHas('devices', ['fcm_token' => 'c-1', 'account' => 'customer']);
        $this->assertDatabaseHas('devices', ['fcm_token' => 'p-1', 'account' => 'provider']);
    }
}

/** Stands in for Firebase: remembers what it was asked to send, and can refuse some tokens. */
class RecordingFcm implements FcmGatewayInterface
{
    public array $sent = [];

    public array $attempts = [];

    public array $failFor = [];

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        $this->attempts[] = ['token' => $token];

        if (in_array($token, $this->failFor, true)) {
            return false;
        }

        $this->sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];

        return true;
    }
}
