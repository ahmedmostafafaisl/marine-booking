<?php

namespace Tests\Feature\Chat;

use App\Models\Device;
use App\Models\User;
use App\Services\Fcm\FcmAccessToken;
use App\Services\Fcm\HttpFcmGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * The real Firebase gateway against a FAKE of Google's two HTTPS endpoints (the token exchange and FCM's send). They prove the request is built the way Google documents
 * (a service-account JWT signed RS256, a Bearer token, the v1 URL and body) and how answers are handled. They do NOT prove that a real Firebase project accepts it:
 * that needs one push to a real device from staging.
 */
class FcmGatewayTest extends TestCase
{
    use RefreshDatabase;

    private $key;

    private string $privatePem;

    private string $publicPem;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($this->key, $pem);
        $this->privatePem = $pem;
        $this->publicPem = openssl_pkey_get_details($this->key)['key'];
    }

    private function config(array $over = []): array
    {
        $json = json_encode(['type' => 'service_account', 'project_id' => 'marine-test', 'client_email' => 'push@marine-test.iam.gserviceaccount.com', 'private_key' => $this->privatePem, 'token_uri' => 'https://oauth2.googleapis.com/token']);

        return $over + ['driver' => 'http', 'project_id' => null, 'credentials' => null, 'credentials_json' => $json, 'access_token' => null];
    }

    private function gateway(array $over = []): HttpFcmGateway
    {
        $config = $this->config($over);

        return new HttpFcmGateway($config, new FcmAccessToken($config));
    }

    public function test_it_signs_a_service_account_request_and_sends_with_the_token_it_gets(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fresh', 'expires_in' => 3600]), 'fcm.googleapis.com/*' => Http::response(['name' => 'projects/marine-test/messages/1'])]);

        $this->assertTrue($this->gateway()->send('device-1', 'Ahmed', 'Hello', ['conversation_id' => 7]));

        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'oauth2.googleapis.com')) {
                return false;
            }
            parse_str($r->body(), $form);
            [$h, $c, $s] = explode('.', $form['assertion']);
            $dec = fn ($v) => base64_decode(strtr($v, '-_', '+/'));
            $claims = json_decode($dec($c), true);

            return $form['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && json_decode($dec($h), true) === ['alg' => 'RS256', 'typ' => 'JWT']
                && openssl_verify("$h.$c", $dec($s), $this->publicPem, OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === 'push@marine-test.iam.gserviceaccount.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && $claims['aud'] === 'https://oauth2.googleapis.com/token'
                && $claims['exp'] - $claims['iat'] === 3600;
        });
        Http::assertSent(fn (Request $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/marine-test/messages:send'
            && $r->hasHeader('Authorization', 'Bearer ya29.fresh')
            && $r['message'] === ['token' => 'device-1', 'notification' => ['title' => 'Ahmed', 'body' => 'Hello'], 'data' => ['conversation_id' => '7']]);
    }

    public function test_the_access_token_is_reused_until_it_runs_out(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.once', 'expires_in' => 3600]), 'fcm.googleapis.com/*' => Http::response([])]);
        $gateway = $this->gateway();

        $gateway->send('a', 't', 'b');
        $gateway->send('b', 't', 'b');
        $gateway->send('c', 't', 'b');

        Http::assertSentCount(4);
    }

    public function test_a_401_renews_the_token_once_and_tries_again(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::sequence()->push(['access_token' => 'ya29.old'])->push(['access_token' => 'ya29.new']),
            'fcm.googleapis.com/*' => Http::sequence()->push(['error' => ['status' => 'UNAUTHENTICATED']], 401)->push([]),
        ]);

        $this->assertTrue($this->gateway()->send('device-1', 't', 'b'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com') && $r->hasHeader('Authorization', 'Bearer ya29.new'));
    }

    public function test_a_token_firebase_says_is_gone_is_deleted(): void
    {
        $user = User::factory()->create();
        $user->devices()->create(['fcm_token' => 'dead-token', 'platform' => 'android']);
        $user->devices()->create(['fcm_token' => 'live-token', 'platform' => 'android']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'x']), 'fcm.googleapis.com/*' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)]);

        $this->assertFalse($this->gateway()->send('dead-token', 't', 'b'));

        $this->assertSame(['live-token'], Device::pluck('fcm_token')->all());
    }

    public function test_another_failure_keeps_the_device_and_says_it_did_not_send(): void
    {
        $user = User::factory()->create();
        $user->devices()->create(['fcm_token' => 'tok', 'platform' => 'ios']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'x']), 'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503)]);

        $this->assertFalse($this->gateway()->send('tok', 't', 'b'));
        $this->assertSame(1, Device::count());
    }

    public function test_google_refusing_the_token_exchange_is_a_failure_not_a_crash(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->assertFalse($this->gateway()->send('tok', 't', 'b'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com'));
    }

    public function test_a_static_access_token_still_works_without_a_key(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response([])]);

        $this->assertTrue($this->gateway(['credentials_json' => null, 'project_id' => 'p1', 'access_token' => 'static-token'])->send('tok', 't', 'b'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/p1/messages:send' && $r->hasHeader('Authorization', 'Bearer static-token'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'oauth2'));
    }

    public function test_a_broken_key_is_reported_clearly(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('client_email and private_key');

        (new FcmAccessToken(['credentials_json' => '{"nope":1}']))->get();
    }

    public function test_a_missing_key_file_is_reported_clearly(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FCM_CREDENTIALS');

        (new FcmAccessToken(['credentials' => '/nowhere/firebase.json']))->get();
    }

    public function test_the_key_file_is_read_from_its_path(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($path, $this->config()['credentials_json']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.file']), 'fcm.googleapis.com/*' => Http::response([])]);

        $this->assertTrue($this->gateway(['credentials_json' => null, 'credentials' => $path])->send('tok', 't', 'b'));
        unlink($path);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/projects/marine-test/') && $r->hasHeader('Authorization', 'Bearer ya29.file'));
    }
}
