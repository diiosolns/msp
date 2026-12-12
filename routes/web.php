<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TenantSwitchController;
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
        ->middleware('throttle:login') // D-42: 5 a minute per email and address, plus a per-address ceiling
        ->name('login.store');

    // Password reset through the password broker (V1-D06).
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:5,1,password.email|')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:5,1,password.update|')
        ->name('password.update');

    // Second sign-in step when two-factor sign-in is on (V1-D10); only valid with a pending password step.
    Route::get('/two-factor', [LoginController::class, 'twoFactorCreate'])->name('two-factor.challenge');
    Route::post('/two-factor', [LoginController::class, 'twoFactorStore'])
        ->middleware('throttle:two-factor')->name('two-factor.challenge.store');

    // Register a new user
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1,register.store|')->name('register.store');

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

    // Two-factor sign-in settings (V1-D10). Turning it on or off and new recovery codes need a recent password.
    Route::get('/profile/two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'show'])->name('profile.two-factor');
    Route::post('/profile/two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'store'])
        ->middleware('password.confirm')->name('profile.two-factor.store');
    Route::post('/profile/two-factor/confirm', [\App\Http\Controllers\Auth\TwoFactorController::class, 'confirm'])
        ->middleware('throttle:6,1,profile.two-factor.confirm|')->name('profile.two-factor.confirm');
    Route::post('/profile/two-factor/recovery-codes', [\App\Http\Controllers\Auth\TwoFactorController::class, 'recoveryCodes'])
        ->middleware('password.confirm')->name('profile.two-factor.recovery-codes');
    Route::delete('/profile/two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'destroy'])
        ->middleware(['password.confirm', 'throttle:6,1,profile.two-factor.destroy|'])->name('profile.two-factor.destroy');
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verification.verify|'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1,verification.send|')->name('verification.send');
    Route::get('/confirm-password', [EmailVerificationController::class, 'confirmForm'])->name('password.confirm');
    Route::post('/confirm-password', [EmailVerificationController::class, 'confirm'])
        ->middleware('throttle:6,1,password.confirm.store|')->name('password.confirm.store');

    // Institution selection for multi-membership users (re-verified by ResolveTenant on every request).
    Route::get('/institutions/select', [TenantSwitchController::class, 'index'])->name('tenant.select');
    Route::post('/institutions/select', [TenantSwitchController::class, 'store'])
        ->middleware('throttle:20,1,tenant.select.store|')->name('tenant.select.store');

    // Logout
    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');
    
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1,profile.password.update|')->name('profile.password.update');
    // Phase 9D: own profile photo, and private media (profile photos, institution logos) served by the application.
    Route::post('/profile/photo', [\App\Http\Controllers\Auth\ProfilePhotoController::class, 'store'])
        ->middleware('throttle:10,1,profile.photo.store|')->name('profile.photo.store');
    Route::delete('/profile/photo', [\App\Http\Controllers\Auth\ProfilePhotoController::class, 'destroy'])->name('profile.photo.destroy');
    Route::get('/media/avatars/{user}', [\App\Http\Controllers\Media\MediaController::class, 'avatar'])->whereNumber('user')->name('media.avatar');
    Route::get('/media/logos/{tenant}', [\App\Http\Controllers\Media\MediaController::class, 'logo'])->whereNumber('tenant')->name('media.logo');
    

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
    Route::post('/support', [HelpCentreController::class, 'sendSupport'])->middleware('throttle:3,10,support.send|')->name('support.send');
    Route::get('/docs/{slug}', [HelpCentreController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('docs.show');
});


Route::middleware('auth')->group(function () {
    Route::post('/locale', [LocaleController::class, 'update'])->name('msp.locale.update');
    Route::prefix('user-notifications')->name('user.notifications.')->group(function () {
        Route::post('/read-all', [UserNotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [UserNotificationController::class, 'markRead'])->name('read');
    });
});