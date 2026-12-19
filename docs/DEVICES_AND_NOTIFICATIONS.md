# Push devices (FCM) and notifications

Every signed-in user (customer, provider, staff) has their own devices and their own notification feed. Nothing here shows another user's data.

## Devices

| | Customer app (`{status,message,data}`) | Customer / Provider / Admin API (`{success,message,data}`) |
|---|---|---|
| Register | `POST /api/v1/customer-app/devices` | `POST /api/v1/{customer\|provider\|admin}/devices` |
| List mine | `GET /api/v1/customer-app/devices` | `GET /api/v1/{customer\|provider\|admin}/devices` |
| Update | `PUT` or `PATCH /api/v1/customer-app/devices/{fcm_token}` | `PUT` or `PATCH /api/v1/{...}/devices/{fcm_token}` |
| Remove | `DELETE /api/v1/customer-app/devices/{fcm_token}` | `DELETE /api/v1/{...}/devices/{fcm_token}` |

- Register body: `fcm_token` (required), `platform` (`ios`, `android` or `web`, required). Registering the same token again refreshes it.
- Update body: `fcm_token` (the NEW token, when Firebase rotates it) and/or `platform`; at least one. The device is found by its CURRENT token in the URL; `404` when the user has no such device, `422` when nothing is sent. If the new token already exists it is merged into one row.
- A token has one owner: registering or rotating to a token another user holds removes it from them.
- A device belongs to the account the app signed in with (`customer` or `provider`): a message for the customer account is not pushed to the provider app of the same person, and the list shows only the signed-in account's devices.
- Device object: `id`, `fcm_token`, `platform`, `account`, `last_seen_at`, `created_at`.

## Notifications (already there; the customer app also gets `unread-count`)

| | Customer app | Customer / Provider / Admin API |
|---|---|---|
| Paginated list | `GET /customer-app/notifications?page=&per_page=` (`meta`) | `GET /{customer\|provider\|admin}/notifications?per_page=` |
| Unread count | `GET /customer-app/notifications/unread-count` | `GET /.../notifications/unread-count` |
| Mark one read | `POST /customer-app/notifications/{id}/read` | `POST /.../notifications/{id}/read` |
| Mark all read | `POST /customer-app/notifications/read-all` | `POST /.../notifications/read-all` |
