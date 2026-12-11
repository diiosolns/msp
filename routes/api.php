<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Notifications\NotificationWebhookController;


// Phase 5: provider settlement callbacks. No session or user: the institution is resolved from the integration's
// unguessable webhook key and the adapter verifies the raw body against the configured contract.
Route::post('v1/payments/callbacks/{key}', \App\Http\Controllers\Payments\ProviderCallbackController::class)
    ->where('key', '[A-Za-z0-9]{32,64}')->middleware('throttle:api')->name('payments.callbacks');

Route::prefix('v1')->middleware(['auth:sanctum','tenant','throttle:api'])->group(function(){
    // Add API controllers here; call the same Services used by the web controllers.
    Route::get('/me', fn(\Illuminate\Http\Request $request)=>$request->user());
    
    //Notifications
    Route::post('communications/webhooks/sms',[NotificationWebhookController::class,'sms'])->name('communications.webhooks.sms');


});
