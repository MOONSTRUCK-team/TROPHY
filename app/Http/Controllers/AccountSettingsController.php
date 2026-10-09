<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Services\Accounts\ChangeAccountPassword;

class AccountSettingsController extends Controller
{
    public function show()
    {
        return view('account.settings');
    }

    public function update(ChangePasswordRequest $request, ChangeAccountPassword $service)
    {
        $service->execute($request, $request->validated('current_password'), $request->validated('password'));

        return redirect()->route('account.settings')->with('status', 'Your password is updated. Your other sessions have ended.');
    }
}
