# Schema notes

`01_schema.sql` follows the Chapter III data dictionary (Tables 4 to 15). Eight
things differ, and Chapter III should be amended to match before your final
defense. Each one is a gap in the documented design, not a preference.

## 1. `learning_activity.topic_progress_id` — ADDED

Your data dictionary links a learning activity only to a `resource_id`. There
is no column anywhere that says which **topic** an activity is about.

That breaks the core loop of the study. To compute per-topic mastery you have
to trace a scored answer back to a topic:

    attempt_response -> activity_item -> learning_activity -> ???

Without this column the chain stops at the resource. One PDF can produce nine
topics, so "which topic did the learner just get wrong" becomes unanswerable,
and adaptive recommendation cannot work.

**Chapter III change:** add `topic_progress_id INT(11), FK, nullable` to Table
10 (Learning Activity), referencing `TOPIC_PROGRESS.topic_progress_id`.

## 2. `topic_progress.scored_items` — ADDED

The mastery model shows "No data" until a topic has at least 5 scored items.
Your documented `TOPIC_PROGRESS` stores `mastery_score` but not how many items
produced it, so every screen would need a `COUNT` join against
`attempt_response` just to decide whether to show a number.

Keep this counter in step with `attempt_response` inside the same transaction
that recalculates `mastery_score`.

**Chapter III change:** add `scored_items INT(11), NOT NULL, default 0` to
Table 12 (Topic Progress).

## 3. `resource_chunk` table — ADDED

Extraction turns an upload into plain text, which is then split into
overlapping chunks of about 700 words. Chunks are the unit sent to the language
model: a 40-page reviewer will not fit in one request, and sending a whole
document with every chat message would be slow and, on a metered provider,
expensive.

Your ERD has no table for this, so there is nowhere to put the extracted text.

**Chapter III change:** add RESOURCE_CHUNK as a new entity, one-to-many from
LEARNING_RESOURCE, with `chunk_id` PK, `resource_id` FK, `chunk_index`,
`content`, `word_count`, `created_at`.

## 4. Extraction bookkeeping on `learning_resource` — ADDED

Seven columns: `original_name`, `file_size`, `char_count`, `chunk_count`,
`extract_engine`, `extract_message`, `processed_at`.

Your Table 6 stores `processing_status` but nothing about the outcome. Without
these the interface cannot tell a learner why a file failed, how much text was
read, or when it was processed.

**Chapter III change:** add these seven attributes to Table 6.

## 5. `bloom_level` reference table — ADDED

Not in your ERD. It stores the six Bloom levels and their weights so the
mastery formula has one authoritative source, and so you can cite the weights
in Chapter III without digging through code.

This is optional. If your panel objects to a table outside the ERD, move the
weights into a PHP constant instead. Do not scatter them across both.

## 6. `login_attempt` table — ADDED

Not in your ERD. One row per **failed** sign-in attempt, holding the email tried,
the address it came from, and when.

Without it the login form accepts unlimited password guesses at whatever rate
the network allows, which is the only thing standing between a weak password and
an account. `includes/security.php` refuses an email and address pair after
five failures in fifteen minutes, and refuses an address entirely after twenty
failures across any emails, which is what stops one attacker spraying a single
common password across many accounts.

Three design points a panelist may ask about, all deliberate:

1. **No foreign key to `user`.** Attempts against an email that does not exist
   must be counted too. If they were not, the throttle would itself answer the
   question "is this email registered?": unlimited guesses at an unknown
   address, five at a real one.
2. **Only failures are stored, and a successful login deletes the rows for that
   email and address.** A learner who mistypes four times and then gets it right
   is not punished, and the table holds no record of anybody's successful
   sign-ins, which would be a log of when each participant was studying.
3. **Pruned on each successful login**, not by a scheduled job, because this
   project has no scheduler. Rows outside the window are deleted then, so the
   table stays small on its own.

If your panel objects to a table outside the ERD, the alternative is no rate
limiting, and that is a worse answer. The table is cheap to describe: three
columns and two indexes.

## 7. `user.avatar_path` -- ADDED

One nullable VARCHAR(255) on `user`, holding the path to that learner's profile
picture relative to the project root, or NULL when they have not set one.

The storyboard's profile screen shows an avatar, so the screen was already
drawing one; until now it was a coloured circle that never changed. A learner
can now upload a real picture, and a learner who has not gets their initials.

Two questions a panelist might ask:

1. **Why a column rather than a filename derived from the user id?** Because
   `01_schema.sql` starts with `DROP DATABASE`, so ids restart at 1 on every
   reimport while old files stay on disk. A derived name would hand the next
   user 1 the previous user 1's photograph. The stored path carries 12 random
   bytes, so it cannot collide across reimports.
2. **Why is the file not in the web root?** It goes to `storage/avatars/`, which
   `storage/.htaccess` denies Apache from serving or executing, and reaches a
   page only through `app/actions/avatar_show.php`. That endpoint takes no user
   id at all: it serves the session's own picture, so there is no parameter for
   anybody to change. See README section 6f.

## 8. `activity_item.topic_progress_id` and `activity_item.bloom_level` -- ADDED

Two nullable columns on `activity_item`, added when Generate Mock Examinations
was built.

Until then an item's topic and Bloom level came from its activity, because a
practice set is one topic at one level. A mock examination is neither: it spans
several topics and several levels by design, so each item has to say which topic
it is evidence for and how hard it was.

Everything that reads them uses the item's value and falls back to the
activity's. A practice set leaves both NULL and behaves exactly as before, which
is why adding these changed no existing mastery figure. `tests/attempts_test.php`
passed unaltered across the change, and that is the evidence.

One implementation note worth keeping, because it cost an hour. The natural way
to write the fallback is `COALESCE(ai.topic_progress_id, la.topic_progress_id) = ?`.
Do not. SQLite takes type affinity from the column on the left of a comparison,
and `COALESCE(...)` is an expression with no affinity, so the bound parameter
stays TEXT `'1'` and never matches INTEGER `1`. Every mastery score silently
became zero. MySQL coerces the two and hides it. `mastery_recalculate()` compares
each column to the parameter separately for that reason.

---

# Design limitations worth knowing

These are faithful to your ERD. They are not bugs, but they will shape what the
system can do, and a panelist may notice.

## Topics are scoped to a single resource

`topic_progress` has a `UNIQUE (user_id, resource_id, topic_name)` constraint,
which follows your ERD. The consequence: if "Fourier Transforms" appears in two
different uploaded PDFs, the learner gets **two separate mastery scores** for
what is really one topic.

Options if you want one score per topic:

1. Drop `resource_id` from `topic_progress` and make the key
   `(user_id, topic_name)`. Simplest, and it matches how learners think.
2. Add a `topic` table and let many resources map to one topic. Cleaner, more
   work.

Decide before you write the analysis code. Changing it later means migrating
data.

## Subscription contradicts the non-commercial decision

Chapter I describes EduFlex as a free, non-commercial prototype, and you
removed the revenue model in favour of a sustainability section. The ERD still
carries a `SUBSCRIPTION` table with `plan_type` and `expires_at`.

The schema creates every account with `plan_type = 'free'`, so nothing breaks.
But you should decide which is right and make the manuscript agree with itself.
A panelist reading both will ask.

## Attempts do not record which Bloom level was answered

`activity_item` has no `bloom_level`; it lives on `learning_activity`. That is
fine as long as every item in one activity shares a level, which is how the
generator is specified. If you later mix levels inside one activity, the
mastery weighting will silently use the wrong weight. Add `bloom_level` to
`activity_item` at that point.

## Email verification and trusted browsers (10 October 2026)

`user.email_verified_at` records confirmed email ownership. Existing accounts
are preserved and verify on their next untrusted sign-in after SMTP is enabled.
`email_verification` holds one current code per account, its browser-session
binding, credential signature, expiry, guessing lockout, and email send quota.
Codes are password-hashed. Resends replace the old code without resetting guesses.
`trusted_browser` stores SHA-256 hashes of random 256-bit cookies, bound to the
account's current email/password credentials and expiring exactly seven days
after code verification. Ordinary sign-in does not extend this expiry.
Times used for expiry and quotas are Unix seconds, independent of SQL timezone.
Both new tables cascade on account deletion. Code and trust secrets are excluded
from data exports. Password/email changes revoke them. Apply through
`php tools/migrate.php --apply`, never by reimporting the fresh-install schema.

`trusted_browser.registration_pending` is an additive flag for the registering
browser's one-time grant. New registrations set it to 1 without marking the email
verified or sending a code. The first correct-password login atomically changes
it to 0 and starts seven days of trust. The pending grant itself expires after
seven days if unused. Existing trust rows default to 0, preserving their original
expiry. This separates optional profile email verification from the initial
browser grace period; subsequent new-browser or expired-trust logins still need
an emailed code. No existing account is granted this exception retroactively.

## 9. `user.is_admin`

Added 1 November 2026, for the support queue in `app/admin.php`.

`TINYINT(1) NOT NULL DEFAULT 0`. One flag marking a project team member who may
read every learner's support requests and change their status.

Chapter III has no admin role. The adviser asked for one at the second
consultation, because Module 7 recorded a request and then nobody could see it:
the `status` column was written as `open` at creation and no code ever changed
it, so "View Request Status" showed "Recorded" forever.

**It is set by hand and nothing in the interface grants it.** There is no
promote button, no admin registration and no "first user becomes admin". A flag
no code can write is a flag no bug can hand to a learner.
`tests/admin_test.php` greps the source for any statement that writes it.

The default of 0 means every account that existed before this column keeps being
a plain learner.

Write this into the Chapter III data dictionary before the defense, along with
the other eight.

## 10. `trusted_browser` PRIMARY KEY `(token_hash, user_id)`

Changed 2 November 2026. It was `(token_hash)` alone.

The cookie holds one token, and that token identifies the BROWSER. Keyed on the
token alone, a browser could be trusted for exactly one account: trusting a
second minted a new token and overwrote the cookie, so the first account's row
stayed in the table while the browser no longer held its token. Every later
sign-in as that account asked for an emailed code again.

Patrick hit this switching between his learner account and the team account
`eduflex54@gmail.com` in the same browser. Reproduced with two accounts in one
cookie jar: the first was challenged on every single login, the second never.
His table held four unreachable rows for one account and three for another.

Widening the key lets one browser carry a row per account. No column was added
and no row was lost; `tools/migrate.php` applies it with
`DROP PRIMARY KEY, ADD PRIMARY KEY (token_hash, user_id)`.

`trusted_browser_store()` changed with it: it now reuses this browser's existing
token rather than minting a new one. **Both halves are needed.** The key alone
still leaves the cookie being overwritten; the reuse alone cannot store the
second row, and registration fails with "Could not create the account."

## 11. The whole `support_reply` table

Added 19 November 2026, so the project team can answer a support request and
the learner can answer back.

Before this the team could only change a request's status. A learner saw
"Being looked at" or "Resolved" and never learned what had been found or what
to do next. One row per message under a request; the request's own `message`
column stays the first message of the thread, so nothing already stored moves.

Columns:

- `request_id` cascades on delete, so deleting a request, or the learner who
  sent it, removes the whole conversation.
- `author_id` is `ON DELETE SET NULL`. If a team account is deleted the reply
  stays, because the learner was told something and should still be able to
  read it. The screen then shows "Project team" without a name.
- `from_team` is written at the moment of the reply, never derived later from
  `user.is_admin`. Revoking a team member's flag must not rewrite history and
  relabel their old replies as the learner's.

Rules held in `includes/support.php` and `includes/admin.php`, all asserted in
`tests/support_test.php` and `tests/admin_test.php`:

- A learner can reply only on their own request, checked in SQL by
  `user_id`, never from the session alone.
- A learner cannot reply on a closed request. Replying on a resolved one
  reopens it, so the team sees it again.
- A team reply on an open request moves it to "Being looked at", and tells the
  learner through `notify()`, once per reply.
- The team is NOT notified when a learner replies. The bell opens
  `notifications.php`, a learner page that team accounts are redirected away
  from, so a count there could never be cleared. The help desk instead marks
  each request whose last message is the learner's as "Needs a reply".

Chapter III has no such table. Like `user.is_admin` (section 9), it extends
Module 7 beyond the data dictionary and needs writing into the manuscript.

## 12. `exam_track` and `exam_subject_area` — ADDED

The oral defense panel (Mr. Gian Carlo Cataraja, Engr. Dennis Durano and
Ferolino) asked for EduFlex to guide people preparing for licensing and
qualifying examinations: Civil Service, Insurance Commission, professional
certifications, college entrance and PRC board reviews.

A **track** is one such examination. Its **subject areas** are what the Exam
Readiness score is weighted by, and what a mock examination draws items in
proportion to.

**`to_verify` is on every seeded row, and it is not decoration.** EduFlex does
not hold the official table of specifications for any of these examinations.
The subject area NAMES seeded are the published components; the WEIGHTS are
split evenly because the real ones are not known. A weight invented by a
developer and displayed as fact is exactly what a panelist who sits on that
board will catch.

The flag stays set, and the interface says the figures are unconfirmed, until
the team checks each one against the governing body's own published table
(PRC, CSC, Insurance Commission, UP, the certifying body). Do not clear it by
guessing.

`created_by_user_id` is what keeps rule 4 (every learner query scoped by
`user_id`) true here. NULL means a seeded track, shared and read only. A value
means one learner's Custom track, and no other learner can see or edit it.

`slug` exists so a seed can be re-run without duplicating a row. It is NULL for
Custom tracks, and MySQL permits many NULLs inside a UNIQUE index, which is
what makes one column serve both cases.

## 13. `user_exam_track` — ADDED

Which examinations a learner is preparing for, and when they sit them.
`target_exam_date` drives the dashboard countdown. `is_active` marks the one
track that readiness and recommendations are computed against, because a
learner may register for more than one.

## 14. `topic_subject_area` — ADDED

The mapping from a detected topic to a subject area of the learner's track.
Written automatically after topic detection and correctable by hand, which is
why `mapped_by` records which it was.

**`topic_progress_id` is the PRIMARY KEY, not half of a composite.** One topic
belongs to one subject area, so correcting a mapping is a replace rather than a
delete and an insert. Learner scoping is inherited through `topic_progress`,
which is already keyed on `user_id`.

## 15. `plan` and `plan_limit` — ADDED

The panel also asked for a business model. `plan` is the catalogue; `plan_limit`
holds what each plan allows.

**The limits are rows, not PHP constants.** The revision brief asked that the
team be able to change them without a code change, and a key/value table also
means a new limit later needs no migration at all.

`limit_value` carries both an allowance and a feature flag on purpose:

- `-1` unlimited
- `0` not allowed on this plan
- any other number is the allowance

A separate feature table would be a second place to look for the same answer.

## 16. `usage_counter` — ADDED

What a learner has spent against a limit. `period_start` is the day for a
per-day allowance and a fixed sentinel date for a lifetime one, so both shapes
share one table and one primary key.

## 17. `subscription.plan_id` — ADDED, and the contradiction above is resolved

The `subscription` table predates the plan catalogue. It is **reconciled, not
replaced**: `plan_type` stays as the code string that `includes/subscription.php`,
the Settings card and 48 existing checks already read, and `plan_id` points at
the catalogue row that carries the limits. Nothing was dropped.

**One difference between the two upgrade paths, deliberately.**
`02_migrations.sql` adds the column but NOT the foreign key, because
`IF NOT EXISTS` on a constraint is not portable between MariaDB and MySQL and a
hand import must not stop halfway. `tools/migrate.php` checks
`information_schema` and adds the constraint, so a database upgraded with the
script ends up identical to a fresh install. A database upgraded by importing
the SQL file by hand will have the column without the constraint, which is
harmless because `plan_id` is written by code, never by cascade.

**This also answers the open question recorded further up this file.** The note
"Subscription contradicts the non-commercial decision" asked which of the two
was right. The panel decided: EduFlex has a business model, so the
`SUBSCRIPTION` table in the ERD was right all along and Chapter I is what needs
revising.

## 18. `payment` — ADDED

A **simulated** checkout. No payment gateway is integrated and none is
pretended. A learner records a reference number; a team member approves or
rejects it in the help desk; approval is what moves the subscription.

The point where GCash or PayMongo would connect is marked in
`includes/payments.php`. Do not let the manuscript imply that money can
actually change hands.

## 19. `institution` and `institution_member` — ADDED

The Institutional plan: a group of learners under one administrator, which is
the review centre and school segment the panel named. `seats` is the cap the
administrator has paid for; membership is the join table.
