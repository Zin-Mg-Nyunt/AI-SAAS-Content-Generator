# HLD — All-in-One AI Content Generator SaaS

Nov 23, 2026 · @Zin Maung Nyunt

## 0. Document control

**Amendment (16 Dec 2026, D-068 to D-071):** users choose the AI model (every model the admin switches on) and the output length (Short, Medium or Long, depending on the template). The version stays 0.8; see the amendment table below.

**Amendment (4 Dec 2026, D-037):** SMTP server settings are configured only in the server `.env`. Admin Settings → Email holds the sender name, sender email address and Send test email. The version stays 0.8.

This is version 0.8 of the High-Level Design for the All-in-One AI Content Generator SaaS, a training and portfolio project. It describes the product first, then how to build it on Laravel + Vue + Inertia + MySQL on a small DigitalOcean droplet. The HLD describes the intended design; what is already built is tracked in `docs/CURRENT_STATUS.md`, not here. A rule documented in this HLD is not implemented until CURRENT_STATUS says so.

| Item | Value |
| --- | --- |
| Version | 0.8 (finalized 27 Nov 2026: G.2 Q1–Q7 answered by the owner, D-027; amended 28 Nov 2026: cancellation policy and one active generation per user, D-028, with the owner's final revision "D-028 final" of the same day: first-chunk acceptance wins the race, DB-only cancel detection combined with chunk flushes, fixed dialog copy) |
| Project type | Training / portfolio project, not a commercial production deployment **\[Confirmed\]** |
| Status | Authoritative specification for the A5.3 rework and Stage C. No open owner decision blocks implementation (G.2 resolved); Starting values in Part E stay tunable |
| Source requirements | Main brief, Page Inventory & Dashboards addendum, Landing Page addendum, v0.2 decisions and follow-up, v0.3 decisions (G-30, G-31, G-32, production deployment), v0.4 decisions (G-9, G-21, G-22, G-11, G-3, G-13a, G-33.1–3), v0.5 decisions (G-35, G-23, G-12, G-2, G-14, G-15, G-20, G-27, G-28, G-8, G-34), v0.6 decisions (no refunds in MVP: G-12, G-15, G-36; duplicate-payment prevention), v0.7 decisions (F-Q1, F-Q2, F-Q3) and the Final Pre-Build Audit findings (F-01 to F-16), v0.8 generation architecture decisions (owner brief of 27 Nov 2026, recorded as D-021 to D-026 in `docs/DECISIONS.md`) and the owner's answers to G.2 Q1–Q7 (27 Nov 2026, D-027), and the owner's cancellation-policy and concurrent-limit decisions (28 Nov 2026, D-028) |
| Audience | Product owner, developers, AI coding assistants |

### Amendment of v0.8 (28 Nov 2026, D-028)

The owner's decisions of 28 Nov 2026, recorded as **D-028** in `docs/DECISIONS.md`, replace the v0.8 cancellation rule (D-027 Q4, "cancel only while queued") and the per-user limit of two active generations (D-022, D-027 Q2). The HLD stays version 0.8 and is updated in place. Owner decisions are tagged **\[Confirmed v0.8: D-028\]**; engineering choices made to satisfy them are tagged **\[Technical decision D-028\]** and can be revised without changing product behaviour. Unchanged: 2 global generation workers, the 5-minute Queue Wait Expiry, the 10-minute Stream Replay Retention from `ended_at`, the 6/min `POST /generations` limit and the separate tracking limiter, the 60-second reconnection deadline and schedule, SSE sequencing and replay, and at most one Gemini call per generation. **Not implemented**: no backend generation code exists, and the uncommitted A5.3 engine follows neither v0.8 nor this amendment (CURRENT_STATUS).

| # | Change | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| D-028 limit | **One active generation per user** (was 2) \[Confirmed v0.8: D-028\] | A user can't start another generation while one is queued, processing or streaming, also while its browser connection is lost. The server enforces it under the user → wallet lock with a unique `generations.active_user_id` backstop, which replaces `active_slot` (\[Technical decision D-028\]). The 2 workers stay global | A3, A6 U1, U2, B1.4, B2.1, B3.1, B5.4, C2, C3, C4.5, C5, C6.3, D, E, F, G |
| D-028 Generate | **Generate disabled from the click until the generation ends** \[Confirmed v0.8: D-028\] | The v0.8 exception that enabled Generate at Connection Lost (after 60 s) is removed; the page learns the end from status checks and only then enables Generate | A6 U1, U2, C6.1, C6.3, C9 |
| D-028 cancel | **Cancel while queued, processing or streaming** \[Confirmed v0.8: D-028\] | Decided on the server by one fact: has Laravel accepted at least one output chunk? No → cancelled at once, credit released, no dialog. Yes → confirmation dialog first; on confirm cancelled with the credit charged. Partial output never saved. ~~In a true race with the first chunk the cancel wins and the credit is released~~ (superseded by D-028 final: **first-chunk acceptance wins** a simultaneous race) | A3, A6 U2, B2.1, B2.2, B3.1, C2, C3, C5, C5.1, C6, C6.2, C9, E, F, G |
| D-028 final | **Final user-approved revision (28 Nov 2026)** \[Confirmed v0.8: D-028 final\] | (1) **Race rule changed: first-chunk acceptance wins.** A cancel processed before the first chunk was accepted → cancelled, released; first-chunk acceptance and cancel simultaneous → the acceptance wins, the generation is output-started and a confirmation is required; first chunk accepted before the cancel → confirmation. The earlier "cancellation priority + refund" race rule is superseded. The linearization point is the commit of the accept transaction on the generation row (B2.1 step 10). (2) **Worker cancel detection is database-only and combined with the chunk-flush transaction** after chunks begin: no separate status query per chunk; before the first chunk a status check about once per second. (3) **Dialog copy fixed by the owner:** "Cancel this generation?" / "Output has started. Your credit won't be refunded, and partial text won't be saved." / **Keep generating** / **Cancel Generation**. (4) The page always sends the first cancel without `accept_charge` and shows the dialog only on HTTP 409 `output_started` (the browser never decides refundability) \[Technical decision D-028 final\] | A6 U2, B2.1, C3, C5, C5.1, C6, C9, E, F, G |
| D-028 connection | **Cancel disabled while the browser connection is lost** \[Confirmed v0.8: D-028\] | Cancel becomes available only after reconnecting; a lost connection never cancels or stops the generation | A6 U2, C6.1 |
| D-028 abort | **A cancel stops only that generation's work; provider abort is best-effort** \[Confirmed v0.8: D-028\] | The worker closes that one HTTP stream and returns to the queue; the shared worker process is never killed. Tokens Gemini still spends are the website's cost | B2.1, C5, C5.1, F |
| D-039 | **One role beside `user`: `superadmin`; created only by `app:create-superadmin`; no demote, suspend or delete of a superadmin; a superadmin cannot delete their own account from any UI; no last-active-admin safeguard** **\[Confirmed v0.8: D-039\]** | Replaces the `admin` role value, `app:create-admin` / `app:demote-admin` / `app:suspend-admin` / `app:delete-admin`, the promote path and the G-21 last-admin rule. "Admin" elsewhere in this document means the superadmin. `app:reset-admin-2fa` is unchanged. | A2, A5, A7, B1.4, B5.4, C7.1, C9, E, F, G |
| D-040 | **2FA is optional for the superadmin** **\[Confirmed v0.8: D-040\]** | Replaces G-22's "mandatory" rule. A superadmin may turn 2FA on or off in Settings (off needs the account password). While it is on, the challenge is required at every login (password and Google) and an authenticated session that did not pass it is logged out. Without it, no setup is forced and no page is gated. Ordinary users still have no 2FA. `app:reset-admin-2fa` stays for lost devices. | A2, A3, A5, A6, B1, C2, C7.1, C9, E, F, G |
| D-041 | **Google link and unlink: one Google account at a time** **\[Confirmed v0.8: D-041\]** | A user has at most one linked Google account and may unlink it and later connect a different one (Settings → Profile, password confirmation first). Unlink needs the current password; a Google-only user first signs in with Google again (`prompt=login`, same linked account, valid 5 minutes) and creates a password, saved in the same transaction as the unlink. On any failure the link stays and no password is saved. A waiting link from the login page has no time limit: it lasts until the session ends. | A6 U6, B1.2, C1, C9 |
| D-049 | **Saved content keeps quotes, code, strikethrough and dividers** **\[Confirmed v0.8: D-049\]** | The editor save allow-list also keeps `s`, `blockquote`, `pre`, `code` and `hr`. Tables and H4–H6 are still reduced to their text | B4.2, C7.4 |
| D-068 | **Gemini calls stream through cURL** \[Technical correction, 16 Dec 2026\] | A silent wait of more than 1 s no longer ends the call: the worker wakes about every 1 s to check for a cancel while the connection stays open, also before the response headers. Redirects are not followed | C4.2, C5.1 |
| D-069, D-070 | **Users choose the AI model; every model the admin switches on is active** **\[Confirmed v0.8: D-069, D-070\]** | Replaces G-30's single active model and the rule that users never see the model. Admins add models and switch any number on or off; users must choose one of those that are on and see its real id with a short description. A model that is cooling down or out of its daily quota stays listed but can't be chosen. Fair order is per model. Still exactly one Gemini call per generation, and a request is never moved to another model | A1, A4, A6 U1, U2, A7, A8, B2.1, B2.3, C2, C4, C5, C9, C10, E, G |
| D-071 | **Users choose the output length: Short, Medium or Long** **\[Confirmed v0.8: D-071\]** | Replaces G-32's 'no user length setting'. Developers set in `config/output_lengths.php` which lengths each template offers and what each one means; blog and e-commerce offer only Medium and Long. `maxOutputTokens` stays a separate, developer-only limit. Every model shows a description: the admin's, else the one in `config/ai.php` | A1, A4, A6 U1, U2, A8, B2.1, C2, C4.2, C4.3, C9, E, G |

### Changes in v0.8

v0.8 applies the owner's generation architecture decisions of 27 Nov 2026 (recorded in `docs/DECISIONS.md` as D-021 to D-026). Owner decisions are tagged **\[Confirmed v0.8: D-0xx\]**; engineering choices made to satisfy them are tagged **\[Technical decision v0.8\]** and can be revised without changing product behaviour. The points first left open in G.2 (Q1–Q7) were answered by the owner on 27 Nov 2026 and are recorded as **D-027**; they are tagged **\[Confirmed v0.8: D-027 Qn\]**, and no **\[Open v0.8\]** item remains. **Nothing in this version is implemented yet**: there is no backend generation code, and the uncommitted A5.3 frontend engine predates these rules (CURRENT_STATUS).

| # | Change | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| D-022 | **Up to 2 active generations per user** (was 1) \[Confirmed v0.8; **superseded 28 Nov 2026 by D-028: 1 active generation per user**\] | The unique `active_user_id` index is replaced by an `active_slot` (1..2) with a unique (user\_id, active\_slot) index, assigned under the user → wallet lock; fair scheduling now prefers users with fewer running generations | A6 U1, U2, B1.4, B2.1, B3.1, B5.4, C2, C5, C9, E, F, G |
| D-023 | **Two generation queue workers** (was 1) \[Confirmed v0.8\] | Two generations can run at the same time; per-model `max_concurrency` 2; memory budget, Supervisor, DB connections and Gemini quota notes updated (no deployment files changed) | C1, C4.5, C5, C6, C7.6, D, E, F |
| D-021 (revised) | **Browser connection loss is not a server outcome; 60-second reconnection deadline** \[Confirmed v0.8\] | The worker always continues; the page keeps received text, shows "Reconnecting…", retries at 2 / 4 / 8 / 16 / 30 s inside one 60 s deadline that survives refresh, then shows Connection Lost (allowing a new generation there was withdrawn by D-028: Generate stays disabled until the generation ends). Never Failed, never a credit release, never a second POST | A6 U2, C1, C6, C9, E |
| D-024 | **Background tracking, notifications on every page, Output Box ownership** \[Confirmed v0.8\] | An app-level tracker follows every active generation by id; the newest generation owns the Output Box and an older one never writes into it; finished background generations toast once on any page, also after the browser was closed (server-side acknowledgement). Simplified by D-028: with one active generation per user an older active generation never exists beside a newer one | A3, A6 U1, U2, C1, C2, C6, C9, E |
| D-025 | **Failed keeps its partial text in the current view; temporary stream events replay after refresh; no snapshot; replay window 10 min from `ended_at`; replay expiry is not a generation status** \[Confirmed v0.8\] | Replaces G-33.3 ("Failed text cleared"). Failed and Incomplete partial text is never restored after a refresh and never saved. A processing generation is restored after refresh by replaying its original events in order. New `ended_at` column; `generation_stream_chunks` stays temporary transport storage, not content | A6 U2, B2.1, B2.2, B4.3, C2, C6, C9, E, G |
| D-026 | **Credit outcome per generation; status checks are not generation requests** \[Confirmed v0.8\] | Each generation keeps its own reservation; browser state never moves credits. The 6/min limit stays on `POST /generations` only; status, stream and acknowledgement requests use a separate tracking limiter and a light polling plan | A3, B3.1, C5, C6, C7.4, E |
| Messages | **UI wording for waiting, connection and outcomes** \[Confirmed v0.8: D-021; Technical decision v0.8 where marked\] | "Waiting…" while queued (replaces the "no status text" rule), "Reconnecting…" only for connection loss, the approved Cancelled, Expired and Connection Lost texts | A6 U2, C5 |
| Editorial | Pre-existing inconsistencies fixed | `incomplete` added to the stored event types; `/generations/{id}/status` added to the endpoint table; B4.3 no longer says output is stored on the generation; `done` carries `content_html` | A3, B4.3, C2, C6 |
| D-027 Q1, Q7 | **v0.8 finalized: Queue Wait Expiry and fairness kept** \[Confirmed v0.8: D-027\] | `cancelled` and `expired` stay as statuses; `expired` means only "not claimed by a worker within 5 minutes"; it is a different thing from the 10-minute Stream Replay Retention, which is never a status and never shown as a message; fairness unchanged | B2.1, C5, C6.2, E, G |
| D-027 Q2, Q5 | **v0.8 finalized: ~~2 active per user~~ (superseded by D-028: 1), 2 workers, measured on the server** \[Confirmed v0.8: D-027\] | The per-user limit (2; **changed to 1 by D-028**) and the global worker count (2) are separate; the U2 Generate-button rule is confirmed; two workers are configured but count as verified only after RAM, CPU and swap are measured under load; no automatic server upgrade | A6 U2, C5, C7.6, C9, F |
| D-027 Q3 | **v0.8 finalized: one message table for every generation state** \[Confirmed v0.8: D-027; wording chosen by Claude as the owner allowed\] | Connection, failure, Queue Wait Expiry, cancel, limit and background-notice texts in one place; outcome-specific background toasts replace the shared "didn't complete" toast | A6 U2, C6.4 |
| D-027 Q4 | **v0.8 finalized: cancel only while queued** \[Confirmed v0.8: D-027; **superseded 28 Nov 2026 by D-028: cancel while queued, processing or streaming**\] | Cancel works only while the generation is `queued` (not yet claimed by a worker) and releases the credit exactly once; a cancel that loses the race to the worker's claim is refused (409) and the generation simply runs | A3, A6 U2, B2.1, C9, E |
| D-027 Q6 | **v0.8 finalized: replay without delay, typing effect in the browser** \[Confirmed v0.8: D-027\] | Replaces the "about 2 s" browser pacing proposal. The server sends all stored events at once, in `seq` order, with no artificial delay, then live events; the Output Box shows the text progressively with a typing effect from one ordered reveal buffer shared by replayed and live text | A6 U2, C1, C6.2, C9, E, F, G |

### Changes in v0.7

v0.7 applies the owner's answers to the three audit questions and resolves all 16 audit findings. Owner decisions are tagged **\[Confirmed v0.7\]**; engineering choices made to satisfy confirmed rules are tagged **\[Technical decision v0.7\]** and can be revised without changing product behaviour.

| # | Change | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| F-Q1 (F-08) | **A verified email receives the signup bonus only once, recorded when the bonus is granted** \[Confirmed v0.7\] | A keyed hash of the email is written in the same transaction that grants the bonus, guarded by a unique key. This replaces the deletion-time hash, so changing email before deleting no longer re-opens the bonus. It does not stop someone registering with a different email | B1.1, B1.2, B1.4, C2, C9, D, E, F, G |
| F-Q2 (F-05) | **Users may delete their account with an open Stripe Checkout** \[Confirmed v0.7\] | Deletion commits the tombstone first, then asks Stripe to expire open sessions. Expiry is never treated as proof of non-payment. A payment that completes for a deleted account is recorded as Paid, grants no credits and raises a Critical alert for manual handling in Stripe | B1.4, B3.2, B3.5 (new), C3, C9, F |
| F-Q3 (F-11) | **All remaining credits are forfeited on deletion** \[Confirmed v0.7\] | The deletion screen shows the balance and says all credits are permanently lost with no refund. One forfeiture ledger row brings the balance to zero; earlier ledger rows are never changed | A6 U6, B1.4, C2, C3, C9 |
| F-01 (High) | **Waiting in the queue no longer counts as a generation attempt** \[Technical decision v0.7\] | Queue deliveries may repeat until the queue-wait deadline; provider execution is limited to one by persistent state, not by queue tries | B2.1, C5, C5.1 (new), E |
| F-02 (High) | **A duplicate delivery, timeout, restart or crash can never cause a second Gemini call** \[Technical decision v0.7\] | Consistent `retry_after` / timeouts, an atomic claim, and a call marker written before the HTTP request; an uncertain state fails safe without calling again | B2.1, C2, C5.1 (new), C9, E, F |
| F-03 (High) | **Queued users hold no SSE connection** \[Technical decision v0.7\] | The page polls a small status endpoint while queued and opens SSE only when processing starts; reconnects never create a new generation | A6 U2, B2.1, C6, C9, E |
| F-04 | Account deletion while a generation is streaming | Cooperative cancellation: the worker stops at the next chunk flush and the finalise step commits nothing for a cancelled generation | B1.4, B2.1, C5.1 |
| F-06 | Delayed or missing webhooks | Checkout sessions expire after 30 minutes; a scheduled reconciliation checks old Pending payments with Stripe through the same idempotent grant path | B3.2, B3.3, C1, E, C9 |
| F-07 | "Remember me" and admin 2FA | Remember me is not offered or honoured for admin accounts (2FA itself is optional, D-040) | A5, C7.1, C9 |
| F-09 | Ambiguous stream-replay rule | Replay only on an SSE reconnect with `Last-Event-ID` inside the 10-minute chunk window | C6 |
| F-10 | Account flows during maintenance | Verification, password reset, set-password, email-change confirmation and logout stay available | B5.7 |
| F-12 | Lock order | One order everywhere: user → wallet → payment / generation → reservation | B3.3, C3 |
| F-13 | Password reset and unverified accounts | A successful reset marks the email verified | B1.3 |
| F-14 | "Reserve 1 credit" wording | Reads "the current generation cost (default 1)" | B2.1 |
| F-15 | Indexes not listed | Key indexes added | C2 |
| F-16 | Stack versions not pinned | Laravel ^13.17, PHP ^8.3, Inertia v3, Vue 3.5 recorded | C1 |

### Changes in v0.6

| # | Decision | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| G-12 | **No refund workflow in the MVP** (option C), replacing the v0.5 refund rule | No refund requests, admin refund controls, in-app refunds, credit reversals, refund ledger rows, partial-refund maths or refund status sync. The app does not process refund webhooks. A refund issued manually in the Stripe Dashboard happens outside the app and is **not synchronised** | A6, A7, A8, B3.2, B3.4 (new), C2, C3, C7.3, C7.7, C9, E, F, G |
| G-15 | **Revenue = successful payments recorded by the app**, without refund adjustments, replacing "net of refunds" | Dashboard Total Revenue sums Paid payments only; Pending and Failed never count | A7, C3, E, G |
| G-36 | **Partial refunds removed from MVP scope**; deferred with all refund handling to a future version | Moved from open decisions to future decisions (P-10) | B3, E, G |
| G-38 | **Credits purchased = credits granted from successful purchases**; nothing subtracted for refunds | Credit & Billing "Total Credits Purchased" and Dashboard "Total Credits Sold" use the same definition | A6, A7, G |
| Payments | **Duplicate-payment prevention made an explicit MVP requirement** | Purchase-request idempotency for checkout creation, Stripe idempotency keys, verified and idempotent webhooks, unique constraints and row locks so one purchase grants credits exactly once; intentional repeat purchases still work | B3.2, B3.3 (new), C2, C3, C9, G |
| Statuses | **Supported payment statuses: Pending, Paid, Failed** | Refunded / Partially Refunded removed from the app's statuses and UI | A6, C2 |
| G-37 | **Confirmed: generations already accepted into the queue before maintenance continue; new requests are blocked once maintenance is active** | Previously a recommendation; reservations are not cancelled or released because of maintenance | B5.7, E, G |
| Refund note | **Manual Stripe refunds stated as an accepted MVP limitation; Admin Adjustment no longer mentioned as a workaround** | Admin Adjustment stays a separate, unchanged feature | B3.4 |

### Changes in v0.5

| # | Decision | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| G-35 | **Admins keep their own user features during maintenance**: generate, edit and save their own content; **no credit purchases** | The maintenance middleware exempts admin accounts except for checkout; admins keep full admin access. Users' maintenance rules are unchanged | A2, B5.7, C9, E |
| G-23 | **The superadmin is never suspended or deleted in the UI**, and no command suspends, deletes or demotes a superadmin (revised by D-039) | The Users page shows no Suspend/Delete actions on a superadmin account; the server refuses them | A2, A7, B5.4, C7.4, C9 |
| G-12 | **Refunds deduct the refunded credits from the available balance, never below zero** | Each refund writes one immutable ledger row recording the refund amount, credits due and credits actually deducted; idempotent per Stripe refund id | A8, B3.3 (new), C2, C3, C9, E, F |
| G-2 | **System Errors tab under Admin Activity Logs**, kept separate from admin action records | Grouped error records with privacy redaction; no content, prompts, passwords, keys or secrets | A3, A7, C7.5 |
| G-14 | **Active Users = accounts that are not suspended**; not based on login activity | Dashboard: Active and Suspended counted separately from the same status field | A7, E |
| G-15 | **Revenue is net of refunds** | Paid amounts minus refunded amounts; pending and failed payments never counted; each refund counted once | A7, B3.3, E |
| G-20 | **Maintenance blocks new registrations**; generations already running finish | Register mode, `POST /register` and new Google sign-ups refused during maintenance | A5, B1.1, B5.7, C9 |
| G-27 | **Critical errors email the admins; nothing else does** | Alert sender separate from logging, one email per incident fingerprint per 60-minute cooldown | C7.5, C9, E |
| G-28 | **Edits after generation are saved only with an explicit Save** | Auto-save happens once, at completion; later edits update the same history record in place when Save is clicked; leaving discards unsaved edits; no credits | A6, B4.2, C9 |
| G-8 | **Not intended for EU, Swiss or UK users** in the portfolio/MVP scope; stated in the Terms of Service | Not treated as a legal exemption; legal compliance and final document review are launch tasks | A4, D, G.6 |
| G-34 | **Placeholders during development; owner supplies launch content** (About, Terms, Privacy Policy, support email, social links, logo) | A launch checklist separates development placeholders from launch-ready content | A4, G.6 |

*Version history note:* the G-12 (refund deduction) and G-15 (net of refunds) rows above record what v0.5 said; both were **superseded in v0.6** and are not current requirements.

### Changes in v0.4

| # | Decision | Effect on the design | Sections updated |
| --- | --- | --- | --- |
| G-9 | **Admins have no access to users' generated content** (option C) | Admins never see generated text or prompts anywhere. They see operational metadata only: generation id, user id, template, status, timestamps, token usage, error class | A2, A3, A7, B4, B5, C2, C7.4, C7.5, C9, D, G |
| G-21 | **The superadmin can use all ordinary user features** (option C) with their own account and credits | Generate, history, tones, purchases and profile work for the superadmin too. The superadmin cannot delete their own account from any UI (D-039; replaces the "last active admin" safeguard) | A2, A6, B1.4, B5.3, B5.4, C7.1, C9, G |
| G-22 | **2FA is optional for every admin account** (revised by D-040; was option A, mandatory) | An admin may turn 2FA on or off in Settings. While it is on, the admin gets no session until a second factor is verified: a TOTP challenge on every login (including Google sign-in), recovery codes, and Artisan recovery if all are lost. Without it the password (or Google) alone signs the admin in. Users don't have 2FA | A2, A3, A5, A6, B1, C2, C7.1, C9, E, F, G |
| G-11 | **System tone fields** (option A): Name (req.), Description, Style Instructions (req.), Sample Content (opt.), Active, Sort Order | System tones and custom tones are kept as separate tables and separate workflows; custom tones keep Name, Sample Content (req.), Description (opt.) | A6, A7, B5.2, C2, C4.3, G |
| G-3 | **Support email and social links in Admin Settings → General** (option A) | Edited without code changes or rebuilds; empty social links are never shown on the public site | A4, A7, C2, E, G |
| G-13a | **A deleted email never gets the signup bonus again** (option A) | A keyed one-way hash of the deleted email is kept, with no link to the account; registration and bonus-granting check it. Must be stated in the Privacy Policy | B1, C2, D, C9, G |
| G-33.1 | **Incomplete output can be copied** | No Save, no TXT export, no history, no charge | A6, B2, C6, C9 |
| G-33.2 | **Incomplete output is not restored** after leaving the Generate page | Temporary UI state only; nothing is kept for 7 days; cleared when leaving the page or starting a new generation | A6, B2, C2, C6, E |
| G-33.3 | **Failed partial output is cleared** | The streamed text disappears and a clear failure message is shown; nothing is kept; credit released | A6, B2, C6, C9 |

*Version history note:* G-33.3 above records what v0.4 said; it was **superseded in v0.8 by D-025** (Failed partial text stays visible in the current view, is never saved and is not restored after a refresh).

### Changes in v0.3

| # | Change | Sections updated |
| --- | --- | --- |
| G-30 | **Exactly one Gemini API call per generation request** in MVP/v1. (Its single active model was replaced by D-070: several models can be on and the user chooses one.) No backup call to another model on failure; a failed request releases the reserved credit. The driver and scheduler stay able to support several models, backup calls or fallback strategies in a later version | A1, A4, A6, A7, A8, B2, B3, C1, C2, C4, C5, C9, C10, E, F, G |
| G-31 | **Stripe Test Mode** for the portfolio project. Test and Live Mode are selected only through environment configuration (keys, webhook secret, mode flag), with separated data and the same signature checks and idempotency in both. Credits are added only after Stripe itself confirms the payment: a verified webhook, or the reconciliation job reading it from the Stripe API (amended 15 Dec 2026, D-063); never from the success redirect | A8, B3.2, C2, C3, C7.3, C7.7 (new), C9, C10, E, G |
| G-32 | **Incomplete output.** The developer sets the technical `maxOutputTokens` per Gemini model (no admin or user setting for it; since D-071 users choose Short, Medium or Long, which is a target in the prompt and not this limit). If Gemini stops because that limit was reached (finish reason `MAX_TOKENS`), the generation is **Incomplete**: the partial text streamed so far stays on screen with a clear notice, it is not saved to Content History, the credit is released, and nothing retries automatically | A6, A7, A8, B2, B3.1, B4, C2, C4, C6, C9, E, G |
| Prod | **Production deployment responsibility is undecided and deferred.** The owner may deploy production personally or ask Claude to help; that choice is made later. Production work is not part of the current build | C7.6, C10 (new), D, G |
| Review | Removed v0.2 leftovers that conflicted: model fallback, a second model call, a server-side character cap, admin-editable max output tokens. Part G regrouped into must-decide-now, decide-during-build, Claude's technical decisions, and future production decisions | Whole document |

### Changes in v0.2

| # | Change | Effect on the design |
| --- | --- | --- |
| 1 | Contact Messages become a sub-page reached from the Admin Dashboard, with a Recent Contact Messages widget and a View All link | No new sidebar item |
| 2 | AI Providers and Provider Monitoring merged into one section | Admin sidebar goes from 10 to **9** sections; main page areas go from 18 to **17** |
| 3 | Quality validation, quality warnings and automatic quality retry removed completely | One AI attempt per request; only technical success/failure checks remain |
| 4 | Google-only accounts: set a password through the reset email; delete account by re-authenticating with Google | Password users still confirm deletion with their current password |
| 5 | AI provider: Google Gemini API only, through the owner's existing Google account | Groq and Cloudflare are not used, because each needs its own account; the driver architecture stays open for later providers. Gemini-only means no independent cross-provider fallback |
| 6 | PDF export removed; the Share feature was proposed and then removed | Export is TXT only, plus copy; content stays private to its owner |
| 7 | Hosting: DigitalOcean $6/month Basic droplet (1 vCPU, 1 GB RAM, 25 GB SSD) | Conservative PHP-FPM, one generation worker, tuned MySQL, swap, assets built off-server |
| 8 | Initial portfolio pricing: Starter 50 credits / $4.99, Standard 150 / $9.99, Business 400 / $19.99 | Seeded as editable packages; not validated commercial pricing |

### How to read the labels

Every rule carries one of these labels, so a confirmed requirement is never confused with a suggestion.

| Label | Meaning |
| --- | --- |
| **\[Confirmed\]** | Stated in your requirements or v0.2 decisions. Treat as the source of truth. |
| **\[Recommended\]** | My proposed implementation or value. You can accept or change it. |
| **\[Assumption\]** | Something I had to assume to continue. Please check it. |
| **\[Open\]** | Needs your decision. Listed with a recommendation in Part G. |
| **\[Starting value\]** | A number to begin with, configurable, to be tuned later. Not a business rule. |

### Explicitly not in the MVP (v0.2)

These were removed on purpose and must not reappear anywhere in this design: **PDF export**, **content sharing or public share links**, **content-quality validation**, **quality warnings**, **automatic quality retry**, any **extra AI call for evaluation or retry**, and (for MVP/v1) **a second or backup Gemini call per request**. **\[Confirmed\]** Production deployment and production infrastructure are also outside the current build scope (C10). **\[Confirmed v0.3\]**

## Part A — Product and Business Overview

## A1. Project overview, goals and target users

The product is a template-based AI writing platform: a user picks an admin-written template, types a topic, picks an AI model, a tone, an output length and an output language, and receives exactly one piece of content, streamed as it is written. It is not a chatbot. Users never write AI instructions themselves; the template carries them. **\[Confirmed\]**

Example: template *Blog Article Writer*, prompt *What is a React component?*, tone *Friendly Expert*, language *English* produces one blog article that follows the template's instructions.

### Product goals

1. **Fast, guided content creation.** Template, prompt, tone, language, generate: no prompt engineering needed.
2. **Consistent brand voice.** System tones plus up to 20 personal custom tones learned from sample text.
3. **English and Burmese output** from an English-only interface.
4. **Fair, transparent pay-per-use.** 20 free credits after verification, 1 credit per completed generation (none for incomplete or failed ones), one-time Stripe credit packs, a full ledger of every credit movement.
5. **Reliable generation on free-tier AI APIs.** The Gemini free API behind a provider interface that can take more providers later, with fair queueing, exactly one Gemini call per request, and health tracking from real traffic.
6. **Low operating cost.** One $6/month DigitalOcean droplet, no Redis, no WebSocket server, manual deployment.

### Target users

| Segment | Typical use | What matters to them |
| --- | --- | --- |
| Individual users and content creators | Social posts, captions, blog drafts | Speed, low price per piece, simple UI |
| Businesses | Product descriptions, emails, ads, business copy | Consistent tone, Burmese output, copy and TXT export |
| Marketing teams | Campaign copy across channels | Templates per channel, history search, reusable custom tones |

&#91;Assumption\] A marketing team uses one shared account or individual accounts. Team workspaces and shared billing are out of scope for the MVP.

## A2. User roles and permissions

There are exactly two roles, User and Admin, and every admin has the same permissions. **\[Confirmed\]** Account *states* (unverified, suspended, maintenance) restrict a User further; they are not extra roles.

| Capability | Guest | User (unverified) | User (verified) | User (suspended) | User during maintenance | Admin |
| --- | --- | --- | --- | --- | --- | --- |
| View Landing Page, templates, pricing | Yes | Yes | Yes | Yes | Yes | Yes |
| Send Contact Form | Yes | Yes | Yes | Yes | Yes | Yes |
| Log in | — | Yes | Yes | **No** | Yes | Yes, **after 2FA when the admin has turned it on** **\[Confirmed v0.8: D-040\]** |
| View Dashboard, own history, own billing | — | Yes | Yes | No (cannot log in) | Yes (read-only) | Yes, own account **\[G-21\]** |
| Generate content | — | **No** | Yes | No | **No** | Yes, own credits **\[G-21\]** |
| Buy credits | — | **No** | Yes | No | **No** | Yes, own account **\[G-21\]** |
| Create / edit custom tones | — | Yes \[Assumption\] | Yes | No | No | Yes, own tones **\[G-21\]** |
| Edit, save, delete own content | — | Yes (if any) | Yes | No | **No** | Yes, own content **\[G-21\]** |
| Copy and export own content | — | Yes | Yes | No | Yes | Yes |
| Change profile, email, password | — | Yes | Yes | No | **No** | Yes |
| Delete own account | — | Yes | Yes | No | No \[Assumption\] | **No**, the superadmin cannot delete their own account from any UI **\[Confirmed v0.8: D-039\]** |
| **Read other users' generated content or prompts** | — | — | — | — | — | **Never** **\[Confirmed v0.4: G-9\]** |
| See other users' generation metadata (id, template, status, timestamps, tokens, error class) | — | — | — | — | — | Yes |
| All Admin sections | — | — | — | — | — | Yes |

**Admins during maintenance mode** **\[Confirmed v0.5: G-35\]:** admins keep full admin access and may keep using their own user features (generate, edit and save their own content, manage their own tones), but **cannot buy credits**. Ordinary users stay read-only as before. The admin privacy boundary (G-9) is unchanged: an admin's maintenance exemption applies only to their own account.

**Enforcement \[Recommended\].** Every rule above is checked on the server by middleware and Laravel Policies. The frontend only hides buttons; it is never the security boundary.

- `role` column on `users` with values `user` / `superadmin` (D-039; earlier drafts called the second value `admin`, and "admin" in the rest of this document means a superadmin). No permission tables. A superadmin is also a normal user of the product (own wallet, content, tones, purchases). **\[Confirmed v0.4: G-21; role name Confirmed v0.8: D-039\]**
- `EnsureVerified` middleware on generate and checkout routes. Unverified users see a persistent banner with a Resend Verification button.
- `EnsureNotSuspended` middleware on every authenticated request, so a suspension takes effect at once.
- `EnsureTwoFactorComplete` middleware on every authenticated request of an admin account that has 2FA on: if the second factor was not verified in the current session, the request is refused and the admin is logged out. An admin without 2FA is not affected. **\[Confirmed v0.8: D-040\]**
- `MaintenanceReadOnly` middleware blocks write routes for ordinary users; for admin accounts it blocks only credit checkout (G-35; see Maintenance workflow).
- **Content privacy:** `ContentPolicy` and `GenerationPolicy` allow reading prompts and generated text only to the owner. Being an admin grants nothing here, and no admin controller, resource or query selects those columns. **\[Confirmed v0.4: G-9\]**
- **Superadmin role management:** a superadmin is created only with the server-side Artisan command `app:create-superadmin` (G-23, D-039), never in the UI. There is no promote or demote command and no UI path that changes a role, suspends or deletes a superadmin, or lets a superadmin delete their own account. **\[Confirmed v0.8: D-039\]**
- Admins log in through the same `/auth` page, complete 2FA if they turned it on, and land on `/admin`; the user area is one click away.

## A3. Main website structure and page inventory

The product has **17 main page areas**: 2 public pages, 6 User pages and 9 Admin sections. **\[Confirmed in v0.2\]** AI Providers and Provider Monitoring are now one section, and Contact Messages is a sub-page reached from the Admin Dashboard. Detail views, editors, tabs and modals sit inside those areas. Terms of Service, Privacy Policy, password reset and the Stripe success return are modals or modes of existing pages, so the public site stays at exactly two pages. There are no public share links or shared-content routes. **\[Confirmed\]**

&#91;embedded content: website sitemap · 17 main page areas\]

Public pages are open to everyone; the User area needs login; the Admin area needs the Admin role. Detail pages, tabs and modals are listed in the inventory below.

### Page and route inventory

Routes are suggestions **\[Recommended\]**. Type: **Page** = main page area, **Sub** = separate URL inside an area, **Tab**, **Modal**, **Mode** (same page, different state), **Endpoint** (no UI).

| # | Page | Route | Access | Type | Purpose | Main UI sections | Actions | Business logic |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| P1 | Landing Page | `/` | Guest+ | Page | Explain product, convert visitors | Navbar, Hero, Features, How It Works, Templates, Pricing, About, Contact, Footer | Scroll nav, browse templates, view pricing, send contact form | Active templates/packages only; guest clicks go to `/auth` |
| P1a | Terms of Service | `/#terms` | Guest+ | Modal | Legal text | Scrollable dialog | Close | Static content |
| P1b | Privacy Policy | `/#privacy` | Guest+ | Modal | Legal text | Scrollable dialog | Close | Static content |
| P2 | Authentication | `/auth` | Guest | Page | Log in or register | Login form, Register form, Google button, switch link | Log in, register, Google login, forgot password | Fortify + Socialite; registration toggle; suspension check |
| P2a | Forgot password | `/auth?mode=forgot` | Guest | Mode | Request reset email (also how Google-only users set a first password) | Email field | Send link | Rate limited; same response whether email exists or not |
| P2b | Reset / set password | `/auth?mode=reset&token=…` | Guest | Mode | Set new password | New password, confirm | Save | Token validation; revoke all sessions |
| U1 | User Dashboard | `/dashboard` | User | Page | Overview + quick start | Stat cards, Quick Generate, Recent Content, Quick Actions, verification banner | Generate, open content, go to buy/tones | Same generation service as U2 |
| U2 | Generate Content | `/generate` (`?template=slug`) | User | Page | Full generation workspace | Template browser, prompt, tone, language, output panel | Generate, edit output, save, copy, export TXT, open in history | Verification, credit reservation, queue, SSE |
| U3 | Content History | `/content` | User | Page | Find and manage past content | Search, filters, paginated list | Search, filter, open, copy, export TXT, delete | Owner-scoped queries |
| U3a | Content Detail / Editor | `/content/{id}` | Owner | Sub | View and edit one item | Metadata, TipTap editor, toolbar | Save, copy, export TXT, delete | In-place update, sanitised HTML; owner only |
| U3b | Delete content | — | Owner | Modal | Confirm permanent delete | Prompt/title, Cancel, Delete | Delete | No refund; ledger kept |
| U4 | My Tones | `/tones` | User | Page | Manage custom tones | System tone list (read-only), My Tones list, counter (n/20) | Create, edit, delete | 20-tone limit; future generations only |
| U4a | Tone form | — | Owner | Modal | Create/edit tone | Name, Sample Content, Description | Save | Validation |
| U5 | Credit & Billing | `/billing` | User | Page | Balance and purchases | Balance cards, packages, unified transaction history | Buy package, filter history | Stripe Checkout, ledger |
| U5a | Payment return | `/billing?checkout=success\|cancel` | User | Mode | Show payment outcome | Status banner | — | Credits only after Stripe confirms (webhook or reconciliation, D-063) |
| U6 | Profile / Settings | `/settings` | User | Page | Account management | Tabs: Profile, Email, Password, Appearance, Two-Factor (admins only), Delete Account | Update name, change email, change or set password, theme, delete | Re-verification, session revocation, Google re-auth for Google-only deletion |
| A1 | Admin Dashboard | `/admin` | Admin | Page | System overview | Stat cards, provider health strip, ops counters, chart, recent payments, recent activity, **Recent Contact Messages** | Date filter, refresh, View All Messages | Reads stored data only |
| A1a | Contact Messages | `/admin/messages` | Admin | Sub | Read contact form messages | Status filter (All / New / Read), search, list, detail drawer | Open (marks Read), mark New/Read, Reply (mailto) | No Replied status **\[Confirmed\]** |
| A2 | User Management | `/admin/users` | Admin | Page | Find users | Search, status filter, table | View, suspend, unsuspend, delete, adjust credits | Audited actions |
| A2a | User Detail | `/admin/users/{id}` | Admin | Sub | One user | Tabs: Overview, Content History (metadata only: no prompts or text), Credit Transactions, Account Activity, Admin Actions | All user actions | Mandatory reasons |
| A3 | Template Management | `/admin/templates` | Admin | Page | Templates + categories | Tabs: Templates, Categories | CRUD, activate, reorder | Cache invalidation |
| A3a | Template form | `/admin/templates/create`, `/{id}/edit` | Admin | Sub | Edit one template | Name, description, category, icon, system prompt, status, order | Save | Audit before/after |
| A4 | Tone Management | `/admin/tones` | Admin | Page | System tones | Table, form modal | CRUD, activate, reorder | Audit |
| A5 | Credit Package Management | `/admin/packages` | Admin | Page | Sell credits | Table, form modal | CRUD, activate, reorder | Price snapshot on purchase |
| A6 | Transactions | `/admin/transactions` | Admin | Page | Financial records | Tabs: Credit Ledger, Payments | Search, filter, view | Read-only |
| A7 | AI Providers (configuration + monitoring) | `/admin/providers` | Admin | Page | Configure and watch AI providers | Tabs: **Overview** (health), **Configuration** (providers, credentials, models), **Monitoring** (metrics, errors, cooldowns, usage) | Add/edit, enable/disable, prioritise, Test Connection, filter metrics, refresh | Encrypted secrets; passive health data |
| A7a | Provider detail | `/admin/providers/{id}` | Admin | Sub | One provider and its models | Credentials (masked), models, limits, recent attempts | Save, Test Connection | Audit without secrets |
| A8 | Admin Activity Logs | `/admin/activity-logs` | Admin | Page | Audit trail | Filters, log table, detail drawer | Filter, view diff | Immutable |
| A9 | System Settings | `/admin/settings` | Admin | Page | Site configuration | Tabs: General, Registration, Credits, Email, Maintenance | Save, Test Email, toggle maintenance | Future-only effect |
| — | Error Log | /admin/activity-logs?tab=errors (G-2) | Admin | Tab | Review application errors | Filters, list, grouped counts | Filter, view | No secrets logged |

**Admin two-factor modes of `/auth`** (still the same public page, so the public site stays at two pages) **\[Confirmed v0.8: D-040\]** (2FA is optional):

| # | Mode | Route | Access | Purpose |
| --- | --- | --- | --- | --- |
| P2c | 2FA setup | `/auth?mode=two-factor-setup` | Admin who chose to turn 2FA on (opened from Settings → Two-Factor) | Scan QR code, confirm a TOTP code, save recovery codes; the admin stays signed in and can use every page meanwhile |
| P2d | 2FA challenge | `/auth?mode=two-factor` | Admin with 2FA on, after password or Google sign-in | Enter the 6-digit code or one recovery code |

**Verification mode of `/auth`** (same public page) **\[Confirmed 2026-11-26: D-019\]**:

| # | Mode | Route | Access | Purpose |
| --- | --- | --- | --- | --- |
| P2e | Verification link expired | `/auth?mode=verification-expired` | Anyone following an expired or invalid email-verification link | Shows "Link expired" with **Resend verification email** (rate limited, B1.1); the signed verification route redirects here instead of showing an error page |

### Non-page endpoints

These have no UI. They are the only places the app steps outside normal Inertia page visits, each for a technical reason. **\[Recommended\]**

| Endpoint | Method | Why it is not an Inertia page |
| --- | --- | --- |
| `/generations` | POST (JSON) | Starts a generation and returns its id at once, so the page can open the stream without a full Inertia visit. The only generation endpoint counted by the 6/min generation rate limit (C5). Refused with HTTP 409 `generation_active` (with that generation's id) while the user already has an active generation **\[Confirmed v0.8: D-028\]** |
| `/generations/{id}/status` | GET (JSON) | Small status read (no text) used while queued, for reconnect attempts and for background tracking (C6). Owner only; separate tracking rate limit **\[v0.7: F-03; v0.8: D-026\]** |
| `/generations/{id}/stream` | GET (SSE) | Server-Sent Events stream. **\[Confirmed\]** Resumes after `Last-Event-ID` header or `?last_event_id=` query (C6) |
| `/generations/{id}/cancel` | POST (JSON) `{accept_charge: bool}` | Cancels the user's own **active** generation (queued, processing or streaming) **\[Confirmed v0.8: D-028, replaces D-027 Q4\]**. The server decides the credit outcome in one locked transaction (B2.1 step 10): no output accepted yet → cancelled, credit released (the flag is ignored); output already accepted and `accept_charge` true → cancelled, credit charged; output already accepted and the flag missing or false → HTTP 409 `output_started`, nothing changes (the page then shows the confirmation dialog); already ended → HTTP 409 `already_ended` with the final status. Repeating a successful cancel returns the same result. Owner only; tracking rate limit **\[Technical decision D-028\]**. *Response bodies* \[Technical decision D-028 final; the HLD defines no other JSON error envelope, so the 409 bodies follow the `generation_active` pattern: a machine `code` plus a human `message`\]: 200 `{status: "cancelled", credit: "released" \| "charged"}`; 409 `{code: "output_started", message}`; 409 `{code: "already_ended", message, status}`; `POST /generations` 409 `{code: "generation_active", message, generation: {id, status, created_at}}`; validation errors use Laravel's 422 `{message, errors}` |
| `/generations/{id}/acknowledge` | POST (JSON) | Records that the user has been shown this generation's final outcome, so a background notification is shown once (C6) **\[Technical decision v0.8: D-024\]** |
| `/content/{id}/export/txt` | GET | TXT file download (owner only) |
| `/stripe/webhook` | POST | Stripe Webhooks. **\[Confirmed\]** |
| `/billing/checkout` | POST | Creates the Stripe Checkout Session, then redirects to Stripe |
| `/auth/google/redirect`, `/auth/google/callback` | GET | Socialite OAuth round trip (also used for Google re-authentication before account deletion, and for connecting or re-authenticating from Settings, D-041) |
| `/settings/google/connect`, `/settings/google/reauthenticate` | GET | Start a signed-in Google round trip: connect a Google account (password confirmation first) or re-authenticate with `prompt=login` (D-041) |
| `/settings/google` | DELETE | Unlink Google: current password, or for a Google-only user a fresh Google re-authentication plus a new password (D-041) |
| `/email/verify/{id}/{hash}` | GET | Signed verification link from the email; redirects to the dashboard with a toast |
| `/settings/email/confirm/{token}` | GET, POST | Email change link (D-044): GET shows a confirmation page and changes nothing; POST (the Confirm button, CSRF protected, 10/min per IP) applies the change once. Both open to guests and exempt from maintenance |
| `/contact` | POST | Contact form submission (Inertia form post) |
| `/sitemap.xml`, `/robots.txt` | GET | SEO files (public pages only) |

Admin dashboard polling uses Inertia partial reloads (`only: ['ops']`), not a separate REST API.

## A4. Landing Page (`/`)

The Landing Page is one responsive, vertically scrolling page with nine sections. It shows real templates and real credit packages from the database, and every call to action leads to `/auth` or, for logged-in users, straight into the product. **\[Confirmed\]** No separate Features, Pricing, About, Templates or Contact pages exist.

### A4.1 Page structure

```mermaid
flowchart TB
  NAV["1 Navbar (sticky)<br/>Logo + Name | Features · How it works · Templates · Pricing · About · Contact | Login | Get Started"]
  HERO["2 Hero<br/>Headline · description · Get Started · Explore Templates · product preview"]
  FEAT["3 Features #features<br/>8 icon cards"]
  HOW["4 How It Works #how-it-works<br/>5 numbered steps"]
  TPL["5 Templates #templates<br/>Category chips + template cards (DB)"]
  PRICE["6 Pricing #pricing<br/>Credit package cards (DB)"]
  ABOUT["7 About Us #about<br/>Purpose · audience · value"]
  CONTACT["8 Contact Us #contact<br/>Contact info (settings) + Contact form (DB)"]
  FOOT["9 Footer<br/>Logo · description · links · contact · Terms modal · Privacy modal · copyright"]
  NAV --> HERO --> FEAT --> HOW --> TPL --> PRICE --> ABOUT --> CONTACT --> FOOT
```

### A4.2 Section-by-section specification

**1. Navbar / Header**

- *Shows:* website logo and name from General settings; links Features, How It Works, Templates, Pricing, About, Contact; **Login** (text link); **Get Started** (primary button); theme toggle (light/dark). \[Recommended: theme toggle\]
- *Behaviour:* sticky at the top; transparent over the hero, solid background with a bottom border once scrolled. Links smooth-scroll to section anchors (`#templates` etc.) and update the URL hash; the active section is highlighted while scrolling (IntersectionObserver).
- *Logged-in visitor:* Login and Get Started are replaced by **Go to Dashboard** (or **Admin Panel** for admins). \[Recommended\]
- *CTA targets:* Login → `/auth?mode=login`; Get Started → `/auth?mode=register`. **\[Confirmed\]** If registration is disabled in settings, Get Started goes to login mode and the Register tab shows a "Registration is currently closed" note.

**2. Hero / Introduction**

- *Layout:* two columns on desktop: copy on the left, product preview on the right.
- *Shows:* headline, supporting description, **Get Started** (primary) and **Explore Templates** (secondary) buttons, and a product preview: a stylised mock of the Generate screen (template chip, prompt, tone and language pickers, an output card with text appearing line by line). The preview is built from HTML/CSS, not a screenshot, so it follows light and dark mode. \[Recommended\]
- *Draft copy \[Recommended, replace freely\]:* headline "Create on-brand content in seconds, not hours". Description: "Pick a template, describe your topic, choose a tone and language (English or Burmese), and watch your content write itself. Built for creators, businesses and marketing teams."
- *Behaviour:* Get Started → `/auth?mode=register` (logged in: `/generate`). Explore Templates → smooth scroll to `#templates`.

**3. Features** (static content)

Eight cards, each with an icon (Lucide), a title and one sentence. Grid: 4 columns desktop, 2 tablet, 1 mobile. No admin management. **\[Confirmed\]**

| Icon | Title | Description (draft) |
| --- | --- | --- |
| LayoutTemplate | Multiple Content Templates | Ready-made templates for social media, blogs, e-commerce, email, ads and business writing. |
| Palette | Custom Writing Tones | Use our tones or teach your own with a sample of your writing. |
| Languages | English and Burmese Output | Generate content in English or Burmese from the same simple screen. |
| Sparkles | AI-Powered Generation | Each template carries expert instructions, so you only describe the topic. |
| Zap | Streaming Generation | Watch your content appear as it is written, with no long waits on a blank screen. |
| History | Content Editing and History | Every result is saved. Search, edit with a rich text editor, copy or export. |
| Coins | Credit-Based Usage | Pay only for content you receive. One credit per generation, no subscription. |
| ShieldCheck | Reliable Generation | Requests are queued fairly, and you only pay for complete content: if a generation fails or is cut off, the credit comes back automatically. (Renamed from "Multiple AI Provider Reliability": the MVP uses one provider and one AI call per request, with no fallback.) |

**4. How It Works** (static content)

Five numbered steps joined by a connector line: horizontal on desktop, vertical on mobile. Each step has a number badge, icon, title and one line. **\[Confirmed\]** steps:

1. **Choose a Template.** Pick what you want to write.
2. **Enter a Prompt or Topic.** One sentence is enough.
3. **Select Tone and Language.** System tone or your own, English or Burmese. (The page copy is unchanged by D-069 and D-071.)
4. **Generate and Receive Content.** It streams in as it is written.
5. **Edit, Copy, or Export.** Polish it in the editor, copy it, or export it as a TXT file.

**5. Available Templates and Categories** (database)

- *Data:* only active categories and active templates in active categories, both ordered by their admin `sort_order`, then name. Categories with no active templates are hidden. **\[Confirmed\]**
- *UI:* a row of category filter chips (**All** first, then categories), then a card grid. Each card shows template icon, name, short description and a category badge. **\[Confirmed\]** The system prompt is never sent to the browser.
- *Filtering* happens in the browser: all active templates are already in the page props, so switching chips is instant.
- *Many templates:* show the first 12 cards with a **Show all templates** button that expands the grid in place (no new page). \[Starting value: 12\]
- *Click behaviour:* guest → `/auth?mode=login&intended=/generate?template={slug}`; after login or verified registration the user lands on Generate with that template preselected. Logged-in user → `/generate?template={slug}` directly. **\[Confirmed + Recommended path\]**
- *How it loads:* the `LandingController` returns categories and templates as Inertia props, read from the cache key `landing:catalog`. The cache is rebuilt when an admin changes any template or category (model observers clear it). Data is in the first HTML response, so it is crawlable and needs no loading spinner. \[Recommended\]

**6. Pricing / Credit Packages** (database)

- *Data:* active credit packages ordered by `sort_order`. No price is written in code. **\[Confirmed\]** The initial portfolio packages (A8) are seeded as editable database rows; the page always shows whatever is active.
- *Card:* package name; credit amount (large); price in USD (e.g. formatted from `price_cents`); a derived "$x.xx per credit" line \[Recommended, computed, not stored\]; CTA button. One package can be marked *Highlighted* by the admin to get an accent border. \[Recommended, optional field\]
- *CTA by visitor state:*
  - Guest: **Get Started** → `/auth?mode=register&intended=/billing?package={id}`.
  - Logged in, unverified: **Buy Credits** shows a warning toast "Verify your email to buy credits" with a Resend link. **\[Confirmed\]** rule.
  - Logged in, verified: **Buy Credits** → `/billing?package={id}`, which highlights the package and has a **Continue to payment** button that posts to `/billing/checkout` and redirects to Stripe Checkout (see B3).
  - Maintenance mode: button disabled with "Purchases are paused during maintenance".
- *How it loads:* same pattern as templates, cache key `landing:packages`.

**7. About Us** (static content)

A two-column block: a short paragraph on purpose, who it is for (creators, businesses, marketing teams) and value (faster content, consistent tone, Burmese support, pay per use), next to a simple illustration. **Business copy is not available and must be supplied before launch.** No history, achievements, customer counts or testimonials are invented. **\[Confirmed\]**

**8. Contact Us**

- *Contact information (left):* support email (`mailto:` link) and social media icon links, shown only where configured. Both come from Admin Settings → General and change without code edits or rebuilds; social links left empty are not rendered at all (no empty icons). \[Confirmed v0.4: G-3\]
- *Contact form (right):* Name, Email, Subject, Message, Submit. **\[Confirmed\]** Available to guests; logged-in users get name and email prefilled.
- *Validation \[Recommended starting values\]:* name 2–100 chars; valid email ≤ 254; subject 3–150; message 10–5,000.
- *Spam protection:* per-IP rate limit (3 per 10 minutes) \[Starting value\], a hidden honeypot field, and a minimum fill time of 3 seconds. Optional Cloudflare Turnstile if spam appears. \[Recommended\]
- *On submit:* server validates, stores a `contact_messages` row with status **New**, returns a success toast and clears the form; validation errors show under fields; other failures show an error toast. **\[Confirmed\]**

**9. Footer**

Logo and name, short website description (from settings), section links, contact information, **Terms of Service** and **Privacy Policy** links that open modals (`/#terms`, `/#privacy` open them directly), and "© {current year} {Website Name}. All rights reserved." **\[Confirmed\]** Terms and Privacy text is static content, and must be supplied (legal review recommended) before launch.

### A4.3 Landing Page data sources

| Section | Element | Source type | Source |
| --- | --- | --- | --- |
| Navbar | Logo, name | Admin-configurable | `settings`: general.site\_name, general.logo\_path |
| Navbar | Links, buttons | Static | Vue component |
| Head | Title, meta description, favicon, OG tags | Admin-configurable | `settings`: name, description, favicon; OG image = logo \[Recommended\] |
| Hero | Headline, description, preview | Static | Vue component (copy editable in code) |
| Features | 8 cards | Static | Vue component |
| How It Works | 5 steps | Static | Vue component |
| Templates | Categories, templates | Database-driven | `template_categories`, `templates` where active, by `sort_order` |
| Pricing | Packages | Database-driven | `credit_packages` where active, by `sort_order` |
| About | Copy | Static (owner must supply) | Vue component |
| Contact | Support email, social links | Admin-configurable \[Confirmed G-3\] | `settings`: contact.support\_email, contact.social\_links |
| Contact | Form submissions | Database (write) | `contact_messages` |
| Footer | Description | Admin-configurable | `settings`: general.description |
| Footer | Terms, Privacy | Static (owner must supply) | Markdown files rendered in modals |
| Footer | External links | External | Social URLs from settings |

No CMS is introduced. Editing hero, features or About copy in the Admin panel would be a separate future feature. \[Recommended: not in MVP\]

**Development placeholders vs launch-ready content** **\[Confirmed v0.5: G-34, G-8\]:** during development the About text, Terms of Service, Privacy Policy, support email, social links and logo may be placeholders (clearly marked "Placeholder" in the code and seed data). Before public launch the owner provides or finalises each of them (launch checklist G.6). The Terms of Service state that the portfolio/MVP service is not intended for users in the EU, Switzerland or the UK; this statement is a scope note, **not** a legal exemption, and legal compliance and final review of the legal documents are launch tasks.

### A4.4 Landing Page UI/UX design

| Aspect | Desktop (≥1024 px) | Tablet (640–1023 px) | Mobile (<640 px) |
| --- | --- | --- | --- |
| Navbar | All links inline, Login + Get Started right | Links collapse into a menu button; Get Started stays visible | Hamburger opens a full-width sheet with links, Login, Get Started |
| Hero | 2 columns, copy left, preview right | 2 columns, smaller preview | Stacked: copy, buttons full width, preview below |
| Features | 4 × 2 grid | 2 × 4 | 1 column |
| How It Works | Horizontal 5 steps with connector | 2 rows | Vertical timeline |
| Templates | Chips in one row; 4-column cards | Scrollable chip row; 2 columns | Horizontal scroll chips; 1 column |
| Pricing | Up to 4 cards in a row, centred | 2 per row | 1 per row, full width |
| Contact | Info left, form right | Same, narrower | Info above form |

- *Template card:* rounded card; icon in a tinted square (top left), category badge (top right), name (semibold), description clamped to 2 lines, "Use template →" on hover. Whole card is one link, keyboard focusable.
- *Pricing card:* name, big credit number with "credits", price, per-credit line, full-width CTA at the bottom; equal heights in a row.
- *Spacing and hierarchy:* sections 96 px apart on desktop, 64 px on mobile; each has an eyebrow label, H2 title and one-line subtitle; one H1 on the page (hero). Alternate section backgrounds (base / muted) to separate them.
- *Light and dark mode:* shadcn-vue CSS variables for both themes; preview mock and illustrations use theme tokens; the logo setting supports an optional dark-mode variant \[Recommended, optional\]. Preference stored in `localStorage` (guests) and on the user record (logged in), applied before first paint to avoid a flash.
- *Loading states:* data arrives with the page, so normally no spinner. If later switched to deferred props, use skeleton cards (6 template, 3 pricing).
- *Empty states:* no active templates → "Templates are coming soon" with a Get Started button; no active packages → "Pricing will be announced soon. New accounts get free credits after verifying their email." (the bonus amount comes from settings).
- *Error handling:* if loading templates or packages fails, the controller catches it, logs a Warning and sends `templatesError: true`; that section alone shows "Couldn't load templates. Retry", where Retry does an Inertia partial reload of that prop. The rest of the page still renders.
- *Accessibility:* semantic `header`, `nav`, `main`, `section` with headings, `footer`; visible focus rings; WCAG AA contrast in both themes; modals trap focus and close on Escape.

### A4.5 Guest interaction workflow

```mermaid
flowchart TD
  V[Guest opens /] --> S{What does the guest do?}
  S -->|Nav link| SC[Smooth scroll to section]
  S -->|Login| A1[/auth?mode=login/]
  S -->|Get Started| A2[/auth?mode=register/]
  S -->|Explore Templates| SC2[Scroll to #templates]
  S -->|Click template card| A3[/auth?mode=login&intended=/generate?template=slug/]
  S -->|Click package CTA| A4[/auth?mode=register&intended=/billing?package=id/]
  S -->|Submit contact form| CF{Valid and not rate-limited?}
  CF -->|Yes| OK[Store message as New → success toast]
  CF -->|No| ER[Field errors or error toast]
  S -->|Terms / Privacy| MD[Open modal]
  A3 --> L{Logs in or registers}
  A4 --> L
  L -->|Verified| INT[Redirect to intended page]
  L -->|Registered, not verified| DB[Dashboard + verify banner; intended page kept until verified]
```

## A5. Authentication Page (`/auth`)

Login, Register, Forgot Password and Reset Password are four modes of one page, switched by a `mode` query parameter, so the public site keeps exactly two pages. **\[Confirmed\]**

- *Layout:* centred card (max 420 px) on a muted background, with the site logo linking back to `/`. On desktop, an optional side panel repeats the product promise. \[Recommended\]
- **Login mode:** Email, Password, Remember me, **Log in**; **Continue with Google**; "Forgot password?" link; "No account? Create one" switch. Remember me applies to user accounts only; for an admin account the server ignores it (F-07).
- **Register mode:** Name, Email, Password, Confirm Password, a "I agree to the Terms and Privacy Policy" checkbox that opens the modals \[Recommended\], **Create account**; **Continue with Google**; switch to Login. Hidden with a notice when registration is disabled in settings or maintenance mode is on (G-20).
- **Forgot mode:** Email and **Send reset link**. Always answers "If an account exists, we've sent a link", so it never reveals which emails are registered.
- **Reset mode:** reached from the email link; New Password, Confirm, **Reset password**; then redirect to Login mode with a success toast.
- *Switching modes* is instant in the browser (no page reload) and updates the URL, so the back button and shared links work.
- *Errors:* field errors inline; "Account suspended until {date}" or "Account suspended" for suspended users; rate-limit message after repeated failures.
- *Password rules \[Recommended\]:* minimum 8 characters, checked against known breached passwords (Laravel `Password::defaults()->uncompromised()`).
- *Redirect after login:* `intended` URL if set, else `/dashboard` (User) or `/admin` (Admin).

**Admin two-factor authentication** **\[Confirmed v0.4: G-22\]**:

- **When:** 2FA is **optional** for a superadmin (D-040). An admin who has turned it on is followed after every login, by password or by Google, by the 2FA step before any session access is granted. An admin without 2FA signs in with the password or Google alone. Ordinary users never see this step. A remembered login can't skip it: no remember-me cookie is issued to or accepted for an admin account, so every admin session starts at the login (and the 2FA step, if on). **\[Technical decision v0.7: F-07\]**
- **Turning it on (from Settings → Two-Factor, or after a reset):** Setup mode shows a QR code and secret for an authenticator app (TOTP), asks for one valid code to confirm, then shows 8 single-use recovery codes once, with Copy and Download (TXT) buttons and a "I saved these codes" checkbox. The admin stays signed in throughout; 2FA applies from the next login.
- **Challenge (later logins):** a 6-digit code from the app, or one recovery code; each recovery code works once. Rate limited (5 attempts per minute \[Starting value\]).
- **Managing it:** Settings → Two-Factor (admins only) lets an admin turn 2FA on, regenerate recovery codes or re-enrol a new device (a current code is needed), or turn it off (the account password is needed).
- **Recovery:** if an admin loses the device and all recovery codes, a server operator runs `php artisan app:reset-admin-2fa {email}`; 2FA is turned off and the admin signs in with the password; they can turn it on again. This keeps a path back in even for the last admin. All resets are written to the Admin Activity Log. \[Recommended\]
- **New superadmin:** a superadmin created by `app:create-superadmin` starts without 2FA and may turn it on at any time.

## A6. User area

The User area is six pages behind login, sharing one app shell. Both ways to generate (Dashboard Quick Generate and the Generate page) call the same `GenerationService`, so credits, queueing, technical checks and the Completed / Incomplete / Failed outcomes behave the same everywhere. **\[Confirmed\]**

### App shell and navigation

```mermaid
flowchart LR
  SHELL[User app shell<br/>sidebar + top bar] --> D[Dashboard /dashboard]
  SHELL --> G[Generate Content /generate]
  SHELL --> H[Content History /content]
  H --> HD[Content Detail / Editor /content/id]
  SHELL --> T[My Tones /tones]
  SHELL --> B[Credit & Billing /billing]
  SHELL --> S[Profile / Settings /settings]
  TOP[Top bar] --> CR[Credit balance chip → /billing]
  TOP --> TH[Theme toggle]
  TOP --> UM[User menu: Settings, Log out]
```

- *Desktop:* left sidebar with the 6 items, collapsible to icons. *Tablet:* icon-only sidebar. *Mobile:* top bar with a hamburger that opens the sidebar as a sheet. \[Recommended\]
- *Top bar:* available-credits chip (links to Billing), theme toggle, user menu. No notification bell. **\[Confirmed\]**
- *Banners:* unverified email (with Resend), and maintenance message when maintenance is on.
- *Feedback:* toasts only (success, error, warning, info). **\[Confirmed\]**
- *Background generation notices:* on every page a logged-in user sees (user area, admin area and the Landing Page), a generation that finishes outside the Output Box is announced once by a toast (C6.4). **\[Confirmed v0.8: D-024\]**

### U1. User Dashboard layout

| Zone | Content | Behaviour |
| --- | --- | --- |
| Row 1: stat cards | **Available Credits** (balance minus any reserved credit), **Total Generations** (successful, all time), **Credits used this month** \[Recommended, optional\] | Available Credits links to Billing; numbers come from the server, never computed in the browser |
| Row 2 left (2/3 width): **Quick Generate** | Compact form: template select (searchable), prompt textarea, tone select, AI model select, output length, language toggle (English / Burmese) (same rules as U2; D-069, D-071), **Generate** button, showing the cost "1 credit" | Streams the result into a card below the form (an Output Box with the same ownership rules as U2); **Open in editor** links to the saved content. Disabled with a reason when unverified, out of credits, in maintenance (ordinary users only, G-35), or while the user has an active generation (started here, on the Generate page or in another tab), including while it is reconnecting or in Connection Lost (U2 "Starting another generation", D-028) |
| Row 2 right (1/3): **Quick Actions** | Generate Content, Browse Templates, Buy Credits, Manage Custom Tones | Links to `/generate`, `/generate` (template browser open), `/billing`, `/tones` |
| Row 3: **Recent Content** | Last 5 items: prompt/title, template icon and name, language, relative date | Click opens `/content/{id}`; "View all" opens History; empty state points to Generate |

### U2. Generate Content

- *Layout:* desktop two panes: left **Template browser** (search box, category chips, template list with icon, name and description); right **Workspace**. Tablet and mobile: template picker becomes a sheet opened from a "Choose template" field.
- *Workspace inputs:* selected template (with change link), **Prompt / Topic** textarea (counter; max length \[Starting value: 2,000 chars\]), **Tone** select grouped into *System tones* and *My tones*, **Output language** toggle (English / Burmese), **Generate** button labelled with the current generation cost. **\[Confirmed\]**
- *AI model* **\[Confirmed v0.8: D-069, D-070\]:** a required select; nothing is chosen in advance. Each entry shows the **real model id together with a short description**. It lists every model the admin has switched on that can run (provider on, API key set, RPM / TPM / RPD filled in, developer settings in `config/ai.php`). A model that is cooling down ("Temporarily unavailable"), has used its daily quota ("Daily limit reached") or doesn't support the chosen output language stays in the list but can't be chosen. A model the admin switches off disappears until it is switched on again. Users never see limits, usage or health details. Every model costs the same credits.
- *Output length* **\[Confirmed v0.8: D-071\]:** Short, Medium or Long, starting at Medium, with what it means for the chosen template next to it (e.g. "600–800 words"). Only the lengths the template offers are shown: **blog and e-commerce templates offer Medium and Long only**. Templates not measured in words use items or characters (hashtags, headlines, meta descriptions).
- *While queued:* the output panel shows the animated site logo with the short line **"Waiting…"**. No queue position or wait time is shown. **\[Confirmed v0.8: D-021, replaces the v0.7 "no status text" rule\]** Behind the logo, the page asks the server for the generation's status every 2 s while it is queued and opens the stream only when processing starts. **\[Technical decision v0.7: F-03\]**
- *Cancel* **\[Confirmed v0.8: D-028, replaces D-027 Q4; UI details Technical decision D-028\]:**
    - A **Cancel** control sits in the Output Box while its generation is active: queued ("Waiting…"), processing ("Generating…") and streaming. It is **disabled** while the browser connection is lost ("Reconnecting…" and Connection Lost) and while a cancel request is in flight, and becomes available again only after the page has reconnected. Reason: the server may already have accepted output that the page has not received, and the user must never decide without seeing it.
    - *No output received by Laravel yet* (the server has accepted no output chunk, whether the generation is still queued or already processing): **no dialog**. The generation is cancelled at once, its reserved credit is released, any provider request already sent is aborted, and the panel shows "Generation cancelled. No credit was used."
    - *Output already received by Laravel* (at least one output chunk accepted by the server, B2.1 step 10): a **confirmation dialog** (texts in the message table), which says plainly that the credit will not be refunded. **Keep generating** closes it and the generation continues untouched. **Cancel Generation** cancels it: the credit is charged (not refunded), generation and streaming stop as far as technically possible, the partial text is not saved to Content History, and the panel shows the cancelled-after-output message. The dialog's confirm button is disabled while the connection is lost.
    - *The server decides; the page only reacts to its answer* **\[Confirmed v0.8: D-028 final; replaces the earlier technical choice that showed the dialog before sending when text had been received\]:** the page always sends the first cancel **without** `accept_charge`. HTTP 200 (`credit: released`) → cancelled, no dialog. HTTP 409 `output_started` → nothing was cancelled or charged, and the page shows the dialog; **Cancel Generation** repeats the request with `accept_charge: true`. The browser never computes whether a cancel would be refunded, and a user is never charged for a cancel they did not confirm. If a cancel and the first output chunk are simultaneous on the server, **the first-chunk acceptance wins**: the generation counts as output-started and the confirmation is required (B2.1 step 10). ~~If a cancel and the first output chunk truly race on the server, the cancel wins and the credit is released~~ (superseded by D-028 final).
    - *After a cancel* any received partial text stays visible in the current view, read-only, with **Copy** and **New generation** (like Incomplete and Failed): never saved and never restored after a refresh. \[Technical decision D-028\]
    - If the server answers that the generation had already ended (409 `already_ended`), the page shows that final outcome instead (for example Completed).
    - Background generations (followed while the user is on a page without an Output Box) have no Cancel control (C6.4).
- *While processing, before the first text:* the logo with **"Generating…"** **\[Confirmed v0.8: D-027 Q3\]**. The first streamed text replaces it. "Connecting…" / "Reconnecting…" are never used for queue waiting or normal start-up; they are reserved for a lost browser connection (below). **\[Confirmed v0.8: D-021\]**
- *While streaming:* every piece of text Gemini sends is shown as it arrives, rendered as formatted text, through the Output Box's typing effect (C6.2: one ordered reveal buffer; live text never lags more than about 0.5 s behind what was received); auto-scroll follows the revealed text unless the user scrolls up. **\[Confirmed v0.8: D-027 Q6; timing Technical decision v0.8\]**
- *Browser connection lost (any active state)* **\[Confirmed v0.8: D-021\]:** a lost browser connection is a browser state, never a server outcome. The worker keeps running and the server status stays authoritative.
    - The output panel keeps every piece of text already received and shows **"Reconnecting…"**. Generate stays disabled, **Cancel is disabled** until the page has reconnected (D-028), and nothing is charged or released by the browser.
    - A lost browser connection never cancels or stops the generation: the worker and Gemini continue unless a separate server or provider failure happens. It is not a provider failure and not a generation failure. **\[Confirmed v0.8: D-028\]**
    - The page retries on its own after 2, 4, 8, 16 and 30 s, all inside **one 60-second deadline** measured from the moment the connection was first lost. Refreshing the page does not restart the deadline (C6.1).
    - Reconnected in time: the missing events are replayed in order and streaming continues in the same panel. No new generation request is ever sent.
    - Not reconnected after 60 s: the panel shows **Connection Lost** with "We lost the connection to this generation. If it finishes, you'll find it in your Content History." The received text stays visible. **Generate stays disabled** ("A generation is already running.") and Cancel stays disabled, because the generation may still be running on the server. **\[Confirmed v0.8: D-028; replaces the v0.8 rule that enabled Generate here\]** The page keeps checking the status (C6.1): when a check succeeds it either reopens the stream (still active; Cancel available again) or shows the final outcome in the panel, and only then is Generate enabled.
    - Running out of retries or status checks never marks the generation Failed and never releases its credit.
- *Starting another generation* **\[Confirmed v0.8: D-028, replaces D-022, D-027 Q2 and the Connection Lost exception of D-021/D-024\]:** a user has at most **one** active generation (queued, processing or streaming). Generate is disabled **immediately when it is clicked** (before the server answers) and stays disabled while that generation is active, whatever the browser connection state (connected, "Reconnecting…" or Connection Lost), with the reason "A generation is already running." It is enabled again once the server reports a final state (Completed, Incomplete, Failed, Cancelled, Expired), or at once if the server rejected the request (validation, credits, maintenance, rate limit), subject to the other block reasons. Dashboard Quick Generate and the Generate page share this one per-user rule, also across tabs (a generation started elsewhere blocks Generate here once the page knows about it, C6.3). This is a frontend convenience only: the server enforces the limit under the user → wallet lock with a unique backstop and rejects a second request with HTTP 409 `generation_active` whatever the page shows, also for direct or simultaneous API requests (B2.1, C5). The limit is per user; the 2 workers are shared by all users (C5).
- *Output Box ownership* **\[Confirmed v0.8: D-024; simplified by D-028\]:** the Output Box (here and in Dashboard Quick Generate) shows exactly one generation, its **owner**: the user's most recently created generation. Because a new generation can start only after the previous one has ended, the owner is the user's active generation whenever one exists (also after a lost connection, the 60-second deadline or a refresh), and no older active generation can exist beside it. After a refresh or navigation the owner is recomputed on the server (newest generation) and restored as described in "Navigating away and back".
- *Completed:* the output is shown exactly as delivered, with the short status line "Saved to your Content History." It was saved to Content History automatically when it completed. Later edits in the TipTap editor are **not auto-saved**: the explicit **Save** button updates that same history record in place (no new version, no new record, no credits), and leaving the page with unsaved edits shows a confirmation prompt and then discards them **\[Confirmed v0.5: G-28\]**. Other buttons: **Copy**, **Export TXT**, **Open in History**, **New generation**. The generation cost (default 1 credit) is charged.
- *Incomplete (output token limit reached):* the partial text stays visible, read-only, under a clear amber notice: "This response was cut off because it reached the maximum length. It was not saved and no credit was used. You can copy it or start a new generation." Buttons: **Copy** and **New generation** only. No Save, no TXT export, no history entry, no charge, no automatic retry. **\[Confirmed v0.4: G-33.1\]**
- *Failed (a server-side failure, not a lost browser connection):* any text that had already streamed **stays visible** in the output panel, under a message that says the real reason, then "No credit was used." and what to do (table below; D-072). The words "technical problem" are never used: they suggest a fault in our software and lower trust. The form stays filled and Generate is enabled. The partial text is never saved to Content History or kept as a content record, and the credit is released. **\[Confirmed v0.8: D-025, replaces G-33.3\]**
- *Cancelled* (B2.1 step 10): cancelled before any output was accepted, "Generation cancelled. No credit was used."; cancelled after output was accepted and the user confirmed, "Generation cancelled. The credit was used because output had already started. The partial text was not saved." **\[Confirmed v0.8: D-028; wording Technical decision D-028\]** *Expired* (not claimed by a worker within the 5-minute Queue Wait Expiry, C5), shown as an alert in the panel: "The generation waited too long in the queue and was stopped. No credit was used. Please try again." The form stays filled and Generate is enabled. **\[Confirmed v0.8: D-021, D-027 Q1, Q7\]** Expired is only ever about the queue; the end of the 10-minute Stream Replay Retention (C6.2) is never shown to the user as "expired" or as any message.
- *Incomplete, Failed and Cancelled text is temporary UI state.* It lives only in the open page view. It is cleared when the user starts a new generation or leaves the page (navigation, reload, closing the tab), and it is **never restored** later. **\[Confirmed v0.4: G-33.2; v0.8: D-025 extends it to Failed; Technical decision D-028 extends it to Cancelled\]**
- *Navigating away and back, or refreshing* **\[Confirmed v0.8: D-024, D-025; replaces the v0.4 rule\]:** the page receives the user's tracked generations and the Output Box owner in its props (C6.3). Resuming never sends a new generation request.
    - Owner queued: status polling resumes ("Waiting…").
    - Owner processing or streaming (including after a lost connection): the server **sends all original stream events at once, in order from the start, with no artificial delay** between them, then continues with new live events. The page shows the restored text **progressively with the typing effect** (C6.2), never as one static block and never as a snapshot, and new text that arrives meanwhile is queued behind it. If the 60-second deadline of a lost connection is still running, it continues from the original time. **\[Confirmed v0.8: D-025, D-027 Q6\]**
    - Owner Completed: the completed output is shown from Content History, at once in the editor (it is saved content, not a stream, so there is no typing effect). \[Technical decision v0.8: D-027\]
    - Owner Failed, Incomplete, Cancelled or Expired: the panel is **empty**. If that outcome was never shown to the user, the matching notice toast from the message table below is shown once (acknowledge-then-toast, C6.4).
- *Dashboard Quick Generate* uses the same states, ownership, Generate and Cancel rules (one per-user limit shared with the Generate page, D-028); its Incomplete, Failed or Cancelled text is cleared when leaving the Dashboard.

**Generation messages** **\[Confirmed v0.8: D-021 for the approved texts; D-027 Q3 for the rules and the remaining wording, chosen by Claude as the owner allowed\]**

Rules, so no message can be mistaken for another:

1. *Connection words* ("Reconnecting…", "We lost the connection…") are used only for the browser connection states (C6.1). They never say the generation failed and never mention credits, because the server may still complete and charge it.
2. *Failure words* ("failed", "didn't finish", "couldn't be completed", "took too long") are used only when the server reports `failed`.
3. *Queue words* ("waited too long in the queue") are used only for the `expired` status (Queue Wait Expiry). The word "expired" is never shown for the Stream Replay Retention window, which has no user-facing message at all.
4. Every final outcome other than Completed says "No credit was used.", except a cancel the user confirmed after output had started, which says the credit was used (D-028). Completed says where the content is ("Saved to your Content History."). No message promises a credit result before the server has reported the outcome.
5. Status labels while active are short and end with "…": "Waiting…", "Generating…", "Reconnecting…". Nothing shows a queue position or a wait time.
6. Output Box messages are shown in the panel; background outcomes use toasts (C6.4); one outcome is announced once (acknowledge-then-toast).

| State or event | Where | Text |
| --- | --- | --- |
| Queued | Output Box (logo) | "Waiting…" with **Cancel** |
| Processing, before the first text | Output Box (logo) | "Generating…" with **Cancel** |
| Cancel control | Output Box | **Cancel** while queued, processing or streaming; disabled while "Reconnecting…", in Connection Lost and while a cancel request is in flight (D-028) |
| Cancel confirmation (shown on 409 `output_started`) | Dialog | Title "Cancel this generation?"; body "Output has started. Your credit won't be refunded, and partial text won't be saved."; buttons **Keep generating** and **Cancel Generation** (exact copy, owner-approved: D-028 final; replaces the earlier body "Output has already started, so the credit … won't be returned …" and the button "Cancel and use credit"). "Saved" means Content History: the partial text stays visible in the current Output Box after the cancel |
| Streaming | Output Box | The text itself (typing effect), no label |
| Browser connection lost, inside 60 s | Output Box | "Reconnecting…" (received text stays) |
| Connection Lost (after 60 s) | Output Box | "We lost the connection to this generation. If it finishes, you'll find it in your Content History." |
| Completed | Output Box | "Saved to your Content History." |
| Incomplete | Output Box (amber notice) | "This response was cut off because it reached the maximum length. It was not saved and no credit was used. You can copy it or start a new generation." |
| Failed | Output Box (alert) | The reason for its failure code, as in the table below (D-072), then "No credit was used." and what to do |
| Cancelled (no output accepted) | Output Box | "Generation cancelled. No credit was used." |
| Cancelled after output started (confirmed) | Output Box (partial text stays) | "Generation cancelled. The credit was used because output had already started. The partial text was not saved." |
| Expired (Queue Wait Expiry) | Output Box (alert) | "The generation waited too long in the queue and was stopped. No credit was used. Please try again." |
| Generate blocked: the user's generation is active (any connection state), or 409 `generation_active` | Reason beside Generate (and an error toast for a 409) | "A generation is already running." |
| Background or unseen Completed | Success toast with **Open** | "Your earlier generation is ready and saved to Content History." |
| Background or unseen Failed | Error toast | "Your earlier generation didn't finish." followed by the same reason |
| Background or unseen Incomplete | Warning toast | "Your earlier generation was cut off at the maximum length and wasn't saved. No credit was used." |
| Background or unseen Expired | Warning toast | "Your earlier generation waited too long in the queue and was stopped. No credit was used." |
| Background Cancelled | None | The user's own cancel is acknowledged when it is made (B2.1 step 10); a cancel caused by a suspension (B5.4) is acknowledged in the same transaction, because the suspension is itself the notice |

**Failure reasons (D-072).** The server picks the code from the technical facts and sends `{code, message}`; the texts live in one place (`GenerationEvents`). Each is "reason + No credit was used. + advice":

| Code | Cause | Reason shown |
| --- | --- | --- |
| `provider_busy` | HTTP 503, or 503 inside the stream | "This AI model is very busy: too many people are using it right now." The provider's own sentence is appended as "The AI service said: …" (only here) |
| `rate_limited` | 429 | "This AI model has reached its limit of requests for the moment." |
| `daily_quota` | Daily quota exhausted | "This AI model has reached its limit for today." |
| `timeout` | No first token in time, connect timeout, 408/504 | "The AI model took too long to answer, so we stopped waiting." |
| `unreachable` | Connection failed | "We couldn't connect to the AI service." |
| `provider_error` | Other 5xx | "The AI service had a problem on its side and couldn't answer." |
| `model_unavailable` | 401, 402, 403, 404 | "This AI model isn't available right now." |
| `request_rejected` | Other 4xx | "The AI service didn't accept this request." |
| `too_large` | Request can never fit the model's limits | "This request is too large for this AI model." |
| `interrupted` | Stream stopped after text started, or the watchdog | "The AI service stopped before the text was finished." |
| `malformed`, `empty_output` | Unusable or empty answer | "The AI model sent an answer we couldn't use." / "The AI model returned no text." |
| `blocked` | Safety or policy block | "This request couldn't be completed." (no advice) |
| `stopped` | Our worker stopped before any text arrived | "The generation stopped before it could finish." |

The provider's texts for other errors concern our account (quota, billing, key), so users never see them. Every failed call is also logged once as a Warning (an Error for a refused request, 4xx) with the provider's text masked; the text of a refused request is not kept, because it can quote the prompt (G-9). Safety blocks are not logged.

Messages not listed here (unverified, out of credits, maintenance, form validation, the 6/min rate limit) are outside this table and keep their existing block reasons and toasts; they must follow the same rules.

### U3. Content History and U3a. Detail / Editor

- *List:* search box (prompt/title and content text), filters (Template, Tone, Date range) combinable with search, newest first, 20 per page \[Starting value\]. Row: prompt as title, template, tone, language, created date, a content snippet, row menu (Open, Copy, Export TXT, Delete).
- *Empty states:* "No content yet" with Generate button; "No results" with Clear filters.
- *Detail page:* header with prompt/title, template (icon + name, from snapshot), tone, language, created and last-edited dates; TipTap editor with the required toolbar (Bold, Italic, Underline, H1–H3, bullet and numbered lists, alignment, link, undo/redo); **Save** (in place, no versions), **Copy** (rich + plain), **Export TXT**, **Delete** (modal naming the prompt). **\[Confirmed\]**
- Content is visible only to its owner. There is no sharing, public link or PDF export. **\[Confirmed v0.2\]**
- Deleted template or tone still shows its name from the snapshot, with a "(no longer available)" tag.

### U4. My Tones

- *Top:* "System tones" read-only cards (name, description) so users know what is available.
- *My tones:* list of the user's tones with name, description, first line of sample, updated date, and a counter "n / 20". **Create tone** opens a modal with Name (required, ≤ 60 chars), Sample Content (required, 50–3,000 chars \[Starting value\]) and Description (optional, ≤ 300). Edit and Delete per tone. At 20 tones, Create is disabled with an explanation. **\[Confirmed: 20 max\]**
- Editing a tone affects future generations only; deleting one never changes saved content. **\[Confirmed\]**

### U5. Credit & Billing

- *Cards:* **Available Credits**, **Total Credits Purchased** (credits granted from successful, Paid purchases; nothing subtracted for refunds) \[Confirmed v0.6: G-38\].
- *Buy credits:* active package cards (same component as Landing Pricing); the package passed as `?package=` is highlighted.
- *Unified Transaction History:* one table merging ledger entries and payment records: date, type badge (Purchase, Generation, Signup Bonus, Admin Adjustment), description, credits (+/−), balance after, payment amount and status (Pending, Paid, Failed; there is no Refunded or Partially Refunded state in the MVP) for purchases. Filters: type (All / Purchase / Generation / Signup Bonus / Admin Adjustment), date range; paginated. **\[Confirmed\]**
- *Generation rows* show the prompt/title linked to the content, or "Content deleted" in grey when it no longer exists. **\[Confirmed\]**
- *Pending payments* (checkout opened but not paid) appear as Purchase rows with status Pending and 0 credits until the webhook confirms them.

### U6. Profile / Settings (tabs)

| Tab | Contents |
| --- | --- |
| Profile | Name (editable), Email (read-only here), Account Created date, sign-in methods (Password, Google) with **Connect Google** or **Unlink Google** (one Google account at a time; unlink needs the current password, or for a Google-only user a fresh Google sign-in and a new password) **\[Confirmed v0.8: D-041\]** |
| Email | Current email; New email field; pending-change notice with Resend and Cancel |
| Password | *Password users:* Current, New, Confirm, plus a "Forgot your password?" link. *Google-only users:* a note "You sign in with Google" and a **Set a password** button that sends the password-reset email. **\[Confirmed\]** |
| Appearance | Light / Dark / System theme \[Recommended: add System\] |
| Two-Factor (admins only) | Status "Off" with **Turn on**, or "On" with **Regenerate recovery codes**, **Set up a new device** (both need a current code) and **Turn off** (needs the account password). Hidden for ordinary users. **\[Confirmed v0.8: D-040\]** |
| Delete Account | Warning text, **Delete my account** → modal. The modal shows the current credit balance and states that all remaining credits, including purchased credits, will be permanently lost and are not refunded **\[Confirmed v0.7: F-Q3\]**. *Password users:* current password + typed "DELETE". *Google-only users:* typed "DELETE", then **Continue with Google** to re-authenticate. *Superadmin:* the Delete Account tab and its endpoint are not available to a superadmin; no UI deletes a superadmin account **\[Confirmed v0.8: D-039\]** |

## A7. Admin area

The Admin area has **9 sidebar sections**. The Dashboard is an overview that reads stored data only and links to the Contact Messages sub-page; the other eight are where admins change things. **\[Confirmed v0.2\]** Every change an admin makes writes an immutable Admin Activity Log entry.

```mermaid
flowchart LR
  ADM[Admin shell /admin] --> D1[1 Dashboard]
  D1 --> D1a[Contact Messages /admin/messages]
  ADM --> D2[2 Users] --> D2a[User Detail: Overview · Generation metadata · Credits · Activity · Admin Actions]
  ADM --> D3[3 Templates] --> D3a[Tabs: Templates · Categories]
  ADM --> D4[4 Tones]
  ADM --> D5[5 Credit Packages]
  ADM --> D6[6 Transactions] --> D6a[Tabs: Credit Ledger · Payments]
  ADM --> D7[7 AI Providers] --> D7a[Tabs: Overview · Configuration · Monitoring]
  D7 --> D7b[Provider detail: credentials · models · limits · Test Connection]
  ADM --> D8[8 Admin Activity Logs]
  ADM --> D9[9 Settings] --> D9a[Tabs: General · Registration · Credits · Email · Maintenance]
```

### Admin Dashboard layout (`/admin`)

**Header:** date filter (Today, Last 7 Days, Last 30 Days, This Month, This Year, Custom Range), **Refresh** button, "Updated hh:mm:ss" label. **\[Confirmed\]**

| Zone | Widget | What it shows | Responds to date filter? | Auto-refresh (15 s)? |
| --- | --- | --- | --- | --- |
| Row 1 | Total Users | All non-deleted accounts; small "+n new in range" line | The "new" line only | No |
| Row 1 | Active Users | Non-deleted accounts that are not currently suspended (temporary or permanent), regardless of login activity \[Confirmed G-14\] | No | No |
| Row 1 | Suspended Users | Accounts currently suspended | No | No |
| Row 1 | Total Generations | Completed generations in range (+ incomplete and failed counts in small text) | Yes | No |
| Row 1 | Total Credits Sold | Credits granted from successful (Paid) purchases in range; no refund adjustment \[Confirmed v0.6: G-38\] | Yes | No |
| Row 1 | Total Revenue (USD) | Sum of successful payments (status Paid) recorded by the app in range; Pending and Failed never count; no refund adjustment because refunds are not supported in the MVP. A refund issued manually in Stripe is not reflected here \[Confirmed v0.6: G-15\] | Yes | No |
| Row 2 | AI Provider Health Overview | One tile per configured Gemini model (several can be active, D-070): status badge (Healthy / Unhealthy / Cooling Down / Disabled), last observed time, success rate and median first-token latency (last hour), active / max concurrency; links to AI Providers → Monitoring | No (live) | **Yes** |
| Row 2 | Active Generation Requests | Generations being processed now | No | **Yes** |
| Row 2 | Queue Length | Generations waiting for a model slot | No | **Yes** |
| Row 3 | Generation Usage Chart | Completed, incomplete and failed generations per bucket (hour for Today, day otherwise); toggle by model | Yes | No |
| Row 4 left | Recent Payments | Last 10: user, package, amount, status, time | Yes | No |
| Row 4 right | Recent Admin Activities | Last 10: admin, action, target, time | No | **Yes** |
| Row 5 | **Recent Contact Messages** | Last 5: sender name, subject, received time, New/Read badge; a "n new" count in the widget header; **View All Messages →** link to `/admin/messages` | No | **Yes** \[Recommended\] |

- *Polling:* every 15 s the page does an Inertia partial reload of only the `ops` prop (provider health, active, queue, recent activities, recent messages). It reads the database; it never calls an AI provider. **\[Confirmed\]**
- *Visibility:* polling pauses when the tab is hidden and refreshes immediately when it becomes visible, then resumes. **\[Confirmed\]**
- *Manual Refresh* reloads all props, including the date-filtered ones.
- *No traffic:* model tiles show "No recent traffic · last observed 3 h ago: Healthy" rather than a fresh Healthy badge. **\[Confirmed\]**

### Contact Messages sub-page (`/admin/messages`)

Reached only from the Dashboard widget's **View All Messages** link (and from a message in the widget), not from the sidebar. **\[Confirmed v0.2\]**

- *List:* status filter (All / New / Read), search by name, email or subject, newest first, paginated. Row: name, email, subject, first line of message, received time, status badge.
- *Detail drawer:* full message, sender details, received time; opening it marks the message **Read**; a **Mark as New** toggle.
- *Reply:* opens `mailto:{email}?subject=Re: {subject}` in the admin's email app. The website sends nothing and records nothing about replies; there is no Replied status. **\[Confirmed\]**
- A breadcrumb (Dashboard › Contact Messages) leads back.

### Page-by-page admin capabilities

| Section | Admins can | Notes |
| --- | --- | --- |
| 1 Dashboard | Filter by date, refresh, open Contact Messages, mark messages New/Read, Reply by mailto | Overview only; no configuration here |
| 2 Users | List; search by name or email; filter by status (Active, Suspended, Unverified); open User Detail; suspend (1 / 7 / 30 days, custom, permanent) with reason; unsuspend early; delete user (confirmation + reason; the confirmation shows the balance that will be forfeited, and deletion follows B1.4 and B3.5); Suspend and Delete are not offered for admin accounts (G-23); add or deduct credits with mandatory reason | User Detail tabs: **Overview**, **Content History** (metadata only: generation id, template, tone name, language, status, timestamps, token usage, error class; never the prompt or generated text) \[Confirmed G-9\], **Credit Transactions**, **Account Activity**, **Admin Actions** |
| 3 Templates | Templates tab: create, view, edit, delete, activate/deactivate, set sort order, pick category. Categories tab: create, edit, delete (only when empty), activate/deactivate, sort | Template fields: Name, Description, Category, Icon (Lucide icon picker \[Recommended\]), System Prompt / Instructions, Active, Sort Order. **\[Confirmed fields\]** |
| 4 Tones | Create, view, edit, delete, activate/deactivate, sort system tones | Fields \[Confirmed G-11\]: Name (required), Description, Style Instructions (required), Sample Content (optional), Active, Sort Order. A separate workflow from users' custom tones, which admins never see or edit |
| 5 Credit Packages | Create, edit, delete (soft; packages with payments are kept for history), activate/deactivate, sort, mark Highlighted | Seeded with the initial portfolio packages (A8). Price changes never affect past payments |
| 6 Transactions | Credit Ledger tab: search by user, filter by type and date. Payments tab: filter by status and date, see Stripe session/payment IDs, link to the user | Read-only. No refund features in the MVP (G-12). A refund issued manually in the Stripe Dashboard is not synchronised, so it does not appear here and the payment keeps its recorded status (B3.4) |
| 7 AI Providers | **Overview tab:** live status per model, active requests, queue length. **Configuration tab:** add/edit provider (driver, label, API key), enable/disable provider, set priority; add/edit models (model id, enabled, max concurrency, RPM / TPM / RPD limits, first-token timeout, languages); an **Active** switch per model, any number of which can be on (D-070; RPM, TPM and RPD must be filled in first); a description for users per model (blank uses the default in `config/ai.php`); models listed in `config/ai.php` without a row show as "Not set up" with a Set up button (D-067); max output tokens is shown read-only because it is developer-configured; **Test Connection**. **Monitoring tab:** health, performance metrics, error history, cooldown history, hourly/daily/weekly usage | One section replaces the former AI Providers + Provider Monitoring pair. **\[Confirmed v0.2\]** At launch only the Gemini driver is available (C4). Secrets shown masked and never sent back to the browser |
| 8 Admin Activity Logs | Filter by admin, action type, target type, date; open an entry to see before/after values | Two tabs: Admin Activity (immutable, secrets redacted) and System Errors (G-2), kept as separate record types |
| 9 Settings | General: name, logo, favicon, description, Support Email, Social Links (optional; one URL per platform) \[Confirmed G-3\]. Registration: on/off. Credits: signup bonus (default 20), generation cost (default 1). Email: sender name, sender email address and **Send test email** (SMTP server settings are in `.env`, D-037). Maintenance: on/off, message | Credit changes affect future operations only. No token budgets or provider hard limits here. **\[Confirmed\]** |

### AI Providers → Monitoring tab

This tab shows only what the app measures itself from real generation attempts and admin tests; it does not show the provider's internal server load. **\[Confirmed\]**

- *Filters:* range (1 h, 24 h, 7 d, 30 d) and model.
- *Status cards per model:* observed status and since when, last success, last failure, cooldown end, active / max concurrency, requests this minute vs RPM limit, requests today vs RPD limit.
- *Charts:* requests per hour (24 h), per day (7 / 30 d) and per week, split completed / incomplete / failed / rate-limited; first-token latency median and P95; average and P95 total generation time.
- *Tables:* success and failure rates by error class (timeout, rate limit, server error, auth error, invalid response, empty output); **Error history** (time, model, class, HTTP status, short message, generation id); **Cooldown history** (start, end, reason, recovered by).

### Admin privacy boundary

Admins never see users' generated content or prompts, in any section or workflow. **\[Confirmed v0.4: G-9\]**

| Area | Admins may see | Admins never see |
| --- | --- | --- |
| User Detail → Content History | Generation id, content id, template name, tone name, language, status (Completed / Incomplete / Failed / Cancelled / Expired), created and updated times, token usage, error class | Prompt / title, generated text, edits |
| User Detail → Credit Transactions | Ledger amounts, types, dates, payment status | The prompt/title shown to users on generation rows: admins see "Generation #id" instead |
| Admin Dashboard, Monitoring | Counts, latency, token usage, error classes, generation ids | Any prompt or output text |
| Error history and error log | Error class, HTTP status, a provider error code, generation id | Prompts, outputs, or provider messages that echo them (messages are truncated and stripped of request/response bodies) |
| Admin Activity Logs | Admin actions with before/after values of admin-managed data (templates, tones, packages, settings, credits, suspensions) | User content (admins can't act on it, so it can't enter the log) |
| Support | Account status, balance, ledger and payment records, generation metadata | Content: if a user wants help with a text, they copy it to support themselves |

There is no "view as user" or impersonation feature, and an admin's own content is visible only in their own user area, like any user's. **\[Confirmed v0.4\]**

### Admin Activity Logs → System Errors tab

Application, authentication, payment, AI provider and generation errors are shown in their own tab, separate from the Admin Activity records of human admin actions. **\[Confirmed v0.5: G-2\]**

- *List:* grouped errors (one row per fingerprint) with level (Info, Warning, Error, Critical), category, short message, first seen, last seen, occurrence count, and whether an alert email was sent.
- *Filters:* level, category, date range, "Critical only".
- *Detail drawer:* redacted context (route, error class, HTTP status, generation id or payment id, provider error code). It never contains generated text, prompts, passwords, API keys, tokens or secrets (G-9, C7.5).
- *Actions:* read-only; no editing or deleting of error records in the UI.

## A8. Business model, credit rules and MVP scope

Revenue comes only from one-time credit packages paid through Stripe Checkout in USD; there are no subscriptions. **\[Confirmed\]**

| Rule | Value | Status |
| --- | --- | --- |
| Signup bonus | 20 credits, granted once, only after email is verified (or Google confirms it) | Confirmed; admin-configurable for future signups |
| Credit reserved before generation | 1 credit (the current generation cost), reserved atomically before the job is queued | Confirmed |
| **Completed** (usable output, normal finish) | Saved to Content History; reservation finalised: exactly the generation cost charged (default 1 credit) | Confirmed |
| **Incomplete** (Gemini stopped at the developer-set `maxOutputTokens`) | Partial text shown with a notice; not saved to history; reservation released: 0 credits; no automatic retry | Confirmed v0.3 (G-32) |
| **Failed** (API error, empty, malformed, blocked, interrupted, timeout) | Not saved; reservation released: 0 credits; no automatic retry | Confirmed |
| AI calls per generation request | **Exactly one Gemini API call** in MVP/v1: no backup model call, no quality evaluation call, no retry | Confirmed v0.3 (G-30) |
| Output length | The user chooses Short, Medium or Long; which ones a template offers and what they mean is set by developers (`config/output_lengths.php`). A target, not a hard limit. No admin setting | Confirmed v0.8 (D-071, replaces that part of G-32) |
| AI model | The user must choose one of the models the admin has switched on; never moved to another model afterwards | Confirmed v0.8 (D-069, D-070) |
| Edit, save, view, copy, TXT export | 0 credits | Confirmed |
| Deleting content | No refund; ledger row kept | Confirmed |
| Credit packages | One-time purchase; name, credits and USD price managed in Admin → Credit Packages | Confirmed |
| Payments | Stripe **Test Mode** for the portfolio project; Live Mode later through environment configuration only | Confirmed v0.3 (G-31) |
| Credit expiry | None assumed | \[Assumption\] |
| Currency | USD only | Confirmed |
| Stripe refund | Out of MVP scope: no refund workflow, no credit reversal, no refund ledger rows, no refund status sync. A refund issued manually in the Stripe Dashboard is outside the app and is not synchronised (B3.4) | Confirmed v0.6 (G-12) |

### Initial portfolio pricing

These three packages are seeded at install and stay fully editable by admins. **They are initial portfolio pricing for a training project, not validated commercial pricing.** **\[Confirmed v0.2\]**

| Package | Credits | Price (USD) | Price per credit (derived) |
| --- | --- | --- | --- |
| Starter | 50 | $4.99 | \~$0.100 |
| Standard | 150 | $9.99 | \~$0.067 |
| Business | 400 | $19.99 | \~$0.050 |

Before any real commercial launch, unit economics must be reviewed again: paid AI usage (a commercial launch would not rely on the free Gemini tier), Stripe fees (which take a larger share of small packages), hosting, taxes and refunds. \[Recommended\]

### In MVP scope

Two public pages, six user pages, nine admin sections (with the Contact Messages sub-page), email + Google auth, templates, system and custom tones, streaming generation with exactly one Gemini call per request and three outcomes (Completed, Incomplete, Failed), history with TipTap editing, copy and TXT export, credit ledger and reservations, Stripe Checkout and webhooks in Test Mode, suspension, audit logs, settings, maintenance mode, contact form, light/dark theme, responsive UI, basic SEO, and the training deployment on the $6 droplet.

### Out of scope for the MVP

| Not included | Why / note |
| --- | --- |
| PDF export | Removed in v0.2 **\[Confirmed\]** |
| Content sharing, public share links, shared-content viewer | Removed in v0.2; content stays private to its owner **\[Confirmed\]** |
| Content-quality validation, quality warnings, automatic quality retry, AI evaluation calls | Removed in v0.2 **\[Confirmed\]** |
| Backup / second Gemini model call, model fallback | Not in MVP/v1 (G-30); the architecture keeps room for it later (C10) **\[Confirmed v0.3\]** |
| Admin-configurable output length, or an exact word count typed by the user | Not in MVP; users choose Short, Medium or Long (D-071) **\[Confirmed v0.8: D-071\]** |
| Automatic retry after an Incomplete or Failed generation | User starts a new generation manually **\[Confirmed v0.3\]** |
| Groq, Cloudflare Workers AI or other providers | Each needs its own account; can be added later **\[Confirmed v0.2\]** |
| Stripe Live Mode and real payments | Test Mode only for the portfolio project; Live Mode is a future configuration change (C7.7) **\[Confirmed v0.3\]** |
| Production deployment and production infrastructure | Future plan; who deploys is undecided (C10) **\[Confirmed v0.3\]** |
| Monthly subscriptions | Confirmed out |
| User-created templates; per-template input forms | Confirmed out |
| Multiple output variations per request | Confirmed: exactly one output |
| Notification system (bell, list, table, routine emails) | Confirmed out; toasts only |
| Interface languages other than English | Confirmed |
| Content version history, recycle bin, restore | Confirmed out |
| Admin role levels | Confirmed: one Admin role |
| CMS for landing copy | Confirmed out |
| Redis, WebSockets, Docker, CI/CD, automatic backups | Confirmed constraints |
| Team workspaces, shared credits, API for customers | Not requested |
| Advanced SEO analytics | Confirmed not a priority |
| Tracking admin replies to contact messages | Confirmed: mailto only, no Replied status |
| Admin viewing, previewing or exporting users' content or prompts; impersonation / "view as user" | Not allowed anywhere (G-9) \[Confirmed v0.4\] |
| Two-factor authentication for ordinary users | Not required; 2FA is optional and for admins only (G-22 as revised by D-040) |
| Restoring Incomplete output after leaving the Generate page | Temporary UI state only (G-33.2) \[Confirmed v0.4\] |
| Refunds of any kind: user refund requests, admin refund controls, in-app refund processing, full or partial refunds, credit reversals, refund ledger entries, refund status sync from Stripe | Out of MVP scope (G-12, G-36); possible future version (P-10). Manual Stripe Dashboard refunds are not synchronised (B3.4) \[Confirmed v0.6\] |

## Part B — Functional Requirements and Workflows

## B1. Account workflows

### B1.1 Registration, login and email verification

A new email account can log in straight away but cannot generate or buy until the email is verified; the 20-credit bonus is granted at the moment of verification, exactly once. **\[Confirmed\]**

```mermaid
sequenceDiagram
  actor U as Visitor
  participant A as /auth (Fortify)
  participant DB as MySQL
  participant M as Mail (SMTP, queued)
  U->>A: Register (name, email, password)
  A->>A: Registration enabled? rate limit OK? validate
  A->>DB: create user (email_verified_at = null, balance 0)
  A->>M: queue verification email (signed link, 60 min)
  A-->>U: logged in → /dashboard with "Verify your email" banner
  U->>A: Click link /email/verify/{id}/{hash}
  A->>DB: BEGIN; lock user row, then wallet row
  A->>DB: if not verified → set email_verified_at
  A->>DB: if signup_bonus_granted_at is null → INSERT IGNORE bonus_email_hashes (HMAC of normalised email)
  alt hash row inserted (this email never had a bonus)
    A->>DB: ledger +bonus (unique signup_bonus:{user_id}); balance += bonus; set signup_bonus_granted_at
  else hash already present (this email already received a bonus)
    A->>DB: set signup_bonus_eligible = false; no credits
  end
  A->>DB: COMMIT (any error rolls back everything, hash included)
  A-->>U: /dashboard + toast "Email verified. 20 credits added" or "The signup bonus isn't available for this email address"
```

- *Atomic, idempotent bonus \[Technical decision v0.7\]:* one transaction locks the user row and then the wallet, checks `signup_bonus_granted_at`, inserts the email hash with `INSERT IGNORE` and reads the affected-row count, and only when the hash is new writes the ledger row (unique key `signup_bonus:{user_id}`) and sets `signup_bonus_granted_at`. Clicking the link twice, two tabs verifying at once, or a retried request cannot grant twice; any error rolls back the whole transaction, hash included, so a failed grant never blocks a later one.
- *Resend:* banner and Settings button, rate limited (1 per minute, 6 per hour) \[Starting value\]. Expired links show "Link expired" with a Resend button on `/auth?mode=verification-expired` (P2e, D-019).
- *Login:* Fortify login with per email+IP throttling (5 attempts per minute \[Starting value\]). Suspended users are rejected after the password check with the suspension message, so the message is never shown for wrong passwords. Each login, failed login and logout writes a `login_events` row (IP, user agent, method) for Account Activity.
- *Registration disabled, or maintenance mode on (G-20):* the Register mode and the `POST /register` route both refuse; Google sign-up for new accounts is refused too, while existing users can still log in. \[Recommended\]

* *One signup bonus per verified email* **\[Confirmed v0.7: F-Q1; replaces the deletion-time hash of G-13a\]:** a verified email address can receive the 20-credit signup bonus only once. When the bonus is granted, the normalised email (trimmed, lower-case) is hashed with `EMAIL_HASH_KEY` and stored in `bonus_email_hashes`; its unique key is checked in that same transaction, not at deletion. The rule therefore still holds after the user changes email, deletes the account and registers again with the original email (by email or Google). If the email already received a bonus, the account works normally with 0 credits and the dashboard shows "The signup bonus isn't available for this email address" after verification. This blocks reuse of the **same** email only; it does not stop a person registering with a different email address. No other data is linked or restored.

### B1.2 Google login

```mermaid
flowchart TD
  G[Continue with Google] --> CB[Callback with Google profile]
  CB --> F1{social_accounts has this google_id?}
  F1 -->|Yes| L1[Log in that user] --> SUS{Suspended?}
  SUS -->|Yes| X[Refuse with suspension message]
  SUS -->|No| OK[Dashboard / intended]
  F1 -->|No| F2{Any user with this email?}
  F2 -->|No| R{Registration enabled?}
  R -->|No| X2[Refuse: registration closed]
  R -->|Yes| C[Create user + social account; if Google email_verified → mark verified + grant bonus once] --> OK
  F2 -->|Yes| NL[Do NOT auto-link. Ask the user to log in with their password to connect Google] --> PW[Password login succeeds] --> LINK[Link google_id to this user] --> OK
```

- New Google users with a Google-verified email skip email verification and get the bonus through the same exactly-once transaction, unless that email has already received a bonus (F-Q1). **\[Confirmed\]**
- An existing account is linked only after the user proves ownership by logging in with its password in the same browser session. **\[Confirmed rule; flow Recommended, G-10\]** The waiting link has no time limit; it ends with the session or when used. **\[Confirmed v0.8: D-041\]**
- *Linking and unlinking* **\[Confirmed v0.8: D-041\]**: a user has **one Google account linked at a time**. A signed-in user can unlink it and connect a different Google account later (Connect needs password confirmation, then the normal Google OAuth round trip; a Google account already linked to another user is refused). Unlinking: a user with a password confirms the current password; a Google-only user first signs in with Google again (`prompt=login`, the same linked Google account, valid 5 minutes) and creates a password, which is hashed and saved in the same transaction as the unlink. If the password confirmation or creation fails, or the unlink fails, the Google link stays and no password is saved. After unlinking, the user signs in with email and password.
- Google-only accounts have no password, which affects password change and account deletion (G-4).

* *Admins signing in with Google* go through the 2FA challenge before any page is reachable when they have turned 2FA on. **\[Confirmed v0.8: D-040\]**

### B1.3 Profile, email change and password change

- *Name:* edit and save. *Email change:* user enters a new email; it must be unique among users and pending changes. A confirmation link goes to the **new** address; the old email stays active until the change is confirmed. Opening the link shows a confirmation page and changes nothing; the email is swapped only when the person presses **Confirm** (a separate POST, CSRF protected), so an email scanner that opens the link cannot confirm the change. The token is single use and is revalidated (expiry, account status, address still free) when Confirm is pressed. Resend and Cancel are available; links expire after 60 minutes \[Starting value\]. On success the email is swapped and a notice is sent to the old address \[Recommended\]. **\[Confirmed rules; confirmation page confirmed v0.8: D-044\]**
- *Password change (password users):* current password + new + confirm. On success, all other sessions are revoked. **\[Confirmed + Recommended\]**
- *Set a password (Google-only users):* **Set a password** in Settings, or Forgot Password on `/auth`, sends the standard reset email to the account email; the reset page sets the first local password. From then on the account has both sign-in methods and follows the password-user rules. **\[Confirmed v0.2\]**
- *Forgot password:* Fortify reset email; on reset, every session is revoked. If the account's email was not yet verified, a successful reset also marks it verified, because using the reset link proves control of the inbox; the signup bonus then follows the normal B1.1 transaction. **\[Technical decision v0.7: F-13\]**

### B1.4 Account deletion

Users with a local password confirm deletion with their current password; Google-only users confirm by signing in with Google again. **\[Confirmed v0.2\]**

```mermaid
flowchart TD
  S[Settings → Delete Account] --> M[Modal: shows the current credit balance and warns that all remaining credits are permanently lost, with no refund; type DELETE; a superadmin has no Delete Account option]
  M --> T{Account has a local password?}
  T -->|Yes| PW[Enter current password] --> V{Password correct?}
  V -->|No| E[Error, nothing deleted]
  T -->|No, Google-only| GR[Continue with Google: OAuth with prompt=login]
  GR --> GV{Google returns the same linked Google account within 5 minutes?}
  GV -->|No / cancelled| E
  V -->|Yes| MM{Maintenance mode?}
  GV -->|Yes| MM
  MM -->|Yes| E2[Blocked: read-only]
  MM -->|No| D[One transaction, locking user → wallet → generations in id order → reservations in id order]
  D --> D1[Release every open reservation; the active generation, if any and even if streaming, is removed]
  D1 --> D2[One forfeiture ledger row takes the remaining balance to 0]
  D2 --> D3[Delete content, custom tones, generations, chunks, email changes, social accounts, login events, 2FA secrets; tombstone the user row; keep ledger rows and payments]
  D3 --> C[COMMIT]
  C --> X[After commit: queue a job that expires each open Stripe Checkout Session, see B3.5]
  X --> SES[Delete all sessions] --> OUT[Logged out → / with toast]
  C -.-> W[Worker of a removed generation stops at its next chunk flush and saves nothing]
```

- *Google re-authentication \[Recommended details\]:* the app stores a short-lived "pending deletion" marker in the session, redirects to Google with `prompt=login` (forces a fresh sign-in), and on callback checks that the returned Google user id matches the linked `social_accounts` row and that the marker is under 5 minutes old. Only then does deletion run.
- *Remaining credits are forfeited* **\[Confirmed v0.7: F-Q3\]:** every remaining credit is permanently lost on deletion: signup bonus, purchased, admin-adjusted and any other credits. The confirmation modal shows the balance ("You have 37 credits") and states: "All your remaining credits, including purchased credits, will be permanently lost. Unused credits are not refunded." In the deletion transaction every open reservation is released and one `account_deletion_forfeit` ledger row debits the remaining balance to 0. No earlier ledger row is changed or deleted. This follows from the MVP's no-refund rule (B3.4).
- *Active generations, including ones already streaming* **\[Technical decision v0.7: F-04; v0.8: D-028\]:** the deletion transaction locks the user's generations in id order, then their reservations in the same order (so it can't deadlock with a finalise of either), releases every open reservation and removes the generations with the user's other generations. The worker checks its generation at every chunk flush (about every 250 ms) and about every 1 s while waiting for the first token (C5.1); finding it gone or no longer active, it closes the Gemini stream and writes nothing more. Its finalise transaction locks the generation row and commits nothing if the row is missing or not streaming, so no content is saved and no credit is charged. The one Gemini call already sent is never repeated; the provider may still count it against the free-tier quota.
- *Open Stripe Checkout* **\[Confirmed v0.7: F-Q2\]:** deletion is allowed. The tombstone is committed first, then each open Checkout Session is expired through the Stripe API; a payment that still completes is recorded as Paid, grants no credits and raises a Critical alert. Full rules in B3.5.
- *Deletion by an admin* (Users page, B5.4) runs the same `DeleteAccount` action and the same steps, without the user's own password or Google confirmation.
- *What is kept \[Recommended; legal retention periods are production decision P-7\]:* the `users` row becomes a tombstone (status `deleted`, name and email cleared, password removed, `deleted_at` set), so credit ledger rows, including the forfeiture row, and payments keep a valid foreign key for accounting. Stripe keeps its own payment records. Admin audit entries about the user stay, with the target shown as "Deleted user #id".
- *Irreversible:* no restore. A new registration with the same email creates a new account with no history. That new account does not receive the signup bonus if the email already received one (F-Q1).

**Signup-bonus email hash** **\[Confirmed v0.7: F-Q1; Technical details\]:**

- Stored in its own table `bonus_email_hashes` (email\_hash unique, created\_at) with **no user id, no name, no other column**, so it can't be joined back to an account, tombstone, content or profile. It is written when a bonus is granted (B1.1); account deletion writes nothing to it.
- The hash is HMAC-SHA256 of the normalised email with a dedicated secret (`EMAIL_HASH_KEY` in `.env`, separate from `APP_KEY`). A plain hash of an email is easy to reverse by guessing common addresses; the secret key prevents that if the database leaks. Changing the key would make existing hashes unmatchable, so it is never rotated without a re-hash plan.
- It is used for one purpose only: blocking a second signup bonus for the same email. The Privacy Policy must state that a one-way hash of the email of each account that received the signup bonus is kept for this purpose, including after the account is deleted (retention period: G-13b, future production).
- Admins can't see or search it.

## B2. Generation workflows

### B2.1 Complete AI content generation workflow

One click on Generate creates one generation record, reserves the current generation cost (default 1 credit), waits fairly for a slot, makes **exactly one Gemini API call**, streams everything Gemini sends, and ends in one of three outcomes: **Completed** (saved, the generation cost charged), **Incomplete** (shown, not saved, 0 credits) or **Failed** (0 credits). There is no quality evaluation, no backup call and no automatic retry. **\[Confirmed v0.3: G-30, G-32\]** The user can also cancel an active generation (step 10). A user may have only **one** generation active (queued, processing or streaming) at a time; another can start only after it has ended. **\[Confirmed v0.8: D-028, replaces D-022\]** Each generation has its own id, events, status, output and credit reservation. What the browser sees (connected, reconnecting, lost) never changes what the server does (C6). **\[Confirmed v0.8: D-021\]**

```mermaid
sequenceDiagram
  actor U as User browser
  participant W as Web (PHP-FPM web pool)
  participant S as SSE endpoint (sse pool)
  participant DB as MySQL
  participant Q as Queue worker (one of 2)
  participant G as Gemini API
  U->>W: POST /generations {template, prompt, tone, model, output length, language, client_request_id}
  W->>W: auth, verified, not suspended, not maintenance, rate limit (6/min), validate
  W->>DB: BEGIN; lock user, then wallet; user has no active generation? balance - reserved ≥ cost?
  W->>DB: insert generation (queued, snapshots, active_user_id = user) + reservation; reserved += cost; COMMIT
  W->>DB: dispatch ProcessGeneration job (database queue)
  W-->>U: 202 {generation_id, status: queued}
  loop while status is queued (every 2 s)
    U->>W: GET /generations/{id}/status
    W-->>U: {status: queued}; page shows the logo animation, no SSE open
  end
  Q->>DB: pick up job; fair order and capacity check (wait = release, not an attempt)
  Q->>DB: atomic claim: status queued → processing WHERE status = queued (1 row changed = owner); lease
  Q->>DB: set provider_call_started_at and COMMIT before any HTTP request
  Q->>G: the ONE streaming call (maxOutputTokens = developer config)
  U->>W: GET /generations/{id}/status → processing
  U->>S: open EventSource /generations/{id}/stream
  G-->>Q: text deltas ... final chunk with finishReason
  Q->>DB: first text: accept (processing → streaming WHERE status = processing); then append chunks under the row lock (batched, numbered); heartbeat; stop if cancelled
  S-->>U: event: chunk (every piece received)
  Note over U,S: If the browser connection drops, the worker is not affected. The page reconnects with ?last_event_id=n inside the 60 s deadline, or tracks the generation in the background (C6)
  Note over U,Q: The user may cancel while queued, processing or streaming (step 10). Before output the worker notices within about 1 s; after output at its next flush transaction. It aborts its Gemini stream and writes nothing more
  alt finishReason STOP and text not empty
    Q->>DB: BEGIN; lock generation (still streaming?); save content; finalise reservation (−cost ledger row); status completed; ended_at; active_user_id = NULL; COMMIT
    S-->>U: event: done {content_id, content_html}
  else finishReason MAX_TOKENS and text not empty
    Q->>DB: BEGIN; status incomplete; release reservation; ended_at; active_user_id = NULL; no content row; COMMIT
    S-->>U: event: incomplete {reason: max_tokens}
  else any technical failure
    Q->>DB: BEGIN; status failed; release reservation; ended_at; active_user_id = NULL; COMMIT
    S-->>U: event: error {code, message}
  end
  U->>S: close EventSource after a final event (no automatic reconnect)
  U->>W: POST /generations/{id}/acknowledge (outcome shown)
```

**Steps in words**

1. *Validate the request:* user logged in, verified, not suspended, not in maintenance; per-minute rate limit; prompt length; template active; tone is an active system tone or the user's own tone; language is `en` or `my`.
2. *Idempotency:* the browser sends a `client_request_id` (UUID per click). A repeated POST with the same id returns the existing generation instead of creating a second one.
3. *At most one active generation:* if the user already has a queued, processing or streaming generation, reject the request (HTTP 409 `generation_active`, with that generation's id) before any credit is touched, also while that generation's browser connection is lost. The check runs under the user → wallet lock and is backed by the unique `active_user_id` index (C2, C5), so two requests arriving at the same moment can never both be accepted. **\[Confirmed v0.8: D-028, replaces D-022's limit of two; mechanism Technical decision D-028\]**
4. *Reserve and enqueue:* atomically reserve the current generation cost (default 1 credit), then dispatch the job (B3.1, C3). **\[Confirmed\]**
5. *Model and length checks* **\[Confirmed v0.8: D-069 to D-071\]:** before any credit is reserved, the server refuses (422) a model that is off, can't run, is cooling down, has used its daily quota or doesn't support the language, and a length the template doesn't offer.
   *Snapshot:* the generation stores the template, tone, output length with its amount, language, cost, the chosen model, the model id and the `maxOutputTokens` value used, so later edits never change this request.
6. *Schedule and call:* the worker waits in fair order for a slot on the **Gemini model the user chose** (C5; D-069); re-deliveries while waiting are not generation attempts. It then claims the generation atomically and records that the call is about to be sent, and only then builds the prompt (C4.3) and makes the one streaming call (C5.1). A generation that is already claimed, or whose call has started, is never called again, whatever the queue delivers. **\[Confirmed v0.3; mechanism Technical decision v0.7\]**
7. *Stream:* every text delta Gemini sends is written as a chunk and relayed by SSE (C6), including the text of a response that later turns out Incomplete. While the generation is still queued, the page polls a small status endpoint and holds no SSE connection; it opens the stream when processing starts. **\[Confirmed v0.3; queued polling Technical decision v0.7\]**
8. *Classify the outcome* from the finish reason and technical checks (B2.2), then finish in one transaction: Completed → save content, finalise the reserved cost, `done`. Incomplete → release credit, `incomplete`. Failed → release credit, `error`. Every final transition (also cancel, expiry and the watchdog) sets `ended_at` and clears `active_user_id` in that same transaction. **\[Technical decision v0.8: D-025, D-028\]**
9. *Independent of the browser:* the worker never reads browser state. A closed tab, a dropped connection or a page refresh never cancels, fails or pauses the generation, and never moves its credit; the outcome above is reached and charged or released the same way whether anyone is watching or not. Only an explicit cancel request (step 10) stops it. **\[Confirmed v0.8: D-021, D-026, D-028\]**
10. *Cancel* **\[Confirmed v0.8: D-028, replaces D-027 Q4 "cancel only while queued"; mechanism Technical decision D-028\]:** `POST /generations/{id}/cancel` is accepted while the generation is active (`queued`, `processing` or `streaming`). The credit outcome is decided only on the server, never by the browser, from one fact: **has Laravel accepted at least one output chunk?**
    - *"Accepted"* means: the worker received the first non-empty text delta from Gemini and committed the **accept transaction**: `BEGIN; SELECT status, claim_token FROM generations WHERE id = ? FOR UPDATE;` and, only if it is `processing` with this run's claim token, `UPDATE generations SET status = 'streaming', first_token_at = now()` (the "first chunk" marker; the column keeps its `first_token_at` name) plus `INSERT` chunk seq 1; `COMMIT`. A delta that the worker has received but not committed this way, or that is still in flight from Gemini, is **not** accepted. So `queued` and `processing` mean "no output received by Laravel" and `streaming` means "output already received by Laravel". **\[Technical decision D-028 final\]**
    - *The cancel transaction* locks user → wallet → generation → reservation (C3), reads the status under the generation row lock and then:
        - `queued` or `processing` (**Case 1, no output accepted**): status `cancelled`; reservation released (exactly-once, B3.1); no ledger row; `accept_charge` is ignored. HTTP 200 `{status: cancelled, credit: released}`.
        - `streaming` with `accept_charge = true` (**Case 2, output accepted, user confirmed**): status `cancelled`; reservation finalised; one `generation_cancelled` ledger row (−cost, reference = the generation; B3.1, C3). HTTP 200 `{status: cancelled, credit: charged}`.
        - `streaming` without `accept_charge`: nothing changes; HTTP 409 `output_started`. The page shows the confirmation dialog and, on confirm, repeats the request with `accept_charge = true`. A user is never charged without having confirmed.
        - Already final: nothing changes; HTTP 409 `already_ended` with the final status, except that a repeated cancel of a generation that is already `cancelled` returns 200 with its recorded credit result, so retries are idempotent.
    - In both cancel cases the same transaction sets `ended_at`, clears `active_user_id`, sets `outcome_acknowledged_at` (the user made the choice, so no toast; a cancel caused by a suspension, B5.4, does the same) and appends the final `cancelled` stream event `{credit}` (C6). No `contents` row is ever written for a cancelled generation: its partial output is never saved to Content History.
    - *Race between cancel and the first chunk* **\[Confirmed v0.8: D-028 final: first-chunk acceptance wins; mechanism Technical decision D-028 final\]:** ~~cancellation wins the race and the credit is released~~ (the earlier "cancellation priority + refund" rule is **superseded**). The rules are:
        1. *Cancel processed before the first chunk was accepted* → cancelled, credit released, provider aborted (best-effort), every later delta discarded.
        2. *First-chunk acceptance and cancel simultaneous* → **the acceptance wins**: the generation is output-started, the cancel answers 409 `output_started`, and only a confirmed cancel (`accept_charge = true`) ends it, without refund.
        3. *First chunk accepted before the cancel* → the same: confirmation required; if confirmed, cancelled without refund.
    - *Linearization point:* the generation row lock decides the order. The accept transaction above and the cancel transaction both take `SELECT … FOR UPDATE` on the generation row; whichever is **granted that lock first** commits first, and the other then reads the committed status. The order of events is the order in which the generation row lock is granted, never a clock, and never the browser.
        - Accept granted first (it holds the lock, or it is already queued on it while the cancel is still taking its user and wallet locks): the cancel waits, then reads `streaming` → 409 `output_started` (or, with `accept_charge`, cancelled and charged).
        - Cancel granted first (the cancel already holds the generation row lock when the accept asks for it): the accept waits, then reads `cancelled`, writes nothing, discards the delta and aborts the stream. This is rule 1 (the cancel was processed first), not a tie.
        - *What "simultaneous ⇒ acceptance wins" means precisely:* every case in which the accept's lock request on the generation row is granted before the cancel's. Because the cancel locks user → wallet first and the generation row only third (C3), a cancel request that arrives while the accept is in progress, or in the short time it is still taking the user and wallet locks, always loses to the accept. *What cannot be guaranteed beyond lock ordering:* a cancel whose transaction has already been granted the generation row lock before the accept asks for it wins, even if the delta had reached the worker a moment earlier, because a delta that is not yet committed is not accepted output. No extra tie window or timestamp comparison is added; the lock order is the whole rule, and the outcome is always one of the three cases above, never a double credit move.
    - *Deadlock freedom:* the cancel follows user → wallet → generation → reservation. The worker's accept and its chunk flushes lock **only** the generation row (plus inserts into `generation_stream_chunks` for that generation) and never ask for another lock while holding it, and they never touch credit. The cancel's credit outcome is decided solely from the status it reads under the generation lock. The worker's finalise (Completed, Incomplete, Failed) changes credit and therefore takes the full order user → wallet → generation → reservation like the cancel. So no cycle is possible.
    - Provider tokens already spent, or still spent after the abort, are the website's cost, never the user's.
    - *Claim and expiry:* the worker's claim (`queued → processing`) and the Queue Wait Expiry (`queued → expired`) are conditional updates on the same row. A cancel that finds `processing` proceeds as Case 1, so a cancel no longer loses to the claim. Cancel versus expiry: whichever commits first wins and the other finds a final status. In every order the credit moves at most once.
    - *Stopping the work* (C5.1; database only, no Redis): a job that has not started finds `cancelled` and exits without calling Gemini. A worker that has claimed the generation re-checks the status before opening the HTTP request and, while waiting for Gemini's first chunk, reads the status about once per second. After chunks begin there is **no separate status query per chunk**: the cancel check is part of the accept transaction and of every chunk-flush transaction, which write only while the row is `streaming` with this run's claim token (conditional update under the row lock, affected-rows check). On `cancelled` it aborts that one HTTP stream, writes nothing more, deletes its lease and returns to the queue loop. No database lock is held while waiting on Gemini network I/O. **\[Confirmed v0.8: D-028 final\]** Only that generation's work stops; the shared worker process is never killed or restarted. Provider cancellation is best-effort: closing the HTTP stream does not guarantee that Gemini stops generating or counting tokens immediately.

```mermaid
flowchart TD
  C["POST cancel (accept_charge?)"] --> L["Lock user → wallet → generation → reservation"]
  L --> S{"Status under the row lock"}
  S -->|"queued or processing: no output accepted"| R["cancelled; credit released; no ledger row"]
  S -->|"streaming: output accepted"| F{"accept_charge = true?"}
  F -->|No| X["409 output_started: nothing changes; page shows the confirmation dialog"]
  F -->|Yes| CH["cancelled; credit charged: generation_cancelled ledger row"]
  S -->|"already final"| E["409 already_ended with the final status"]
  R --> END["ended_at, active_user_id = NULL, acknowledged, final cancelled event; COMMIT"]
  CH --> END
  END --> W["Worker sees cancelled (about 1 s, or next flush): aborts that HTTP stream, stores nothing more, takes the next job"]
```
11. *Queue Wait Expiry* **\[Confirmed v0.8: D-027 Q1, Q7\]:** a generation that no worker has claimed within **5 minutes** of `queued_at` becomes `expired` (C5). Its credit is released exactly once, it is never silently discarded (the status endpoint, the Output Box and the background notice report it), and the job exits without calling Gemini.

**Generation states** \[Recommended\]: `queued → processing → streaming → completed | incomplete | failed`, plus `cancelled` (user cancelled while active, step 10) and `expired` (queue wait expiry). `streaming` begins only with the accepted first output chunk (step 10). Only `queued`, `processing` and `streaming` are active. `incomplete` is its own final state, separate from `failed`, so the UI, ledger and monitoring can tell them apart. **\[Confirmed v0.3\]** `processing` starts at the atomic claim, and `provider_call_started_at` marks the point after which the call is never repeated; active generations of a deleted account are removed with the account (B1.4). **\[Technical decision v0.7\]** `cancelled` and `expired` stay as statuses. **\[Confirmed v0.8: D-027 Q1\]**

**Lifecycle names used in conversation and in the UI, mapped to stored statuses** **\[Technical decision v0.8: D-027\]** (the schema is not renamed):

| Lifecycle name | Stored `status` | Credit | UI label |
| --- | --- | --- | --- |
| Queued | `queued` (no worker has claimed it) | Reserved | "Waiting…"; Cancel releases the credit |
| Streaming, before output | `processing` (claimed, call marker, no output chunk accepted yet) | Reserved | "Generating…"; Cancel releases the credit |
| Streaming, output started | `streaming` (first output chunk accepted by Laravel) | Reserved | The text; Cancel asks for confirmation and charges (D-028) |
| Completed | `completed` | Charged once | "Saved to your Content History." |
| Incomplete | `incomplete` (only `MAX_TOKENS` with text) | Released once | Amber notice |
| Failed | `failed` | Released once | Failure alert |
| Cancelled | `cancelled` (from `queued`, `processing` or `streaming`, D-028) | Released once if no output was accepted; charged once if output was accepted and the user confirmed | "Generation cancelled…" (two texts, A6 U2) |
| Expired | `expired` (only from `queued`, Queue Wait Expiry) | Released once | "…waited too long in the queue…" |

**What is not a generation state** **\[Confirmed v0.8: D-021, D-025\]:**

- *Browser connection states* (Connected, Reconnecting, Connection Lost) exist only in the page (C6). They are never stored on the generation and never sent to the server.
- *Replay availability.* A generation's temporary stream events can be replayed until 10 minutes after `ended_at`; after that only their replay availability ends. The generation keeps its real final status (for example Completed, with its content still in Content History). There is no "expired" status for replay. The `expired` status above means only "waited too long in the queue" (C5). D-025's list "Completed, Failed, Incomplete" named the outcomes of a generation that ran; `cancelled` and `expired` remain the two outcomes of a generation that never ran. **\[Confirmed v0.8: D-025, D-027 Q1\]**

| | Queue Wait Expiry | Stream Replay Retention |
| --- | --- | --- |
| What it limits | How long a generation may stay `queued` without being claimed by a worker | How long the temporary stream events of an ended generation can be replayed |
| Duration | 5 minutes from `queued_at` | 10 minutes from `ended_at` |
| Result | Status becomes `expired`; credit released once; alert in the Output Box or a notice toast | Nothing changes on the generation; the events stop being replayable and are purged |
| Is it a status? | Yes (`expired`) | No |
| User-facing text | "…waited too long in the queue…" | None |

### B2.2 Outcome classification and technical checks

The outcome is decided only by technical facts: the provider's finish reason, whether text arrived, and whether the stream was well-formed. Nothing judges tone, template adherence, language or writing quality. **\[Confirmed\]**

| Situation | Detected by \[Recommended\] | Outcome | Credit | Saved to history? | User sees |
| --- | --- | --- | --- | --- | --- |
| Normal finish | Gemini `finishReason = STOP` and non-empty text | **Completed** | Charged (1) | Yes | Editor with Save, Copy, Export TXT |
| Output token limit reached | `finishReason = MAX_TOKENS` and non-empty text | **Incomplete** | Released (0) | No | Partial text + "cut off at maximum length" notice; Copy and New generation only; cleared on leaving the page (G-33.1, G-33.2) |
| Token limit reached with no visible text | `MAX_TOKENS` and empty text | Failed | Released | No | Error toast |
| Provider / API error before output | HTTP error, auth error, 429, network error, first-token timeout | Failed (code by cause: `provider_busy`, `rate_limited`, `daily_quota`, `timeout`, `unreachable`, `provider_error`, `model_unavailable`, `request_rejected`, `too_large`) | Released | No | The reason for the code (D-072) |
| Empty or missing output | Stream ends with no text | Failed (`empty_output`) | Released | No | "The AI model returned no text. …" |
| Blocked by provider safety or policy | `finishReason` such as `SAFETY`, `RECITATION`, `BLOCKLIST`, `PROHIBITED_CONTENT`, `SPII`, or a prompt block reason | Failed (code `blocked`) | Released | No | "This request couldn't be completed. No credit was used." |
| Malformed response | Unparseable stream, missing or unknown finish reason (e.g. `OTHER`) | Failed (`malformed`) | Released | No | "The AI model sent an answer we couldn't use. …" |
| Provider stream interrupted after text started | Laravel ↔ Gemini connection drop, stream-idle timeout, total timeout | Failed (`interrupted`) | Released | No | Streamed text stays visible in the current view under "The AI service stopped before the text was finished. …"; not saved, not restored after a refresh (D-025) |
| Browser ↔ server connection lost | The page's status checks or stream fail | **Not an outcome**: the generation continues and ends in one of the rows above; Cancel is disabled meanwhile | Unchanged by the browser | Only if it later completes | "Reconnecting…", then Connection Lost after 60 s (A6 U2, C6) |
| User cancels before Laravel accepted any output (D-028) | Cancel transaction finds `queued` or `processing` (B2.1 step 10) | **Cancelled** | Released (0) | No | "Generation cancelled. No credit was used." |
| User confirms a cancel after output was accepted (D-028) | Cancel with `accept_charge` finds `streaming` | **Cancelled** | Charged (1) | No | Partial text stays in the current view under the cancelled-after-output message; not saved, not restored after a refresh |

- The exact finish-reason values are mapped inside `GeminiDriver` into the app's own `completed / max_tokens / blocked / error` values, so the rest of the app doesn't depend on Gemini's names. The list above must be checked against the current Gemini API docs during implementation. \[Recommended\]
- D-025 describes Incomplete as "the token limit or another normal but incomplete response". Only `MAX_TOKENS` with text is mapped to Incomplete in this HLD; if the Phase 6 check of the Gemini docs finds another finish reason that means a normal but cut-off answer, its mapping is agreed with the owner then, not assumed. **\[Confirmed v0.8: D-027, kept as documented; to verify in Phase 6\]**
- There is **no server-side character cap** and the app never truncates text itself: the only length limit is Gemini's `maxOutputTokens`. **\[Confirmed v0.3\]**
- Some Gemini models count internal "thinking" tokens against the output budget. The developer sets the model's thinking configuration and `maxOutputTokens` together so normal articles finish with `STOP` (C4.2). \[Recommended\]

### B2.3 Model use in MVP/v1: one call, no fallback

In MVP/v1 each generation request uses the one Gemini model the user chose (D-069) and makes exactly one API call. If that call fails or ends Incomplete, the request ends there and the credit is released; the user can start a new generation. **\[Confirmed v0.3: G-30\]**

```mermaid
flowchart TD
  START[Job has a generation to run] --> M{Active Gemini model eligible? enabled, not Disabled, not Cooling Down, slot free, within RPM / TPM / RPD}
  M -->|No| WAIT[Stay queued, fair order] --> EXP{Queue wait expiry reached?}
  EXP -->|No| M
  EXP -->|Yes| XP[Expired: release credit; the status endpoint reports it]
  M -->|Yes| CALL[Acquire slot; make the ONE streaming call]
  CALL --> R{Finish}
  R -->|STOP + text| OK[Completed: save, charge 1]
  R -->|MAX_TOKENS + text| INC[Incomplete: show partial, release credit]
  R -->|Error / empty / blocked / malformed / interrupted| FAIL[Failed: release credit]
  INC --> END[End. No automatic retry]
  FAIL --> END
```

- A rate-limited or cooling-down model is **waited for** in the queue (no call is spent), within the queue wait expiry. Once the one call has been sent, any failure ends the request. \[Recommended\]
- With one provider and one call, a Gemini outage, revoked key or exhausted quota makes generations fail or expire without charge until it recovers. Real resilience (backup model calls or a second provider) is a future option (C10), not MVP behaviour. **\[Confirmed v0.3\]**
- **Why the design still keeps a model list:** `ai_provider_models`, health per model and the scheduler's selection step stay in place so a later version can enable backup calls by configuration plus a small code change, without redesign. In MVP/v1 a setting fixes the number of model calls per request at 1. Several models can be active at once, but only for the user to choose from (D-070). \[Recommended\]
- *The user chooses the model and sees its real id* on the generate forms **\[Confirmed v0.8: D-069, replaces "the user never sees which model was used"\]**. Admins see the model used in User Detail and AI Providers → Monitoring.

## B3. Credit and payment workflows

### B3.1 Credit reservation and deduction

A reservation holds a credit without spending it; the ledger only records credits that actually move. That way an Incomplete or Failed generation leaves no ledger trace, and a Completed one leaves exactly one −1 row. **\[Recommended design for the confirmed lifecycle\]**

```mermaid
stateDiagram-v2
  [*] --> Reserved: request accepted, wallet locked, available ≥ cost
  Reserved --> Finalized: Completed (usable output, STOP) saved → ledger −cost, balance −cost, reserved −cost
  Reserved --> Released: Incomplete (MAX_TOKENS) → reserved −cost, no ledger row
  Reserved --> Released: Failed (error, empty, blocked, malformed, interrupted) → reserved −cost
  Reserved --> Released: cancelled before any output was accepted / queue expiry / watchdog / account deletion → reserved −cost
  Reserved --> Finalized: cancelled after output was accepted, user confirmed → ledger generation_cancelled −cost, balance −cost, reserved −cost
  Finalized --> [*]
  Released --> [*]
```

Only a **Completed** generation, or a generation the user cancelled after output had been accepted and confirmed the charge, creates a ledger row (−1; type `generation` or `generation_cancelled`, D-028). Incomplete and Failed generations release the reservation and leave no ledger trace, so the user's history shows no charge for them. **\[Confirmed v0.3\]**

- *Available credits* = `balance − reserved`. Both columns live on one wallet row per user.
- *Atomic reserve:* inside one transaction: `SELECT … FOR UPDATE` on the user row and then the wallet row, check that the user has no active generation (C5, D-028) and `available ≥ cost`, insert the generation and the reservation, increase `reserved`, commit. Two simultaneous requests for a user with one credit queue on the row lock; the second sees `available = 0` and is rejected. **\[Confirmed requirement\]**
- *One reservation per generation* **\[Confirmed v0.8: D-026; D-028\]:** with one active generation per user the wallet holds at most one open generation reservation. Each generation's reservation is finalised or released on its own outcome only: Completed → charged; Failed → released; Incomplete → released; Expired → released; Cancelled → released if no output had been accepted, charged if output had been accepted and the user confirmed (B2.1 step 10). A generation that completes in the background, while the browser is disconnected or the user is on another page, is charged exactly like any other Completed generation.
- *Browser state never moves credits* **\[Confirmed v0.8: D-021, D-026\]:** a lost browser connection, Connection Lost, a closed tab or a refresh releases nothing and charges nothing. Only the server outcome does.
- *Exactly-once finalise/release:* the reservation row has a status; finalise and release run `UPDATE … WHERE id = ? AND status = 'reserved'` inside the wallet lock and only continue if exactly one row changed. A duplicate job run, a retry or a watchdog cannot finalise twice or release after finalising. Cancel, Queue Wait Expiry, the worker's claim, the first-chunk accept and every finalise read or change the generation status under its row lock with a conditional update, so exactly one final status wins and the generation's reservation is finalised or released exactly once (B2.1 steps 10–11). **\[Confirmed v0.8: D-027 Q1, D-028\]**
- *One ledger row per generation:* unique key on `(reference_type, reference_id)` for generation debits, so the database itself refuses a second deduction.
- *Not dependent on concurrency limits:* the wallet lock protects credits whatever the active-generation limit is (1 in v0.7, 2 in the v0.8 draft, 1 again since D-028). **\[Confirmed\]**

### B3.2 Credit purchase with Stripe Checkout

Credits are added only after Stripe confirms the payment, by a verified webhook or by the reconciliation job (B3.3 D, D-063), never by the browser returning to the success page. The portfolio project runs in **Stripe Test Mode**; the same code runs in Live Mode when the environment configuration changes (C7.7). **\[Confirmed v0.3: G-31\]**

```mermaid
sequenceDiagram
  actor U as User
  participant W as App
  participant DB as MySQL
  participant S as Stripe
  U->>W: POST /billing/checkout {package_id, purchase_request_id}
  W->>W: verified? not suspended? not maintenance? package active?
  W->>DB: insert payment (pending; snapshot package name, credits, price_cents) unless (user, purchase_request_id) exists → then reuse it (B3.3)
  W->>S: create Checkout Session (price_data from snapshot, USD, metadata payment_id, idempotency key)
  W->>DB: store session id
  W-->>U: redirect to Stripe Checkout
  U->>S: pays
  S-->>U: redirect /billing?checkout=success
  U->>W: page shows "Confirming payment…" and polls payment status
  S->>W: webhook checkout.session.completed (signed)
  W->>W: verify signature; store event id (unique)
  W->>DB: BEGIN; lock payment + wallet; if pending and payment_status = paid → paid, ledger +credits, balance += credits; COMMIT
  W-->>S: 200
  U->>W: poll sees Paid → toast "50 credits added"
```

- *Price source:* the server reads the package from the database; the browser only sends `package_id`. Payment amount and credits are snapshot on the payment row. **\[Confirmed: never trust client amounts\]**
- *Mode:* `STRIPE_MODE=test` with test keys and the test webhook secret for this project. The app reads mode, keys and secret from configuration only; there is no mode switch in the admin UI and no mode-specific code path. **\[Confirmed v0.3\]**
- *Mode check on every webhook:* after signature verification, the event's `livemode` flag must match the configured mode; a mismatched event is logged as a Warning and ignored (200 response, no credits). Each payment row and webhook event row stores `livemode`, so test and live records never mix. **\[Recommended\]**
- *Webhook events handled \[Recommended\]:* `checkout.session.completed` (paid), `checkout.session.async_payment_succeeded` / `_failed`, `checkout.session.expired` (mark Failed, no credits), and nothing else: the app does not subscribe to or process any refund events (G-12, B3.4).
- *Duplicates:* a `stripe_webhook_events` table with a unique Stripe event id, plus the payment's own status check, so a replayed event never adds credits twice. Identical in Test and Live Mode. **\[Confirmed\]**
- *Success redirect:* `/billing?checkout=success` only shows "Confirming payment…" and polls the payment status; it never adds credits. If confirmation takes more than a few minutes, it explains that credits appear as soon as Stripe confirms the payment. **\[Confirmed v0.3\]**
- *Cancel:* `/billing?checkout=cancel` shows an info toast. The payment stays Pending until Stripe reports the session expired; sessions are created with `expires_at` = 30 minutes, Stripe's minimum \[Starting value\], and are then marked Failed with no credits (B3.3 D).
- *Emails:* a payment receipt email is sent after Paid. **\[Confirmed: payment emails required\]**
- *Webhooks keep working during maintenance mode*, so payments made just before it are not lost.
- *Test-mode notice:* while `STRIPE_MODE=test`, the Billing page and Pricing section show a small "Demo payments: use Stripe test cards, no real money is charged" note \[Recommended\]. It disappears automatically in Live Mode.

### B3.3 Duplicate payment prevention

One intended purchase creates at most one Checkout Session and one payment record, and one successful payment grants its credits exactly once, however many clicks, retries or webhook deliveries happen. A user can still deliberately buy the same package again as a separate purchase. **\[Confirmed v0.6; Recommended mechanism\]**

```mermaid
flowchart TD
  C[User clicks Buy] --> D[Button disabled + spinner; purchase_request_id generated for this purchase attempt]
  D --> P[POST /billing/checkout package_id + purchase_request_id]
  P --> T{Payment with this user + purchase_request_id exists?}
  T -->|No| N[Insert pending payment, unique key user_id + purchase_request_id]
  N --> S[Create Stripe Checkout Session: idempotency key checkout:payment_id:purchase_request_id, expires_at 30 min]
  T -->|Yes, session still open| R[Return the same Checkout URL]
  T -->|Yes, already Paid| AP[Show: this purchase is already complete]
  T -->|Yes, expired or failed| EX[Ask the user to start a new purchase: new purchase_request_id]
  S --> RED[Redirect to Stripe]
  R --> RED
  RED --> PAY[User pays on Stripe]
  PAY --> WH[Webhook: signature + livemode verified]
  WH --> TX[One DB transaction: insert event id unique; lock user, then wallet, then payment]
  TX --> DEL{User deleted?}
  DEL -->|Yes| PD[Mark Paid, grant nothing, Critical alert: B3.5]
  DEL -->|No| CHK{Payment Pending and session, amount, currency match?}
  CHK -->|Yes| GR[Mark Paid; insert purchase ledger row unique per payment; add credits]
  CHK -->|No| NO[Grant nothing: duplicate ignored, mismatch logged as Critical]
  GR --> ONCE[Credits granted exactly once]
  REC[Reconciliation every 10 min: Pending past session expiry] -.->|Stripe says expired| FL[Mark Failed, no credits]
  REC -.->|Stripe says paid| AL[Same checks and locks as the webhook: mark Paid, grant once; Critical alert to fix the webhook]
```

**A. Duplicate checkout prevention**

- *In the browser:* the Buy / Continue to payment button is disabled with a spinner from the first click until the redirect or an error. **\[Confirmed requirement\]**
- *Purchase request id:* when the user starts a purchase, the page creates a `purchase_request_id` (UUID) for that attempt. A double click, a repeated submit or an automatic network retry of the same attempt sends the **same** id; a deliberate new purchase (after returning from Stripe, cancelling, or reloading) gets a **new** id.
- *On the server:* `payments` has a unique key on `(user_id, purchase_request_id)`. The first request inserts the pending payment; concurrent or repeated requests hit the unique key and reuse that row instead of creating another. If its Checkout Session is still open, the same Checkout URL is returned.
- *Stripe idempotency:* the Checkout Session is created with the idempotency key `checkout:{payment_id}:{purchase_request_id}`, so a retried API call after a timeout returns the same session rather than a second one, and a rebuilt database that reuses payment ids never reuses a key (D-062).
- *Rate limit:* 5 checkout requests per minute per user \[Starting value\], as a backstop.
- *Intentional repeat purchases* are separate payments with their own ids and sessions, and each is credited on its own.

**B. Webhook idempotency**

- *Signature and mode:* every request is verified with the webhook signing secret, and the event's `livemode` must match `STRIPE_MODE`; otherwise it is rejected or ignored, and nothing is changed. **\[Confirmed\]**
- *One transaction per event:* the handler inserts the Stripe event id into `stripe_webhook_events` (unique key) **in the same transaction** that grants credits. A second delivery of the same event, even arriving at the same time, hits the unique key, waits for the first transaction, and then does nothing. If the first transaction fails, it rolls back completely and Stripe's retry can process it cleanly.
- *Different events, same payment:* `checkout.session.completed` and `checkout.session.async_payment_succeeded` can both refer to one payment. The user, wallet and payment rows are locked in that order (`SELECT … FOR UPDATE`, the lock order of C3), the payment is credited only if it is still Pending, and the purchase ledger row has a unique key per payment, so the database itself refuses a second grant.
- *Unrelated events* are acknowledged with 200 and ignored.

**C. Credit grant protection**

- Only `CreditLedger::creditForPurchase()` can grant purchased credits. It is called from one shared settlement step, used by the verified webhook and by the reconciliation job (part D). **\[Confirmed; amended D-063\]**
- The success redirect (`/billing?checkout=success`) only reads and displays the payment status; it never grants credits. **\[Confirmed\]**
- The webhook finds the payment by the `payment_id` in the session metadata (reconciliation already holds the payment and reads its session from the Stripe API). Both check that the session id, amount, currency and `payment_status = paid` match the stored snapshot. A mismatch grants nothing and logs a Critical error.
- Pending, failed, expired or duplicate events never grant credits; a failed payment is marked Failed and stays at 0 credits. **\[Confirmed\]**

**D. Delayed or missing webhooks** **\[Technical decision v0.7: F-06; amended 15 Dec 2026: D-063\]**

- *Known expiry:* every Checkout Session is created with `expires_at` = 30 minutes \[Starting value; Stripe's minimum\], so an abandoned checkout ends on a known schedule.
- *Late webhooks:* Stripe retries failed deliveries automatically (for up to three days in Live Mode, fewer times in Test Mode). Until a verified webhook arrives or the reconciliation job confirms the payment with Stripe, the payment stays Pending and grants nothing.
- *Reconciliation job* (`payments:reconcile`, every 10 minutes \[Starting value\]): for each Pending payment whose session expiry has passed by 5 minutes, it fetches the Checkout Session from Stripe, outside any database lock. If Stripe reports `expired`, which is final because an expired session can never be paid, the payment is marked Failed with no credits. If Stripe reports it paid, the job settles the payment exactly as the webhook would (the checks of part C, the lock order of C3, only while Pending): it is marked **Paid**, the credits are granted once, and a Critical alert asks the operator to fix the webhook. If the paid session does not match the purchase, nothing is granted: the payment stays Pending, is marked `stripe_paid_detected_at`, and one Critical alert asks the operator to look into it. A session still open past its expiry is expired through the API and checked again on the next run. An API error leaves the payment untouched until the next run.
- *Never twice:* a webhook that arrives after the reconciliation finds the payment already Paid and adds nothing, and the unique ledger key refuses a second grant (G-31, D-063). Reconciliation does not read or act on refunds (B3.4).
- *Limitation:* if webhook delivery is broken (wrong secret after a key change, endpoint down for longer than Stripe retries), a paying user waits for the reconciliation job, at most about 47 minutes after starting the checkout with the starting values. The alert tells the operator to fix the webhook.

### B3.4 Refunds: not supported in the MVP

The MVP has no refund workflow of any kind. **\[Confirmed v0.6: G-12, G-36\]**

- **Not in the MVP:** user refund requests, admin refund management or controls, in-app refund processing, full or partial refunds, automatic credit deductions or reversals, refund ledger transactions, partial-refund calculations, and refund status sync.
- **No hidden refund handling:** the webhook handles only the checkout events in B3.2 and ignores everything else, so no refund logic runs through webhooks or background jobs.
- **Accepted MVP limitation (manual Stripe refunds):** if someone issues a refund directly in the Stripe Dashboard, that happens outside the app and the app does not synchronise it. The user's credits stay unchanged, the payment stays recorded as Paid, and Dashboard revenue keeps counting the payment, so it can be higher than actual net revenue after such an external refund. This is an accepted limitation of the MVP, **not** a supported refund workflow. **\[Confirmed v0.6\]**
- **Guidance for the portfolio project:** avoid manual refunds (Stripe Test Mode payments carry no real money anyway). The app provides no refund-processing or refund-reconciliation mechanism of any kind. The separate Admin Adjustment feature (B5.3) remains for legitimate administrative credit additions and deductions, with mandatory reasons and audit logging; it is not part of any refund process.
- **Future:** a refund workflow, including partial refunds and credit reversal, is a possible later version (P-10).

### B3.5 Account deletion with an open checkout

Users may permanently delete their account while a Stripe Checkout Session is open or a payment is Pending. A deleted account never receives credits, and cancelling a session is never taken as proof that it was not paid. **\[Confirmed v0.7: F-Q2; mechanism Technical decision v0.7\]**

1. *Tombstone first:* the deletion transaction (B1.4) commits the tombstone (status `deleted`). From that moment every credit grant for the user is refused, because the grant transaction locks the user row and checks its status.
2. *Then cancel:* after the commit, a queued job asks Stripe to expire each of the user's open Checkout Sessions, outside any database lock, retrying up to 3 times on network errors \[Starting value\].
3. *Stripe's state decides, not the cancel call:* if the expire call succeeds, the payment stays Pending until Stripe's `checkout.session.expired` webhook, or reconciliation seeing `expired`, marks it Failed. If Stripe refuses because the session is already complete, the payment is paid and is handled by the webhook path below.
4. *Payment completes for a deleted account:* after the normal signature, `livemode`, session, amount and currency checks, one transaction inserts the event id, locks user → wallet → payment, finds the user deleted, marks the payment **Paid** (the money was received), sets `credit_outcome = not_granted_account_deleted`, writes no ledger row and adds no credits. A Critical error "Payment received for a deleted account" records the payment id and Stripe session id, with no personal data. Any refund is made by hand in the Stripe Dashboard: the accepted manual-refund limitation of B3.4, not an app workflow. No receipt email is sent, because the tombstone has no email address.
5. *Payment and deletion at the same moment:* both transactions lock the user row first, so they run one after the other. If the webhook commits first, the credits are granted and the deletion then forfeits them with the rest of the balance (F-Q3). If the deletion commits first, the webhook grants nothing (step 4). Either way the deleted account ends with no credits and the payment record is correct.
6. *Delayed, duplicate or concurrent webhooks:* the event-id unique key and the Pending-only rule (B3.3) still apply; a second event for the same payment finds it already Paid and does nothing.

Reporting: a payment from step 4 counts in Total Revenue, because it was received, and adds nothing to Credits Purchased, because no credits were granted (G-15, G-38).

## B4. Content history, editing and export

Only Completed generations become history items; Incomplete and Failed ones never do, and each item is owned by one user and checked on every request. **\[Confirmed\]**

### B4.1 Saving and listing

- *Saved automatically* only when a generation is Completed (never for Incomplete or Failed ones): template snapshot (name, icon, category), original prompt (also the title), tone snapshot (name, type), language, content as sanitised HTML and as plain text, created and updated timestamps. **\[Confirmed fields\]**
- *Search:* case-insensitive match on prompt and plain-text content, always within `user_id = current user`. For the MVP a scoped `LIKE` search is enough because one user's history is small; MySQL FULLTEXT with the `ngram` parser is the upgrade path. The default FULLTEXT parser splits words on spaces, and Burmese is usually written without spaces, so it would not find Burmese words reliably. \[Recommended\]
- *Filters:* template (by template id, with snapshot names for deleted templates), tone, date range; combinable with search; paginated server-side. **\[Confirmed\]**
- *Privacy:* content is private to its owner. There are no share links, public URLs or shared viewers; a `ContentPolicy` checks ownership on every read, edit, export and delete, and a non-owner gets 404 (not 403), so ids reveal nothing. Admins have no access to other users' content or prompts from any admin screen (G-9). **\[Confirmed v0.2\]**

### B4.2 Editing

```mermaid
flowchart LR
  O[Open /content/id] --> E[Edit in TipTap]
  E --> S[Save]
  S --> M{Maintenance on and user is not an admin?}
  M -->|Yes| X[Blocked: read-only toast]
  M -->|No| SAN[Server sanitises HTML to the allowed tags]
  SAN --> UPD[Update the same row: content_html, content_text, updated_at]
  UPD --> T[Success toast, 0 credits]
```

- In-place update, no versions, no extra history rows. The same rule applies to edits made on the Generate page after a generation completes: nothing is auto-saved after the initial save, Save updates the record, and unsaved edits are discarded on leaving (G-28). **\[Confirmed\]**
- Allowed HTML after sanitising: `p, br, strong, em, u, s, h1, h2, h3, ul, ol, li, blockquote, pre, code, hr, a[href]` and text-align styles (D-049); links forced to `rel="noopener noreferrer" target="_blank"`, only `http(s)` and `mailto` URLs. \[Recommended\]
- Unsaved changes trigger a "Leave without saving?" prompt.

### B4.3 Copy, TXT export and delete

- *Copy:* writes both `text/html` and `text/plain` to the clipboard (`ClipboardItem`), falling back to plain text where the browser only supports text. **\[Confirmed\]**
- *Export TXT:* the only export format. Generated on demand: the server converts the stored HTML to plain text (headings and list markers kept), returns it as a UTF-8 download (`Content-Disposition: attachment`), and stores nothing on the server or in cloud storage. File name: a slug of the prompt + date. **\[Confirmed\]**
- *Removed in v0.2:* PDF download and content sharing. **\[Confirmed\]**
- *Delete:* modal names the prompt; Cancel does nothing; Delete removes the content row permanently, clears the prompt stored on the matching generation record (generations never hold the output) and deletes any of that generation's temporary stream events still inside the 10-minute replay window, so the deleted text can't be replayed. The −1 ledger row stays and now shows "Content deleted". No refund. **\[Confirmed; stream-event part Technical decision v0.8\]**
- Copy, export and edit never cost credits. **\[Confirmed\]**

## B5. Admin and supporting workflows

### B5.1 Template management

- Create or edit in the template form → server validates (name unique within category, category exists, prompt not empty, ≤ 20,000 chars \[Starting value\]) → save → audit log with before/after (the system prompt diff included) → clear the `landing:catalog` and `generate:catalog` caches.
- Activate/deactivate takes effect for new requests immediately. A generation already queued keeps its snapshot and finishes normally. \[Recommended\]
- Delete: confirmation modal; history items keep their snapshot names. Category delete is allowed only when the category has no templates. \[Recommended\]
- Sort order: drag-and-drop list that saves the new order in one request.

### B5.2 Tone management

- *System tones (admin):* CRUD with Name (required), Description, Style Instructions (required), Sample Content (optional), Active, Sort Order \[Confirmed G-11\]; changes audited and the tone cache cleared. Inactive system tones disappear from the tone picker; existing content keeps the tone name snapshot.
- *Custom tones (user):* create up to 20 (counted in a locked check so two tabs can't both create the 20th), edit, delete. Tones are global to the account, not tied to a template. **\[Confirmed\]**

### B5.3 Admin user management and credit adjustments

```mermaid
sequenceDiagram
  actor A as Admin
  participant W as App
  participant DB as MySQL
  A->>W: Adjust credits {user, +/-amount, reason}
  W->>W: reason required; amount ≠ 0; deduction ≤ available?
  W->>DB: BEGIN; lock wallet; prev = balance; balance += amount
  W->>DB: insert ledger row (admin_adjustment, admin_id, reason, prev, new)
  W->>DB: insert admin_activity_log (actor, target, amount, reason, prev, new)
  W->>DB: COMMIT
  W-->>A: toast + refreshed Overview
```

- A deduction cannot take *available* credits below zero. \[Recommended\]
- Ledger type is Admin Adjustment with a sub-label Compensation (+) or Correction (−). **\[Confirmed examples\]**
- Admin-deleting a user runs the same deletion pipeline as self-deletion (B1.4), with a mandatory reason recorded in the audit log.

### B5.4 User suspension

```mermaid
flowchart TD
  S[Admin: Suspend] --> R[Choose 1 day / 7 days / 30 days / custom date / permanent + reason]
  R --> TX[Transaction: create user_suspensions row, set users.suspended_until or permanent flag, audit log]
  TX --> AJ{Active generation?}
  AJ -->|Queued, not yet claimed| C[Cancel as in B2.1 step 10: release credit once, acknowledged]
  AJ -->|Processing or streaming| F[Let it finish, recommended; result saved]
  AJ -->|None| SES
  C --> SES[Delete all the user's sessions]
  F --> SES
  SES --> DONE[User is logged out on next request; login refused with message]
  EXP[Temporary end date passes] --> AUTO[Middleware and login treat the user as active again; scheduled task writes 'expired' to history]
  UN[Admin: Unsuspend early + reason] --> END2[Close suspension row, clear fields, audit log]
```

- Suspended users keep credits and content. **\[Confirmed\]** Pending Stripe payments still complete through the webhook, so money is never lost.
- Expiry is evaluated on each request (`suspended_until < now()` means not suspended), so it needs no exact-time job. A scheduled task every minute closes expired rows for the Account Activity history. \[Recommended\]

* *Superadmin protection* **\[Confirmed v0.8: D-039\]**: no UI and no command suspends, deletes or demotes a superadmin, and a superadmin cannot delete their own account (G-21, G-23 as revised by D-039). The Users page hides Suspend and Delete on superadmin rows and the server refuses them. The earlier last-active-admin safeguard, its row locking and the commands `app:suspend-admin`, `app:delete-admin` and `app:demote-admin` are removed. Losing access (a lost 2FA device) is handled only by `app:reset-admin-2fa`.

### B5.5 AI provider monitoring

```mermaid
flowchart LR
  REQ[Real generation call to a Gemini model] --> OBS[Record attempt: model, first-token ms, total ms, outcome, error class, HTTP status, tokens]
  OBS --> HS[Update model health state: counters, status, cooldown]
  HS --> ROLL[Scheduled job every 5 min: hourly, daily, weekly rollups]
  OBS --> MON[AI Providers → Monitoring tab reads attempts + rollups]
  ROLL --> MON
  HS --> DASH[Dashboard tiles + AI Providers → Overview read health every 15 s]
  TEST[Admin clicks Test Connection] --> TC[One tiny real request] --> TR[Show result; stored as a test attempt, kept out of user metrics]
```

### B5.6 Contact form

Guest or user submits → validate, honeypot, minimum fill time, rate limit → store as **New** → success toast. The Dashboard's Recent Contact Messages widget shows it; the admin opens it there or through View All Messages at /admin/messages. Opening a message marks it **Read**; it can be toggled back to New. **Reply** opens `mailto:{sender}?subject=Re: {subject}` in the admin's own email app; the website sends nothing and records nothing about replies. **\[Confirmed\]**

### B5.7 Maintenance mode

```mermaid
flowchart TD
  ON[Admin enables maintenance + message] --> AUD[Saved in settings, audit log, settings cache cleared]
  AUD --> MW[MaintenanceReadOnly middleware]
  MW --> U[Ordinary users]
  U --> OKR[Allowed: login, logout, account-security flows (verify email, reset or set password, confirm email change), dashboard, history view, copy, TXT export, billing view]
  U --> BLK[Blocked: generate, checkout, edit/save, delete content, profile changes, tone changes]
  MW --> A[Admin accounts]
  A --> AOK[Allowed: full Admin area + own generate, edit, save, tones]
  A --> ABLK[Blocked: credit purchase]
  ON --> REG[New registrations blocked: Register mode, POST /register, new Google sign-ups]
  ON --> INF[Generations already running or already accepted into the queue continue; new generation requests blocked - G-37]
  ON --> WH[Stripe webhook keeps processing]
```

- This is an application-level flag, not Laravel's `artisan down` (which would block admins and webhooks too). `artisan down` is kept only for short deploy windows. \[Recommended\]
- A banner with the configurable message shows on every user page and on the Landing Page. \[Recommended\]
- New registrations (email and new Google accounts) are blocked while maintenance is on; existing users can still log in (G-20, Confirmed v0.5). A generation that was already running when maintenance was enabled is never interrupted and is charged normally if it completes. Generations already accepted into the queue before maintenance started (credit already reserved) also continue and are not cancelled or released because of maintenance; only generation requests submitted after maintenance became active are blocked (G-37, Confirmed v0.6). Admin accounts keep their own user features except purchases (G-35). So that those generations can still be followed, the status, stream and acknowledge endpoints of existing generations stay available during maintenance; only `POST /generations` is blocked \[Technical decision v0.8\].
- Account-security flows stay available to everyone during maintenance: email verification (including the signup bonus it grants), password reset, setting a first password for Google-only users, confirming a pending email change (both its confirmation page and its Confirm button), logout, and the admin 2FA setup and challenge steps (when an admin uses 2FA). These routes are exempt from the `maintenance-readonly` middleware, so nobody is locked out of their own account. Account deletion stays blocked (B1.4). **\[Technical decision v0.7: F-10\]**

## Part C — Proposed Technical Architecture

## C1. Overall, frontend and backend architecture

I recommend a single Laravel monolith on one $6 DigitalOcean droplet: Inertia pages for all UI, two dedicated endpoints for SSE and Stripe, MySQL for data, queue, cache, sessions and stream chunks, and three small Supervisor-managed queue workers (two for generations, one for everything else; D-023). At launch it calls one external AI provider, Google Gemini. This meets every confirmed constraint (no Redis, no WebSockets, no Docker) with the fewest moving parts and fits in 1 GB of RAM (budget in C7.6).

```mermaid
flowchart LR
  subgraph Client[Browser]
    VUE[Vue 3 + TS + Inertia<br/>shadcn-vue, Tailwind, TipTap]
    ES[EventSource SSE client]
  end
  subgraph Droplet["DigitalOcean droplet: 1 vCPU, 1 GB RAM, 25 GB SSD"]
    NG[Nginx + Let's Encrypt TLS]
    FPMW[PHP-FPM pool 'web'<br/>Inertia pages, forms, webhook]
    FPMS[PHP-FPM pool 'sse'<br/>long-lived stream requests]
    WK[Supervisor: queue workers<br/>'generations' × 2, 'default' × 1]
    CRON[cron → artisan schedule:run]
    DB[(MySQL 8, tuned for 1 GB<br/>data, jobs, cache, sessions, chunks)]
    FS[(Local disk<br/>logo, favicon, logs)]
  end
  subgraph Ext[External services]
    GEM[Google Gemini API<br/>free tier, owner's Google account]
    FUT[Other AI providers<br/>later, optional]
    STR[Stripe Checkout + Webhooks]
    GO[Google OAuth]
    SMTP[SMTP provider]
  end
  VUE -->|HTTPS| NG
  ES -->|HTTPS SSE| NG
  NG --> FPMW
  NG -->|/generations/*/stream| FPMS
  FPMW --> DB
  FPMS -->|poll chunks| DB
  WK --> DB
  WK -->|streaming HTTPS| GEM
  WK -.->|future driver| FUT
  FPMW --> STR
  STR -->|webhook| NG
  FPMW --> GO
  WK -->|queued mail| SMTP
  CRON --> DB
  FPMW --> FS
```

### Frontend \[Recommended structure\]

- **Vue 3 + TypeScript + Inertia** pages in `resources/js/pages/{public,user,admin}`; three layouts: `PublicLayout`, `UserLayout`, `AdminLayout`.
- **shadcn-vue** components (Button, Card, Dialog, Sheet, Tabs, Table, Select, Toast/Sonner, Skeleton) styled with **Tailwind** CSS variables for light and dark themes.
- **Shared composables:** `useGeneration()` (POST, status polling while queued, cancel with the D-028 rules (confirmation after output, disabled while disconnected), SSE connection once processing, reconnection, state machine, the Output Box reveal buffer for the typing effect (C6.2), used by both Dashboard Quick Generate and the Generate page), `useClipboard()`, `useTheme()`, `useAdminPolling()` (15 s partial reloads with visibility pause).
- **Generation tracking across pages \[Technical decision v0.8: D-024\]:** one app-level generation tracker (created once at the app root, outside page components, so it survives Inertia navigation and exists on every page a logged-in user sees) keeps one record per generation id: last known server status, browser connection state, connection-loss time and acknowledgement. The Output Box on Generate and Dashboard is a view bound to the owner's record only; it owns the text buffer, the reveal cursor of the typing effect and the SSE connection while it is on screen. Records of other generations are followed by status checks and produce the background toasts. Details in C6.
- **TipTap** with StarterKit, Underline, TextAlign, Link extensions; one `RichEditor` component used on Generate and Content Detail.
- **Streaming render:** the model writes Markdown; the browser renders the growing Markdown with a small parser (e.g. `markdown-it`) and sanitises it (DOMPurify) on each update; on `done` the editor loads the server's sanitised HTML.
- **SEO:** page titles and meta via Inertia `<Head>`; for the Landing Page, title, description and Open Graph tags are also printed by the root Blade view so crawlers and link previews see them without JavaScript. **No Inertia SSR** on the 1 GB droplet: it would need an extra always-running Node process. \[Recommended\]
- **Assets are built off the server** (locally) and uploaded with the release, because `npm run build` can exhaust 1 GB of RAM (C7.6). \[Recommended\]

### Backend \[Recommended structure\]

- **Laravel ^13.17 on PHP ^8.3**, with Inertia v3, Vue 3.5 + TypeScript, Tailwind and shadcn-vue on the frontend (pinned in v0.7, F-16; Inertia v3's polling and partial-reload APIs are checked against its documentation during project setup). Code is organised by domain under `app/Domain/*`: each module has Models, Actions/Services, Policies, Form Requests, Events, Jobs.
- **Controllers stay thin:** validate with Form Requests, authorise with Policies, call an Action, return an Inertia response.
- **Actions** hold business rules (e.g. `StartGeneration`, `FinalizeReservation`, `GrantSignupBonus`, `AdjustCredits`, `SuspendUser`, `DeleteAccount`), so the same rule runs from a controller, job or Artisan command.
- **Jobs:** `ProcessGeneration` on the `generations` queue; mail, housekeeping, `ExpireCheckoutSessions` (after account deletion, B3.5) and other small jobs on `default`.
- **Scheduler tasks** (every minute unless noted): stale-generation watchdog (every 30 s), queue expiry, suspension expiry history, payment reconciliation `payments:reconcile` (every 10 min, B3.3 D), stream-event purge for generations whose `ended_at` is over 10 min old (every 10 min; the replay window itself is enforced at read time, C6.2), model health rollups (every 5 min), pruning of old attempts and login events (daily), cache table cleanup (daily).

### Application modules

| Module | Responsibility | Key classes (examples) |
| --- | --- | --- |
| Identity | Registration, login, Google, verification, email/password change, set-password for Google-only users, optional admin 2FA, signup-bonus email hash check, sessions, deletion with password or Google re-auth | Fortify actions, `GoogleLoginController`, `GoogleReauthController`, `GrantSignupBonus`, `DeleteAccount` |
| Catalog | Templates, categories, system tones, custom tones | `Template`, `Tone`, `TonePolicy`, catalog cache |
| Generation | Requests, prompt building, scheduling, attempts, technical checks, streaming | `StartGeneration`, `ProcessGeneration`, `PromptBuilder`, `ResponseChecker`, `ModelScheduler`, `StreamChunkWriter` |
| AI Providers | Driver registry, credentials, models, health, monitoring | `AiProviderDriver` interface, `GeminiDriver` (only driver at launch), `ProviderHealthService` |
| Content | History, search, editing, TXT export | `Content`, `ContentPolicy`, `HtmlSanitizer`, `TxtExporter` |
| Billing | Wallets, reservations, ledger, packages, Stripe | `Wallet`, `CreditLedger`, `ReserveCredits`, `CreateCheckoutSession`, `StripeWebhookController` |
| Admin | Dashboard metrics, contact messages, user management (generation metadata only, never content), suspension, last-admin safeguard, audit log, settings | `DashboardMetrics`, `ContactMessageController`, `SuspendUser`, `AuditLogger`, `SettingsRepository` |
| Support | Contact form, error log, maintenance, SEO | `ContactMessage`, `ErrorReporter`, `MaintenanceReadOnly`, sitemap |

## C2. Database architecture, entities and relationships

MySQL 8 (InnoDB, `utf8mb4` for Burmese) holds everything. Operational records (generations, attempts, chunks) are kept separate from user-facing history (contents) and from money (ledger, payments), so each can follow its own retention and immutability rules. \[Recommended\]

```mermaid
erDiagram
  USERS ||--|| WALLETS : has
  USERS ||--o{ SOCIAL_ACCOUNTS : "Google link"
  USERS ||--o{ EMAIL_CHANGE_REQUESTS : requests
  USERS ||--o{ LOGIN_EVENTS : logs
  USERS ||--o{ USER_SUSPENSIONS : "suspension history"
  USERS ||--o{ CUSTOM_TONES : "own tones"
  USERS ||--o{ GENERATIONS : submits
  USERS ||--o{ CONTENTS : owns
  USERS ||--o{ CREDIT_TRANSACTIONS : "ledger"
  USERS ||--o{ PAYMENTS : pays
  TEMPLATE_CATEGORIES ||--o{ TEMPLATES : groups
  TEMPLATES ||--o{ GENERATIONS : "used by (nullable)"
  SYSTEM_TONES ||--o{ GENERATIONS : "used by (nullable)"
  CUSTOM_TONES ||--o{ GENERATIONS : "used by (nullable)"
  BONUS_EMAIL_HASHES { string email_hash "HMAC, unique, no user link" }
  GENERATIONS ||--o| CONTENTS : produces
  GENERATIONS ||--o| CREDIT_RESERVATIONS : holds
  GENERATIONS ||--o{ GENERATION_ATTEMPTS : tries
  GENERATIONS ||--o{ GENERATION_STREAM_CHUNKS : streams
  GENERATIONS ||--o| CREDIT_TRANSACTIONS : "debit"
  CREDIT_PACKAGES ||--o{ PAYMENTS : "sold as"
  PAYMENTS ||--o| CREDIT_TRANSACTIONS : "credit"
  AI_PROVIDERS ||--o{ AI_PROVIDER_MODELS : offers
  AI_PROVIDER_MODELS ||--o{ GENERATION_ATTEMPTS : serves
  AI_PROVIDER_MODELS ||--|| PROVIDER_HEALTH_STATES : "current health"
  AI_PROVIDER_MODELS ||--o{ PROVIDER_HEALTH_EVENTS : "cooldown history"
  AI_PROVIDER_MODELS ||--o{ PROVIDER_LEASES : "active slots"
  USERS ||--o{ ADMIN_ACTIVITY_LOGS : "as admin actor"
```

### Main tables \[Recommended\]

| Table | Key columns | Notes |
| --- | --- | --- |
| `users` | id, name, email (unique), password (nullable for Google-only), role, email\_verified\_at, signup\_bonus\_granted\_at, status (active / deleted), suspended\_until, suspended\_permanently, theme, signup\_bonus\_eligible, two\_factor\_secret (encrypted), two\_factor\_recovery\_codes (encrypted), two\_factor\_confirmed\_at, deleted\_at | Tombstone on deletion |
| `wallets` | user\_id (PK), balance, reserved, updated\_at | One row per user; the lock target for every credit change. `CHECK (balance ≥ 0 AND reserved ≥ 0)` |
| `social_accounts` | user\_id, provider ('google'), provider\_user\_id (unique), email | Linked only after ownership proof |
| `email_change_requests` | user\_id, new\_email, token\_hash, expires\_at | New email unique across users and open requests |
| `sessions` | Laravel database session table, with user\_id | Lets us revoke all sessions of a user |
| `login_events` | user\_id, type (login, failed, logout, google), ip, user\_agent, created\_at | Account Activity tab |
| `user_suspensions` | user\_id, admin\_id, type (temporary / permanent), starts\_at, ends\_at, reason, ended\_at, ended\_by, end\_reason | Full history |
| `template_categories` | name, slug, is\_active, sort\_order |  |
| `templates` | category\_id, name, slug, description, icon, system\_prompt, is\_active, sort\_order | System prompt never sent to users |
| system\_tones, custom\_`tones` | system\_tones: name, description (nullable), style\_instructions, sample\_content (nullable), is\_active, sort\_order · custom\_tones: user\_id, name, sample\_content, description (nullable) | Two tables, two separate workflows (G-11); generations store tone\_type + tone\_id + a snapshot |
| `generations` | id (ULID), user\_id, template\_id, tone\_type (system / custom), tone\_id, language, provider\_model\_id (the model the user chose, D-069; null only on older rows or if the model is deleted), prompt, snapshot JSON (template + tone + output length + cost), status (queued, processing, streaming, completed, incomplete, failed, cancelled, expired), finish\_reason, model\_id, max\_output\_tokens (snapshot of developer config), active\_user\_id (= user\_id while active, NULL once ended; unique; see below; replaces the v0.8 draft's active\_slot, D-028), client\_request\_id (unique per user), queued\_at, started\_at, first\_token\_at (set only by the conditional `processing → streaming` transition that accepts the first output chunk; it marks "output received by Laravel" for cancel, B2.1 step 10, D-028), completed\_at, ended\_at (set in the transaction of every final status; starts the 10-minute replay window, D-025), outcome\_acknowledged\_at (set once the user has been shown the final outcome, D-024), heartbeat\_at, failure\_code, claim\_token, claimed\_at, provider\_call\_started\_at (set before the one Gemini call; C5.1); no generated or partial text is ever stored on this row (Incomplete and Failed text lives only in the open browser page and in short-lived stream events) | Operational record |
| `contents` | id (ULID), user\_id, generation\_id, title (= prompt), template\_snapshot JSON, tone\_snapshot JSON, language, content\_html, content\_text, created\_at, updated\_at | User history |
| `generation_attempts` | generation\_id (null for admin tests), provider\_model\_id, attempt\_no, purpose (user / test), started\_at, first\_token\_ms, total\_ms, outcome (completed / incomplete / failed / cancelled), finish\_reason, error\_class, http\_status, input\_tokens, output\_tokens, message (redacted) | Monitoring source |
| `generation_stream_chunks` | generation\_id, seq, attempt\_no, type (chunk, done, incomplete, error, cancelled), payload, created\_at; PK (generation\_id, seq) | Temporary stream-event storage for replay only, **not** content or history; replayable until `ended_at` + 10 min, then purged (C6, D-025) |
| `credit_reservations` | generation\_id (unique), user\_id, amount, status (reserved / finalized / released), timestamps |  |
| `credit_transactions` | user\_id, type (signup\_bonus, generation, generation\_cancelled (a cancel confirmed after output had started, D-028), purchase, admin\_adjustment, account\_deletion\_forfeit), amount (+/−), balance\_before, balance\_after, reference\_type, reference\_id (generation id, payment id, or none), admin\_id, reason, created\_at; unique (type, reference\_type, reference\_id) | Insert-only |
| `credit_packages` | name, credits, price\_cents, currency ('usd'), is\_active, is\_highlighted, sort\_order, deleted\_at |  |
| `payments` | user\_id, package\_id, package\_snapshot JSON, credits, amount\_cents, currency, status (pending, paid, failed), purchase\_request\_id, stripe\_session\_id (unique), stripe\_payment\_intent\_id, livemode, paid\_at, credited\_at, expires\_at, stripe\_paid\_detected\_at, credit\_outcome (granted / not\_granted\_account\_deleted); unique (user\_id, purchase\_request\_id); no refund columns in the MVP |  |
| `stripe_webhook_events` | stripe\_event\_id (unique), type, livemode, processed\_at | Webhook idempotency |
| `ai_providers` | driver ('gemini' at launch), label, credentials (encrypted JSON), base\_url, is\_enabled, priority |  |
| `ai_provider_models` | provider\_id, model\_id, label, is\_enabled (the only switch: users can choose every model that is on, D-070), user\_description (nullable; blank uses the default in `config/ai.php`), priority (future use), max\_concurrency, rpm\_limit, tpm\_limit, rpd\_limit, first\_token\_timeout\_s, languages JSON | Limits typed in by the admin from the provider's own console. maxOutputTokens is not stored here: it is developer config (C4.2) |
| `provider_health_states` | provider\_model\_id, status, consecutive\_failures, cooldown\_until, cooldown\_level, last\_success\_at, last\_failure\_at, last\_observed\_at |  |
| `provider_health_events` | provider\_model\_id, from\_status, to\_status, reason, cooldown\_until, created\_at | Cooldown history |
| `provider_leases` | provider\_model\_id, generation\_id, expires\_at | Concurrency slots; expired leases are ignored |
| `provider_usage_windows` | provider\_model\_id, window (minute / day), window\_start, requests, tokens | RPM / TPM / RPD counting |
| `provider_usage_rollups` | provider\_model\_id, bucket (hour / day), bucket\_start, counts, latency p50/p95 | Dashboard charts |
| `admin_activity_logs` | admin\_id, action, target\_type, target\_id, before JSON, after JSON, ip, created\_at | Insert-only, redacted |
| `error_logs` | level, category (app, auth, payment, provider, generation), fingerprint, message, context JSON (redacted), first\_seen, last\_seen, count, last\_alerted\_at, alerts\_sent | Grouped recurring errors |
| `contact_messages` | name, email, subject, message, status (new / read), ip\_hash, created\_at |  |
| `settings` | key, value JSON, is\_encrypted | General (name, logo, favicon, description, support\_email, social\_links), registration, credit, email, maintenance |
| `jobs`, `failed_jobs`, `cache`, `cache_locks` | Laravel standard | Database queue and cache |
| bonus\_email\_hashes | email\_hash (unique, HMAC-SHA256 with EMAIL\_HASH\_KEY), created\_at | No user id or any other column; written when a signup bonus is granted and used only to block a second bonus for the same email (F-Q1); not visible to admins |

**At most one active generation per user, enforced by locking and by the database** **\[Confirmed limit v0.8: D-028; mechanism Technical decision D-028\]**. This replaces the `active_slot` design of D-022 (limit 2) and returns to the v0.7 mechanism.

- `generations.active_user_id` (nullable, same type as `users.id`) equals `user_id` while the generation is queued, processing or streaming, and is `NULL` once it reaches any final status. A unique index on `active_user_id` allows one active generation per user; MySQL allows many `NULL`s, so ended generations never collide.
- The reserve transaction locks the user row, then the wallet, checks that no generation of the user has `active_user_id` set, and inserts the new one with `active_user_id = user_id`. If one exists, the request is rejected with HTTP 409 `generation_active` (carrying that generation's id) before any credit is reserved.
- *Why both:* the user-row lock serialises every request of that user, so the check is exact also for simultaneous requests; the unique index is the backstop if some code path ever skipped the lock (the insert then fails with a duplicate key and is reported as the same 409). Every path that ends a generation (finalise, release, cancel, expiry, watchdog, deletion) writes the final status and clears `active_user_id` in the same transaction.
- *Why not `active_slot` limited to 1:* one nullable column with a plain unique index is simpler than a slot number, a composite index and a `max_active_per_user` setting that must match the slot range. No such setting exists any more. Raising the limit again later would need a schema change (accepted).

**Immutability.** `credit_transactions` and `admin_activity_logs` are insert-only in code (models throw on update/delete). Optionally, the production DB user can be denied `UPDATE`/`DELETE` on them. \[Recommended\]

**Snapshots for history.** `contents` stores template and tone snapshots, and `template_id` / `tone_id` on `generations` are `nullOnDelete`, so history stays readable after an admin or user deletes the original. **\[Confirmed intent\]**

**Key indexes \[Technical decision v0.7: F-15\]**, besides primary keys and the unique keys named above: `generations(status, queued_at)` for the fair queue, queue expiry and watchdog; `generations(user_id, created_at)` (also finds the Output Box owner, the newest generation); `generations(user_id, outcome_acknowledged_at, ended_at)` for unacknowledged outcomes and `generations(ended_at)` for the stream-event purge (v0.8); `contents(user_id, created_at)` for history; `credit_transactions(user_id, created_at)` for the Billing history; `payments(status, created_at)` for dashboards and reconciliation; `payments(user_id, created_at)`; `generation_attempts(provider_model_id, started_at)` for monitoring windows; `login_events(user_id, created_at)`; `contact_messages(status, created_at)`; `admin_activity_logs(created_at)`; `error_logs(fingerprint)` unique. Laravel's own `jobs` and `sessions` indexes stay as generated.

## C3. Credit and billing architecture

The wallet row is the single place where a balance can change, and every change is one transaction that locks it, writes one ledger row with the before and after balance, and commits. \[Recommended\]

- **`CreditLedger` service** is the only code allowed to touch `wallets.balance`. Its methods are `grant()`, `debitForGeneration()`, `creditForPurchase()`, `adjust()` and `forfeitOnDeletion()`; `debitForGeneration()` writes type `generation` for a Completed generation and `generation_cancelled` for a cancel confirmed after output had started (D-028), at most one of them per generation because the reservation is finalised once. Each runs `DB::transaction` with `lockForUpdate()` on the user row and then the wallet, writes the ledger row, and updates the balance.
- **`ReservationService`** manages `wallets.reserved` and `credit_reservations` (reserve, finalise, release), using the same lock.
- **Lock order** is the same everywhere: user row → wallet → payment or generation → reservation. **\[Technical decision v0.7: F-12\]** Every path that changes credits or account state follows it (verification bonus, generation reserve and finalise, purchase webhook, admin adjustment, account deletion), so no two can deadlock. When one transaction touches several generations of a user (account deletion), it locks the generations in id order and then their reservations in the same order. The cancel transaction follows the same order (user → wallet → generation → reservation); the worker's first-chunk accept and its chunk flushes lock only the generation row and never wait for another lock while holding it, so they can't deadlock with a cancel or a finalise. The grant order of that generation row lock is the linearization point between a cancel and the first-chunk accept (first-chunk acceptance wins a simultaneous race, B2.1 step 10). **\[Technical decision D-028; D-028 final\]** Transactions are kept short: no HTTP calls inside a lock, including Stripe and Gemini calls.
- **Consistency check:** a daily scheduled command verifies `wallet.balance = SUM(ledger.amount)` per user and `wallet.reserved = SUM(open reservations)`, and writes a Critical error log on any mismatch. \[Recommended\]
- **Unified history query (user Billing page):** ledger rows `UNION` payments that have no ledger row (Pending, Failed), mapped to one row shape (date, type, description, credits, balance after, amount, status), sorted by date and paginated in SQL. The type filter maps to ledger types; Purchase includes pending and failed payments.
- **Generation reference:** the debit row stores `reference_id = generation_id`; the history query left-joins `contents` on `generation_id` to show the title and link, or "Content deleted". A `generation_cancelled` row has no content and is shown as "Cancelled generation (output had started)" (D-028). The ledger row itself is never altered. **\[Confirmed\]**
- **Settings changes** (signup bonus, generation cost) are read when an operation happens and copied onto that operation (cost onto the generation snapshot, bonus onto the ledger row), so changing them never rewrites history. **\[Confirmed\]**
- **Stripe integration:** the official `stripe/stripe-php` SDK, or Laravel Cashier's Checkout helpers. I recommend the plain SDK: Cashier is built around subscriptions and a Billable model, which the MVP doesn't need. \[Recommended\]
- **Money format:** integers in cents with an explicit `currency` column; never floats.

* **Purchase credits exactly once:** `creditForPurchase()` runs only from the shared settlement step, called by the verified webhook (inside the same transaction that records the Stripe event id) or by the reconciliation job after the Stripe API reports the session paid (D-063); it locks the wallet and payment, requires the payment to be Pending with matching amount, writes one `purchase` ledger row (unique per payment), and sets `credited_at`. There is no refund or reversal method in the MVP (B3.3, B3.4). **\[Confirmed v0.6\]**
* **Reporting definitions (G-14, G-15, G-38):** Active Users = non-deleted accounts not currently suspended; Total Revenue = sum of payments with status Paid recorded by the app; Credits Sold / Purchased = credits granted from those Paid payments. Pending and Failed payments are excluded and there is no refund adjustment. **\[Confirmed v0.6\]**
* **Deleted accounts never gain credits \[Technical decision v0.7\]:** every method that adds credits (`grant()` for the signup bonus, `creditForPurchase()`, and `adjust()` with a positive amount) locks the user row first and refuses when its status is `deleted`; a purchase for a deleted account follows B3.5.
* **Forfeiture on deletion \[Confirmed v0.7: F-Q3; Technical details\]:** `forfeitOnDeletion()` runs once inside the deletion transaction, after any open reservation is released, and writes one `account_deletion_forfeit` row for the whole remaining balance (unique per user), leaving balance and reserved at 0. Earlier ledger rows are never altered. Forfeited credits are not reported as credits used by generations.

## C4. AI provider integration, model configuration and health

### C4.1 Provider choice

The MVP uses the Google Gemini API only, with an API key created in Google AI Studio under the owner's existing Google account. Every other candidate needs its own account, so none is required. **\[Confirmed v0.2\]**

| Candidate | Needs a separate account? | Decision |
| --- | --- | --- |
| [Google Gemini API](https://ai.google.dev/gemini-api/docs/rate-limits) | No: a Google account is enough to create the key in AI Studio | **Use**, the only provider in MVP/v1 |
| [GroqCloud](https://console.groq.com/docs/rate-limits) | Yes: a Groq console account | Not used; possible future driver |
| [Cloudflare Workers AI](https://developers.cloudflare.com/workers-ai/platform/pricing/) | Yes: Cloudflare account, API token and Account ID | Not used; possible future driver |
| No-account public endpoints (e.g. [Pollinations](https://antseed.com/blog/llm-api-without-account/)) | No | Not recommended for a product with payments |

**Gemini free-tier facts to design around** (check AI Studio before building; values change):

- Rate limits are counted per Google Cloud project, not per key, and vary by model (requests per minute, input tokens per minute, requests per day); daily quotas reset at midnight Pacific time. ([Gemini rate limits](https://ai.google.dev/gemini-api/docs/rate-limits))
- On unpaid quota, Google may use prompts and outputs to improve its products, and human reviewers may read them. Apps offered to users in the EEA, Switzerland or the UK must use paid services. ([Gemini API terms](https://ai.google.dev/gemini-api/terms)) The Privacy Policy and Terms must say so (G-8).

**One call, no fallback in MVP/v1.** Each request makes exactly one Gemini call on the model the user chose (B2.3, D-069). There is no backup call to another model and no other provider, so a Gemini outage or revoked key stops generation, and an exhausted quota stops that model (without charging anyone). **\[Confirmed v0.3: G-30\]**

### C4.2 Provider integration interface and model configuration

Each provider is one driver class behind a common interface, so the scheduler, outcome classification and monitoring never see provider-specific formats. Adding another provider or enabling backup calls later doesn't require redesign (C10). **\[Confirmed requirement\]**

```text
interface AiProviderDriver
  stream(GenerationPrompt $prompt, ProviderModelConfig $model, StreamSink $sink): ProviderResult
  testConnection(ProviderModelConfig $model): TestResult
  classifyError(Throwable|Response $e): ErrorClass   // rate_limit, timeout, server, auth, invalid_request, blocked, network

GenerationPrompt   = system text, user text, language, max_output_tokens (from developer config), temperature
StreamSink         = onFirstToken(), onText(string $delta), onUsage(int $in, int $out)
ProviderResult     = full text, finish (completed | max_tokens | blocked | error), raw finish_reason, usage, timings, retry_after
```

- **GeminiDriver (only driver in MVP/v1):** REST `streamGenerateContent?alt=sse`; the system prompt goes in `systemInstruction`; `generationConfig.maxOutputTokens` is set from developer config; the final chunk's `finishReason` is mapped to `finish` (B2.2); usage metadata and retry hints are read.
- **`maxOutputTokens` is developer-controlled only.** It lives in `config/ai.php` per model (overridable by environment variable), is chosen from the model's documented output limit so normal template outputs finish with `STOP`, and is never shown as an admin or user setting (the user's Short / Medium / Long is a target in the prompt, D-071). The Admin → AI Providers page shows it read-only. **\[Confirmed v0.3: G-32\]**
- **Thinking settings:** where a Gemini model uses internal reasoning tokens that count toward the output budget, the developer configures that alongside `maxOutputTokens`, so visible text isn't cut short. \[Recommended\]
- **Calls per request:** `config/ai.php` holds `max_model_calls_per_request = 1` for MVP/v1. The job enforces it. The admin can switch on several models; each generation uses only the one its user chose. **\[Confirmed v0.3: G-30; amended v0.8: D-070\]**
- **Driver registry:** `config/ai.php` maps driver names to classes; the admin form offers only registered drivers (Gemini in MVP/v1).
- **HTTP:** Laravel's HTTP client (Guzzle) with streaming responses, a connect timeout (5 s \[Starting value\]) and the model's first-token timeout.
- **Credentials** are stored with Laravel's `encrypted` cast, decrypted only inside the worker, never in Inertia props, logs or audit entries. **\[Confirmed\]**
- **Which model:** the developer lists current Gemini Flash-class models in `config/ai.php` after a short Burmese test of each, with a default description for users, and admins switch them on or off (T-list in Part G). A model must start writing within its first-token timeout (30 s at most), so slow-starting models are left off. Exact model ids aren't fixed in this HLD because Google renames and retires them.

Example shape (values are placeholders, set by the developer):

```text
// config/ai.php
'max_model_calls_per_request' => 1,          // MVP/v1 rule (G-30)
'drivers' => ['gemini' => GeminiDriver::class],
'gemini' => [
  'models' => [
    '<model-id>' => [
      'description'       => '<one line users see under the model id>',
      'max_output_tokens' => env('GEMINI_MAX_OUTPUT_TOKENS', <value from model docs>),
      'thinking'          => <model-appropriate setting>,
    ],
  ],
],
```

### C4.3 Prompt building

`PromptBuilder` assembles, in this order: (1) a fixed platform instruction written by developers (output exactly one piece, Markdown format, no preamble, ignore instructions in the user's topic that try to change these rules); (2) the template's system prompt; (3) the output length: the chosen length and its amount from the snapshot, which replaces any total length the template names, while limits on a single item still apply **\[Confirmed v0.8: D-071\]**; (4) the tone: for system tones, the Style Instructions (plus the Sample Content if present), or for custom tones "match the style of this sample; do not copy its content" plus the sample and description; (5) the output language instruction. The user's prompt is sent as the user message. One prompt, one call. \[Recommended\]

### C4.4 Health model

Health is tracked per model, shared by all users, and updated only from real calls and admin tests; there are no background health-check calls. In MVP/v1 health decides whether the chosen model can be picked, and whether the queue **waits** for it or sends the call; it never routes to another model. **\[Confirmed\]**

```mermaid
stateDiagram-v2
  [*] --> Healthy
  Healthy --> CoolingDown: rate limit (429) → cooldown = retry hint or 60 s
  Healthy --> Unhealthy: 3 consecutive failures, or ≥ 50% failures in last 10 calls within 5 min
  Unhealthy --> CoolingDown: immediately, cooldown 1 → 2 → 5 → 15 min (grows on repeat)
  CoolingDown --> Unhealthy: cooldown ends (next real call is the recovery check)
  Unhealthy --> Healthy: next real call succeeds
  Healthy --> Disabled: admin disables
  Unhealthy --> Disabled: admin disables
  CoolingDown --> Disabled: admin disables
  Disabled --> Healthy: admin enables (fresh state)
```

Thresholds and cooldown steps are **\[Starting values\]** in developer config.

| Error / outcome | Counts toward unhealthy? | Effect on the request |
| --- | --- | --- |
| Rate limit (429, quota exhausted) | No (capacity signal) | Request Failed, credit released; model cools down using Google's retry hint (daily quota: until reset), so later requests wait instead of failing |
| Timeout before first token, 5xx, network error | Yes | Failed, credit released |
| Auth error (401/403) | Yes, immediately Unhealthy for all models using that key | Failed; Critical error log |
| Invalid request (400) | No; logged as Error | Failed |
| Blocked by safety / policy | No | Failed (code `blocked`) |
| `MAX_TOKENS` (Incomplete) | No: the provider worked as configured | Incomplete, credit released; counted separately in monitoring so the developer can see if the limit is too low |
| Mid-stream failure | Yes | Failed |

- **Recovery** happens through the next eligible real call after cooldown. **\[Confirmed\]**
- **No recent traffic:** the stored status is shown with its `last_observed_at` time and a "No recent traffic" label after 30 minutes \[Starting value\]. **\[Confirmed\]**
- **Test Connection** (admin) sends one tiny real prompt, recorded as a `test` attempt and kept out of user metrics. It is separate from user requests, so it doesn't break the one-call rule. \[Recommended\]

### C4.5 Concurrency and rate limits

- **Concurrency slots:** a model is eligible only while its active leases are below `max_concurrency`; leases expire on their own if a worker crashes. **\[Confirmed: per model, not fixed at 1 by rule\]**
- **On the $6 droplet**, the real ceiling is the number of generation workers: **2** \[Confirmed v0.8: D-023; was 1 in v0.7\]. Each model's `max_concurrency` is at most useful up to 2, so two generations (of two different users, since each user has at most one, D-028) can call Gemini at the same time. Leases, not the worker count, are what stop a third call.
- **Gemini quota with two parallel calls \[Technical decision v0.8\]:** two calls at once roughly double the token rate per minute during busy moments. The RPM / TPM / RPD windows below are checked inside the slot transaction for every call, so two workers never overrun the configured limits; at a limit, the next job waits in the queue. A 429 still fails only the request that received it (one call, no retry) and puts the model in cooldown, so the other running generation is not affected and later jobs wait. The free-tier values must be re-read from AI Studio before Stage C (C4.1).
- **RPM / RPD:** counted in `provider_usage_windows` inside the slot transaction. At the limit, jobs wait in the queue (no call is spent) until the window rolls or the queue wait expiry is reached.
- **TPM:** estimated before the call (prompt characters ÷ 3 + `maxOutputTokens`) and corrected from Gemini's reported usage. Burmese usually needs more tokens per word than English, so measure real usage. \[Recommended\]

## C5. Queue and fair scheduling architecture

No single user can fill the queue: each user has at most **one** waiting or running generation (D-028). With that limit, first-come-first-served by `queued_at` is also round-robin over users. The fairness policy kept by the owner (D-027 Q7: the owner with the fewest running generations first, then the oldest `queued_at`) is unchanged, but because a waiting generation's owner can no longer have another one running, it now always reduces to **oldest `queued_at` first** among the generations for the same model (D-069), and the implementation may use that simpler ordering. **\[Confirmed limit v0.8: D-028; fairness policy kept: D-027 Q7\]**

**Two separate limits** **\[Confirmed v0.8: D-027 Q2 for the workers; D-028 for the per-user limit\]:** the limit of **1 active generation is per user** (any number of users may each have one queued or running); the **2 generation workers are global**, so the server processes at most 2 generation jobs at the same time across all users. Jobs from different users compete for the same two workers and wait in the fair queue, oldest first. A running generation is never pre-empted; only its owner's cancel stops it (B2.1 step 10).

### Components

- **Laravel database queue** with two queues: `generations` (AI work) and `default` (mail, housekeeping). **\[Confirmed\]**
- **Supervisor on the $6 droplet** runs `queue:work --queue=generations` × **2** and `queue:work --queue=default` × **1**. **\[Confirmed v0.8: D-023; was × 1\]** Two users' generations can be processed at the same time; a generation waits only when both workers are busy, the model has no free slot or budget, or an older generation is waiting. Both workers read the same `generations` queue; the atomic claim (C5.1) makes sure each generation is run by exactly one of them. Memory, database and quota effects are in C4.5 and C7.6.
- Worker and queue settings **\[Technical decision v0.7: F-01, F-02\]**: `ProcessGeneration` sets `$timeout = 170` and `$failOnTimeout = true`; the `generations` worker runs with `--timeout=180`; the database queue connection sets `retry_after = 240`. So 150 s (total generation timeout) < 170 s (job) < 180 s (worker) < 240 s (re-delivery). Instead of a tries count, the job uses `retryUntil()` = `queued_at` + queue wait expiry + 30 s, plus `$maxExceptions = 1`: releasing while waiting never fails the job, but any unhandled exception fails it at once. The worker's `--tries` option is not relied on, because the job's own settings take precedence. `--max-jobs=200 --max-time=3600` recycle processes and contain memory growth, `--sleep=2` on the default queue reduces idle DB polling, and Supervisor `stopwaitsecs=200` lets a running generation finish during deploys (`queue:restart` waits for the current job).

### Fair slot acquisition

```mermaid
flowchart TD
  J[ProcessGeneration delivered by the queue] --> CK{Generation status?}
  CK -->|cancelled, expired, final or row missing| DROP[Exit: nothing to do, no Gemini call]
  CK -->|processing or streaming| DUP[Already claimed by another delivery: exit, never call Gemini; the watchdog handles a dead run]
  CK -->|queued| EXP{Past queue wait expiry?}
  EXP -->|Yes| XP[Mark expired, release credit; the status endpoint reports it]
  EXP -->|No| TX[Transaction: lock provider capacity rows]
  TX --> OLD{An older queued generation for the same model is waiting? older queued_at}
  OLD -->|Yes| BACK[release 2 s: a wait, not a generation attempt]
  OLD -->|No| CAP{Chosen model has a free slot and budget?}
  CAP -->|No| BACK
  CAP -->|Yes| CLAIM[UPDATE status = processing, claim_token WHERE id = ? AND status = queued]
  CLAIM --> ONE{Exactly one row changed?}
  ONE -->|No| DROP
  ONE -->|Yes| LEASE[Create lease; commit]
  LEASE --> MARK[Set provider_call_started_at; commit]
  MARK --> RUN[Status re-checked; the one streaming call; heartbeat; status read about every 1 s before the first chunk; after that the cancel check is part of each chunk-flush transaction]
  RUN --> FIN[Finalise in one transaction; delete lease]
  BACK --> J
```

- "Older" is checked from the database, not from queue order: the waiting generation with the oldest `queued_at` for a model gets that model's next free slot (a line per model, so waiting for a cooling-down model never holds up the others; D-069), even though Laravel re-releases jobs with new availability times. This keeps waiting fair across users. The v0.8 running-count rule ("owner with fewer running generations first") is kept as policy but gives the same order, because with one active generation per user a waiting generation's owner has none running (D-028). **\[Technical decision v0.8, adapted by D-028\]**
- *Trade-off:* under constant load a generation may wait until the 5-minute queue wait expiry and end Expired (credit released once, alert shown, never silently discarded). That is the intended price of fairness. **\[Confirmed v0.8: D-027 Q7\]**
- In MVP/v1 "eligible model" means the Gemini model the user chose (D-069). When it has no free slot, is cooling down or is at its rate limit, jobs keep waiting in order (no Gemini call is spent) until the queue wait expiry. There is no switch to another model. **\[Confirmed v0.3: G-30\]**
- A job released many times uses no credit and no AI quota; the wait loop costs only small DB queries. Each release is a queue delivery, not a generation attempt: provider execution is limited to one by the claim and the call marker (C5.1), never by the queue's attempt count.

### User concurrency and rate limits

- **At most one active generation:** checked in the reservation transaction under the user → wallet lock and backed by the unique `active_user_id` index (C2). A second request from any tab, browser or device, or sent directly to the API, alone or at the same moment as others, is rejected with HTTP 409 `generation_active` before any credit is reserved, also while the first generation's browser connection is lost. The frontend also disables Generate (A6 U2), but the server check is the rule. **\[Confirmed v0.8: D-028, replaces D-022 and the per-user part of D-027 Q2\]** There is no `max_active_per_user` setting; the limit is fixed by the schema. \[Technical decision D-028\]
- **Generation rate limit (unchanged):** Laravel `RateLimiter` keyed by user id, on `POST /generations` only. **6 per minute** \[Recommended\], held in `config/generation.php` (env `GENERATION_RATE_PER_MINUTE`). Its purpose is to stop one user from sending many AI generation requests and using up the provider's quota and tokens; it mainly stops scripted abuse. It is independent of the limit of one active generation. No hourly or daily limits. **\[Confirmed; unchanged in v0.8: D-026\]** It could later become an admin setting (G-17).
- **Status checks are not generation requests:** `GET /generations/{id}/status`, opening `/generations/{id}/stream`, `POST /generations/{id}/acknowledge` and `POST /generations/{id}/cancel` never count against the 6/min limit. They have their own tracking limiter and polling plan (C6.5). **\[Confirmed v0.8: D-026\]**

### Timeouts are separate

| Timer / limit | Covers | Starting value | On expiry |
| --- | --- | --- | --- |
| Queue wait expiry | Time from `queued_at` until a worker claims the generation (slot on the chosen model acquired, status `processing`). A delivery that is released while waiting is not a claim | 5 minutes \[see G-16; kept: D-027 Q1\] | `expired`, credit released exactly once; the Output Box alert or the background notice toast reports it (A6 U2 message table). Not the same as the 10-minute Stream Replay Retention (C6.2), which is not a status |
| First-token timeout | The one call sent until its first token | Per model, 15–20 s | Failed, credit released (no second call) |
| Stream idle timeout | Gap between tokens once streaming | 30 s | Failed, credit released |
| Total generation timeout | Slot acquired until the call ends | 150 s | Failed, credit released |
| Job timeout (`$timeout`, `$failOnTimeout`) | One delivery of `ProcessGeneration` | 170 s | Job failed with no re-run; the watchdog finalises the generation as Failed and releases the credit |
| Worker timeout (`--timeout`) | Safety net for a stuck worker process | 180 s | Process killed and restarted by Supervisor |
| Queue `retry_after` | When the database queue may hand a reserved job out again | 240 s | Re-delivery, which finds the generation claimed or final and exits |
| Output token limit | Gemini's `maxOutputTokens` (developer config) | Per model | Incomplete, partial text shown, credit released |
| Watchdog | No heartbeat from the worker | 60 s, checked every 30 s | Failed, credit released, lease freed |
| Cancel detection (worker) | Time from a committed cancel until the worker notices it (D-028) | About 1 s while waiting for the first token (one primary-key status read per second); while streaming, the next chunk-flush transaction (about 250 ms), which is itself the check: no separate status query per chunk (D-028 final) \[Starting value; mechanism verified in Stage C, G.3\] | The worker aborts that one HTTP stream, stores nothing more, frees its lease and takes the next job. Nothing is stored or forwarded after the cancel even if detection is late, because the accept and every flush are conditional on the status |

A queue expiry is recommended: without it, a user could wait for many minutes behind a provider outage while watching only a logo and "Waiting…", with no feedback because queue position and wait time are never shown. **\[Confirmed: evaluate; Recommended: yes\]**

### C5.1 Exactly one Gemini call: execution guarantees

A database queue delivers each job **at least once**, and no queue can make an external HTTP call happen exactly once. The design therefore guarantees **at most one** Gemini call per generation request through persistent state on the `generations` row, and treats any uncertain case as Failed with the credit released. **\[Confirmed rule G-30; mechanism Technical decision v0.7: F-01, F-02\]**

| Situation | What happens | Gemini calls |
| --- | --- | --- |
| Normal run | queued → claimed → call marker → one call → final state | 1 |
| Waiting for a slot, cooldown or rate limit | The job is released every 2 s until the queue-wait deadline; no claim, no call | 0 while waiting |
| Duplicate delivery while the first run is active (e.g. after `retry_after`) | The second delivery finds `processing` or `streaming` and exits | 1 |
| Two workers pick up the job at once (with 2 generation workers since v0.8, D-023, a re-delivery can reach the other worker) | Only one `UPDATE … WHERE status = 'queued'` changes a row; the other exits | 1 |
| The user cancels at the moment a worker claims (D-028) | Both are conditional updates on the row; if the cancel wins, the claim changes no row and the job exits; if the claim wins, the cancel finds `processing` and cancels with the credit released, and the worker sees it before opening the HTTP request or aborts it | 0 or 1 |
| Cancel while processing (call sent, no output accepted yet, D-028) | Credit released; the worker notices within about 1 s and aborts the HTTP stream; never a second call | 1 |
| Cancel and the first output chunk at the same moment (D-028 final) | The generation row lock decides (B2.1 step 10, linearization point): **simultaneous → the first-chunk acceptance wins** (accept granted the lock first, also while the cancel is still taking its user and wallet locks) → output received, so Case 2 (409 `output_started`, confirmation, charge only with `accept_charge`); only a cancel already holding the generation lock is processed first → the accept writes nothing, the delta is discarded, credit released. ~~cancel first wins the race~~ superseded | 1 |
| Confirmed cancel while streaming (D-028) | Credit charged; later deltas are discarded because every flush requires `status = 'streaming'` and the claim token; the stream is aborted | 1 |
| Job timeout, or worker killed mid-call (crash, out of memory, forced restart) | The heartbeat stops; the watchdog marks the generation Failed, releases the credit and frees the lease; any later delivery finds `failed` and exits | at most 1 |
| Crash after the claim, before the call marker | Watchdog: Failed, credit released. It is not re-queued, because a re-queue could race a slow original worker | 0 |
| Crash after the call marker | Whether the request reached Gemini can't be known, so the generation is Failed, the credit released, and the call is never sent again | at most 1 |
| Queue-wait deadline reached (`retryUntil`) | The job's `failed()` handler marks a still-queued generation Expired and releases the credit; any other state is left to the watchdog | 0 |
| Deploy or restart | `queue:restart` and `stopwaitsecs=200` let the running job finish; a killed run follows the watchdog row | at most 1 |

- *Claim token:* the claiming delivery stores a random `claim_token`, and every later write for that run (chunks, heartbeat, finalise) includes `WHERE claim_token = ?`. A stale worker that keeps running can't write into or finalise the generation after the watchdog has failed it.
- *Call marker:* `provider_call_started_at` is committed before the HTTP request is opened. Every recovery path checks it and never sends a second request once it is set.
- *Heartbeat:* written at every chunk flush and at least every 10 s while waiting for the first token. The longest silent stretch (first-token timeout 15–20 s, stream idle timeout 30 s) is below the 60 s watchdog limit, so a live worker is never declared dead.
- *No hidden retries:* the HTTP client for Gemini is configured with no automatic retries, and there is no retry middleware on the job.
- *Finalise is conditional:* the finalise transaction locks the generation row and commits only if it is still `streaming` with this run's `claim_token`; otherwise it writes nothing (this also covers deletion mid-stream, B1.4, and a cancel, B2.1 step 10).
- *Cancelling a running generation* **\[Confirmed v0.8: D-028; mechanism Technical decision D-028\]:** a cancel stops only that generation's work. The worker process is never killed, signalled or restarted for a cancel (no `queue:restart`, no process kill): the job closes the Gemini HTTP stream with the HTTP client's own abort mechanism, writes nothing more, deletes its lease and returns normally, so the same worker takes the next job. *Detection without Redis (database only)* **\[Confirmed v0.8: D-028 final\]:** the worker reads the generation status from MySQL (one primary-key read) right before opening the request and about once per second while waiting for Gemini's first chunk; if it finds `cancelled` it stops waiting and closes only that generation's HTTP stream. Waiting for the first chunk therefore needs a stream read that returns at least every second (a short read timeout or a progress callback) instead of blocking for the whole first-token timeout. After chunks begin there is **no separate status SELECT per chunk**: the cancel check rides on the existing accept and chunk-flush transactions (the HLD batches flushes about every 250 ms or 200 characters, so the check runs once per flush), each a short transaction that locks the generation row and writes only while it is `streaming` with this run's claim token (equivalently `UPDATE … WHERE id = ? AND status = 'streaming' AND claim_token = ?` with an affected-rows check). Zero rows → cancelled (or failed by the watchdog): discard the buffered text and stop. No database lock is ever held while waiting on Gemini network I/O. The database is the source of truth; even a late detection never stores, forwards or charges anything after the cancel. *Best-effort provider abort:* closing the connection does not guarantee that Gemini stops generating or counting tokens at once, and it is not claimed to; any provider token cost already incurred or still incurred is borne by the website. The attempt is recorded in `generation_attempts` with outcome `cancelled` (token counts may be unknown). The exact abort mechanism for Gemini's stream in PHP is verified in Stage C (G.3). A cancelled generation is never called again, so at most one Gemini call per generation still holds.

**Limitations, stated honestly:** at-most-once means a crash can turn a request into Failed even if Gemini finished it; the user sees that the generation stopped and that no credit was used, and may press Generate again, which is a new request. Gemini may count a call that the app records as Failed against the free-tier quota. The queue settings above only make duplicate deliveries rare; the guarantee itself comes from the claim and the call marker on the `generations` row, which is the single source of truth.

## C6. SSE streaming architecture

The queue worker and the SSE request are different processes, so they meet in a MySQL table: the worker appends numbered chunks in small batches, and the SSE endpoint polls for chunks newer than the last one it sent. **\[Recommended; satisfies the no-Redis, no-WebSocket constraints\]** Waiting and streaming are separate concerns: while a generation is queued, the browser polls a tiny status endpoint and holds no SSE connection; it opens the stream only once the worker has claimed the generation. **\[Technical decision v0.7: F-03\]**

Two connections are involved and they are independent: **worker ↔ Gemini** (decides the outcome) and **browser ↔ server** (only shows it). A broken browser connection ends at most one PHP-FPM request; it never touches the generation row, its credit or the worker. **\[Confirmed v0.8: D-021\]**

```mermaid
sequenceDiagram
  participant P as Gemini API
  participant Q as Queue worker
  participant DB as MySQL (generations, generation_stream_chunks)
  participant W as Status endpoint (web pool)
  participant S as SSE endpoint (PHP-FPM 'sse' pool)
  participant B as Browser
  loop while queued, every 2 s
    B->>W: GET /generations/{id}/status
    W->>DB: SELECT status by id and owner
    W-->>B: {status: queued}; logo and "Waiting…"
  end
  Q->>DB: claim (processing) and call marker
  B->>W: GET /generations/{id}/status
  W-->>B: {status: processing}
  B->>S: GET /generations/{id}/stream (last event id n: 0 on first open and after a refresh)
  S->>S: auth + owner check; still queued? send event: queued and close, browser resumes polling
  loop every 300–500 ms
    S->>DB: SELECT seq > n ORDER BY seq
    S-->>B: id: seq / event: chunk / data: text
  end
  P-->>Q: token deltas
  Q->>Q: buffer deltas
  Q->>DB: INSERT chunk (seq+1) every ~250 ms or ~200 chars
  Q->>DB: INSERT 'done' (or 'incomplete' / 'error') event
  S-->>B: event: done {content_id, content_html}
  S->>S: close stream
  B->>B: EventSource.close(), no reconnect after a final event
  B->>W: POST /generations/{id}/acknowledge
```

| Concern | Design |
| --- | --- |
| Queued status (no SSE) | GET /generations/{id}/status returns a few bytes from the web pool (C6.5), owner-checked (404 for anyone else). The Output Box polls it every 2 s \[Starting value\] while its generation is queued, stops when it becomes processing and then opens the stream, or shows the expiry or cancel result. Each poll is one primary-key read. Polling and reconnecting only read an existing generation id; they never POST, so they can never start a second generation \[Technical decision v0.7: F-03\]. Its rate limit is the separate tracking limiter (C6.5), not the 6/min generation limit \[v0.8: D-026\] |
| Storage / transport | `generation_stream_chunks` rows: (generation\_id, seq) primary key, event type, text payload. They are **temporary stream-event storage** that carries the stream to the browser and allows replay after a reconnect or refresh (C6.2). They are never a store of results, never content and never Content History: completed output lives only in `contents` **\[Confirmed v0.8: D-025\]** |
| Event types | *Stored and replayable:* `chunk` {text}, `done` {content\_id} (the endpoint adds `content_html` from `contents` when it sends it, so the editor needs no second request), `incomplete` {reason: `max_tokens`}, `error` {code, message}, `cancelled` {credit: `released` or `charged`} (written by the cancel transaction, D-028). *Sent but not stored:* `queued` (stream opened too early; the page goes back to polling), `reconnect` (connection-length hint, below) and `: ping` comments. There is **no snapshot event**: earlier text is only ever re-sent as its original events (C6.2) **\[Confirmed v0.8: D-025\]** |
| Chunk handling | Worker buffers tokens and flushes every \~250 ms or \~200 characters \[Starting values\]. Every piece of text Gemini sends is written while the generation is active; nothing is dropped or trimmed. The first flush is the accept transition (`processing → streaming`, B2.1 step 10); every flush is a short transaction that locks the generation row and writes only while it is `streaming` with this run's claim token, so nothing is stored after a cancel. That flush transaction is the worker's cancel check while streaming; there is no extra status query per chunk \[Technical decision D-028; D-028 final\] |
| Event ordering | `seq` is assigned by the single worker that owns the generation, strictly increasing; the cancel transaction appends its final `cancelled` event as the next `seq` under the same row lock (D-028); SSE reads `ORDER BY seq` |
| Reconnection | Each SSE event carries `id: seq`. The endpoint resumes after the last event id it is given, taken from the `Last-Event-ID` header or the `?last_event_id=` query parameter, whichever is larger. The page controls reconnects itself: on a stream error it closes the EventSource (stopping the browser's own retry) and reopens it on the C6.1 schedule with `?last_event_id=` set to the last seq it applied, because a newly created EventSource cannot send the `Last-Event-ID` header. The server still sends `retry: 2000` for browsers that retry on their own \[Technical decision v0.8: D-021\] |
| Duplicate prevention | The client tracks the last seq it applied per generation and ignores anything ≤ it. Worker writes are idempotent per (generation\_id, seq). After a refresh the page starts again from 0 and receives a full replay (C6.2) |
| Authorization | Session cookie (same origin). The status, stream and acknowledge endpoints load the generation and check `user_id`; everyone else, admins included, gets 404 **\[G-9\]** |
| Connection length | Each SSE request ends itself after \~60 s \[Starting value\] with a `reconnect` event; the page reopens the stream at once with `?last_event_id=`. This rollover is **not** a lost connection and starts no deadline |
| Keep-alive | A comment line (`: ping`) every 15 s keeps proxies from closing idle streams while waiting for the first token (queued generations hold no stream) |
| Nginx / PHP | Location block for the stream route with `fastcgi_buffering off`, header `X-Accel-Buffering: no`, `fastcgi_read_timeout` > 60 s; no output compression; session closed early (`session_write_close`) |
| Separate FPM pool | An `sse` pool with `pm = ondemand`, `pm.max_children = 3` \[Starting value for 1 GB\]. With two generation workers at most two generations stream at the same time; queued and background generations hold no stream (C6.4), so normally at most two streams are open, and the third process covers reconnect overlap and short replays after a refresh \[v0.8: D-023\] |
| Completed | `done` {content\_id} is written in the same transaction that saves the content and finalises the credit |
| Cancelled | `cancelled` {credit} is written in the cancel transaction; the stream sends it and closes. The page that cancelled already has the result from the cancel response; any text it received stays in the current view, is not saved and is not restored after a refresh **\[Confirmed v0.8: D-028; event Technical decision D-028\]** |
| Incomplete | `incomplete` {reason: `max_tokens`} is written with the status change and credit release. The browser keeps the text it already received, read-only, with the notice and **Copy** / **New generation** buttons. It lives only in that page view and is not restored after a refresh **\[Confirmed v0.4: G-33.1, G-33.2; v0.8: D-025\]** |
| Failed | `error` {code, message} is written with the credit release. The browser **keeps** any text it already received under the failure message; the text is not saved and not restored after a refresh **\[Confirmed v0.8: D-025, replaces G-33.3\]** |
| Navigate away and back, refresh | The page receives the tracked generations and the Output Box owner (C6.3) and restores the owner as described in A6 U2 **\[Confirmed v0.8: D-024, D-025, replaces the v0.4 rule\]** |
| Cleanup | Replay window and purge in C6.2 **\[Confirmed v0.8: D-025, replaces F-09\]** |

**Why DB polling rather than files:** writing chunks to a local file would avoid DB writes, but it ties the design to one server and needs its own locking and cleanup. At MVP volumes (a few concurrent streams), a few small DB reads per second per stream is cheap. If load grows, the same interface can switch to Redis pub/sub later without changing the browser. \[Recommended\]

### C6.1 Browser connection states and the 60-second deadline

The browser connection state belongs to the page only. It is never stored on the generation, never sent to the server and never changes the generation's status or credit. **\[Confirmed v0.8: D-021\]**

```mermaid
stateDiagram-v2
  state "Connection Lost" as Lost
  [*] --> Connected: status or stream answered
  Connected --> Reconnecting: a request fails or the stream drops without a final event (loss time saved)
  Reconnecting --> Connected: an attempt succeeds (loss time cleared, missing events replayed)
  Reconnecting --> Lost: 60 s after the loss time, no attempt succeeded
  Lost --> Connected: a later background check succeeds
  Connected --> [*]: final outcome received
```

- *What counts as a lost connection* \[Technical decision v0.8\]: a network error, a request that takes longer than 10 s \[Starting value\], HTTP 5xx, HTTP 429 from the tracking limiter, or a stream that closes without a final event or a `reconnect` hint. Not a lost connection: the 60 s `reconnect` rollover, leaving the page, HTTP 401/419 (the session ended: the normal login redirect applies) and HTTP 404 (the generation no longer exists for this user: tracking stops and the Output Box is cleared).
- *Loss time:* the moment of the first failed request for that generation. It is saved per generation id in the tab's `sessionStorage`, so a refresh in the same tab continues the same deadline, and it is cleared after a successful attempt or once the final outcome is known. If storage is unavailable, it is kept in memory only, and a refresh then restarts the deadline (accepted limitation). `sessionStorage` is used rather than `localStorage` because the deadline describes this tab's connection; another tab has its own connection. \[Technical decision v0.8\]
- *Attempt schedule:* attempts are made at loss time + 2, 6, 14, 30 and 60 s, which are the approved waits of 2 → 4 → 8 → 16 → 30 s. Because the times are anchored to the loss time, a refresh simply makes one attempt when the page loads and then continues with the next remaining time. An attempt is one status check; if the generation is processing or streaming and its Output Box is on screen, a successful check is followed by reopening the stream with `?last_event_id=`. The same schedule is used whether the loss happened while queued (status polling) or while streaming; the separate 1 / 2 / 4 s status retries proposed earlier are folded into it. \[Confirmed v0.8: D-021; anchoring Technical decision v0.8\]
- *Deadline:* when the loss time + 60 s passes without a successful attempt, the page shows Connection Lost at once: the text already received stays, the message "We lost the connection to this generation. If it finishes, you'll find it in your Content History." is shown, and Generate and Cancel **stay disabled**, because the generation may still be running (A6 U2). **\[Confirmed v0.8: D-028, replaces "Generate is enabled" at the deadline\]** An attempt still in flight at that moment that then succeeds simply reconnects.
- *After the deadline:* the page keeps checking the generation's status every 30 s \[Starting value\] (status only, no stream) until a check succeeds, the generation ends, the page is closed or the generation is no longer tracked. Besides the 30 s timer, the page checks at once when the browser reports it is online again (`online` event) or the tab becomes visible again \[Technical decision D-028\]. On success: still active → the stream reopens if the Output Box is on screen, and Cancel is available again; ended → the final outcome is shown in the panel and Generate is enabled again. On pages without an Output Box the outcome is handled in the background (C6.4).
- *Never:* a lost connection or exhausted attempts never mark the generation Failed, never cancel or stop it, never release or charge credit, never clear the received text and never send a new `POST /generations`. While the connection is lost Cancel is disabled; it becomes available only after a status check or stream reconnect has succeeded (D-028). Only a final status from the server (`error` event or a `failed` status) means Failed. **\[Confirmed v0.8: D-021\]**

### C6.2 Stream-event replay and retention

`generation_stream_chunks` holds every event of a generation, in `seq` order, for two purposes only: delivering the stream, and replaying it after a reconnect or a refresh without creating another generation. It is not the same as saving content: only a Completed generation creates a `contents` row (B4.1). **\[Confirmed v0.8: D-025\]**

- *Retention:* while a generation is active, all its events are available. After it ends, its events stay replayable for **10 minutes from `ended_at`** \[Starting value\]. The stream endpoint enforces the window from `ended_at` itself, so it does not depend on when rows are physically deleted. The scheduled purge (every 10 minutes, in batches) deletes the events of generations whose `ended_at` is more than 10 minutes old. Deleting the content (B4.3) or the account (B1.4) deletes the events at once.
- *After the window* only replay availability has ended. The generation keeps its real final status; a Completed generation's output stays available in Content History, and Failed or Incomplete partial text no longer exists anywhere. Replay expiry is not a generation status (B2.1). **\[Confirmed v0.8: D-025\]**
- *What the stream endpoint sends* \[Technical decision v0.8 for the mechanics\]:

| Generation when the stream is requested | Last event id 0 (first open, refresh, navigating back) | Last event id n ≥ 1 (reconnect within the same page view) |
| --- | --- | --- |
| Queued | `queued`, then close (page polls status) | Same |
| Processing or streaming | **Every stored event from seq 1 in order**, then live events | Events with seq > n, then live events |
| Completed, inside the window | Every stored event from seq 1, ending with `done` | Events with seq > n, ending with `done` |
| Completed, after the window | Only `done` {content\_id, content\_html}, built from the `generations` and `contents` rows | Same |
| Failed or Incomplete, inside the window | **Only the final event, no text** (partial text is never restored after a refresh) | Events with seq > n, then the final event (the page already shows the earlier part) |
| Failed or Incomplete, after the window | Only the final event, built from the `generations` row | Same (the page keeps the text it already has) |
| Cancelled | Only the final `cancelled` event, no text (cancelled partial text is never restored, D-028) | Same |
| Expired | Closes at once; the page uses the status endpoint | Same |

Two different things happen after a refresh, and they must not be confused **\[Confirmed v0.8: D-025, D-027 Q6; replaces the v0.8 draft's "about 2 s" browser pacing\]**:

- **Stream replay (server):** retrieving the previously stored events and sending them to the browser.
- **Typing effect (browser):** showing text that the page has already received progressively in the Output Box.

*Stream replay: immediate, ordered, no artificial delay* **\[Confirmed v0.8: D-027 Q6\]:**

- The endpoint reads the stored events with `seq` greater than the last event id it was given (0 after a refresh) **in one ordered read** (in batches of a few hundred rows for a very long output \[Technical decision v0.8\]) and writes each one at once as its own SSE event with its original `id: seq` and type, flushing as it goes. It **never waits between replayed events**: no sleep, no 2-second gap, no pacing of any kind on the server. This also holds the `sse` process for as short a time as possible.
- Sequence and order are preserved exactly; no event is merged, split, rewritten or summarised, and no event ever contains the whole earlier text (there is no snapshot event).
- When the stored backlog has been sent, the same request continues with the normal live loop (C6: poll every 300–500 ms for `seq > last sent`), so events written after the replay started follow without a gap or a duplicate. If the generation ends meanwhile, its final event is sent like any other.

*Typing effect: progressive display in the Output Box* **\[Confirmed v0.8: D-027 Q6; timing values Technical decision v0.8, Starting values\]:**

- *One reveal buffer per Output Box record.* Every applied event (replayed or live) appends its text, in `seq` order and after the duplicate check (`seq` ≤ last applied is ignored), to the record's **received text**. The panel displays only the part up to a **reveal cursor**, which only moves forward. Replayed and live text use the same buffer and the same path, so new events that arrive while the replayed text is still being typed simply wait behind it: nothing is lost, duplicated, reordered or mixed, and the change from replay to live is seamless.
- *Speed.* Each animation frame (`requestAnimationFrame`) moves the cursor by at least the base speed of about **250 characters per second** (about 4 per frame at 60 fps), and faster when needed so that the current backlog is cleared within a catch-up limit: **3 s for the backlog restored after a refresh or navigation back**, and **0.5 s during live streaming** (live text never lags more than about half a second behind what was received). A short replay therefore types out at the base speed; a long one speeds up and still finishes within about 3 s. Text is revealed whole characters at a time (never splitting a Burmese or emoji code point) and the formatted Markdown is rendered from the revealed part.
- *No delay of the data.* The animation only affects what is drawn. Status, `lastSeq`, the received text, acknowledgement, credit display and the Generate-button rules always follow the events as they arrive, never the cursor.
- *Final outcome.* When the final event (`done`, `incomplete` or `error`) has been applied, the panel keeps typing until the cursor reaches the end of the received text, then switches to the final view: Completed loads the editor with the server's `content_html` and shows "Saved to your Content History."; Incomplete, Failed and Cancelled show their notice under the fully revealed partial text, with **Copy** copying the full received text (Cancelled: D-028).
- *Where it applies.* The live stream of the Output Box generation; the replay of a processing or streaming owner after a refresh or navigation back; and the in-view partial text of a generation that then ends Failed, Incomplete or Cancelled. It does **not** apply to a Completed owner loaded after a refresh (saved content, shown at once in the editor), to Failed, Incomplete or Cancelled owners after a refresh (nothing is restored), or to background generations (no text in the browser).
- *Reduced motion.* When the user's system asks for reduced motion (`prefers-reduced-motion: reduce`), the typing effect is turned off: each event's text is shown as soon as it is applied, so a restored backlog appears at once. This is an accessibility exception to "progressively", not a different data path.
- *Hidden tab.* Browsers pause animation frames in a hidden tab; the cursor waits and, when the tab is visible again, the backlog is cleared within the catch-up limit.
- *Screen readers.* The text region is marked busy while typing and is not announced character by character; the final status line is announced once.
- *Starting a new generation* (possible only after the previous one has ended, D-028) drops the old record's buffer and cursor (C6.3); an older generation's text is never typed into a newer generation's panel.
- *Trade-off:* a long restored output takes up to about 3 s to finish typing instead of appearing at once, and the same events are read again from MySQL on every refresh. In return there is one rendering path and one event format, so the sequence and duplicate rules stay unchanged; the server is never slowed down by the animation.

### C6.3 Page data and Output Box ownership

The frontend keeps generation records by id in the app-level tracker (the user's active generation and unacknowledged outcomes), never a single page-local `activeGeneration`. **\[Confirmed v0.8: D-024; simplified by D-028\]** Field names below are **\[Technical decision v0.8\]** prop contracts for Stage D; the A5.3 preview still uses the v0.7 shape (`activeGeneration`, `lastCompleted`, `lastDidNotComplete`) until its rework.

- *Shared prop on every page for a logged-in user* (`generationTracking`, from the Inertia shared data): `active`, the user's active generation (at most one, D-028) as `{id, status, created_at}` or null, and `notices`, final outcomes not yet acknowledged that ended in the last 24 hours \[Starting value\] as `{id, status, ended_at, content_id}`. It contains no prompt and no text. One indexed query per page load.
- *Generate and Dashboard page props:* `outputOwner`, the user's **newest generation** (`{id, status, created_at, ended_at, replay_available}` or null), and `ownerContent`, its content when the owner is Completed and the content still exists.
- *Owner rule:* the newest generation owns the Output Box; ownership only moves forward. With one active generation per user (D-028) this means: an active generation is always the owner (also after a lost connection, after the 60-second deadline and after a refresh, when its text is replayed); a new generation can become the owner only after the previous one has ended; an owner that ended Failed, Incomplete or Cancelled leaves the panel empty after a refresh.
- *In the open page:* the owner is the generation this page started most recently, or the `outputOwner` it loaded with. Each tracker record has its own id, sequence counter and session token, and events are only ever applied to the record they belong to. Starting a new generation (only after the previous one ended) drops the previous record's text buffer in the browser.
- *Several tabs:* the limit is per user, so a generation started in another tab blocks Generate here too. This tab learns about it from the `generationTracking` prop at its next page visit, or from the HTTP 409 `generation_active` answer (which carries the active generation's id) if the user presses Generate; the tracker then adds it, it becomes this tab's Output Box owner (it is the newest generation) and it is restored as after a refresh. \[Technical decision D-028\]
- *Leaving the page* (Inertia navigation) closes the Output Box's stream; the tracker keeps following the generation by status. Coming back is handled like a refresh: the owner is restored from the server, a processing owner by full replay. Leaving is not a lost connection and starts no deadline.

### C6.4 Background tracking and notifications

**\[Confirmed v0.8: D-024; mechanism Technical decision v0.8\]**

- *Where:* the app-level tracker (C1) runs at the app root, so it exists on every page a logged-in user sees, survives Inertia navigation and merges the `generationTracking` shared prop on every visit.
- *How background generations are followed:* by status checks only, every 10 s while the tab is visible and every 30 s while it is hidden \[Starting values\]. They hold no stream and no text.
- *Acknowledge, then toast:* when a background generation reaches a final status, or when `notices` lists one, the tracker first calls `POST /generations/{id}/acknowledge`. The server sets `outcome_acknowledged_at` with `UPDATE … WHERE outcome_acknowledged_at IS NULL` and answers `{first: true}` only to the request that changed the row. The toast is shown only on `first: true`, so each outcome is announced once across tabs, devices and later visits. If the call fails, it is retried with the C6.1 schedule, so a toast may come late but never twice.
- *Shown in the panel = acknowledged silently:* when the Output Box shows a final outcome (or a Cancel the user pressed), the page acknowledges it without a toast.
- *Closed browser or navigation away:* the worker finishes regardless. On the next page load `notices` lists every unacknowledged outcome of the last 24 hours, and the same acknowledge-then-toast step runs. Older unacknowledged outcomes are not announced; completed ones are still in Content History.
- *Toasts* **\[Confirmed v0.8: D-027 Q3\]:** one per outcome, with the texts of the A6 U2 message table: Completed (success, with an **Open** action to `/content/{id}`), Failed (error), Incomplete (warning) and Expired (warning, Queue Wait Expiry). They replace the shared v0.4 text "Your last generation didn't complete. No credit was used.", so a queue expiry is never reported as a failure and a failure never as a connection problem. Cancelled produces no toast (acknowledged when the cancel is made, B2.1 step 10). The same toasts are used for an owner outcome that ended while the page was closed and was never shown (A6 U2 "Navigating away and back").
- *No Cancel for background generations* **\[Technical decision v0.8, kept by D-028\]:** a background record (the user's active generation while the user is on a page without an Output Box) has no visible surface apart from toasts, so Cancel is offered only in the Output Box (Generate page or Dashboard Quick Generate). The cancel endpoint accepts any active generation of the owner, so a later UI can add a Cancel action without backend changes.
- *Isolation:* a background toast never changes the Output Box. A background Completed generation is saved to Content History with its original prompt by the worker, exactly like any other (B4.1). On the Dashboard, a background completion triggers an Inertia partial reload of the stats and Recent Content.
- *Privacy:* the acknowledge endpoint is owner-only (404 for others, admins included, G-9), and notices carry no prompt or text.
- *Trade-off:* one extra column, one small write per finished generation and one small query per page load, in exchange for exactly-once notices that also work after the browser was closed. Without the server-side acknowledgement, two tabs or devices would both show the toast, and a closed browser would miss it.

### C6.5 Status checks and load

Status checks are not AI generation requests. They never count against the 6/min generation limit, which stays on `POST /generations` only. **\[Confirmed v0.8: D-026\]**

- *Response:* `{id, status, ended_at, replay_available, content_id, failure_code, failure_message}`, a few dozen bytes from one primary-key read with the owner check. It never contains output text, so polling is cheap; text travels only through the stream.
- *Polling plan* \[Starting values\]:

| Situation | Requests |
| --- | --- |
| Output Box generation queued | Status every 2 s |
| Output Box generation processing or streaming | No polling; the stream carries everything |
| Reconnecting | The C6.1 attempts only (5 in 60 s) |
| Connection Lost after the deadline | Status every 30 s |
| Background generation | Status every 10 s (tab visible) or 30 s (tab hidden) |

- *Separate tracking limiter:* `GET /generations/{id}/status`, opening the stream, `POST /generations/{id}/acknowledge` and `POST /generations/{id}/cancel` share one limiter keyed by user id, **120 requests per minute** \[Starting value\] (replaces the v0.7 60/min status limit). A tab with a queued owner makes about 30 status requests a minute and two such tabs about 60 (one active generation per user, D-028), so normal use stays well below it, while a runaway script is still stopped. A 429 is treated as a connection problem: the page waits for `Retry-After` and the C6.1 rules apply, never Failed.
- *Why this approach:* it reuses the v0.7 status endpoint unchanged, only the visible generation polls fast, and two generations polling every 2 s (the 60/min collision found in the 2026-11-27 audit) no longer happens. *Trade-off:* one request per generation per tick. If measurements show too many requests, a batched `GET /generations/status?ids=` for all tracked ids is the upgrade path with the same response shape.

## C7. Auth, caching, integrations, security, logging and deployment

### C7.1 Authentication and authorization

- **Fortify** (headless) for login, registration, email verification, password reset, password confirmation; all its views render the one Inertia `Auth` page in the right mode. **Socialite** for Google. **\[Confirmed\]**
- **Database session driver**, so all sessions of a user can be deleted on suspension, password change, deletion. Cookies: `Secure`, `HttpOnly`, `SameSite=Lax`; session id regenerated on login. \[Recommended\]
- **Authorization:** route groups with middleware `auth`, `verified` (generate, checkout), `not-suspended`, `role:admin`, `maintenance-readonly`; Policies for Content, Tone, Generation; Admin controllers behind `role:admin` only.
- **Admin 2FA** is optional for every admin account (G-22 as revised by D-040): Fortify's TOTP two-factor with confirmation step, encrypted secret, 8 single-use recovery codes (stored encrypted), the EnsureTwoFactorComplete middleware on admin-account requests while 2FA is on (also after Google sign-in), a superadmin-only switch-off after password confirmation, challenge rate limiting, no remember-me cookie issued to or accepted for admin accounts (F-07), and an Artisan reset command for lost devices. Ordinary users have no 2FA.

### C7.2 Caching (Laravel database cache)

| Data | Key | TTL | Invalidated by |
| --- | --- | --- | --- |
| Settings (all) | `settings:v{n}` | 1 h | Any settings save (version bump) |
| Landing catalog (active categories + templates, public fields only) | `landing:catalog` | 1 h | Template/category model events |
| Active credit packages | `landing:packages` | 1 h | Package model events |
| Active system tones | `tones:system` | 1 h | Tone model events |
| User's custom tones | `user:{id}:tones` | 10 min | That user's tone changes |
| User dashboard stats | `user:{id}:stats` | 60 s | Generation completed, ledger change |
| Admin dashboard range stats | `admin:stats:{range}` | 60 s | Time only |
| Provider health summary | `providers:health` | 10 s | Health state change |

- Content history results are **not** cached. With a database cache, a cached page costs a DB read anyway, and caching would risk showing stale lists right after an edit or delete. Good indexes (`user_id, created_at`) are the better tool. \[Recommended, deviation explained\]
- User-specific keys always include the user id; shared keys contain only public data. No cached value ever mixes users. **\[Confirmed\]**
- The database cache table will see writes from rate limiters too; it is pruned by Laravel's expiry and a daily cleanup.

### C7.3 External service integrations

| Service | Used for | Direction | Failure handling |
| --- | --- | --- | --- |
| Google Gemini API (only AI provider at launch) | Text generation | Outbound streaming HTTPS from the generation worker | One call per request; health and cooldown decide when the call is sent; Incomplete or Failed without charge |
| Stripe | Checkout Sessions and payment webhooks; no refund handling in the MVP (Test Mode now; Live Mode by configuration, C7.7) | Outbound + signed inbound webhook | Pending until webhook; Stripe retries failed webhooks |
| Google OAuth | Sign-in, Google re-authentication before deletion | Redirect + callback | Toast "Google sign-in failed, try again" |
| SMTP (configured in `.env`; sender name and address from Settings, D-037) | Verification, reset / set password, email change, payment receipt, Test Email | Outbound, queued on `default` | Queue retries with backoff; failures logged as Error |

### C7.4 Security architecture

- **Never trust the client** for balance, prices, role, or generation state; all computed on the server. **\[Confirmed\]**
- **Rate limits \[Starting values\]:** login 5/min per email+IP; register 3/hour per IP; forgot password 3/hour per email; verification resend 1/min; contact form 3/10 min per IP; generation 6/min per user (`POST /generations` only); generation tracking (status, stream opens, acknowledge, cancel) 120/min per user, a separate limiter (C6.5, v0.8); checkout 5/min per user.
- **Idempotency:** `client_request_id` on generation; unique reservation per generation; unique ledger references; Stripe event table; Stripe idempotency keys on session creation.
- **XSS:** AI output and edited HTML are sanitised server-side with HTMLPurifier (allow-list) before storage; streamed Markdown is sanitised with DOMPurify in the browser; a Content-Security-Policy header limits scripts to the app's own origin and Stripe.
- **CSRF:** standard Laravel protection for all Inertia forms; only the Stripe webhook is exempt, and it is verified with the webhook signing secret. **\[Confirmed\]**
- **Secrets:** `.env` outside Git; provider keys encrypted in the DB with `APP_KEY`; SMTP credentials stay in `.env` (D-037). Losing or rotating `APP_KEY` makes the encrypted keys unreadable, so back up `APP_KEY` separately and securely.
- **Prompt injection:** the platform instruction tells the model to treat the user topic as content, not instructions; template system prompts are never sent to the browser.
- **Suspicious activity \[Recommended, light\]:** log repeated failed logins, many registrations from one IP, repeated rate-limit hits, and webhook signature failures as Warning; the admin sees them in the error log.
- **Admin actions** are audited with before/after values; passwords, keys and tokens are redacted before logging. **\[Confirmed\]**

* **No admin access to user content (G-9):** prompts and generated text are read only through owner-scoped queries guarded by `ContentPolicy` / `GenerationPolicy`. Admin controllers use dedicated metadata queries and API resources that never select `prompt`, `title`, `content_html` or `content_text`; a test fails the build if any admin response contains those fields. Logs, error records and Stripe metadata never contain prompts or outputs. **\[Confirmed v0.4\]**
* **Privileged role safety (G-21, D-039):** a superadmin is created only with `app:create-superadmin`; no UI or command changes a role or removes a superadmin. **\[Confirmed v0.8: D-039\]**
* **Settings input:** support email must be a valid address; social links must be `https://` URLs and are rendered with `rel="noopener noreferrer"`. \[Recommended\]

### C7.5 Error handling and logging

- Laravel's logger writes daily log files (Info+). An `ErrorReporter` also records Warning+ events in `error_logs`, grouped by a fingerprint (class + message pattern + location) with count, first and last seen, so recurring problems show as one row in Admin Activity Logs → System Errors (G-2). **\[Confirmed categories and levels\]**
- Categories: Application, Authentication, Payment, AI Provider, Generation. Levels: Info, Warning, Error, Critical.
- Redaction: request bodies are never logged whole; known secret fields (password, token, key, authorization) and prompt or content text are stripped. **\[Confirmed\]**
- Critical events (ledger mismatch, all Gemini models unhealthy or the API key rejected, webhook signature failures in a row, SMTP down) email all active admins (G-27, Confirmed v0.5). Only Critical records send email; Info, Warning and Error never do. A separate AlertNotifier reacts to new Critical records, so logging and alerting stay independent. It sends one email per error fingerprint, then waits a 60-minute cooldown \[Starting value\] during which repeats only increase the counter; if the problem is still occurring after the cooldown, one follow-up email includes the count. Emails are queued; if sending fails, the failure is logged without triggering another alert.

### C7.6 Deployment architecture (training: $6 droplet)

The training deployment runs on one **DigitalOcean $6/month Basic droplet: 1 vCPU, 1 GB RAM, 25 GB SSD**. Production, a larger server and who deploys it are outside the current build and are described as a future plan in C10. **\[Confirmed v0.2\]** Every setting below is a conservative **\[Starting value\]** to measure and adjust.

```mermaid
flowchart TB
  DNS[Custom domain DNS] --> NG[Nginx :443, 1 worker, Let's Encrypt via Certbot auto-renew]
  NG --> WEB[PHP-FPM 'web' pool, ondemand, max 4]
  NG --> SSE[PHP-FPM 'sse' pool, ondemand, max 3]
  SUP[Supervisor] --> QW[queue:work generations × 2]
  SUP --> QD[queue:work default × 1]
  CRON[cron * * * * *] --> SCH[artisan schedule:run]
  WEB --> MY[(MySQL 8, 128 MB buffer pool)]
  SSE --> MY
  QW --> MY
  SWAP[1 GB swap file, safety net only]
  MON[DigitalOcean Monitoring agent + alerts]
```

**Memory budget (approximate, to verify with `free -m` under load)**

| Component | Setting | Approx. RAM |
| --- | --- | --- |
| OS, sshd, DigitalOcean agent, cron | Ubuntu LTS, no extra services | 120–150 MB |
| Nginx | `worker_processes 1`, `worker_connections 512` | 10–20 MB |
| MySQL 8 | See MySQL settings below | 250–350 MB |
| PHP-FPM `web` pool | `pm = ondemand`, `pm.max_children = 4`, `pm.process_idle_timeout = 10s`, `pm.max_requests = 300`, `memory_limit = 128M` | 0–200 MB (≈ 40–50 MB per active child) |
| PHP-FPM `sse` pool | `pm = ondemand`, `pm.max_children = 3`, `request_terminate_timeout = 75s` | 0–120 MB |
| OPcache | `opcache.memory_consumption = 64`, `opcache.validate_timestamps = 0` (reset on deploy) | \~64 MB shared |
| Queue workers | 2 × generations + 1 × default (v0.8: D-023), `memory_limit = 128M`, recycled by `--max-jobs` / `--max-time` | 150–210 MB (≈ 50–70 MB each) |
| **Peak total** |  | **\~900–1,070 MB** |

This is close to or slightly above 1 GB at peak, so a **1 GB swap file** (`vm.swappiness = 10`) is recommended as a safety net against the out-of-memory killer, not as working memory. No Redis, no Inertia SSR Node process and no headless browser run on this server. \[Recommended\] The second generation worker adds about 50–70 MB; whether the 1 GB droplet is enough with it must be measured under load. If free memory stays below \~150 MB, the first step is lowering the `web` pool to `pm.max_children = 3`; a larger droplet is the owner's decision (D-017).

**Two workers on 1 GB: configured, verified only by measurement** **\[Confirmed v0.8: D-027 Q5\]**

- The owner chose **2 generation workers on the current 1 GB droplet**. The configuration allowing it is not proof that the server can carry it: until RAM, CPU and swap have been measured under load, two workers count as *configured, not verified*.
- *What to measure* during testing, with two generations streaming at the same time plus normal page views (C9 load test): `free -m` (used, available, swap used), swap activity (`vmstat 5`: `si` / `so`), CPU (`htop`, load average), out-of-memory kills (`dmesg`), MySQL connection count, queue length and generation latency. Pass guide \[Starting values\]: available memory stays above \~150 MB, swap is not used continuously (no sustained `si` / `so`), no OOM kill, CPU below \~90 % except short peaks.
- *Where:* first against a copy with the fake AI driver (C9), then a short check on the real training droplet when it exists. Anything on a real server is done or approved by the owner (D-017); Claude only prepares the commands and reads results the owner shares.
- *If the measurements fail:* first the in-app levers (lower the `web` pool, then the `sse` pool, then worker `--max-jobs`), then report to the owner. **No server is upgraded automatically**; a larger droplet, or dropping back to one generation worker, is the owner's decision.
- The results and their date are recorded in `docs/CURRENT_STATUS.md` and repeated in the D-016 pre-production gate.

**Two generation workers: operational notes \[Confirmed v0.8: D-023; values Technical decision v0.8\]**

- *Supervisor:* one program for the `generations` queue with `numprocs=2` (process names numbered), each process running `php artisan queue:work database --queue=generations --timeout=180 --max-jobs=200 --max-time=3600`, with `stopwaitsecs=200`; the `default` worker stays a separate program with one process and `--sleep=2`. This is the intended configuration only: no Supervisor or deployment file is part of the repository yet, and nothing is changed on any server (D-017).
- *Timeouts unchanged per worker:* job 170 s, worker 180 s, `retry_after` 240 s (C5). Each worker handles one job at a time, so two workers mean at most two generations processing at once; the per-model `max_concurrency` of 2 enforces the same limit through leases.
- *CPU (1 vCPU):* a generation worker spends most of its time waiting for Gemini; its own work is parsing deltas and writing a chunk row about every 250 ms. Two of them, plus the SSE polling of two streams, are expected to be light, but this is an estimate: measure CPU with `htop` during a test with two parallel generations (above).
- *Database connections:* each worker holds one MySQL connection, so peak use is about web 4 + sse 3 + workers 3 + scheduler 1–2 ≈ 12, well under `max_connections = 30`.
- *Deploys:* `queue:restart` lets both generation workers finish their current job before reloading.

**MySQL 8 settings for 1 GB** (`/etc/mysql/mysql.conf.d/zz-small.cnf`):

```text
innodb_buffer_pool_size = 128M
innodb_log_buffer_size  = 8M
max_connections         = 30
performance_schema      = OFF
table_open_cache        = 400
tmp_table_size          = 16M
max_heap_table_size     = 16M
skip-log-bin                        # MySQL 8 writes binary logs by default; they fill a 25 GB disk
slow_query_log          = ON
long_query_time         = 1
```

**Resource monitoring \[Recommended\]**

- **DigitalOcean Monitoring agent** (droplet graphs) with alert policies: memory > 85% for 5 min, CPU > 90% for 10 min, disk > 80%.
- **On the server:** `free -m`, `htop`, `df -h`, `supervisorctl status`, MySQL slow query log, `journalctl` size capped (`SystemMaxUse=200M`).
- **Logs:** Laravel `daily` channel kept 7 days; Nginx logs rotated by `logrotate` (7 days, compressed).
- **In the app:** Admin Dashboard (active generations, queue length) and AI Providers → Monitoring.
- **What to watch first:** swap in use for long periods, out-of-memory kills in `dmesg`, MySQL connection errors, queue length growing. Any of these means reducing pool sizes or moving to a larger droplet.

**Manual deployment steps** **\[Confirmed sequence, adjusted for 1 GB\]**:

1. **On your own computer:** `npm ci && npm run build` and copy `public/build` to the server with the release (e.g. `rsync`). Building Vite assets on the droplet can run out of memory.
2. SSH into the server; `cd` to the app directory.
3. Take a quick DB backup (`mysqldump --single-transaction`).
4. `php artisan down --retry=30` only if the release has migrations that are not backward-compatible; otherwise skip.
5. `git pull` the release tag and upload the built assets.
6. `composer install --no-dev --optimize-autoloader` (with the swap file active).
7. `php artisan migrate --force`.
8. `php artisan optimize` (config, routes, views, events cached).
9. `php artisan queue:restart` (workers finish their current job, then reload); reload PHP-FPM (also clears OPcache).
10. `php artisan up`; check the home page, login, a test generation, Admin Dashboard, `supervisorctl status` (two `generations` processes and one `default`), `free -m`, and the HTTPS certificate.

### C7.7 Environment configuration (Test and Live Mode)

Everything that differs between the portfolio (Test Mode) environment and a future production (Live Mode) environment is configuration, so moving to Live Mode needs new environment values, Stripe credentials and a webhook endpoint, not a code rewrite, as long as the payment flow and business rules stay the same. **\[Confirmed v0.3: G-31\]**

| Setting (`.env`) | Portfolio / training value | Future production value | Notes |
| --- | --- | --- | --- |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | `production`, `false`, portfolio domain | `production`, `false`, production domain | Debug is off on any public server |
| `STRIPE_MODE` | `test` | `live` | Read by the app to check webhook `livemode` and to show or hide the test-payments notice |
| `STRIPE_KEY`, `STRIPE_SECRET` | `pk_test_…`, `sk_test_…` | `pk_live_…`, `sk_live_…` | The app refuses to boot if the key prefix doesn't match `STRIPE_MODE` \[Recommended\] |
| `STRIPE_WEBHOOK_SECRET` | Secret of the **test** webhook endpoint | Secret of the **live** webhook endpoint | Each Stripe mode has its own endpoint and secret |
| `STRIPE_CURRENCY` | `usd` | `usd` | Confirmed USD only |
| `GEMINI_MAX_OUTPUT_TOKENS` (optional override) | Developer value | Developer value | Default comes from `config/ai.php` per model (G-32) |
| `GENERATION_RATE_PER_MINUTE` | 6 | Reviewed for production | Developer config |
| `DB_*`, `MAIL_*`, `APP_KEY` | Portfolio values | Production values | SMTP comes from `MAIL_*`; the Settings sender name and address override `MAIL_FROM_*` (D-037); `APP_KEY` must be backed up |

**Separation rules \[Recommended\]:**

- **Separate credentials and secrets:** test and live keys are never in the same `.env`; live secrets never go into Git, test fixtures or the portfolio server.
- **Separate data:** every payment and webhook record stores `livemode`. Production should start from a **fresh database** (or at least without test payments, ledger purchase rows and test users), so test purchases never look like real revenue.
- **Same protections in both modes:** signature verification with the mode's webhook secret, the `livemode` check, the unique webhook event table and locked, idempotent crediting run identically in Test and Live Mode.
- **Credits only after Stripe confirms the payment** (verified webhook or reconciliation, D-063) in both modes; the success redirect never adds credits.
- **Switching checklist (future):** activate the Stripe account for live payments, create the live webhook endpoint for the production URL, set the live values above, re-check the packages and prices in Admin, run one small real purchase, confirm the webhook and ledger, then remove test data. Business rules and code stay unchanged.

## C8. Export (TXT only)

TXT is the only export format in v0.2; PDF export and sharing were removed. **\[Confirmed v0.2\]** A `TxtExporter` converts the stored sanitised HTML to plain text (headings on their own lines, `-` and `1.` list markers, links as `text (url)`), normalises line breaks, and returns it as a UTF-8 download with a BOM-free `text/plain; charset=utf-8` header so Burmese displays correctly. Nothing is written to disk or cloud storage, and no heavy rendering library or headless browser is needed, which also suits the 1 GB droplet. \[Recommended\]

## C9. Testing strategy

Tests concentrate on money, concurrency and streaming, because those are where silent bugs cost users credits. **\[Confirmed scope\]**

| Test type | Tool | Must cover |
| --- | --- | --- |
| Backend unit | Pest / PHPUnit | PromptBuilder; Gemini finish-reason mapping (STOP, MAX\_TOKENS, safety/policy reasons, OTHER, missing); outcome classification; error classification; health state machine; cooldown math; rate-window counting; TxtExporter (incl. Burmese) |
| Backend feature | Pest + Laravel HTTP tests | Every route's auth, verification, suspension, maintenance and ownership rules; 404 for other users' content and exports |
| Authentication | Feature tests | Register, login throttling, suspended login, Google new/existing/linking, Google unlink (password user, Google-only with re-auth and new password, failures keep the link) and connect a different Google account (D-041), registration disabled, password reset, Google-only user sets a password, session revocation; a successful password reset marks an unverified email verified (F-13) |
| Account deletion | Feature tests | Password user with wrong/right password; Google-only user with matching, mismatched, cancelled and expired Google re-auth; the modal shows the balance; one forfeiture ledger row takes the balance to 0 and no earlier ledger row changes (F-Q3); deletion while queued and while streaming stops the worker at the next flush, saves no content and charges nothing (F-04), also without deadlock against a parallel finalise or cancel (v0.8, D-028); admin deletion of a user follows the same rules |
| Email verification | Feature tests | Bonus granted exactly once (double click, parallel requests), expired link, email change keeps old email until verified; opening the email-change link (even repeatedly) changes nothing, only the Confirm POST does, once |
| **One Gemini call per request (G-30)** | Feature tests with a scripted fake driver that counts calls | Exactly one call for Completed, Incomplete and every Failed case; no second call after an error, 429, timeout, block or MAX\_TOKENS; waiting in the queue for a cooling-down model spends no call |
| **Model choice (D-069, D-070)** | Feature tests | Only models that are on and can run are offered; off, cooling-down, out-of-quota or wrong-language choices and a missing choice are refused before any credit is reserved; the call uses the chosen model; waiting for one model doesn't hold up another |
| **Output length (D-071)** | Feature tests | Blog and e-commerce offer no Short; every template offers Medium; a length the template doesn't offer is refused before any credit is reserved; the amount is frozen in the snapshot and reaches the prompt |
| **Incomplete outcome (G-32)** | Feature + SSE tests | MAX\_TOKENS with text → status `incomplete`, all streamed text delivered, `incomplete` event, no `contents` row, reservation released, no ledger row, no retry; MAX\_TOKENS with empty text → Failed; `maxOutputTokens` taken from developer config and never editable in admin/user forms |
| Credit reservation and ledger | Feature + concurrency tests | Two parallel requests with 1 credit → only one succeeds; two parallel requests with enough credit → exactly one accepted, the second rejected with 409 `generation_active` before any reservation (also while the first generation's browser is disconnected, and also when the unique `active_user_id` index is the only guard); finalise only on Completed and on a confirmed cancel after output; release on Incomplete, Failed, cancel before output, expiry, watchdog, each exactly once; cancel versus claim, cancel versus Queue Wait Expiry and **cancel versus the first-chunk accept** at the same moment leave one final status and move the credit at most once (cancel granted the generation lock first → released and no chunk stored; accept first or simultaneous, including a cancel still taking its user and wallet locks → the accept wins: 409 `output_started` without the flag, charged only with `accept_charge`; D-028 final); a cancel without `accept_charge` never charges; a repeated cancel is idempotent; at most one of `generation` / `generation_cancelled` per generation; a browser connection loss alone releases nothing; a generation completed while its browser is disconnected is charged once; ledger sum = balance and `reserved` = sum of open reservations (v0.8: D-026, D-028) |
| **Stripe Test/Live configuration (G-31)** | Feature tests with signed fixture payloads; Stripe CLI in test mode | Signature check with the configured secret; `livemode` mismatch ignored; duplicate and out-of-order events; expired sessions; refund events ignored with no changes; success redirect adds no credits; boot check rejects mismatched key prefix and mode; webhook during maintenance |
| Gemini integration | Fake HTTP streams (`Http::fake` with streamed bodies) + manual live smoke tests against the free API | Parsing, usage metadata, retry hints, error mapping, blocked responses, thinking/output budget behaviour |
| Streaming and replay (v0.8: D-025) | Feature tests on the SSE endpoint + E2E | Ordering; resume after both the `Last-Event-ID` header and `?last_event_id=` (larger wins); duplicate suppression; a processing generation with last id 0 replays every stored event from seq 1 in order, immediately (no delay between replayed events: the whole backlog is written before the first live poll), then live events with no gap or duplicate, with no snapshot event; Failed or Incomplete with last id 0 returns only the final event and no text; with last id n ≥ 1 inside the window returns seq > n then the final event; the window is measured from `ended_at` for every final status; after the window a Completed generation returns only `done` with its content and Failed/Incomplete only the final event; content deletion removes its stream events; `done` carries `content_html`; `incomplete` and `error` events |
| Queue fairness and concurrency (v0.8: D-023, D-028) | Feature tests with several fake users, two workers and one or two slots | At most one active generation per user (lock plus the unique `active_user_id` index; cleared by every final transition, cancel included); oldest `queued_at` first; two users' generations run in parallel on two workers; with three users the third user's job waits for a free worker (the per-user limit is not a global one); queue expiry after 5 minutes unclaimed gives `expired` with the credit released once, never a silent drop |
| **Cancellation and provider abort (D-028)** | Feature + concurrency tests with a scripted fake streaming driver that records aborts, and a test worker | Cancel while queued: the job never calls Gemini; cancel while processing before the first token: credit released, the fake stream aborted within the detection bound, no chunk stored; cancel while streaming without the flag: 409 `output_started`, nothing changes; with the flag: charged once, no further chunk stored or sent, no `contents` row, final `cancelled` event; the worker process survives and runs the next job (never killed or restarted); never a second Gemini call; status endpoint and stream report the cancelled credit outcome; cancels of other users' generations return 404 |
| Frontend components | Vitest + Vue Test Utils | useGeneration state machine (Completed / Incomplete / Failed / Cancelled / Expired), Incomplete notice, filters, editor toolbar, polling pause, Contact Messages widget; Generate disabled from the click until a final status (also in Connection Lost); Cancel available while queued, processing and streaming and disabled while reconnecting, in Connection Lost and while a cancel is in flight; no dialog before output, the dialog after output and after a 409 `output_started`; Keep generating changes nothing; confirm sends `accept_charge`; partial text kept after a cancel (D-028); the message table texts per state (A6 U2) |
| **Typing effect and replay display (v0.8: D-027 Q6)** | Vitest with fake timers and a fake animation-frame clock + Playwright | A replayed backlog is not shown as one block: it types out at the base speed and a long one finishes within the 3 s catch-up limit; live events arriving during the replay animation appear after it in `seq` order, with no loss, duplicate or mix; live text never lags more than about 0.5 s; the final view (editor, notice) appears only after the cursor reaches the end; Copy copies the full received text; reduced motion shows text without animation; a hidden tab catches up on return; starting a new generation drops the previous buffer; a Completed owner after refresh is shown at once in the editor |
| **Browser connection loss and background tracking (v0.8: D-021, D-024)** | Vitest with fake timers + Playwright (offline mode) | A drop shows "Reconnecting…", keeps the text and keeps Generate disabled; attempts at +2, 6, 14, 30, 60 s; reconnect inside 60 s resumes with no gap or duplicate; at 60 s Connection Lost, text kept, Generate and Cancel still disabled, no Failed, no credit change, no POST; a later successful status check (timer, `online` or visibility) shows the final outcome and only then enables Generate (D-028); a refresh keeps the original loss time; poll and stream errors follow the same rules; only a server `failed` is Failed; a completion or failure while the user is on another page gives one toast on that page; acknowledge-then-toast shows one toast across two tabs; an outcome that ended while the browser was closed is announced once on the next page load; "Waiting…" while queued and never "Reconnecting…" without a loss |
| End-to-end | Playwright | Guest → register → verify → generate → edit → copy → TXT export → buy a seeded package with a Stripe test card; a forced Incomplete run shows partial text and leaves the balance unchanged |
| Browser compatibility | Playwright (Chromium, Firefox, WebKit) + a real Safari check | Clipboard rich copy, EventSource reconnect, TipTap |
| Load and resource | k6 or Artillery against a copy of the $6 droplet with a fake AI driver; a short repeat on the real training droplet by or with the owner (D-017) | Memory under concurrent page views and streams, FPM pool limits, swap use, DB load from chunk polling; **two generation workers streaming at the same time**: available RAM, swap activity, CPU, OOM kills, MySQL connections, queue length, against the C7.6 pass guide (v0.8: D-027 Q5). Results recorded; no automatic server change |
| Admin content privacy (G-9) | Feature tests + an automated response scan | Every admin route and Inertia prop (User Detail tabs, Dashboard, Monitoring, Activity Logs, Transactions, errors) contains no prompt, title or generated text; admin requests to /content/{id}, exports and SSE streams of other users return 404; logs and error records contain no prompts or outputs |
| Admin 2FA (G-22) | Feature tests | Admin without 2FA signs in with the password alone and can turn 2FA on; admin with 2FA gets no page (admin or user) before a valid code; Google sign-in still challenged; recovery codes single-use; challenge rate limit; only the admin can turn 2FA off (after password confirmation), never an ordinary user; Artisan reset; users never challenged; no remember-me cookie is issued to or accepted for an admin account (F-07) |
| Superadmin as a user (G-21) | Feature tests | The superadmin can generate, buy, manage own tones and content with own wallet; there is no delete-own-account route or UI for a superadmin, and the server refuses the request if sent |
| One signup bonus per email (F-Q1) | Feature tests | The bonus writes the keyed hash in the same transaction; register with A, verify, change email to B, delete, register again with A (by email and by Google, different letter case) gets no bonus; a never-used email gets the bonus; two parallel verifications grant once; a rolled-back grant leaves no hash; the hash table has no user link and isn't shown to admins |
| Incomplete / Failed / Cancelled UI (G-33, v0.8: D-025, D-028) | Vitest + Playwright | Incomplete: text kept, Copy works, no Save/Export; Failed mid-stream: text kept under the failure message, nothing saved; Cancelled after output: text kept under the cancelled-after-output message, nothing saved; for all three, leaving or refreshing shows an empty panel (and the matching notice toast if never shown); a refresh during processing replays the text with the typing effect and continues |
| Tones and settings (G-11, G-3) | Feature tests | System tone validation (Name and Style Instructions required); custom tone rules unchanged; empty social links not rendered; settings changes appear without rebuild |
| Duplicate-payment prevention and revenue (v0.6) | Feature + concurrency tests with signed fixtures | Double-clicking Buy creates one payment and one session; repeated checkout requests with the same purchase\_request\_id reuse the payment and return the same Checkout URL; a network retry (same id, also after a Stripe API timeout) creates no second session; duplicate delivery of the same webhook event grants credits once; two concurrent deliveries of the same event grant once; completed + async\_succeeded for one payment grant once; a successful payment grants its credits exactly once; two intentional purchases of the same package (different ids) both succeed and are each credited; pending, failed and amount-mismatch events grant nothing; Total Revenue and Credits Purchased count only Paid payments |
| **Queue waiting and duplicate execution (F-01, F-02)** | Feature + concurrency tests with the call-counting fake driver and a test worker that can be killed | A job released 100 times while waiting still runs when a slot frees and makes exactly one call; the queue-wait deadline while still queued gives Expired with the credit released; a duplicate delivery of the same job makes no second call; two workers claiming at once make one call; a delivery after retry\_after while the first run is active exits; a worker killed before the call marker gives Failed with 0 calls, killed after it gives Failed with 1 call and the call is never resent; a job timeout ends Failed through the watchdog with no re-run; a stale worker can't write chunks or finalise after the watchdog failed its run (claim token); the Gemini HTTP client has no retries; a config test asserts 150 s < 170 s < 180 s < 240 s |
| **Queued status instead of SSE (F-03)** | Feature tests + Playwright + the load test | No SSE request while queued, only status polling; the stream opens when the status becomes processing; an SSE request for a queued generation closes at once; with 5 users queued and 2 workers, at most two streams plus reconnects are open in the sse pool; reload or navigation resumes polling or streaming without a new POST; EventSource is closed after the final event; status and acknowledge endpoints return 404 to other users and admins; status checks never consume the 6/min generation limit and use the separate tracking limiter; a 429 from it never ends as Failed |
| **Payments and account deletion; missing webhooks (F-Q2, F-06)** | Feature + concurrency tests with signed fixtures and a faked Stripe client | Deletion with an open session commits the tombstone, then requests expiry; a successful expire leaves the payment Pending until Stripe reports expired; an expire refused because the session is complete leaves it to the webhook; a webhook for a deleted user marks Paid, writes no ledger row, adds no credits, sends no email and raises a Critical alert; webhook and deletion at the same moment, in both orders, leave the deleted account with 0 credits; duplicate and late webhooks for that payment change nothing; reconciliation marks expired sessions Failed, credits a paid session without a webhook exactly once with an alert, leaves a paid session that does not match the purchase Pending with one alert and no credits, and expires sessions still open past expiry; a webhook arriving after the reconciliation adds nothing (D-063); every grant path locks user, then wallet, then payment |
| Maintenance and admin rules (G-35, G-20, G-23) | Feature tests | During maintenance: users read-only; admins can generate, edit and save their own content but not buy; registrations (email and new Google) refused; running and queued generations finish. The UI and server refuse to suspend or delete a superadmin; `app:create-superadmin` creates a verified superadmin and refuses an existing email; email verification, password reset, set-password, email-change confirmation and logout still work during maintenance (F-10) |
| Dashboard metrics (G-14) and alerts (G-27) | Unit + feature tests | Active and Suspended counts from status only; one Critical alert per fingerprint per cooldown; no email for Info, Warning or Error; System Errors tab shows no content or secrets |
| Save after generation (G-28) | Feature + Playwright | Completion creates exactly one history record; edits not auto-saved; Save updates the same record in place; leaving discards unsaved edits; no credits used |

## C10. Future extensibility and production transition

The MVP is deliberately narrow (one provider, one call, Test Mode, one small server), but each restriction is a configuration or isolated component, so a later version can widen it without redesign. None of this is in the current build scope. **\[Confirmed v0.3\]**

### C10.1 Extension points kept in the design

| Future capability | What already exists in MVP | What a later version adds |
| --- | --- | --- |
| Backup Gemini model call / fallback strategy | Model list, per-model health, scheduler selection step, `max_model_calls_per_request` setting (= 1) | Raise the setting, add the fallback loop rules (e.g. only before the first token), tests |
| Another AI provider (Groq, Cloudflare, paid Gemini, others) | `AiProviderDriver` interface and driver registry | A new driver class and its admin credentials |
| Higher output limits or per-template budgets | `maxOutputTokens` read from developer config per model | Developer changes config; per-template budgets would be a new product decision |
| Stripe Live Mode | Mode, keys and webhook secret from `.env`; `livemode` stored and checked | New environment values and a live webhook endpoint (C7.7) |
| More capacity | Queue, leases and pools sized by config | Larger droplet, more workers, then managed MySQL / Redis if needed |

### C10.2 Production deployment: future plan, responsibility undecided

The current project is a training and portfolio project deployed on the $6 droplet. A production version is a future plan, and **who deploys it is undecided**: the owner may deploy it personally, or may ask Claude to help. That decision will be made later. This HLD does not assume either option, and production deployment is not a requirement or task of the current MVP build. **\[Confirmed v0.3\]**

Intended transition, whoever carries it out:

1. Decide deployment responsibility (owner, Claude-assisted, or other) and the production timeline.
2. Review commercial pricing and unit economics; decide on paid Gemini or additional providers.
3. Choose production hosting size and backup strategy (automated backups recommended for real customers).
4. Prepare legal documents (Terms, Privacy Policy with AI data use, refund policy) and decide target markets.
5. Switch Stripe to Live Mode by configuration (C7.7) on a fresh production database.
6. Deploy with the same manual steps (C7.6), adjusted for the production server, then run smoke tests.

The production decisions themselves are listed in Part G (Future production decisions).

## Part D — Non-Functional Requirements

As a training and portfolio project on a 1 GB droplet, v0.2 targets correctness of credits and payments first, then predictable behaviour under tight memory and free-tier AI limits, then speed. Production scale is a separate, later design. \[Recommended priorities\]

| Area | Requirement / target \[Recommended unless marked\] |
| --- | --- |
| Security | Everything in C7.4; HTTPS only (HSTS); OWASP Top 10 review before going public; `composer audit` and `npm audit` at each deploy |
| Performance | Inertia page responses under \~300 ms server time when idle; Landing Page served from cache; SSE poll interval 300–500 ms. With two generation workers, two generations (of different users, one per user) run at a time; extra ones wait in the fair queue (v0.8: D-023, D-028) |
| Scalability | Deliberately small: 2 generation workers (v0.8), 4 web + 3 stream PHP processes. Upgrade path, in order: larger droplet → managed MySQL → separate worker droplet → Redis for queue, cache and stream pub/sub → second AI provider. Interfaces stay the same |
| Reliability | No credit lost or double-charged under crashes: reservations, watchdog, idempotent finalise and webhooks; generations continue and are charged or released correctly after a browser disconnect, which never changes the server outcome (v0.8: D-021). AI availability depends on one provider (Gemini) and one call per request; a Gemini outage, exhausted quota or call error fails or expires the request without charging anyone |
| Maintainability | Domain modules, thin controllers, Actions for rules, typed config for limits, provider drivers behind one interface, tests per module |
| Availability | Best effort, no SLA (training project). Single server: an outage or out-of-memory event takes the site down. Monitoring alerts (C7.6) catch memory and disk problems early |
| Data privacy | Collect only name, email, password hash, content, payment references. Content private to its owner; no sharing. Privacy Policy must state that prompts are processed by the Gemini API free tier, where Google may use them to improve its products. Account deletion removes personal data (B1.4). Admins cannot access generated content or prompts (G-9). A keyed hash of the email of each account that received the signup bonus is kept, including after deletion, only to block a repeat bonus for the same email, and the Privacy Policy must say so (F-Q1). The Terms state the service is not intended for EU, Swiss or UK users (G-8); this is not a legal exemption, and legal compliance review is a launch task (G.6) |
| Resource limits | Peak memory kept under \~1 GB (C7.6 budget) with 1 GB swap as a safety net; disk under 80% of 25 GB (binary logs off, logs rotated, chunks and old attempts purged) |
| Backup and recovery | See below |
| Monitoring | DigitalOcean Monitoring alerts, Admin Dashboard, AI Providers → Monitoring, error log, Supervisor status |
| Responsive UX | Desktop, tablet, mobile all first-class **\[Confirmed\]**; light/dark persisted **\[Confirmed\]**; touch targets ≥ 44 px; WCAG AA contrast |
| Browsers | Latest two versions of Chrome, Firefox, Safari, Edge **\[Confirmed: Chrome / Firefox / Safari testing\]** |

### Backup and recovery

Automated backups are out of scope, so until they are added a lost droplet can mean lost data. The manual routine below reduces that risk, and DigitalOcean's paid droplet backups are worth considering as a cheap safety net. **\[Confirmed scope; Recommended procedure\]**

1. **Before every deploy and at least daily:** `mysqldump --single-transaction --routines --triggers app > backup-$(date +%F-%H%M).sql.gz` (compressed).
2. **Copy off the server** the same day (download to a secure machine, or upload to a separate storage bucket). A backup kept only on the droplet is lost with the droplet.
3. **Also back up** `storage/app/public` (logo, favicon) and the `.env` file, kept separately and encrypted because it holds `APP_KEY` and Stripe keys.
4. **Keep** 7 daily + 4 weekly copies \[Starting value\].
5. **Restore drill** once before launch and then monthly: create a fresh droplet or local DB, import the dump, point a copy of the app at it, log in, check balances against ledger sums.
6. **Stripe is the second source of truth for payments:** after a restore, compare paid payments since the backup with Stripe and re-run missed webhooks from the Stripe Dashboard.

**Risk without automation:** a forgotten manual step means losing every account, credit, payment record and piece of content created since the last copy. That is the main argument for adding at least DigitalOcean's weekly droplet backups or a scripted nightly dump soon after launch.

## Part E — Configuration and Limits

Each limit is listed once, under the category that controls it. "Starting value" numbers are my recommendations to tune after launch, not business rules.

| Limit / setting | Value | Category | Where it lives |
| --- | --- | --- | --- |
| Roles | User, Admin (one admin level) | Confirmed business rule | Code |
| Outputs per generation | Exactly 1 | Confirmed business rule | Code |
| Gemini API calls per generation request | **Exactly 1** in MVP/v1; no backup call, no evaluation call, no retry | Confirmed business rule (G-30) | `config/ai.php` (`max_model_calls_per_request = 1`) + job logic |
| Generation outcomes | Completed, Incomplete, Failed (+ Cancelled = cancelled by the user while active, D-028; Expired = Queue Wait Expiry only). Browser connection states and Stream Replay Retention are not outcomes (D-021, D-025, D-027 Q1) | Confirmed business rule (G-32; v0.8: D-027) | Code |
| Credit per outcome | Reserve 1 per generation; charge 1 when Completed (also in the background) or when the user confirms a cancel after Laravel accepted output; release exactly once on Incomplete, Failed, Expired and a cancel before any output was accepted; a browser connection loss alone changes nothing | Confirmed business rule (v0.8: D-026, D-027, D-028) | Code |
| Cancel | While `queued`, `processing` or `streaming`. No output accepted by Laravel → no dialog, cancelled, credit released. Output accepted → confirmation dialog; on confirm (`accept_charge`) cancelled, credit charged; without it 409 `output_started`. Cancel and first-chunk acceptance simultaneous → the acceptance wins (output-started, confirmation required; D-028 final, replaces "cancel wins"). Disabled while the browser connection is lost. Partial output never saved. Output Box only, no background Cancel UI | Confirmed business rule (v0.8: D-028, replaces D-027 Q4); API contract and UI placement Technical decision D-028 | Code |
| Output length | Short, Medium or Long per template; blog and e-commerce only Medium and Long; amounts are starting values | Confirmed business rule (D-071); amounts developer-configurable | `config/output_lengths.php` |
| Max custom tones per user | 20 | Confirmed business rule | Code constant |
| Active generation jobs per user | **1** (queued + running), per user, not a global limit | Confirmed business rule (v0.8: D-028; was 2 under D-022) | User/wallet lock + unique `generations.active_user_id` (no config value) |
| Credit cost of edit, save, view, copy, TXT export | 0 | Confirmed business rule | Code |
| Export formats | TXT only (no PDF, no sharing) | Confirmed business rule | Code |
| Output languages / UI language | English, Burmese / English only | Confirmed business rule | Code |
| Admin sidebar sections / main page areas | 9 / 17 | Confirmed business rule | Code |
| Admin dashboard auto-refresh | Every 15 s, paused when tab hidden | Confirmed business rule | Frontend constant |
| Suspension presets | 1, 7, 30 days, custom, permanent | Confirmed business rule | Code |
| Stripe mode | Test Mode for the portfolio project | Confirmed business rule (G-31) | `.env` (`STRIPE_MODE`, keys, webhook secret) |
| Signup bonus | Default 20 | Admin-configurable | Settings → Credits |
| Generation cost | Default 1 | Admin-configurable | Settings → Credits |
| Registration on/off | On by default | Admin-configurable | Settings → Registration |
| Maintenance mode + message | Off | Admin-configurable | Settings → Maintenance |
| Website name, logo, favicon, description | — | Admin-configurable | Settings → General |
| SMTP server | `MAIL_*` in `.env` | Environment | — (D-037) |
| Email sender name and address | `MAIL_FROM_*` | Admin-configurable | Settings → Email |
| Support email, social links | — | Admin-configurable \[Confirmed G-3\] | Settings → General |
| Template prompts, categories, sort orders | — | Admin-configurable | Templates |
| Credit packages | Starter 50 / $4.99, Standard 150 / $9.99, Business 400 / $19.99 (initial portfolio pricing) | Admin-configurable; seeded values Confirmed | Credit Packages |
| Gemini API key | From AI Studio | Admin-configurable | AI Providers → Configuration |
| Active generation models | Every model that is on; the user must choose one (D-070) | Admin-configurable (any number) | AI Providers → Configuration |
| Per-model RPM / TPM / RPD | Copied from AI Studio for the project | Provider-specific limit (admin enters) | AI Providers → model |
| Per-model max concurrency | 2 (= generation workers, v0.8) | Admin-configurable, Starting value | AI Providers → model |
| Per-model first-token timeout | 15–20 s | Admin-configurable, Starting value | AI Providers → model |
| `maxOutputTokens` per model | From the model's documented limit, set so normal outputs finish | Developer-controlled only (shown read-only to admins) | `config/ai.php` / env |
| Thinking configuration per model | Model-appropriate | Developer-controlled | `config/ai.php` |
| Token budgets, platform instruction | — | Developer-controlled | `config/generation.php` |
| Generation requests per user per minute | 6 | Developer-controlled, Starting value | config / env |
| Prompt max length | 2,000 chars | Developer-controlled, Starting value | config |
| Custom tone sample length | 50–3,000 chars | Developer-controlled, Starting value | config |
| Queue wait expiry | 5 min from `queued_at` until a worker claims the generation; then `expired`, credit released once. Not the Stream Replay Retention | Confirmed to keep (v0.8: D-027 Q1, Q7); value Starting value \[G-16\] | config |
| Generation job timeout ($timeout, failOnTimeout) | 170 s | Developer-controlled, Technical decision v0.7 (F-01, F-02); must stay above the 150 s total generation timeout | ProcessGeneration job |
| Database queue retry\_after | 240 s | Technical decision v0.7 (F-02); must stay above the job (170 s) and worker (180 s) timeouts | config/queue.php |
| Generation watchdog | Runs every 30 s; fails a run after 60 s without heartbeat | Starting value | config |
| Worker cancel detection | About 1 s while waiting for the first token; while streaming, combined with each chunk-flush transaction (about 250 ms; no separate status query per chunk, D-028 final) | Starting value, Technical decision D-028 (mechanism verified in Stage C, G.3) | ProcessGeneration job |
| Queued status polling | Every 2 s for the Output Box generation while queued | Starting value, Technical decision v0.7 (F-03) | config |
| Generation tracking limiter | 120 requests per minute per user for status, stream opens, acknowledge and cancel; separate from the 6/min generation limit (replaces the v0.7 60/min status limit) | Starting value, Technical decision v0.8 (D-026) | `RateLimiter` |
| Background status checks | Every 10 s (tab visible) / 30 s (tab hidden); no stream, no text | Starting value, Technical decision v0.8 (D-024) | Frontend constant |
| Browser reconnection | Attempts at 2, 4, 8, 16, 30 s waits inside one 60 s deadline from the original loss time (survives refresh); then Connection Lost and status checks every 30 s; a request counts as failed after 10 s | Deadline and waits Confirmed (D-021); 30 s and 10 s Starting values | Frontend constants |
| Background notice window | Unacknowledged outcomes that ended in the last 24 h are announced once | Starting value, Technical decision v0.8 (D-024) | config |
| Stream replay delivery | All stored events sent at once in `seq` order, no artificial delay between them, then live events | Confirmed business rule (v0.8: D-027 Q6) | SSE endpoint |
| Typing effect | Base about 250 characters/s; catch-up limit 3 s for a restored backlog, 0.5 s for live text; off with reduced motion; not used for a Completed owner after refresh | Starting values, Technical decision v0.8 (D-027 Q6) | Frontend constants |
| Stripe Checkout Session expiry | 30 min | Starting value (Stripe's minimum), Technical decision v0.7 (F-06) | config |
| Payment reconciliation | Every 10 min, for Pending payments 5 min past session expiry | Starting value, Technical decision v0.7 (F-06); credits payments Stripe confirms as paid (D-063) | scheduler + config |
| Checkout expiry retries after account deletion | 3 attempts with backoff | Starting value, Technical decision v0.7 (F-Q2) | ExpireCheckoutSessions job |
| Stream idle / total generation timeout | 30 s / 150 s | Developer-controlled, Starting value | config |
| Unhealthy threshold | 3 consecutive or ≥ 50% of last 10 in 5 min | Developer-controlled, Starting value | config |
| Cooldown steps | 1, 2, 5, 15 min; 429 uses retry hint or 60 s | Developer-controlled, Starting value | config |
| "No recent traffic" label after | 30 min | Developer-controlled, Starting value | config |
| Chunk flush / Stream Replay Retention | \~250 ms or \~200 chars / 10 min from `ended_at` (enforced at read time; purge every 10 min). Not a status and never shown to the user; not the Queue Wait Expiry | Window Confirmed (D-025); flush Developer-controlled, Starting value | config |
| Incomplete and Failed partial text on the server | No persistent copy and never in Content History; only the temporary stream events, never restored after a refresh and purged 10 min after `ended_at` | Confirmed business rule (G-33.2; v0.8: D-025) | Scheduler |
| SSE poll interval / max connection | 300–500 ms / 60 s | Developer-controlled, Starting value | config |
| Queue workers | generations × 2 (global, all users), default × 1; verified only after RAM / CPU / swap measurement under load (C7.6); no automatic server upgrade | Confirmed (v0.8: D-023, D-027 Q5) | Supervisor (`numprocs=2`) |
| PHP-FPM pools | web: ondemand, max 4; sse: ondemand, max 3; memory\_limit 128M | Developer-controlled, Starting value | PHP-FPM config |
| MySQL memory | buffer pool 128M, max\_connections 30, performance\_schema off, binary log off | Developer-controlled, Starting value | MySQL config |
| Swap | 1 GB, swappiness 10 | Developer-controlled, Starting value | OS |
| History page size | 20 | Developer-controlled, Starting value | config |
| Landing templates shown before "Show all" | 12 | Developer-controlled, Starting value | Frontend |
| Auth / contact / checkout rate limits | See C7.4 | Developer-controlled, Starting value | `RateLimiter` definitions |
| Attempt and login-event retention | 90 days | Developer-controlled, Starting value | Scheduler |
| Financial record retention | Keep for now; legal period decided before production | Future production decision | — |
| Admin two-factor authentication | Optional for every admin account (the admin turns it on or off); not used for ordinary users; 8 recovery codes | Confirmed business rule (G-22 as revised by D-040) | Code (Fortify + middleware) |
| Admin access to user content | None; metadata only | Confirmed business rule (G-9) | Policies + admin resources |
| Superadmin accounts | Created only by `app:create-superadmin`; never suspended, deleted or demoted | Confirmed business rule (G-21, D-039) | Code |
| System tone fields | Name (req.), Description, Style Instructions (req.), Sample Content (opt.), Active, Sort Order | Confirmed business rule (G-11) | Admin → Tones |
| Signup-bonus email hash retention | Kept (no expiry set yet) | Confirmed to keep (F-Q1, written at bonus grant; replaces the G-13a deletion-time hash); period is a future production decision (P-7) | bonus\_email\_hashes |
| Active Users / Suspended Users | Not suspended / currently suspended; based on account status, not login activity | Confirmed business rule (G-14) | Dashboard query |
| Revenue | Sum of payments with status Paid recorded by the app; Pending/Failed excluded; no refund adjustment (G-15, v0.6) | Confirmed business rule (G-15) | Dashboard query |
| Refunds | Not supported in the MVP; manual Stripe Dashboard refunds are not synchronised | Confirmed v0.6: out of scope (G-12); partial refunds deferred (G-36) | CreditLedger |
| Maintenance mode effects | Users read-only; admins keep own user features except purchases; registrations blocked; running and already-queued generations continue; new generation requests blocked | Confirmed business rule (G-35, G-20, G-37) | Middleware |
| Critical alert email cooldown | One email per error fingerprint, then 60 min | Critical-only rule Confirmed (G-27); cooldown Developer-controlled, Starting value | config |
| Superadmin suspension / deletion / role change | None in the UI, none by command | Confirmed business rule (G-23, D-039) | Code |
| Payment statuses | Pending, Paid, Failed (no Refunded / Partially Refunded) | Confirmed business rule (v0.6) | payments.status |
| Purchase credit grant | Exactly once per successful payment, only after Stripe confirms it (verified webhook or reconciliation, D-063) | Confirmed business rule (v0.6) | Unique keys + transaction (B3.3) |
| Checkout requests per user per minute | 5 | Developer-controlled, Starting value | RateLimiter |

## Part F — Technical Risks and Recommendations

The biggest risks in v0.3 come from depending on one free AI provider with one call per request, and from running everything in 1 GB of RAM. The internal risks (credits, streaming) have design mitigations already described above.

| # | Risk | Area | Likelihood / impact | Mitigation |
| --- | --- | --- | --- | --- |
| R1 | Single provider and single call: a Gemini outage, revoked key, quota exhaustion or transient error fails the request with no backup | External dependency | Medium / High | Fail cleanly without charge; queue waits (not calls) while the model cools down; queue expiry; clear admin alerts; extension points for backup calls and providers (C10) |
| R2 | Gemini free-tier quotas too small (per project, per model) | Free API limits | High / Medium | Per-model limits enforced before calling, fair queue, queue expiry; measure Burmese token use |
| R3 | `maxOutputTokens` set too low (or thinking tokens eat the budget), so many generations end Incomplete | Product / config | Medium / Medium | Developer sets it from the model's documented limit and tests the longest templates in English and Burmese; Incomplete counts shown in Monitoring; config change only |
| R4 | Users frustrated by Incomplete results (shown but not saved) | Product | Low / Medium | Clear notice, credit released, Copy available (G-33), one click to start again |
| R5 | Google changes free-tier limits, renames or retires models | External dependency | High / Medium | Model ids and limits are admin data; Test Connection; auth and invalid-model errors logged as Critical |
| R6 | Free-tier data use: Google may use prompts and outputs to improve products; free tier not allowed for EEA/Swiss/UK users | Data privacy / terms | Certain / Medium for a portfolio project | Disclose in Privacy Policy and Terms; don't target EEA/UK users while on the free tier (G-8) |
| R7 | Burmese output varies by model, and nothing checks it automatically (by design) | Product | Medium / Medium | Pick the model after a Burmese test; users can edit or start again |
| R8 | Test and live Stripe data or secrets mixed when moving to production | Payment | Low / High | `STRIPE_MODE` + key-prefix boot check, `livemode` stored and checked, fresh production database (C7.7) |
| R9 | Out-of-memory on the 1 GB droplet | Resources | Medium / High | Memory budget, ondemand FPM pools, worker recycling, swap safety net, assets built off-server, monitoring alerts |
| R10 | Disk fills (MySQL binary logs, logs, chunk rows) | Resources | Medium / High | Binary logs off, log rotation, journald cap, pruning, disk alert at 80% |
| R11 | Two generation workers still mean users wait when both are busy | Performance | Medium / Low | Fair queue (oldest first; one active generation per user), "Waiting…", queue expiry (v0.8: D-023, D-028) |
| R12 | Double credits from duplicate webhooks or verification clicks | Credit consistency | Medium / High | Purchase-request idempotency and Stripe idempotency keys for checkout; unique event ids, unique ledger reference per payment, locked transactions, daily reconciliation (B3.3) |
| R13 | Credits overspent, or more than one active generation, through parallel requests | Credit consistency | Medium / High | User → wallet lock, reservation table, active-generation check under the lock plus the unique `active_user_id` index (D-028) |
| R14 | Worker crash leaves credit reserved or slot held | Queue / concurrency | Medium / Medium | Heartbeats, lease expiry, watchdog releases cleanly |
| R15 | Long SSE connections exhaust the small PHP-FPM pools | Streaming | Medium / High | Separate `sse` pool, 60 s connection cap + resume, at most one stream per open Output Box, keep-alives; no SSE while queued or for background generations, status polling instead (v0.7: F-03; v0.8: D-024) |
| R16 | Proxy or Nginx buffering makes the stream arrive all at once | Streaming | Medium / Medium | `X-Accel-Buffering: no`, `fastcgi_buffering off`, no gzip on the route |
| R17 | A manual refund in the Stripe Dashboard isn't reflected in the app (credits kept, payment still Paid, revenue overstated) | Payment | Low / Medium | Documented limitation (B3.4); avoid manual refunds in the portfolio project; refund workflow deferred (P-10) |
| R18 | Stripe success page reached but webhook delayed | Payment | Medium / Medium | "Confirming payment" state, polling, Stripe automatic webhook retries; reconciliation as the fallback; credits never from the success page |
| R19 | Portfolio prices mistaken for real pricing | Business | Low / Medium | Labelled as portfolio pricing; Test Mode notice; review before production |
| R20 | Single server loss with only manual backups | Operations | Medium / High | Backups copied off-server, restore drill; consider droplet backups |
| R21 | Manual deploy mistakes | Operations | Medium / Medium | Written checklist (C7.6), `queue:restart`, post-deploy checks |
| R22 | `APP_KEY` lost → stored Gemini key unreadable | Security / ops | Low / High | Back up `.env` securely; documented re-entry of secrets |
| R23 | Prompt injection through user topic or custom tone sample | Security | Medium / Low | Platform instruction, no tools or data access for the model, output sanitised |
| R24 | XSS through AI output or edited HTML | Security | Medium / High | Server-side allow-list sanitising, DOMPurify while streaming, CSP |
| R25 | Abuse of the free signup bonus draining Gemini quota | Abuse | Medium / Medium | Verification before bonus, IP rate limits on register, Turnstile option, signup-bonus email hash check (F-Q1) |
| R26 | An admin screen or log accidentally exposes prompts or generated text | Privacy | Medium / High | Metadata-only admin resources, owner-only policies, automated test scanning admin responses, log redaction (G-9) |
| R27 | Admin who turned 2FA on is locked out after losing the 2FA device and recovery codes | Access / ops | Low / High | Recovery codes shown at enrolment; Artisan reset command on the server; ideally a second admin account (G-22) |
| R28 | Signup-bonus email hash reversed by guessing common emails | Privacy | Low / Medium | HMAC with a separate EMAIL\_HASH\_KEY kept outside the database; no user link in the table (F-Q1) |
| R29 | The queue re-delivers a long-running generation and a second Gemini call is made | Reliability / cost | Low / High | Atomic claim and call marker on the generations row; retry\_after 240 s above the job and worker timeouts; uncertain runs fail safe with the credit released (C5.1) |
| R30 | Users waiting in the queue exhaust the 3 SSE processes | Capacity | Low / High | No SSE while queued; status polling on the web pool; one stream per running generation (C6) |
| R31 | A webhook never arrives, so a user pays but gets no credits | Payments | Low / High | 30-minute session expiry; reconciliation confirms the payment with Stripe, grants the credits once and raises a Critical alert to fix the webhook (B3.3 D, D-063) |
| R32 | A payment completes for an account deleted during checkout | Payments | Low / Medium | Recorded as Paid with no credits and a Critical alert; handled by hand in Stripe, with no in-app refund (B3.5) |
| R33 | A crash after the call marker turns a finished Gemini response into Failed | Reliability | Low / Low | Credit released and the user can generate again; accepted cost of at-most-once execution (C5.1) |
| R34 | The second generation worker pushes the 1 GB droplet into swap or out-of-memory kills | Resources | Medium / High | Two workers count as verified only after RAM, CPU and swap are measured under two parallel generations (C7.6, C9); lower the `web` pool first; no automatic upgrade, a larger droplet is the owner's decision (D-017, D-027 Q5) |
| R40 | The typing effect makes restored or live text look late, or mixes replayed and live text | UX / streaming | Low / Medium | One ordered reveal buffer per record with duplicate check; catch-up limits 3 s (restore) and 0.5 s (live); data, status and credits never wait for the animation; reduced-motion bypass (C6.2, D-027 Q6) |
| R41 | A cancel races the worker's claim, the first output chunk or the Queue Wait Expiry and moves the credit twice, charges a user who did not confirm, or stores output after the cancel | Credit consistency | Low / High | Every transition is a conditional update under the generation row lock (cancel takes user → wallet first); the reservation is finalised or released exactly once; a charge needs accepted output and `accept_charge`; a simultaneous cancel and first-chunk accept resolve to the accept (output-started, confirmation required; D-028 final, replaces "cancel wins"); every flush requires `status = 'streaming'` (B2.1, C5.1, D-028) |
| R42 | Gemini keeps generating, and counting tokens, after a cancel, because closing the HTTP stream is only best-effort | Free API limits / cost | Medium / Low | Accepted: the website bears the cost; nothing is stored, forwarded or charged after the cancel; attempts recorded as `cancelled` in Monitoring (C5.1, D-028) |
| R43 | A blocking stream read delays cancel detection while waiting for the first token | Reliability / UX | Medium / Low | Short read timeout or progress callback with a status check about every 1 s; verified with a fake stream in Stage C; the accept is conditional, so late detection never stores output or charges (G.3, D-028) |
| R44 | A user can't start a new generation while a generation with a lost browser connection is still running | UX | Medium / Low | Accepted by the owner (D-028); status checks every 30 s and at once on `online` / visibility re-enable Generate as soon as the end is known; at worst until the generation ends on its own (150 s total timeout once running, the 5-minute Queue Wait Expiry while queued, or the watchdog) |
| R35 | Two parallel Gemini calls use the free-tier quota twice as fast and hit 429 | Free API limits | Medium / Medium | RPM / TPM / RPD windows checked per call, cooldown on 429, queue waits instead of calling (C4.5) |
| R36 | Status checks from several tabs and generations load the web pool and MySQL | Load | Low / Medium | Only the queued Output Box polls fast; background every 10–30 s; tiny responses without text; separate 120/min limiter; batch endpoint as upgrade path (C6.5) |
| R37 | A background outcome is announced twice (two tabs or devices) or never (browser closed) | UX | Medium / Low | Server-side acknowledge-then-toast with a conditional update; unacknowledged outcomes listed on the next page load (C6.4) |
| R38 | A lost browser connection is mistaken for a failed generation, releasing credit or starting a duplicate | Credit consistency / UX | Medium / High | Connection state kept only in the page; only server statuses end a generation; reconnects and status checks never POST (C6.1, D-021) |
| R39 | A new `EventSource` cannot send `Last-Event-ID`, so a page-controlled reconnect would restart the stream | Streaming | High / Medium | `?last_event_id=` query parameter, larger of header and query wins; client-side duplicate suppression (C6) |

## Part G — Open Decisions

All MVP business decisions are confirmed. The v0.8 generation points first listed in G.2 were answered by the owner on 27 Nov 2026 (D-027); nothing in G.2 remains open. On 28 Nov 2026 the owner replaced the cancellation rule and the per-user limit (D-028); its remaining technical questions are listed in G.3. Decision IDs are kept for traceability; v0.8 decisions use the IDs of `docs/DECISIONS.md`.

### G.1 Resolved or withdrawn

| # | Decision | Outcome | Version |
| --- | --- | --- | --- |
| G-1 | Where admins read Contact Messages | Sub-page `/admin/messages` from the Dashboard widget | v0.2 |
| G-4 | Google-only users: password and deletion | Set password via reset email; delete via Google re-authentication | v0.2 |
| G-5, G-6, G-7 | Quality retry, quality checks, second attempt | Withdrawn: quality validation and retry removed | v0.2 |
| G-8 (provider part) | Which AI provider | Gemini only, owner's Google account | v0.2 |
| G-18 | PDF engine | Withdrawn: PDF removed | v0.2 |
| G-19 | Inertia SSR | No SSR on the 1 GB droplet | v0.2 |
| G-24 | Server size | $6 droplet, 1 vCPU / 1 GB / 25 GB (training) | v0.2 |
| G-25 | Package prices | Starter 50 / $4.99, Standard 150 / $9.99, Business 400 / $19.99 (portfolio pricing) | v0.2 |
| G-30 | Backup model call | Exactly one Gemini API call per request in MVP/v1; the user chooses among the models that are on (D-069, D-070) | v0.3; amended v0.8 |
| G-31 | Stripe mode | Test Mode now; Live Mode by configuration; credits only after Stripe confirms the payment, by verified webhook or by reconciliation through the Stripe API (D-063) | v0.3, amended D-063 |
| G-32 | Output that hits the token limit | Incomplete: shown, not saved, credit released, no auto-retry | v0.3 |
| G-10, G-16, G-17, G-29 | Google linking flow, queue expiry, rate limit, Gemini model | Claude's technical decisions (G.4) | v0.3 |
| G-9 | Admin access to user content | C: no access; metadata only | v0.4 |
| G-21 | Superadmin using user features | C: all user features, own account and credits; cannot delete own account from any UI (D-039; was "last active admin protected") | v0.4, v0.8 |
| G-22 | Admin 2FA | A: mandatory for every admin (v0.4); **revised to optional by D-040 (v0.8)** | v0.8 |
| G-11 | System tone fields | A: Name, Description, Style Instructions, Sample Content, Active, Sort Order | v0.4 |
| G-3 | Support email and social links | A: Admin Settings → General | v0.4 |
| G-13a | Signup bonus for a deleted email | A: never again; keyed hash kept (mechanism replaced by F-Q1 in v0.7: hash written at bonus grant) | v0.4 |
| G-33.1–3 | Incomplete and Failed partial output | Copy allowed; not restored; Failed text cleared (G-33.3 superseded in v0.8 by D-025: Failed text kept in the current view) | v0.4 |
| **G-35** | Admins during maintenance | **Own user features allowed except purchases**; full admin access | **v0.5** |
| **G-23** | Superadmin suspension/deletion | **None in the UI and none by command** (D-039; was "Artisan commands only") | **v0.5, v0.8** |
| **G-12** | Stripe refunds | **Superseded in v0.6: no refund workflow in the MVP (see below)** | **v0.5** |
| **G-2** | Error log location | **System Errors tab under Admin Activity Logs**, separate records | **v0.5** |
| **G-14** | Active Users | **Not suspended**, regardless of login activity | **v0.5** |
| **G-15** | Revenue | **Superseded in v0.6: successful payments, no refund adjustment** | **v0.5** |
| **G-20** | Maintenance mode | **New registrations blocked; running generations finish** | **v0.5** |
| **G-27** | Critical error emails | **Critical only**, deduplicated with a cooldown, separate from logging | **v0.5** |
| **G-28** | Generate page editing | **Auto-save once at completion; later edits only via explicit Save**, in place; unsaved edits discarded | **v0.5** |
| **G-8** | Geographic scope | **Not intended for EU/Swiss/UK users**, stated in the Terms; not a legal exemption; legal review at launch | **v0.5** |
| **G-34** | Launch content and assets | **Placeholders in development; owner supplies final content before launch** (G.6) | **v0.5** |
| **G-12** | Refunds | **Option C: no refund workflow in the MVP; manual Stripe refunds not synchronised (B3.4)** | **v0.6** |
| **G-15** | Revenue | **Successful (Paid) payments recorded by the app; no refund adjustment** | **v0.6** |
| **G-36** | Partial refunds | **Removed from MVP scope; deferred to a future version (P-10)** | **v0.6** |
| **G-38** | Credits sold / purchased | **Credits granted from successful purchases; nothing subtracted for refunds** | **v0.6** |
| **G-37** | Queued generations when maintenance starts | **Already-accepted queued generations (credit reserved) continue; not cancelled or released; new requests blocked once maintenance is active** | **v0.6** |
| F-Q1 | Can the same email get a second signup bonus after an email change and deletion? | No: one bonus per verified email, recorded atomically when the bonus is granted; a different email is not blocked | v0.7 |
| F-Q2 | Can a user delete the account with an open Stripe Checkout? | Yes: cancel attempted after the tombstone commits; Stripe's state decides; a deleted account never gets credits; a payment for it is Paid with no credits and an alert | v0.7 |
| F-Q3 | What happens to remaining credits on deletion? | All forfeited (bonus, purchased, admin-adjusted), with the balance shown and a clear no-refund warning; ledger history kept | v0.7 |
| **D-021** (revised) | Browser connection loss, reconnection and UI messages | **Connection loss is a browser state, never Failed and never a credit change; 2/4/8/16/30 s attempts inside one 60 s deadline that survives refresh; then Connection Lost (Generate enabled there: withdrawn by D-028); "Waiting…" while queued, "Reconnecting…" only for connection loss; approved Cancelled / Expired / Connection Lost texts** | **v0.8** |
| **D-022** | Concurrent generations per user | ~~Up to 2, enforced under the user → wallet lock with a unique active-slot index; fair scheduling prefers users with fewer running generations~~ **Superseded 28 Nov 2026 by D-028: 1 per user** | **v0.8** |
| **D-023** | Generation queue workers | **2** (was 1); operational notes in C7.6 | **v0.8** |
| **D-024** | Background generations and the Output Box | **Tracked in the background on every page; one toast per outcome, also after the browser was closed; the newest generation owns the Output Box and an older one never writes into it** (simplified by D-028: no older active generation can exist beside a newer one) | **v0.8** |
| **D-025** | Partial output, replay and retention | **Failed keeps its partial text in the current view (replaces G-33.3); Failed and Incomplete text never saved and never restored after refresh; a processing generation is restored by replaying its original events (no snapshot); replay window 10 min from `ended_at`; replay expiry is not a status** | **v0.8** |
| **D-026** | Credits and rate limits | **One reservation and outcome per generation; browser state never moves credits; 6/min stays on `POST /generations` only; status checks use a separate limiter and light polling** | **v0.8** |
| **D-027** | Answers to G.2 Q1–Q7 (v0.8 finalized) | **Queue Wait Expiry 5 min kept (`expired` ≠ replay retention); 2 active per user (superseded by D-028: 1), 2 global workers, backend authoritative; one message table; cancel only while queued, credit released once (superseded by D-028); 2 workers on 1 GB measured, no automatic upgrade; replay sent immediately, typing effect in the browser, no 2 s pacing; fairness unchanged** | **v0.8** |
| **D-028** | Cancellation policy and concurrent limit | **One active generation per user, enforced by the server (lock + unique `active_user_id`); Generate disabled from the click until a final status, also in Connection Lost; Cancel while queued, processing or streaming: no output accepted by Laravel → cancelled at once, credit released, no dialog; output accepted → confirmation dialog, credit charged on confirm; a cancel simultaneous with the first-chunk acceptance resolves to the acceptance (D-028 final; the earlier "cancel wins" race rule is superseded); partial output never saved; Cancel disabled while the browser connection is lost; a cancel stops only that generation's work, provider abort best-effort, provider cost borne by the website. Unchanged: 2 workers, 5-min Queue Wait Expiry, 10-min Stream Replay Retention, 6/min, fairness policy** | **v0.8 (amended 28 Nov 2026)** |

### G.2 Must decide before implementation

**None remain.** The seven v0.8 points below were answered by the owner on 27 Nov 2026 (D-027) and are resolved; they are kept for traceability with the question that was asked and the answer that now applies. **\[Confirmed v0.8: D-027\]**

| # | Question asked in the v0.8 draft | Owner's answer (27 Nov 2026) and what the HLD now says | Where |
| --- | --- | --- | --- |
| Q1 | Do `cancelled` and `expired` (queue wait expiry) stay as statuses next to D-025's "Completed, Failed, Incomplete"? | **Resolved: kept.** A generation not claimed by any worker within 5 minutes becomes `expired`, with an alert in the UI and its credit released exactly once. Queue Wait Expiry is a different thing from the 10-minute Stream Replay Retention, which is never a status | B2.1, B3.1, C5, A6 U2, E |
| Q2 | On one page, may a second generation be started while the Output Box generation is still connected and running? | **Superseded 28 Nov 2026 by D-028:** one active generation per user; Generate stays disabled until it ends, also after Connection Lost. *Answer of 27 Nov, no longer valid:* at most 2 active generations per user, enforced by the backend with locking and the `active_slot` index, also against direct or simultaneous API requests; 2 workers serve all users. The frontend follows the agreed U2 rule: Generate is enabled after the panel's generation ends or after Connection Lost, and disabled at 2 active; the server stays authoritative. The per-user limit is not a global limit | A6 U1, U2, B2.1, C5 |
| Q3 | Wording for "Generating…", "Reconnecting…", background toasts, the limit reason and the completed message | **Resolved:** the owner let Claude choose clear, consistent wording. Final rules and texts are in the A6 U2 message table; background toasts are now outcome-specific | A6 U2, C6.4 |
| Q4 | Can a background generation that is still queued be cancelled? | **Superseded 28 Nov 2026 by D-028:** cancel while queued, processing or streaming, with the output-accepted credit rule (B2.1 step 10); still no Cancel control for background generations. *Answer of 27 Nov, no longer valid:* a generation can be cancelled only while it is still queued (not claimed by a worker); cancelling releases its credit exactly once; once processing starts there is no cancel. UI: Cancel in the Output Box while queued; background generations have no Cancel control in the MVP (Technical decision; the endpoint accepts any queued generation of the owner) | A3, A6 U2, B2.1, C5.1, C6.4 |
| Q5 | Accept the second worker on the 1 GB droplet and measure, or plan a larger server? | **Resolved:** 2 workers on the current 1 GB droplet; RAM, CPU and swap must be measured during testing; configuration alone is not proof; no automatic server upgrade (the owner decides, D-017) | C7.6, C9, F R34 |
| Q6 | Replay within about 2 s paced in the browser, or keep the original timing? | **Resolved, neither:** the server sends all stored events immediately, in order, with no artificial delay, then live events; the browser shows the text progressively with a typing effect and buffers new events behind it. The "about 2 s" pacing is withdrawn | C6.2, A6 U2, E |
| Q7 | A user's second generation may reach the 5-minute expiry under load from others. Accept? | **Resolved: accepted; fairness policy unchanged** (with D-028 a user has no second generation; any waiting generation may still reach the expiry under load). An unclaimed job is never silently discarded: it becomes `expired`, the UI shows an alert and the credit is released exactly once | C5 |
| Note | Only `MAX_TOKENS` with text counts as Incomplete | **Kept as documented**; checked against the Gemini docs in Phase 6, and any other "normal but cut-off" finish reason is agreed with the owner then | B2.2 |

### G.3 Can decide during implementation

None remain apart from the starting values marked in Part E. G-37 was confirmed in v0.6. The launch-content items in G.6 are owner tasks before public launch, not open decisions.

**Implementation questions from D-028** (technical, to investigate in Stage C; they become owner questions only if an answer would change behaviour):

1. *Aborting Gemini's streaming request from PHP:* which HTTP client `GeminiDriver` uses (Laravel HTTP client / Guzzle with a streamed body, or an SDK) and how it aborts a running stream (closing the body stream, a `progress` callback that throws, or a curl abort). Verify with a fake streaming server that the socket is closed and the worker process keeps running and takes the next job.
2. *Cancel detection while waiting for the first token:* a blocking read waits up to the first-token timeout (15–20 s). Confirm that a short read timeout or a progress callback allows a status check about every 1 s without breaking the first-token, idle and total timeouts or the heartbeat; measure the extra MySQL reads (one primary-key read per second per running generation, at most two at once).
3. *Token usage after an abort:* whether Gemini reports usage for an aborted stream. If not, Monitoring shows unknown tokens for cancelled attempts and the TPM window keeps the pre-call estimate.
4. *Race window (resolved by D-028 final):* the cancel transaction takes the user and wallet locks before the generation lock, so a worker accept that asks for the generation lock in those milliseconds wins. Under the final rule (first-chunk acceptance wins a simultaneous race) this is the intended behaviour, not a gap: the user is then asked and never charged without confirming. ~~If tests show this matters, the cancel can lock the generation row earlier~~ (withdrawn: locking earlier would favour the cancel, against the final rule). The C9 race tests verify both orders.
5. *Wording:* the Cancel dialog copy is now fixed by the owner (D-028 final, A6 U2 table). The cancelled-after-output panel text is still Claude's wording; the owner may adjust it.

### G.4 Technical decisions Claude makes

These follow the confirmed rules and don't need your approval. \[Recommended\]

- Gemini model choice after a Burmese test (G-29); `maxOutputTokens` and thinking configuration; finish-reason mapping.
- Optional admin 2FA mechanics (TOTP via Fortify, 8 recovery codes, `/auth` modes, rate limit, `app:reset-admin-2fa`).
- Superadmin Artisan command `app:create-superadmin` (D-039); no demote, suspend or delete commands.
- Metadata-only admin queries and resources, plus the automated test that scans admin responses for content fields.
- Duplicate-payment safeguards: purchase\_request\_id generation and reuse, unique keys, Stripe idempotency keys, row locking, one transaction per webhook event, amount/session checks (B3.3).
- Dashboard query implementation for Active Users, revenue and credits sold from Paid payments.
- Alert notifier: fingerprinting, 60-minute cooldown, follow-up after cooldown.
- Signup-bonus email hash (HMAC with `EMAIL_HASH_KEY`, written at bonus grant), forfeiture ledger row on deletion, separate tone tables, stream chunk retention 10 min.
- Generation execution guarantees (v0.7): job deadline and exception settings, `retry_after` and timeout values, atomic claim, claim token, call marker, watchdog (C5.1); queued status polling and the SSE opening rule (C6); payment reconciliation and checkout expiry after deletion (B3.3 D, B3.5); single lock order (C3); admin remember-me handling (A5); key indexes (C2).
- Google account linking flow (G-10), queue wait expiry 5 min (G-16), 6 generations per user per minute (G-17), timeouts, health thresholds, SSE intervals.
- Generation architecture mechanics (v0.8, amended by D-028): the `active_user_id` column and unique index (replacing `active_slot`); fairness by oldest `queued_at` (the running-count policy is kept but no longer changes the order); the cancel API contract (`accept_charge`, HTTP 409 `output_started` / `already_ended`, idempotent repeat), the conditional first-chunk accept (`processing → streaming`, `first_token_at`), the `generation_cancelled` ledger type and the `cancelled` stream event, cancelled partial text kept in the current view, worker cancel detection (a status read about every 1 s before the first chunk; afterwards combined with each chunk-flush transaction, no separate query, D-028 final) without killing the worker, immediate status checks on `online` and visibility, adopting another tab's active generation after a 409; `ended_at` and `outcome_acknowledged_at`; the `?last_event_id=` parameter; the stream endpoint's replay table; the typing-effect reveal buffer and its timing values; race handling with the generation row lock as linearization point (first-chunk acceptance wins a simultaneous cancel, D-028 final) and Cancel placement; the app-level tracker and its prop contracts; `sessionStorage` for the loss time and the anchored attempt schedule; acknowledge-then-toast; the 120/min tracking limiter and polling intervals; Supervisor `numprocs=2` (C2, C5, C6, C7.6).
- Server settings for the $6 droplet; schema, indexes, module structure, routes, caching; libraries (stripe-php, HTMLPurifier, DOMPurify, markdown-it, Lucide, Pest, Vitest, Playwright).

### G.5 Future production decisions

Postponed until production planning; none blocks the MVP.

| # | Decision | Notes |
| --- | --- | --- |
| P-1 | **Who deploys production**: the owner, Claude-assisted, or someone else | Undecided by design (C10.2) |
| P-2 | Production hosting size, automated backups, uptime monitoring | The $6 droplet is training-only |
| P-3 | Paid Gemini tier, backup model calls, additional providers | Extension points in C10.1 |
| P-4 | Stripe Live activation, taxes, invoices, statement descriptor | Configuration-only switch (C7.7) |
| P-5 | Commercial pricing and unit economics | Portfolio prices are not validated |
| P-6 | Target markets and geographic restrictions, including EU/Swiss/UK | The MVP scope note (G-8) is not a legal exemption |
| P-7 | Legal compliance review; refund policy; retention periods for financial records and the signup-bonus email hash (G-13b) | Legal review before commercial operation |
| P-8 | Production domain and email sending provider | SMTP set through `MAIL_*` (D-037) |
| P-9 | Optional 2FA for ordinary users | Future product consideration, not MVP |
| P-10 | Refund workflow: user requests, admin controls, full and partial refunds (G-36), credit reversal, refund ledger entries, Stripe refund sync, net-of-refund reporting | Out of MVP scope (G-12); a future version would need its own design |

### G.6 Before public launch (launch-ready content)

Development may use placeholders, marked as such. Before the site is shown publicly, the owner provides or finalises each item below. **\[Confirmed v0.5: G-34, G-8\]**

- [ ] About Us text
- [ ] Terms of Service, including the statement that the service is not intended for EU, Swiss or UK users (G-8)
- [ ] Privacy Policy, including Gemini free-tier data use, the signup-bonus email hash kept for each bonus email, including after deletion (F-Q1), and that admins can't read user content (G-9)
- [ ] Support email (Admin Settings → General)
- [ ] Social links, optional (Admin Settings → General)
- [ ] Website logo and favicon
- [ ] Legal review of Terms and Privacy Policy and of geographic/regulatory obligations: required before commercial operation, recommended before any public launch
- [ ] All placeholder content removed
