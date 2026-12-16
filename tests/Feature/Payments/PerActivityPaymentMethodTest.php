<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsOnlinePayments;
use Tests\Support\FakeTabby;
use Tests\Support\FakeTamara;
use Tests\TestCase;

/**
 * Tabby and Tamara are accepted only where the provider turned them on for THAT activity, on every way a payment can start (a new booking, `POST /bookings/{id}/pay`,
 * the older `POST /customer/reservations/{id}/payments`). A refusal happens before anything is stored or sent: no reservation, no payment row, no call to the gateway.
 *
 * These use the fakes of the gateways' HTTP APIs; they prove the refusal, not that the real Tabby or Tamara sandbox accepts a payment.
 */
class PerActivityPaymentMethodTest extends TestCase
{
    use BuildsOnlinePayments;
    use RefreshDatabase;

    private FakeTabby $tabby;

    private FakeTamara $tamara;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOnline();
        $this->a['activity']->update(['allows_tabby' => false, 'allows_tamara' => false]);
        $this->enableTabby();
        $this->enableTamara();
        $this->tabby = FakeTabby::install();
        $this->tamara = FakeTamara::install();
    }

    protected function tearDown(): void
    {
        $this->tearDownOnline();

        parent::tearDown();
    }

    private function assertNothingStoredOrSent(): void
    {
        $this->assertSame([0, 0], [Reservation::count(), Payment::count()]);
        $this->assertNothingSentToGateways();
    }

    private function assertNothingSentToGateways(): void
    {
        $this->assertSame([], $this->tabby->calls, 'Tabby was not called');
        $this->assertSame([], $this->tamara->calls, 'Tamara was not called');
    }

    public function test_a_new_activity_accepts_neither_method_by_default(): void
    {
        $fresh = $this->approvedProvider()['activity'];
        $row = \App\Models\Activity::create(['provider_id' => $fresh->provider_id, 'category_id' => $fresh->category_id, 'title' => 'Fresh one', 'slug' => 'fresh-one-' . uniqid()]);

        $this->assertSame([false, false], [$row->fresh()->allows_tabby, $row->fresh()->allows_tamara]);
    }

    public function test_a_booking_with_a_method_that_is_off_is_refused_and_leaves_nothing_behind(): void
    {
        foreach (['tabby', 'tamara'] as $method) {
            $this->bookWith($method)->assertStatus(422)->assertJsonValidationErrors('payment_method');
        }

        $this->assertNothingStoredOrSent();
    }

    public function test_the_method_that_is_on_is_accepted_and_the_other_still_refused(): void
    {
        $this->a['activity']->update(['allows_tabby' => true]);

        $this->bookWith('tamara')->assertStatus(422);
        $this->assertNothingStoredOrSent();

        $this->bookWith('tabby')->assertSuccessful();
        $this->assertSame(1, Payment::where('gateway', 'tabby')->count());
        $this->assertSame([], $this->tamara->calls);
    }

    public function test_paying_an_existing_booking_with_a_method_that_is_off_is_refused_before_the_gateway(): void
    {
        $this->bookWith('card', 2, ['simulate' => 'async'])->assertSuccessful();
        $reservation = $this->reservation();
        $payments = Payment::count();

        foreach (['tabby', 'tamara'] as $method) {
            $this->pay($reservation, $method)->assertStatus(422)->assertJsonValidationErrors('payment_method');
        }

        $this->assertSame($payments, Payment::count(), 'no payment row was made');
        $this->assertNothingSentToGateways();
    }

    public function test_the_older_payment_endpoint_refuses_it_too(): void
    {
        $this->bookWith('card', 2, ['simulate' => 'async'])->assertSuccessful();
        $reservation = $this->reservation();
        $payments = Payment::count();

        foreach (['tabby', 'tamara'] as $method) {
            $this->payAgain($reservation, $method)->assertStatus(422);
        }

        $this->assertSame($payments, Payment::count());
        $this->assertNothingSentToGateways();
    }

    public function test_it_is_refused_even_where_an_unready_gateway_is_served_by_the_mock(): void
    {
        // Outside production a gateway that is switched off falls back to the mock: that must not turn the provider's choice into a suggestion.
        $this->enableTabby(['enabled' => false]);
        $this->enableTamara(['enabled' => false]);
        $this->bookWith('card', 2, ['simulate' => 'async'])->assertSuccessful();
        $reservation = $this->reservation();
        $payments = Payment::count();

        foreach (['tabby', 'tamara'] as $method) {
            $this->payAgain($reservation, $method)->assertStatus(422);
            $this->pay($reservation, $method)->assertStatus(422);
        }

        $this->assertSame($payments, Payment::count());
        $this->assertSame('pending', $reservation->fresh()->status->value);
    }

    public function test_turning_the_method_off_after_a_checkout_started_stops_that_checkout_being_handed_out_again(): void
    {
        $this->a['activity']->update(['allows_tabby' => true]);
        $this->bookWith('tabby')->assertSuccessful();
        $reservation = $this->reservation();
        $calls = count($this->tabby->calls);

        $this->a['activity']->update(['allows_tabby' => false]);

        $this->pay($reservation, 'tabby')->assertStatus(422);
        $this->assertSame($calls, count($this->tabby->calls), 'nothing more was sent to Tabby');
    }

    private function pay(Reservation $reservation, string $method)
    {
        return $this->ca($this->token, 'POST', "/bookings/{$reservation->id}/pay", ['payment_method' => $method]);
    }
}
