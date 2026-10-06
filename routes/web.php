<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

foreach ([
    'mentors' => ['Mentors', 'Our mentor community is taking shape. Soon you’ll be able to find experienced people to support your goals.'],
    'opportunities' => ['Opportunities', 'Funding calls, events and programmes will be available to explore here soon.'],
    'login' => ['Log in', 'Account access is coming soon. You can explore our community preview in the meantime.'],
    'register' => ['Join the community', 'Registration is coming soon for students, startup representatives and mentors.'],
] as $name => [$title, $description]) {
    Route::view('/'.$name, 'preview', compact('title', 'description'))->name($name);
}
