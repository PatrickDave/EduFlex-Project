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

## 12. `support_request.bell_dismissed_reply`

Added 3 December 2026, so the project team can clear an item from the help
desk bell without changing the request itself.

The team's bell is not stored notifications. It is worked out live from the
queue: every open or in-progress request whose last message is the learner's
(`admin_needs_reply()`). There was nothing to delete, so "delete" here means
"stop showing this one in the bell".

- `NULL`: not dismissed. This is the default, so every existing request
  behaves exactly as before.
- A number: the newest `support_reply.reply_id` for that request when it was
  dismissed, or `0` when it had no replies yet.

The bell hides a request only while that number still equals its newest
reply id. When the learner writes again, the id moves and the request comes
back on its own, so a dismissal can never swallow a new message. Reply ids are
compared rather than timestamps because SQLite and PHP disagree about the
clock (CLAUDE.md rule 13).

Only the bell reads it. Manage Requests, the dashboard's "Needs a reply" count
and the request's status are all unaffected; the request is still in the queue.

Chapter III has no such column. It extends Module 7, like section 11.

## 13. `activity_item.accepted_answers`

Added 3 December 2026 with Identification Practice, from the panel's
recommendations.

An identification question is answered by typing, so a correct answer can be
written more than one way: "DNA" or "deoxyribonucleic acid". When the model
writes an identification question it also lists those alternatives, and they
are stored here as a JSON list. `NULL` for multiple-choice items, which have
their options instead.

Marking compares the typed answer against `correct_answer` and this list after
ignoring capitals, spacing, punctuation and a leading "the/a/an"
(`assess_normalize()` in `includes/assessments.php`). Only an answer that still
does not match goes to the AI checker. `identification_validate()` refuses an
alternative that is the same as the answer once normalised, or longer than 80
characters.

`TEXT` rather than `JSON` so the SQLite test suites can create it unchanged.

## 14. The whole `response_check` table

Added 3 December 2026, alongside section 13.

One row per typed (identification) response, saying how it was marked:

- `exact`: matched the answer key after normalising,
- `accepted`: matched one of the alternatives in `accepted_answers`,
- `ai`: did not match, and the AI checker judged it; `detail` holds its
  one-sentence reason,
- `none`: did not match and the AI checker was unavailable, so it stays wrong;
  `detail` says so.

Blank answers get no row. Multiple-choice answers get no row: they are marked
by comparing option text, which needs no explanation.

It exists so the review screen can tell a learner, and a panel, exactly which
marks came from the AI rather than from the key. `is_correct` on
`attempt_response` is still the only thing mastery reads.

Keyed on `response_id`, cascading, so deleting an attempt or an account removes
these with it. Chapter III has no such table.

## 15. `plan`, `institution` and `institution_member`

Added 3 December 2026, from the capstone panel's recommendation that EduFlex
have a sustainable business model: Free, Premium and Institutional.

**No payment of any kind.** There is no price charged, no processor and no
card field. Premium and Institutional are granted by the EduFlex team from
the admin dashboard (Plans and Institutions, and the Subscription card on a
learner's account). `subscription_cost_statement()` says so on Settings and
in the Terms.

`plan` holds each plan's live settings so the team can change them without a
code change:

- `daily_generations`: new AI-written question sets in a rolling 24 hours.
  `NULL` is unlimited, `0` is none.
- `weekly_mock_exams`: new mock examinations in a rolling 7 days. Retaking an
  existing one creates no new examination, so retakes are always free.
- `advanced_analytics`, `study_plan`, `group_access`: the Premium and
  Institutional extras, which are new features rather than existing ones
  moved behind a wall.
- `is_offered`: whether the plan is shown as available. Free cannot be
  withdrawn, because every account falls back to it.

Both windows are measured on the database's clock, because
`learning_activity.generated_at` is written by the column default (rule 13).

**Nothing is enforced until this table exists.** A database that has not been
migrated behaves exactly as EduFlex did before plans, rather than limiting
learners against settings nobody has looked at.

`subscription` itself is unchanged. Its `plan_type` now also takes
`institutional`; `status` and `expires_at`, which existed since the first
schema and were never written, are now set by the team. A plan whose status is
not `active`, or whose `expires_at` has passed, gives the learner Free's
settings while still showing which plan they had.

`institution` is a partner school. `institution_member` puts a learner in at
most one (its primary key is `user_id`) and cascades from both sides, so
deleting an account or an institution removes the membership. The team sees
each institution's members and their progress as a group: average mastery,
average score and how many were active in the last 30 days.

Chapter III's data dictionary describes `plan_type` as "free or premium". The
third value and all three tables extend it and need writing into the
manuscript.

## 16. Pricing: `plan.price_monthly`, the `pro` plan, `subscription.activation`, `app_setting`

Added 3 December 2026 for the Subscription and Pricing revision: Free PHP 0,
Student Premium PHP 49 and EduFlex Pro PHP 99 a month. Institutional stays,
priced per school.

**No payment is collected.** Payment processing is not integrated, and the
revision asked that EduFlex not fake a payment confirmation. The prices are the
planned student pricing, shown so the model can be evaluated.

- `plan.price_monthly`, `DECIMAL(8,2)`, pesos. Edited by the team on Plans and
  Institutions. Free must stay 0 (`plan_save_settings()` refuses otherwise).
- A fourth plan row, `pro`. `premium` is relabelled Student Premium with 40
  sets a day and 5 new mock exams a week; the migration only does that where
  `updated_at IS NULL`, so a setting the team already changed is kept.
- `subscription.activation`: `team` (granted on the admin screen or by
  approving a request), `demo` (switched on by the learner in demonstration
  mode), or `self` (the learner moved down to Free). NULL on rows from before
  this column. The screens use it to label a demo activation as one.
- `app_setting`: key/value switches the team can flip. One so far,
  `subscription_demo_mode`. When `1`, a learner can switch Student Premium or
  EduFlex Pro on themselves for 30 days, every screen saying no payment was
  taken or confirmed; when `0` the same buttons file a plan request instead.
  Absent table means off.

Expiry is handled two ways, both without a scheduled job: access drops to Free
the moment `expires_at` passes, because `subscription_for()` computes it; and
at the learner's next sign-in `subscription_sign_in_upkeep()` marks the row
`expired` and notifies them once. A plan ending within three days gets one
reminder at sign-in, deduplicated by its end date.

## 17. `exam_track`, `exam_subject_area`, `user_exam_track`, `topic_subject_area` — ADDED

Revision sheet item 1, suggested by FEROLINO at the oral defense:

> Possible change to guide the user for licensing exam, CSC exams, Insurance
> commission, certification exam, UPCAT, Board Exam Reviewer, etc.

A **track** is one such examination. Its **subject areas** are what a readiness
score is weighted by and what a mock examination draws items in proportion to.
Before this, topics were flat: the exam picked up to ten of them and gave each
ten questions, with nothing to say that Numerical Ability is a quarter of the
CSC Professional paper and a grammar topic is not.

`category` maps one to one onto the sheet, so the revision can be checked
against it line by line:

| Sheet wording | `category` | Seeded tracks |
|---|---|---|
| licensing exam | `licensure` | Licensure Examination (generic) |
| CSC exams | `civil_service` | Professional, Sub-Professional |
| Insurance commission | `insurance` | Traditional Life Agent |
| certification exam | `certification` | Professional Certification (generic) |
| UPCAT | `college_entrance` | UPCAT |
| Board Exam Reviewer | `prc_board` | Board Examination Review, LET |
| "etc." | `custom` | none; a learner creates their own |

**EVERY SEEDED WEIGHT IS A PLACEHOLDER, SPLIT EVENLY, CARRYING `to_verify = 1`.**

The subject area NAMES are the published components of each examination. The
WEIGHTS are not known: EduFlex does not hold the Table of Specifications for
any of these, and the team did not have one to hand when this was built. A
weight invented by a developer and displayed as a fact is what a panelist who
sits on that board will catch first.

The flag stays set, and the screens say the figures are unconfirmed, until
somebody checks each one against the governing body's own published table
(PRC, CSC, the Insurance Commission, UP, the certifying body). **Do not clear
it by guessing.** Confirming two or three exams properly is worth more than
eight that look authoritative and are not.

**`created_by_user_id` is what keeps rule 4 true here.** NULL means a seeded
track: shared, read only, visible to everyone. A value means one learner's
Custom track, which no other learner can see or edit. That column is also the
answer to the sheet's "etc.": an examination nobody has coded is still usable.

**`slug` is NULL for a Custom track**, so one UNIQUE index serves both the
seeded rows, which must never duplicate on a re-run, and the learner rows,
which have no stable name. MySQL permits many NULLs inside a UNIQUE index.

**`topic_progress_id` is the PRIMARY KEY of `topic_subject_area`**, not half of
a composite. One topic belongs to one subject area, so correcting a mapping is
a replace rather than a delete and an insert, and learner scoping is inherited
through `topic_progress`, which is already keyed on `user_id`.

Seeded through the `'sql' => [create, seed]` list form that the plan entries in
`tools/migrate.php` already use, rather than adding a second mechanism.

## 18. `starter_material`, `starter_chunk`, `starter_topic` — ADDED

Patrick's suggestion, 7 December 2026: ship a reviewer or two for each kind of
examination so a learner can practise on the day they sign up, instead of
meeting "No data" on every subject area until they find a document of their
own. He hit this himself: his two materials are a discrete maths handout and
the capstone manuscript, and neither belongs under a board examination's
subject areas.

**The text lives in these tables, not in a file.** `resource_chunk.content` is
already how EduFlex stores what it extracted from an upload, so a starter
material is simply those rows written ahead of time. Three consequences:

- **Adopting one costs ZERO provider calls.** No upload, no extraction, no
  topic detection, because the topics are written down with their subject area
  already attached. Practising on it afterwards costs the same one call per
  set of eight that any material does.
- There is no file, so InfinityFree's 10 MB per-file cap is irrelevant and
  nothing extra has to be uploaded to the server.
- A learner who adopts one sees a readiness figure as soon as they answer
  something, rather than a list of unassigned topics.

**`learning_resource.starter_material_id`** records which starter a copy came
from. It is what lets the picker say "already in your library" and what makes
adopting twice refusable. NULL for every material a learner uploaded
themselves, which is all of them until now.

**`storage_path` holds a marker, not an empty string.** The column is NOT NULL
and a starter copy has no file. An empty string resolves to the project root,
which both deletion sites skip only because they guard with `is_file()`. The
marker `(starter material, no file)` says why instead of leaving the next
reader to work it out.

**`mapped_by` is `'starter'`, not `'auto'`.** `topic_map_auto()` only touches
topics with no mapping at all, so either value would survive, but the
distinction says where the placement came from when somebody asks why a topic
is where it is.

### What may be shipped here

**Nothing copied from a commercial reviewer, ever.** Only text the project may
lawfully distribute:

1. **Works of the Government of the Philippines.** The Constitution, RA 6713,
   CSC and PRC issuances. **One thing to confirm, not assume:** the same
   provision that puts these outside copyright also requires agency approval
   for commercial exploitation, and EduFlex now has a paid tier. Ask the
   adviser before Premium ships.
2. **Openly licensed material** with attribution.
3. **Prose the team wrote.**

`source_note` and `licence_note` are NOT decoration. They are shown on the
card, and they are the answer when a panelist asks where this came from. Read
them before adding a row.

### Coverage: every subject area of every examination EduFlex names

The first two materials, a Civil Service General Information primer written
from the Constitution and RA 6713 and a UPCAT Mathematics primer written from
scratch, covered **one subject area each of two examinations**. Every other
area of every other examination still read "No data", so a learner who chose
Civil Service Sub-Professional got the shape of their examination and nothing
to study. Five more were added the same day, 7 December 2026:

| Material | Examination | Areas it covers |
| --- | --- | --- |
| Civil Service: Verbal, Analytical and Numerical Ability | CSC Professional | Verbal, Analytical, Numerical |
| Civil Service Sub-Professional Reviewer | CSC Sub-Professional | Verbal, Numerical, Clerical, General Information |
| UPCAT Language, Reading and Science Primer | UPCAT | Language Proficiency, Reading Comprehension, Science |
| Life Insurance Fundamentals | IC Traditional Life Agent | all four |
| LET Reviewer: General and Professional Education | PRC LET | all three |

Seven materials, 46 chunks, 9,893 words. **Every subject area of all five
named examinations now has starter material**, and `tests/starters_test.php`
reads the seed out of `01_schema.sql` and fails if one does not.

**The three GENERIC tracks are deliberately left bare**: `lic-generic`,
`prc-board-review` and `cert-generic`. They are not one particular
examination; they exist so a learner can pick a shape and rename its areas for
an examination EduFlex does not name, and a "generic licensure primer" would
be padding rather than revision material. `starter_none_notice()` says so on
the screen, because showing nothing at all reads as a page that failed to
load. The same sentence covers a learner's own custom track, which has no slug.

**A mistyped subject-area name inserts NOTHING and says nothing about it.**
The seed places a topic by joining on `exam_subject_area.name`, so a typo
matches no row and the material arrives with chunks and no topics, which looks
exactly like a broken upload. That is the one failure the coverage checks in
`tests/starters_test.php` exist to catch; both were run against a deliberately
mistyped name and a deliberately uncovered new track before being trusted.

**Seeded in all three places, as every schema change must be.** The rows are
in `01_schema.sql` for a fresh install and in `02_migrations.sql` plus a
`tools/migrate.php` entry for an existing one. **That entry's check asks for
the new slugs, not for a table**: the three tables already exist on any
install that ran the first starter migration, so a table-existence check would
report "already present" and the new rows would never arrive. Proved by
building a probe database at the pre-seed state, migrating it, and diffing all
46 rows against a fresh install: identical, and a second run reports nothing
to do.
