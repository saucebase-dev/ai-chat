<?php

use Modules\AiChat\Http\Controllers\AiChatController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    Route::get('ai-chat', [AiChatController::class, 'index'])->name('ai-chat.index');
});
