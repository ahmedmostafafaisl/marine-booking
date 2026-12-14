# Website settings, roles and permissions (dashboard)

## Roles & permissions — `/admin/roles`
- Everyone with `roles.view` can read the roles and `/admin/permissions` (a table of every permission and the roles that hold it).
- **Only a super admin** creates a role, changes what a role may do, or deletes one (`RolePolicy`) — the `roles.create/update/delete` permissions do not open this to anyone else.
- `super_admin` is never edited. System roles (`super_admin, admin, support_admin, content_admin, provider, customer`) keep their name and cannot be deleted; a custom role can be deleted only when nobody holds it.
- `roles.*` and `system.*` permissions stay with the super admin and cannot be given to another role.
- A custom role can be given to a staff member (Staff → New / Edit): the role list there is every role except `provider` and `customer`.

## Website settings — `/admin/settings` (needs `settings.view`; saving needs `settings.update`)
Tabs: **Header** (brand name, logo, menu labels, top button text/link, language switcher), **Home hero** (title, text, background picture, search texts), **Home sections** (show/hide and texts of each section, app store links), **About**, **Footer**, **Contact info** (email, phone, WhatsApp, address, working hours), **Social links**, **Chat** (the chat paragraph).

- Text fields are written in English and Arabic. An empty field shows the website's standard text, so the site looks as before until something is edited.
- Links: `https://…`, `/page`, `#anchor`, `mailto:`, `tel:`. Social links must be `https://`. Images: png/jpg/webp up to 2 MB.
- The contact block, social links and the chat paragraph appear in the footer only when filled in.
- Defaults live in `config/site_settings.php` (the list of fields) and `lang/{en,ar}/public.php`. New settings are one line in the config.

## API
| Method & path | Answer |
|---|---|
| `GET /api/v1/public/settings` | every group; a text field is `{en, ar, value}` (`value` = language of `Accept-Language`) |
| `GET /api/v1/public/settings/chat` | `{en, ar, value}` — the chat paragraph |
| `GET /api/v1/customer-app/site-settings` | same as the first, customer-app envelope |
| `GET /api/v1/customer-app/settings/chat` | same as the second, customer-app envelope |

No sign-in needed. Images are full URLs, toggles are booleans.

## After deploying
`php artisan migrate` (creates `site_settings`) and `php artisan storage:link` if the public disk is not linked yet. Re-running `php artisan db:seed --class=RolesAndPermissionsSeeder` is not required.
