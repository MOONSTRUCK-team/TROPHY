<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RequesterProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
foreach (['mentors' => ['Mentors', 'Our mentor community is taking shape. Soon you’ll be able to find experienced people to support your goals.'], 'opportunities' => ['Opportunities', 'Funding calls, events and programmes will be available to explore here soon.']] as $name => [$title,$description]) {
    Route::view('/'.$name, 'preview', compact('title', 'description'))->name($name);
}
Route::middleware(['guest', 'account.private'])->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->name('register.store');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});
Route::view('/privacy', 'privacy')->name('privacy');
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'account.active', 'credentials.current', 'account.private'])->group(function () {
    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::get('/account/profile', [RequesterProfileController::class, 'show'])->name('account.profile');
    Route::put('/account/profile', [RequesterProfileController::class, 'save'])->name('account.profile.save');
    Route::get('/account/mentor-welcome', [AccountController::class, 'mentor'])->name('account.mentor');
});
