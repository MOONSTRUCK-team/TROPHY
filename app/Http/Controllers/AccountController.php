<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route(match ($request->user()->role) {
            UserRole::Mentor => 'account.mentor', UserRole::Administrator => Route::has('filament.admin.pages.dashboard') ? 'filament.admin.pages.dashboard' : 'home', default => 'account.profile'
        });
    }

    public function profile(Request $request)
    {
        abort_unless($request->user()->isRequester(), 403);

        return view('account.profile');
    }

    public function mentor(Request $request)
    {
        abort_unless($request->user()->role === UserRole::Mentor, 403);

        return view('account.mentor-welcome');
    }
}
