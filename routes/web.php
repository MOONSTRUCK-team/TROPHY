<?php
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Auth\RegistrationController;
use Illuminate\Support\Facades\Route;
Route::get('/',HomeController::class)->name('home');
foreach(['mentors'=>['Mentors','Our mentor community is taking shape.'],'opportunities'=>['Opportunities','Funding calls, events and programmes are coming soon.'],'login'=>['Log in','Account access is coming soon.']] as $name=>[$title,$description]) { Route::view('/'.$name,'preview',compact('title','description'))->name($name); }
Route::get('/register',[RegistrationController::class,'create'])->middleware('guest')->name('register');
Route::post('/register',[RegistrationController::class,'store'])->middleware('guest')->name('register.store');
Route::view('/privacy','privacy')->name('privacy');
Route::view('/account/profile','account.profile')->middleware('auth')->name('account.profile');
