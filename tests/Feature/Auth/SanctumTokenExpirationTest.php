<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * How long an app sign-in lasts (SANCTUM_TOKEN_EXPIRATION_MINUTES, empty = never, as before) and the cleanup of tokens that ran out (`sanctum:prune-expired`, scheduled daily).
 */
class SanctumTokenExpirationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/customer-app/profile';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function customerToken(): array
    {
        $user = User::factory()->create(['phone_verified_at' => now()]);
        $user->customer()->create(['preferred_language' => 'en']);
        $new = $user->createToken('app', ['customer']);

        return [$user, $new->plainTextToken, $new->accessToken];
    }

    private function statusFor(string $token): int
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])->getJson(self::ENDPOINT)->status();
    }

    public function test_without_a_setting_a_token_never_runs_out(): void
    {
        $this->assertNull(config('sanctum.expiration'), 'the shipped default is "never", so nobody is signed out by upgrading');
        [, $plain] = $this->customerToken();

        Carbon::setTestNow(now()->addYears(5));

        $this->assertSame(200, $this->statusFor($plain));
    }

    public function test_with_a_lifetime_the_token_works_until_it_ends_and_not_after(): void
    {
        config(['sanctum.expiration' => 60]);
        [, $plain] = $this->customerToken();

        Carbon::setTestNow(now()->addMinutes(59));
        $this->assertSame(200, $this->statusFor($plain));

        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame(401, $this->statusFor($plain), 'at 61 minutes the app must sign in again');
    }

    public function test_a_token_with_its_own_end_date_is_refused_after_it(): void
    {
        [, $plain, $token] = $this->customerToken();
        $token->forceFill(['expires_at' => now()->addHour()])->save();

        $this->assertSame(200, $this->statusFor($plain));

        Carbon::setTestNow(now()->addHours(2));
        $this->assertSame(401, $this->statusFor($plain));
    }

    public function test_a_new_sign_in_after_expiry_gets_a_working_token(): void
    {
        config(['sanctum.expiration' => 60]);
        [$user, $old] = $this->customerToken();
        Carbon::setTestNow(now()->addHours(3));
        $this->assertSame(401, $this->statusFor($old));

        $fresh = $user->createToken('app', ['customer'])->plainTextToken;

        $this->assertSame(200, $this->statusFor($fresh));
    }

    public function test_the_prune_command_removes_only_tokens_that_ran_out_more_than_the_given_hours_ago(): void
    {
        config(['sanctum.expiration' => 60]);
        $user = User::factory()->create();
        $make = function (string $name, array $times) use ($user) {
            $token = $user->createToken($name)->accessToken;
            $token->forceFill($times)->save();

            return $name;
        };

        $make('old-by-lifetime', ['created_at' => now()->subDays(2)]);          // ended 1 day 23 hours ago: goes
        $make('ended-recently', ['created_at' => now()->subHours(3)]);          // ended 2 hours ago: stays for now
        $make('current', ['created_at' => now()->subMinutes(5)]);
        $make('old-by-date', ['created_at' => now(), 'expires_at' => now()->subDays(3)]);
        $make('ended-by-date-recently', ['created_at' => now(), 'expires_at' => now()->subHour()]);

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();

        $this->assertEqualsCanonicalizing(['ended-recently', 'current', 'ended-by-date-recently'], PersonalAccessToken::pluck('name')->all());
    }

    public function test_pruning_runs_every_day(): void
    {
        Artisan::call('list');   // loads routes/console.php, where the schedule is
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");

        $this->assertStringContainsString('sanctum:prune-expired --hours=24', $commands);
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'sanctum:prune-expired'));
        $this->assertSame('0 0 * * *', $event->expression);
    }
}
