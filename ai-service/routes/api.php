<?php

use App\Http\Controllers\Api\InternalChatController;
use App\Http\Controllers\Api\PublicChatController;
use App\Http\Middleware\AuthenticateBridgeToken;
use Illuminate\Support\Facades\Route;

/*
| Internal assistant: admins, staff and agents, via the RightAlly bridge token.
*/
Route::prefix('v1/internal')->middleware(AuthenticateBridgeToken::class)->group(function () {
    Route::get('config', [InternalChatController::class, 'config']);
    Route::post('chat', [InternalChatController::class, 'ask'])->middleware('throttle:assistant-internal');
    Route::post('rate', [InternalChatController::class, 'rate'])->middleware('throttle:60,1');
});

/*
| Website assistant: anonymous, knowledge base and booking only.
*/
Route::prefix('v1/public')->group(function () {
    Route::get('config', [PublicChatController::class, 'config'])->middleware('throttle:120,1');
    Route::post('chat', [PublicChatController::class, 'ask'])->middleware('throttle:assistant-public');
    Route::post('lead', [PublicChatController::class, 'lead'])->middleware('throttle:assistant-leads');
});
