<?php

namespace App\Http\Controllers\Api\ProviderApp;

use App\Http\Requests\ProviderApp\SendMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatService;
use Illuminate\Http\Request;

/**
 * The provider's side of the chat: the conversations customers started about the provider's activities, and the messages in them. A provider never starts one (the
 * customer does, from the activity), only answers. Everything is scoped to the provider of the token.
 */
class ConversationController extends ProviderAppController
{
    public function __construct(private readonly ChatService $chat) {}

    /** The latest activity first, each with the customer's name and picture, the activity, the last message and what is unread. */
    public function index(Request $request)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        $page = Conversation::where('provider_id', $this->provider($request)->id)->whereNotNull('last_message_at')
            ->withCount(ChatService::withUnread(Message::PROVIDER))->with(['customer.user', 'activity.coverImage', 'lastMessage.attachments'])
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate($request->integer('per_page', 20), ['*'], 'page', $request->integer('page', 1));

        $this->chat->markDeliveredIn(collect($page->items()), Message::PROVIDER);

        return $this->page($page, collect($page->items())->map(fn ($c) => $this->chat->presentConversation($c, Message::PROVIDER))->all());
    }

    /** One conversation (the screen opened from a push, say). */
    public function show(Request $request, string $id)
    {
        return $this->ok($this->chat->presentConversation($this->chat->own(Message::PROVIDER, $this->provider($request), $id), Message::PROVIDER));
    }

    /** The newest messages first (page 1 is the latest), 30 a page. Opening a page marks the CUSTOMER's messages on it as read. */
    public function messages(Request $request, string $id)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);
        $conversation = $this->chat->own(Message::PROVIDER, $this->provider($request), $id);

        $page = $conversation->messages()->with('attachments')->orderByDesc('id')->paginate($request->integer('per_page', (int) config('customer_app.messages_per_page')), ['*'], 'page', $request->integer('page', 1));
        $data = collect($page->items())->map(fn (Message $m) => $this->chat->presentMessage($m, Message::PROVIDER))->all();

        $this->chat->markRead($conversation, Message::PROVIDER, collect($page->items())->filter(fn (Message $m) => $m->sender_type === Message::CUSTOMER && $m->read_at === null)->pluck('id')->all());

        return $this->page($page, $data);
    }

    public function send(SendMessageRequest $request, string $id)
    {
        $conversation = $this->chat->own(Message::PROVIDER, $this->provider($request), $id);

        return $this->created($this->chat->presentMessage($this->chat->send($conversation, Message::PROVIDER, $request->validated('text'), $request->attachmentFiles()), Message::PROVIDER), 'Message sent');
    }

    public function delivered(Request $request, string $id)
    {
        $conversation = $this->chat->own(Message::PROVIDER, $this->provider($request), $id);

        return $this->ok(['message_ids' => $this->chat->markDelivered($conversation, Message::PROVIDER, $this->ids($request))]);
    }

    public function read(Request $request, string $id)
    {
        $conversation = $this->chat->own(Message::PROVIDER, $this->provider($request), $id);

        return $this->ok(['message_ids' => $this->chat->markRead($conversation, Message::PROVIDER, $this->ids($request))]);
    }

    public function realtime(Request $request)
    {
        return $this->ok($this->chat->realtime($request->user()));
    }

    /** @return array<int, int>|null */
    private function ids(Request $request): ?array
    {
        $request->validate(['message_ids' => ['sometimes', 'array', 'max:200'], 'message_ids.*' => ['integer', 'min:1']]);

        return $request->has('message_ids') ? array_map('intval', $request->input('message_ids')) : null;
    }
}
