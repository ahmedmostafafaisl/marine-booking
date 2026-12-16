<?php

namespace App\Services\CustomerApp;

use App\Exceptions\ProviderApiException;
use App\Models\Customer;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Provider;
use App\Services\Chat\ChatService;

/**
 * A customer's conversations with providers. One conversation per customer, provider and activity; the provider must be one that can be talked to
 * (verified) and the activity must be theirs and one the customer can see. A conversation is only ever reached by the customer in it.
 */
class Messaging
{
    public function __construct(private readonly ActivityCatalog $catalog, private readonly ChatService $chat) {}

    /** @return array{0: Conversation, 1: bool} the conversation and whether it was just made */
    public function start(Customer $customer, int $providerId, int $activityId): array
    {
        $activity = $this->catalog->find($activityId);
        $provider = Provider::where('verification_status', 'verified')->find($providerId);

        // A made-up provider, an unverified one, and an activity that is not theirs (or not visible) are all the same "not found".
        if (! $activity || ! $provider || $activity->provider_id !== $provider->id) {
            throw ProviderApiException::notFound('Provider or activity not found.');
        }

        $conversation = Conversation::firstOrCreate(['customer_id' => $customer->id, 'provider_id' => $provider->id, 'activity_id' => $activity->id]);

        return [$conversation, $conversation->wasRecentlyCreated];
    }

    public function own(Customer $customer, string $id): Conversation
    {
        return $this->chat->own(Message::CUSTOMER, $customer, $id);
    }

    public function send(Conversation $conversation, ?string $text, array $files = []): Message
    {
        return $this->chat->send($conversation, Message::CUSTOMER, $text, $files);
    }

    /** What the customer has not read yet: the provider's messages nobody opened. */
    public function unreadCount(Conversation $c): int
    {
        return $this->chat->unread($c, Message::CUSTOMER);
    }

    /** @return array<string, mixed> */
    public function present(Conversation $c): array
    {
        return $this->chat->presentConversation($c, Message::CUSTOMER);
    }

    /** @return array<string, mixed> */
    public function presentMessage(Message $m): array
    {
        return $this->chat->presentMessage($m, Message::CUSTOMER);
    }
}
