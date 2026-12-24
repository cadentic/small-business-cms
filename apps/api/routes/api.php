<?php

use App\Http\Controllers\ChatBotController;
use Illuminate\Support\Facades\Route;

// Twilio WhatsApp webhook. Requests must carry a valid X-Twilio-Signature.
Route::post('/chat-bot', [ChatBotController::class, 'listenToReplies'])->middleware('throttle:60,1');
