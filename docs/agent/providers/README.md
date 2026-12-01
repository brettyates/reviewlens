# Review providers

A provider turns a pasted URL into normalized reviews. Everything after the provider boundary (the ingestion job, the summary, themes, prompts) reads only `NormalizedReview` and the `subjects`/`reviews` tables. The contract is in `docs/SPEC.md` §3. Each provider has its own file here with its hosts, endpoints and quirks: `app-store.md`.

## Adding a provider

1. **Check the source first.** Probe the real endpoints with curl and record page size, field paths, the page cap and what happens past it, how an unknown ID looks, date formats and the content type. Put the findings in the phase plan. Don't plan against unverified endpoints.
2. **Provider** in `app/Reviews/Providers/<Name>/` implementing `App\Reviews\Contracts\ReviewProvider`:
    - `key()`: a snake_case key stored in `subjects.provider`.
    - `supports()` and `parseUrl()`: match exact hosts only, pull out the subject ID and locale, and never fetch. A bad URL throws `InvalidSubjectUrl` with a user-facing message.
    - `lookup()`: returns null when the subject doesn't exist, so the store action can reject it before queueing anything.
    - `subjectUrl()`: the subject's public page on the source, built from the `SubjectRef` alone. The UI links to it to credit the source.
    - `fetchPage()`: returns a `RawPage`. Build requests only from config plus validated parts of the `SubjectRef`, and call only the provider's fixed hosts. `maxPages()` stops the client before any hard cap. Retry with backoff on 429/5xx, then throw `ProviderUnavailable`.
3. **Normalizer** implementing `ReviewNormalizer`:
    - Map ratings to an int 1–5. A different scale keeps `original_rating` and `original_scale` in metadata.
    - Dates go to UTC. Provider-only fields go in `metadata` under snake_case keys.
    - Never map reviewer names or profile IDs: `NormalizedReview` has no author field, and personal data the analysis doesn't need isn't stored.
    - Throw `UnnormalizableReview` for an entry without an ID, rating or body.
4. **Register** the provider in `config/reviews.php` with its base URL, User-Agent, page cap, delay, timeout and backoff. `ProviderRegistry` tries providers in config order.
5. **Fixtures** in `tests/Fixtures/<key>/`, with a `README.md` listing source URLs, the recording date and the anonymisation rules. Replace author names with "Reviewer N" and strip account IDs from profile URLs. No real user data.
6. **Tests:** URL parsing (valid forms, plus lookalike and other hosts rejected, nothing sent), normalizer mapping from fixtures, and an ingestion run with `Http::fake`. `tests/Unit/Reviews/ProviderContractTest.php` runs over every configured provider and must pass.
7. **Docs:** add `docs/agent/providers/<key>.md` covering hosts, URL forms, endpoints and shapes, caps, unknown-ID detection, quirks, metadata keys and fixture rules. Then update the provider list in this file's intro.
8. **Downstream:** UI copy and Q&A guard wording still say "App Store" in places. Make them name the provider, and update the eval cases.
