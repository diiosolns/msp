<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Marketing\ContactController;

// Public pages: include outside the auth middleware group.
 Route::view('/', 'marketing.hero')->name('home');
 
Route::name('marketing.')->group(function () {
    Route::view('/', 'marketing.hero')->name('home');
    Route::view('/about', 'marketing.about')->name('about');
    Route::view('/features', 'marketing.text')->name('features');
    Route::view('/solutions', 'marketing.real-estate')->name('solutions');
    Route::view('/pricing', 'marketing.pricing')->name('pricing');
    Route::view('/testimonials', 'marketing.testimonials')->name('testimonials');
    Route::view('/contact', 'marketing.contact')->name('contact');
    
    
    //Route::view('/contact', 'marketing.contact')->name('marketing.contact');
    Route::post('/contact', [ContactController::class, 'submit'])
        ->name('contact.submit')
        ->middleware('throttle:5,60');

});