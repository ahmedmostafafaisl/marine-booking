<?php

namespace App\Events\Chat;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The inbox of one user changed (a new message arrived in one of their conversations, even one they have not opened): "conversation.updated" on private-chat.user.{userId}. */
class ConversationUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param array<string, mixed> $payload */
    public function __construct(public int $userId, public array $payload) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("chat.user.{$this->userId}")];
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
