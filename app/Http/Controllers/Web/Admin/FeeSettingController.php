<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\PlatformFees;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The fees the customer pays on top of the price, edited from the dashboard (Settings > Fees). Same permissions as the website settings. */
class FeeSettingController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PlatformFees $fees) {}

    public function edit(): View
    {
        $this->authorize('view', SiteSetting::class);

        return view('admin.settings.fees', [
            'groups' => array_keys((array) config('site_settings.groups')),
            'stored' => $this->fees->storedServiceFeePercent(),
            'current' => $this->fees->serviceFeePercent(),
            'envValue' => (float) config('customer_app.service_fee_percent'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('update', SiteSetting::class);

        // 0 to 100 with up to four decimals (0.01 is one hundredth of a percent). Empty = back to the .env value.
        $data = $request->validate([
            'customer_service_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,4})?$/'],
        ]);

        $value = $data['customer_service_fee_percent'] ?? null;
        $this->fees->saveServiceFeePercent($value === null ? null : (string) $value);

        return redirect()->route('admin.fees.edit')->with('status', __('admin.settings.saved'));
    }
}
