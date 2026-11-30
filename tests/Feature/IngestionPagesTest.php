<?php

use App\Enums\IngestionStatus;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('lists saved subjects and storefronts on the home page', function () {
    $older = Subject::factory()->create(['name' => 'Older app', 'updated_at' => now()->subDay()]);
    $subject = Subject::factory()->create(['name' => 'Newer app', 'locale' => 'gb', 'last_ingested_at' => now()]);
    Review::factory()->count(3)->for($subject)->create();
    $ingestion = Ingestion::factory()->for($subject)->succeeded(3)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->missing('auth')
            ->has('storefronts', 175)
            ->where('storefronts.0', ['code' => 'al', 'name' => 'Albania'])
            ->has('subjects', 2)
            ->where('subjects.0.id', $subject->id)
            ->where('subjects.0.name', 'Newer app')
            ->where('subjects.0.locale_name', 'United Kingdom')
            ->where('subjects.0.review_count', 3)
            ->where('subjects.0.latest_ingestion_id', $ingestion->id)
            ->where('subjects.1.id', $older->id)
            ->where('subjects.1.latest_ingestion_id', null));
});

it('shows an ingestion with its subject and counters', function () {
    $ingestion = Ingestion::factory()->failed('Apple is down.')->create();

    $this->get(route('ingestions.show', $ingestion))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ingestions/show')
            ->missing('auth')
            ->where('subject.id', $ingestion->subject_id)
            ->where('ingestion.id', $ingestion->id)
            ->where('ingestion.status', 'failed')
            ->where('ingestion.error', 'Apple is down.')
            ->where('ingestion.pages_fetched', 2)
            ->where('ingestion.reviews_new', 50)
            ->has('ingestion.finished_at'));
});

it('serves a partial reload of only the ingestion, for polling', function () {
    $ingestion = Ingestion::factory()->running()->create();

    $this->get(route('ingestions.show', $ingestion))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('ingestion', fn (Assert $reload) => $reload
            ->where('ingestion.status', 'running')
            ->missing('subject')));
});

it('refreshes a subject: updates its details and queues an ingestion', function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $subject = Subject::factory()->create(['external_id' => '284882215', 'name' => 'Old name']);
    Ingestion::factory()->for($subject)->succeeded()->create();

    $response = $this->withHeader('User-Agent', CHROME_UA)->post(route('subjects.refresh', $subject));

    $latest = $subject->ingestions()->latest('id')->first();
    $response->assertRedirect(route('ingestions.show', $latest));

    expect($subject->fresh()->name)->toBe('Facebook')
        ->and($latest->status)->toBe(IngestionStatus::Queued)
        ->and($subject->ingestions()->count())->toBe(2);
    Queue::assertPushed(IngestReviews::class, 1);
});

it('reuses a running ingestion on refresh', function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $running = Ingestion::factory()->running()->create();

    $this->withHeader('User-Agent', CHROME_UA)
        ->post(route('subjects.refresh', $running->subject))
        ->assertRedirect(route('ingestions.show', $running));

    Queue::assertNothingPushed();
});
