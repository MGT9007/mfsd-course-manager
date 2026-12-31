# MFSD Course Manager 4.0.0 — pacing admin (build list #27)

Spec: `handovers/specs-2026-10-23/COURSE_6_WEEKS_TechSpec_v1_5_0.md`, sections 3.2–3.9. Needs MFSD Ordering 2.0.0.

## New Pacing tab
- **Course settings**: pacing on/off, unlock time (00:00–23:59, anything else is refused and nothing saved; warns if the site time zone isn't a named zone like London), course length.
- **Task schedule**: unlock day per task (blank = opens with the task before it), the resulting "Week N Day", and the week-free page address.
- **Apply default schedule**: Mon / Wed / Sat; HP Debate left blank so it opens with the Wheel.
- **Re-sequence with a dry run**: paste `slug, week, task number` lines in the new order → **Check** shows which enrolled children would be affected, nothing saved → tick "I've read the dry run" → **Apply this order**. Apply is refused unless that exact text was checked, on the same course, with the confirm box ticked.
- **Pacing check**: every enrolment — start date, test family, problems (no start date; unfinished tasks now before finished ones), next task and when it opens; plus the "locked, no start date" list.

## Enrolments tab
- Red warning list of children locked with no start date.
- Start date column: date picker (Mondays) → **Change…** shows which tasks would lock again or open now → **Confirm change**. Logged.
- Pacing column: Normal / Test family (with note) and **Turn pacing back on**.
- Enrol form needs a start Monday (defaults to the next Monday); uses `mfsd_enrol_student()`, which refuses re-enrolling.
- Remove enrolment / delete course confirmations now warn that a paced child gets locked out.
- **Parent links**: list, **Add parent link** (parent roles parent / registeredparent / prepurchaseparent; child role student; no duplicates; one primary contact per child), and **Make test family** per link (only for a child actually linked to that parent).

## Other
- Week pickers (Add task, inline edit) go up to the longest course length instead of a fixed 6.
- Every new action: `manage_options` + nonce.
- Tests: `php tests/run.php` (46): admin and nonce on every action, links, test family, start date, dry run then apply, save pacing. They load `../mfsd-ordering/includes/class-mfsd-pacing.php`, so run them with both plugin folders side by side.

## Parent links table (checked on the academy, 29 Dec 2026)
`wp_mfsd_parent_student_links`: `link_id` (PK), `parent_user_id`, `student_user_id` (both required), `relationship_type` (default 'parent'), `is_primary_contact` (default 0), `link_status` enum pending/active/suspended/revoked (default 'active'), `created_at` / `updated_at` (default now), `notes`. UNIQUE (parent_user_id, student_user_id). Add link writes the two required IDs plus link_status and is_primary_contact; everything else takes its default. Duplicates are refused by the form and by the unique index.

# 4.1.0 — page addresses saved in one clean form (#27 step 3 batch 1, review M1)
`mfsd_cm_clean_page_url()`: a page address typed or pasted as a full URL on this site is saved as a path `/a/b/` (one leading and trailing slash, query dropped). A URL on another domain is kept whole. Blank → none. MFSD Ordering 2.1.0 matches moved pages on exactly this form. Tests: 51.
