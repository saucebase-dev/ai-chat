<?php

use Illuminate\Support\Facades\Route;
use Modules\AiChat\Http\Controllers\AiChatController;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('chat', [AiChatController::class, 'index'])->name('ai-chat.index');
    Route::get('chat/sessions/search', [AiChatController::class, 'search'])->name('ai-chat.sessions.search');
    Route::post('chat/sessions/more', [AiChatController::class, 'more'])->name('ai-chat.sessions.more');
    Route::post('chat/messages', [AiChatController::class, 'stream'])->name('ai-chat.stream');
    Route::get('chat/{conversation}/history', [AiChatController::class, 'history'])->name('ai-chat.history');
    Route::get('chat/{conversation}/messages', [AiChatController::class, 'messages'])->name('ai-chat.messages');
    Route::get('chat/{conversation}', [AiChatController::class, 'show'])->name('ai-chat.show');
    Route::patch('chat/{conversation}', [AiChatController::class, 'update'])->name('ai-chat.update');
    Route::delete('chat/{conversation}', [AiChatController::class, 'destroy'])->name('ai-chat.destroy');
});
