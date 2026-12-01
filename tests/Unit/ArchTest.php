<?php

use App\Ai\AiCallRecorder;
use App\Providers\AppServiceProvider;

// Stated from the app's side: scanning the SDK's own namespace (toOnlyBeUsedIn) exhausts memory.
arch('only AiCallRecorder (and the container binding) touch the Anthropic SDK')
    ->expect('App')
    ->not->toUse('Anthropic')
    ->ignoring([AiCallRecorder::class, AppServiceProvider::class]);

arch('AI code works from normalized reviews, never a provider’s raw shape')
    ->expect('App\Ai')
    ->not->toUse('App\Reviews\Providers');

arch('the summary works from normalized reviews, never a provider’s raw shape')
    ->expect('App\Summary')
    ->not->toUse('App\Reviews\Providers');

arch('the chat works from normalized reviews and never calls the SDK directly')
    ->expect('App\\Chat')
    ->not->toUse(['Anthropic', 'App\\Reviews\\Providers']);
