# Phase 4 plan: deploy checks, Apple-terms mitigations, production touches and README (REV-5)

Status: approved by Brett with the settled decisions in §0 · Spec: `docs/SPEC.md` §1 (brief table), §3, §4, §6, §8 (Phase 4, items 1–6), §10 · Branch: `spec/reviewlens` (cut from `main` after Phases 1–3) · Builds on `docs/specs/phase-3-qa-plan.md`

## 0. Settled decisions (Brett, 2026-12-01)

These override anything below that differs.

1. **Nicknames: drop the column.** A migration drops `reviews.author_display`, which clears the stored values. `authorDisplay` leaves `NormalizedReview`, the normalizer, models, factories and presenters. The existing tests that asserted a nickname is stored are changed to assert it is **not** stored (an approved change of requirement, not a weakening).
2. **Apple gate: 2 s spacing**, not 3.2 s, so at most 30 requests a minute. It's a cache lock on the database cache store in `AppStoreClient`, covering feed pages, retries and lookups made during web requests; a web-request lookup waits at most 5 s. The spacing is config (`config/reviews.php`, env `APPLE_REQUEST_SPACING_MS`, default 2000). The ingest job timeout is raised to fit.
3. **CSP: enforced**, with a nonce from `Vite::useCspNonce()` and inline styles allowed, plus HSTS, Referrer-Policy, Permissions-Policy and X-Content-Type-Options. `CSP_REPORT_ONLY=true` switches the policy to Report-Only as the fallback if Cloudflare's injected script breaks. Vite dev and HMR must keep working locally.
4. **Sessions:** `SESSION_DRIVER=cookie` is already set on Laravel Cloud, so no session code changes. The README checklist says cookie sessions and `.env.example` reflects it.
5. **Everything else as planned below:** branded 404/500/503 pages, robots.txt disallow all, log redaction, Apple credit and link, the site note, and the README (SPEC §8 Phase 4 item 3, the Apple terms posture, what's next incl. REV-6 Steam and REV-7 nightly sync caveats, and the Cloud checklist: worker `queue:work --queue=chat,default --tries=3 --timeout=600`, `DB_QUEUE_RETRY_AFTER=660`, `ANTHROPIC_API_KEY`, optional `AI_DAILY_SPEND_CAP_USD`, `APPLE_REQUEST_SPACING_MS`, `CSP_REPORT_ONLY`, cookie sessions).
6. **Doc edits approved:** `docs/SPEC.md` (§3, §4 and wherever nicknames or the Apple cap appear) and `CLAUDE.md` (the data and provider lines that mention nicknames; the Apple gate in the invariants).

## 1. Findings (checked 2026-12-01 00:09 UTC, read-only)

### Production (`curl -sI` with a Chrome User-Agent)

- `/` → **HTTP/2 200** over HTTPS, behind Cloudflare (`server: cloudflare`). `/up` → 200. `/subjects/999999` → 404. `/usage` → 500 at 00:09, then 200 a minute later (the Phase 3 deploy was still migrating). One saved subject exists (Gritty Kids, `us`).
- Headers present: `x-frame-options: deny`, `x-content-type-options: nosniff` (added at the edge, not by the app; Laravel sets neither), `cache-control: no-cache, private`, secure/httponly/lax cookies.
- Headers missing: `Strict-Transport-Security`, `Content-Security-Policy`, `Referrer-Policy`, `Permissions-Policy`.
- `/robots.txt` serves the starter kit's allow-all (`Disallow:` empty).
- The 404 and 500 pages are Laravel's unbranded defaults (`<title>Not Found</title>`, `<title>Server Error</title>`).
- The home page HTML has one inline `<script>` that **Cloudflare injects** (bot-management JS detection, `/cdn-cgi/challenge-platform/…`) and one inline `<style>` from `@fonts` (`@font-face`). Vite assets are same-origin module scripts; Inertia's page data is a non-executing `<script type="application/json">`. App icons load from `is1-ssl.mzstatic.com`.

### CI

`gh run list --branch main --limit 3`: all three `tests` runs **success** (PR #4 merge 00:06, PR #3, PR #2).

### Current state of each item

| Item                | State                                                                                                                                                                                                                                                                                                                                                                                                       |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Error pages         | `ErrorPage` + `pages/error.tsx` cover only 403 (`BlockBots`) and 429 (rate limits). 404, 419, 500, 503 fall through to Laravel's defaults.                                                                                                                                                                                                                                                                  |
| Security headers    | None set by the app.                                                                                                                                                                                                                                                                                                                                                                                        |
| Log redaction       | Per-IP limits already key on `hash_hmac(ip, app.key)`. No `Log::` call carries an IP. **But** `SESSION_DRIVER=database` writes `ip_address` and `user_agent` to `sessions` on every request.                                                                                                                                                                                                                |
| Apple credit / link | Subject header says "App Store, {country}" with no link; no Apple credit anywhere. No store URL is stored (buildable from `external_id` + `locale`).                                                                                                                                                                                                                                                        |
| Reviewer nicknames  | `AppStoreNormalizer` reads `author.name` → `NormalizedReview::$authorDisplay` → `reviews.author_display`. Also in `Review::attributesFrom()`/`hasContent()`, `SubjectSummary` and `ConversationPresenter` (sent as `author`), `types/models.ts`, `ReviewFactory`, `EvalGuardCommand`. **Not** in `ReviewsBlock`, any prompt, the normalizer's metadata or any rendered component, so nothing depends on it. |
| Apple request cap   | None global. `AppStoreClient` retries 429/5xx; `IngestReviews` sleeps 750 ms between pages (≈ 11 requests in ~8 s per ingestion). Lookups also run in the web request (`IngestionController`, `RefreshSubjectController`). Only per-IP limits (5 ingests/hour) bound the total.                                                                                                                             |
| Site note           | None.                                                                                                                                                                                                                                                                                                                                                                                                       |
| README              | Missing (no `README.md` at the root). `ai-transcripts/` holds only `.gitkeep`; never touched.                                                                                                                                                                                                                                                                                                               |
| Scheduler           | Nothing scheduled (`routes/console.php` has only `inspire`), so no scheduler is needed.                                                                                                                                                                                                                                                                                                                     |
| Queue               | `DB_QUEUE_RETRY_AFTER` defaults to 660 in `config/queue.php`. Every job sets `$tries = 1` and its own `$timeout` (ingest 120, themes 600, answer 600), which override the worker flags.                                                                                                                                                                                                                     |

## 2. Laravel Cloud checklist for Brett (✓ verified from outside · ? can't verify from outside)

1. ✓ Custom domain `reviewlens.brettyates.com` with HTTPS; `/up` 200.
2. ✓ Migrations run on deploy (Phase 3's tables are live: `/usage` renders).
3. ? Worker command exactly `php artisan queue:work --queue=chat,default --tries=3 --timeout=600` (`chat` first). `--tries` is a no-op today (jobs set `$tries = 1`) but harmless.
4. ? `DB_QUEUE_RETRY_AFTER=660` (the config default already is 660; set it anyway so it's explicit).
5. ? `ANTHROPIC_API_KEY` set (indirect evidence: a subject exists; themes status not checked).
6. ? `AI_DAILY_SPEND_CAP_USD` (optional; default 10). `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `APP_ENV=production`, `APP_DEBUG=false` (the 500 page showed no stack trace, so debug looks off).
7. ? **New this phase:** `SESSION_DRIVER=cookie` (see step 6), then deploy.
8. ? Trusted proxies: the app trusts `*`, which assumes only Cloud's proxy can reach the app. Cloudflare sits in front: confirm `request()->ip()` is the client, not a Cloudflare edge address. Check: from two different networks (Wi-Fi and phone hotspot), each gets its own 5-per-hour ingest budget.
9. No scheduler needed.

## 3. Recommendations

- **Nicknames: drop, don't hash.** Nothing reads them, de-duplication keys on the review ID, and a hash of a short nickname is reversible by dictionary, so it's still personal data. Remove `authorDisplay` from `NormalizedReview` and the provider contract, stop reading `author.name`, and add a migration that drops `reviews.author_display` (which also clears the stored values on production).
- **Apple cap: a global spacing gate in the client, not job middleware.** `AppStoreGate` uses `Cache::lock('app_store:gate')` plus a `app_store:next_at` timestamp on the database cache store (Neon, already shared by web and worker): each request waits until `next_at`, then sets `next_at = now + 3.2 s`. That allows at most 19 requests in any 60 s window, across all ingestions and both processes. It's attached as a Guzzle `mapRequest` middleware in `AppStoreClient`, so every retry passes the gate too. A fixed-window `RateLimiter` allows a 2× burst across a window edge, and `RateLimited` job middleware wouldn't cover lookups (they run in web requests) or pages inside one job. In a web request (lookup), wait at most 5 s, then show "The App Store is busy. Try again in a minute." In the job, wait as long as needed; raise `IngestReviews::$timeout` to 300 (still under 660). One ingestion becomes ~35 s instead of ~8 s.
- **Security headers:** a `SecurityHeaders` middleware on the web group: `Strict-Transport-Security: max-age=31536000` (no preload), `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()`, `X-Content-Type-Options: nosniff`, and CSP `default-src 'self'; script-src 'self' 'nonce-{n}'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://*.mzstatic.com; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'` with `Vite::useCspNonce()`. `'unsafe-inline'` for styles is the pragmatic cost of `@fonts` and Recharts' inline styles. Skipped while Vite runs hot (local dev). Risk: Cloudflare's injected script; Cloudflare reuses a nonce it finds in `script-src`, but verify in Chrome's console after deploy (step 13). Fallback: ship `script-src` as `Content-Security-Policy-Report-Only` and enforce the rest.
- **Error pages:** Inertia `error` page for 404, 419 (expired form: "Reload and try again") and existing 403/429 via `withExceptions()->respond()`; static Blade `errors/500.blade.php` and `503.blade.php` with no Vite, session or DB dependency, since a 500 may mean those are what failed.
- **Logs:** cookie sessions remove the only stored IP. Add a Monolog processor (`tap` on `single`/`stack`) that replaces IPv4/IPv6 literals with `[ip]` as a backstop. Laravel Cloud's own edge request logs hold IPs; that's outside the app and the README says so.

## 4. Build steps

1. **Nicknames.** `app/Reviews/Data/NormalizedReview.php`, `AppStoreNormalizer.php`, `Models/Review.php` (fillable, `attributesFrom`, `hasContent`), `Summary/SubjectSummary.php`, `Http/Presenters/ConversationPresenter.php`, `resources/js/types/models.ts`, `database/factories/ReviewFactory.php`, `Console/Commands/EvalGuardCommand.php`; migration `2026_12_01_000001_drop_author_display_from_reviews.php` (`down()` re-adds a nullable column, empty). Fixtures stay as they are (already "Reviewer N"; the field is simply ignored).
2. **Apple gate.** `app/Reviews/Providers/AppStore/AppStoreGate.php`; `AppStoreClient` adds the middleware and maps a gate timeout to `ProviderUnavailable`; `config/reviews.php` adds `min_interval_ms` (3200) and `web_max_wait_seconds` (5); `IngestReviews::$timeout = 300`.
3. **Apple credit and link.** `ReviewProvider::subjectUrl(SubjectRef): string` (App Store: `https://apps.apple.com/{cc}/app/id{id}`), exposed by `SubjectPresenter` as `store_url`; `subjects/show.tsx` header links "View on the App Store" (`rel="noopener noreferrer"`, `target="_blank"`); `saved-subjects.tsx` unchanged.
4. **Site note.** `app-layout.tsx` footer, every page: "Reviews come from Apple's public App Store feed and are fetched and analysed only when you ask. They're not used to train AI models. App Store is a trademark of Apple Inc." Same note, shorter, under the home form.
5. **Error pages.** `bootstrap/app.php` `respond()`; `pages/error.tsx` titles for 404/419/500/503; `resources/views/errors/500.blade.php`, `503.blade.php`.
6. **Sessions and logs.** `.env.example` `SESSION_DRIVER=cookie`; `app/Logging/RedactIps.php` tapped onto `single` and `daily` in `config/logging.php`.
7. **Headers.** `app/Http/Middleware/SecurityHeaders.php`, appended in `bootstrap/app.php`.
8. **robots.txt.** `public/robots.txt` → `User-agent: *` / `Disallow: /`.
9. **Docs.** `docs/agent/providers/app-store.md` (gate, no author, store URL); `docs/agent/providers/README.md` (contract gains `subjectUrl`, normalizers don't map author names); SPEC §3/§4 wording for `author_display` (needs OK, §6).
10. **README.md** (step 10 content in §5).
11. `.claude/verify.sh`, then the Phase 4 PR. After Brett merges and Cloud deploys:
12. Re-run the §1 header and robots checks against production; `gh run list --branch main --limit 1` green.
13. Open the home and subject pages in Chrome on production: no CSP violations in the console, Cloudflare's script not blocked.
14. Production proof (§7), with Brett's go-ahead.

## 5. README outline (covers every row of SPEC §1's brief table)

What it is · live URL · setup (Postgres, `composer dev`, env vars incl. `ANTHROPIC_API_KEY`, `AI_DAILY_SPEND_CAP_USD`) · architecture diagram (Mermaid: URL → `ProviderRegistry` → provider client + normalizer → `NormalizedReview` → `IngestReviews` (database queue) → `subjects`/`reviews` → summary + `ExtractThemes`; question → `AnswerQuestion` on `chat` → Sonnet answer ∥ Haiku scope check → `GuardDecision` → citation filter → answer/decline; every call → `AiCallRecorder` → `ai_calls` → `/usage`) · decisions and tradeoffs: why the App Store (others returned captchas/403s or need sign-in; we don't evade bot protection), full context vs retrieval (counting/trend questions; 75K-token budget; retrieval or map-reduce past it), the parallel guard (system prompt primary, Haiku independent, fail closed), Sonnet 5.5 over Opus and cost per question (≈ 19¢ cold, 2–4¢ cached, Haiku ≈ $0.0003), the database queue (no Redis to run; `chat` first; retry_after 660), the Apple terms posture (§3: credit, link, no nicknames, ≤ 19 requests/min, on-request only, not used for training) · assumptions (no auth, shareable conversation URLs, ~500-review feed cap, one storefront per ingestion, Cloud edge logs IPs) · eval results (39/40, 97.5%, 100% injection and other-platform, $0.30; link `docs/eval-results.md`) · what I'd do next (Steam as REV-6, a real second provider with an unverified endpoint to probe first; nightly sync as REV-7, held back by Apple's terms and the 500-review cap; retrieval past the budget; auth before any team use) · AI transcripts in `/ai-transcripts` · the Loom (Brett records it after this phase, following SPEC §10).

## 6. Acceptance criteria → tests

| Criterion                                                                       | Proof                                                                                                                                                                                                       |
| ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| No reviewer nickname is stored                                                  | `IngestReviewsTest`: after ingesting a fixture, `Schema::hasColumn('reviews','author_display')` is false and no stored row or summary prop contains "Reviewer 1"; normalizer test asserts the field is gone |
| Apple requests ≤ 19 per 60 s across ingestions                                  | `AppStoreGateTest` with `Sleep::fake()->syncWithCarbon()`: 25 gated calls are ≥ 3.2 s apart; two interleaved clients share the gate; a 429 retry passes the gate again                                      |
| A busy gate in a web request is a friendly error                                | Feature test: gate held → `POST /ingestions` gives the "busy" validation error, nothing queued                                                                                                              |
| Subject links to the App Store; Apple is credited; the note shows on every page | `SubjectPageTest` asserts `store_url`; browser tests at 375/1280 see the link and footer note, no overflow                                                                                                  |
| Branded 404/419; static 500/503                                                 | Feature tests for each status and title; 500 test forces an exception with `APP_DEBUG=false` and asserts the static page with no stack trace                                                                |
| Security headers on every web response; CSP nonce on Vite tags                  | `SecurityHeadersTest`; browser tests `assertNoJavaScriptErrors()` and no console errors with CSP on (built assets)                                                                                          |
| robots.txt disallows all                                                        | Feature test `GET /robots.txt` contains `Disallow: /`                                                                                                                                                       |
| No IP in logs or storage                                                        | `RedactIpsTest` logs a message with an IPv4/IPv6 → file shows `[ip]`; test that a request writes no `sessions` row                                                                                          |
| README covers the brief                                                         | Checklist in the PR body mapping each SPEC §1 row and §8 item 3 to a README heading                                                                                                                         |
| Production: HTTPS 200, CI green                                                 | `curl -sI https://reviewlens.brettyates.com` (Chrome UA) → 200; `gh run list --branch main --limit 1` success                                                                                               |

Existing assertions on `authorDisplay` (`AppStoreNormalizerTest` lines 29, 45, 59, 62–70; `IngestReviewsTest` line 57; `ProviderContractTest` line 71) are **replaced** by assertions that no author is kept, because the requirement itself changed. Flagged here per the never-weaken rule.

## 7. Production proof (needs Brett's go-ahead: writes to production and spends API money)

1. **Ingestion:** ingest one known app not yet saved (default: Todoist `us`, the fixture source, ~500 reviews) by browser or by Inertia requests with a Chrome UA, CSRF token and session cookie. Poll `/ingestions/{id}` until `succeeded`. Apple: ~11 requests (free). Themes: one Sonnet call ≈ **$0.15–0.23**. (Cheaper alternative: refresh Gritty Kids; themes are skipped if nothing changed, ≈ $0, but it proves less.)
2. **In-scope question** ("What do reviewers complain about most?") → answer with citations: cold cache ≈ **$0.19** + Haiku $0.0003.
3. **Out-of-scope question** in the same conversation within 5 minutes ("What do Google Play reviews say?") → decline: cache read ≈ **$0.02–0.03**.
4. Record evidence: the JSON of the message props, or a short Chrome screen recording (reusable as Loom footage). Check `/usage` shows the new rows.

Total ≈ **$0.45**, well under the $10 daily cap. Each step leaves rows in `subjects`, `reviews`, `ingestions`, `themes`, `conversations`, `messages`, `ai_calls`.

## 8. Open questions for Brett (recommended default in bold)

1. Nicknames: **drop the column** (vs store a hash).
2. Apple cap: **spacing gate at 3.2 s (≤ 19/min), 5 s web wait** (vs a 15/min margin at 4 s).
3. CSP: **enforce with a nonce, verify on production; fall back to Report-Only for `script-src` if Cloudflare's script breaks** (vs Report-Only from the start).
4. Sessions: **`SESSION_DRIVER=cookie` on Cloud** (vs keep database and accept stored IPs).
5. SPEC edits: **update §3/§4 to drop `author_display` and add the gate**; CLAUDE.md "Data" line to add "reviewer nicknames are never stored; requests to Apple go through `AppStoreGate`" (proposed, not applied).
6. Production proof: **run §7 with Todoist `us` (≈ $0.45)**, via Inertia requests plus a screen recording.
