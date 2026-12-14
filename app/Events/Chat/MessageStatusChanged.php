<?php

namespace App\Events\Chat;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Messages became "delivered" or "read" (by `by`, the side that received them): "message.status" on private-conversation.{id}. */
class MessageStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param array<int, int> $messageIds */
    public function __construct(public int $conversationId, public string $status, public array $messageIds, public string $by, public string $at) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->conversationId}")];
    }

    public function broadcastAs(): string
    {
        return 'message.status';
    }

    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'status' => $this->status, 'message_ids' => $this->messageIds, 'by' => $this->by, 'at' => $this->at];
    }
}
