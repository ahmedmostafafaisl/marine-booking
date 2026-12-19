<?php

namespace App\Http\Controllers\Api\CustomerApp;

use App\Exceptions\ProviderApiException;
use App\Http\Requests\Device\RegisterDeviceRequest;
use App\Http\Requests\Device\UpdateDeviceRequest;
use App\Http\Resources\Device\DeviceResource;
use App\Services\DeviceRegistry;
use Illuminate\Http\Request;

/** The push devices (FCM tokens) of the signed-in customer's app, private to them. */
class DeviceController extends CustomerAppController
{
    public function __construct(private readonly DeviceRegistry $devices) {}

    public function index(Request $request)
    {
        $list = $this->devices->query($request->user())->latest('last_seen_at')->latest('id')->get();

        return $this->ok(DeviceResource::collection($list)->resolve($request));
    }

    /** Safe to repeat: the same token again just refreshes it. */
    public function store(RegisterDeviceRequest $request)
    {
        $device = $this->devices->register($request->user(), $request->input('fcm_token'), $request->input('platform'));

        return $this->created((new DeviceResource($device))->resolve($request), 'Device registered');
    }

    /** The new token (Firebase rotates them) and/or the platform, for the device found by its current token. */
    public function update(UpdateDeviceRequest $request, string $fcmToken)
    {
        $device = $this->devices->update($request->user(), $fcmToken, $request->only(['fcm_token', 'platform']))
            ?? throw ProviderApiException::notFound('Device not found.');

        return $this->ok((new DeviceResource($device))->resolve($request), 'Device updated');
    }

    public function destroy(Request $request, string $fcmToken)
    {
        $this->devices->remove($request->user(), $fcmToken);

        return $this->ok(null, 'Device removed');
    }
}
