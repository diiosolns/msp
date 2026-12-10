
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Help\HelpCentreController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\UserNotificationController;

/*
|--------------------------------------------------------------------------
| Web Routes - Microfinance Management System
|--------------------------------------------------------------------------
|
| Route Organization:
|
| 1. Public Marketing Routes
| 2. Guest Authentication Routes
| 3. Authenticated User Routes
| 4. Platform Administration Routes
| 5. Tenant Management Routes
|
*/


/*
|--------------------------------------------------------------------------
| 1. Public Marketing Routes
|--------------------------------------------------------------------------
|
| Accessible to everyone, including guests and authenticated users.
|
*/

require __DIR__ . '/marketing.php';


/*
|--------------------------------------------------------------------------
| 2. Guest Authentication Routes
|--------------------------------------------------------------------------
|
| Accessible only to unauthenticated users.
|
*/

Route::middleware(['guest'])->group(function () {

    // Display login page
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    // Process login
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::view('/forgot-password', 'auth.forgot-password')->name('password.request');
    Route::post('/forgot-password', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::view('/reset-password/{token}', 'auth.reset-password')->name('password.reset');

    // Register a new user
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1')->name('register.store');

    //Terms and Conditions
    Route::view('/terms', 'auth.login')->name('terms');
    Route::view('/privacy', 'auth.login')->name('privacy');
    
    
});


/*
|--------------------------------------------------------------------------
| 3. Authenticated User Routes
|--------------------------------------------------------------------------
|
| All routes require an authenticated session.
|
*/

Route::middleware(['auth'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    Route::view('/two-factor', 'auth.two-factor')->name('two-factor.challenge');
    Route::view('/verify-email', 'auth.verify-email')->name('verification.notice');
    Route::view('/confirm-password', 'auth.confirm-password')->name('password.confirm');

    // Logout
    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');
    
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('profile.password.update');
    

    /*
    |--------------------------------------------------------------------------
    | 4. Platform Administration Routes
    |--------------------------------------------------------------------------
    |
    | Platform routes are protected by the platform.admin middleware
    | defined inside routes/platform.php.
    |
    */

    require __DIR__ . '/platform.php';


    /*
    |--------------------------------------------------------------------------
    | 5. Tenant Management Routes
    |--------------------------------------------------------------------------
    |
    | Tenant routes are protected by the tenant middleware
    | defined inside routes/tenant.php.
    |
    */

    require __DIR__ . '/tenant.php';

});


Route::middleware('auth')->prefix('help')->name('help.')->group(function (): void {
    Route::get('/', [HelpCentreController::class, 'index'])->name('index');
    Route::get('/docs', [HelpCentreController::class, 'docs'])->name('docs.index');
    Route::get('/support', [HelpCentreController::class, 'support'])->name('support');
    Route::post('/support', [HelpCentreController::class, 'sendSupport'])->middleware('throttle:3,10')->name('support.send');
    Route::get('/docs/{slug}', [HelpCentreController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('docs.show');
});


Route::middleware('auth')->group(function () {
    Route::post('/locale', [LocaleController::class, 'update'])->name('msp.locale.update');
    Route::prefix('user-notifications')->name('user.notifications.')->group(function () {
        Route::post('/read-all', [UserNotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [UserNotificationController::class, 'markRead'])->name('read');
    });
});