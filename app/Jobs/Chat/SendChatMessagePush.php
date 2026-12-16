<?php

namespace App\Jobs\Chat;

use App\Contracts\Fcm\FcmGatewayInterface;
use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The push for ONE new chat message, to the devices of the OTHER side of the conversation. Pusher still carries the live event to an app that is open; this reaches an app that
 * is closed or in the background.
 *
 *  - never the sender: the recipient is the opposite side of `sender_type`;
 *  - only the right app: a device registered as `customer` or `provider` gets the message of its own account only (a device with no account yet gets it, as before);
 *  - not if it was already read (the app was open, and the live event marked it read before this job ran);
 *  - once per device: a retry (the queue tries 3 times) skips the devices that were already sent to.
 *
 * Runs on the queue, so a slow Firebase never slows the request that sent the message. A worker must be running (see App\Notifications\Concerns\QueuedDelivery).
 */
class SendChatMessagePush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(FcmGatewayInterface $fcm): void
    {
        $message = Message::with(['conversation.provider.user', 'conversation.customer.user', 'attachments'])->find($this->messageId);

        if ($message === null || $message->read_at !== null) {
            return;
        }

        $conversation = $message->conversation;
        $fromCustomer = $message->sender_type === Message::CUSTOMER;
        $recipientSide = $fromCustomer ? Message::PROVIDER : Message::CUSTOMER;
        $recipient = $fromCustomer ? $conversation->provider?->user : $conversation->customer?->user;
        $senderName = $fromCustomer ? $conversation->customer?->user?->name : $conversation->provider?->business_name;

        if ($recipient === null || $recipient->id === ($fromCustomer ? $conversation->customer?->user_id : $conversation->provider?->user_id)) {
            return;
        }

        $devices = $recipient->devices()->whereNotNull('fcm_token')->where(fn ($q) => $q->where('account', $recipientSide)->orWhereNull('account'))->get();

        $title = Str::limit((string) ($senderName ?: config('app.name')), 60, '');
        $body = $message->body !== null && trim($message->body) !== ''
            ? Str::limit(trim($message->body), 120)
            : trans_choice('chat.push.attachments', max(1, $message->attachments->count()), ['count' => max(1, $message->attachments->count())], $this->locale($recipient, $conversation, $fromCustomer));
        $data = ['type' => 'chat.message', 'conversation_id' => $conversation->id, 'message_id' => $message->id, 'sender' => $message->sender_type, 'account' => $recipientSide];

        $failed = 0;

        foreach ($devices as $device) {
            $key = "chat-push:{$message->id}:{$device->id}";

            // Taken first, given back if the send fails: a retry sends only to what has not been sent.
            if (! Cache::add($key, 1, now()->addDay())) {
                continue;
            }

            if (! $fcm->send($device->fcm_token, $title, $body, $data)) {
                Cache::forget($key);
                $failed++;
            }
        }

        if ($failed > 0 && $recipient->devices()->whereIn('id', $devices->pluck('id'))->exists()) {
            throw new RuntimeException("Chat push for message {$message->id}: {$failed} device(s) did not accept it.");
        }
    }

    private function locale($recipient, $conversation, bool $fromCustomer): string
    {
        $lang = $fromCustomer ? null : $conversation->customer?->preferred_language;

        return in_array($lang, ['ar', 'en'], true) ? $lang : (string) config('app.locale');
    }
}
