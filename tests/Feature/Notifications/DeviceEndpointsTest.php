<?php

namespace Tests\Feature\Notifications;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/** Push devices (FCM tokens): register, list, update (token rotation) and remove, for the customer app, and the shared customer / provider APIs. */
class DeviceEndpointsTest extends TestCase
{
    use BuildsCustomerAppScenarios;
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private function shared(string $token, string $method, string $path, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token])->json($method, '/api/v1'.$path, $data);
    }

    private function note($user, string $body, bool $read = false)
    {
        return $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'App\Notifications\Reservations\ReservationConfirmedNotification', 'data' => ['type' => 'reservation.confirmed', 'message' => $body], 'read_at' => $read ? now() : null]);
    }

    // --- Customer app -----------------------------------------------------------------------------------------------

    public function test_customer_app_register_list_update_and_remove_a_device(): void
    {
        [$user, , $token] = $this->signedInCustomer();

        $r = $this->ca($token, 'POST', '/devices', ['fcm_token' => 'tok-1', 'platform' => 'android'])->assertCreated();
        $this->assertSame(['id', 'fcm_token', 'platform', 'account', 'last_seen_at', 'created_at'], array_keys($r->json('data')));
        $this->assertSame(['tok-1', 'android', 'customer'], [$r->json('data.fcm_token'), $r->json('data.platform'), $r->json('data.account')]);

        // Safe to repeat: still one row.
        $this->ca($token, 'POST', '/devices', ['fcm_token' => 'tok-1', 'platform' => 'ios'])->assertCreated();
        $this->assertSame(1, $user->devices()->count());

        $this->assertSame(['tok-1'], $this->ca($token, 'GET', '/devices')->assertOk()->json('data.*.fcm_token'));

        // Firebase rotated the token.
        $u = $this->ca($token, 'PUT', '/devices/tok-1', ['fcm_token' => 'tok-2'])->assertOk();
        $this->assertSame(['tok-2', 'ios'], [$u->json('data.fcm_token'), $u->json('data.platform')]);
        $this->ca($token, 'PATCH', '/devices/tok-2', ['platform' => 'web'])->assertOk()->assertJsonPath('data.platform', 'web');
        $this->assertSame(['tok-2'], $user->devices()->pluck('fcm_token')->all());

        $this->ca($token, 'DELETE', '/devices/tok-2')->assertOk();
        $this->assertSame(0, $user->devices()->count());
    }

    public function test_customer_app_update_needs_something_to_change_a_real_platform_and_a_device_of_your_own(): void
    {
        [, , $token] = $this->signedInCustomer();
        [$other, , $otherToken] = $this->signedInCustomer();
        $this->ca($otherToken, 'POST', '/devices', ['fcm_token' => 'theirs', 'platform' => 'ios'])->assertCreated();
        $this->ca($token, 'POST', '/devices', ['fcm_token' => 'mine', 'platform' => 'ios'])->assertCreated();

        $this->ca($token, 'PUT', '/devices/mine', [])->assertStatus(422);
        $this->ca($token, 'PUT', '/devices/mine', ['platform' => 'symbian'])->assertStatus(422);
        $this->ca($token, 'PUT', '/devices/theirs', ['platform' => 'web'])->assertNotFound();
        $this->ca($token, 'PUT', '/devices/nothing', ['platform' => 'web'])->assertNotFound();
        $this->ca($token, 'DELETE', '/devices/theirs')->assertOk();

        $this->assertSame(['theirs', 'ios'], [$other->devices()->value('fcm_token'), $other->devices()->value('platform')], 'Untouched');
    }

    public function test_a_rotated_token_that_already_exists_is_merged_into_one_row_and_a_token_has_one_owner(): void
    {
        [$user, , $token] = $this->signedInCustomer();
        [$other, , $otherToken] = $this->signedInCustomer();
        $this->ca($token, 'POST', '/devices', ['fcm_token' => 'old', 'platform' => 'ios']);
        $this->ca($token, 'POST', '/devices', ['fcm_token' => 'new', 'platform' => 'ios']);
        $this->ca($otherToken, 'POST', '/devices', ['fcm_token' => 'taken', 'platform' => 'ios']);

        $this->ca($token, 'PUT', '/devices/old', ['fcm_token' => 'new'])->assertOk();
        $this->assertSame(['new'], $user->devices()->pluck('fcm_token')->all());

        $this->ca($token, 'PUT', '/devices/new', ['fcm_token' => 'taken'])->assertOk();
        $this->assertSame(['taken'], $user->devices()->pluck('fcm_token')->all());
        $this->assertSame(0, $other->devices()->count(), 'The token now belongs to the user who sent it');
    }

    public function test_customer_app_devices_need_a_customer_sign_in_and_only_show_the_customer_account(): void
    {
        [$user, , $token] = $this->signedInCustomer();
        $this->ca(null, 'GET', '/devices')->assertUnauthorized();
        $this->ca(null, 'POST', '/devices', ['fcm_token' => 'x', 'platform' => 'ios'])->assertUnauthorized();
        $this->ca($token, 'POST', '/devices', ['platform' => 'ios'])->assertStatus(422);

        $user->devices()->create(['fcm_token' => 'provider-app', 'platform' => 'ios', 'account' => 'provider']);
        $this->ca($token, 'POST', '/devices', ['fcm_token' => 'customer-app', 'platform' => 'ios']);

        $this->assertSame(['customer-app'], $this->ca($token, 'GET', '/devices')->json('data.*.fcm_token'));
    }

    public function test_customer_app_unread_count_and_the_feed_actions(): void
    {
        [$user, , $token] = $this->signedInCustomer();
        $a = $this->note($user, 'A');
        $this->note($user, 'B');
        $this->note($user, 'C', true);

        $this->assertSame(2, $this->ca($token, 'GET', '/notifications/unread-count')->assertOk()->json('data.count'));
        $this->ca($token, 'POST', "/notifications/{$a->id}/read")->assertOk();
        $this->assertSame(1, $this->ca($token, 'GET', '/notifications/unread-count')->json('data.count'));
        $this->ca($token, 'POST', '/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->ca($token, 'GET', '/notifications/unread-count')->json('data.count'));
        $this->ca(null, 'GET', '/notifications/unread-count')->assertUnauthorized();
    }

    // --- Shared customer / provider APIs ----------------------------------------------------------------------------

    public function test_the_customer_api_lists_and_updates_its_devices(): void
    {
        [$user, , $token] = $this->signedInCustomer();
        $this->shared($token, 'POST', '/customer/devices', ['fcm_token' => 'c1', 'platform' => 'android'])->assertOk();

        $this->shared($token, 'GET', '/customer/devices')->assertOk()->assertJsonPath('data.0.fcm_token', 'c1')->assertJsonPath('data.0.account', 'customer');
        $this->shared($token, 'PUT', '/customer/devices/c1', ['fcm_token' => 'c2', 'platform' => 'ios'])->assertOk()->assertJsonPath('data.fcm_token', 'c2');
        $this->shared($token, 'PUT', '/customer/devices/c1', ['platform' => 'ios'])->assertNotFound();
        $this->shared($token, 'PUT', '/customer/devices/c2', [])->assertStatus(422);
        $this->assertSame(['c2', 'ios'], [$user->devices()->value('fcm_token'), $user->devices()->value('platform')]);
    }

    public function test_the_provider_api_lists_and_updates_its_devices_and_sees_only_its_own(): void
    {
        $a = $this->approvedProvider();
        $b = $this->approvedProvider();
        $this->shared($a['token'], 'POST', '/provider/devices', ['fcm_token' => 'p1', 'platform' => 'android'])->assertOk();
        $this->shared($b['token'], 'POST', '/provider/devices', ['fcm_token' => 'p2', 'platform' => 'ios'])->assertOk();

        $this->assertSame(['p1'], $this->shared($a['token'], 'GET', '/provider/devices')->assertOk()->json('data.*.fcm_token'));
        $this->shared($a['token'], 'PATCH', '/provider/devices/p1', ['fcm_token' => 'p3'])->assertOk();
        $this->shared($a['token'], 'PUT', '/provider/devices/p2', ['platform' => 'web'])->assertNotFound();
        $this->assertSame('ios', Device::where('fcm_token', 'p2')->value('platform'));
    }

    public function test_the_shared_notification_feed_is_paged_and_can_be_marked_read_one_or_all(): void
    {
        [$user, , $token] = $this->signedInCustomer();
        $first = $this->note($user, 'one');
        foreach (range(1, 4) as $i) {
            $this->note($user, "n{$i}");
        }

        $page = $this->shared($token, 'GET', '/customer/notifications?per_page=2')->assertOk();
        $this->assertCount(2, $page->json('data'));
        $this->assertSame(5, $this->shared($token, 'GET', '/customer/notifications/unread-count')->json('data.count'));
        $this->shared($token, 'POST', "/customer/notifications/{$first->id}/read")->assertOk();
        $this->assertSame(4, $this->shared($token, 'GET', '/customer/notifications/unread-count')->json('data.count'));
        $this->shared($token, 'POST', '/customer/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->shared($token, 'GET', '/customer/notifications/unread-count')->json('data.count'));
    }
}
