<?php

use App\Http\Controllers\ChatBotController;
use App\Http\Controllers\McpController;
use Illuminate\Support\Facades\Route;

// Twilio WhatsApp webhook. Requests must carry a valid X-Twilio-Signature.
Route::post('/chat-bot', [ChatBotController::class, 'listenToReplies'])->middleware('throttle:60,1');

// MCP connector (Streamable HTTP, JSON answers, no sessions). Needs an API key; see README.
Route::post('/mcp', [McpController::class, 'handle'])->middleware('throttle:240,1');
Route::match(['get', 'delete'], '/mcp', [McpController::class, 'other']);
