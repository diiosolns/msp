<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Notifications\NotificationWebhookController;


Route::prefix('v1')->middleware(['auth:sanctum','tenant','throttle:api'])->group(function(){
    // Add API controllers here; call the same Services used by the web controllers.
    Route::get('/me', fn(\Illuminate\Http\Request $request)=>$request->user());
    
    //Notifications
    Route::post('communications/webhooks/sms',[NotificationWebhookController::class,'sms'])->name('communications.webhooks.sms');


});
