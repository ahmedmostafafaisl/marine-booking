<?php

namespace Tests\Feature\ProviderApp;

use App\Models\Customer;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/** DELETE /provider/account: the provider closes their own account. Refused while there is a booking to honour or money in the wallet. */
class ProviderAccountClosureApiTest extends TestCase
{
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private array $a;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->approvedProvider();
    }

    private function close(array $body = ['confirm' => true], ?string $token = null)
    {
        return $this->hit($token ?? $this->a['token'], 'DELETE', '/api/v1/provider/account', $body);
    }

    public function test_it_has_to_be_confirmed(): void
    {
        $this->close([])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->close(['confirm' => false])->assertStatus(422);
        $this->assertNotNull(Provider::find($this->a['provider']->id));
    }

    public function test_it_needs_a_provider_token(): void
    {
        $this->deleteJson('/api/v1/provider/account', ['confirm' => true])->assertUnauthorized();
    }

    public function test_closing_deactivates_the_activities_and_removes_the_bank_account_and_the_sign_ins(): void
    {
        $this->a['provider']->update(['bank_account' => ['account_holder_name' => 'X', 'bank_name' => 'Y', 'iban' => 'SA0380000000608010167519'], 'contact_phone' => '+966500000000']);

        $this->close(['confirm' => true, 'reason' => 'Closing the business'])->assertOk()->assertJsonPath('message', 'Your provider account has been closed.');

        $this->assertNull(Provider::find($this->a['provider']->id), 'The provider is gone from every query');
        $closed = Provider::withTrashed()->find($this->a['provider']->id);
        $this->assertNotNull($closed->deleted_at);
        $this->assertNull($closed->bank_account);
        $this->assertNull($closed->contact_phone);
        $this->assertSame('inactive', $this->a['activity']->fresh()->status->value ?? $this->a['activity']->fresh()->status);
        $this->assertSame(0, $this->a['user']->tokens()->count());
        $this->hit($this->a['token'], 'GET', '/api/v1/provider/dashboard')->assertUnauthorized();
    }

    public function test_a_person_who_is_only_a_provider_is_closed_whole_and_the_phone_is_released(): void
    {
        $phone = $this->a['user']->phone;

        $this->close()->assertOk();

        $this->assertNull(User::where('phone', $phone)->first(), 'The phone can sign up again');
        $this->assertSame('inactive', User::withTrashed()->find($this->a['user']->id)->status);
    }

    public function test_a_person_who_is_also_a_customer_stays_a_customer(): void
    {
        Customer::create(['user_id' => $this->a['user']->id]);
        $customerToken = $this->a['user']->createToken('customer-auth', ['customer'])->plainTextToken;

        $this->close()->assertOk();

        $this->assertNull($this->a['user']->fresh()->provider);
        $this->assertSame('active', $this->a['user']->fresh()->status);
        $this->assertSame(1, $this->a['user']->tokens()->count(), 'Only the provider sign-in went');
        $this->assertNotNull($customerToken);
    }

    public function test_a_booking_still_to_come_stops_it_and_nothing_changes(): void
    {
        [, $customer] = $this->makeCustomer();
        $this->makeBooking($this->a, $customer, now()->addDays(5)->toDateString(), 'confirmed');

        $this->close()->assertStatus(409)->assertJsonPath('code', 'ACCOUNT_HAS_ACTIVE_BOOKINGS');

        $this->assertNotNull(Provider::find($this->a['provider']->id));
        $this->assertSame('published', $this->a['activity']->fresh()->status->value ?? $this->a['activity']->fresh()->status);
        $this->assertSame(1, $this->a['user']->tokens()->count());
    }

    public function test_money_in_the_wallet_stops_it(): void
    {
        \App\Models\WalletEntry::create(['provider_id' => $this->a['provider']->id, 'type' => 'adjustment', 'amount' => 500, 'currency' => 'SAR', 'description' => 'Test', 'reference' => 'test-'.uniqid()]);

        $this->close()->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
        $this->assertNotNull(Provider::find($this->a['provider']->id));
    }

    public function test_an_unapproved_applicant_can_close_too(): void
    {
        $b = $this->unapprovedProvider();

        $this->close(['confirm' => true], $b['token'])->assertOk();

        $this->assertNull(Provider::find($b['provider']->id));
    }

    public function test_the_same_person_can_apply_again_after_a_customer_account_remains(): void
    {
        Customer::create(['user_id' => $this->a['user']->id]);
        $this->close()->assertOk();

        // A second provider row for the same user is allowed once the first is closed.
        $again = Provider::create(['user_id' => $this->a['user']->id, 'business_name' => 'Second try', 'slug' => 'second-try']);

        $this->assertNotNull($again->id);
        $this->assertSame($again->id, $this->a['user']->fresh()->provider->id);
    }
}
