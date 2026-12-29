# Badge / Coin / RAG / Shimmer Config — Current State Inventory

Version 1.0 | 19 August 2026
Status: as-built audit, not a proposal — every line below was confirmed by direct code read, not inferred from tickets or specs.

---

## Purpose

Before any further schema migration or Quest Log cutover work happens, this document maps **every place** badge/coin/RAG/shimmer config currently lives across the codebase — which file, which exact constant/option, who writes it, and who reads it live. No code changes are described here.

---

## 1. Quest Log (`mfsd-quest-log`)

### 1.1 `WEEK_BADGES` — `includes/class-quest-log-engine.php:15-39`
`badge_slug => task_slug`, grouped by week (1/2/3).

**Read by (award logic):**
- `evaluate_all()` (line 74-80) — runs on every Quest Log page load; iterates all three weeks.
- `evaluate_week()` (line 85-116) — for each badge in the week, checks `wp_mfsd_task_progress` status, calls `maybe_award_task_badge()` on completion, and drives the week-complete/week-achiever chest logic (`completed_count === count($badges)`).

### 1.2 `RAG_BADGES` — `class-quest-log-engine.php:50-54`
`week_num => badge_slug` (badge_rag_w1/w2/w3).

**Read by:** `maybe_award_task_badge()` (line 121-146) — determines whether the badge being awarded is that week's RAG badge, to pick the right coin value.

### 1.3 `RAG_COINS` — `class-quest-log-engine.php:57-61`
`week_num => coin value` (10 / 15 / 20 — Spark / Ember / Blaze).

**Read by:** `maybe_award_task_badge()` — coin value for RAG badges specifically.

### 1.4 `COIN_TASK` / `COIN_WEEK_COMPLETE` / `COIN_WEEK_ACHIEVER` — `class-quest-log-engine.php:42,46-47`
- `COIN_TASK` (10) — default coin value for every non-RAG task badge, read in `maybe_award_task_badge()`.
- `COIN_WEEK_COMPLETE` (25) / `COIN_WEEK_ACHIEVER` (50) — week-milestone chest bonuses, read in `evaluate_week()`. **Not per-task** — confirmed out of scope for any per-task config migration.

### 1.5 `WEEK_CONFIG` — `includes/class-quest-log-renderer.php:12-45`
`badge_slug => {label, image filename}` per week, plus a week `title` string.

**Read by (display logic):**
- `render()` (line 50-80) — determines the "active" (first incomplete) week for auto-expand.
- `render_week_section()` (line 191-376) — builds the actual badge grid: label, image, earned/locked state, chest hint text ("Complete all N tasks").

### 1.6 `$stages` (RAG evolution) — `class-quest-log-renderer.php:382-386`
Hardcoded inline in `render_rag_evolution()`: `week_num => {name, slug, image_lit, image_dark}` — **a fifth independent copy** of the RAG badge slug list, separate from `RAG_BADGES` (engine.php) and from `WEEK_CONFIG`'s own `badge_rag_w*` entries. Currently consistent with the other two, but is its own hardcoded source, not derived from either.

**Read by:** `render_rag_evolution()` (line 381-416) — the Spark → Ember → Blaze fire-path graphic.

### 1.7 `$all_badges` — `admin-page.php:17-39`
`badge_slug => label`, grouped under string keys `"Week 1"` / `"Week 2"` / `"Week 3"`.

**Read by:** the Shimmer Sweep + Coin Spin settings table rendering only (~line 320-370) — this is **admin-settings-UI-only**, not award or student-facing display logic.

**Confirmed drift (two distinct problems, not one):**
1. **Missing entries** — `badge_solution_lens` and `badge_life_wheel` are absent entirely (matches the known MYF-332 finding).
2. **Wrong grouping** (new finding, not previously documented) — `badge_junk_jobs` is listed under `"Week 1"` here, but is Week 2 in both `WEEK_BADGES` and `WEEK_CONFIG`. This is a third, independent kind of drift beyond just "missing" — a badge present in all three lists but *mis-grouped* in this one.

Consequence: a badge missing from `$all_badges` can never be given Shimmer/Coin Spin config via the admin UI at all today, regardless of what `wp_mfsd_task_order` eventually contains.

### 1.8 `mfsd_quest_shimmer_config` (wp_option, JSON string)
Shape: `{ [badge_slug]: { on: bool, interval: int (2-30) } }`.

- **Written by:** `admin-page.php` settings-save handler (~line 93-103) — sourced from the `$all_badges`-driven settings form, so it inherits `$all_badges`' gaps.
- **Read by (live, on every page load):** `mfsd-quest-log.php`'s `get_animation_css()` (line 117-132) — for each badge marked `on`, emits a CSS rule `.ql-badge-card.earned[data-badge="{slug}"] .ql-badge-image-wrap::after { animation: ql-shimmer {interval}s ...}`, injected via `wp_add_inline_style()`. This is the **only** place shimmer config actually takes visual effect.

### 1.9 `mfsd_quest_coin_config` (wp_option, JSON string) — confirmed OUT OF SCOPE
Shape: `{ header: {on, interval}, badges: { [badge_slug]: {on, interval} } }`.

- **Written by:** same admin-page.php handler (~line 106-121).
- **Read by:** same `get_animation_css()` (line 135-156) — `header` drives the single global wallet-icon coin-spin animation; `badges` (despite being badge_slug-keyed, structurally identical in shape to shimmer) drives each badge's mini-coin spin.
- **Note:** `coin_config.badges` is shape-identical to `shimmer_config` (both are `{badge_slug: {on, interval}}`), which could read as "should migrate the same way" — but this was explicitly audited and excluded by Mark's own confirmed decision (per-location, not per-badge, in intent). Flagging the shape similarity here so it isn't mistaken for an oversight later.

### 1.10 Global animation toggles — `mfsd_quest_anim_{float,border_glow,fire_flicker,chest_wobble,locked_pulse,progress_shine}` (wp_options, `'1'`/`'0'` strings)
Global only, no per-badge or per-task relationship. Written/read in `admin-page.php` and `mfsd-quest-log.php::get_animation_css()`. Out of scope, no ambiguity here.

---

## 2. Home Widgets (`mfsd-home-widgets`)

### 2.1 `mfsd_hw_task_badge_map()` — `includes/frontend.php:637-646`
`task_slug => badge_slug`. **Confirmed: 6 entries only**, covering just the Week 1 tasks (`solution_lens`, `word_association`, `junk_jobs`, `personality_test_week_1`, `super_strengths`, `rag_week_1`). Nothing for any Week 2 or Week 3 task (~11 more tasks unmapped).

**Called from:** `mfsd_hw_card_progress()` (line 777 onward) — specifically line 807 (`$task_badge_m = mfsd_hw_task_badge_map();`), consumed around line 894 to derive `$derived_slug`, which drives the badge shown on the home-page "MY ACHIEVEMENTS" (student) / "STUDENT PERFORMANCE" (parent/teacher) widget card — it looks up the student's *most recently completed task's* slug in this map, then queries `wp_mfsd_badges` for that specific badge.

**Consequence of the gap:** once a student's latest completed task is anything from Week 2 or 3, `$derived_slug` resolves to an empty string. The code has a fallback (line 902) that then just shows the student's most-recently-*earned* badge overall instead of the one tied to their latest task. This is a **silent wrong-badge-shown bug, not a crash** — it already exists today, independent of anything in this migration effort.

### 2.2 `mfsd_hw_task_icon_map()` — `includes/frontend.php:651-660` (adjacent, not badge-related)
Same `task_slug` keys, same 6-entries-only gap, but maps to an emoji rather than a badge slug — not part of what was asked (no badge slug/image/coin/RAG involved), noted only because it's the same drift pattern sitting right next to it in the same file.

---

## 3. Ordering (`mfsd-ordering`) — `wp_mfsd_task_order`

### 3.1 Full current column list
| Column | Added | Status |
|---|---|---|
| `id`, `course_id`, `week`, `task_no`, `sequence_order`, `task_slug`, `display_name`, `active` | original | live, in use everywhere below |
| `badge_slug`, `badge_image`, `coin_value` (default 10), `is_rag`, `counts_for_week_badge` (default 1) | MYF-329, shipped v1.3.0 | **committed, pushed, backfilled and confirmed by Mark** against the Foundation Course |
| `shimmer_enabled` (default 0), `shimmer_interval` (default 5) | MYF-340, shipped v1.5.0 | committed, pushed — **not yet backfilled/confirmed** |

### 3.2 `mfsd_get_course_badge_config( $course_id )` / `mfsd_get_course_week_titles( $course_id )` — `mfsd-ordering.php`
Return all 7 config fields (badge_slug/image/coin_value/is_rag/counts_for_week_badge/shimmer_enabled/shimmer_interval) grouped by week, and week titles respectively.

**Confirmed caller today:** nothing calls `mfsd_get_course_badge_config()` except `mfsd-ordering.php` itself (i.e., no external plugin uses it yet). `mfsd_get_course_week_titles()` is called by `mfsd-course-manager.php` (for the Task Order tab's week-header display) and by ordering itself. **Quest Log does not call either function** — it is still entirely on `WEEK_BADGES`/`WEEK_CONFIG`/`$all_badges` (Section 1), untouched.

### 3.3 Every other reader of `wp_mfsd_task_order`, and exactly what they select
Checked precisely (not just grepped for column names, which produced false positives against unrelated plugins' own `badge_slug`-shaped data):

| Plugin | File | Columns selected | Touches new columns? |
|---|---|---|---|
| `mfsd-course-manager` | `mfsd-course-manager.php` | `SELECT *` (admin AJAX) + explicit `sequence_order`, `course_id` | **Yes** — this is the only plugin whose UI reads/writes the new columns, via its own Task Order tab |
| `mfsd-home-widgets` | `includes/frontend.php` | `task_slug`, `display_name` (named columns) | No |
| `mfsd-parent-portal` | `includes/class-parent-portal-data.php` | `task_slug`, `display_name`, `task_no` (named columns) | No — has its own separate `get_metadata()` map (task_slug → name/icon/description/url) for portal display, a further adjacent hardcoded list, not badge-related |
| `stevegtp` (AI context builder) | `includes/class-stevegpt-context.php` | `display_name`, `week`, `task_no`, `sequence_order` (named columns, joined to `mfsd_task_progress`) | No |

**Conclusion:** the two new schema additions (MYF-329's five columns, MYF-340's two columns) are currently inert everywhere except Course Manager's own admin screen — nothing else queries them, so nothing outside Course Manager can currently be affected by them.

---

## 4. The two real Quest Log tables — confirmed out of scope for this mapping

### 4.1 `wp_mfsd_badges` — `includes/class-quest-log-db.php:23-33`
`id, student_id, badge_slug, coins_awarded, earned_at, metadata (JSON)`, unique on `(student_id, badge_slug)`.

This is a **student's earned-badge history** — one row per badge a specific student has actually earned, written once by `award_badge()` and never updated. It is not config: it has no `image`, `coin_value` as a *rule*, or `is_rag` column — `coins_awarded` is just a historical snapshot of what was paid out at the time, not a live rule. `badge_slug` is the join key back to whatever list currently defines that slug's label/image/rules (today: the hardcoded lists in Section 1; in future: `wp_mfsd_task_order`) — that lookup happens by string-matching `badge_slug`, no foreign key exists or is needed.

### 4.2 `wp_mfsd_wallet` — `includes/class-quest-log-db.php:36-49`
`id, student_id, transaction_type (earn/spend/bonus/refund), source, coins, minutes_equivalent, balance_after, description, created_at`.

A **coin transaction ledger** — one row per coin movement, `source` is a free-text label (often a badge_slug, sometimes not — e.g. `teacher_bonus`). Also pure history, not config.

**Both tables are correctly out of scope for any config migration.** Neither has been touched, read from, or written to differently by anything in MYF-329/330/331/339/340. The "linking" between config and history is — and always has been — the shared `badge_slug` string value, not a schema relationship.

---

## 5. Summary — every independent copy of this data found, in one place

| # | List | File | Entries | Read for |
|---|---|---|---|---|
| 1 | `WEEK_BADGES` | quest-log engine.php | 17/17, correct | Award logic |
| 2 | `RAG_BADGES` | quest-log engine.php | 3/3 | Award logic (RAG coin lookup) |
| 3 | `WEEK_CONFIG` | quest-log renderer.php | 17/17, correct | Display (badge grid) |
| 4 | `$stages` | quest-log renderer.php | 3/3 | Display (fire path) |
| 5 | `$all_badges` | quest-log admin-page.php | 15/17 — missing 2, plus 1 mis-grouped | Admin settings UI only |
| 6 | `mfsd_hw_task_badge_map()` | home-widgets frontend.php | 6/17 | Home widget badge selection |
| 7 | `mfsd_hw_task_icon_map()` | home-widgets frontend.php | 6/17 | Home widget icon (not badge-related) |
| 8 | `wp_mfsd_task_order` columns | ordering (new) | 17/17, backfilled for badge/coin/RAG; shimmer columns added but not yet backfilled | Course Manager UI only, today |

Eight independent places this same underlying fact ("which badge belongs to which task, with what image/coins/RAG-ness") is expressed, seven of them in code/options, one in the new database columns — and no two of them are currently guaranteed to agree with each other by anything other than manual discipline.
