<?php

use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Broadcast;

/*
| Who may listen to what (Pusher asks POST /api/v1/chat/broadcasting/auth with the bearer token before it lets a private channel in):
|   private-conversation.{id}   the two sides of that conversation: its customer and its provider, nobody else;
|   private-chat.user.{userId}  the user's own inbox updates (a new message in any of their conversations).
*/
Broadcast::channel('conversation.{id}', fn (User $user, string $id) => ctype_digit($id) && app(ChatService::class)->takesPart($user, (int) $id));

Broadcast::channel('chat.user.{userId}', fn (User $user, string $userId) => ctype_digit($userId) && (int) $user->id === (int) $userId);
