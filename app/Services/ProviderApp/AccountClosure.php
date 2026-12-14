<?php

namespace App\Services\ProviderApp;

use App\Exceptions\ProviderApiException;
use App\Models\Provider;
use App\Models\Withdrawal;
use App\Repositories\Contracts\ActivityRepositoryInterface;
use App\Repositories\Contracts\ReservationRepositoryInterface;
use App\Services\Wallet\LedgerService;
use App\Support\ProviderApi\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A provider closes (deletes) their own provider account. It is refused while the provider still has bookings to honour (a confirmed one, or one waiting to be paid), a withdrawal
 * being processed, or money in the wallet (it must be withdrawn first). Otherwise the provider is closed, not erased, because bookings, payments, reviews and wallet entries refer to
 * it: their activities go inactive, their coupons stop, their bank account and contact details are removed, and every provider sign-in is revoked.
 *
 * If the same phone is also a customer, the person stays a customer (and can apply as a provider again). If it was only a provider, the whole account is closed the way a
 * customer account is: the phone is released and the person can register again with it later.
 */
class AccountClosure
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LedgerService $ledger,
        private readonly ActivityRepositoryInterface $activities,
    ) {}

    public function close(Provider $provider, ?string $reason = null): void
    {
        $user = $provider->user;

        // Trashed activities count too: a deleted listing must not hide a live booking.
        $activityIds = $provider->activities()->withTrashed()->pluck('id')->all();
        $live = $activityIds === [] ? 0 : $this->reservations->countLiveBookings($activityIds);
        if ($live > 0) {
            throw new ProviderApiException("You have {$live} booking(s) that are not finished. Cancel them or wait until they are completed first.", 409, ErrorCode::ACCOUNT_HAS_ACTIVE_BOOKINGS);
        }

        if (Withdrawal::where('provider_id', $provider->id)->whereIn('status', Withdrawal::RESERVING)->exists()) {
            throw new ProviderApiException('A withdrawal is still being processed. Wait until it is paid or rejected first.', 409, ErrorCode::CONFLICT);
        }

        $balances = $this->ledger->balances($provider);
        if ($balances['available'] > 0 || $balances['pending'] > 0) {
            throw new ProviderApiException('Your wallet still has money in it (available ' . number_format($balances['available'], 2) . ', pending ' . number_format($balances['pending'], 2) . ' ' . config('platform.currency') . '). Withdraw it first.', 409, ErrorCode::CONFLICT);
        }

        DB::transaction(function () use ($provider, $user, $reason) {
            $this->activities->deactivatePublishedForProvider($provider->id);
            $provider->coupons()->update(['is_active' => false]);

            if ($provider->logo) {
                Storage::disk('public')->delete($provider->logo);
            }

            $provider->forceFill(['bank_account' => null, 'contact_phone' => null, 'contact_email' => null, 'logo' => null])->save();
            $provider->delete();   // soft delete: never hard-delete what bookings and the ledger refer to

            // Provider sign-ins only: a person who is also a customer keeps that.
            $user->tokens()->get()->filter(fn($t) => $t->can('provider'))->each->delete();

            if (! $user->customer) {
                $user->forceFill(['name' => __('customer_app.deleted_customer'), 'email' => null, 'phone' => 'deleted:' . $user->uuid, 'avatar_path' => null, 'password' => Hash::make(Str::random(40)), 'status' => 'inactive'])->save();
                $user->tokens()->delete();
                $user->delete();
            }

            Log::info('Provider account closed', ['provider_id' => $provider->id, 'user_id' => $user->id, 'reason' => $reason]);
        });
    }
}
