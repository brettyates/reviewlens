# Phase 1 plan: review ingestion, App Store first (REV-2)

Status: approved with decisions, revised for the normalization layer · Spec: `docs/SPEC.md` §2, §3, §4, §4a, §6, §7, §8 (Phase 1) · Branch: `spec/reviewlens`

## 1. Data source check (spec §3)

Probed 2026-11-30 with curl, app 284882215, storefronts `us` and `gb`: about 10 requests, no throttling, 0.07–0.6 s each. Raw responses are in the session scratchpad, not the repo.

| Question                                | Finding                                                                                                                                                                                                      |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Entries per page                        | 50 on pages 1 and 10 (us), 50 on page 1 (gb).                                                                                                                                                                |
| App-metadata entry on page 1?           | No. `feed.entry[0]` is a review; every entry has `im:rating`.                                                                                                                                                |
| Field paths (all strings under `label`) | `id.label`, `title.label`, `content.label`, `im:rating.label`, `im:version.label`, `author.name.label`, `updated.label`, `im:voteSum.label`, `im:voteCount.label`                                            |
| Extra fields                            | `author.uri.label` (reviewer profile URL with a user ID), `link`, `im:contentType`, `content.attributes.type = "text"`. Not stored.                                                                          |
| Dates                                   | ISO 8601 with an offset (`2026-11-29T07:52:17-07:00`). Store as UTC.                                                                                                                                         |
| Reachable reviews                       | 10 pages × 50 = 500. The `last` link points at page 10.                                                                                                                                                      |
| Past the cap                            | Page 11 returns **HTTP 400**, gzip body `CustomerReviews RSS page depth is limited to 10`. Not an empty page.                                                                                                |
| Unknown app ID                          | Feed: **HTTP 200** with no `entry` key (same as "no reviews"). Lookup: `{"resultCount":0,"results":[]}`.                                                                                                     |
| Content-type                            | `text/javascript; charset=UTF-8` for both endpoints (JSON body). Decode with `json_decode`, not by content type.                                                                                             |
| Lookup fields                           | `trackName`, `sellerName`, `artworkUrl512`, `primaryGenreName`, `version`, `averageUserRating` (long float, e.g. 4.52766…), `userRatingCount` all present. Counts differ per storefront (us 29.4M, gb 3.3M). |
| Review IDs                              | 11-digit numeric strings, unique per page, no overlap between us and gb. Store as strings.                                                                                                                   |
| Vote counts                             | 0 on all 150 sampled reviews.                                                                                                                                                                                |
| Date span                               | For a very large app the 500 newest reviews cover about 3 days (us: 26–29 Nov).                                                                                                                              |

Older feed versions sent `entry` as an object, not an array, when there was exactly one review. I couldn't reproduce it; the provider accepts both, and a fixture covers it.

## 2. Settled decisions (Brett, 2026-11-30)

1. **Unknown ID:** the store action calls the provider's lookup first. No match (`resultCount` 0) → validation error "App not found in the {country} App Store." No subject row, no ingestion.
2. **Fixtures** anonymise author names ("Reviewer 1"…, in order of appearance) and `author.uri` account IDs (`…/reviews/id0`).
3. **Plain Tailwind** in Phase 1. shadcn/ui is deferred to Phase 2 and needs Brett's approval then.
4. **Bot filter:** port the blocklist, the Chrome ceiling and the fake-Safari check; drop `WhatsApp/`. Also block empty user agents and scripted clients (`curl`, `wget`, `python-requests`, `python-urllib`, `httpx`, `Go-http-client`, `Java/`, `libwww-perl`, `okhttp`, `axios`, `node-fetch`, `Scrapy`, `HeadlessChrome`).
5. **Re-run:** an existing review counts as a duplicate, but its title, body, rating, author and metadata are updated when they changed (counted in `reviews_updated`).
6. **Submitting an already-saved subject is a refresh:** the 10-minute per-subject limit applies.
7. **`pages_fetched`** counts every page requested, including the empty one that ends a run and a failed one.
8. **Trusted proxies** are configured now in `bootstrap/app.php` (`trustProxies(at: '*')`), so per-IP limits see the client IP behind Laravel Cloud's proxy.
9. **Remove the shared `auth` prop** from `HandleInertiaRequests::share()`, plus `resources/js/types/auth.ts`, its re-export in `types/index.ts` and `auth`/`sidebarOpen` in `types/global.d.ts`.

## 3. Normalization layer (new requirement)

Everything after the provider boundary works from normalized data. Nothing outside `app/Reviews/Providers/AppStore/` reads Apple's raw shape.

- **`app/Reviews/Contracts/ReviewProvider.php`**
    - `key(): string` (`app_store`), `supports(string $url): bool`, `parseUrl(string $url): SubjectRef` (throws `InvalidSubjectUrl` with a user-facing message; never fetches).
    - `lookup(SubjectRef $ref): ?SubjectDetails` (null = not found), `fetchPage(SubjectRef $ref, int $page): RawPage` (`list<array> $entries`, `bool $isLast`), `maxPages(): int`, `normalizer(): ReviewNormalizer`.
- **`app/Reviews/Contracts/ReviewNormalizer.php`:** `normalize(array $raw, SubjectRef $ref): NormalizedReview`. Throws `UnnormalizableReview` for an entry missing an ID, rating or body; the job skips it and logs it rather than failing the run.
- **DTOs** (`app/Reviews/Data/`, `final readonly`):
    - `SubjectRef`: provider, externalId (string), locale (string; the storefront, e.g. `us`, for the App Store).
    - `SubjectDetails`: kind (`SubjectKind`), name, iconUrl, averageRating (?float), ratingCount (?int), metadata (array: developer, genre, current_version).
    - `NormalizedReview`: provider, externalId, rating (int 1–5, validated in the constructor), title (?string), body, authorDisplay (?string), publishedAt (`CarbonImmutable`, UTC), language (?string), metadata (array). A provider on another scale maps to 1–5 and keeps `original_rating` and `original_scale` in metadata. App Store metadata: `app_version`, `vote_sum`, `vote_count`.
- **`app/Enums/SubjectKind.php`:** `app|product|place|business`. Only `app` is used.
- **`app/Reviews/ProviderRegistry.php`:** `resolve(string $url): array{ReviewProvider, SubjectRef}` (first provider whose `supports()` is true, else `InvalidSubjectUrl` "Paste an App Store app link."), `get(string $key)`. Providers are listed in `config/reviews.php` and bound as a singleton in `AppServiceProvider`.
- **App Store provider** (`app/Reviews/Providers/AppStore/`): `AppStoreProvider`, `AppStoreUrl` (parser), `AppStoreClient` (HTTP), `AppStoreNormalizer`. `fetchPage` unwraps the single-entry-object case.

## 4. Build steps

1. **Fixtures** in `tests/Fixtures/app_store/`, copied from the probe with `jq` and anonymised (decision 2): `feed-us-page-1.json`, `feed-us-page-10.json`, `feed-gb-page-1.json`, `feed-no-entries.json`, `feed-single-entry.json` (one entry as an object, derived from page 1), `lookup-us.json`, `lookup-gb.json`, `lookup-empty.json`, plus a `README.md` with source URLs, date and the anonymisation rule.
2. **Migrations:** `create_subjects_table`, `create_ingestions_table`, `create_reviews_table` (columns in spec §4).
    - `subjects`: unique (`provider`, `external_id`, `locale`); `locale` not null, so the unique index works in Postgres. `kind` string, `metadata` jsonb default `{}`.
    - `ingestions`: FK `subject_id` cascading on delete; counters default 0; index (`subject_id`, `created_at`).
    - `reviews`: `external_id` string, `rating` smallint, `published_at` timestampTz, `metadata` jsonb; unique (`subject_id`, `external_id`); index (`subject_id`, `published_at`).
3. **Models and enums:** `Subject`, `Ingestion`, `Review`; `IngestionStatus`, `SubjectKind`. Casts for jsonb and enums. Factories for all three; factory authors are "Reviewer N". The DTO-to-row mapping lives in one place (`Review::attributesFrom(NormalizedReview)`).
4. **Contracts, DTOs, registry and the App Store provider** from §3.
    - `AppStoreUrl`: hosts exactly `apps.apple.com` and `itunes.apple.com` over http(s); reads `id\d+` and an optional two-letter `{cc}`; ignores query and fragment; rejects user info, lookalike hosts, other schemes and missing IDs.
    - `AppStoreClient`: requests built only from config plus the integer ID, validated cc and page. Timeout, `retry([1000, 3000])` on 429, 5xx or connection errors, then `ProviderUnavailable`. Never asks past page 10.
5. **`config/reviews.php`:** the provider list and per-provider config. `app_store`: base URL `https://itunes.apple.com`, User-Agent `ReviewLens/1.0 (+https://reviewlens.brettyates.com)`, `max_pages = 10`, 750 ms page delay, timeout, backoff, and the ~175 storefront codes and names (feeds the select and validation).
6. **`app/Jobs/IngestReviews.php`** (`$tries = 1`, `$timeout = 120`), provider-agnostic: resolves the provider with `ProviderRegistry::get($subject->provider)`.
    - Marks `running`, sets `started_at`. Pages 1..`maxPages()` with `Sleep::for(delay)` between them; stops on an empty page or `isLast`.
    - Per page: normalize each entry, load existing reviews by `external_id`, insert new ones, update changed ones (decision 5). Counters: `pages_fetched` (decision 7), `reviews_seen`, `reviews_new`, `reviews_duplicate`, `reviews_updated`.
    - Failure: `failed`, short `error` (no stack trace), `finished_at`; earlier pages kept. Success: `succeeded`, `finished_at`, subject `last_ingested_at`. A `failed()` hook covers timeouts.
7. **Controllers and routes** (Wayfinder output in forms):
    - `GET /` → `HomeController@index`, page `home`: props `storefronts`, `subjects` (latest first, review count, latest ingestion ID). `welcome.tsx` removed; the smoke test still visits `/`.
    - `POST /ingestions` → `IngestionController@store` with `block-bots`, `throttle:ingest`, `StoreIngestionRequest`. Registry resolves the URL; storefront = explicit country, else URL `{cc}`, else `us`; lookup (decision 1); if the subject exists, apply the `refresh-subject` limit (decision 6); `Subject::updateOrCreate`; reuse an ingestion already `queued`/`running`, else create, dispatch, redirect.
    - `GET /ingestions/{ingestion}` → page `ingestions/show`.
    - `POST /subjects/{subject}/refresh` → `RefreshSubjectController` with `block-bots`, `throttle:ingest`, `throttle:refresh-subject`: lookup again, update details, same create/dispatch/redirect path.
8. **Rate limiters** in `AppServiceProvider::boot`: `ingest` 5/hour, `refresh-subject` 1 per 10 minutes per subject, `ask` 20/hour (attached in Phase 3). Keys are `hash_hmac('sha256', ip, app.key)`. `->response()` renders the Inertia `error` page with 429 and "Try again in N minutes".
9. **Trusted proxies and shared props:** decisions 8 and 9.
10. **`app/Support/BotFilter.php`:** port of Watchlist's `BotFilter` (blocklist, Chrome anchor/release/margin constants, `chromeVersionCeiling()`), plus the Safari check and the decision-4 additions; `isBot(?string $ua): bool`. Dropped: `apply()`, `applyPerAgent()`, `excludeCountries()`, `EXCLUDED_COUNTRIES`, the WhatsApp rule and channel comments. `BlockBots` middleware (alias `block-bots`) aborts 403 "Automated requests aren't allowed."
11. **Frontend** (`resources/js/`), mobile-first plain Tailwind, light/dark via `prefers-color-scheme`. Components take a `Subject`; copy stays App-Store-specific.
    - `layouts/app-layout.tsx`; `pages/home.tsx` + `components/ingest-form.tsx` (`type="url"`, `inputmode="url"`, native `<select>` with "From URL (else US)" first, stacked below `md`, 44 px targets, inline errors).
    - `components/saved-subjects.tsx`: cards below `md`, a table from `md` (icon, name, storefront, review count, last ingested), linking to the latest ingestion until Phase 2.
    - `pages/ingestions/show.tsx`: status badge, counters, `usePoll(1000, { only: ['ingestion'] })` while `queued`/`running`, error when `failed`, refresh button when finished. `pages/error.tsx` for 429 and 403. `types/models.ts`: `Subject`, `Ingestion`.

## 5. Acceptance criteria → tests

Tests never call Apple: `Http::preventStrayRequests()`, `Http::fake` with fixtures, `Sleep::fake()` (covers retry backoff too).

| Criterion                                         | Test(s)                                                                                                                                                                                                                                                                  |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| URL parsing: valid forms, other hosts rejected    | `tests/Unit/Reviews/AppStoreUrlTest.php`: dataset of `apps.apple.com/{cc}/app/{slug}/id…`, `/app/id…`, legacy `itunes.apple.com/…?mt=8`, uppercase cc, trailing slash; rejects lookalike, user-info, other-host, no-ID. Nothing is fetched.                              |
| Registry resolves a URL to the right provider     | `tests/Unit/Reviews/ProviderRegistryTest.php`: App Store URLs → `app_store` + correct `SubjectRef`; Google Play, Yelp and junk → `InvalidSubjectUrl`; `get('app_store')`; `Http::assertNothingSent()`.                                                                   |
| Normalizer maps Apple entries correctly           | `tests/Unit/Reviews/AppStoreNormalizerTest.php` from fixtures: ID, int rating, title, body, "Reviewer 1", UTC `publishedAt`, `app_version`/`vote_sum`/`vote_count` in metadata; the single-entry-object page; an entry missing a field throws.                           |
| Any registered provider satisfies DTO invariants  | `tests/Unit/Reviews/ProviderContractTest.php`: for each provider in `config/reviews.php`, its fixture page normalizes to `NormalizedReview`s with rating 1–5, non-empty ID and body, UTC date, matching provider key, array metadata.                                    |
| Unknown ID → validation error, nothing queued     | `tests/Feature/StoreIngestionTest.php`: `lookup-empty` → error on `url` "App not found…", no subject or ingestion row, `Queue::assertNothingPushed()`. Bad host → validation error, nothing sent.                                                                        |
| Ingestion stores normalized reviews, stops at end | `tests/Feature/IngestReviewsTest.php`: pages 1, 2 (page-10 fixture), 3 (empty) → 100 reviews, counters right, `pages_fetched = 3`, page 4 never requested, `succeeded`. Ten full pages → page 11 never requested. Requests carry the ReviewLens UA.                      |
| Re-run counts duplicates, updates changed reviews | `IngestReviewsTest`: second run → count unchanged, `reviews_new = 0`, `reviews_duplicate = 100`; one edited entry in the fake → its body and rating updated, `reviews_updated = 1`.                                                                                      |
| Failed page → ingestion failed with an error      | `IngestReviewsTest`: page 2 always 500 → `failed`, `error`, `finished_at`, page-1 reviews kept, `pages_fetched = 2`. 429-then-200 succeeds after a retry.                                                                                                                |
| 6th ingestion in an hour from one IP → 429        | `tests/Feature/RateLimitTest.php` (`Queue::fake`): 5 posts pass, the 6th → 429 error page; a different `X-Forwarded-For` IP still passes (trusted proxies); re-submitting a saved subject and its refresh both hit the 10-minute limit, cleared after 11 minutes.        |
| Bot UA → 403, current real Chrome passes          | `tests/Feature/BlockBotsTest.php`: Googlebot, AhrefsBot, Chrome above the ceiling, empty UA, `curl/8.7.1` → 403 and no row; `GET /` not blocked. `tests/Unit/BotFilterTest.php`: ported ceiling tests, plus datasets of scripted clients, fake Safari and real browsers. |
| Browser tests at 375 and 1280                     | `tests/Browser/HomePageTest.php`, `tests/Browser/IngestionProgressTest.php` with `->with(array_keys(VIEWPORTS))`: `assertNoHorizontalOverflow`, input/select/submit/refresh visible, screenshots. Seeds a very long name and a long error.                               |
| `verify.sh` green                                 | `.claude/verify.sh`                                                                                                                                                                                                                                                      |

Extra: a second submit while an ingestion runs redirects to it; `assertInertia` on the progress props; the shared props have no `auth` key.

## 6. Dependencies

None. Native `<select>` and plain Tailwind cover Phase 1; storefronts are config.

## 7. Risks and notes

1. The feed can shift between page requests, so one review can appear twice in a run and count as a duplicate. Harmless; noted in the Phase 2 coverage copy.
2. `trustProxies(at: '*')` trusts `X-Forwarded-For` from any caller. Safe on Laravel Cloud, where only its proxy reaches the app; revisit if the app is ever exposed directly.
3. Blocking `curl` on POST routes means the Phase 4 checks of ingestion and Q&A must send a browser User-Agent (or use the screen recording). `curl -sI /` is unaffected. Spec §8 Phase 4 now says so.
4. `reviews_updated` is a new ingestion counter that decision 5 needs. It is in spec §4.

## 8. Proposed CLAUDE.md edits (for Brett's approval; not applied)

- **What this is:** "Paste an Apple App Store app URL; ReviewLens ingests that app's recent reviews…" → "Paste a review-source URL (the Apple App Store is the only provider today); ReviewLens ingests that subject's recent reviews…"
- **Domain invariants**, first bullet → "A pasted URL is only parsed, by the matching provider, for the subject ID and locale. HTTP calls go only to the provider's fixed hosts (App Store: itunes.apple.com), never to a user-supplied URL."
- **Domain invariants**, new bullet → "Only a provider's client and normalizer read its raw payloads. Jobs, the summary and every prompt work from `NormalizedReview` and the `subjects`/`reviews` tables."
- **Domain invariants:** "Every cited review ID must belong to that app" → "…must belong to that subject".
- **Domain invariants**, tests bullet: "Apple uses `Http::fake` with fixtures" → "providers use `Http::fake` with fixtures in `tests/Fixtures/<provider>/`".
- **Boundaries → Data:** add "and `author.uri` account IDs" to the "Reviewer 1" fixture rule.
- **Conventions:** add "Adding a provider means a `ReviewProvider` and `ReviewNormalizer` in `app/Reviews/Providers/<Name>/`, registered in `config/reviews.php`; the provider contract test must pass for it."
