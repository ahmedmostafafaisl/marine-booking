# Live chat between a customer and a provider (Pusher)

A customer opens a chat from an activity; the provider of that activity answers. One conversation per customer + provider + activity: opening it again continues the same one.
Every message is **sent** → **delivered** → **read**. The REST API is the source of truth; Pusher only tells an open screen "something changed" at once.

## Set up (once)
1. `composer require pusher/pusher-php-server`
2. `.env`: `BROADCAST_CONNECTION=pusher`, `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER` (from the Pusher dashboard → Channels app → App Keys).
3. `php artisan migrate` (adds `messages.delivered_at`), then `php artisan optimize:clear`.

Events are sent immediately (no queue worker needed). If Pusher is down a message is still saved; apps catch up with the REST calls. With `BROADCAST_CONNECTION=log|null` nothing is pushed.

## Status of a message
| status | meaning | set when |
|---|---|---|
| `sent` | saved | the message is created |
| `delivered` | the other side's app has it | their conversation list is fetched, or the app calls `POST …/delivered` (e.g. after Pusher brought it) |
| `read` | the other side opened it | they fetch the messages page that contains it, or call `POST …/read` |

Each message has `status`, `delivered_at`, `read_at`, `sender` (`customer`/`provider`), `is_mine`, `is_read` (kept for older app versions).

## Customer app (`/api/v1/customer-app`, customer token)
| | |
|---|---|
| `POST /activities/{id}/conversation` | chat with the activity's provider: **201** new, **200** existing. Returns the conversation. |
| `GET /conversations` | my conversations, latest first: `user` (provider `name` + `avatar`), `activity` (`id`, `title`, `image`), `last_message` (`text`, `sent_at`, `is_mine`, `status`), `unread_count`, `channel`. Marks what was waiting as *delivered*. |
| `GET /conversations/{id}/messages?page=` | newest first, 30 a page; marks the provider's messages on the page *read* |
| `POST /conversations/{id}/messages` `{text}` | send (max 2000 chars) → `201` message with `status: "sent"` |
| `POST /conversations/{id}/delivered` `{message_ids?}` | the app received them → *delivered* (all waiting if no ids) → `{message_ids: [...changed]}` |
| `POST /conversations/{id}/read` `{message_ids?}` | I read them → *read* |
| `GET /chat/realtime` | Pusher key, cluster, auth endpoint, channel names, event names |
| `POST /conversations` `{provider_id, activity_id}` | (existing) same as the first call |

## Provider app (`/api/v1/provider`, approved provider token)
A provider never starts a conversation. Same shapes; `user` is the **customer** (`name`, `avatar` = profile picture).

`GET /conversations` (only those with a message) · `GET /conversations/{id}` · `GET /conversations/{id}/messages` · `POST /conversations/{id}/messages` · `POST /conversations/{id}/delivered` · `POST /conversations/{id}/read` · `GET /chat/realtime`

Someone else's conversation is always `404`. Writing to a closed provider / deleted customer is `409 CONFLICT`; history stays readable.

## Realtime (Pusher)
Authorize private channels at **`POST /api/v1/chat/broadcasting/auth`** with the same `Authorization: Bearer <token>` (customer or provider token). Only the conversation's customer and provider may subscribe.

| channel | events |
|---|---|
| `private-conversation.{id}` | `message.sent` `{conversation_id, message:{id,sender,text,status,sent_at}}` · `message.status` `{conversation_id, status:"delivered"\|"read", message_ids, by, at}` |
| `private-chat.user.{userId}` | `conversation.updated` `{conversation_id, last_message, unread_count}` — a new message in any conversation, even one that is not open (update the inbox / badge) |

`userId` is the signed-in user's id (`user_channel` from `/chat/realtime`).

```js
const pusher = new Pusher(KEY, { cluster: CLUSTER,
  channelAuthorization: { endpoint: AUTH_ENDPOINT, headers: { Authorization: 'Bearer ' + token } } });
const ch = pusher.subscribe('private-conversation.' + id);
ch.bind('message.sent', e => { add(e.message); if (e.message.sender !== me) api.post(`/conversations/${id}/read`); });
ch.bind('message.status', e => mark(e.message_ids, e.status));
pusher.subscribe('private-chat.user.' + userId).bind('conversation.updated', refreshInbox);
```
Flow: send via REST → the other side gets `message.sent` → its app calls `…/delivered` (or `…/read` if the chat is open) → the sender gets `message.status`. De-duplicate by message `id` (the sender also hears its own `message.sent`).

Not included: typing indicators (use Pusher client events on the conversation channel if wanted), push notifications to a phone that is offline, attachments.

## Push notifications for a closed app (Firebase FCM)
Pusher only reaches an app that is open. For a closed or background app every new message also queues **one push** to the other side (`App\Jobs\Chat\SendChatMessagePush`). Pusher is unchanged.

- **Who**: the opposite side only, never the sender. A device gets the messages of the account it registered with: `POST /customer/devices` registers it as `customer`, `POST /provider/devices` as `provider` (taken from the token's ability: the request body is unchanged). Devices registered before this existed have no account and still receive everything.
- **What**: title = the sender's name (customer name / provider business name); body = the text cut to 120 characters, or "Sent you an attachment" / "Sent you 2 attachments" (Arabic too) for a message of files only; `data` = `{type: "chat.message", conversation_id, message_id, sender, account}`: the app opens that conversation on tap.
- **Not sent** if the message was already read before the job ran. **Once** per device: a retry (3 tries, 30 s then 120 s) only resends to devices that did not get it. A push that fails never fails the message.
- **A queue worker must be running** (`php artisan queue:work`), as for every notification.
- **Set up**: `.env` `FCM_DRIVER=http`, `FCM_CREDENTIALS=/path/outside/the/repo/firebase-service-account.json` (Firebase console → Project settings → Service accounts → Generate new private key; `FCM_PROJECT_ID` can be left out, the key names it). The access token is made and renewed by itself. `FCM_DRIVER=log` (the default) only writes the push to the log. A token Firebase reports as gone is deleted from `devices`.
- **Not proven by the automated tests**: that a real Firebase project accepts it. They use a fake of Google's two endpoints. Send one message to a real device from staging first.

## Cleaning up files nobody refers to
`php artisan chat:prune-orphaned-attachments [--dry-run] [--grace=24]` removes files under `chat/` that no `message_attachments` row points to (left by a deleted conversation, or an upload that failed half way). Only files older than `--grace` hours (default 24, never less than 1) and only if no row refers to them, checked again right before each delete. `--dry-run` lists what it would remove. Rows whose file is missing are reported, never changed. Scheduled daily at 03:20.
