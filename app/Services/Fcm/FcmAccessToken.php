<?php

namespace App\Services\Fcm;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The OAuth2 access token FCM's HTTP v1 API asks for, made the way Google documents for a service account: a JWT signed (RS256) with the account's private key is exchanged at the
 * account's token URI for an access token that lives about an hour. It is kept in the cache until shortly before it ends, so a push does not make a second request to Google.
 *
 * The service-account key is a file on the server (FCM_CREDENTIALS = its path, outside the repository; or the JSON itself in FCM_CREDENTIALS_JSON). A static `access_token` in the config
 * (the old way) still works and is used when no key is configured.
 */
class FcmAccessToken
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const CACHE_KEY = 'fcm:access-token';

    /** @param  array<string, mixed>  $config  config('services.fcm') */
    public function __construct(private readonly array $config) {}

    /** The service account's project, when the key says so and FCM_PROJECT_ID does not. */
    public function projectId(): ?string
    {
        return ($this->config['project_id'] ?? null) ?: ($this->credentials()['project_id'] ?? null);
    }

    public function get(): string
    {
        if ($this->credentials() === null) {
            return (string) ($this->config['access_token'] ?? '');
        }

        return Cache::remember(self::CACHE_KEY.':'.md5((string) ($this->credentials()['client_email'] ?? '')), now()->addSeconds($this->lifetime() - 120), fn () => $this->fetch());
    }

    /** After a 401: the cached token is no good (revoked, clock drift), so the next get() asks Google again. */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY.':'.md5((string) ($this->credentials()['client_email'] ?? '')));
    }

    private function lifetime(): int
    {
        return 3600;
    }

    /** @return array<string, mixed>|null */
    private function credentials(): ?array
    {
        $raw = $this->config['credentials_json'] ?? null;

        if (! $raw && ($path = $this->config['credentials'] ?? null)) {
            if (! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException("FCM_CREDENTIALS points to a file that is not there or not readable: {$path}");
            }
            $raw = file_get_contents($path);
        }

        if (! $raw) {
            return null;
        }

        $json = json_decode((string) $raw, true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new RuntimeException('The FCM service-account key is not valid JSON with client_email and private_key.');
        }

        return $json;
    }

    private function fetch(): string
    {
        $c = $this->credentials();
        $uri = $c['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();

        $response = Http::asForm()->timeout(10)->post($uri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->jwt(['iss' => $c['client_email'], 'scope' => self::SCOPE, 'aud' => $uri, 'iat' => $now, 'exp' => $now + $this->lifetime()], $c['private_key']),
        ]);

        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('Google did not give an access token for FCM (HTTP '.$response->status().').');
        }

        return (string) $response->json('access_token');
    }

    /** @param  array<string, mixed>  $claims */
    private function jwt(array $claims, string $privateKey): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims));

        if (! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The FCM service-account private key could not sign the request.');
        }

        return $input.'.'.$b64($signature);
    }
}
