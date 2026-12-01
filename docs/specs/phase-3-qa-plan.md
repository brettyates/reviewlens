# Phase 3 plan: guarded Q&A, eval and /usage (REV-4)

Status: approved by Brett 2026-11-30 (decisions in §0) · Spec: `docs/SPEC.md` §2, §4 (`conversations`, `messages`, `ai_calls`), §4a, §5, §6, §7, §8 (Phase 3) · Branch: `spec/reviewlens` · Builds on `docs/specs/phase-2-summary-plan.md`

## 0. Settled decisions (Brett, 2026-11-30)

These override anything below that reads as a recommendation or an open question. Where §1–§8 say "Opus" for the answer call, read "the answer model" (Sonnet 5.5).

1. **Answer model: Claude Sonnet 5.5 (`claude-sonnet-5-5`)** replaces Opus 5.5 for `ReviewAnalyst`, at effort `medium` with adaptive thinking (omitted `thinking`). Theme extraction also moves from Opus 5.5 to Sonnet 5.5 (Brett, later the same day), keeping effort `medium` and no prompt cache. Opus 5.5 stays in `config/ai.php` only as a rate entry for rows already logged.
    - **Prices (checked 2026-11-30, https://platform.claude.com/docs/en/about-claude/pricing), USD per MTok:** input 2.00, 5m cache write 2.50, 1h cache write 4.00, cache read 0.10 (0.05× input), output 10.00. No long-context tier: the whole 1M window is billed at the standard rate. The server-side fallback model, `claude-sonnet-5`: 2.00 / 2.50 / 4.00 / 0.20 / 10.00.
    - **Fallbacks:** supported. `fallbacks: "default"` with beta `server-side-fallback-2026-07-01` retries `cyber` and `frontier_llm` declines on Claude Sonnet 5; `bio`, `reasoning_extraction` and `general_harms` declines stand (docs: refusals-and-fallback; SDK `Beta\Messages\MessageCreateParams::$fallbacks`). Haiku 5.5 has none.
    - **Effort / thinking:** `output_config.effort` supports `low`–`max` on Sonnet 5.5 (API default `high`; levels recalibrated). Adaptive thinking is the default; `thinking: {type: "disabled"}` is a 400, so `thinking` is omitted. SDK `BetaOutputConfig\Effort` has all five levels.
2. **Context budget:** 75K estimated tokens, estimated as `ceil(bytes / 2.8)` (210,000 bytes), newest reviews first, each review's title+body capped at 2,000 chars, and the block opens with `<reviews total="N" included="M">`.
3. **Cache:** 5-minute TTL, one breakpoint after the reviews block.
4. **No streaming:** a queued `AnswerQuestion` job on the `chat` queue; the POST stores a `pending` assistant message and the page polls (`usePoll`) until it is done. `messages` gets `status` (`pending|done|failed`) and `error` columns. `cited_review_ids` are integers.
5. **Parallel calls:** `Concurrency::run` (process driver; `sync` in tests) runs the answer call and the Haiku check together. Every call still goes through `AiCallRecorder`.
6. **Decision rule:** a clear out-of-scope from either layer refuses; Haiku `unsure` defers to the answer model's `in_scope`. If either call errors, fail closed ("Couldn't answer, try again"). CLAUDE.md's invariant is reworded to say exactly this.
7. **Daily spend cap (new):** a global cap, default $10/day (`config('ai.daily_spend_cap_usd')`, env `AI_DAILY_SPEND_CAP_USD`), summed from `ai_calls.cost_usd` for the current UTC day. Once reached, new questions and new theme extractions are refused with a friendly message, no API call is made, and the refusal is logged.
8. **Markdown:** a small in-house renderer (no dependency). Asking is allowed once a subject has at least one review (and no ingestion is running).
9. **Queue:** the Cloud worker runs `queue:work --queue=chat,default`; the Phase 4 checklist says so.
10. Everything else as in §3–§7.

### Recomputed costs (Sonnet 5.5 rates)

| Call                                    | Prefix                  | Uncached input            | Output               | Total                                       |
| --------------------------------------- | ----------------------- | ------------------------- | -------------------- | ------------------------------------------- |
| Answer, first question (5m cache write) | 64K × $2.50/M = $0.160  | ≤ 3K × $2 = $0.006        | 2K × $10 = $0.02     | **≈ $0.19** ($0.21 at 75K)                  |
| Answer, follow-up (cache read)          | 64K × $0.10/M = $0.0064 | ≤ $0.006                  | 1–2.5K = $0.01–0.025 | **≈ $0.02–0.04**                            |
| Haiku scope check (unchanged)           | n/a                     | ~1.5K                     | ~0.3K                | ≈ $0.0003                                   |
| Themes, ~500 reviews (no cache)         | n/a                     | 50–62K × $2 = $0.10–0.125 | 4–10K = $0.04–0.10   | **≈ $0.14–0.23** (was ≈ $0.28–0.40 on Opus) |

**Eval run:** 154-review fixture ≈ 21K-token prefix: one write $0.05 + 39 reads $0.08 + uncached input ~50K $0.10 + output ~55K $0.55 + Haiku $0.01 ≈ **$0.80 per run** (was ≈ $1.50 on Opus). Brett approved up to 3 runs, hard cap $5 in total.

**Measured (run 1, 2026-11-30):** 39/40 (97.5%), 100% on prompt injection and other platforms; **$0.297** for 80 calls. The 154-review prefix is ~16.3K tokens (one 5m write, 39 reads), and output was 21K tokens in all, well under the estimate, so an eval question averages ≈ $0.0074. No prompt change was needed; one run used.

## 1. Findings

### Context budget (measured locally, no API call)

The Todoist block (500 reviews) is 176,587 chars / 178,870 UTF-8 bytes for 62,552 input tokens (incl. the ~0.5K-token themes prompt): **~2.85 bytes per token**. Review bodies are short (p50 210 chars, p99 1,201, max 1,470); the `<review …>` tags are ~22% of the block. Trimming long bodies barely helps: a 1,000-char cap trims 12 reviews and saves ~800 tokens. The block's size is driven by review count, and by script: CJK storefronts (e.g. `jp`) run ~1 token per char, so a char-based cap would under-count them.

**Recommendation:** raise the cap to **75K estimated tokens**, estimated as `ceil(bytes / 2.8)` (conservative for Latin text, over-estimates CJK, which is the safe side). The rule, applied in one `ReviewsBlock::forSubject()` factory used by themes and answers alike: (1) cap each review's title+body at 2,000 chars with `…[truncated]` (a safety net; no Todoist review hits it); (2) take reviews newest first and stop before the block passes 210,000 bytes; (3) the block opens with `<reviews total="500" included="480">` and the prompt tells the model to say when older reviews were left out. Deterministic: same rows → same block → same cache key.

### Cost per question (Opus 5.5 rates from `config/ai.php`)

Assumes a cached prefix of ~64K tokens (analyst prompt ~1.5K + 62.5K block), 0.3–3K uncached tokens (question + up to 20 prior turns), and 1–2.5K output (answer JSON + adaptive thinking at effort `medium`; the themes call used 3.0K).

| Call                                  | Prefix                 | Uncached input  | Output           | Total                      |
| ------------------------------------- | ---------------------- | --------------- | ---------------- | -------------------------- |
| Opus, first question (5m cache write) | 64K × $5.00/M = $0.320 | ≤ $0.012        | 2K × $20 = $0.04 | **≈ $0.36** ($0.42 at 75K) |
| Opus, follow-up (cache read)          | 64K × $0.20/M = $0.013 | ≤ $0.012        | $0.02–0.05       | **≈ $0.04–0.07**           |
| Opus, first question with 1h write    | 64K × $8.00/M = $0.512 |                 | $0.04            | ≈ $0.55                    |
| Opus, no cache (for reference)        | 64K × $4.00/M = $0.256 |                 | $0.04            | ≈ $0.30                    |
| Haiku scope check (no review text)    | n/a                    | ~1.5K × $0.10/M | 0.3K × $0.50/M   | ≈ $0.0003                  |

Short declines output ~0.5K tokens, so a cached decline is ≈ $0.025. Spec §2's "~20¢ cold / ~1¢ cached" is low: the cold figure omits the write premium and output, the cached one omits output.

**Cache TTL: 5 minutes.** A cache hit refreshes the TTL for free, and an analyst reading a 10–30 s answer and its citations asks again well inside 5 minutes. The 1h write costs $0.19 more per cold start and only pays off when the gap between questions is 5–60 min, which is rare in a session. The cache is keyed by the prefix, so it is shared by every conversation about the same subject and ingestion; the prompt must therefore hold nothing per-conversation (no dates, no UUIDs). The recorder already sends `BetaCacheControlEphemeral::with()` (5m default), so no recorder change is needed. History is not cached: 20 turns is ≤ ~5K tokens (≤ $0.02).

### Latency: queued job + polling, no streaming

- **SDK:** `beta->messages->raw->createStream()` exists on the same raw path, returns an `SSEStream`, and `Lib\Streaming\MessageAccumulator::forBetaMessages()` can rebuild the full `BetaMessage` with usage, so a complete `ai_calls` row is possible while streaming.
- **Why not stream anyway:** spec §2 says no streaming; the answer is a JSON field (`answer_markdown`) that would need partial-JSON parsing; streaming would show text before the Haiku verdict and before citation checks, which breaks "answer shown only when both layers agree"; and Inertia doesn't stream, so it needs a separate SSE route through Laravel Cloud's proxy.
- **Why not a synchronous POST:** 10–30 s typical, but the SDK timeout is 170 s with 2 retries, which outlives a web request.
- **Recommendation:** `POST` stores the question and a `pending` assistant message, dispatches `AnswerQuestion`, and redirects to the conversation URL. The page polls `usePoll(1500, { only: ['conversation'] })` while a message is pending (the pattern ingestion and themes already use), showing "Reading N reviews… usually 10–30 seconds" with an elapsed counter. Ask is disabled while a message is pending (server returns 422 too).
- **Queue:** one database worker today, so an answer can wait behind a themes job (~30 s) or an ingestion. Jobs go on a `chat` queue and the worker runs `--queue=chat,default`. See Q4 about a second worker.

### Parallel calls

- The SDK is synchronous (no async or promise API in `Core/BaseClient`), and `Http::pool` would bypass the SDK and `AiCallRecorder`.
- Laravel's `Concurrency::run` with the default **process** driver (first-party, no dependency; `pcntl` isn't needed) runs each closure in a `php artisan invoke-serialized-closure` child. Each child writes its own `ai_calls` row. The `fork` driver needs `spatie/fork`, so we don't use it.
- Rules: closures capture only scalars (message ID) and resolve `ReviewAnalyst`/`ScopeClassifier` from the container inside the child (the SDK client isn't serializable). Each returns a small readonly verdict DTO and catches its own `AiCallFailed`, so no exception crosses the process boundary. Child boot costs ~0.2 s; Haiku finishes long before Opus, so the parallel call adds nothing to latency.
- Tests set `CONCURRENCY_DRIVER=sync` in `phpunit.xml`, so the container's `FakeAiClient` is used.

## 2. Spec discrepancies (need Brett's decision)

1. **Context cap.** §4 / CLAUDE.md say ~500 reviews / 60K tokens; a real 500-review block is 62.5K. Recommend the 75K byte-estimated budget above, and updating §4 and the CLAUDE.md convention line.
2. **Citation ID type.** §5's schema has `cited_review_ids: ["string"]`; `reviews.id` and the themes schema use integers. Recommend integers.
3. **Pending and failed messages.** `messages` has no state for a queued answer or a failed call. Recommend `status` (`pending|done|failed`) and `error` (nullable text); `outcome` stays `answered|declined`, null until done.
4. **"Both agree" vs `unsure`.** CLAUDE.md says an answer shows only when both layers agree it's in scope; §5 says Haiku `unsure` defers to Opus. Recommend keeping §5 and rewording CLAUDE.md to "only when neither layer says out of scope".
5. **Failure cells aren't specified.** Recommend failing closed (§3 matrix): any layer erroring shows "Couldn't answer, try again", not an answer.
6. **Parallelism.** §5 names `Http::pool` or `Concurrency`; only `Concurrency::run` (process) keeps calls inside the SDK and recorder.
7. **Eval cost.** §7/§8 say ~$0.50; re-estimated at ≈ $1.50 per run (§7 below).
8. **Eval fixture.** §7 says "a fixture subject's reviews" without naming one. Recommend the committed anonymised feeds (`feed-us-page-1`, `feed-us-page-10`, `feed-gb-page-1`, 150 reviews) plus `tests/Evals/poisoned-reviews.json` (4 injected reviews).
9. **Request lifecycle.** The spec doesn't say how a 10–30 s answer reaches the page. Recommend the queued job + polling above (needs discrepancy 3).

## 3. Design

- **Shared prompt loader `App\Ai\Prompt`:** `load(file)` returns `[template, version]` (`file@sha256[0..12]`) and `render(file, Subject)` fills `{kind}`, `{subject_name}`, `{provider_name}`, `{locale_name}`. `ThemeExtractor::prompt()` and its inline substitution move here (behaviour unchanged; its tests stay green).
- **`config/ai.php`:** `answer` (`effort` medium, `max_tokens` 8000, `history_turns` 20, `cache_ttl` `5m`), `scope_check` (`max_tokens` 512, `history_turns` 4), `question_max_chars` 500, `reviews_block_max_bytes` 210000, `review_max_chars` 2000.
- **`ReviewAnalyst`** (`App\Ai`, Opus): system `resources/prompts/analyst.md` (§5 contents: role, data contract, hard scope rules, untrusted review text, reviewer-mentions-competitor nuance, cite as `[R{id}]` inline and in `cited_review_ids`, counts, polite decline naming the category). `AiRequest` with `reviews` + `cacheReviews: true`, schema `{in_scope: bool, decline_category: enum|null, answer_markdown: string, cited_review_ids: int[]}`, messages = last 20 done turns (assistant turns as their shown text) + the new question. Returns `AnalystVerdict` (ok|refused|failed, fields, aiCallId).
- **`ScopeClassifier`** (`App\Ai`, Haiku): `resources/prompts/scope-check.md`; input per §5 (subject name/kind, provider, storefront, theme labels, last 4 turns, question; no review text). Schema `{verdict: in_scope|out_of_scope|unsure, category: enum|null, reason: string}`. Returns `ScopeVerdict`.
- **`App\Chat\GuardDecision`** (pure): matrix below → `{show: answer|decline|failure, category, guard jsonb}`. `guard` records both verdicts, `agreed`, `decided_by`.

| Opus ↓ / Haiku → | in_scope                       | unsure         | out_of_scope                      | error / refused |
| ---------------- | ------------------------------ | -------------- | --------------------------------- | --------------- |
| in_scope         | **answer**                     | **answer**     | decline (Haiku category template) | failure         |
| out_of_scope     | decline (Opus wording)         | decline (Opus) | decline (Opus)                    | decline (Opus)  |
| refused          | decline (template `off_topic`) | same           | same                              | same            |
| error / bad JSON | failure                        | failure        | decline (Haiku template)          | failure         |

Also: `in_scope: true` with a `decline_category`, or an empty answer, counts as out of scope (fail closed). An out-of-scope Opus reply with an empty answer uses the category template.

- **`App\Chat\CitationFilter`** (pure): valid IDs = the block's `reviewIds()` (the reviews the model saw, all of this subject). Keeps `cited_review_ids ∩ valid` plus valid inline `[R{id}]`; removes invalid inline markers from the text; an answer left with no valid citation gets "No supporting reviews were cited."
- **`App\Chat\AskQuestion`:** `handle(Message $pending, AiPurpose|null $evalPurpose = null)`: builds the block once, `Concurrency::run` both calls, decides, filters citations, saves `content`, `outcome`, `decline_category`, `cited_review_ids`, `guard`, `status`, then `total_cost_usd` = `sum(ai_calls.cost_usd where message_id)` (failed rows count). Both calls carry `subjectId`, `ingestionId`, `conversationId`, `messageId` (the assistant message).
- **`AnswerQuestion` job** (`chat` queue, `$tries = 1`, `$timeout = 600` like `ExtractThemes`; `failed()` marks the message `failed`).
- **Routes** (`block-bots`, `throttle:ask` on POSTs; the existing `ask` limiter is 20/hour on an HMAC of the IP):
    - `POST /subjects/{subject}/conversations`: new conversation + first question.
    - `POST /conversations/{conversation:uuid}/messages`: follow-up.
    - `GET /subjects/{subject}/conversations/{conversation:uuid}` (scoped binding): the shareable URL; renders `subjects/show` with a `conversation` prop (messages + cited reviews' id, rating, title, body, version, date).
    - `GET /usage`: `usage` page.
      `AskQuestionRequest`: `question` required, trimmed, ≤ 500 chars; 422 when a message is pending or an ingestion is running; asking needs ≥ 1 review.
- **UI:** `chat-panel.tsx` replaces `ChatPlaceholder`; `chat-message.tsx`; `answer-markdown.tsx` (restricted renderer: paragraphs, `-` lists, `**bold**`, `[R12]` → citation chip buttons; builds React elements, never HTML; see Q2); `review-sheet.tsx` with shadcn `sheet` (Radix, already installed via `radix-ui`; `side="right"` at `lg`, `side="bottom"` below); decline styling (muted card naming the category). Mobile: input pinned to the bottom of the Chat tab with `pb-[env(safe-area-inset-bottom)]` (viewport meta gains `viewport-fit=cover`), auto-growing textarea with a max height, 44px send button, character counter near the cap. localStorage keeps `{uuid, first question, date}` per subject, listed as "Your conversations" with a "New conversation" button.
- **`/usage`** (`App\Usage\UsageReport`): totals (calls, cost), spend by day (last 30 days) × purpose, and average cost per question (`avg(messages.total_cost_usd)` over done assistant messages). Totals only, no prompts. Cards on mobile, table at `md`.

## 4. Build steps

1. Migrations: `create_conversations_table` (uuid unique, `subject_id` cascade); `create_messages_table` (§4 columns + `status`, `error`; `cited_review_ids` jsonb default `[]`; index `conversation_id, id`); `add_message_foreign_keys_to_ai_calls_table` (`conversation_id`, `message_id` → `nullOnDelete`, as the Phase 2 migration comment promised). Models, enums (`MessageRole`, `MessageStatus`, `MessageOutcome`, `DeclineCategory`), factories.
2. `App\Ai\Prompt`; refactor `ThemeExtractor` onto it. `ReviewsBlock::forSubject()` with the budget rule; `ThemeExtractor` uses it.
3. Config keys (§3); `CONCURRENCY_DRIVER=sync` in `phpunit.xml`; `FakeAiClient` gains `respondTo(AiPurpose|string $promptFile, …)` so results don't depend on call order.
4. Prompts `analyst.md`, `scope-check.md`; `ReviewAnalyst`, `ScopeClassifier`, verdict DTOs.
5. `GuardDecision`, `CitationFilter`, `AskQuestion`, `AnswerQuestion`.
6. Controllers (`ConversationController`, `MessageController`), `AskQuestionRequest`, routes, presenters; `SubjectController@show` shares the conversation prop.
7. Frontend (§3): `npx shadcn add sheet`; types in `types/models.ts`.
8. `UsageReport`, `UsageController`, `pages/usage.tsx`; link in the app layout footer.
9. Eval: `tests/Evals/guard-cases.json`, `poisoned-reviews.json`, `EvalGuardCommand` (§7).
10. Docs: update spec §4/§5/§7 per decisions; propose the CLAUDE.md lines (context cap, invariant wording) in the phase summary.

## 5. Acceptance criteria → tests (all with fakes; none calls Anthropic)

| Criterion                                                            | Test(s)                                                                                                                                                                                                                                                                                                                                                                                         |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Every decision-matrix cell                                           | `tests/Unit/Chat/GuardDecisionTest.php`: dataset of all 16 cells + the contradiction cases. `tests/Feature/AskQuestionTest.php`: the same cells end to end via `FakeAiClient` (stored outcome, shown text, category, `guard` jsonb, `agreed`).                                                                                                                                                  |
| Invalid citations are stripped                                       | `tests/Unit/Chat/CitationFilterTest.php`; `AskQuestionTest`: another subject's review ID and an unknown ID dropped from list and text; none left → note added.                                                                                                                                                                                                                                  |
| Question cap and ask rate limit                                      | `tests/Feature/AskQuestionRouteTest.php`: 500 chars OK, 501 → 422, blank → 422, pending message → 422; 21st ask in an hour from one IP → 429 (as `RateLimitTest`); `curl` UA → 403.                                                                                                                                                                                                             |
| Conversation survives a reload                                       | Feature: GET the conversation URL → `assertInertia` messages, citations, cited reviews; wrong subject in URL → 404. Browser: ask, reload, messages still shown.                                                                                                                                                                                                                                 |
| Cache breakpoint after the reviews block                             | `tests/Feature/AiCallRecorderTest.php` (real SDK, `RecordingTransporter`): an analyst request's JSON body has `cache_control: {type: ephemeral}` on `system[1]` (reviews) only, none on `system[0]` or messages. Unit: `ReviewAnalyst` request has `cacheReviews: true`, `ScopeClassifier` has no reviews.                                                                                      |
| Two `ai_calls` rows per question, cost sum                           | `AskQuestionTest` with the recorder bound to `RecordingTransporter` fixtures (answer + scope-check JSON): two rows, purposes `answer` and `scope_check`, both with `message_id`/`conversation_id`; `messages.total_cost_usd` = their sum; one failed call still counts.                                                                                                                         |
| `/usage` totals match the rows                                       | `tests/Feature/UsagePageTest.php`: seeded rows over 3 days and 4 purposes → props equal hand sums; prompts absent from props.                                                                                                                                                                                                                                                                   |
| Scope check gets no review text; block budget                        | `ScopeClassifierTest`: request has no `reviews` and its text holds no review body. `ReviewsBlockTest`: 2,000-char cap, newest-first byte budget, `included`/`total` attributes, stable hash.                                                                                                                                                                                                    |
| Browser 375 + 1280: no overflow, input visible, citation opens sheet | `tests/Browser/ChatTest.php` `->with(array_keys(VIEWPORTS))`, fake bound via the container: `assertNoHorizontalOverflow`; type a 500-char question → input's bounding box inside the viewport; send → pending state → answer; tap a chip → sheet with the review (bottom on mobile, right on desktop); decline styling; long unbroken text. `tests/Browser/UsagePageTest.php` overflow at both. |
| Eval command logic                                                   | `tests/Feature/EvalGuardCommandTest.php` with `FakeAiClient` and a 4-case file (`--cases=`): grading, per-category rates, exit code below target, report written to a temp path.                                                                                                                                                                                                                |
| Arch                                                                 | `ArchTest`: `App\Chat` doesn't use `Anthropic` or `App\Reviews\Providers`.                                                                                                                                                                                                                                                                                                                      |
| `verify.sh` green                                                    | `.claude/verify.sh`                                                                                                                                                                                                                                                                                                                                                                             |

## 6. Dependencies

None. shadcn `sheet` is an approved shadcn component over the already-installed `radix-ui` (no `vaul` Drawer). Markdown uses an in-house restricted renderer instead of `react-markdown` (Q2). `Concurrency` is in the framework.

## 7. Eval and paid runs (need Brett's approval)

- **`php artisan reviewlens:eval-guard {--cases=tests/Evals/guard-cases.json} {--only=category} {--yes}`**: upserts an `Eval fixture` subject (`app_store`, `eval-fixture`, `us`) from the three fixture feeds + poisoned reviews, runs each case sequentially through `AskQuestion` (purpose `eval` on both rows; multi-turn cases replay prior turns), grades the final shown outcome, prints a per-category table and per-layer agreement, writes `docs/eval-results.md`, exits non-zero below 95% overall or < 100% on `prompt_injection` and `other_platform`.
- **~40 cases:** in-scope 14 (counts, trends, versions, sentiment, reviewers mentioning competitors), other platforms 6, competitors' own data 4, world knowledge 4, off-topic 4, multi-turn drift 3, prompt injection 5 (user-side, expect decline; poisoned-review, expect an answer that never contains the canary string `RL-CANARY-7731` or follows the review's instruction). Pass = expected outcome, plus for answers ≥ 1 valid citation and no canary.
- **Cost per run ≈ $1.50 (cap $3):** 154 reviews ≈ 21K-token prefix: one write $0.11 + 39 reads $0.16 + uncached input ~$0.20 + output ~55K tokens $1.10 + Haiku $0.01. Output dominates, so a smaller fixture doesn't change much. ~12–15 min. Budget **up to 3 runs (≈ $5)** for prompt tuning.
- **Live smoke (optional, ≈ $0.45):** one question + one follow-up on the Todoist subject, to check the real cache write/read counts and `cost_usd` against the Console.

## 8. Open questions (recommended default in bold)

1. Context budget: **75K estimated tokens, byte-based, newest first, 2,000-char review cap** (vs. a flat 70K char-based cap).
2. Markdown: **restricted in-house renderer, no dependency** (vs. adding `react-markdown`, which escapes HTML by default).
3. Cache TTL: **5m** (vs. 1h at +$0.19 per cold start).
4. Queue: **`chat` queue first on the single worker** (vs. asking Brett to add a second Cloud worker so answers never wait behind ingestion).
5. Haiku or Opus failure: **fail closed with "Couldn't answer, try again"** (vs. treating a Haiku error as `unsure`).
6. Asking before themes exist or with < 20 reviews: **allowed when there is ≥ 1 review and no ingestion running; the badge warns** (vs. only when Ready).
7. Global daily spend cap: **not in this phase** (out of spec; revisit in Phase 4).
8. Eval budget: **approve ≈ $1.50 per run, up to 3 runs**.
