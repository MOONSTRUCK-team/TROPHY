<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RecoveryController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MentorActivationController;
use App\Http\Controllers\MentorDirectoryController;
use App\Http\Controllers\MentorInvitationController;
use App\Http\Controllers\MentorOpportunityController;
use App\Http\Controllers\MentorProfileController;
use App\Http\Controllers\MentorshipRequestController;
use App\Http\Controllers\OpportunityDirectoryController;
use App\Http\Controllers\RequesterProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/mentors', [MentorDirectoryController::class, 'index'])->name('mentors.index');
Route::get('/mentors/{mentor}', [MentorDirectoryController::class, 'show'])->middleware('account.private')->name('mentors.show');
Route::get('/opportunities', [OpportunityDirectoryController::class, 'index'])->name('opportunities.index');
Route::get('/opportunities/{opportunity}', [OpportunityDirectoryController::class, 'show'])->name('opportunities.show');
Route::middleware(['guest', 'account.private'])->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->name('register.store');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');
Route::get('/mentor-activations/{id}', [MentorActivationController::class, 'show'])
    ->middleware(['account.private', 'throttle:30,1'])->name('mentor-activations.show');
Route::post('/mentor-activations/{id}', [MentorActivationController::class, 'activate'])
    ->middleware(['account.private', 'throttle:10,1'])->name('mentor-activations.activate');
Route::get('/mentor-invitations/{id}', [MentorInvitationController::class, 'show'])
    ->middleware(['account.private', 'throttle:30,1'])->name('mentor-invitations.show');
Route::post('/mentor-invitations/{id}', [MentorInvitationController::class, 'accept'])
    ->middleware(['account.private', 'throttle:10,1'])->name('mentor-invitations.accept');
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'account.active', 'credentials.current', 'account.private'])->group(function () {
    Route::get('/mentorship-requests', [MentorshipRequestController::class, 'index'])->name('mentorship-requests.index');
    Route::get('/mentorship-requests/incoming', [MentorshipRequestController::class, 'incoming'])->name('mentorship-requests.incoming');
    Route::post('/mentorship-requests/{id}/accept', [MentorshipRequestController::class, 'accept'])->name('mentorship-requests.accept');
    Route::post('/mentorship-requests/{id}/decline', [MentorshipRequestController::class, 'decline'])->name('mentorship-requests.decline');
    Route::get('/mentorship-requests/{id}', [MentorshipRequestController::class, 'show'])->name('mentorship-requests.show');
    Route::post('/mentorship-requests/{id}/cancel', [MentorshipRequestController::class, 'cancel'])->name('mentorship-requests.cancel');
    Route::post('/mentors/{mentor}/requests', [MentorshipRequestController::class, 'store'])->name('mentorship-requests.store');
    Route::get('/email/verify', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
    Route::get('/account/settings', [AccountSettingsController::class, 'show'])->name('account.settings');
    Route::put('/account/password', [AccountSettingsController::class, 'update'])->middleware('throttle:10,1')->name('account.password');
    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::get('/account/profile', [RequesterProfileController::class, 'show'])->name('account.profile');
    Route::put('/account/profile', [RequesterProfileController::class, 'save'])->name('account.profile.save');
    Route::get('/account/opportunities', [MentorOpportunityController::class, 'index'])->name('account.opportunities');
    Route::post('/account/opportunities', [MentorOpportunityController::class, 'store'])->name('account.opportunities.store');
    Route::get('/account/mentor-profile', [MentorProfileController::class, 'show'])->name('account.mentor');
    Route::put('/account/mentor-profile', [MentorProfileController::class, 'save'])->name('account.mentor.save');
    Route::put('/account/mentor-profile/consent', [MentorProfileController::class, 'consent'])->name('account.mentor.consent');
    Route::redirect('/account/mentor-welcome', '/account/mentor-profile');
});

Route::middleware('account.private')->group(function () {
    Route::post('/forgot-password', [RecoveryController::class, 'requestLink'])->name('password.email');
    Route::get('/account-assistance/reset-password/{token}', [RecoveryController::class, 'manualShow'])->middleware('throttle:30,1')->name('password.manual.reset');
    Route::post('/account-assistance/reset-password', [RecoveryController::class, 'manualStore'])->middleware('throttle:10,1')->name('password.manual.update');
    Route::get('/forgot-password', [RecoveryController::class, 'help'])->name('password.request');
    Route::get('/reset-password/{token}', [RecoveryController::class, 'show'])->middleware('throttle:30,1')->name('password.reset');
    Route::post('/reset-password', [RecoveryController::class, 'store'])->middleware('throttle:10,1')->name('password.update');
});
