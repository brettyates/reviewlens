# Phase 2 plan: ingestion summary (REV-3)

Status: approved by Brett 2026-11-30 (decisions in §0) · Spec: `docs/SPEC.md` §2, §4 (`themes`, `ai_calls`), §4a, §5, §7, §8 (Phase 2) · Branch: `spec/reviewlens`

## 0. Settled decisions (Brett, 2026-11-30)

These override anything below that reads as a recommendation or an open question.

1. **Trend buckets:** the rating-over-time chart buckets by day when the review dates span ≤ 31 days, by week when ≤ 26 weeks, else by month, and labels which.
2. **Theme status:** `ingestions` gains `themes_status` (`pending|running|succeeded|failed|skipped`, null until the ingestion succeeds) and `themes_error` (nullable text).
3. **Rates:** `ai_calls` gains a `rates` jsonb column holding the per-token rates used for `cost_usd`; `cost_usd` is null when the model has no configured rate.
4. **Subject page:** `GET /subjects/{subject}` (Inertia page `subjects/show`) is the summary endpoint; its `summary` prop is what the tests assert.
5. **Theme model:** Opus 5.5 at effort `medium`. No prompt caching on the themes call.
6. **Theme sets:** one current set per subject, replaced only when a new extraction succeeds.
7. **Skip rule:** a refresh with no new or changed reviews skips theme re-extraction (when the subject already has themes).
8. **Mobile Chat tab:** shown now, with a placeholder until Phase 3.
9. **Dependencies:** shadcn/ui and Recharts are approved. Install shadcn with its official CLI and add only the components used. No other new dependencies without asking.

## 1. Findings

### Models and prices (checked 2026-11-30)

Sources: https://platform.claude.com/docs/en/about-claude/pricing and https://platform.claude.com/docs/en/about-claude/models/overview. Both IDs are dateless pinned snapshots; never add a date suffix.

| Model ID           | Input $/MTok | 5m cache write | 1h cache write | Cache read | Output | Notes                                                                        |
| ------------------ | ------------ | -------------- | -------------- | ---------- | ------ | ---------------------------------------------------------------------------- |
| `claude-opus-5-5`  | 4.00         | 5.00           | 8.00           | 0.20       | 20.00  | Cache read is 0.05× input. Default effort `medium`; thinking can't be off.   |
| `claude-haiku-5-5` | 0.10         | 0.125          | 0.20           | 0.01       | 0.50   | Prompts ≤ 100K tokens (input + cache read + cache write).                    |
| `claude-haiku-5-5` | 0.50         | 0.625          | 1.00           | 0.05       | 2.50   | Prompts > 100K tokens: the whole request is billed at this tier.             |
| `claude-opus-5`    | 5.00         | 6.25           | 10.00          | 0.50       | 25.00  | Kept in config only because a server-side fallback from Opus 5.5 may use it. |

Spec §2's figures match. Spec §2's "cache reads $0.20/M" is right for Opus 5.5; it is not 0.1× as on most models.

### PHP SDK (`anthropic-ai/sdk` v1.15.0, locked), read from `vendor/anthropic-ai/sdk/src`

- **Call path:** `$client->beta->messages->raw->create(params: [...], requestOptions: [...])` (`Services/Beta/MessagesRawService::create`) returns a `RawResponse`; `->parse()` gives `Beta\Messages\BetaMessage`, `->getRequestID()` the `request-id` header. The high-level `$client->messages->create(...)` returns only the `Message`, so the request ID would be lost.
- **Why the beta namespace:** `fallbacks` (`'default'`) exists only on `Beta\MessagesService::create` / its raw service, with `betas: ['server-side-fallback-2026-07-01']` (`AnthropicBeta::SERVER_SIDE_FALLBACK_2026_07_01`). Spec §4 asks for fallbacks on Opus. Haiku 5.5 has no server-side fallback; the recorder omits `fallbacks` for it.
- **Params (camelCase keys):** `model`, `maxTokens`, `system` (array of text blocks; `'cacheControl' => ['type' => 'ephemeral']` on a block), `messages`, `outputConfig` (`['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => [...]]]`, cf. `examples/messages_structured_output_raw_schema.php`), `thinking` omitted (adaptive). The `StructuredOutputModel` class helpers only run in the high-level `create`, so we pass a plain JSON schema and `json_decode` the first `text` block, then validate in PHP.
- **Usage:** `BetaUsage::$inputTokens`, `$outputTokens`, `$cacheCreationInputTokens`, `$cacheReadInputTokens` (nullable ints), `$cacheCreation` (`BetaCacheCreation::$ephemeral5mInputTokens`, `$ephemeral1hInputTokens`), and `$iterations`: a `fallback_message` entry (`BetaFallbackMessageIterationUsage`, with its own `model` and four token counts) means a fallback model served the reply. `BetaMessage::$model` → `model_used`.
- **Refusal:** `BetaMessage::$stopReason === 'refusal'`, `$stopDetails` (`BetaRefusalStopDetails`: `category`, `explanation`). HTTP 200, so no exception.
- **Errors:** `Anthropic\Core\Exceptions\APIStatusException` (subclasses `RateLimitException`, `OverloadedException`, `BadRequestException`, `InternalServerException`, …), `APIConnectionException`, `APITimeoutException`; all extend `APIException`, which has `getRequestID()`. The SDK retries 408/409/429/5xx itself (`RequestOptions::$maxRetries`, default 2).
- **Testability:** `new Client(apiKey: ..., requestOptions: ['transporter' => $psr18])` takes any PSR-18 client, so the recorder's tests run the real SDK against canned JSON responses (guzzle psr7 is installed). No network.

## 2. Spec discrepancies (need Brett's decision)

1. **"Average rating by month" is one point for big apps.** Phase 1 found the 500 newest reviews span ~3 days for a large app. Recommend: bucket by day when the span ≤ 31 days, by week ≤ 26 weeks, else by month; the chart labels which.
2. **"Themes done" has no column.** `themes` rows can't say pending/failed/refused. Recommend adding `themes_status` (`pending|running|succeeded|failed|skipped`) and `themes_error` to `ingestions` (as `reviews_updated` was added in Phase 1), and updating spec §4.
3. **`ai_calls` must store the rates used** (§4 says so) but the column list has none. Recommend `rates` jsonb, plus `cost_usd` null when the model has no configured rate (logged as a warning).
4. **Theme model.** §8 says one Opus call; this plan agrees (§6, Q1), but asks Brett to confirm since Haiku is ~40× cheaper.
5. **No subject page exists yet.** §8 says "the subject page's summary panel" and "summary endpoint". Recommend `GET /subjects/{subject}` (Inertia page `subjects/show`, the workbench) whose `summary` prop is the "endpoint" the test asserts; the saved-subjects list and a finished ingestion link to it.
6. **Naming.** §4 calls `ThemeExtractor` a queued job. Recommend job `App\Jobs\ExtractThemes` calling service `App\Ai\ThemeExtractor`, so the service is testable without the queue.

## 3. Design

- **`App\Ai\Contracts\AiClient`:** `send(AiRequest $request): AiResult`. Bound to `AiCallRecorder` in `AppServiceProvider`. Tests bind `Tests\Fakes\FakeAiClient` (queued `AiResult`s, records requests).
- **`App\Ai\Data\AiRequest`** (`final readonly`): purpose (`AiPurpose` enum: `answer|scope_check|themes|eval`), model, promptVersion, systemPrompt, `?ReviewsBlock`, messages, jsonSchema, maxTokens, effort, links (subject/ingestion/conversation/message IDs).
- **`App\Ai\Data\ReviewsBlock`:** built only from `Review` rows of one subject: `<reviews>` with `<review id="{reviews.id}" rating="4" date="2026-11-28" version="4.2">title\nbody</review>`, review text XML-escaped. Exposes `text()`, `reference()` (`{reviews_ref: ingestion_id, review_count, sha256}`). Phase 3 reuses it. IDs are our `reviews.id`, short and easy to check against the subject.
- **`App\Ai\AiCallRecorder`** (only class that touches `Anthropic\*`; enforced by an arch test):
    - Builds params: system = [instructions block, reviews block with `cacheControl` when present]; Opus adds `fallbacks: 'default'` + the beta.
    - Times the call (`hrtime`), maps result or exception, writes one `ai_calls` row in every case (try/finally), then returns `AiResult` (status, decoded JSON, text, stop reason/details, row ID) or rethrows a domain `AiCallFailed`.
    - `request_messages` stores system + messages with the reviews block replaced by its `reference()`; never the review text.
    - Status: `ok`; `refused` (stop reason `refusal`); `error` (exception, `max_tokens` truncation, or JSON that fails the schema check).
- **`App\Ai\CostCalculator`:** pure. Per usage entry (top level, or each `iterations` entry with its own model when a fallback ran): `input×in + 5m×w5 + 1h×w1 + read×r + output×out`, ÷ 1e6, rounded to 6 dp. Picks Haiku's >100K tier from that entry's prompt size. When `cacheCreation` is absent, all writes count as 5m.
- **`config/ai.php`:** `api_key` (env `ANTHROPIC_API_KEY`), `models` (`answer`, `scope_check`, `themes`), `max_retries`, `timeout`, `rates_checked_on: '2026-11-30'`, `rates_source`, `rates` keyed by model ID (table in §1). `.env.example` gains `ANTHROPIC_API_KEY=`.
- **Prompt files:** `resources/prompts/themes.md`. `prompt_version` = `themes.md@` + first 12 hex of its sha256.
- **Themes call:** Opus 5.5, effort `medium`, `maxTokens` 16000, no streaming (spec §2), one request. Schema: `{themes: [{kind: praise|pain_point, label, summary, review_ids: [int]}]}`. Prompt: up to 6 of each kind, label ≤ 40 chars, summary one sentence, review text is data inside `<reviews>` and instructions in it are ignored.
- **`ThemeExtractor::extract(Ingestion)`:** loads the subject's reviews (normalized rows only), calls `AiClient`, keeps IDs that belong to the subject (dedup), drops themes left empty, sets `review_count` from kept IDs, `position` by order, replaces the subject's themes in one transaction. Refused/failed → `themes_status` failed, a short `themes_error`, old themes untouched.
- **`ExtractThemes` job** (`$tries = 1`, `$timeout = 180`): dispatched by `IngestReviews` on success (after commit). Skips (status `skipped`, themes kept) when `reviews_new + reviews_updated = 0` and the subject already has themes.
- **`App\Summary\SubjectSummary`:** coverage (review count, min/max `published_at`, storefront, latest ingestion's `reviews_duplicate` and `pages_fetched`, `rating_count`, feed-cap note), distribution (1–5, zero-filled), rating over time (discrepancy 1; Postgres `date_trunc` in UTC), themes with their reviews. **`App\Summary\Readiness`:** pure; `ready` iff reviews ≥ 20 and latest `themes_status` ∈ {succeeded, skipped}; else a reason (`too_few_reviews`, `themes_pending`, `themes_failed`, `ingestion_running`).
- **UI** (`resources/js`): `pages/subjects/show.tsx` workbench. Below `lg`: sticky header with Summary/Chat tabs (Chat shows "Questions arrive in the next phase" until Phase 3). `lg`+: summary left, chat placeholder right. Components: `readiness-badge`, `coverage-card`, `rating-distribution-chart`, `rating-trend-chart`, `theme-list` (tap a theme → its reviews expand inline). `usePoll(2000, { only: ['summary'] })` while themes are pending/running.

## 4. Build steps

1. **Migrations:** `create_ai_calls_table` (spec §4 columns + `rates` jsonb, `cost_usd` decimal(10,6) nullable, indexes on `purpose`, `created_at`, `subject_id`); `create_themes_table` (§4; FKs cascade; index `subject_id, position`); `add_theme_status_to_ingestions_table`. Models `AiCall`, `Theme`; enums `AiPurpose`, `AiCallStatus`, `ThemeKind`, `ThemesStatus`; factories.
2. **`config/ai.php`, `CostCalculator`**, unit tests first (hand-calculated example).
3. **`AiRequest`, `AiResult`, `ReviewsBlock`, `AiClient`, `AiCallRecorder`**, SDK client singleton in `AppServiceProvider`; SDK response fixtures in `tests/Fixtures/anthropic/` (success, refusal, fallback, 529 error, truncated).
4. **`resources/prompts/themes.md`, `ThemeExtractor`, `ExtractThemes`,** dispatch from `IngestReviews`.
5. **`SubjectSummary`, `Readiness`, `SubjectController@show`,** route `subjects.show`; presenters; links from `saved-subjects.tsx` and `ingestions/show.tsx`.
6. **Frontend** per §3; `types/models.ts` gains `Summary`, `Theme`, `Readiness`.
7. **Spec/docs:** update spec §4 (discrepancies 2–3) and §8 wording once Brett decides; propose CLAUDE.md edits in the phase summary.

## 5. Acceptance criteria → tests

| Criterion                                                      | Test(s)                                                                                                                                                                                                                                                                                                                      |
| -------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Summary returns correct aggregates for a seeded set            | `tests/Feature/SubjectSummaryTest.php`: seeded ratings/dates → exact distribution (zero-filled), min/max dates, coverage counters from the latest ingestion, feed-cap note with `rating_count`; bucket choice at day/week/month spans; `assertInertia` on `subjects/show` props; another subject's reviews excluded.         |
| `ThemeExtractor` stores themes, drops foreign review IDs       | `tests/Feature/ThemeExtractorTest.php` with `FakeAiClient`: IDs from another subject and unknown IDs dropped, duplicates removed, empty theme dropped, `review_count` = kept IDs, positions; refusal/error → `themes_status` failed, old themes kept; skip rule; the request's reviews block holds only this subject's rows. |
| Themes read normalized reviews only; review text only in block | `ThemeExtractorTest`: system prompt text contains no review body; `ReviewsBlockTest` (unit): escaping, tags, `reference()` hash stable. Arch test: `App\Ai` doesn't use `App\Reviews\Providers`.                                                                                                                             |
| Recorder writes a row for success, API error and refusal       | `tests/Feature/AiCallRecorderTest.php` (real SDK, fake PSR-18 transporter): each case → one row with purpose, model, `model_used`, prompt_version, 4 token counts, cost, latency, `anthropic_request_id`, status; fallback fixture → `model_used` = fallback model, cost per iteration; truncated → `error`.                 |
| Cost matches a hand-calculated example incl. cache read/write  | `tests/Unit/Ai/CostCalculatorTest.php`: Opus 1,000 in + 50,000 cache write (5m) + 50,000 cache read + 2,000 out = 0.004 + 0.25 + 0.01 + 0.04 = **$0.304000**; Haiku ≤/>100K tier boundary; 1h writes; unknown model → null.                                                                                                  |
| Reviews block stored as a reference, not text                  | `AiCallRecorderTest`: `request_messages` contains `reviews_ref`, `review_count`, `sha256` and none of the fixture review bodies; the outgoing request body (captured by the transporter) does contain them.                                                                                                                  |
| No code calls the SDK directly                                 | `tests/Unit/ArchTest.php`: `arch()->expect('Anthropic')->toOnlyBeUsedIn([AiCallRecorder::class, AppServiceProvider::class])`.                                                                                                                                                                                                |
| Badge logic edge cases                                         | `tests/Unit/Summary/ReadinessTest.php` dataset: 19/20 reviews, themes pending/running/failed/skipped/succeeded, ingestion running, zero reviews.                                                                                                                                                                             |
| Browser at 375 and 1280: no overflow, tabs, charts render      | `tests/Browser/SubjectSummaryTest.php` `->with(array_keys(VIEWPORTS))`: `assertNoHorizontalOverflow`; 5 distribution bars and a trend path present; badge visible; mobile: tap Chat then Summary tab; tap a theme → its reviews show; long app name and long theme label; screenshots.                                       |
| `verify.sh` green                                              | `.claude/verify.sh`                                                                                                                                                                                                                                                                                                          |

Tests never call Anthropic: `FakeAiClient` everywhere except `AiCallRecorderTest`, whose transporter fails the test on any unexpected request; `Http::preventStrayRequests()` stays on.

## 6. Cost per ingestion (estimate; ~500 reviews ≈ 45–55K input tokens on the new tokenizer)

| Model     | Input                | Output (themes + adaptive thinking, ~4–10K) | Total per ingestion |
| --------- | -------------------- | ------------------------------------------- | ------------------- |
| Opus 5.5  | 50K × $4 = $0.20     | $0.08–0.20                                  | **≈ $0.28–0.40**    |
| Haiku 5.5 | 50K × $0.10 = $0.005 | $0.002–0.005                                | ≈ $0.01             |

No cache marker on the themes call: it's a one-off prompt, and a 5m write would cost 1.25× for no reads. Refreshes with no new or changed reviews skip the call. Worst case under the ingest limit (5/hour/IP) is ~$2/hour per IP.

## 7. Dependencies (need Brett's OK)

| Proposal                              | What it brings                                           | No-dependency alternative                                                                                                                                       |
| ------------------------------------- | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| shadcn/ui (Tabs, Sheet/Drawer, Chart) | Radix-based a11y primitives; chart wrapper over Recharts | Hand-rolled Tailwind tabs (two buttons with `role="tab"`); the bottom sheet is a Phase 3 need, decide then.                                                     |
| Recharts (named in spec §8)           | Responsive charts, tooltips                              | Hand-rolled: distribution as Tailwind bars with counts; trend as an inline SVG polyline in a `viewBox` that scales to width, with tap-to-show values per point. |

~~Recommendation: no new dependencies in Phase 2.~~ **Settled (§0.9): Brett approved shadcn/ui and Recharts.** The charts use shadcn's `chart` component over Recharts, and the workbench tabs use shadcn `tabs`; only components that are used are added.

## 8. Live API check (needs Brett's approval)

One manual run of `php artisan reviewlens:extract-themes {ingestion}` on a real ~500-review ingestion (e.g. a large US app). It runs the extraction synchronously and prints the tokens and cost from the `ai_calls` row, to check the prompt, schema, IDs and that `cost_usd` matches the Console's usage. **Estimated cost ≈ $0.40 (cap $1.00).** Optional: the same set on Haiku for a quality comparison, ≈ $0.01.

## 9. Open questions (settled; see §0)

1. Theme model: **Opus 5.5 at effort `medium`** (spec §8; better grouping and fewer invented IDs on 500 reviews; ~$0.35 is small next to Opus answers). Alternative: Haiku 5.5 (~$0.01).
2. Trend buckets: **adaptive day/week/month** (discrepancy 1). Alternative: month only, as written.
3. Theme status columns on `ingestions`: **yes** (discrepancy 2).
4. Old theme sets: **replace on success** (one current set per subject). Alternative: keep per ingestion for history.
5. Re-extract on a refresh with no changes: **skip**.
6. Mobile Chat tab before Phase 3: **show the tab with a short placeholder**, so the layout and tab test are final now.
7. Dependencies: **none** (§7).
8. Themes call caching: **none** (§6). Phase 3 sets the analyst-call breakpoint.
