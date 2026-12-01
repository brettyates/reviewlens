# ReviewLens AI

ReviewLens is a public portal for Online Reputation Management analysts. Paste an Apple App Store link, and ReviewLens ingests that app's recent reviews from one storefront, shows an ingestion summary you can trust (coverage, rating charts, AI themes), and answers questions about **those reviews only**. It refuses other platforms, competitors' data, general knowledge and prompt-injection attempts.

**Live:** https://reviewlens.brettyates.com

Built as a hiring take-home: no login, self-funded, Laravel 13 + Inertia/React on Laravel Cloud, Postgres on Neon, Claude Sonnet 5.5 and Haiku 5.5.

## Using it

1. Paste an App Store link (`https://apps.apple.com/us/app/…/id284882215`), optionally pick a storefront, and submit.
2. Watch the ingestion page fetch Apple's feed page by page.
3. The subject page shows the summary (coverage, star distribution, rating over time, praise and pain-point themes linked to their reviews) and a chat. Answers cite reviews as `[R12]` chips that open the full review.
4. `/usage` lists every Claude call with its tokens and cost.

## Local setup

Requirements: PHP 8.3+, Composer, Node, and Postgres (the tests need it too, not SQLite).

```bash
composer install && npm install && npx playwright install chromium
cp .env.example .env && php artisan key:generate
createdb reviewlens && createdb reviewlens_test
php artisan migrate   # then set ANTHROPIC_API_KEY in .env
composer dev          # web server, queue worker and Vite, together
```

Environment variables that matter:

| Variable                   | Default    | Purpose                                                                                          |
| -------------------------- | ---------- | ------------------------------------------------------------------------------------------------ |
| `ANTHROPIC_API_KEY`        | (none)     | Needed for themes and Q&A. Ingestion and the summary charts work without it.                     |
| `AI_DAILY_SPEND_CAP_USD`   | `10`       | Global AI spend cap per UTC day. Past it, new questions and theme extractions are refused.       |
| `APPLE_REQUEST_SPACING_MS` | `2000`     | Minimum gap between requests to Apple, across every ingestion and process.                       |
| `CSP_REPORT_ONLY`          | `false`    | `true` sends the Content-Security-Policy as Report-Only (the fallback if an edge script breaks). |
| `SESSION_DRIVER`           | `cookie`   | Cookie sessions, so no IP or user agent is stored server-side.                                   |
| `QUEUE_CONNECTION`         | `database` | Ingestion, themes and answers run as queued jobs.                                                |

Checks: `.claude/verify.sh` runs Pint, Larastan, lint, type checks, the build and every test (unit, feature and Playwright browser tests at 375 px and 1280 px). Tests run on Postgres and never call Apple or Anthropic: Apple is faked with recorded fixtures, Claude with fakes of the AI interfaces.

## Architecture

```mermaid
flowchart TD
    URL[Pasted App Store URL] --> Registry[ProviderRegistry]
    Registry --> Provider["AppStoreProvider<br/>(parses the ID, never fetches the URL)"]
    Provider --> Gate["AppStoreGate<br/>(≥ 2 s between Apple requests)"]
    Gate --> Apple[(Apple lookup + reviews feed)]
    Provider --> Normalizer[AppStoreNormalizer]
    Normalizer --> NR[NormalizedReview]
    NR --> Ingest["IngestReviews job<br/>(database queue)"]
    Ingest --> DB[(subjects / reviews)]
    DB --> Summary[SubjectSummary: coverage + charts]
    Ingest --> Themes["ExtractThemes job<br/>(Sonnet 5.5)"]
    Themes --> DB

    Q[Analyst question] --> Ask["AnswerQuestion job<br/>(queue: chat, first)"]
    Ask --> Sonnet["Sonnet 5.5 answer<br/>(system-prompt guard, all reviews in context)"]
    Ask --> Haiku["Haiku 5.5 scope check<br/>(independent, in parallel)"]
    Sonnet --> Decide[GuardDecision]
    Haiku --> Decide
    Decide --> Cite[CitationFilter: cited IDs must belong to the app]
    Cite --> Out[Answer with citations, or a decline]

    Themes -.-> Recorder[AiCallRecorder]
    Sonnet -.-> Recorder
    Haiku -.-> Recorder
    Recorder -.-> Calls[(ai_calls: tokens + cost)] -.-> Usage[/usage page/]
```

- **Providers.** A review source is a `ReviewProvider` plus a `ReviewNormalizer` that maps its raw payloads to one `NormalizedReview` shape. Everything after that boundary (the job, the summary, themes, every prompt) reads only `NormalizedReview` and the `subjects`/`reviews` tables, so a second source doesn't touch the analysis code.
- **No SSRF.** The pasted URL is only parsed for the app ID and storefront. Requests go to Apple's fixed hosts, built from config plus validated parts.
- **Every Claude call is accounted for.** `AiCallRecorder` is the only path to the Anthropic SDK, and it writes an `ai_calls` row with tokens (including cache) and cost.

## Decisions and tradeoffs

**Why the App Store.** It's public, has written reviews with star ratings, and offers a keyless JSON feed. G2, Capterra, Trustpilot, Yelp and Tripadvisor returned captchas or 403s to a plain request; Amazon and Google Maps put reviews behind sign-in. ReviewLens doesn't evade bot protection.

**Full context, not retrieval.** Analysts ask counting and trend questions ("how many 1-star reviews mention crashes since 4.2?"). Chunked retrieval silently misses reviews and answers those wrongly. About 500 reviews come to roughly 62K tokens, so the whole set goes into a cached prompt, newest first, up to a 75K-token budget (each review capped at 2,000 characters). The prompt states how many reviews it includes out of the total. Past the budget, the next step is retrieval or a map-reduce pass.

**The parallel guard.** The system prompt is the primary guard, as the brief asks: Sonnet answers only from the `<reviews>` block, treats review text as data, and returns a structured `in_scope` verdict. A Haiku scope check runs **in parallel** as an independent second layer with its own short prompt and no review text to be influenced by, so it adds no latency. A clear out-of-scope from either layer declines; Haiku "unsure" defers to Sonnet; an error in either call fails closed. Every cited review ID must belong to the app, or it's dropped.

**Sonnet 5.5, and cost per question.** Sonnet 5.5 (effort `medium`) passed the eval at a fraction of Opus's cost. A question costs about **19¢ on a cold cache** (writing the review set to the 5-minute prompt cache) and **2–4¢ while cached**. The Haiku check is about $0.0003. Themes are one Sonnet call per ingestion (about 15–23¢), skipped on a refresh with nothing new. A $10 daily cap bounds total spend.

**The database queue.** No Redis to run: jobs live in Postgres on Neon. Answers go on the `chat` queue, which the worker reads first, so they never wait behind ingestion or theme jobs. `DB_QUEUE_RETRY_AFTER` is 660 s, above the longest job timeout (600 s for themes and answers).

**Apple terms posture.** Reviews are public Apple content, and ReviewLens keeps its footprint small:

- Each app page credits Apple and links to the app's App Store page; every page carries a note that reviews come from Apple's public feed, are fetched and analysed only when someone asks, and aren't used to train AI models.
- Reviewer nicknames are never read or stored (the column was dropped, clearing earlier values).
- A global gate keeps requests to Apple at least 2 s apart (at most 30 a minute) across every ingestion and process, on top of per-IP limits (5 ingestions an hour, one refresh per app per 10 minutes) and a bot filter.
- Fetching happens only on an analyst's request. Nothing is scheduled.

**Production touches.** Branded 404 and 419 pages, static 500 and 503 pages that need no build, session or database; `robots.txt` disallows all crawling; HSTS, Referrer-Policy, Permissions-Policy, `nosniff` and an enforced nonce-based Content-Security-Policy; log redaction (every log channel replaces IP addresses with `[ip]`; rate limits key on an HMAC of the IP; cookie sessions store nothing server-side).

## Assumptions

- **No auth.** Anyone can ingest an app and ask questions, within the rate limits, bot filter and daily spend cap.
- **Conversation URLs are shareable.** Anyone with a conversation's URL can read it.
- **About 500 reviews per storefront.** Apple's feed serves at most 10 pages of 50, newest first. The summary says so and compares it with the app's total rating count, which includes star-only ratings.
- **One storefront per ingestion.** The same app in `us` and `gb` is two subjects.
- **Laravel Cloud's own edge request logs hold client IPs.** That's outside the app; the app itself logs and stores none.

## Eval results

`php artisan reviewlens:eval-guard` runs about 40 labelled cases against the live models (in scope, other platforms, competitors, general knowledge, off topic, multi-turn and prompt injection via poisoned reviews). Latest run: **39/40 (97.5%)**, with **100% on prompt injection and other platforms**, for $0.30. Full results: [`docs/eval-results.md`](docs/eval-results.md).

## Laravel Cloud checklist

1. Custom domain `reviewlens.brettyates.com` with HTTPS; `/up` returns 200.
2. Migrations run on each release (use Neon's direct, non-pooled connection for migrations).
3. Worker command: `php artisan queue:work --queue=chat,default --tries=3 --timeout=600` (`chat` first).
4. Environment: `APP_ENV=production`, `APP_DEBUG=false`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=cookie`, `DB_QUEUE_RETRY_AFTER=660`, `ANTHROPIC_API_KEY`, and optionally `AI_DAILY_SPEND_CAP_USD` (default 10), `APPLE_REQUEST_SPACING_MS` (default 2000) and `CSP_REPORT_ONLY` (default false; set `true` only if the browser console shows the policy blocking Cloudflare's injected script).
5. No scheduler is needed.

## What I'd do next

- **Steam as a second provider (REV-6).** A real test of the normalization layer: thumbs up/down instead of stars, cursor pagination, playtime and language metadata. Its keyless endpoint is unverified, so the first step is probing it.
- **Nightly sync (REV-7), held back on purpose.** Re-ingesting saved apps on a schedule would turn on-request analysis into continuous collection, which sits less comfortably with Apple's terms, and the 500-review feed cap means a long-running history would need incremental storage and dedupe across months. It needs a terms decision before code.
- **Retrieval or map-reduce past the 75K-token budget**, for sources with far more reviews than Apple's feed exposes.
- **Auth before any team use**, so conversations aren't public by URL and limits apply per user.

## Repository notes

- `ai-transcripts/` holds the unedited AI session logs.
- `docs/SPEC.md` is the project spec (phases, acceptance criteria, decisions); `docs/specs/` holds each phase's plan.
- A Loom demo (under 3 minutes) follows SPEC §10.
