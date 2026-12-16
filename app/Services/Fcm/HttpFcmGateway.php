<?php

namespace App\Services\Fcm;

use App\Contracts\Fcm\FcmGatewayInterface;
use App\Models\Device;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging, HTTP v1 API (POST https://fcm.googleapis.com/v1/projects/{project_id}/messages:send).
 *
 * The access token comes from FcmAccessToken: a service-account key exchanged for a token that is cached and renewed by itself. (A static `access_token` in the config still works
 * when no key is given.) A 401 renews the token once and tries again. A token FCM says is gone (UNREGISTERED: the app was removed or the token rotated) is deleted from `devices`,
 * so it is not tried again for ever.
 *
 * What is NOT proven by the tests: that Google accepts this against a real Firebase project. They use a fake of the two HTTPS endpoints. Send one push to a real device in a staging
 * project before relying on it.
 */
class HttpFcmGateway implements FcmGatewayInterface
{
    private FcmAccessToken $tokens;

    public function __construct(protected array $config, ?FcmAccessToken $tokens = null)
    {
        $this->tokens = $tokens ?? new FcmAccessToken($config);
    }

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        try {
            $response = $this->post($token, $title, $body, $data);

            if ($response->status() === 401) {
                $this->tokens->forget();
                $response = $this->post($token, $title, $body, $data);
            }

            if ($response->successful()) {
                return true;
            }

            if ($this->isGone($response)) {
                Device::where('fcm_token', $token)->delete();
            }

            Log::channel('stack')->warning('HttpFcmGateway: send failed', ['status' => $response->status(), 'body' => $response->body()]);

            return false;
        } catch (\Throwable $e) {
            Log::channel('stack')->error('HttpFcmGateway: exception during send', ['message' => $e->getMessage()]);

            return false;
        }
    }

    private function post(string $token, string $title, string $body, array $data): Response
    {
        $project = $this->tokens->projectId();

        return Http::withToken($this->tokens->get())->acceptJson()->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$project}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map('strval', $data),
                ],
            ]);
    }

    /** FCM's own words for a token that will never work again. */
    private function isGone(Response $response): bool
    {
        if ($response->status() === 404) {
            return true;
        }

        $codes = collect($response->json('error.details', []))->pluck('errorCode');

        return $codes->contains('UNREGISTERED');
    }
}
