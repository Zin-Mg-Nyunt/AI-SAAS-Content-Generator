> **Historical (2026-11-27):** superseded by HLD v0.8 (finalized 2026-11-27, amended 2026-11-28) and `docs/DECISIONS.md` D-021 to D-028. Its cancellation and concurrency statements are also superseded by D-028 (one active generation per user; cancel while queued, processing or streaming). Not a current rule source: its proposals on cancellation, replay and wording were settled by D-027. Kept only to explain why the documentation changed; where it differs from them, HLD v0.8 and the D-entries win. Its recommendations R-10 (10-minute termination, partial history) and R-CR (unknown outcome → refund) were withdrawn by the user.
>
> **Status:** audit report only, not an authoritative spec. Prepared by Opus 5.5 on 2026-11-27 for the user's review. HLD v0.7 and docs/DECISIONS.md remain authoritative until the user approves changes. Open decisions: F1–F12 (section 16).

# Generation engine audit: Connection Lost, credit attribution and cancellation

Audit only. I changed no files, committed nothing and started no server.

Labels used throughout:

- **[HLD]** is a quote or citation from `docs/HLD — AI-Content-Generator.md` v0.7.
- **[Doc]** is a citation from DECISIONS, CURRENT_STATUS or HANDOFF.
- **[Code]** is behaviour I verified in the source.
- **[Assumption]** is not verified.
- **[Rec]** is my recommendation and needs your approval.

---

## 1. Executive Summary

**Three of your premises differ from HLD v0.7.** Each is a key finding.

1. **The concurrent limit is 1, not 2.**
    - [HLD] B2.1 step 3: "One active job: if the user already has a queued or running generation, reject it…" (Confirmed).
    - C2 enforces this with the unique `generations.active_user_id` index. C5 ("One active job…"), Part E ("Active generation jobs per user | 1 (queued + running) | Confirmed business rule") and U1 ("Disabled… a job is already running") say the same.
    - C5's fairness argument depends on it: "since each user has at most one waiting or running job, a first-come-first-served order… is also round-robin over users."
    - Going to 2 is a change to a confirmed business rule.

2. **The rate limit is 6 per minute, not 10.**
    - [HLD] C5 "User concurrency and rate limits": "Starting value **6 per minute**". Part E has "Generation requests per user per minute | 6". G.4 has "6 generations per user per minute (G-17)".
    - The status endpoint has its own limit of 60 per minute (C6, E).
    - The HLD has no 10/min value anywhere.

3. **The "10-minute recovery limit" in the HLD is a chunk retention and replay window after the generation has ended.** It is not a connection recovery window and not a process termination deadline.
    - [HLD] C6 Cleanup: "Chunks are deleted 10 minutes after the generation ends… replays chunks of an ended generation only to a reconnect that carries Last-Event-ID within that window." The same applies in E, F-09 and G.4.
    - The server already ends every generation far earlier:
        - queue wait expiry 5 min
        - first-token timeout 15–20 s
        - stream idle timeout 30 s
        - total generation timeout 150 s
        - job timeout 170 s
        - worker timeout 180 s
        - watchdog fails a run after 60 s without a heartbeat (C5 "Timeouts are separate", E)
    - So the worst case is about 5 min queued plus about 150 s running.
    - A "terminate after 10 minutes" deadline would almost never fire. By 10 minutes the server outcome is always already final (Completed, Incomplete, Failed, Expired or Cancelled).
    - The two mechanisms are separate, and neither depends on the browser.

**The worker never depends on the browser.**

- [HLD] B2.1 and C6: the worker writes chunks to MySQL, and SSE only reads them.
- So the user's own network failure can never change the server-side outcome. A generation whose viewer disconnected still ends Completed: saved and charged.
- This makes your attribution table almost mechanical:

| Server outcome | What it covers                                                                                   | Credit under today's rules                      |
| -------------- | ------------------------------------------------------------------------------------------------ | ----------------------------------------------- |
| Failed         | Every server-side failure: our app, the provider, or an ambiguous worker-to-Gemini network error | Released, which equals your "Refund"            |
| Completed      | The only case where "no refund for the user's network" applies                                   | Charged; the full content is already in history |

- **The real open question** is narrow: should a Completed generation be charged when delivery to the browser failed and the cause can't be proven? Your "unknown → refund" rule would refund it.
- That would let anyone get free content by going offline mid-stream, because the full text is in history anyway. This is a High-risk decision for you (F1).

**Partial output in history reverses confirmed rules.** Saving Failed or Connection Lost generations, with partial output, in Content History reverses:

- G-33.2: Incomplete text "never restored".
- G-33.3: Failed "Nothing is kept or saved".
- B4: "Only Completed generations become history items".
- C2: "no partial text is ever stored".

**Charging on cancel reverses the HLD's cancel rule.**

- [HLD] U2: "A Cancel link is available only while queued". A3 endpoints: cancel only for a queued job. B3.1 and E: release on Cancelled.
- Your rule (cancel after the provider call started means charged) needs a new transition from Reserved to Finalized for Cancelled.
- It also needs a precise boundary. `provider_call_started_at` marks "about to send", not "Gemini started generating" (§7).

**Current code (A5.3, uncommitted)** [Code]:

- Connection Lost is implemented as `failState(..., 'interrupted', GENERATION_CONNECTION_LOST_MESSAGE)`. That sets status `failed` and **clears the text** (`text: ''`).
- Reconnects use a fixed 2 s delay, and the engine gives up after `MAX_RECONNECTS = 5`.
- A single failed status poll ends as `failed` immediately.
- The engine follows exactly one generation; a new start makes the old one's callbacks stale.
- D-021 is therefore not implemented. Your §2.1 and §2.2 (keep the partial text, a reconnecting state) are not met.
- No backend generation code exists. `app/` has only `Models/User.php`, `Http/Controllers/Settings`, `Actions/Fortify` and the `app/Dev/Mock/*` classes. There are no generation migrations, and `config/ai.php` and `config/generation.php` don't exist.
- **The backend has nothing to revise; the HLD and the A5.3 frontend do.**

---

## 2. My Finalized Requirements (as I understood them)

- **R-CL1:** while D-021 retries are running, show a reconnecting state, keep the prompt and partial text, and don't mark Connection Lost.
- **R-CL2:** once retries are exhausted, show the Connection Lost state:
    - keep the partial text and the prompt;
    - show an info message ("server may still be processing; you can start another");
    - re-enable Generate, still subject to the limits;
    - no automatic refund.
    - Connection Lost is a frontend state, not a server failure.
- **R-WS:** one prompt box and one output box.
    - A new generation clears the box.
    - Each generation's prompt, output, status, events and credit stay tied to its own id on the server.
    - Chunks are never mixed across ids.
- **R-10:** if the connection isn't restored within 10 minutes:
    - terminate the generation as far as possible;
    - stop processing;
    - save it in history as `Connection Lost` with the prompt and the partial output;
    - settle the credit by the attribution rules;
    - release slots only after reconciliation.
- **R-DL:** a delayed Completed result is saved with no refund and a toast, without overwriting the current output. A delayed Failed result is saved with its partial text, refunded exactly once, with a toast.
- **R-CR:** refund for our server failure, provider failure, or an undetermined cause. No refund for the user's own network.
    - Refunds are idempotent and tied to the generation id, and decided by the backend.
    - Connection Lost alone never triggers a refund.
- **R-HIS:** the history record keeps the prompt, partial output, id, final status, cause, credit outcome and timestamps, plus a user-facing explanation.
- **R-CON:** concurrent limit of 2.
    - A generation in Connection Lost still occupies a slot.
    - Slots are released only on a safe final state.
    - The 10/min rate limit applies separately.
- **R-CAN:**
    - Cancel before the provider request: no Gemini call, no charge, release, record the cancellation.
    - Cancel after the provider started: try to stop the provider, charge, record Cancelled with the partial output, release after reconciliation.

---

## 3. Current HLD v0.7 Rules (relevant, cited)

**Outcomes and credit**

- B2.1: Completed is saved and charged. Incomplete is shown, not saved, 0 credits. Failed is 0 credits.
- States: `queued → processing → streaming → completed | incomplete | failed`, plus `cancelled` ("user cancelled while queued") and `expired`.
- B3.1: "Only a Completed generation creates a ledger row (−1)". Everything else releases the reservation with no ledger trace.
- Finalise and release are exactly-once through `UPDATE … WHERE status='reserved'`.
- There is a unique ledger key on `(type, reference_type, reference_id)`.
- A8 and E use the same rule: "Reserve 1; charge 1 only when Completed; release on Incomplete, Failed, Cancelled, Expired".
- A8 also says: "no refund ledger rows". That is written for Stripe refunds; the HLD has no concept of a generation-credit "refund", only releasing the reservation.

**Interrupted stream**

- B2.2 row "Stream interrupted after text started | Connection drop, stream-idle timeout, total timeout | Failed | Released | No | Streamed text cleared".
- This "connection drop" is the **worker ↔ Gemini** connection, not the browser.

**Failed and Incomplete in the UI**

- U2: Failed text is cleared, with the message "Generation failed because of a technical problem. No credit was used. Please try again." (G-33.3).
- Incomplete text lives in browser memory only and is never restored (G-33.1, G-33.2).

**Navigate away and back**

- U2 and C6: the page receives only an active generation or the latest Completed one.
- An Incomplete or Failed one shows only the toast "Your last generation didn't complete. No credit was used."

**History**

- B4 and B4.1: only Completed generations are saved.

**Partial text on the server**

- C2 `generations`: "no partial text is ever stored". E: "Incomplete partial text on the server | None".

**Cancel**

- U2: Cancel "only while queued". A3 endpoint `POST /generations/{id}/cancel`: "cancel a queued job and get the reservation back".

**Call marker**

- C5.1: `provider_call_started_at` is "committed before the HTTP request is opened". Every recovery path refuses a second call once it is set.
- C5.1 also has the claim token, the conditional finalise and the heartbeat.

**Cooperative stop**

- B1.4 and F-04: the worker checks its generation at every chunk flush (about 250 ms). If the row is "gone or no longer `streaming`, it closes the Gemini stream and writes nothing more".
- **This is the existing mechanism a cancel-after-start could reuse.**

**SSE**

- C6: `id: seq`, Last-Event-ID resume, the server sends `retry: 2000`, and the client drops events with `seq ≤ lastSeq`.
- Each SSE connection ends itself after about 60 s with a `reconnect` hint.
- Status polling every 2 s while queued.
- Queued generations hold no SSE connection.
- The `sse` FPM pool has `max_children = 3`, sized on the assumption of one active job per user and one worker.

**Concurrency and limits**

- Concurrent limit: 1 (see §1). Rate limit: 6/min (see §1). Provider `max_concurrency` 1 and one generation worker (C4.5, C5, E).

**Provider driver**

- C4.2: `stream(prompt, model, StreamSink)` with `classifyError` returning rate_limit, timeout, server, auth, invalid_request, blocked or network.
- `generation_attempts` stores `error_class`, `http_status`, `finish_reason`, `message` (redacted).

**Admin privacy**

- A7 "Admin privacy boundary": admins see statuses (Completed / Incomplete / Failed / Cancelled / Expired) and error class, never prompts or text (G-9).

---

## 4. Connection Lost: Current vs Intended

| #    | HLD ref                                                | Documented rule                                                                                               | Implemented (verified)                                                                                                                                                                            | Intended                                                       | Required change                                                                                                                                                                              | Completed work affected?                                                                | Phases                           | Risk                                             |
| ---- | ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | -------------------------------- | ------------------------------------------------ |
| CL-1 | C6 "Reconnection"; D-021(2)                            | Browser reconnects with Last-Event-ID; server `retry: 2000`. D-021: at most 5 attempts, backoff 2/4/8/16/30 s | [Code] `useGeneration.ts`: `RECONNECT_DELAY_MS = 2000` fixed (l.40), `MAX_RECONNECTS = 5` (l.49); counter reset on any applied event (l.237)                                                      | D-021 backoff; then Connection Lost                            | Backoff schedule; count only attempts without new text (already true in effect, since final events end the engine)                                                                           | Yes: A5.3 engine and tests (`'fails as interrupted…'`, `'resets the reconnect count…'`) | A5.3 revision, A5.4              | Low                                              |
| CL-2 | C6 "Connection length"                                 | Server ends each SSE connection after about 60 s with a `reconnect` hint                                      | [Code] the transport contract sends both a planned end and a drop to `handlers.disconnect()` (`actions/generation.ts` l.25–28). Both count as a reconnect attempt                                 | Not stated                                                     | [Rec] split a planned `reconnect` hint (immediate, uncounted) from a real drop (backoff, counted). Otherwise a quiet stream during a slow first token (up to 20 s, C5) could use up attempts | Yes: transport contract and engine                                                      | A5.3 revision, Stage C SSE       | Medium                                           |
| CL-3 | D-021(3)                                               | Retry transient status errors 3× at 1/2/4 s; fail only on an explicit server `failed` or after the retries    | [Code] `poll()` l.202–206: `if (!result.ok) finish(failState(...))`, immediately. Test `'fails with the transport message when a poll fails'` asserts this                                        | Same as D-021                                                  | `GenerationStatusResult` needs an error kind (network / 5xx / 404 / 401 / 429). 404 and 401 are final; network and 5xx are retried                                                           | Yes                                                                                     | A5.3 revision; Stage D transport | Medium                                           |
| CL-4 | C6 transport; D-021(3)                                 | —                                                                                                             | [Code] `stream.fail(message)` (HTTP error opening the EventSource) finishes as failed immediately (l.281–287)                                                                                     | Transient errors must not mark failed                          | Same error-kind split for stream open. A 5xx or 502 from nginx/FPM (sse pool full) must be retried, not failed                                                                               | Yes                                                                                     | A5.3, Stage C/D                  | Medium                                           |
| CL-5 | U2 (no reconnecting state defined)                     | Logo while queued or processing; no status text                                                               | [Code] `GenerationOutput.vue` shows "Waiting…" only when the text is empty; there is no reconnecting indicator while text exists                                                                  | A reconnecting/waiting state with the text kept                | Engine exposes `connection: 'live' \| 'reconnecting' \| 'lost'` separate from `status`; the UI shows a subtle "Reconnecting…"                                                                | Yes (temporary output)                                                                  | A5.3 revision, A5.4              | Low                                              |
| CL-6 | U2 Failed (G-33.3); D-021(1) message                   | Failed clears text. D-021 Connection Lost message approved                                                    | [Code] the Connection Lost path calls `failState()`, which sets `text: ''` and status `failed` (`generationState.ts` l.154–167). Test asserts `text: ''`                                          | Keep the partial text and prompt; a state distinct from Failed | New engine status `connection_lost` (non-final for the server, terminal for the live view), keeps the text, not `failed`. `onFinished` must not report `failed`                              | Yes                                                                                     | A5.3 revision; A5.4              | **High** (currently destroys text you want kept) |
| CL-7 | U1 "Disabled… a job is already running"; C5 one active | Server rejects a second POST while one is active                                                              | [Code] after Connection Lost the status is final, so `isActive` is false and Generate is re-enabled. With HLD v0.7 the server would reject (one active job), so the user would get an error toast | Generate re-enabled if a slot is free (limit 2)                | Depends on F3 (the concurrency limit)                                                                                                                                                        | Partly                                                                                  | A5.4/A5.5, Stage C               | Medium                                           |
| CL-8 | U2 message text                                        | —                                                                                                             | [Code] message = D-021 text. It lacks "you can start another generation" and "server may still be processing"                                                                                     | Both phrases                                                   | Wording update (§11)                                                                                                                                                                         | Small                                                                                   | A5.4                             | Low                                              |
| CL-9 | C6 F-09                                                | Replay only with Last-Event-ID within 10 min after the end; page loads never request replay                   | [Code] after Connection Lost the engine stops everything (`finish` → `stopAll`), so there is no background tracking                                                                               | Track the old generation for delayed toasts                    | New detached-generation watcher, or server-driven notices (§11)                                                                                                                              | New work                                                                                | A5.4/A5.5, Stage C/D             | Medium                                           |

**Timing fact.** D-021's backoff totals about 2+4+8+16+30 = 60 s of waits, plus connect times. So the frontend reaches Connection Lost after about 1 minute, not 10 minutes. This is consistent with your §2.2 (Connection Lost is a frontend state), but the "10 minutes" belongs only to the server side.

---

## 5. Ten-Minute Termination and Recovery

**They are two separate mechanisms** (confirmed from the HLD).

| Mechanism                                       | What it is                                                                                                                                                                                          | What it does not do                                                                |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| Chunk retention / replay window (C6 Cleanup, E) | Starts when the generation _ends_. Allows a Last-Event-ID reconnect to fetch the missing tail                                                                                                       | Doesn't keep a process alive, doesn't terminate anything, and never touches Gemini |
| Process lifetime                                | Bounded by the C5 timers: queue expiry 5 min, first token 15–20 s, idle 30 s, total 150 s, job 170 s, worker 180 s, watchdog 60 s. The worker writes chunks regardless of whether anyone reads them | —                                                                                  |

**Expiring the SSE replay window does not terminate a Gemini request.** By the time it starts, the request has already ended.

**Consequences for R-10:**

- A generation can't still be running 10 minutes after the browser lost the connection. [HLD-derived] Since queue expiry plus total timeout is about 7.5 min, it can't even be running 10 minutes after it was submitted.
- "Terminate after 10 minutes" therefore needs no new kill mechanism. What you're really asking for is a **reconciliation and labelling rule**: what history status and credit outcome a generation gets when the browser never received its final event.
- If you want 10 minutes to mean something, the closest existing hook is the **chunk-cleanup moment**: "the generation ended, and its final event was never delivered to any SSE connection before its chunks were purged".
    - This needs the SSE endpoint to record delivery, e.g. `final_event_sent_at` or `last_sent_seq` on `generations` (new columns).
    - Caveat: sent is not the same as received. PHP can only tell that a write to the socket didn't fail (`connection_aborted()`); TCP buffers mean a "sent" event may never arrive. [General knowledge; not verified on this stack]

**If the provider can't guarantee cancellation.** These existing protections already prevent untracked output, and they hold whether or not Gemini stops:

- the claim token on every write (C5.1);
- the conditional finalise ("commits only if it is still `streaming` with this run's `claim_token`");
- the cooperative stop at each flush (F-04);
- the watchdog.

A stale or terminated worker can't write chunks, content or ledger rows. What can't be prevented: Google may keep generating and count tokens and quota for a closed request (C5.1 "Limitations"; B1.4 "the provider may still count it").

**Resource release** [HLD]:

- The user slot (`active_user_id` set to NULL) and the provider lease are freed in the finalise transaction, or by the watchdog. "Release only after safe reconciliation" is already the design.
- For cancel-after-start, [Rec] distinguish two things:
    - the **user slot**: may be freed when the cancel commits, because the claim token makes the stale worker harmless;
    - the **provider lease** (`provider_leases`, model `max_concurrency`): should be kept until the worker has actually closed the HTTP stream, or until the lease expires. Otherwise the Gemini concurrency limit could be exceeded.

---

## 6. Credit Attribution and Refund Policy

**Terminology mismatch** [HLD]. The HLD never charges first and refunds later. It _reserves_, then _finalises_ (one −1 ledger row) only on Completed, or _releases_ (no ledger row). A8 rules out "refund ledger rows" (written for Stripe).

[Rec] Map your "Refund" to "release the reservation", and decide once, at finalise time. A real post-charge reversal would need a new ledger type (e.g. `generation_refund`, +cost) with the same unique `(type, reference_type, reference_id)` guarantee. It would be needed only if a credit could be reversed after finalise (see F2).

**What each cause can and can't prove**

| Cause                                                                                | Evidence available (HLD-designed, Stage C)                                                                                                                            | Can it be proven?                                                                                     | Server outcome today                                 | Your rule                    | Conflict?                                         |
| ------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | ---------------------------- | ------------------------------------------------- |
| AI provider failure (5xx, 429, auth, blocked, malformed, MAX_TOKENS with empty text) | Gemini HTTP status, error body, `finishReason`; `classifyError`; `generation_attempts.http_status/error_class`                                                        | **Yes** (a response was received)                                                                     | Failed, released                                     | Refund                       | No                                                |
| Provider timeout (first-token / idle / total)                                        | Our timers; `failure_code`                                                                                                                                            | Yes that it timed out; **no** whether Google or our network was slow                                  | Failed, released                                     | Refund (provider or unknown) | No                                                |
| Worker ↔ Gemini network error (DNS, TCP reset)                                       | Guzzle exception class                                                                                                                                                | Ambiguous: our droplet or Google                                                                      | Failed, released                                     | Unknown → Refund             | No                                                |
| Our app failure (exception, job timeout, worker crash, OOM, watchdog, DB error)      | Laravel logs, `error_logs`, watchdog, `failed_jobs`                                                                                                                   | **Yes** for most cases                                                                                | Failed, released                                     | Refund                       | No                                                |
| User's browser / ISP / Wi-Fi drop                                                    | The browser sees a `TypeError` network error or EventSource `onerror`. `navigator.onLine` only reflects the local interface. The server sees at most an aborted write | **No, not provably.** Indistinguishable server-side from a proxy, CDN, nginx or droplet network fault | Worker unaffected, so **Completed (charged, saved)** | No refund                    | Consistent only because the worker completed      |
| Our SSE infrastructure (sse pool full, nginx 502/504, buffering)                     | nginx and FPM logs (not tied to a generation id without extra work); the browser sees an HTTP 5xx and could report it                                                 | Partly: the browser can prove "I got a 5xx" only to itself. Client reports are spoofable              | Worker unaffected, so Completed                      | Our failure → Refund         | **Conflict**: the content was completed and saved |
| Unknown                                                                              | —                                                                                                                                                                     | —                                                                                                     | —                                                    | Refund                       | **Abuse risk** (below)                            |

**Key conclusions**

1. Every server-side non-completion already releases the credit. Your four rules are already satisfied for every case where the server failed.
2. The rules matter only for **server-Completed but browser-didn't-receive-it**.
    - The cause of that delivery failure can almost never be proven: user network and our network/SSE look the same from the server, and client evidence can't be trusted for money decisions.
    - So "unknown → refund" would refund nearly every disconnected-but-completed generation.
    - Since the full text is in Content History, a user could repeatedly disconnect (airplane mode) and get free content. [Assumption: abuse is a concern even with Test-Mode payments]
3. **"Connection Lost alone must not trigger a refund"** is compatible only if the refund decision ignores delivery and uses the server outcome. That is the [Rec] below.

**[Rec] the closest reliable policy**

- Decide the credit solely from the **server-side outcome**, at finalise, exactly once:
    - Completed: charged, because the result was delivered to Content History.
    - Everything else: released.
- Record a separate, informational **delivery flag** (e.g. `delivery = streamed | unconfirmed`) and a **cause classification** that never moves credits:
    - `provider_error`, `provider_timeout`, `app_error`, `network_unknown`, `client_disconnected_unconfirmed`.
- Rejected alternative, for transparency: refund when delivery is unconfirmed and the cause is unknown. That needs a post-finalise reversal path (a new ledger type), is abusable, and contradicts "No refund for user network" whenever the user's network was in fact the cause.

**Accounting requirements vs design** [HLD]

- Already designed: exactly-once (reservation status guard plus unique ledger key); generation id on the ledger row (`reference_id = generation_id`); backend decides (the browser never moves credits).
- **Race analysis:**

| Race                                  | How it resolves                                                                                                         |
| ------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Delayed provider response vs watchdog | Claim token plus conditional finalise: whoever transitions the row first wins; the loser commits nothing                |
| Provider finishing vs user cancel     | The same row lock under lock order user → wallet → generation → reservation (C3); the first committed final status wins |
| Timeout vs late `done`                | The worker's own timers fire before it writes `done`; a late chunk after a timeout is discarded by the status check     |
| Refund twice                          | Impossible with the reservation guard. A new refund ledger type would need its own unique key                           |

---

## 7. Cancellation: Current vs Intended

| #    | HLD ref                   | Documented                                                               | Implemented                                                                                                                                  | Intended                                                                                                                    | Change                                                                                                                                                                                                                                                                                                                         | Completed work?                                                                        | Phases                        | Risk                                                                                                         |
| ---- | ------------------------- | ------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------------------ |
| CN-1 | U2; A3 endpoints; B3.1; E | Cancel only while queued, release, state `cancelled`                     | [Code] `canCancel` only when `status==='queued'` (l.107–112); the mock refuses cancel after start ("already started and can't be cancelled") | Same for queued (no charge)                                                                                                 | None for queued, except the "persist cancellation record in history" part (HLD: Cancelled is not a history item)                                                                                                                                                                                                               | Mock and engine OK                                                                     | A6 if history shows Cancelled | Low                                                                                                          |
| CN-2 | B2.1 states; C5 flow      | `processing` (claimed, before the marker) can't be cancelled by the user | [Code] the engine shows `processing` as streaming; no Cancel                                                                                 | "Before Gemini request sent" covers queued **and** claimed-before-marker                                                    | [Rec] allow cancel in `processing` before the marker. The marker write becomes `UPDATE … SET provider_call_started_at=now() WHERE id=? AND claim_token=? AND status='processing'`; if 0 rows changed, the worker exits without calling. This makes the no-charge boundary **exact** (the database serialises cancel vs marker) | Engine `canCancel`, transport docs                                                     | Stage C job; A5.3/A5.4 UI     | Medium                                                                                                       |
| CN-3 | — (not in HLD)            | —                                                                        | Not implemented                                                                                                                              | Cancel after the provider started: try to stop, charge, persist Cancelled plus partial output, release after reconciliation | New: cancel sets `cancel_requested_at` / status `cancelled` under the lock. The worker sees it at the next flush (F-04 mechanism), closes the Guzzle stream, and stops writing chunks. Finalise moves the reservation to Finalized (−1 ledger) with the partial text saved (if F4 approves)                                    | Yes: UI must show Cancel during streaming with a "1 credit will be used" warning; mock | A5.3/A5.4, A6, A7, Stage C    | **High** (reverses the release-on-Cancelled rule in B3.1/E/A8 and the "charged only when it completes" copy) |

**Feasibility and races**

- **What the marker means.** `provider_call_started_at` is committed _before_ the HTTP request is opened (C5.1). It marks "we are about to send", not "Gemini started generating".
    - Between the marker and the first byte there can be a connect failure, a 4xx/5xx, or a crash. Those become Failed (released) anyway.
    - So the only window where your rule bites is "cancel after the marker, while the request is in flight or streaming".
- **Boundary choice** (decision F5):
    - (a) marker = charge boundary: simple and exact in the database, but it charges even when Gemini returned nothing yet;
    - (b) `first_token_at` = charge boundary: cancel before the first text is free, after it is charged. More user-fair. Also exact, because the worker sets `first_token_at` in its own flush transaction, which serialises with cancel on the row lock;
    - (c) either one, plus "if the provider then fails, release". Already natural, since the first final transition wins.
- **Gemini cancellation** [general knowledge, NOT verified against the live API]:
    - The REST `streamGenerateContent?alt=sse` call has no separate cancel endpoint that I know of. The only lever is closing the HTTP connection (Guzzle stream close or abort).
    - Whether Google stops generating or billing on its side is not guaranteed and is not observable. Treat cancellation as **best-effort on the provider side**.
    - It is **guaranteed on our side**: no more chunks, no finalise of content beyond what was flushed, via the claim token, the status check and the conditional finalise.
    - Free-tier quota may still be consumed (already acknowledged in C5.1 and B1.4).
- **Cancel vs a provider result arriving at the same time.** Both go through the generation row lock; the first committed final status wins.
    - Under your rule both "cancelled after start" and "completed" are charged, so the money outcome is the same. Only the label and the content differ.
    - Cancel vs a provider failure in the same instant: whoever commits first decides charged or released. That is acceptable and deterministic, but must be specified.
- **Browser disconnects after sending Cancel.**
    - If the POST reached the server, the cancel is applied server-side regardless.
    - Make the endpoint idempotent: a repeat returns the current final state.
    - The engine learns the outcome on its next status or stream contact; if none comes, the history and the props on the next page load show it.
    - If the POST never arrived, the generation runs to completion and is charged.
    - The UI must show "Cancelling…" until confirmed and must not claim "no credit used" before the server confirms.
- **The credit boundary can be implemented reliably** with option (a) or (b): both are single-row conditional updates under the HLD lock order. Provider-side stopping is the only part that is best-effort.

---

## 8. Content History and Partial Output Persistence

| #   | HLD ref                                                          | Documented                                                                           | Intended                                                                           | Required change                                                                                                                                                                                                                                             | Risk                           |
| --- | ---------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| H-1 | B4 intro, B4.1 "Saved automatically only when Completed"; A8     | Only Completed generations become history items                                      | Also Failed, Connection Lost, Cancelled (with partial output)                      | Redefine `contents`: add `status`, `cause`, `credit_outcome` (charged / released), `delivery`, `ended_at`; allow `content_text`/`content_html` to be partial. Or add a separate "generation history" view over `generations` plus a new partial-text column | High                           |
| H-2 | C2 `generations` "no partial text is ever stored"; E row; G-33.2 | Partial text lives only in browser memory and in chunks for 10 min                   | Persist partial output                                                             | Partial text must be copied to a durable column at finalise, before chunk cleanup. This reverses G-33.2 (Confirmed v0.4) and widens the data kept (privacy: admin must still never see it, G-9)                                                             | High                           |
| H-3 | G-33.3; U2 Failed                                                | Live Failed clears the streamed text                                                 | Delayed Failed keeps partial output in history; live Failed not stated             | Decision F6: does the live Failed panel still clear (HLD) while history keeps it? Contradictory UX if so                                                                                                                                                    | Medium                         |
| H-4 | U3 list and detail                                               | Rows assume Completed content: editor, Save, Export TXT, Copy, Delete                | Status-aware rows                                                                  | Status badge; filter by status; which actions apply to non-Completed items (edit? export? Incomplete-style read-only?) — decision F7                                                                                                                        | Medium                         |
| H-5 | B4.3 Delete                                                      | Deletes the content and clears the prompt/output on the generation; ledger row stays | Applies to new statuses                                                            | Define delete for non-Completed items (keep the released/charged facts)                                                                                                                                                                                     | Low                            |
| H-6 | U5, C3 history query                                             | Generation rows join `contents`; "Content deleted" otherwise                         | A Cancelled-after-start charge has a −1 row; a Connection Lost item may be charged | The billing description must show the status ("Generation (cancelled)")                                                                                                                                                                                     | Medium                         |
| H-7 | U1 stats; C3                                                     | "Total Generations (successful)", "Credits used this month"                          | —                                                                                  | Define whether charged Cancelled counts as "credits used" (yes, it is a debit) and not as "successful"                                                                                                                                                      | Low                            |
| H-8 | A7 privacy table                                                 | Status list: Completed / Incomplete / Failed / Cancelled / Expired                   | Add Connection Lost / cause                                                        | Extend the admin metadata status list; partial text never in admin props                                                                                                                                                                                    | Medium (privacy test scope C9) |
| H-9 | —                                                                | Incomplete isn't mentioned in your rules                                             | —                                                                                  | Decision F8: does Incomplete stay "not saved" (G-32/G-33.1)?                                                                                                                                                                                                | Medium                         |

**Proposed presentation** [Rec]. One status badge plus one line, reusing the existing tone of the HLD messages:

- "Completed · 1 credit used"
- "Connection lost · Your result was saved in full. 1 credit used." (server Completed, delivery unconfirmed)
- "Failed · Technical problem (AI provider). No credit was used."
- "Failed · Technical problem (our service). No credit was used."
- "Failed · Cause couldn't be determined. No credit was used."
- "Cancelled · Stopped before it started. No credit was used."
- "Cancelled · Stopped after it started. 1 credit used."

Keep "No credit was used" (HLD wording) rather than "1 credit refunded". The HLD never debits these, so "refunded" would not match the Billing history: no +1 row exists. Use "refunded" only if F2 introduces real refund ledger rows.

Keep the history status name **distinct from the live frontend state**. For example, show the live state as "Connection lost" (the D-021 banner) and the history badge as the server outcome plus a "disconnected" marker. That avoids the confusion you flagged. If you want a literal `Connection Lost` final status, it must be a **server** status set by a defined rule (e.g. "final event never delivered before chunk cleanup"; §5), not by the browser.

---

## 9. Concurrent Generation Limit and Rate Limit

**HLD and code facts**

- [HLD] Concurrent limit 1, rate limit 6/min (C5, E, G-17); status endpoint 60/min.
- [Code] The frontend has no rate-limit logic (server-side only); this is correct.
- [Code] `generateBlockReason` (`lib/quickGenerate.ts` l.28) blocks with "A generation is already running" whenever _this page's_ engine is running.
- [Code] `GeneratePageProps.activeGeneration` and `DashboardPageProps.activeGeneration` are a **single** `ActiveGeneration | null` (`types/pages/generate.ts`, `types/pages/dashboard.ts` l.39).

**Are the four concepts distinguished today?**

| Concept                      | Where it lives                                                                              | Separate?                                                     |
| ---------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| Active generation count      | Server only, via the `active_user_id` unique index (designed)                               | Yes                                                           |
| Frontend connection state    | Engine                                                                                      | Not separated: Connection Lost is folded into `failed` (CL-6) |
| Server-side state            | Status endpoint, SSE                                                                        | Yes                                                           |
| Slot reservation and release | `active_user_id` plus `provider_leases`, released at finalise or by the watchdog (designed) | Yes                                                           |

**Changes needed if you confirm a limit of 2** (F3):

1. **Schema:** the nullable-unique `active_user_id` trick can only express 1. Use a per-user slot number (`active_slot` 1 or 2, unique `(user_id, active_slot)`) chosen inside the wallet-locked reserve transaction, or a count check under the user/wallet lock (the lock already serialises, B3.1). Update C2, C5, B2.1 step 3, B3.1 and E.
2. **Fairness:** C5's "FCFS = round-robin over users" no longer holds. [Rec] The "older queued generation" check should prefer users with fewer running jobs, or order by (running count, queued_at).
3. **Capacity:** with one worker and `max_concurrency` 1 (E), Generation 2 simply waits behind Generation 1, for up to about 150 s, within the 5-min queue expiry. Two slots per user doesn't mean parallel processing on the $6 droplet.
4. **SSE pool:** `max_children = 3` was sized for one stream per user (C6, R15, R30). That stays fine with one worker, because queued jobs hold no stream, but it must be re-checked if a second worker is added.
5. **Props and UI:** pages must receive `activeGenerations[]` (or "the one to resume" plus a count). The block reason becomes "You already have 2 generations running". The single workspace resumes only the newest; older ones are tracked as "detached" (toasts only).
6. **Credits:** available = balance − reserved naturally limits a 1-credit user to one generation (B3.1 "Not dependent on concurrency limits"). No change.
7. **Rate limit:** decide 6 (HLD) or 10 (your text) — decision F9. It is independent of the slot count either way.

Your scenario (Gen 1 lost, Gen 2 allowed, Gen 3 refused) works only after F3. Under v0.7, Gen 2 is refused while Gen 1 is active.

---

## 10. Backend Architecture and State Transitions (all new, Stage C; nothing exists yet)

[Rec] Server state machine, extending HLD B2.1:

```
queued ──claim──▶ processing ──marker(conditional)──▶ streaming ─┬─ completed   (charge)
  │                  │                                  │         ├─ incomplete  (release)
  │cancel            │cancel (before marker)            │cancel   ├─ failed      (release; cause recorded)
  ▼                  ▼                                  ▼         └─ cancelled_after_start (charge, partial kept) [F5]
cancelled (release)  cancelled (release)          cancelling → cancelled_after_start
queued ──expiry──▶ expired (release)
```

**Rules**

- Every terminal transition is one conditional `UPDATE … WHERE status IN (active) AND claim_token=?`, inside the user → wallet → generation → reservation lock order.
- That transition sets `active_user_id/slot = NULL` and finalises or releases the reservation exactly once.
- The provider lease is freed by the worker when the HTTP stream is closed, or when the lease expires.

**New columns or fields** (proposed, C2):

- `cancel_requested_at`
- `cause` (enum from §6)
- `partial_text` (if F4)
- `final_event_sent_at` / `last_sent_seq` (if the delivery flag or a `Connection Lost` label is wanted)
- `credit_outcome`
- a `contents.status`-like field, or a new history source

**Worker**

- Status check at every flush already exists (F-04). It must treat `cancelling` as stop.
- At finalise for a cancel, it persists the flushed text.
- The driver needs a way to abort the stream: the `StreamSink` returns "stop", or the driver checks a cancellation callback.

**Endpoints**

- `POST /generations/{id}/cancel`: allowed for queued, processing and streaming; idempotent; returns the resulting state and whether a credit will be charged.
- The status endpoint returns `{status, cause?, credit_outcome?}` for the final state.

**Reconciliation**

- No new 10-minute killer is needed (§5).
- Optional: at chunk cleanup, if `final_event_sent_at` is null, set `delivery = unconfirmed` (informational only).

**Tests (C9 additions)**

- cancel at each boundary (queued, processing before marker, after marker before the first token, streaming)
- cancel vs `done`, cancel vs `error`, cancel vs watchdog
- an idempotent repeated cancel
- a charged-cancel ledger row exactly once
- two-slot limit races (three parallel POSTs, two succeed)
- fairness with two jobs per user
- the privacy scan includes partial text

---

## 11. Frontend UI and Shared Generation Engine

**Required engine changes** (A5.3 revision; `useGeneration.ts`, `generationState.ts`, `actions/generation.ts`):

1. D-021 backoff `[2,4,8,16,30]` s for stream reconnects, and `[1,2,4]` s for status retries. Keep the transport error kinds separate from generation status.
2. A separate `connection` axis (`live | reconnecting | lost`) from `status`.
    - `lost` keeps `text` and `lastSeq`, never calls `failState`, and never claims "no credit used".
    - `onFinished` must not fire as `failed` for a lost connection.
3. A planned SSE end (`reconnect` hint) reconnects immediately without counting (CL-2).
4. **Single workspace with detached tracking.**
    - `start()` while the previous generation is `lost`: allowed (subject to F3). The engine moves the old id into a lightweight "detached" list and starts a fresh session.
    - Chunks can't mix across ids: the existing session and `streamAttempt` guards make old callbacks stale (verified l.98–150, l.221–223).
    - **Gap:** after `begin()` the old generation is forgotten entirely. For R-DL, a detached watcher should poll `status` slowly (e.g. every 10–15 s, within the 60/min budget shared with live polling) until the generation is final. It then shows a toast ("Your earlier generation finished and was saved to Content History" or "…failed. No credit was used.") and never writes into the output box.
    - Alternative: server-side notices delivered through page props or flash on the next visit, which already partly exist as `lastDidNotComplete`.
5. `canCancel` extends to processing and streaming (F5). The cancel confirmation says a credit will be used after start; a "Cancelling…" state lasts until confirmed.
6. Props: `activeGenerations[]` (F3).

**Copy that conflicts with the intended rules** [Code]:

- `pages/user/Generate.vue` l.198–200: "You're charged only when it completes." This is wrong under charge-on-cancel-after-start.
- `GenerationOutput.vue` l.108, the mock cancel message, and D-021(1): "Generation cancelled. No credit was used." This needs a charged variant.
- The D-021 Connection Lost message needs the additions in CL-8. Proposed:

    > We lost the connection to this generation. It may still be running; if it finishes, you'll find it in your Content History. You can start another generation.

**A5.4 output panel** must render: reconnecting, connection lost (with the partial text kept read-only, Copy only), charged/uncharged cancelled, and the detached-result toasts. Whether live Failed still clears depends on F6.

---

## 12. Completed Work and Regression Impact

| Phase / file                                                       | Status                 | Needs revision?                               | What                                                                                                                                                                                                                                                                        |
| ------------------------------------------------------------------ | ---------------------- | --------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A5.3 `resources/js/composables/useGeneration.ts`                   | Uncommitted            | **Yes**                                       | Backoff, the connection axis, lost ≠ failed, transient poll/stream retries, detached tracking, cancel scope                                                                                                                                                                 |
| A5.3 `resources/js/lib/generationState.ts`                         | Uncommitted            | **Yes**                                       | New state fields; `failState` no longer used for connection loss; new messages; cancelled variants                                                                                                                                                                          |
| A5.3 `resources/js/composables/actions/generation.ts`              | Uncommitted            | **Yes**                                       | Error kinds in `GenerationStatusResult` / `fail`; a `reconnect` hint vs a drop; cancel result says charged or not; status result carries cause and credit outcome                                                                                                           |
| `resources/js/types/generation.ts`                                 | Committed              | **Yes**                                       | `GenerationStatus` (new statuses, if any), `GenerationFailureCode` (`interrupted` should not represent the browser connection), `ActiveGeneration` list, history status fields on `ContentSummary`                                                                          |
| `resources/js/types/pages/generate.ts`, `dashboard.ts`             | Committed              | Yes (if F3)                                   | `activeGeneration` becomes a list                                                                                                                                                                                                                                           |
| `resources/js/dev/actions/generation.ts` (mock)                    | Uncommitted            | **Yes**                                       | Simulate a long outage (Connection Lost), transient status errors, a 5xx on stream open, cancel during streaming (charged), delayed completion of a detached job, two active jobs                                                                                           |
| `app/Dev/Mock/MockGenerate.php`, `MockDashboard.php`               | Committed              | Yes (if F3, F4)                               | Active-generations list; did-not-complete notices                                                                                                                                                                                                                           |
| `resources/js/components/generate/GenerationOutput.vue`            | Uncommitted, temporary | Replaced in A5.4 anyway                       | —                                                                                                                                                                                                                                                                           |
| `resources/js/pages/user/Generate.vue`                             | Modified               | Yes                                           | Empty-state copy l.198–200                                                                                                                                                                                                                                                  |
| `resources/js/lib/quickGenerate.ts` (`generateBlockReason`)        | Modified               | Yes (if F3)                                   | Running reason gets a count                                                                                                                                                                                                                                                 |
| `resources/js/composables/useGenerationForm.ts`                    | Modified               | Minor                                         | `running` derives from the server count, not just this engine                                                                                                                                                                                                               |
| `tests/js/composables/useGeneration.test.ts`                       | Uncommitted            | **Yes**                                       | `'fails as interrupted after too many reconnects…'` (asserts `failed` and `text: ''`, which becomes the opposite); `'fails with the transport message when a poll fails'` (becomes retry-then-fail); cancel tests (cancel during streaming); new backoff and detached tests |
| `tests/js/lib/generationState.test.ts`                             | Uncommitted            | Yes                                           | New states                                                                                                                                                                                                                                                                  |
| A3 dashboard (`QuickGenerate.vue`), approved                       | Committed              | Minor (A5.5 was already planned to rework it) | —                                                                                                                                                                                                                                                                           |
| `app/Dev/Mock/MockContent.php`, `MockBilling.php`, `MockAdmin.php` | Committed              | Yes, in A6, A7, A9                            | Status-aware history rows, charged-cancel ledger rows, admin status list                                                                                                                                                                                                    |

Low regression cost overall: A5.3 is uncommitted, and A5.4 onwards hasn't started.

---

## 13. Future Phase / Implementation Impact

- **A5.4** (next): output panel states change (§11). Don't start it before F1–F8 are decided, or Failed / Cancel / Connection Lost will be built twice.
- **A5.5:** Quick Generate gets the same states. A Connection Lost on the dashboard needs a detached-toast policy.
- **A5.6:** extra review scenarios.
- **A6 Content History (U3, B4):** status badges and filters, partial-output rows, action availability per status, delete rules. This is the largest UI change.
- **A7 Billing (U5):** ledger descriptions for charged cancellations. A new type filter applies only if refund rows are introduced (F2). `LedgerType` in `resources/js/types/billing.ts` changes only then.
- **A9 Admin user detail:** status list and cause metadata; privacy scan for partial text.
- **A11 Admin monitoring:** cause classification counts (optional).
- **Stage C:**
    - migrations (§10);
    - ReservationService (finalise-on-cancel);
    - the cancel endpoint;
    - the conditional marker;
    - worker cancellation and abort;
    - the delivery flag;
    - slot schema (F3);
    - fairness tweak;
    - rate-limit config (F9);
    - `config/queue.php` `retry_after` (currently the default 90, [Code] l.43; HLD wants 240; already planned).
- **Stage D:** a real transport with error kinds; EventSource handling of the `reconnect` hint.
- **Stage E:** C9 tests in §10; load test with two slots per user.

---

## 14. Exact HLD Updates Required (pending your decisions; nothing edited)

1. **Document control:** new "Changes in v0.8" table.
2. **A3 Non-page endpoints:** `/generations/{id}/cancel` description (stages, charged or not).
3. **A6 U1:** disabled reason (count-based, if F3).
4. **A6 U2:**
    - Cancel availability;
    - reconnecting and Connection Lost states;
    - Failed text rule (F6);
    - "Navigating away and back" (detached results, toasts);
    - Completed/Incomplete/Failed messages;
    - the "charged only when completes" implication.
5. **A6 U3:** status-aware history list and detail, partial output, actions per status.
6. **A6 U5:** generation rows for charged cancellations (and refunds, if F2).
7. **A7 Admin privacy boundary:** status list; partial text in "never see".
8. **A8 credit rules table:** Cancelled-after-start row; Failed/Incomplete "Not saved" cells; "no refund ledger rows" (if F2).
9. **B2.1:**
    - diagram (cancel paths, conditional marker);
    - step 3 (one active job, if F3);
    - generation states paragraph.
10. **B2.2:** "Stream interrupted" row (clarify it is worker↔Gemini); new cause classification; "Saved to history?" column.
11. **B2.3:** flowchart final states.
12. **B3.1:** state diagram (Cancelled-after-start to Finalized) and the "Only a Completed generation creates a ledger row" statement.
13. **B4 intro, B4.1 "Saved automatically", B4.3 Delete:** non-Completed items.
14. **C2:**
    - `generations` (statuses, new columns, remove "no partial text is ever stored");
    - `contents` (status, cause, credit outcome);
    - `credit_transactions` types (if F2);
    - "One active job per user, enforced by the database" paragraph (F3).
15. **C3:** ReservationService finalise-on-cancel; refund method (if F2).
16. **C4.2:** driver abort/cancellation hook; note that cancellation is best-effort on the provider side.
17. **C5:** fairness paragraph; "User concurrency and rate limits" (F3, F9); "Timeouts are separate" (state that no 10-minute process deadline exists, or add one).
18. **C5.1:** rows for cancel at each boundary; the marker set conditionally.
19. **C6:**
    - Reconnection (D-021 backoff, planned `reconnect` vs drop);
    - Failed and Incomplete rows;
    - Navigate away and back;
    - Cleanup (clarify that the 10-minute window is not a recovery deadline; delivery flag if adopted);
    - SSE pool sizing note (F3).
20. **C9:** new tests (§10, §12).
21. **Part E:**
    - "Active generation jobs per user";
    - "Credit per outcome";
    - "Generation requests per user per minute";
    - "Incomplete partial text on the server";
    - new D-021 retry values.
22. **Part F:** update R13, R15, R30. New risks:
    - abuse through disconnect-refunds (if refunds on unknown delivery);
    - provider keeps processing after cancel (quota);
    - partial-text retention and privacy.
23. **Part G:** new decision rows. G-33.2 and G-33.3 marked superseded (if F4/F6). G.4 "6 generations per user per minute (G-17)".

**DECISIONS.md:** write D-021 (not yet recorded; [Doc] HANDOFF lists these choices as "Pending user confirmation"), plus a new D-entry for whatever you decide here.

---

## 15. Code and Test Changes Required (after approval)

- **Engine** (`useGeneration.ts`): backoff arrays; transient-error retry loop for `status` and stream open; `connection` state; `lost` keeps the text; detached-generation watcher with toasts; cancel during processing and streaming with a `cancelling` sub-state; reset rules (New generation allowed when `lost`).
- **State** (`generationState.ts`): new fields (`connection`, `cause`, `creditOutcome`); updated messages; `failState` only for server-reported failure.
- **Transport** (`actions/generation.ts`):
    - `GenerationStatusResult` becomes `{ok:false, kind:'network'|'server'|'not_found'|'unauthorized'|'rate_limited', message}`;
    - the stream handlers gain `reconnectHint()` and `fail(kind, message)`;
    - the cancel result carries `{charged: boolean}`;
    - the status carries the final `cause` and `credit_outcome`.
- **Types:** `generation.ts` (statuses, failure codes, `ActiveGeneration[]`, history fields), page props, `billing.ts` (if F2).
- **Mock** (`dev/actions/generation.ts`): new prompt keywords for an outage longer than the retries, transient poll errors, a stream-open 5xx, delayed completion, and streaming cancel.
- **Tests:** rewrite the two tests named in §12; add backoff timing, transient-retry, keep-text-on-lost, detached toast, no cross-id chunk mixing (chunks from an old stream after a new start are ignored; already implicitly covered, but make it explicit), and cancel boundaries.
- **Copy:** `Generate.vue` l.198–200; the cancelled messages.
- **Backend:** all new (§10).

---

## 16. Technical Risks and Unresolved Decisions (for your approval; not decided here)

- **F1 (High): charge when the server Completed but delivery to the browser is unconfirmed?**
    - My recommendation: charge. The result is in history, and the cause can't be proven.
    - Your "unknown → refund" rule would refund it, which is abusable.
- **F2 (Medium): "refund" wording and mechanics.**
    - Option A: keep reserve/release (no refund rows); UI says "No credit was used".
    - Option B: introduce post-charge reversal rows (new ledger type, A8 change).
- **F3 (High): concurrent limit 1 (HLD, Confirmed) or 2 (your text)?**
    - Choosing 2 changes the schema, fairness, props and copy.
- **F4 (High): store partial output in history for Failed / Connection Lost / Cancelled?**
    - This reverses G-33.2 and C2; it has privacy and retention implications.
- **F5 (High): the charge boundary for cancel-after-start.**
    - Option a: the call marker.
    - Option b: the first token received.
    - In both cases provider-side stopping is only best-effort.
- **F6 (Medium): does the live Failed panel still clear the text (G-33.3)?**
- **F7 (Medium): actions allowed on non-Completed history items** (edit, Save, Export TXT, Copy).
- **F8 (Medium): Incomplete (MAX_TOKENS).** Stays "shown, not saved, 0 credits"?
- **F9 (Low): rate limit 6/min (HLD) or 10/min?**
- **F10 (Medium): what "10 minutes" should mean.**
    - Option a: drop it as a termination deadline (the server already ends within about 7.5 min worst case).
    - Option b: use it as the chunk-cleanup moment at which an undelivered final event marks the item "connection lost / delivery unconfirmed".
- **F11 (Medium): a literal `Connection Lost` final status**, or the server outcome plus a delivery marker? (Recommendation: the latter.)
- **F12 (Low): detached result notifications.** Client watcher polling, or server notices on the next page load?
- **Unverified risks:**
    - Gemini server-side behaviour on a client connection close (stop or bill) is not verified.
    - PHP-FPM / nginx abort detection fidelity is not verified.
    - Detached polling adds status-endpoint load within the 60/min budget.

---

## 17. Recommended Implementation Order

1. You decide F1–F12 (D-021 included). No code before this.
2. Update the HLD to v0.8 (sections in §14) and record D-021 plus the new decision in DECISIONS.md, then CURRENT_STATUS and HANDOFF. This needs your explicit approval to edit the authoritative docs.
3. **A5.3 revision** (Opus 5.5, engine logic):
    - transport error kinds;
    - D-021 backoff and retries;
    - the connection axis (lost keeps the text);
    - the `reconnect` hint;
    - detached tracking;
    - cancel scope (per F5);
    - updated mock and tests.
4. **A5.4 output panel** (Sonnet 5.5), built on the revised states and copy.
5. **A5.5** Quick Generate on the engine, then **A5.6** review.
6. **A6 History, A7 Billing, A9 Admin** with status, cause and credit-outcome presentation (if F4/F2).
7. **Stage C** (Opus 5.5 designs the logic):
    - schema;
    - lock-ordered conditional transitions;
    - conditional marker;
    - cancel endpoint;
    - worker abort;
    - slot model (F3);
    - fairness;
    - delivery flag (F10/F11);
    - C9 tests.
8. **Stage D/E:** real transport; race and concurrency tests; load test with the final slot count.

**Main files inspected:**

- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/docs/HLD — AI-Content-Generator.md` (v0.7 changes, A3 endpoints, U1–U5, A7 privacy, A8, B1.4, B2.1–B2.3, B3.1, B4, C2, C3, C4.2/C4.5, C5, C5.1, C6, C7.5, C9, E, F, G.1, G.4)
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/docs/DECISIONS.md`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/docs/CURRENT_STATUS.md`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/docs/HANDOFF.md`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/composables/useGeneration.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/lib/generationState.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/composables/actions/generation.ts`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/types/generation.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/types/pages/generate.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/types/billing.ts`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/composables/useGenerationForm.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/lib/quickGenerate.ts`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/components/generate/GenerationOutput.vue`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/pages/user/Generate.vue`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/components/dashboard/QuickGenerate.vue`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/resources/js/dev/actions/generation.ts`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/app/Dev/Mock/MockGenerate.php`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/app/Dev/Mock/MockDashboard.php`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/app/Dev/Mock/MockAdmin.php`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/tests/js/composables/useGeneration.test.ts`, `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/tests/js/lib/generationState.test.ts`
- `/home/zin-maung-nyunt/Desktop/AI-Content-Generator/config/queue.php`

I stopped after the report: nothing was implemented, edited or committed.
