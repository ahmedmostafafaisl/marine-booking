<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Account\SetDefaultAccountRequest;
use App\Http\Requests\Account\SwitchAccountRequest;
use App\Http\Resources\Auth\AuthResource;
use App\Http\Resources\Customer\CustomerResource;
use App\Http\Resources\Provider\ProviderResource;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\Request;

/**
 * The signed-in person's accounts (GET /account, PUT /account/default, POST /account/switch, POST /account/logout). Open to a customer token or an approved or
 * waiting provider token: one phone can hold a customer account and a provider account, a token is signed into exactly one of them.
 */
class AccountController extends BaseApiController
{
    public function __construct(protected AccountService $accounts) {}

    /** Who this is, which account the token is in, the default one, which can be switched to, and the profile of the account in use. */
    public function show(Request $request)
    {
        return $this->success($this->payload($request->user(), $this->accounts->currentAccount($request->user())), 'Account retrieved.');
    }

    public function setDefault(SetDefaultAccountRequest $request)
    {
        $user = $this->accounts->setDefault($request->user(), $request->validated('default_account'));

        // Choosing a default does not move the account the token is signed into.
        return $this->success($this->payload($user->fresh(), $this->accounts->currentAccount($request->user())), 'Default account updated.');
    }

    /** A new token for the other account; the token in use is revoked. */
    public function switch(SwitchAccountRequest $request)
    {
        $session = $this->accounts->switchTo($request->user(), $request->validated('account_type'), $request->user()->currentAccessToken());
        $account = $request->validated('account_type');

        return $this->success(
            ['token' => $session['token'], 'profile' => $this->profile($session['user'], $account)] + (new AuthResource($session))->resolve($request),
            'Switched account.'
        );
    }

    /** Signs out of the account in use, whichever it is. */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->success(null, 'Logged out successfully.');
    }

    /** @return array<string, mixed> */
    private function payload(User $user, string $account): array
    {
        return [
            'user' => AuthResource::userFields($user),
            'account' => $this->accounts->context($user, $account),
            'profile' => $this->profile($user, $account),
        ];
    }

    /** The profile of the account in use (the same fields as GET /customer/profile or /provider/profile). */
    private function profile(User $user, string $account): ?array
    {
        $user->unsetRelation('customer')->unsetRelation('provider');

        return match (true) {
            $account === AccountService::PROVIDER && $user->provider !== null => (new ProviderResource($user->provider))->resolve(request()),
            $account === AccountService::CUSTOMER && $user->customer !== null => (new CustomerResource($user->customer))->resolve(request()),
            default => null,
        };
    }
}
