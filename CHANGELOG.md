# Changelog

## Unreleased — device endpoints
- `GET` and `PUT|PATCH` for push devices on the customer, provider and admin APIs; the customer app gets `GET/POST/PUT|PATCH/DELETE /customer-app/devices` and `GET /customer-app/notifications/unread-count`. Shared logic in `DeviceRegistry`. See docs/DEVICES_AND_NOTIFICATIONS.md.

## Unreleased — Arabic default + bilingual inclusions
- Website and dashboard default to Arabic (`WEB_DEFAULT_LOCALE`, default `ar`); APIs unchanged.
- New `activity_inclusions.description_ar`; inclusions/exclusions are bilingual everywhere (provider app, dashboard, customer app, website, seeders).
- Public activity page shows multi-select feature values with translated option labels.

## Unreleased: Arabic and English content (branch `feat/arabic-english-content`)

Categories, activities, booking options, activity options, requirements and features can be added, edited and shown in Arabic, English or both. Full description: `docs/ARABIC_ENGLISH_CONTENT.md`.

- **Migration `2026_12_17_100000`**: only **new nullable** columns (`name_ar`, `description_ar`, `title_ar`, `label_ar`, `options_ar` json, `value_text_ar`, `text_ar`). No existing column was changed.
- **Validation**: every `_ar` field is nullable; each title/name/text/label needs one of the two languages (create, nested lists, standalone syncs, admin forms; partial updates are checked on the resulting state).
- **API contracts**: only additions (new optional request fields; new `_ar` keys next to the existing keys). The customer app returns one language per field by `Accept-Language`, falling back to the other language.
- **Display**: website and dashboard are language-specific with the same fallback; dashboard forms have an English and an Arabic input; search matches both languages.
- **Seeders** (demo and bulk) write the Arabic text; seeding again fills the missing Arabic of older rows without overwriting any (`ArabicCatalog`, `SeedersArabicContentTest`).
- Provider app `GET /provider/categories` also returns `name_ar`.
- Tests: `CategoryBilingualTest`, `ActivityBilingualContentTest`, `DashboardBilingualContentTest` (18 tests); all existing suites re-run green.

## Unreleased: review follow-up (phases 1–5), on top of `fbc1176`

Commits, in order (each phase is its own commit; the branches are stacked, the last one has everything):

| Phase | Commit | Summary |
|---|---|---|
| 1 | `0460fc0` | activity test fixtures, city validation tests, partial `city_id` on update |
| 2 | `5e39d4c` | Tabby/Tamara per-activity methods: default off, refused before any gateway |
| 3 | `5f2aae7` | CI: composer validate / platform / audit (all + `--no-dev`), weekly, no ignores |
| 4 | `f176af6` | FCM push for new chat messages (both apps) + orphaned chat file cleanup |
| 5 | `bb2b61f`, `d448b60`, `48683f8` | Blade check, Sanctum tests, composer.json newline, env example, stale tests, Bulk seeders |

### Behaviour changes (read these first)
1. **Editing an activity no longer requires `city_id`.** `UpdateActivityRequest`: `city_id` was `required`, unlike every other field, which contradicted the controller docblock and `PROVIDER_API.md` ("a part that is null or missing is left alone"). Now: left out = left alone (older activities have no city and can be edited again); sent = must be an active city, never `null`. **Create still requires an active city.** Loosening only: no client that sends `city_id` breaks.
2. **New activities accept neither Tabby nor Tamara until the provider turns them on.** The migration that added `allows_tabby/allows_tamara` said "both are off" but created the columns with default `true`. New migration `2026_12_16_100000` sets the column default to `false`, and `Activity::$attributes` says so too. **Existing activities are not changed** (a row cannot tell "the provider chose it" from "nobody chose"). *Business decision for you:* whether to switch Tabby/Tamara off on existing activities. Not done.
3. **A method the provider did not enable is refused on every path, before anything is stored or sent.** Booking create already did; `PaymentService::initiate` (used by `POST /bookings/{id}/pay` and `POST /customer/reservations/{id}/payments`) only checked when the gateway was a real online one. Where Tabby/Tamara are not enabled outside production, they are served by the mock, and the check was skipped, so a disabled method was accepted (HTTP 201). The check now runs first. Response is the same 422 `payment_method` error as before.
4. **Chat push (FCM).** New `devices.account` column (`customer`/`provider`), set by the server from the sign-in token on `POST /customer/devices` and `POST /provider/devices` (the request body is unchanged). Old rows have `NULL` and keep receiving everything.
5. **`SANCTUM_TOKEN_EXPIRATION_MINUTES`** (already in the first review patch): empty = never expires, as before.

### Phase 1: activity fixtures
- `tests/Concerns/BuildsActivityPayloads` (`activeCity()`, `activityPayload()`), used by the tests that create activities.
- `ActivityCityValidationTest` (8): create with no / null / unknown / inactive / valid city; update with the city left out, on an older activity without one, moved, emptied or inactive.
- Removed `LiveActivityReviewTest` (23 tests): it tested the retired "send a live activity back to review" flow. Nothing calls `LiveActivityContentGuard` any more, the config says "Nobody approves an activity", and `ProviderLiveActivityEditTest` states and tests the current rule. I did **not** bring the review flow back.
- `ActivityDefaultStatusTest`: assertions follow the deliberate "Customers cannot see it yet: …" hint (`ActivityController::visibilityNote`).
- Updated: `ActivityCombinedBookingOptionsTest`, `ActivityManagementTest`, `ActivityOneRequestTest`, `ProviderActivityCardsTest`, `ProviderRequestApiTest`, `ImageUploadSecurityTest`, `SlugsSurviveDeletionTest`.

### Phase 2: payment methods
- Files: `app/Services/PaymentService.php`, `app/Models/Activity.php`, `database/migrations/2026_12_16_100000_default_activity_payment_methods_to_off.php`.
- `PerActivityPaymentMethodTest` (7): refusal on booking, pay, the older endpoint, the mock fallback, and after switching a method off; each asserts no reservation, no payment row and no call to the Tabby/Tamara fakes. The mock-fallback test fails on the old service (201) and passes now.
- `CustomerAppAccountTest`: pinned profile keys now include `available_accounts` (a deliberate additive field).
- Reviewed, **no change needed**: webhook secrets (`hash_equals` for Tabby, JWT HS256 for Tamara), event de-duplication (unique `gateway + event_key`), settlement always asks the gateway and compares what was asked, late approvals are voided, `payments:reconcile` every 5 minutes.
- **Tabby and Tamara are NOT verified end-to-end.** Every Tabby/Tamara test uses `FakeTabby`/`FakeTamara`. Neither gateway is production-ready until a real sandbox payment has been made, confirmed by webhook and by the return page, and refunded.

### Phase 3: composer security
- `composer validate --strict` passes. `composer check-platform-reqs --lock` passes except `php` here (the sandbox has PHP 8.3.6; the lock needs 8.4.1, CI uses 8.4).
- **`composer audit` could not be run:** Packagist and the advisory API are not reachable from where this was written (HTTP 403 from the network proxy). So **no dependency was changed and no advisory result is claimed**: nothing was updated, nothing ignored.
- Added `.github/workflows/security.yml`: `composer validate --strict`, `check-platform-reqs --lock`, `composer audit --locked` and `composer audit --locked --no-dev` on pushes to main, on changes to composer files, and every Monday. No ignore list. **Run it once now and update whatever it reports** (`composer update vendor/package --with-dependencies`, staying on `laravel/framework ^12`).
- `composer.lock` untouched, so there is nothing to conflict with other branches. (`composer.json` changed by one trailing newline.)

### Phase 4: chat push and cleanup
- Added: `app/Jobs/Chat/SendChatMessagePush.php`, `app/Services/Fcm/FcmAccessToken.php`, `app/Console/Commands/PruneOrphanedChatAttachments.php`, `database/migrations/2026_12_16_110000_add_account_to_devices_table.php`, `lang/{en,ar}/chat.php`.
- Changed: `ChatService::send` (dispatches the job after the Pusher events, which are unchanged; a failure is reported, never thrown), `HttpFcmGateway`, `FcmServiceProvider`, `Shared/DeviceController`, `Device`, `config/services.php`, `.env.example`, `routes/console.php` (cleanup daily 03:20), `docs/CHAT_API.md`.
- Push rules: other side only, never the sender; only the account's own app; not if already read; once per device (retries resend only what failed); queued, 3 tries (30 s, 120 s backoff).
- `HttpFcmGateway` could not renew its Google token (its own doc comment said so). Now: service-account key (`FCM_CREDENTIALS` path or `FCM_CREDENTIALS_JSON`), RS256 JWT, token cached and renewed, one retry after a 401, tokens FCM reports `UNREGISTERED` deleted. A static `FCM_ACCESS_TOKEN` still works.
- Cleanup: `chat:prune-orphaned-attachments [--dry-run] [--grace=24]`: only `chat/` files older than the grace (min 1 h) with no `message_attachments` row, re-checked right before each delete; rows whose file is missing are reported, never changed.
- Tests: `ChatPushTest` (10), `FcmGatewayTest` (10), `PruneOrphanedChatAttachmentsTest` (7).
- **Not verified:** a real push to a real device from a real Firebase project (the tests fake Google's two endpoints). A queue worker must be running.
- Also fixed: `ActivityModerationService` called `ProviderVerificationGate::assertVerifiedForApproval()`, which no longer exists (it is `assertCanPublish`); nothing in production calls the service, but the call would have crashed. Three call sites renamed; no other change.

### Phase 5: remaining tests
- `BladeViewsCompileTest`: in the current Blade the inline-`@php` trap no longer gives a `ParseError`. It compiles to `<?php(…`, which PHP prints as plain text with no error. The old trap test therefore failed, and, worse, the check could not see the bug. The check now looks for that too (and still for parse errors); the trap test proves it is reported; a new test proves correct blocks are not flagged. Every real view still passes. Strictly stronger, nothing relaxed.
- `SanctumTokenExpirationTest` (6): default never expires; a lifetime ends a token; a token's own `expires_at`; a new sign-in works after expiry; `sanctum:prune-expired --hours=24` removes only tokens that ended more than 24 h ago; it is scheduled daily.
- `composer.json`: trailing newline restored.
- `.env.example`: `FCM_CREDENTIALS_JSON` (`EnvExampleCoverageTest`).
- `ActivityModerationTest`: removed 6 tests for admin approve/reject/deactivate routes that no longer exist (`ActivitySuspensionTest` covers what an admin can do); kept the support-admin access test.
- Bulk seeders: `BulkSiteSettingSeeder`, `BulkMessageAttachmentSeeder` (the repo requires one per model), `BulkDeviceSeeder` sets `account`.

### Test results
Complete run, one folder at a time, PHP 8.3.6, SQLite in memory, `APP_BASE_PATH` set to this checkout (see "Running the tests here"):

| | tests | passed | failed | errors | skipped |
|---|---|---|---|---|---|
| Account | 83 | 83 | 0 | 0 | 0 |
| Admin | 812 | 812 | 0 | 0 | 0 |
| Api | 27 | 27 | 0 | 0 | 0 |
| Auth | 87 | 87 | 0 | 0 | 0 |
| Chat | 48 | 48 | 0 | 0 | 0 |
| Customer | 60 | 60 | 0 | 0 | 0 |
| CustomerApp | 332 | 332 | 0 | 0 | 0 |
| Database | 13 | 13 | 0 | 0 | 0 |
| Models | 7 | 7 | 0 | 0 | 0 |
| Notifications | 76 | 76 | 0 | 0 | 0 |
| Payments | 160 | 160 | 0 | 0 | 0 |
| Performance | 5 | 5 | 0 | 0 | 0 |
| Profile | 6 | 6 | 0 | 0 | 0 |
| Provider | 303 | 303 | 0 | 0 | 0 |
| ProviderApp | 480 | 480 | 0 | 0 | 0 |
| Public | 37 | 37 | 0 | 0 | 0 |
| Security | 26 | 26 | 0 | 0 | 0 |
| Wallet | 69 | 69 | 0 | 0 | 0 |
| Feature (root files) | 69 | 69 | 0 | 0 | 0 |
| Unit | 100 | 100 | 0 | 0 | 0 |
| Seeders (20 of 22 files completed) | 222 | 213 | 9 | 0 | 0 |
| **Total run** | **3022** | **3013** | **9** | **0** | **0** |

### Failing before and after (not caused by these phases, not touched)
These fail identically on untouched `fbc1176` (checked in a separate worktree) and concern the demo-data seeders, which these phases do not change:
- `ActivityReviewsDemoSeederTest` 1 of 16, `ProviderDemoReviewSeederTest` 5 of 7, `ProviderWithdrawalsDemoSeederTest` 1 of 16, `SeederDeterminismTest` 2 of 5.

**Not run to completion:** `ProviderAnalyticsDemoSeederTest` (33 tests, still running after 25 minutes) and `ProviderMonthlyReservationSeederTest` (31 tests, not finished in 4 minutes), both heavy demo-data seeding on SQLite in this sandbox. They are **unverified**, not passed. They exercise seeders these phases do not touch. Skipped tests: none.

The Admin, Unit, Chat and Notifications folders were re-run after the last change; the other folders were run in the full pass just before the final small edits (stale `ActivityModerationTest` tests removed, `.env.example` line, Bulk seeders), which can only affect Admin, Unit and Seeders.

### Dead code left in place (report, no change made)
`LiveActivityContentGuard`, `GuardsLiveActivityContent`, `ActivityModerationService` and the `ActivitySentBackToReview` event/notification/listener are no longer used by any route or controller (the approval and re-review flow was retired). Removing them is a separate clean-up.

### Running the tests here
`vendor/` was a symlink to another checkout, so PHPUnit inferred the other checkout as the application base path and used **its** `database/`, `config/`, `routes/` and `lang/`. With `APP_BASE_PATH=/path/to/this/checkout` it uses this one. In a normal install this does not apply. Earlier numbers quoted in the first review came from the mixed setup.

### Applying
`git am` the patches in `patches/` in order, or `git merge` the last branch. Then: `php artisan migrate` (two migrations: payment-method defaults, devices.account), set `FCM_DRIVER=http` and `FCM_CREDENTIALS` when Firebase is ready, run a queue worker, and run the "Dependency security" workflow once.
