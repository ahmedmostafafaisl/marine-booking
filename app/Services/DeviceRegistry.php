<?php

namespace App\Services;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The push devices (FCM tokens) of one user, shared by every API that registers them: provider, customer, admin and the customer app.
 *
 * A device belongs to the account the app signed in with (`customer` or `provider`; staff have neither), so a message for the customer account is not pushed
 * to the provider app of the same person. A token is held by one user at a time.
 */
class DeviceRegistry
{
    /** `customer`, `provider`, or null (staff): from the abilities of the token the request came with. */
    public function accountOf(User $user): ?string
    {
        $token = $user->currentAccessToken();

        return collect(['customer', 'provider'])->first(fn ($a) => $token && method_exists($token, 'can') && $token->can($a));
    }

    /** The user's devices of the account they are signed into (all of them for staff). */
    public function query(User $user): Builder
    {
        $account = $this->accountOf($user);

        // Rows saved before devices had an account (account null) still belong to whoever registered them.
        return $user->devices()->where(fn ($q) => $q->where('account', $account)->orWhereNull('account'))->getQuery();
    }

    public function register(User $user, string $fcmToken, string $platform): Device
    {
        // The same token on a DIFFERENT user (reinstall, or sign out and sign in as someone else on the phone): drop that row, or the old user keeps getting this device's pushes.
        Device::where('fcm_token', $fcmToken)->where('user_id', '!=', $user->id)->delete();

        return $user->devices()->updateOrCreate(
            ['fcm_token' => $fcmToken],
            ['platform' => $platform, 'account' => $this->accountOf($user), 'last_seen_at' => now()]
        );
    }

    /**
     * Changes one of the user's devices: its platform and/or its token (FCM rotates tokens). Null when the user has no such device.
     *
     * @param array{fcm_token?: string, platform?: string} $changes
     */
    public function update(User $user, string $currentToken, array $changes): ?Device
    {
        return DB::transaction(function () use ($user, $currentToken, $changes) {
            $device = $this->query($user)->where('fcm_token', $currentToken)->first();

            if (! $device) {
                return null;
            }

            $newToken = $changes['fcm_token'] ?? $currentToken;

            if ($newToken !== $currentToken) {
                // The new token may already be a row of this person's (the app registered it first) or of someone else's: one row per token.
                Device::where('fcm_token', $newToken)->where('id', '!=', $device->id)->delete();
                $device->fcm_token = $newToken;
            }

            if (isset($changes['platform'])) {
                $device->platform = $changes['platform'];
            }

            $device->last_seen_at = now();
            $device->save();

            return $device->refresh();
        });
    }

    public function remove(User $user, string $fcmToken): void
    {
        $user->devices()->where('fcm_token', $fcmToken)->delete();
    }
}
