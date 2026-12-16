<?php

namespace App\Http\Controllers\Api\CustomerApp;

use App\Http\Requests\CustomerApp\PageRequest;
use App\Http\Requests\CustomerApp\SendMessageRequest;
use App\Http\Requests\CustomerApp\StartConversationRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatService;
use App\Services\CustomerApp\Messaging;
use Illuminate\Http\Request;

/** The customer's conversations with providers, and the messages in them. */
class ConversationController extends CustomerAppController
{
    public function __construct(private readonly Messaging $messaging, private readonly ChatService $chat) {}

    public function store(StartConversationRequest $request)
    {
        [$conversation, $made] = $this->messaging->start($this->customer($request), $request->integer('provider_id'), $request->integer('activity_id'));

        $data = $this->messaging->present($conversation);

        return $made ? $this->created($data, 'Conversation started') : $this->ok($data);
    }

    /** The latest activity first; one nobody has written in yet comes last. */
    public function index(PageRequest $request)
    {
        $page = Conversation::where('customer_id', $this->customer($request)->id)->withCount(\App\Services\Chat\ChatService::withUnread(Message::CUSTOMER))->with(['provider', 'lastMessage.attachments'])
            ->orderByRaw('last_message_at IS NULL')->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate($request->perPage(), ['*'], 'page', $request->integer('page', 1));

        // The list reached the app: what the providers wrote and was not delivered yet is delivered now.
        $this->chat->markDeliveredIn(collect($page->items()), Message::CUSTOMER);

        return $this->page($page, collect($page->items())->map(fn ($c) => $this->messaging->present($c))->all());
    }

    /**
     * The conversation of the activity the customer is looking at, started if there is none yet: one call for the "chat with the host" button. 201 when it was made, 200 when it
     * already existed (carry on in it). The provider is the activity's own: nothing else is asked.
     */
    public function forActivity(Request $request, string $id)
    {
        $activity = ctype_digit($id) ? \App\Models\Activity::find((int) $id) : null;
        $activity ?? throw \App\Exceptions\ProviderApiException::notFound('Activity not found.');

        [$conversation, $made] = $this->messaging->start($this->customer($request), (int) $activity->provider_id, (int) $activity->id);
        $data = $this->messaging->present($conversation);

        return $made ? $this->created($data, 'Conversation started') : $this->ok($data);
    }

    /** What an app needs to listen live (Pusher key and cluster, the channels, the events). */
    public function realtime(Request $request)
    {
        return $this->ok($this->chat->realtime($request->user()));
    }

    /** The app received these messages (or, without `message_ids`, all it was shown): they become "delivered" for the provider. */
    public function delivered(Request $request, string $id)
    {
        $conversation = $this->messaging->own($this->customer($request), $id);

        return $this->ok(['message_ids' => $this->chat->markDelivered($conversation, Message::CUSTOMER, $this->ids($request))]);
    }

    /** The customer read the conversation (or just these messages): they become "read" for the provider. */
    public function read(Request $request, string $id)
    {
        $conversation = $this->messaging->own($this->customer($request), $id);

        return $this->ok(['message_ids' => $this->chat->markRead($conversation, Message::CUSTOMER, $this->ids($request))]);
    }

    /** @return array<int, int>|null */
    private function ids(Request $request): ?array
    {
        $request->validate(['message_ids' => ['sometimes', 'array', 'max:200'], 'message_ids.*' => ['integer', 'min:1']]);

        return $request->has('message_ids') ? array_map('intval', $request->input('message_ids')) : null;
    }

    /**
     * The newest messages first (page 1 is the latest), 30 a page. Opening a page marks the PROVIDER's messages on it as read, which is how the unread
     * count goes down; there is no separate read receipt.
     */
    public function messages(PageRequest $request, string $id)
    {
        $conversation = $this->messaging->own($this->customer($request), $id);

        $page = $conversation->messages()->with('attachments')->orderByDesc('id')->paginate($request->perPage((int) config('customer_app.messages_per_page')), ['*'], 'page', $request->integer('page', 1));
        $data = collect($page->items())->map(fn (Message $m) => $this->messaging->presentMessage($m))->all();
        $this->chat->markRead($conversation, Message::CUSTOMER, collect($page->items())->filter(fn (Message $m) => $m->sender_type === Message::PROVIDER && $m->read_at === null)->pluck('id')->all());

        return $this->page($page, $data);
    }

    public function send(SendMessageRequest $request, string $id)
    {
        $conversation = $this->messaging->own($this->customer($request), $id);

        $message = $this->messaging->send($conversation, $request->validated('text'), $request->attachmentFiles());

        return $this->created($this->messaging->presentMessage($message), 'Message sent');
    }
}
