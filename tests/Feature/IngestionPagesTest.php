<?php

use App\Enums\IngestionStatus;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('shares the storefronts and keeps the saved-apps history out of a normal visit', function () {
    Subject::factory()->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->missing('auth')
            ->missing('subjects')
            ->missing('history')
            ->has('storefronts', 175)
            ->where('storefronts.0', ['code' => 'al', 'name' => 'Albania']));
});

it('loads the saved-apps history on a partial reload, newest first', function () {
    $older = Subject::factory()->create(['name' => 'Older app', 'updated_at' => now()->subDay()]);
    $subject = Subject::factory()->create(['name' => 'Newer app', 'locale' => 'gb', 'last_ingested_at' => now()]);
    Review::factory()->count(3)->for($subject)->create();
    $ingestion = Ingestion::factory()->for($subject)->succeeded(3)->create();

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('history', fn (Assert $reload) => $reload
            ->has('history', 2)
            ->missing('storefronts')
            ->where('history.0.id', $subject->id)
            ->where('history.0.name', 'Newer app')
            ->where('history.0.locale_name', 'United Kingdom')
            ->where('history.0.store_url', 'https://apps.apple.com/gb/app/id'.$subject->external_id)
            ->where('history.0.review_count', 3)
            ->where('history.0.latest_ingestion_id', $ingestion->id)
            ->where('history.1.id', $older->id)
            ->where('history.1.latest_ingestion_id', null)));
});

it('caps the history at the 50 newest saved apps, on any page', function () {
    Subject::factory()->count(52)->create();

    $this->get(route('usage'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('history', fn (Assert $reload) => $reload->has('history', 50)));
});

it('redirects the old ingestion progress URL to the workbench', function () {
    $ingestion = Ingestion::factory()->failed('Apple is down.')->create();

    $this->get(route('ingestions.show', $ingestion))
        ->assertStatus(302)
        ->assertRedirect(route('subjects.show', $ingestion->subject_id));
});

it('gives the workbench the ingestion with its page cap, for the progress bar', function () {
    $ingestion = Ingestion::factory()->running()->create(['pages_fetched' => 3, 'reviews_seen' => 150]);

    $this->get(route('subjects.show', $ingestion->subject_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('subjects/show')
            ->where('ingestion.status', 'running')
            ->where('ingestion.pages_fetched', 3)
            ->where('ingestion.max_pages', 10)
            ->where('ingestion.reviews_seen', 150)
            ->reloadOnly('ingestion', fn (Assert $reload) => $reload
                ->where('ingestion.max_pages', 10)
                ->missing('summary')));
});

it('refreshes a subject: updates its details and queues an ingestion', function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $subject = Subject::factory()->create(['external_id' => '284882215', 'name' => 'Old name']);
    Ingestion::factory()->for($subject)->succeeded()->create();

    $response = $this->withHeader('User-Agent', CHROME_UA)->post(route('subjects.refresh', $subject));

    $latest = $subject->ingestions()->latest('id')->first();
    $response->assertRedirect(route('subjects.show', $subject));

    expect($subject->fresh()->name)->toBe('Facebook')
        ->and($latest->status)->toBe(IngestionStatus::Queued)
        ->and($subject->ingestions()->count())->toBe(2);
    Queue::assertPushed(IngestReviews::class, 1);
});

it('reuses a running ingestion on refresh and lands on the workbench', function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $running = Ingestion::factory()->running()->create();

    $this->withHeader('User-Agent', CHROME_UA)
        ->post(route('subjects.refresh', $running->subject))
        ->assertRedirect(route('subjects.show', $running->subject));

    Queue::assertNothingPushed();
});
