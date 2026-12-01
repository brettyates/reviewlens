# App Store provider (`app_store`)

Code: `app/Reviews/Providers/AppStore/` (`AppStoreProvider`, `AppStoreUrl`, `AppStoreClient`, `AppStoreNormalizer`). Config: the `app_store` entry in `config/reviews.php`. Endpoints were probed on 2026-11-30; findings are in `docs/specs/phase-1-ingestion-plan.md` §1.

## Hosts and URL parsing

- Fixed host for every request: `https://itunes.apple.com` (base URL from config). Requests are built only from config plus the integer app ID, a validated storefront code and the page number.
- `AppStoreUrl` accepts http(s) URLs on exactly `apps.apple.com` or `itunes.apple.com`:
    - `apps.apple.com/{cc}/app/{slug}/id{digits}`
    - `apps.apple.com/app/id{digits}`
    - legacy `itunes.apple.com/{cc}/app/.../id{digits}?mt=8`
- It reads `id\d+` and an optional two-letter `{cc}` (case-insensitive), and ignores the query string, fragment and trailing slash.
- It also accepts a bare app ID, `284882215` or `id284882215` (trimmed, case-insensitive, up to 15 digits, not all zeros). A bare ID has no storefront, so the form shows the storefront select (default US). Bare numeric IDs route to the App Store only; a second numeric-ID provider (Steam) would need a source choice in the form.
- Anything else gets "Paste an App Store link or app ID."

- It rejects lookalike hosts, user info (`user@host`), other schemes and URLs without an ID. It never fetches.
- Storefront = the explicit country from the form, else the URL's `{cc}`, else `us`. The search bar sends a country only when its select is showing (a bare ID, or a link without `{cc}`). Valid codes are the ~175 storefronts in config.

## Reviews feed

`GET https://itunes.apple.com/{cc}/rss/customerreviews/page={n}/id={appId}/sortby=mostrecent/json`

- Body is JSON served as `text/javascript; charset=UTF-8`. Decode with `json_decode`, not by content type.
- 50 entries per page. Every value sits under `.label`:
    - `id.label` (review ID, an 11-digit string; store as a string)
    - `title.label`, `content.label`, `im:rating.label`
    - `updated.label` (ISO 8601 with offset; store as UTC)
    - `im:version.label`, `im:voteSum.label`, `im:voteCount.label`
- Ignored: `author.name` (the reviewer's nickname: never read or stored, by decision in Phase 4), `author.uri` (profile URL with an account ID), `link`, `im:contentType`.
- No `entry` key means the end of the feed.
- Single-entry quirk: older feed versions sent `feed.entry` as an object, not an array, when there was one review. `fetchPage` wraps it in an array. Covered by `feed-single-entry.json`.
- Cap: `maxPages()` is 10, so about 500 of the newest reviews per storefront. **Page 11 returns HTTP 400** (`CustomerReviews RSS page depth is limited to 10`), not an empty page, so the client never requests past page 10.
- Politeness: pages are sequential with a 750 ms delay. The User-Agent is `ReviewLens/1.0 (+https://reviewlens.brettyates.com)`. Retries back off on 429, 5xx and connection errors, then throw `ProviderUnavailable`.

## Request gate (`AppStoreGate`)

Every request to Apple (feed pages, lookups and each retry) passes `AppStoreGate`, attached in `AppStoreClient` as request middleware. It keeps requests at least `request_spacing_ms` apart (env `APPLE_REQUEST_SPACING_MS`, default 2000, so at most 30 a minute) across every ingestion and both the web and worker processes.

- State lives on the **database** cache store (`gate_cache_store`), shared by web and worker: a lock `app_store:gate` and the next free slot `app_store:gate:next_at` (epoch ms). Under the lock a caller reserves the next slot, then sleeps until it outside the lock, so callers queue in order.
- Feed pages (queued job) wait as long as needed; `IngestReviews::$timeout` is 300 s to allow for it (still under `DB_QUEUE_RETRY_AFTER` 660).
- A lookup runs inside a web request, so it waits at most `lookup_max_wait_seconds` (5). Past that it throws `ProviderUnavailable` with "The App Store is busy. Try again in a minute.", which the search bar shows as a validation error, queuing nothing.
- `0` turns the gate off; `phpunit.xml` does that so other tests never sleep. `tests/Feature/AppStoreGateTest.php` covers it.

## Subject URL

`subjectUrl()` returns `https://apps.apple.com/{cc}/app/id{appId}`. The workbench links to it ("View on the App Store"), which together with the footer note credits Apple.

## Lookup (subject details)

`GET https://itunes.apple.com/lookup?id={appId}&country={cc}`

- Maps to `SubjectDetails`: `trackName` → name, `artworkUrl512` → icon, `averageUserRating` → averageRating (a long float), `userRatingCount` → ratingCount. Metadata: `sellerName` → developer, `primaryGenreName` → genre, `version` → current_version. Kind is `app`.
- Counts differ per storefront. `userRatingCount` includes star-only ratings, so ingested reviews are always fewer than ratings.
- **Unknown app ID:** the feed returns HTTP 200 with no `entry`, the same as an app with no reviews. Only the lookup tells them apart: `{"resultCount":0,"results":[]}` → `lookup()` returns null → the store action shows "App not found in the {country} App Store." and queues nothing.

## Normalization

`AppStoreNormalizer` → `NormalizedReview`: rating is already 1–5 (int); title and body from `title`/`content`; no author; language null. Metadata keys: `app_version`, `vote_sum`, `vote_count`. An entry missing its ID, rating or body throws `UnnormalizableReview`; the job skips and logs it.

## Fixtures

`tests/Fixtures/app_store/` (see its `README.md` for source URLs): feed pages for `us` 1 and 10, `gb` 1, an empty feed, a single-entry feed, and lookups for `us`, `gb` and an unknown ID. Page 11's 400 is faked inline in tests.

Anonymisation when recording or refreshing a fixture:

- `author.name.label` → "Reviewer 1", "Reviewer 2", … in order of appearance within each file.
- `author.uri.label` keeps its storefront, but the account ID becomes `id0` (`https://itunes.apple.com/us/reviews/id0`).
- `@handles` in titles and bodies → `@redacted`.

Tests: `tests/Unit/Reviews/AppStoreUrlTest.php`, `AppStoreNormalizerTest.php`, `ProviderRegistryTest.php`, `ProviderContractTest.php`, and `tests/Feature/IngestReviewsTest.php`.
