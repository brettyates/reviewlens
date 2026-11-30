<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\IngestionController;
use App\Http\Controllers\RefreshSubjectController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::post('/ingestions', [IngestionController::class, 'store'])
    ->middleware(['block-bots', 'throttle:ingest'])
    ->name('ingestions.store');

Route::get('/ingestions/{ingestion}', [IngestionController::class, 'show'])->name('ingestions.show');

Route::post('/subjects/{subject}/refresh', RefreshSubjectController::class)
    ->middleware(['block-bots', 'throttle:ingest'])
    ->name('subjects.refresh');
