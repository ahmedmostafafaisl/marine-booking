<?php

namespace App\Http\Controllers\Api\Shared;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Device\RegisterDeviceRequest;
use App\Http\Requests\Device\UpdateDeviceRequest;
use App\Http\Resources\Device\DeviceResource;
use App\Services\DeviceRegistry;
use Illuminate\Http\Request;

/**
 * Shared across customer/provider/admin route groups — device
 * registration logic is identical regardless of guard (auth:sanctum for
 * customer/provider, auth:web for admin), it only needs $request->user().
 * Registering FCM/APNs push tokens for admins is exactly as valid as for
 * customers/providers: routing works uniformly because devices.user_id
 * points at the shared users table for all three roles alike.
 */
class DeviceController extends BaseApiController
{
    public function __construct(protected DeviceRegistry $devices) {}

    /** The signed-in user's own devices (of the account they are signed into). */
    public function index(Request $request)
    {
        return $this->success(DeviceResource::collection($this->devices->query($request->user())->latest('last_seen_at')->latest('id')->get()));
    }

    public function store(RegisterDeviceRequest $request)
    {
        $this->devices->register($request->user(), $request->input('fcm_token'), $request->input('platform'));

        return $this->success(null, 'Device registered successfully.');
    }

    /** New token (FCM rotates them) and/or platform of one of the user's devices, found by its current token. */
    public function update(UpdateDeviceRequest $request, string $fcmToken)
    {
        $device = $this->devices->update($request->user(), $fcmToken, $request->only(['fcm_token', 'platform']));

        abort_if(! $device, 404, 'Device not found.');

        return $this->success(new DeviceResource($device), 'Device updated successfully.');
    }

    public function destroy(Request $request, string $fcmToken)
    {
        $this->devices->remove($request->user(), $fcmToken);

        return $this->noContent('Device unregistered successfully.');
    }
}
