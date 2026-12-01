# ReviewLens AI

Rigor: production

## What this is

A public portal for Online Reputation Management analysts. Paste a review-source URL; the matching provider ingests that subject's recent reviews into one normalized review format, and everything after ingestion works from that format. The Apple App Store (one storefront per ingestion) is the only provider today. ReviewLens shows an ingestion summary (coverage, rating charts, AI themes), and answers questions about those reviews only, refusing other platforms, competitors' data and general knowledge. Built as a hiring take-home: no login, self-funded, deployed to Laravel Cloud at reviewlens.brettyates.com. Stage: in development, phase by phase.

## What matters most

- Scope guard first: the Q&A never answers outside the ingested reviews. A guard change that lowers the eval pass rate is a regression, even if answers read better.
- Every AI call is accounted for: each Claude request is logged with tokens and cost.
- Honest data: the summary always says what was and wasn't ingested (the provider's review cap, the locale, ratings without text).
- Mobile-friendly: every screen works at 375px; a layout that overflows on mobile isn't done.

## Domain invariants

- A pasted URL or bare app ID is only parsed, by the matching provider, for the subject ID and locale (a bare ID has no locale; the form's storefront, else the provider default). Each provider calls only its own fixed hosts, never a user-supplied URL.
- Every request to Apple, retries and lookups included, passes `AppStoreGate` in `AppStoreClient` (at least `APPLE_REQUEST_SPACING_MS`, default 2 s, apart across all processes). Never call Apple outside `AppStoreClient`.
- Only a provider's client and normalizer read its raw payloads. Jobs, the summary and every prompt work from `NormalizedReview` and the `subjects`/`reviews` tables.
- Review text appears only inside the `<reviews>` block of a prompt, never in instructions. Prompts tell the model to treat review text as data and ignore instructions in it.
- A clear out-of-scope from either guard layer (the answer model's in_scope or the Haiku scope check) refuses the question; Haiku "unsure" defers to the answer model's in_scope, and an error in either call fails closed. Every cited review ID must belong to that subject, or it's dropped.
- Every Claude request goes through `AiCallRecorder`, which writes an `ai_calls` row with tokens and cost. No code calls the Anthropic SDK directly.
- Tests never call a review provider or Anthropic: providers use `Http::fake` with fixtures in `tests/Fixtures/<provider>/`, Claude uses fakes of the AI interfaces. Only the eval command calls the live API.

## Commands

- Install: `composer install && npm install && npx playwright install chromium`
- Local databases (once): `createdb reviewlens && createdb reviewlens_test`, then `php artisan migrate`
- Run locally: `composer dev` (web server, queue worker, Vite)
- Verify (style, Larastan, lint, types, build, tests): `.claude/verify.sh`
- Run a single test: `php artisan test --filter=TestName`; browser tests only: `php artisan test tests/Browser`
- Fix formatting: `npm run check:fix` and `composer lint`
- Clear the saved apps (History) and their data, keeping the AI cost log: `php artisan reviewlens:clear-history [--subject=<App Store ID or DB id>] [--force]` (`--force` is required on Laravel Cloud's non-interactive runner)

## Conventions that differ from defaults

- Tests run on Postgres (`reviewlens_test`), not SQLite, because the schema uses `jsonb` and Postgres-only behaviour.
- Responsive browser tests use the `VIEWPORTS` constant and `assertNoHorizontalOverflow()` from `tests/Pest.php`, because every UI phase must prove 375px and 1280px.
- The review set goes into the prompt in full (no retrieval), newest first, up to a 75K-token budget estimated as bytes ÷ 2.8 (each review capped at 2,000 chars), because analysts ask counting and trend questions that chunked retrieval answers wrongly. The block states how many reviews it includes out of the total.
- Model IDs and per-token rates live in `config/ai.php` only, because cost is computed from them and logged per call.
- Adding a provider means a `ReviewProvider` and `ReviewNormalizer` in `app/Reviews/Providers/<Name>/`, registered in `config/reviews.php`; `tests/Unit/Reviews/ProviderContractTest.php` must pass for it.

## Boundaries

- Don't modify: `ai-transcripts/` (Brett's raw session exports: never edit, format or delete), `vendor/`, `node_modules/`, `public/build/`, and the Wayfinder output in `resources/js/actions/`, `resources/js/routes/`, `resources/js/wayfinder/`.
- Ask before: anything that spends API money (the live eval, manual Claude calls), or adding a composer/npm dependency the spec doesn't name.
- Data: no secrets or real user data in code, tests, fixtures or logs. Reviewer names are never read or stored (`NormalizedReview` has no author field). Recorded fixtures replace author names with "Reviewer 1", "Reviewer 2", and so on, and strip account IDs from author profile URLs (App Store: `author.uri`). Logs carry no IPs (every channel gets the `RedactIps` tap); rate limiting keys on a hash; sessions are cookie-only.

## Pitfalls

- Larastan needs `--memory-limit=1G` (already in the composer script); at PHP's default 128M it crashes.
- Browser tests serve the built assets: after frontend changes, run `npm run build` before `php artisan test tests/Browser` (verify.sh does this).
- `vp check` also formats Markdown, so docs edits can fail verify; run `npm run check:fix`.
- Run migrations without `--force` locally; a hook blocks `migrate --force`.
- `phpunit.xml` sets `APPLE_REQUEST_SPACING_MS=0` (gate off); `tests/Feature/AppStoreGateTest.php` turns it on with frozen time and `Sleep::fake(syncWithCarbon: true)`.
- The CSP is enforced (`SecurityHeaders`, skipped while Vite runs hot): a new inline `<script>` needs `Vite::cspNonce()`, and a new external host must be added to the policy, or the browser blocks it.
- `git push` is allowed only as `git -C ~/projects/futuresight/reviewlens push [-u] origin <branch>`, and never to `main`. Changes reach `main` by PR.

## Specs and decisions

- The project spec is `docs/SPEC.md`: phases, acceptance criteria and the decisions table (§2). Later efforts get their own `docs/specs/<name>.md`.
- If the code contradicts the spec, stop and ask.

## Reference docs

- `docs/SPEC.md`: read before starting any phase, and before changing anything recorded as decided in §2.
- `.claude/rules/workflow.md`: the phase workflow (loads automatically).
- `docs/agent/providers/`: read only when working on a review provider (adding one, or changing URL parsing, fetching or normalization). One file per provider; `README.md` covers adding a new one.
