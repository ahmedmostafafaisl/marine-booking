<?php

namespace App\Services\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Events\Chat\MessageSent;
use App\Events\Chat\MessageStatusChanged;
use App\Exceptions\ProviderApiException;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Provider;
use App\Models\User;
use App\Services\CustomerApp\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The chat between a customer and a provider about one activity, seen from either side ($side is Message::CUSTOMER or Message::PROVIDER: the side of whoever is asking).
 *
 * A message has three states, and each is a moment in time on the row:
 *   sent       saved (created_at);
 *   delivered  the other side's app received it (delivered_at): set when its list is fetched, when the app says so (POST …/delivered) or when it reads;
 *   read       the other side opened it (read_at).
 * Every change is also pushed through Pusher (see routes/channels.php) so an open screen updates by itself. A Pusher outage never fails a request: it is reported and the
 * app catches up on the next fetch, because the database is the truth and the events only say "look again".
 */
class ChatService
{
    public function __construct(private readonly ActivityCatalog $catalog) {}

    /** The private channel of a conversation (the name an app subscribes to: Pusher adds the "private-" prefix itself for pusher-js, Laravel Echo adds it for you). */
    public static function channel(int $conversationId): string
    {
        return "private-conversation.{$conversationId}";
    }

    public static function userChannel(int $userId): string
    {
        return "private-chat.user.{$userId}";
    }

    // --- Who -------------------------------------------------------------------------------------------------------------

    /** Whether this user is the customer or the provider of the conversation (the check Pusher's channel authorisation uses). */
    public function takesPart(User $user, int $conversationId): bool
    {
        $c = Conversation::withoutGlobalScopes()->find($conversationId);

        return $c !== null
            && (($user->customer && $user->customer->id === $c->customer_id) || ($user->provider && $user->provider->id === $c->provider_id));
    }

    /** One of the conversations of the customer or provider, or "not found" (another's conversation is never admitted to exist). */
    public function own(string $side, Model $party, string $id): Conversation
    {
        $column = $side === Message::CUSTOMER ? 'customer_id' : 'provider_id';

        return (ctype_digit($id) ? Conversation::where($column, $party->id)->find((int) $id) : null) ?? throw ProviderApiException::notFound('Conversation not found.');
    }

    // --- Sending and states -----------------------------------------------------------------------------------------------

    public function send(Conversation $conversation, string $side, string $text): Message
    {
        $conversation->loadMissing(['provider', 'customer.user']);

        if (! $conversation->provider || $conversation->provider->trashed()) {
            throw ProviderApiException::conflict('This provider is no longer available.', 'CONFLICT');
        }
        if (! $conversation->customer?->user || str_starts_with((string) $conversation->customer->user->phone, 'deleted:')) {
            throw ProviderApiException::conflict('This customer is no longer available.', 'CONFLICT');
        }

        $message = DB::transaction(function () use ($conversation, $side, $text) {
            $message = Message::create(['conversation_id' => $conversation->id, 'sender_type' => $side, 'body' => $text, 'created_at' => now()]);
            $conversation->update(['last_message_at' => $message->created_at]);

            return $message;
        });

        $this->push(new MessageSent($conversation->id, $this->presentBroadcast($message)));

        $recipient = $side === Message::CUSTOMER ? $conversation->provider->user_id : $conversation->customer->user_id;
        $other = $side === Message::CUSTOMER ? Message::PROVIDER : Message::CUSTOMER;
        $this->push(new ConversationUpdated($recipient, [
            'conversation_id' => $conversation->id,
            'last_message' => $this->presentBroadcast($message),
            'unread_count' => $this->unread($conversation, $other),
        ]));

        return $message;
    }

    /**
     * The messages the OTHER side wrote that `$side` has now received. With ids, only those (an app confirming the ones its Pusher connection brought).
     *
     * @param  array<int, int>|null  $ids
     * @return array<int, int> the messages that became delivered
     */
    public function markDelivered(Conversation $conversation, string $side, ?array $ids = null): array
    {
        $q = $conversation->messages()->where('sender_type', '!=', $side)->whereNull('delivered_at')->whereNull('read_at');
        $ids === null || $q->whereIn('id', $ids);
        $found = $q->pluck('id')->all();

        return $this->stamp($conversation, $side, $found, 'delivered');
    }

    /**
     * @param  array<int, int>|null  $ids  only these, or everything unread when null
     * @return array<int, int> the messages that became read
     */
    public function markRead(Conversation $conversation, string $side, ?array $ids = null): array
    {
        $q = $conversation->messages()->where('sender_type', '!=', $side)->whereNull('read_at');
        $ids === null || $q->whereIn('id', $ids);

        return $this->stamp($conversation, $side, $q->pluck('id')->all(), 'read');
    }

    /** The conversations of a list were received by the app: whatever the other side wrote in them and was not delivered yet is now. */
    public function markDeliveredIn(Collection $conversations, string $side): void
    {
        $rows = Message::whereIn('conversation_id', $conversations->pluck('id'))->where('sender_type', '!=', $side)->whereNull('delivered_at')->whereNull('read_at')->get(['id', 'conversation_id']);

        foreach ($rows->groupBy('conversation_id') as $conversationId => $messages) {
            $this->stamp($conversations->firstWhere('id', $conversationId), $side, $messages->pluck('id')->all(), 'delivered');
        }
    }

    /** @param array<int, int> $ids */
    private function stamp(Conversation $conversation, string $side, array $ids, string $status): array
    {
        if ($ids === []) {
            return [];
        }

        $now = now();
        $update = $status === 'read' ? ['read_at' => $now, 'delivered_at' => DB::raw('COALESCE(delivered_at, '.DB::getPdo()->quote($now->format('Y-m-d H:i:s')).')')] : ['delivered_at' => $now];
        Message::whereIn('id', $ids)->update($update);

        $this->push(new MessageStatusChanged($conversation->id, $status, $ids, $side, $now->utc()->format('Y-m-d\TH:i:s\Z')));

        return $ids;
    }

    public function unread(Conversation $c, string $side): int
    {
        return $c->messages()->where('sender_type', '!=', $side)->whereNull('read_at')->count();
    }

    public function status(Message $m): string
    {
        return $m->read_at ? 'read' : ($m->delivered_at ? 'delivered' : 'sent');
    }

    // --- What the apps see ---------------------------------------------------------------------------------------------------

    public function iso(\DateTimeInterface $t): string
    {
        return \Carbon\Carbon::instance($t)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** A message as it goes through Pusher: the same for both sides (the app decides which is "mine" by `sender`). */
    public function presentBroadcast(Message $m): array
    {
        return ['id' => $m->id, 'conversation_id' => $m->conversation_id, 'sender' => $m->sender_type, 'text' => $m->body, 'status' => $this->status($m), 'sent_at' => $this->iso($m->created_at)];
    }

    /** A message for the REST answers, from the point of view of `$side`. `is_read` and `is_mine` keep the names the customer app already uses. */
    public function presentMessage(Message $m, string $side): array
    {
        return [
            'id' => $m->id,
            'text' => $m->body,
            'sender' => $m->sender_type,
            'is_mine' => $m->sender_type === $side,
            'is_read' => $m->read_at !== null,
            'status' => $this->status($m),
            'sent_at' => $this->iso($m->created_at),
            'delivered_at' => $m->delivered_at ? $this->iso($m->delivered_at) : null,
            'read_at' => $m->read_at ? $this->iso($m->read_at) : null,
        ];
    }

    /** A conversation in a list: the OTHER party (name and picture), the activity, the last message and what is unread. */
    public function presentConversation(Conversation $c, string $side): array
    {
        $c->loadMissing(['provider' => fn ($q) => $q->withTrashed(), 'customer.user', 'activity.coverImage', 'lastMessage']);
        $last = $c->lastMessage;

        $other = $side === Message::CUSTOMER
            ? ['id' => $c->provider?->id, 'name' => $c->provider?->business_name, 'avatar' => $this->catalog->url($c->provider?->logo)]
            : ['id' => $c->customer?->id, 'name' => $c->customer?->user?->name, 'avatar' => $this->catalog->url($c->customer?->user?->avatar_path)];

        return [
            'id' => $c->id,
            'user' => $other + ['is_online' => null],   // there is no presence service behind the platform, so online is not known
            'activity' => $c->activity ? ['id' => $c->activity->id, 'title' => $c->activity->title, 'image' => $this->catalog->url($c->activity->coverImage?->path)] : null,
            'last_message' => $last ? ['text' => $last->body, 'sent_at' => $this->iso($last->created_at), 'is_mine' => $last->sender_type === $side, 'status' => $this->status($last)] : null,
            'unread_count' => $this->unread($c, $side),
            'channel' => self::channel($c->id),
        ];
    }

    /** What an app needs to connect to Pusher and listen, for the signed-in user. */
    public function realtime(User $user): array
    {
        $cluster = config('broadcasting.connections.pusher.options.cluster');

        return [
            'enabled' => config('broadcasting.default') === 'pusher',
            'key' => config('broadcasting.connections.pusher.key'),
            'cluster' => $cluster,
            'auth_endpoint' => url('/api/v1/chat/broadcasting/auth'),
            'user_channel' => self::userChannel($user->id),
            'conversation_channel' => 'private-conversation.{conversation_id}',
            'events' => ['message.sent', 'message.status', 'conversation.updated'],
        ];
    }

    private function push(object $event): void
    {
        try {
            event($event);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
