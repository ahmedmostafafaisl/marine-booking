<?php

namespace Tests\Feature\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Events\Chat\MessageSent;
use App\Events\Chat\MessageStatusChanged;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\TestCase;

/** Live chat between a customer and a provider about an activity: starting, sending, sent / delivered / read, the lists with pictures, Pusher events and channel access. */
class LiveChatTest extends TestCase
{
    use BuildsCustomerAppScenarios;
    use RefreshDatabase;

    private array $a;

    private $customer;

    private $customerUser;

    private string $token;

    private string $providerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinTime();
        $this->a = $this->approvedProvider();
        [$this->customerUser, $this->customer, $this->token] = $this->signedInCustomer(['name' => 'Ahmed Al-Harbi', 'avatar_path' => 'avatars/ahmed.jpg']);
        $this->providerToken = $this->tokenFor($this->a['provider']->user, 'provider');
        $this->a['provider']->update(['logo' => 'logos/host.png', 'business_name' => 'Blue Wave']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pa(string $method, string $path, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? $this->providerToken)])->json($method, '/api/v1/provider'.$path, $data);
    }

    private function open(): int
    {
        return $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->json('data.id');
    }

    public function test_the_customer_opens_the_chat_from_an_activity_and_comes_back_to_the_same_conversation(): void
    {
        $first = $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->assertCreated();
        $again = $this->ca($this->token, 'POST', "/activities/{$this->a['activity']->id}/conversation")->assertOk();

        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertSame(1, Conversation::count());
        $this->assertSame(['id' => $this->a['provider']->id, 'name' => 'Blue Wave'], \Illuminate\Support\Arr::only($first->json('data.user'), ['id', 'name']));
        $this->assertStringEndsWith('logos/host.png', $first->json('data.user.avatar'));
        $this->assertSame($this->a['activity']->id, $first->json('data.activity.id'));
        $this->assertSame('private-conversation.'.$first->json('data.id'), $first->json('data.channel'));

        $this->ca($this->token, 'POST', '/activities/99999/conversation')->assertNotFound();
        $this->ca(null, 'POST', "/activities/{$this->a['activity']->id}/conversation")->assertUnauthorized();
    }

    public function test_a_message_is_sent_then_delivered_then_read_and_both_sides_see_it(): void
    {
        $c = $this->open();

        $sent = $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Is the trip on tomorrow?'])->assertCreated();
        $this->assertSame(['sent', 'customer', true], [$sent->json('data.status'), $sent->json('data.sender'), $sent->json('data.is_mine')]);

        // The provider's list brings it: it is DELIVERED, and the customer sees that.
        $list = $this->pa('GET', '/conversations')->assertOk();
        $this->assertSame(1, $list->json('data.0.unread_count'));
        $this->assertSame('Ahmed Al-Harbi', $list->json('data.0.user.name'));
        $this->assertStringEndsWith('avatars/ahmed.jpg', $list->json('data.0.user.avatar'));
        $this->assertSame('delivered', $this->ca($this->token, 'GET', "/conversations/{$c}/messages")->json('data.0.status'));

        // The provider opens it: READ.
        $theirs = $this->pa('GET', "/conversations/{$c}/messages")->assertOk();
        $this->assertSame(['Is the trip on tomorrow?', false], [$theirs->json('data.0.text'), $theirs->json('data.0.is_mine')]);
        $this->assertSame(0, $this->pa('GET', '/conversations')->json('data.0.unread_count'));
        $read = $this->ca($this->token, 'GET', "/conversations/{$c}/messages")->json('data.0');
        $this->assertSame(['read', true], [$read['status'], $read['is_read']]);
        $this->assertNotNull($read['read_at']);
    }

    public function test_the_provider_answers_and_the_customer_sees_it_as_unread_until_it_is_read(): void
    {
        $c = $this->open();
        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Hello']);

        $answer = $this->pa('POST', "/conversations/{$c}/messages", ['text' => 'Yes, 9 am'])->assertCreated();
        $this->assertSame(['sent', 'provider', true], [$answer->json('data.status'), $answer->json('data.sender'), $answer->json('data.is_mine')]);

        $row = $this->ca($this->token, 'GET', '/conversations')->json('data.0');
        $this->assertSame([1, 'Yes, 9 am', false], [$row['unread_count'], $row['last_message']['text'], $row['last_message']['is_mine']]);

        $this->ca($this->token, 'POST', "/conversations/{$c}/read")->assertOk()->assertJsonPath('data.message_ids', [$answer->json('data.id')]);
        $this->assertSame('read', $this->pa('GET', "/conversations/{$c}/messages")->json('data.0.status'));
        $this->assertSame(0, $this->ca($this->token, 'GET', '/conversations')->json('data.0.unread_count'));
    }

    public function test_an_app_can_confirm_delivery_of_the_messages_pusher_brought_it(): void
    {
        $c = $this->open();
        $m1 = $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'One'])->json('data.id');
        $m2 = $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Two'])->json('data.id');

        $this->pa('POST', "/conversations/{$c}/delivered", ['message_ids' => [$m1]])->assertOk()->assertJsonPath('data.message_ids', [$m1]);
        $this->assertSame('delivered', Message::find($m1)->read_at ? 'read' : (Message::find($m1)->delivered_at ? 'delivered' : 'sent'));
        $this->assertSame('sent', app(ChatService::class)->status(Message::find($m2)));

        // Once it is delivered it is not delivered again, and a message already read is not "delivered" again either.
        $this->pa('POST', "/conversations/{$c}/delivered", ['message_ids' => [$m1]])->assertJsonPath('data.message_ids', []);
        $this->pa('POST', "/conversations/{$c}/read")->assertJsonPath('data.message_ids', [$m1, $m2]);
        $this->pa('POST', "/conversations/{$c}/delivered")->assertJsonPath('data.message_ids', []);
        $this->pa('POST', "/conversations/{$c}/read", ['message_ids' => ['x']])->assertStatus(422);
    }

    public function test_a_provider_sees_only_their_own_conversations_and_a_customer_only_theirs(): void
    {
        $c = $this->open();
        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Private']);

        $other = $this->approvedProvider();
        $otherToken = $this->tokenFor($other['provider']->user, 'provider');
        $this->pa('GET', '/conversations', [], $otherToken)->assertOk()->assertJsonCount(0, 'data');
        $this->pa('GET', "/conversations/{$c}", [], $otherToken)->assertNotFound();
        $this->pa('GET', "/conversations/{$c}/messages", [], $otherToken)->assertNotFound();
        $this->pa('POST', "/conversations/{$c}/messages", ['text' => 'Intruding'], $otherToken)->assertNotFound();
        $this->pa('POST', "/conversations/{$c}/read", [], $otherToken)->assertNotFound();

        [, , $strangerToken] = $this->signedInCustomer();
        $this->ca($strangerToken, 'POST', "/conversations/{$c}/read")->assertNotFound();
        $this->ca($strangerToken, 'POST', "/conversations/{$c}/delivered")->assertNotFound();

        // A customer token is not a provider token, and the other way round.
        $this->pa('GET', '/conversations', [], $this->token)->assertForbidden();
        $this->ca($this->providerToken, 'GET', '/conversations')->assertForbidden();
    }

    public function test_the_provider_list_hides_conversations_nobody_wrote_in(): void
    {
        $this->open();
        $this->pa('GET', '/conversations')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_every_send_and_receipt_is_pushed_through_pusher(): void
    {
        Event::fake([MessageSent::class, MessageStatusChanged::class, ConversationUpdated::class]);
        $c = $this->open();

        $m = $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Hi'])->json('data.id');
        Event::assertDispatched(MessageSent::class, fn ($e) => $e->conversationId === $c && $e->message['id'] === $m && $e->message['sender'] === 'customer' && $e->broadcastAs() === 'message.sent'
            && $e->broadcastOn()[0]->name === 'private-conversation.'.$c);
        // The provider's inbox is told on their own channel, with what is unread.
        Event::assertDispatched(ConversationUpdated::class, fn ($e) => $e->userId === $this->a['provider']->user_id && $e->payload['unread_count'] === 1 && $e->broadcastOn()[0]->name === 'private-chat.user.'.$this->a['provider']->user_id);

        $this->pa('POST', "/conversations/{$c}/delivered")->assertOk();
        Event::assertDispatched(MessageStatusChanged::class, fn ($e) => $e->status === 'delivered' && $e->by === 'provider' && $e->messageIds === [$m]);

        $this->pa('POST', "/conversations/{$c}/read")->assertOk();
        Event::assertDispatched(MessageStatusChanged::class, fn ($e) => $e->status === 'read' && $e->by === 'provider' && $e->messageIds === [$m]);
        Event::assertDispatchedTimes(MessageStatusChanged::class, 2);
    }

    public function test_a_pusher_outage_does_not_fail_the_message(): void
    {
        Event::listen(MessageSent::class, fn () => throw new \RuntimeException('Pusher is down'));
        $c = $this->open();

        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Still saved'])->assertCreated();
        $this->assertSame(1, Message::count());
    }

    public function test_only_the_two_sides_may_listen_to_a_conversation_and_a_user_only_to_their_own_inbox(): void
    {
        $c = $this->open();
        $chat = app(ChatService::class);
        $stranger = $this->signedInCustomer()[0];
        $other = $this->approvedProvider()['provider']->user;

        $this->assertTrue($chat->takesPart($this->customerUser, $c));
        $this->assertTrue($chat->takesPart($this->a['provider']->user, $c));
        $this->assertFalse($chat->takesPart($stranger, $c));
        $this->assertFalse($chat->takesPart($other, $c));
        $this->assertFalse($chat->takesPart($this->customerUser, 99999));
    }

    public function test_pusher_channel_authorisation_needs_a_token_and_refuses_a_conversation_that_is_not_theirs(): void
    {
        config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => 'k', 'broadcasting.connections.pusher.secret' => 's', 'broadcasting.connections.pusher.app_id' => '1']);
        $c = $this->open();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->postJson('/api/v1/chat/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-conversation.{$c}"])->assertUnauthorized();

        if (! class_exists(\Pusher\Pusher::class)) {
            // Without the library only its signing is stood in for: who may enter a channel is still decided by routes/channels.php, which is what is checked here.
            eval('namespace Pusher; class Pusher { public function __construct(...$a) {} public function authorizeChannel($channel, $socket) { return json_encode(["auth" => "k:signature"]); } }');
        }

        // The channels are registered on the broadcaster that was the default when the app booted (here: null): register them on the Pusher one as production boots with.
        require base_path('routes/channels.php');

        [, , $strangerToken] = $this->signedInCustomer();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$strangerToken])->postJson('/api/v1/chat/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-conversation.{$c}"])->assertForbidden();

        foreach ([$this->token, $this->providerToken] as $ok) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => 'Bearer '.$ok])->postJson('/api/v1/chat/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-conversation.{$c}"])->assertOk()->assertJsonStructure(['auth']);
        }
    }

    public function test_the_apps_get_what_they_need_to_connect(): void
    {
        config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => 'pk_test', 'broadcasting.connections.pusher.options.cluster' => 'eu']);

        $r = $this->ca($this->token, 'GET', '/chat/realtime')->assertOk();
        $this->assertSame([true, 'pk_test', 'eu', "private-chat.user.{$this->customerUser->id}"], [$r->json('data.enabled'), $r->json('data.key'), $r->json('data.cluster'), $r->json('data.user_channel')]);
        $this->assertStringEndsWith('/api/v1/chat/broadcasting/auth', $r->json('data.auth_endpoint'));
        $this->assertSame("private-chat.user.{$this->a['provider']->user_id}", $this->pa('GET', '/chat/realtime')->json('data.user_channel'));
    }

    public function test_a_closed_provider_or_a_deleted_customer_can_no_longer_be_written_to(): void
    {
        $c = $this->open();
        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Hi']);

        $this->customerUser->forceFill(['phone' => 'deleted:abc'])->save();
        $this->pa('POST', "/conversations/{$c}/messages", ['text' => 'Hello?'])->assertStatus(409);
        $this->customerUser->forceFill(['phone' => '+966500000777'])->save();

        $this->a['provider']->delete();
        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Anyone?'])->assertStatus(409);
        // The history and the list still open, with the closed provider's name.
        $this->ca($this->token, 'GET', '/conversations')->assertOk()->assertJsonPath('data.0.user.name', 'Blue Wave');
        $this->ca($this->token, 'GET', "/conversations/{$c}/messages")->assertOk();
    }

    public function test_the_text_is_validated_on_the_provider_side_too(): void
    {
        $c = $this->open();
        $this->ca($this->token, 'POST', "/conversations/{$c}/messages", ['text' => 'Hi']);

        foreach ([[], ['text' => '   '], ['text' => str_repeat('x', 2001)]] as $bad) {
            $this->pa('POST', "/conversations/{$c}/messages", $bad)->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        $this->assertSame(1, Message::count());
    }
}
