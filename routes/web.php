<?php

use App\Http\Controllers\ConversationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IngestionController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\RefreshSubjectController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\UsageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::post('/ingestions', [IngestionController::class, 'store'])
    ->middleware(['block-bots', 'throttle:ingest'])
    ->name('ingestions.store');

Route::get('/ingestions/{ingestion}', [IngestionController::class, 'show'])->name('ingestions.show');

Route::get('/subjects/{subject}', [SubjectController::class, 'show'])->name('subjects.show');

Route::post('/subjects/{subject}/refresh', RefreshSubjectController::class)
    ->middleware(['block-bots', 'throttle:ingest'])
    ->name('subjects.refresh');

Route::post('/subjects/{subject}/conversations', [ConversationController::class, 'store'])
    ->middleware(['block-bots', 'throttle:ask'])
    ->name('subjects.conversations.store');

Route::scopeBindings()->group(function () {
    Route::get('/subjects/{subject}/conversations/{conversation}', [SubjectController::class, 'conversation'])
        ->whereUuid('conversation')
        ->name('subjects.conversations.show');

    Route::post('/subjects/{subject}/conversations/{conversation}/messages', [MessageController::class, 'store'])
        ->whereUuid('conversation')
        ->middleware(['block-bots', 'throttle:ask'])
        ->name('subjects.conversations.messages.store');
});

Route::get('/usage', UsageController::class)->name('usage');
