> **Historical (2026-11-27):** superseded by HLD v0.8 (finalized 2026-11-27, amended 2026-11-28) and `docs/DECISIONS.md` D-021 to D-028. Its cancellation and concurrency statements (incl. two active generations per user) are also superseded by D-028. Kept only to explain why the documentation changed; where it differs from them, HLD v0.8 and the D-entries win. Its questions Q1–Q14 were answered by the user's brief or carried as HLD v0.8 G.2 Q1–Q7, which the user answered on 2026-11-27 (D-027). Its question numbers are not the same as the HLD's G.2 numbers.
>
> **Status:** audit report only, not an authoritative spec. Prepared by Opus 5.5 on 2026-11-27 (read-only reconciliation of the user's new generation decisions with HLD v0.7 and the A5.3 engine). HLD v0.7 and docs/DECISIONS.md remain authoritative until the user approves changes. Open questions: Q1–Q14 (section 11). Earlier audit: docs/AUDIT-generation-engine-2026-11-27.md.

# Generation Engine: Decision Reconciliation and Impact Audit (read-only)

- Agent: Opus 5.5 · Mode: read-only audit · Date: 2026-11-27
- Inputs: HLD v0.7 (`docs/HLD — AI-Content-Generator.md`), `docs/DECISIONS.md` (D-001 to D-020), `docs/CURRENT_STATUS.md`, `docs/HANDOFF.md`, the uncommitted A5.3 working tree, and the user's new brief. The earlier `docs/AUDIT-generation-engine-2026-11-27.md` was used only as a pointer. Every claim reused from it was checked again against the HLD and the code.
- Nothing in the project was changed. This file is the only output and sits outside the repository.

**Labels**

- **[HLD §x]**: existing documented requirement in HLD v0.7.
- **[Doc]**: DECISIONS / CURRENT_STATUS / HANDOFF.
- **[Code file:line]**: verified current behaviour.
- **[New]**: the user's new decision from this brief.
- **[D-021 chat]**: approved in chat but not yet in DECISIONS.md.
- **[Rec]**: my technical recommendation, which needs approval.
- **[Open]**: unresolved or unverified.

---

## 1. Executive Summary

**Overall impact: medium for the code, high for the specification.**

- **No backend generation code exists.** I verified `app/`, `database/migrations/`, `config/` and `routes/`:
    - There are no generation models, jobs, controllers, migrations or services, and no `config/ai.php` or `config/generation.php`.
    - The only migrations are the four starter ones (users, cache, jobs, 2FA columns).
    - `config/queue.php:43` still has `retry_after` 90, not the HLD's 240.
    - "Generation" appears only in `app/Dev/Mock/*` and `routes/dev.php`.
    - So **no backend has to be revised**. Every server-side decision lands in the HLD and in Stage C (original phases 3, 6 and 7).
- **The new decisions mostly fit the HLD's architecture.** The HLD already separates the two connections:
    - The queue worker writes numbered chunks to MySQL, and the SSE endpoint only reads them [HLD C6 intro, B2.1 diagram]. So a browser drop can never change the server outcome.
    - The credit rules in §6 of the brief match HLD B3.1 exactly. Charge only on Completed, release on everything else, and finalise/release exactly once through a conditional update.
    - Last-Event-ID replay inside a 10-minute retention window already exists [HLD C6 "Reconnection", "Cleanup", F-09].
    - A provider-stream interruption is already **Failed + released** [HLD B2.2 last row], and MAX_TOKENS is already **Incomplete + released** [B2.2, G-32].
- **Six direct conflicts with confirmed HLD rules.** They need your decision and an HLD v0.8. I have not resolved them.
    1. **Concurrent limit 1 → 2.** This changes a Confirmed business rule [HLD B2.1 step 3, C2 `active_user_id` unique index, C5 "One active job", Part E "Active generation jobs per user = 1", U1 "a job is already running"]. The unique index **cannot express 2**, and C5's fairness argument rests on 1.
    2. **Failed now keeps its partial text** [New §2.4, §4]. Confirmed G-33.3 says the opposite: "any text that had already streamed is **cleared**" [HLD U2 Failed, C6 Failed row, B2.2 last row, C9 "Failed mid-stream: text cleared"].
    3. **Refresh after Failed shows the partial output** [New §2.4]. This conflicts with:
        - G-33.2 and C6 "Navigate away and back": an Incomplete or Failed result that ended while the user was away "is **not** shown, only a short info toast";
        - C6 Cleanup: "a request without Last-Event-ID for an ended Incomplete or Failed generation receives only its final event and no text";
        - Part E: "Incomplete partial text on the server: None" (Confirmed G-33.2).
    4. **Refresh during processing shows the persisted output as static text, not replayed as streaming** [New §2.4]. Today a page load resumes the stream from seq 0, and the server re-sends every chunk as ordinary `chunk` events [HLD C6; Code `useGeneration.ts:324`, test "streaming streams from 0"]. The data exists, because chunks are kept while the generation is active, but there is no "snapshot" concept.
    5. **"Connecting…" text in the output** [New §2.2] versus U2 "While queued or processing: … **No** queue position, wait time or **status text**" (Confirmed). The conflict is real only when the connection drops while queued or before the first token.
    6. **The D-021 poll rule** ("marked failed when the status connection stays unavailable after retries") [D-021 chat] contradicts New §2.1 ("Connection Lost is not a server-side result"). Under §2.1 an unreachable status endpoint is a browser connection state and must never become Failed.
- **What A5.3 needs.** The A5.3 engine (uncommitted) has a solid core:
    - seq de-duplication, session staleness, resume-never-starts, and one transport seam (D-014).
    - It must be **partially redesigned** in four areas:
        - (a) **Connection loss is a Failed state that clears the text.** `failState(..., 'interrupted', GENERATION_CONNECTION_LOST_MESSAGE)` sets `status: 'failed'` and `text: ''` [Code `useGeneration.ts:263-271`, `generationState.ts:154-167`; test `useGeneration.test.ts:293-320` asserts `text: ''`].
        - (b) **Retry timing is wrong.** Reconnects wait a fixed 2 s, 5 times (about 10 s, not 60 s), and one failed status poll is final [Code `useGeneration.ts:40,49,202-206`].
        - (c) **The engine follows exactly one generation.** `begin()` kills the previous one, so it can never toast a background Generation A [Code `useGeneration.ts:143-150`].
        - (d) **Generate is blocked whenever anything is active** [Code `useGeneration.ts:294`, `quickGenerate.ts:28-30`].
- **Major risks.**
    - A native `EventSource` cannot set `Last-Event-ID` on a _new_ connection, yet the engine-owned reconnect design depends on it.
    - The status endpoint limit of 60/min per user is reached exactly by two generations polling every 2 s.
    - With **1 generation worker** (HLD C4.5, C5), Generation B is accepted at once but cannot _start processing_ until A ends (up to 150 s). The brief's "without waiting for A to finish" is only true for acceptance.
    - Per-user fairness breaks once a user can hold two jobs.
- **Gemini behaviour is described only from the HLD's provider design.** The `finishReason` values (e.g. `MAX_TOKENS`) and what happens on Google's side when the HTTP stream closes are **unverified against the live API** [HLD B2.2 bullet "must be checked against the current Gemini API docs"].

---

## 2. Confirmed New Business Rules (consolidated, as stated by the user)

| #   | Rule                                                                                                                                                                                                                                        | Source                 |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| N1  | Browser connection state (Connected / Reconnecting / Connection Lost) is separate from server state (Queued / Processing–Streaming / Completed / Failed / Incomplete / Cancelled). Connection Lost is never a server result                 | [New §2.1]             |
| N2  | A browser drop never cancels, fails or stops the worker. The worker keeps receiving Gemini output and persisting it                                                                                                                         | [New §2.1]             |
| N3  | On a browser drop: show "Connecting…", keep the received text, reconnect automatically, and disable Generate for up to 1 minute from the loss                                                                                               | [New §2.2, §3.1]       |
| N4  | Reconnect within 1 minute: resume the missing events (replay if retained). If they are no longer retained but the full output exists, show it at once                                                                                       | [New §2.2, §2.3, §3.1] |
| N5  | Still disconnected after 1 minute: enable Generate. The 1 minute is a UI rule only. There is no 10-minute browser deadline                                                                                                                  | [New §2.2]             |
| N6  | The 10-minute rule is post-end stream-event retention only                                                                                                                                                                                  | [New §2.3]             |
| N7  | Replay uses event ids / seq / Last-Event-ID, in order and without duplicates                                                                                                                                                                | [New §2.3]             |
| N8  | Refresh: identify the generation by id and ask the server for its real state. Processing → show persisted text as static, then only the missing events. Completed → full output. Failed → partial output + Failed message. Never POST again | [New §2.4]             |
| N9  | Concurrent limit per user = **2** (was 1). Each generation has its own id, stream, state, reservation and completion                                                                                                                        | [New §2.5]             |
| N10 | Rate limit stays 6 requests/min per user, separate from the concurrent limit                                                                                                                                                                | [New §2.6]             |
| N11 | Starting B clears A's text from the main output. A keeps running. When A completes it is saved to history, a toast is shown, and nothing is injected into the output box                                                                    | [New §3.2]             |
| N12 | A reconnect after B started never restores A into the main box. A's completion or failure is handled independently                                                                                                                          | [New §3.3]             |
| N13 | Laravel↔Gemini failure → Failed. Keep the partial text and show it if connected. Show a clear "AI provider connection interrupted" message. Enable Generate, release the credit, no history entry. Gemini never resumes                     | [New §4]               |
| N14 | MAX_TOKENS → Incomplete. Keep and show the partial text with an explicit Incomplete notice. Release the credit, no history entry. Provider tokens are not refunded                                                                          | [New §5]               |
| N15 | Credit: Completed with full output persisted → charge (also when the browser was disconnected). Failed and Incomplete → release. Browser delivery failure alone never releases. Charge and release are idempotent and happen at most once   | [New §6]               |
| N16 | Unchanged: only Completed goes to history; queued-only cancel with release; no cancel after the provider started; independent ids; no mixing                                                                                                | [New §7]               |

D-021 values approved in chat:

- the Cancelled, Expired and Connection-lost messages;
- 5 reconnect attempts at 2/4/8/16/30 s, then Connection Lost;
- status retries at 1/2/4 s;
- transport errors kept separate from status;
- a temporary problem never marks Failed and never triggers a duplicate request.

How they reconcile with N3–N5 is in §8.3.

---

## 3. HLD v0.7 Comparison

| #   | HLD section / rule                                                                                                                                                                                                   | Existing HLD behaviour (quote / summary)                                                                                                                                                                                                           | New decision                                                                                         | Difference                                                                                                          | Required action                                                                                        |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| H1  | B2.1 step 3; C2 "One active job per user, enforced by the database"; C5 "One active job"; Part E "Active generation jobs per user: 1 (queued + running), Confirmed"; U1 "Disabled … a job is already running"; F R13 | "If the user already has a queued or running generation, reject it before any credit is touched. **[Confirmed]**" A unique `generations.active_user_id` gives at most one active row                                                               | N9: 2                                                                                                | Confirmed rule reversed. The index design cannot hold 2                                                             | HLD v0.8 rewrite of the enforcement (see §7.2). Update U1, Part E, C9 ("one active job per user"), R13 |
| H2  | C5 intro (fairness)                                                                                                                                                                                                  | "Fairness comes mostly for free from the one-active-job rule … FCFS … is also round-robin over users"                                                                                                                                              | N9                                                                                                   | Fairness argument no longer holds                                                                                   | New per-user fairness rule (§7.3) [Open Q6]                                                            |
| H3  | C4.5 / C5 Components / C6 FPM pool                                                                                                                                                                                   | 1 generation worker, `max_concurrency` 1, sse pool 3 children; "normally only one stream is open"                                                                                                                                                  | N9                                                                                                   | B waits for A on 1 worker. With 2 actives per user, up to 2 streams per user may be open                            | State this explicitly in U2 and C5 [Open Q6]                                                           |
| H4  | U2 Failed; C6 "Failed" row; B2.2 "Stream interrupted after text started → Streamed text cleared"; G-33.3; C9 "Failed mid-stream: text cleared"                                                                       | "any text that had already streamed is **cleared** … Nothing is kept or saved. **[Confirmed v0.4: G-33.3]**"                                                                                                                                       | N8, N13: Failed shows the partial output                                                             | **Direct conflict** with Confirmed G-33.3                                                                           | Your decision [Open Q1]. If accepted, rewrite G-33.3, U2, C6, B2.2, C9                                 |
| H5  | U2 "Navigating away and back"; C6 "Navigate away and back"; G-33.2; Part E "Incomplete partial text on the server: None"                                                                                             | Incomplete/Failed that ended while away → not shown, toast only. Incomplete text "never restored"                                                                                                                                                  | N8: refresh after Failed shows partial output; Completed shows full output; Incomplete not mentioned | Conflict for Failed; Incomplete unspecified                                                                         | [Open Q2]. If accepted, rewrite G-33.2, C6 Cleanup and Navigate rows, E row                            |
| H6  | C6 Cleanup (F-09)                                                                                                                                                                                                    | Replay of an **ended** generation only to a reconnect with Last-Event-ID inside 10 min. "A request without Last-Event-ID for an ended Incomplete or Failed generation receives only its final event and no text, and page loads never ask for one" | N8 Failed refresh needs text without Last-Event-ID                                                   | Conflict (follows H5)                                                                                               | Change this only together with H5                                                                      |
| H7  | C6 "Reconnection", "Connection length"                                                                                                                                                                               | `id: seq`; EventSource resends Last-Event-ID; server sends `retry: 2000` and ends each request after ~60 s with a `reconnect` hint                                                                                                                 | N3, N4, N7                                                                                           | Compatible. The HLD relies on the browser's own reconnect, while A5.3 has the engine reconnect itself (see R2)      | Specify a `last_event_id` query parameter (§7.5)                                                       |
| H8  | C6 table, page-load resume (U2 "resumes it from the generation id … the stream once processing")                                                                                                                     | A resumed active generation re-streams from seq 0 as ordinary chunk events                                                                                                                                                                         | N8: show persisted text as static, then only the missing events                                      | Gap (no snapshot concept)                                                                                           | Add a snapshot / catch-up rule (§7.5)                                                                  |
| H9  | U2 "While queued or processing … No queue position, wait time or status text. [Confirmed]"                                                                                                                           | Logo only                                                                                                                                                                                                                                          | N3 "Connecting…"                                                                                     | Conflict if the drop happens while queued or before the first token                                                 | [Open Q9]                                                                                              |
| H10 | B2.2 "Stream interrupted after text started" → "technical failure message (G-33.3)": "Generation failed because of a technical problem. No credit was used. Please try again."                                       | Generic message                                                                                                                                                                                                                                    | N13: a specific "AI provider connection was interrupted" message                                     | New wording; error code `interrupted` already exists in the design                                                  | Wording needed [Open Q4]. Add a per-code message to U2/B2.2                                            |
| H11 | B2.2 MAX_TOKENS rows; U2 Incomplete; G-32; G-33.1                                                                                                                                                                    | Incomplete + released + partial shown + amber notice. MAX_TOKENS with empty text → Failed                                                                                                                                                          | N14                                                                                                  | **Identical** (N14 adds the "provider tokens not refunded" note, already in C5.1 "Limitations")                     | None. Optionally add the explicit note to U2                                                           |
| H12 | B3.1 state diagram; C3; Part E "Credit per outcome"                                                                                                                                                                  | Finalise only on Completed; release on Incomplete, Failed, Cancelled, Expired, watchdog, deletion; `UPDATE … WHERE status='reserved'`; unique ledger key per generation; "Not dependent on concurrency limits"                                     | N15                                                                                                  | **Identical**                                                                                                       | None, apart from wording for 2 reservations (Dashboard "reserved" can be 2×cost)                       |
| H13 | C5.1, B2.3                                                                                                                                                                                                           | At most one Gemini call; no retry; uncertain → Failed and released                                                                                                                                                                                 | N13 "Do not assume Gemini resumes"                                                                   | Identical                                                                                                           | None                                                                                                   |
| H14 | C5 / Part E rate limit                                                                                                                                                                                               | 6/min on POST /generations; status endpoint 60/min per user                                                                                                                                                                                        | N10                                                                                                  | Identical for POST. The **status 60/min** collides with two pollers at 2 s (30 + 30 = 60)                           | Technical [Rec §7.6]                                                                                   |
| H15 | U2 cancel; A3 `/generations/{id}/cancel`; B3.1                                                                                                                                                                       | Cancel only while queued, release                                                                                                                                                                                                                  | N16                                                                                                  | Identical. New question: may A be cancelled while it runs in the background as a queued job?                        | [Open Q9]                                                                                              |
| H16 | B2.1 "Generation states"                                                                                                                                                                                             | queued → processing → streaming → completed / incomplete / failed, plus cancelled, expired                                                                                                                                                         | N1 lists 6 server states and omits **Expired**                                                       | Likely just an omission                                                                                             | Confirm Expired stays [Open Q13]                                                                       |
| H17 | B1.4 deletion (F-04)                                                                                                                                                                                                 | "an active generation, even one streaming, is removed", locks user → wallet → generation → reservation                                                                                                                                             | N9                                                                                                   | Must cover 2 active generations, with a deterministic lock order between them                                       | Technical [Rec §9.3]                                                                                   |
| H18 | U2 Completed / C6 Completed / B4.1                                                                                                                                                                                   | Completed is saved automatically with its prompt; `done {content_id}`                                                                                                                                                                              | N11 (A saved when it completes in the background, plus a toast)                                      | Saving: identical. The toast is new                                                                                 | New UI rule for background toasts [Open Q4, Q8]                                                        |
| H19 | C2 `generation_stream_chunks` "type (chunk, done, error)" vs C6 "event type (chunk, done, incomplete, error)"                                                                                                        | Pre-existing internal inconsistency                                                                                                                                                                                                                | n/a                                                                                                  | `incomplete` is missing from C2                                                                                     | Fix in v0.8 (editorial)                                                                                |
| H20 | C2 `generations` has `completed_at` only; C6 "deleted 10 minutes after the generation **ends**"                                                                                                                      | No `ended_at` / `finished_at` for failed, incomplete or expired                                                                                                                                                                                    | N6                                                                                                   | The start of the retention clock is undefined for non-Completed outcomes                                            | Technical [Rec §7.4]                                                                                   |
| H21 | A3 "Non-page endpoints"                                                                                                                                                                                              | Lists POST /generations, /stream and /cancel; **omits** `/generations/{id}/status` (defined in C6)                                                                                                                                                 | n/a                                                                                                  | Pre-existing gap                                                                                                    | Editorial fix in v0.8                                                                                  |
| H22 | B4.3 Delete: "clears the prompt and output stored on the matching generation record" vs C2 (no output column on `generations`; "no partial text is ever stored")                                                     | Pre-existing ambiguity                                                                                                                                                                                                                             | §2.3 asks where completed output is stored                                                           | Completed output lives in `contents.content_html/content_text` (C2, B4.1). The generation row holds only the prompt | Editorial fix [Open Q12]                                                                               |

---

## 4. Current Codebase Comparison

### 4.1 Backend: verified absent

- **Absent:**
    - `app/Models` contains only `User.php`.
    - `app/Http/Controllers` contains only `Settings/*`.
    - There are no Jobs, Services, Events or Console scheduled tasks for generations.
    - `database/migrations` contains four starter files.
    - There is no `config/ai.php` or `config/generation.php` (CURRENT_STATUS "Phase 0 steps": 0.5/0.6 deferred to Stage C).
- **Not configured yet:** `config/queue.php:43`: `'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90)`. The HLD value of 240 is not set (expected, Stage C).
- **Preview mocks only:**
    - `app/Dev/Mock/MockGenerate.php:48-54` (singular `activeGeneration` with ids …098 queued and …099 streaming; `lastCompleted`; `lastDidNotComplete`);
    - `MockDashboard.php:43` (singular `activeGeneration` for the `generation-running` state).
- **Answers to the brief's §2.3 audit questions** (design only, nothing is implemented):

| Question                            | Answer (HLD design)                                                                                                                                                                       | Implemented?            |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------- |
| Where are chunks persisted?         | MySQL table `generation_stream_chunks` (generation_id, seq, attempt_no, type, payload, created_at; PK (generation_id, seq)) [HLD C2, C6]                                                  | No                      |
| Laravel Cache or another store?     | No. The cache is only for stats, settings and rate limiters [C7.2]. Redis is an upgrade path only [C6 last paragraph]                                                                     | —                       |
| Model / service / cache key         | Not named in the HLD beyond the table. No class names                                                                                                                                     | —                       |
| How seq is generated                | By "the single worker that owns the generation, strictly increasing". Writes are idempotent per (generation_id, seq), guarded by `claim_token` [C6 "Event ordering", C5.1]                | No                      |
| How Last-Event-ID replay works      | SSE `id: seq`; endpoint `SELECT seq > n ORDER BY seq` every 300–500 ms; client ignores seq ≤ last applied [C6]                                                                            | Client side only (mock) |
| When the 10-min timer starts        | "after the generation ends" [C6 Cleanup, Part E]. There is no column for "ended" except `completed_at` (H20)                                                                              | No                      |
| Which cleanup deletes them          | "Scheduler" [Part E row "Incomplete partial text on the server"]. No job or command is named                                                                                              | No                      |
| Completed output stored separately? | Yes: `contents` (content_html, content_text) written in the finalise transaction together with `done {content_id}` [C2, C6 "Completed", B2.1]. Chunks are "never a store of results" [C6] | No                      |

- **Conclusion for §2.3:** replaying _individual_ events after a generation ends works only for 10 minutes and only from `generation_stream_chunks`. After that, only the Completed `contents` row exists; nothing exists for Failed or Incomplete. Storing the completed output does **not** make individual SSE events replayable, which is what you suspected.

### 4.2 Frontend (A5.3, uncommitted): actual vs expected

| Area                      | Current behaviour (verified)                                                                                                                                                                                                                                        | Expected under the new decisions                                                                                                            | Files / symbols                                                                                                                        | Modification                                                                 |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Connection loss           | After `MAX_RECONNECTS` (5) disconnects without progress → `finish(failState(state,'interrupted',GENERATION_CONNECTION_LOST_MESSAGE))`. Status becomes `failed`, **text cleared**, `onFinished('failed')` [`useGeneration.ts:256-280`; `generationState.ts:154-167`] | A separate `connection` field (connected / reconnecting / lost). Text kept. Server status unknown, not failed. No `onFinished`              | `useGeneration.ts`, `generationState.ts` (`GenerationState`, `failState`, `GENERATION_CONNECTION_LOST_MESSAGE` kept as a message only) | Redesign of the reconnect branch and the state type                          |
| Reconnect timing          | Fixed `RECONNECT_DELAY_MS = 2000`; `MAX_RECONNECTS = 5`. The count resets on any new event [`useGeneration.ts:40,49,237`] → gives up after ≈10 s                                                                                                                    | "Connecting…" up to a 60 s wall clock; backoff attempts (D-021 2/4/8/16/30)                                                                 | same                                                                                                                                   | Replace the counter with a wall-clock grace timer plus a backoff schedule    |
| Status poll failure       | One `!result.ok` → `failState` (Failed, text cleared) [`useGeneration.ts:202-206`; test `:433-442`]                                                                                                                                                                 | Network error → reconnecting/lost; only an explicit server `failed` status (or a definitive 404) is final                                   | `useGeneration.ts poll()`; `GenerationStatusResult` in `actions/generation.ts`                                                         | Add an error kind to the transport result (`network` / `not_found` / `http`) |
| Stream open failure       | `handlers.fail(message)` → Failed [`useGeneration.ts:281-287`]                                                                                                                                                                                                      | Distinguish "cannot open: not found / forbidden" (final) from "network" (reconnecting)                                                      | `GenerationStreamHandlers.fail`                                                                                                        | Add a reason to `fail`, or route network errors to `disconnect`              |
| One generation per engine | `begin()` stops everything and bumps `session`. Callbacks of the old generation become stale [`useGeneration.ts:143-150`]                                                                                                                                           | Foreground generation plus up to one background generation tracked for completion toasts                                                    | `useGeneration.ts`                                                                                                                     | New layer: a per-id tracker/registry (§8.2)                                  |
| Start guard               | `start()` refuses while `isActive` [`useGeneration.ts:294`]. `generateBlockReason` returns "A generation is already running" when `running` [`quickGenerate.ts:28-30`]; `isRunning` also counts an un-handed-over `activeGeneration` [`useGeneration.ts:438-445`]   | Allowed when the foreground is in Connection Lost (≥60 s) and the server count < 2. Blocked while connected-active or within the 60 s grace | `useGeneration.ts`, `useGenerationForm.ts:65-77`, `quickGenerate.ts`, `tests/js/lib/quickGenerate.test.ts:40-42`                       | Partial revision                                                             |
| Failed shows text         | `failState` clears text; `GenerationOutput.vue:28-34` shows text only for streaming, incomplete and completed                                                                                                                                                       | Depends on [Open Q1]                                                                                                                        | `generationState.ts`, `GenerationOutput.vue` (temporary; A5.4 replaces it)                                                             | Wait for the decision                                                        |
| Failure message           | Every `error` event → `GENERATION_FAILED_MESSAGE` (HLD text), ignoring `event.message`/`code` [`generationState.ts:144-149`]                                                                                                                                        | Per-code message (provider interrupted, blocked, …)                                                                                         | `generationState.ts`                                                                                                                   | Small change once the wording is approved                                    |
| Failure code clash        | `GenerationFailureCode` has `interrupted` [`types/generation.ts:87-94`]. The engine also uses `'interrupted'` for a _browser_ give-up [`useGeneration.ts:267`]                                                                                                      | `interrupted` = server-side provider-stream interruption only (HLD B2.2). Browser loss is not a failure code                                | `useGeneration.ts`, `types/generation.ts`                                                                                              | Remove the client use                                                        |
| Resume after refresh      | `resume()` → `openStream` with `lastSeq` 0 → all chunks arrive as `chunk` events and append [`useGeneration.ts:318-327`; test `:444-464`]                                                                                                                           | Static snapshot first, then live events only                                                                                                | `useGeneration.ts`, transport contract                                                                                                 | Add a snapshot/catch-up flag (§7.5, §8.4)                                    |
| Page props                | `activeGeneration: ActiveGeneration \| null` (singular) [`types/pages/generate.ts:16`, `types/pages/dashboard.ts:39`]; mocks singular                                                                                                                               | Up to 2 active generations                                                                                                                  | types, `MockGenerate.php`, `MockDashboard.php`                                                                                         | Change to a list, or a foreground plus a background id [Open Q7]             |
| Reserved credits          | Comment "Credits held for a running generation (0 or the generation cost)" [`types/pages/dashboard.ts:12`]                                                                                                                                                          | 0, 1× or 2× cost                                                                                                                            | types comment, `MockDashboard` state                                                                                                   | Small change                                                                 |
| Transport contract doc    | Says the browser sends Last-Event-ID on its own reconnects, **and** that the engine closes the EventSource and reconnects with `lastSeq` [`actions/generation.ts:23-30`]                                                                                            | Must define how `lastSeq` reaches the server on an engine-opened EventSource                                                                | `actions/generation.ts`                                                                                                                | Doc + Stage D: `?last_event_id=` (R2)                                        |
| Mock                      | Every stream drops once and re-sends one duplicate; prompt words `cutoff` / `fail` / `slow` [`dev/actions/generation.ts`]                                                                                                                                           | Scenarios for: long drop (>60 s), drop during queue, provider interruption, background completion while B runs, refresh snapshot            | `resources/js/dev/actions/generation.ts`                                                                                               | Extend (preview only)                                                        |
| Done event                | `done` carries `content_id` **and** `content_html` [`types/generation.ts:68`]; HLD C6 says `done {content_id}`                                                                                                                                                      | Needed for "show full output at once"                                                                                                       | —                                                                                                                                      | Keep; record it as a contract extension in v0.8                              |

Kept as-is: `applyStreamEvent` seq de-duplication and ignore-after-final, `actionForServerStatus`, session/attempt staleness guards, resume-never-POSTs, cancel only while queued, `useGenerationEngine` scope disposal, and the D-014 seam.

---

## 5. Completed Work Impact

| Item                                                                                                             | Current                                                                                                                                                                  | New                                                                                                                         | Why it conflicts        | What to modify                                                      | Verdict                                                                         |
| ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- | ----------------------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| **A5.3 engine** `useGeneration.ts`                                                                               | Single-generation state machine; connection loss = Failed; fixed reconnect; poll error = Failed                                                                          | Separate connection state; 60 s grace; backoff; poll retries; multi-id tracking; snapshot on resume                         | N1–N5, N8, N9, N11, N12 | Reconnect branch, poll error branch, start guard, new tracker layer | **Partially revise.** Keep the core; redesign the connection and multi-id parts |
| `lib/generationState.ts`                                                                                         | `GenerationEngineStatus` mixes server and client states; `failState` clears text; one failure message                                                                    | Split `serverStatus` and `connection`; message per code                                                                     | N1, N13, Q1             | Types and helpers                                                   | Partially revise                                                                |
| `composables/actions/generation.ts` (D-014 contract)                                                             | `ok:false + message` only                                                                                                                                                | Error kinds; snapshot; `lastSeq` semantics                                                                                  | §2.3, D-021             | Contract types and doc                                              | Partially revise (small)                                                        |
| `useGenerationForm.ts`, `lib/quickGenerate.ts`                                                                   | `running` blocks                                                                                                                                                         | "can start" computed from the engine (grace elapsed, count < 2) and a new reason text for 2 active                          | N5, N9                  | `blockReason` input                                                 | Small revision; test `quickGenerate.test.ts:40-42` changes                      |
| `GenerationOutput.vue` (temporary)                                                                               | No Connecting… state                                                                                                                                                     | Connecting… / Connection Lost lines                                                                                         | N3                      | —                                                                   | Leave as-is; A5.4 replaces it anyway                                            |
| `types/pages/generate.ts`, `types/pages/dashboard.ts`, `MockGenerate.php`, `MockDashboard.php`                   | Singular `activeGeneration`                                                                                                                                              | List (≤2) or foreground + background                                                                                        | N9                      | Types, mocks, preview tests (`tests/Feature/Dev/*Preview*`)         | Partially revise                                                                |
| `dev/actions/generation.ts`                                                                                      | Short drop only                                                                                                                                                          | More scenarios                                                                                                              | Review needs            | Preview only                                                        | Extend                                                                          |
| Tests `tests/js/composables/useGeneration.test.ts`                                                               | Asserts Failed and `text: ''` after 5 reconnects (`:293-320`); poll failure → Failed (`:433-442`); second start refused (`:225-234`); resume streams from 0 (`:444-464`) | New semantics                                                                                                               | N1–N9                   | Rewrite these 4 cases, keep the others                              | Partially revise                                                                |
| `tests/js/lib/generationState.test.ts`                                                                           | Active statuses, mapping                                                                                                                                                 | Plus connection state helpers                                                                                               | —                       | Add cases                                                           | Keep and extend                                                                 |
| `app.ts`, `dev/bootstrap.ts`, `PreviewToolbar.vue` (A5.3 preview bootstrap ordering)                             | Preview bootstrapping                                                                                                                                                    | —                                                                                                                           | —                       | —                                                                   | **Unchanged**                                                                   |
| A5.1 template browser, A5.2 `WorkspaceForm.vue` (committed)                                                      | —                                                                                                                                                                        | —                                                                                                                           | —                       | Only the block-reason text if Q5 changes it                         | Unchanged                                                                       |
| A3 Dashboard (approved): `QuickGenerate.vue`, `DashboardStats` reserved note                                     | One running                                                                                                                                                              | Two holds possible; background toast on the dashboard                                                                       | N9, N11                 | A5.5 handles it                                                     | Small                                                                           |
| docs: HANDOFF "Pending user confirmation" list (connection-lost message, MAX_RECONNECTS 5, failed poll → failed) | Pending                                                                                                                                                                  | Superseded by D-021 and this brief                                                                                          | —                       | Update after approval (not now)                                     | Revise later                                                                    |
| Previous audit `docs/AUDIT-generation-engine-2026-11-27.md` (untracked)                                          | Contains R-10 (10-minute termination, partial history) and R-CR (unknown → refund)                                                                                       | **Withdrawn by this brief:** no 10-minute browser deadline (N5), no partial history (N16), browser loss never refunds (N15) | —                       | Mark it superseded, or delete with your approval                    | Superseded                                                                      |

---

## 6. Remaining Work Impact (actual plan: CURRENT_STATUS / HANDOFF)

| Task                                                               | Planned now                                                                                                   | New behaviour required                                                                                                                                                                                                                            | Scope change?                  | New dependencies                       | Tests to add/update                                                                                                            |
| ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------ | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| **A5.3 rework** (new sub-step before A5.4; ID to be chosen by you) | —                                                                                                             | §5 engine changes                                                                                                                                                                                                                                 | New work (Opus: complex logic) | Answers to Q1–Q11; D-021 written down  | Engine tests in §10                                                                                                            |
| **A5.4** Output panel                                              | Animated logo, live Markdown, auto-scroll, TipTap, Incomplete notice, "Failed clears", did-not-complete toast | Connecting… indicator (where allowed, Q9); Connection Lost message; Failed with or without partial (Q1); provider-interrupted message (Q4); background toasts; snapshot rendering without re-animation; auto-scroll behaviour on a catch-up burst | **Yes**: grows                 | Engine rework first                    | Component tests: connecting, lost, failed-with-partial, toast doesn't touch the box                                            |
| **A5.5** Dashboard Quick Generate on the engine                    | Same engine                                                                                                   | Same, plus background toast on the dashboard; refresh Recent Content and stats when a background A completes (Stage D)                                                                                                                            | Small growth                   | A5.4                                   | Dashboard variant tests                                                                                                        |
| **A5.6** Checks + review                                           | Tests, Chrome review                                                                                          | New review scripts: drop <60 s, drop >60 s then B, reconnect after B started, refresh mid-stream                                                                                                                                                  | Grows                          | Mock scenarios                         | Vitest + Chrome review                                                                                                         |
| A6 Content History + editor                                        | List and editor                                                                                               | A background A appears in history; the toast may link to it                                                                                                                                                                                       | Minimal                        | —                                      | none new                                                                                                                       |
| A7 Billing                                                         | History, packages                                                                                             | Reserved can be 2× cost                                                                                                                                                                                                                           | Minimal                        | —                                      | —                                                                                                                              |
| A9 Admin user detail                                               | Generation metadata                                                                                           | Possibly 2 active rows; statuses unchanged                                                                                                                                                                                                        | Minimal                        | —                                      | —                                                                                                                              |
| A11 AI providers monitoring                                        | Provider stats                                                                                                | `interrupted` vs `timeout` error classes visible                                                                                                                                                                                                  | Minimal                        | Phase 6 mapping                        | —                                                                                                                              |
| Stage B review                                                     | Full UI review                                                                                                | Include the new states                                                                                                                                                                                                                            | Small                          | —                                      | —                                                                                                                              |
| **Stage C phase 0** (0.5–0.6 config)                               | `config/ai.php`, `config/generation.php`, `retry_after`                                                       | Add `max_active_per_user = 2`; status-endpoint limit keyed per generation or raised; retention 10 min                                                                                                                                             | Small                          | —                                      | Config smoke test                                                                                                              |
| **Phase 3 ⚠️** wallets, ledger, reservations                       | Reserve with one-active check                                                                                 | Active-count check (≤2) under the user lock; deterministic order when 2 reservations are released together (deletion)                                                                                                                             | **Yes**                        | HLD v0.8 H1                            | Concurrency: 3 parallel requests with plenty of credit → 2 accepted; 2 credits and 3 requests → 2; 1 credit and 2 requests → 1 |
| **Phase 6 ⚠️** Gemini driver                                       | Driver, finish mapping, health                                                                                | Classify a mid-stream connection drop as `interrupted` (distinct from `timeout`) for the N13 message; close the HTTP stream on cooperative stop                                                                                                   | Small                          | Live API check (unverified items §7.7) | Fake streamed bodies: drop after N chunks; MAX_TOKENS; empty MAX_TOKENS                                                        |
| **Phase 7 ⚠️** generation engine, claim, watchdog, status + SSE    | Per HLD                                                                                                       | Replace `active_user_id`; per-user fairness; status endpoint returning `{status, last_seq}`; SSE `last_event_id` query parameter; snapshot/catch-up; chunk prune job with a defined end timestamp; optional partial text for Failed (Q1/Q2)       | **Yes**                        | v0.8                                   | §10 backend list                                                                                                               |
| Phase 8 content                                                    | Save/search/edit                                                                                              | none                                                                                                                                                                                                                                              | No                             | —                                      | —                                                                                                                              |
| Phases 10–11 admin, deletion, maintenance                          | Deletion removes "an active generation"                                                                       | Remove up to 2, in id order                                                                                                                                                                                                                       | Small                          | Phase 3                                | Deletion with 2 actives (queued + streaming)                                                                                   |
| **Stage D** wiring                                                 | Swap transport bodies and mock props                                                                          | EventSource reconnect with the query parameter; props list; a background tracker survives Inertia navigation only if it is in the persistent layout (Q8)                                                                                          | Small                          | —                                      | Prop-shape tests for the list                                                                                                  |
| Stage E / C9                                                       | HLD C9 suite                                                                                                  | Update rows "one active job per user", "Failed mid-stream: text cleared", "navigate away and back"; add the §10 cases                                                                                                                             | Yes                            | —                                      | —                                                                                                                              |

**Recommended order:** answers to §11 → DECISIONS (D-021 revised, plus new entries) → HLD v0.8 → A5.3 rework → A5.4 → A5.5 → A5.6 → continue A6+. The Stage C phase 3/7 designs follow the updated HLD.

---

## 7. Backend / Server Architecture Recommendations [Rec, all Stage C]

**7.1 Independence (already in the HLD; keep).**

- The worker never reads browser state.
- The SSE endpoint is a read-only poller. A dropped client only ends that PHP-FPM request (`connection_aborted()`) and never touches the generation row.
- The only things that stop the worker early are cooperative ones: deletion (F-04) and the watchdog/claim token. Keep it that way. **Do not add a "client gone" cancel.**

**7.2 Concurrent limit 2.**

The unique `active_user_id` index allows only 1. Options:

| Option          | How                                                                                                                                                                   | Pros                                                                   | Cons                                                                               |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| A (recommended) | Count active rows (`status IN (queued, processing, streaming)`) **under the user row lock** that the reservation transaction already takes (lock order user → wallet) | Simple. Already serialised by the existing lock. Limit is configurable | No database-level guard if some code path skips the lock                           |
| B               | Nullable `active_slot` TINYINT (1 or 2) with unique (user_id, active_slot). Pick the free slot inside the same lock; null it on end                                   | Database guard like today's design                                     | More code; slot bookkeeping on every final transition (watchdog, expiry, deletion) |

- I recommend A plus a daily consistency check (as in C3).
- Adopt B if you want the database to enforce it, as v0.7 intended ("enforced by the database").

**7.3 Fairness with 2 per user.**

- Change "older queued generation waiting" to order by (the user's running count ascending, `queued_at`). Then a user's second job never goes ahead of another user's first job.
- **Trade-off:** slightly more complex SQL on the capacity check, in exchange for no starvation.
- **State this in the UI and HLD:** with 1 worker, B waits until A ends (at most ~150 s) and may hit the 5-minute queue expiry under load.

**7.4 Stream retention.**

- Add `ended_at` (or reuse `completed_at` for every final state) set in the final transaction.
- A scheduled prune every minute deletes chunks where `ended_at < now − 10 min`, in batches. The HLD names no job; a name such as `PruneStreamChunks` is a technical choice.
- Final events (`done` / `incomplete` / `error`) are rows too, so they are pruned the same way. After pruning, the status endpoint (not SSE) is the source of truth for the final status.

**7.5 Replay and snapshot.**

- **Engine-opened reconnects:** `GET /generations/{id}/stream?last_event_id=n`. The server takes the header or the query value, whichever is larger. Reason: a brand-new `EventSource` cannot set `Last-Event-ID`; only the browser's internal auto-retry sends it.
- **Snapshot on page load (N8):**
    - When `last_event_id` is absent or 0 and the generation is active, the endpoint first sends one `snapshot {seq: max, text: concatenated chunks}` event, then live chunks with seq > max.
    - The client renders the snapshot as static text. This needs a new event type, so it is an HLD v0.8 change.
    - **Alternative without a new event:** the first poll already returns all existing rows in one batch, so the client could treat "the first batch after a resume" as static. That is cheaper but implicit.
- **Ended generation, no Last-Event-ID:**
    - Completed → `done {content_id, content_html}` (full output at once, N4/N8).
    - Failed / Incomplete → today only the final event. Partial text only if Q1/Q2 approve it, and then only inside the 10-minute window.

**7.6 Status endpoint.**

- Return `{status, last_seq, content_id?}` so a reconnecting page knows whether to replay, show the full output or show final.
- **Rate limit:** key it per generation (`user:id:gen:id`) at 60/min, or raise the per-user limit to 120/min. Today's 60/min per user is reached exactly by two 2 s pollers.
- **Alternative:** poll a background generation every 10 s.

**7.7 Gemini interruption and token limit** (HLD design; **unverified against the live API**).

- **On a mid-stream drop:**
    - Guzzle throws (connection reset, or the 30 s idle / 150 s total timer).
    - The driver returns `finish=error`, class `network` or `timeout`.
    - The worker writes the `error {code: interrupted}` event and, in one transaction: status `failed`, reservation released (conditional update), lease deleted, `ended_at` set.
    - The chunks already written stay until pruning. There is no retry, ever (C5.1).
- **Whether Google stops generating, or bills tokens, after the client closes is unverified.** Assume tokens may be counted (C5.1 "Limitations").
- **MAX_TOKENS:**
    - The last SSE chunk carries `candidates[0].finishReason = "MAX_TOKENS"` (per the HLD; verify in Phase 6).
    - Text present → `incomplete`. Empty text → Failed.
    - Thinking tokens can consume the budget (B2.2, C4.2).
- **Missing or unknown finish reason** → Failed `malformed`.

**7.8 Deletion with 2 actives.** Inside the deletion transaction, lock the generations in id order, then their reservations in the same order. This keeps one deterministic order alongside C3's user → wallet → generation → reservation.

---

## 8. Frontend / UI State Management Recommendations [Rec]

### 8.1 State model

```text
GenerationView (per generation id)
  serverStatus: queued | processing | streaming | completed | incomplete | failed | cancelled | expired | unknown
  connection:   connected | reconnecting | lost        (browser only, never sent anywhere)
  lostSince:    timestamp | null                       (wall clock of first loss)
  text, lastSeq, contentId, contentHtml, failureCode, failureMessage
```

- `unknown` = we lost contact before learning the outcome.
- **Connection Lost is `connection: lost` with `serverStatus` unchanged or unknown.** It never calls `onFinished`, never clears the text and never changes credits in the UI.

### 8.2 Multiple ids

- A small per-page `GenerationRegistry`:
    - `foreground` = the id shown in the output box;
    - `background` = at most one older id still active.
- **Starting B:**
    - Only allowed when the foreground is `connection: lost` with `now − lostSince ≥ 60 s`, or the foreground is final.
    - The registry moves A to background, closes A's stream and timers, and polls A's status slowly (e.g. 10 s, Q3).
    - Every callback carries its own id plus a session token. That is today's `session` guard, applied per id.
- **When A reaches a final state:**
    - Toast for Completed ("Open in History" link); for Failed, per Q4.
    - Never write into the foreground view.
- **A reconnect for A after B started is ignored** for the box (N12). Its status is read only for the toast.

### 8.3 Reconciling D-021 with the 1-minute rule

| Item                           | D-021 (chat)                                          | New brief                                              | Agree / conflict                                                                                                                                   | Rec                                                                                                                                                                                            |
| ------------------------------ | ----------------------------------------------------- | ------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Reconnect attempts             | 5 with waits 2/4/8/16/30 s, then Connection Lost      | Connecting… up to 1 min, then enable Generate          | **Mostly agree**: the waits sum to exactly 60 s. Each attempt's own duration (a failing connect can take seconds) pushes the 5th failure past 60 s | Use **one wall-clock 60 s deadline** from the first loss as the authority. Backoff attempts are scheduled inside it; the deadline, not the attempt count, flips to `lost` and enables Generate |
| After the deadline             | Connection Lost (stop)                                | "continue attempting" is stated only during the minute | **Unclear**                                                                                                                                        | Q3: keep retrying every 30 s until A ends, B starts or the page is left?                                                                                                                       |
| Status poll retries            | 3 at 1/2/4 s (≈7 s), then failed if still unavailable | Connection Lost is not a server result                 | **Conflict**                                                                                                                                       | Status failures follow the same 60 s connection rule → `lost`, never `failed`. Failed only when the server says `failed`                                                                       |
| Transport vs status separation | Yes                                                   | Yes                                                    | Agree                                                                                                                                              | Error kinds in the transport result                                                                                                                                                            |
| No duplicate request           | Yes                                                   | Yes                                                    | Agree                                                                                                                                              | Unchanged                                                                                                                                                                                      |
| Messages                       | Cancelled / Expired / Connection-lost texts           | —                                                      | Agree                                                                                                                                              | Show the Connection-lost text at the 60 s deadline                                                                                                                                             |

### 8.4 Other points

- **Refresh:**
    - Props list the active ids (≤2). The newest becomes foreground (Q7).
    - The engine asks for the status first, then opens the stream. The snapshot is rendered as static text and only seq > snapshot is appended.
    - The 60 s grace is in memory and restarts on reload (Q11).
- **Generate button rules:**
    - Disabled while the foreground is active and connected, or within the grace period.
    - Enabled after the grace period if credits ≥ cost and the server-reported active count < 2.
    - A server rejection for "2 already active" is shown as a toast or reason (wording Q4).
- **Auto-scroll:** do not animate the snapshot. Keep "auto-scroll unless the user scrolled up" (U2) for live chunks only.
- **Toast scope:**
    - Engines are disposed on unmount (`useGeneration.ts:395`), so toasts appear only while Generate or Dashboard is open.
    - Global toasts need the tracker in the persistent app layout (Q8).
    - After the tab is closed, no toast is possible without a server-side notification or flash (Q8).

---

## 9. Credit Management and Concurrency Analysis

**9.1 Rules vs HLD.** N15 equals HLD B3.1 and Part E row by row:

- Completed → finalise (−cost ledger row) in the same transaction that saves `contents`.
- Failed, Incomplete, Cancelled, Expired, watchdog, deletion → release with no ledger row.
- Browser delivery is never an input.
- C5.1 adds one case: a crash after the call marker → Failed and released, even if Gemini finished. That is consistent with "authoritative server result", because nothing was persisted.

**9.2 Idempotency (design).**

- `credit_reservations` status update `WHERE id=? AND status='reserved'` inside the wallet lock, continue only on 1 changed row.
- Unique `(type, reference_type, reference_id)` on the ledger.
- Finalise is conditional on `status='streaming' AND claim_token=?`.
- These make double charge, double release and release-after-charge impossible [HLD B3.1, C5.1]. **None of it is implemented** (no migrations).

**9.3 Races with two concurrent generations.**

| Race                                        | Outcome under the HLD design                                                                     | Rec                                                                             |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------- |
| Two (or three) POSTs at once                | Serialised on the user row lock → wallet; the count (≤2) and available ≥ cost are checked inside | Test 3 parallel requests                                                        |
| A finalises while B reserves                | Both take user → wallet; serialised; `available = balance − reserved` stays correct              | —                                                                               |
| A finalises while B fails                   | Each locks its own generation and reservation after the wallet; no cross-row conflict            | —                                                                               |
| Watchdog fails A while A's worker finalises | Claim token plus conditional finalise: exactly one wins                                          | —                                                                               |
| Deletion with A and B active                | One transaction must lock 2 generations and 2 reservations                                       | Lock in id order (§7.8)                                                         |
| User has 1 credit, A reserved, tries B      | Rejected (available 0); the UI shows "out of credits" after the grace period                     | Fine; the block reason order in `generateBlockReason` already puts credits last |
| Reserved display                            | Dashboard "reserved" can be 2× cost                                                              | Update the type comment and stats copy                                          |
| Admin adjustment during 2 reservations      | Same wallet lock                                                                                 | —                                                                               |

**9.4 Rate vs concurrent.**

- POST 6/min counts attempts, including rejected ones (Laravel `RateLimiter`).
- The concurrent check happens after it.
- The status endpoint has its own limit (§7.6). Do not share keys.

---

## 10. Test Coverage Requirements

**Frontend (Vitest, A5.3 rework / A5.4–A5.6)**

- _Normal:_ start → queued polls → stream → done. Snapshot then live chunks on resume, with no duplicate text.
- _Connection:_
    - A drop shows `reconnecting`, keeps the text and keeps Generate disabled.
    - Reconnect at 10 s resumes with `lastSeq` (no duplicates or gaps).
    - At 60 s (fake timers) → `lost`, Generate enabled, text kept, `onFinished` not called, the server status is not failed.
    - The backoff schedule is attempted inside 60 s.
    - Poll network errors follow the same rule.
    - An explicit server `failed` is final.
    - A stream open "not found" is final; a network open error is not.
- _Refresh:_
    - resume queued (poll);
    - resume streaming (snapshot static, then live);
    - resume ended Completed (full output from `done`);
    - ended Failed or Incomplete per Q1/Q2;
    - never calls `start`.
- _Concurrent:_
    - Start B after A is lost: A moves to background, the box shows B only.
    - A's late chunks are never applied to B.
    - A completes → one toast, B untouched.
    - A fails → per Q4, B untouched.
    - Reconnect of A after B started is ignored for the box.
    - A third start is refused or shown when 2 are active.
    - Generate reason texts.
- _Failed:_ the provider-interrupted message per code; text kept or cleared per Q1.
- _Incomplete:_ the notice, text kept, Copy only (unchanged).
- _Mock scenarios_ for the Chrome review.

**Backend (Pest, Stage C/E; extends C9)**

- _Concurrency:_
    - 3 parallel POSTs with enough credits → 2 accepted, the 3rd rejected before any reservation.
    - 2 credits and 3 requests → 2.
    - 1 credit and 2 requests → 1.
    - Ledger sum = balance.
    - `reserved` = sum of open reservations.
- _Fairness:_ user X with 2 queued and user Y with 1 queued, one slot → Y's job runs before X's second job.
- _Browser independence:_ the SSE client disconnects mid-stream → the worker completes, the content is saved, 1 ledger row, the reservation finalised.
- _Provider interruption:_ the fake stream drops after N chunks → `failed`, code `interrupted`, released, no content, exactly 1 call, chunks kept until the prune.
- _MAX_TOKENS_ with and without text (existing C9 rows).
- _Replay:_
    - `?last_event_id=n` and the header both resume at n+1;
    - ordered; no duplicates;
    - after the 10-min prune, a Completed generation returns `done` with content and a Failed one returns the final event only (or partial per Q2);
    - prune timing based on `ended_at` for every final state.
- _Snapshot:_ an active generation without a last id returns one snapshot, then live.
- _Status endpoint:_ returns `last_seq`; per-generation rate limit; 404 for other users and admins (G-9).
- _Idempotency:_ duplicate finalise/release (job re-delivery, watchdog race) → exactly one effect.
- _Deletion with 2 actives_ (queued + streaming) → both released, no content, no deadlock (parallel deletion and finalise).
- _Config:_ `max_active_per_user = 2`; 150 < 170 < 180 < 240 still holds.

**E2E (Playwright)**

- Go offline for 20 s → resume.
- Go offline for 70 s → Generate enabled → start B → back online → A's completion toast and B intact.
- Reload mid-stream → static text, then continuing.

---

## 11. Unresolved Questions (no guesses; decision needed)

| #   | Question                                                                                                                                                                                                                                                           | Why it is needed                                                                                          | Conflicts with                     |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------- | ---------------------------------- |
| Q1  | Should **Failed** keep and show the partial text? For every failure with text, or only provider interruption (N13)? Copy allowed?                                                                                                                                  | §2.4 and §4 say show it; Confirmed G-33.3 says clear it                                                   | HLD U2, C6, B2.2, G-33.3, C9       |
| Q2  | After a **refresh**, may a Failed (and Incomplete?) generation show its partial text from the retained chunks? For how long (only the 10-min window)? Incomplete is not mentioned in §2.4                                                                          | Requires changing "page loads never ask for one" and Part E "Incomplete partial text on the server: None" | G-33.2, C6 Cleanup / Navigate rows |
| Q3  | After the 1-minute deadline, does the page keep trying to reconnect to A (until A ends, B starts or the page is left)? After B starts, should A be tracked by background status polling (needed for the toast)? At what interval?                                  | §2.2 says "attempt to reconnect" only within the minute; §3.2/§3.3 need A's outcome later                 | D-021 "then Connection Lost"       |
| Q4  | Exact wording for: the provider-interrupted Failed message; the "earlier generation completed" toast; whether a background A that **fails** gets a toast (and its text); the "2 generations already running" rejection; the label "Connecting…" vs "Reconnecting…" | I must not invent copy                                                                                    | HLD has only the generic message   |
| Q5  | Is the server limit of 2 **unconditional** (a user may run 2 in parallel from two tabs or devices while both are connected), or meant only for the "lost A" case? In one tab, is Generate disabled while A is active and connected (my reading of §2.2)?           | It changes the UI rules, the fairness load and cost exposure                                              | —                                  |
| Q6  | Accept that with 1 generation worker B only _queues_ while A runs? Accept the per-user fairness rule in §7.3?                                                                                                                                                      | The brief expects B "without waiting for A to finish"                                                     | C4.5, C5                           |
| Q7  | On refresh or navigation with 2 active generations, which one owns the output box (the newest)? Do the props become a list?                                                                                                                                        | Singular props today                                                                                      | U2 / C6 navigate rule              |
| Q8  | Toast scope: only on Generate/Dashboard, or app-wide (persistent layout)? If the tab was closed when A finished, should the next page load show a flash ("An earlier generation finished")?                                                                        | Engines are disposed on unmount                                                                           | —                                  |
| Q9  | If the drop happens **while queued** or before the first token, is "Connecting…" allowed despite U2 "no status text"? Can a background A that is still queued be cancelled, and from where?                                                                        | U2 Confirmed text rule; Cancel exists only in the output panel                                            | U2, A3 cancel                      |
| Q10 | Confirm D-021 is revised: (a) a single 60 s wall-clock deadline replaces "5 attempts then lost" as the authority (backoff kept inside it); (b) status-poll exhaustion becomes Connection Lost, **not** Failed                                                      | The D-021 text as approved in chat conflicts with N1                                                      | D-021 chat                         |
| Q11 | Should the 60 s grace survive a page reload (it would need storage), or restart on reload (my default)?                                                                                                                                                            | Edge case                                                                                                 | —                                  |
| Q12 | Fix the pre-existing HLD inconsistencies in v0.8? (C2 chunk types missing `incomplete`; A3 table missing `/status`; B4.3 "output stored on the generation record"; `done` carrying `content_html`)                                                                 | Editorial; affects Stage C contracts                                                                      | H19, H21, H22                      |
| Q13 | Confirm **Expired** stays a server state (the brief's list omits it; D-021 has its message)                                                                                                                                                                        | Completeness                                                                                              | B2.1                               |
| Q14 | Technical (I can decide with your approval): add `ended_at` for every final state as the start of the 10-min retention clock; snapshot event vs "first batch is static"; `active_user_id` replaced by count-under-lock (option A) or slots (option B)              | Design choices, not business rules                                                                        | C2, C6                             |
| —   | **Unverified against the live Gemini API:** `finishReason` names (`STOP`, `MAX_TOKENS`, safety values); whether closing the HTTP stream stops generation or billing on Google's side; thinking-token accounting                                                    | Phase 6 must check the current docs (HLD B2.2 says so)                                                    | —                                  |

---

## 12. Recommended Next Steps (safe order)

1. You answer Q1–Q13. I decide nothing in §11 myself.
2. Record the decisions in `docs/DECISIONS.md` with your approval:
    - D-021, revised per Q10 (messages, 60 s wall-clock deadline, backoff, poll rule);
    - a new entry for concurrency 2 plus fairness;
    - a new entry for the Failed/refresh partial-text rules (Q1/Q2);
    - a new entry for background toasts (Q3/Q4/Q8).
3. You approve an HLD v0.8 change list covering U1, U2, B2.1 step 3, B2.2, B3.1 (wording for 2 holds), B1.4, C2 (index, `ended_at`, chunk types), C5 (fairness, limit), C6 (replay query param, snapshot, status payload, cleanup, navigate rule), C9, Part E, Part F R13/R15, Part G (new entries) and A3 (status endpoint). Then the HLD is edited (only with your approval).
4. A5.3 rework (Opus 5.5): split state, connection grace, transport error kinds, registry for foreground/background, snapshot handling, mock scenarios, rewritten tests. Run Vitest and `composer ci:check`.
5. A5.4 output panel (Sonnet 5.5) on the revised engine, followed by A5.5 and A5.6 with the new Chrome review scripts.
6. Continue with A6 onwards unchanged.
7. Stage C phases 3, 6 and 7 (Opus designs the logic) follow v0.8. Stage D wires `?last_event_id`; Stage E adds the C9 rows in §10.
8. Update CURRENT_STATUS and HANDOFF after the approvals. Mark the previous audit as superseded.

---

## 13. Final Impact Checklist

| Item                                                          | Status                                                                   |
| ------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Backend generation code exists                                | **No** (verified). Nothing to revise                                     |
| HLD supports browser/server independence                      | **Yes** (C6 design)                                                      |
| HLD supports Last-Event-ID replay within 10 min after the end | Yes, but needs a query param for engine-opened reconnects                |
| HLD supports showing persisted text as static after a refresh | **No.** Needs a snapshot rule                                            |
| Concurrent limit 2                                            | **Conflicts** with Confirmed rule and DB index → v0.8                    |
| Fairness with 2 per user                                      | Needs a new rule                                                         |
| Failed keeps partial text                                     | **Conflicts** with G-33.3 → Q1                                           |
| Refresh shows Failed partial                                  | **Conflicts** with G-33.2 / C6 → Q2                                      |
| "Connecting…" while queued                                    | **Conflicts** with U2 → Q9                                               |
| D-021 vs 1-minute rule                                        | Waits sum to 60 s (agree); poll rule conflicts → Q10                     |
| Incomplete (MAX_TOKENS) rules                                 | Identical to the HLD                                                     |
| Provider interruption → Failed + release                      | Identical; the message is new → Q4                                       |
| Credit rules and idempotency                                  | Identical to the HLD; not implemented                                    |
| Rate limit 6/min                                              | Unchanged; the status endpoint limit needs adjusting                     |
| A5.3 engine                                                   | Partial redesign (connection state, reconnect, poll, multi-id, snapshot) |
| A5.3 tests                                                    | 4 cases rewritten, many added                                            |
| Page props / mocks                                            | Singular → list (≤2)                                                     |
| A5.4 / A5.5 / A5.6 scope                                      | Grows                                                                    |
| Stage C phases 0, 3, 6, 7, 10–11                              | Affected                                                                 |
| Gemini finishReason / close semantics                         | **Unverified** against the live API                                      |
| Project files modified by this audit                          | **None**                                                                 |
