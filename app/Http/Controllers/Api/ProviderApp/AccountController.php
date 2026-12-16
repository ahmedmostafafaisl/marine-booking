<?php

namespace App\Http\Controllers\Api\ProviderApp;

use App\Http\Requests\ProviderApp\CloseAccountRequest;
use App\Services\ProviderApp\AccountClosure;

/** DELETE /provider/account: the provider closes (deletes) their own provider account. */
class AccountController extends ProviderAppController
{
    public function __construct(private readonly AccountClosure $closure) {}

    public function destroy(CloseAccountRequest $request)
    {
        $this->closure->close($this->provider($request), $request->input('reason'));

        return $this->ok(null, 'Your provider account has been closed.');
    }
}
