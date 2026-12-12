<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Notifications\NotificationWebhookController;


// Phase 5: provider settlement callbacks. No session or user: the institution is resolved from the integration's
// unguessable webhook key and the adapter verifies the raw body against the configured contract.
Route::post('v1/payments/callbacks/{key}', \App\Http\Controllers\Payments\ProviderCallbackController::class)
    ->where('key', '[A-Za-z0-9]{32,64}')->middleware('throttle:api')->name('payments.callbacks');

// SMS delivery reports. A provider holds no user token, so this route is outside the authenticated group (Phase 8,
// it was unreachable inside it); the controller verifies the HMAC signature of the raw body (SMS_WEBHOOK_SECRET).
Route::post('v1/communications/webhooks/sms', [NotificationWebhookController::class, 'sms'])
    ->middleware('throttle:api')->name('communications.webhooks.sms');

Route::prefix('v1')->middleware(['auth:sanctum','tenant','tenant.records','throttle:api'])->group(function(){
    // Add API controllers here; call the same Services used by the web controllers.
    Route::get('/me', fn(\Illuminate\Http\Request $request)=>$request->user());
    


});
