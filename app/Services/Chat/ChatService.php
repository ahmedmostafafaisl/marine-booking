<?php

namespace App\Services\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Events\Chat\MessageSent;
use App\Events\Chat\MessageStatusChanged;
use App\Exceptions\ProviderApiException;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Provider;
use App\Models\User;
use App\Services\CustomerApp\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    /**
     * @param  array<int, UploadedFile>  $files  pictures and files sent with the message (already validated: see the send requests); the text may be empty when there are files
     */
    public function send(Conversation $conversation, string $side, ?string $text, array $files = []): Message
    {
        $conversation->loadMissing(['provider', 'customer.user']);

        if (! $conversation->provider || $conversation->provider->trashed()) {
            throw ProviderApiException::conflict('This provider is no longer available.', 'CONFLICT');
        }
        if (! $conversation->customer?->user || str_starts_with((string) $conversation->customer->user->phone, 'deleted:')) {
            throw ProviderApiException::conflict('This customer is no longer available.', 'CONFLICT');
        }

        $stored = [];

        try {
            $message = DB::transaction(function () use ($conversation, $side, $text, $files, &$stored) {
                $message = Message::create(['conversation_id' => $conversation->id, 'sender_type' => $side, 'body' => $text === '' ? null : $text, 'created_at' => now()]);

                foreach ($files as $file) {
                    $stored[] = $this->keep($message, $conversation, $file);
                }

                $conversation->update(['last_message_at' => $message->created_at]);

                return $message;
            });
        } catch (Throwable $e) {
            // Nothing was saved, so the files that were already written go too.
            foreach ($stored as $attachment) {
                Storage::disk('local')->delete($attachment->path);
            }

            throw $e;
        }

        $message->setRelation('attachments', collect($stored));

        $this->push(new MessageSent($conversation->id, $this->presentBroadcast($message)));

        $recipient = $side === Message::CUSTOMER ? $conversation->provider->user_id : $conversation->customer->user_id;
        $other = $side === Message::CUSTOMER ? Message::PROVIDER : Message::CUSTOMER;
        $this->push(new ConversationUpdated($recipient, [
            'conversation_id' => $conversation->id,
            'last_message' => $this->presentBroadcast($message),
            'unread_count' => $this->unread($conversation, $other),
        ]));

        // For an app that is closed: a push on the queue (a slow Firebase never slows this request, and a failure never fails the message).
        try {
            \App\Jobs\Chat\SendChatMessagePush::dispatch($message->id);
        } catch (Throwable $e) {
            report($e);
        }

        return $message;
    }

    /** Writes one upload to the private disk and records it. The type is the one found IN the file (the validation already refused anything else), not the one the sender claimed. */
    private function keep(Message $message, Conversation $conversation, UploadedFile $file): MessageAttachment
    {
        $mime = (string) $file->getMimeType();
        $isImage = str_starts_with($mime, 'image/') && in_array($file->extension(), (array) config('chat.attachments.images'), true);
        $size = $isImage ? @getimagesize($file->getRealPath()) : false;
        $name = Str::limit(trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', $file->getClientOriginalName()) ?: 'file.'.$file->extension()), 150, '');

        return $message->attachments()->create([
            'kind' => $isImage ? MessageAttachment::IMAGE : MessageAttachment::FILE,
            'path' => $file->storeAs("chat/{$conversation->id}", Str::uuid().'.'.$file->extension(), 'local'),
            'name' => $name,
            'mime' => $mime,
            'size' => $file->getSize(),
            'width' => $size ? $size[0] : null,
            'height' => $size ? $size[1] : null,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function presentAttachments(Message $m): array
    {
        return $m->attachments->map(fn (MessageAttachment $a) => [
            'id' => $a->id, 'kind' => $a->kind, 'name' => $a->name, 'mime' => $a->mime, 'size' => $a->size, 'width' => $a->width, 'height' => $a->height, 'url' => $a->url(),
        ])->values()->all();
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

    /** What `$side` has not read. A list loads it for every row at once (see withUnread()); one conversation counts its own. */
    public function unread(Conversation $c, string $side): int
    {
        $loaded = $c->getAttribute("unread_for_{$side}");

        if ($loaded !== null) {
            return (int) $loaded;
        }

        return $c->messages()->where('sender_type', '!=', $side)->whereNull('read_at')->count();
    }

    /** For a list of conversations: the unread count of `$side` for every row in the same query. */
    public static function withUnread(string $side): array
    {
        return ["messages as unread_for_{$side}" => fn ($q) => $q->where('sender_type', '!=', $side)->whereNull('read_at')];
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
        return ['id' => $m->id, 'conversation_id' => $m->conversation_id, 'sender' => $m->sender_type, 'text' => (string) $m->body, 'attachments' => $this->presentAttachments($m), 'status' => $this->status($m), 'sent_at' => $this->iso($m->created_at)];
    }

    /** A message for the REST answers, from the point of view of `$side`. `is_read` and `is_mine` keep the names the customer app already uses. */
    public function presentMessage(Message $m, string $side): array
    {
        return [
            'id' => $m->id,
            'text' => (string) $m->body,
            'attachments' => $this->presentAttachments($m),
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
        $c->loadMissing(['provider' => fn ($q) => $q->withTrashed(), 'customer.user', 'activity.coverImage', 'lastMessage.attachments']);
        $last = $c->lastMessage;

        $other = $side === Message::CUSTOMER
            ? ['id' => $c->provider?->id, 'name' => $c->provider?->business_name, 'avatar' => $this->catalog->url($c->provider?->logo)]
            : ['id' => $c->customer?->id, 'name' => $c->customer?->user?->name, 'avatar' => $this->catalog->url($c->customer?->user?->avatar_path)];

        return [
            'id' => $c->id,
            'user' => $other + ['is_online' => null],   // there is no presence service behind the platform, so online is not known
            'activity' => $c->activity ? ['id' => $c->activity->id, 'title' => $c->activity->title, 'image' => $this->catalog->url($c->activity->coverImage?->path)] : null,
            'last_message' => $last ? ['text' => (string) $last->body, 'attachments_count' => $last->attachments->count(), 'sent_at' => $this->iso($last->created_at), 'is_mine' => $last->sender_type === $side, 'status' => $this->status($last)] : null,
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
