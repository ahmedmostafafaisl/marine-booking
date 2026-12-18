<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The platform's fees that the dashboard can change. The customer service fee percent is stored in `site_settings` (key `fees.customer_service_fee_percent`);
 * while nothing is stored, the value of `CUSTOMER_SERVICE_FEE_PERCENT` (config `customer_app.service_fee_percent`) is used, so a fresh install behaves as before.
 *
 * It is NOT part of config/site_settings.php on purpose: that file lists the website's public content, and every group of it is published by the public settings API.
 */
class PlatformFees
{
    public const SERVICE_FEE_KEY = 'fees.customer_service_fee_percent';

    private const CACHE = 'platform_fees.service_fee_percent';

    /** The percent of the activity price (before any coupon) a customer pays as the service fee. */
    public function serviceFeePercent(): float
    {
        $stored = Cache::rememberForever(self::CACHE, fn () => SiteSetting::query()->where('key', self::SERVICE_FEE_KEY)->value('value') ?? '');

        return $stored === '' ? (float) config('customer_app.service_fee_percent') : (float) $stored;
    }

    /** What the dashboard stored (null when nothing is, and the .env / config value is in use). */
    public function storedServiceFeePercent(): ?string
    {
        $value = SiteSetting::query()->where('key', self::SERVICE_FEE_KEY)->value('value');

        return $value === null || $value === '' ? null : $value;
    }

    /** Saves the percent; null removes it, which goes back to the .env / config value. Takes effect on the next summary and booking. */
    public function saveServiceFeePercent(?string $percent): void
    {
        if ($percent === null || $percent === '') {
            SiteSetting::query()->where('key', self::SERVICE_FEE_KEY)->delete();
        } else {
            SiteSetting::query()->updateOrCreate(['key' => self::SERVICE_FEE_KEY], ['value' => $percent]);
        }

        Cache::forget(self::CACHE);
    }
}
