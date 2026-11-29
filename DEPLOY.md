# Deploying EduFlex to a public website

Written 27 November 2026, for a final oral defense of 4 to 12 December 2026.

**Read section 1 before doing anything.** Deploying is not just a hosting
choice for this project; it changes who can reach participant data, and that is
an ethics question your adviser should answer, not a technical one.

---

## 1. Three things to settle first

### 1a. Participant data moves onto someone else's server

`privacy.php` doubles as the participant information sheet, and it tells
participants that the project team can read the database. On a free shared
host, the hosting company can read it too, and it is a company nobody consented
to.

**This is not a reason not to deploy.** It is a reason to decide deliberately.
Three options, any of which is defensible:

1. **Deploy empty.** A fresh database, no real participant rows. Accounts
   created on the public site are demo accounts. Your real study data stays on
   the laptop. **This is the safest and it is what I would do.**
2. **Deploy with data, and update `privacy.php`** to name the host, before any
   participant signs up.
3. **Ask the adviser.** If the ethics submission says where data is stored,
   that submission is what a reviewer holds you to.

### 1b. The Gemini free tier is 20 requests per day, shared

Right now the quota is spent by one person on one laptop. On a public site
every visitor who asks the companion a question spends from the same 20.

A panel member trying the live site the morning of your defense could exhaust
it before you present. **Consider leaving `AI_DRIVER` set to `mock` on the
public site** and demonstrating the real provider from the laptop. The mock is
deterministic and costs nothing, and the public site then cannot be broken by
strangers.

### 1c. The laptop stays the demo machine

Do not swap your defense demo to the public site. The laptop works with no
wifi, which is the whole reason rule 3 exists. The public site is for
accessibility, for your adviser to click, and for the manuscript to cite. Keep
both.

---

## 2. Which host

EduFlex needs four things, and the fourth is what eliminates most free tiers:

| Need | Why |
|---|---|
| PHP 8.x | the whole application |
| MySQL / MariaDB | everything is stored there |
| Outbound HTTPS | `includes/ai.php` calls the provider with cURL |
| Outbound SMTP on port 587 | email verification, via PHPMailer |

Vercel, Netlify and GitHub Pages are static hosts. They cannot run PHP at all.
Render and Railway can, through Docker, but their free tiers give no persistent
disk, so uploaded material disappears on restart.

### Option A: InfinityFree. Free, fastest, good enough.

Free PHP 8 and MySQL, a free subdomain, and free SSL. No card.

Confirmed from their own support forum: **outbound SMTP works on port 587 with
STARTTLS**, which is exactly what `config/mail.php` already uses, and external
APIs are allowed except a specific blocklist. Ports 25 and 2525 are blocked,
and 465 is disputed, so stay on 587.

**Everything fits, since 27 November.** InfinityFree caps most files at 10 MB
and HTML/PHP/JS at 1 MB. Checked against this repository:

- Every `.php` and `.js` file is under 1 MB.
- `assets/video/eduflex-explainer.mp4` was 15.3 MB and would have been
  rejected. It is now **8.6 MB** and fits. See section 5.

Total: 175 files, about 11 MB.

### Option B: GitHub Student Developer Pack. Better, slower to set up.

You are a student at the University of Cebu, so you qualify. The pack includes
a **free `.me` domain for a year from Namecheap** with a free SSL certificate,
and DigitalOcean credit (sources differ between $100 and $200; check GitHub's
own page). A DigitalOcean droplet is a real server: no file size caps, no
blocked ports, full control, and a proper domain rather than a subdomain.

Two honest warnings:

- **Verification takes time.** GitHub asks for proof of enrolment and approval
  is not instant. With the defense 7 to 15 days away, start today or do not
  rely on it.
- DigitalOcean usually wants a small card pre-authorisation, and the droplet
  bills normally once the credit runs out. Set a calendar reminder.

### Recommendation

**Start InfinityFree today. Apply for the Student Pack in parallel.**

InfinityFree gets you a working public URL this week, which is what your
adviser actually wants to click. If the Student Pack comes through in time, you
move to a nicer domain with the same files. If it does not, you have lost
nothing.

---

## 3. Deploying to InfinityFree

1. Sign up at `infinityfree.com` and create an account.
2. Create a site. Take the free subdomain, for example
   `eduflex.infinityfreeapp.com`. Write down the **account id** (it looks like
   `epiz_00000000`); the database name and user are both prefixed with it.
3. In the control panel, **MySQL Databases**, create a database. Note the four
   values: host, database name, username, password. **The host is not
   `localhost`.** It is an address like `sql123.infinityfree.com`, and using
   `localhost` fails with an error that reads as though the database is down.
4. **Import the schema.** Open phpMyAdmin from the control panel, **select your
   database in the left sidebar**, then Import → `database/01_schema_shared_host.sql`
   → Go.

   **Import that file, not `01_schema.sql`.** The original opens with
   `DROP DATABASE`, `CREATE DATABASE` and `USE`, which are right for a fresh
   install on a laptop and refused by a shared host, which creates the one
   database you may have and disables those statements. Importing the original
   gives a green "queries executed" banner and a red
   `"DROP DATABASE" statements are disabled` error at the same time. Both are
   true: every table is created and the first line fails. The shared-host file
   imports with no error at all.

   Selecting the database first matters. With none selected, every
   `CREATE TABLE` fails with "No database selected".

   `01_schema_shared_host.sql` is generated from `01_schema.sql`, so the two
   cannot disagree:

   ```
   php tools/make_shared_schema.php           # regenerate
   php tools/make_shared_schema.php --check    # is it in step?
   ```

   `tests/admin_test.php` fails if they drift.

   **Do not import `02_migrations.sql` afterwards.** A fresh import already
   contains every change in it. Verified: importing the shared-host file into
   an empty database and running `php tools/migrate.php` reports "Nothing to
   do. This database is up to date." That file is only for a database that
   already holds data.

5. **Upload the files over FTP** (FileZilla; the control panel shows the
   credentials). Everything goes inside `htdocs`.

   **Upload these seven directories, every `.php` file in the project root,
   and `favicon.ico`.** This is a positive list on purpose. A "skip these"
   list was tried first and it failed twice in two days, because a thing on
   neither list is easy to pass over and nothing says it is missing.
   `favicon.ico` is called out because it is the one file in the root that
   is not a `.php`, so "every .php file in the root" would leave it behind:

   ```
   app/         every generated page, plus app/actions/
   assets/      css, js, img, vendor, video
   auth/        ONE file, logout.php. Easiest of all to miss.
   config/      see below
   includes/    including includes/vendor/phpmailer/
   partials/    sidebar, topbar, footers, the shared thread view
   storage/     the .htaccess only; the two subdirectories go in at step 7
   ```

   Plus `tools/` if you want to run the readiness check on the server, which
   step 10 uses.

   Skip `.git/`, `tests/`, `android/`, `docs/`, `Claude outputs/`, the `*.md`
   files, `run_tests.sh` and `build_pages.py`. None are needed to serve the
   site, and `tests/` and `android/` are the bulk of what is left after the
   video.

   Two of those directories have already been missed once each, and neither
   failure named itself:

   - **`config/` IS uploaded.** It carries `config/database.php`, which
     `includes/security.php` requires on line 16, and `config/.htaccess`,
     which denies the directory to the web. Without them every page is a 500.
     Only the three files in step 6 are created on the server instead of
     uploaded, and they are the three that hold secrets, not the whole
     directory. Hit on 27 November: everything else uploaded, `config/`
     empty, every page 500.
   - **`auth/` IS uploaded.** One file, `logout.php`. Nothing requires it;
     the sidebar and Settings link to it, so the site signs people in
     perfectly and then answers 404 on Sign Out, leaving a session nobody can
     end. Hit on 28 November. Because it is a single-file directory it is the
     one most easily skipped by hand.

6. **Create the three config files on the server.** They are gitignored, so
   FTP will not have brought them:

   - `config/database.local.php` from `config/database.example.php`, with the
     four values from step 3.
   - `config/ai.php` from `config/ai.example.php`. Set `AI_DRIVER` to `mock`
     unless you have decided otherwise; see section 1b.
   - `config/mail.php` from `config/mail.example.php`, port 587. See
     "Email verification on the live server" below before setting
     `enabled => true`.

### Email verification on the live server

Settings showing "Email verification is currently unavailable" means
`mail_config()['enabled']` is false. Either `config/mail.php` does not exist on
the server, so `mail.example.php` is used as the fallback and it ships with
`enabled => false`, or the file exists with the flag still off.

**It can work on InfinityFree.** Their own support staff say port 587 with
STARTTLS is the only outbound SMTP port allowed, and that an external provider
such as Gmail through PHPMailer is the right approach. 25, 465 and 2525 are
blocked. `includes/mail.php` already selects STARTTLS for any port other than
465, so 587 is all that is needed and no code changes.

To turn it on, edit `config/mail.php` on the server:

```php
return [
    'enabled'    => true,
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'username'   => 'eduflex54@gmail.com',
    'password'   => 'the 16 character Gmail App Password',
    'from_email' => 'eduflex54@gmail.com',
    'from_name'  => 'EduFlex',
];
```

The password is a **Gmail App Password**, never the ordinary Google password.
Generating one requires 2-Step Verification on that Google account. Keep
`username` and `from_email` the same address, which is what makes SPF and DKIM
align.

**Fill in every field or leave `enabled => false`.** There is no safe middle.
`email_verification_enabled()` reads only the flag, while the sender also needs
a username, a password and a valid `from_email`. Set the flag true with any of
those blank and EduFlex demands a sign-in code it cannot send, on registration
and on login both, and nobody can get in. `tools/deploy_check.php` reports this
case as a FAIL in its Configuration section, along with the SMTP port, so run
it on the server straight after editing the file:

```
https://your-site/deploy_check.php?run=1
```

Its "Outbound network" section opens and closes port 587 without sending
anything, which proves the host is not blocking it on your account.

**The code may land in Spam.** That is documented in CLAUDE.md and is mostly
reputation, not configuration: a new Gmail account with no sending history and
a body shaped like phishing. It does not matter much for the defense, because
ticking "trust this browser" grants seven days, so one verification per browser
per week rather than one per sign-in. Sign in once on the demo machine
beforehand and the panel never sees the email step. A Gmail filter from that
address set to "Never send it to Spam" is the belt and braces.
7. **Make the storage directories writable.** Create `storage/uploads` and
   `storage/avatars` over FTP and set them to 755. `storage/.htaccess` must be
   uploaded with them: it is what stops Apache serving an uploaded file as
   code.

8. **SSL needs no action on a free subdomain.** The SSL page says "Custom SSL
   certificates are no longer supported for free subdomains. All free
   subdomains have SSL by default." That is a notice, not an error, and it
   means the certificate is already there. **Do not click Create Order.**

   Just visit `https://your-site/`. `security_is_https()` detects it and
   switches on the Secure cookie flag and HSTS by itself, with no code change,
   which closes "Still to do" item 3. Verified on
   `eduflex-infinity09.infinityfreeapp.com`: the TLS handshake succeeds and
   the certificate validates.

   SSL only needs ordering for a **custom** domain, such as a `.me` from the
   Student Pack.

### If the page is a 500

**Almost certainly an incomplete upload.** This happened on 27 November 2026 on
`eduflex-infinity09`: only the root `.php` files and `tools/` had arrived.
`index.php` requires `includes/security.php` on line 12, that file was not
there, PHP fatalled, and Apache answered 500 with an empty body.

**Find out what is actually missing before re-uploading everything.** Request
one known file from each directory and read the status code. A 404 means the
directory never arrived; 200, 403 or 500 all mean it is there:

| Request | Tells you about |
|---|---|
| `/includes/helpers.php` | `includes/` |
| `/config/database.php` | `config/` |
| `/partials/public_footer.php` | `partials/` |
| `/assets/css/eduflex.css` | `assets/css/` |
| `/assets/vendor/jquery-3.7.1.min.js` | `assets/vendor/` |
| `/app/dashboard.php` | `app/` |
| `/tools/deploy_check.php` | `tools/` (403 is correct here) |

A **403** from `config/`, `storage/` or `tools/` is the right answer, not a
problem: those three carry a `.htaccess` that denies the directory. A **404**
from them means the files are not there at all.

Re-upload the missing directories and **check FileZilla's Failed transfers
tab** afterwards. It records a failure and then carries on, so a partial upload
looks finished.

### If Sign Out is a 404 and Sign In goes straight to the dashboard

**`auth/` did not upload.** It holds one file, `logout.php`, and nothing in
the tree requires it: the sidebar and Settings link to it. So signing in works,
Sign Out answers 404, and the session cannot be ended. Visiting `login.php`
while still signed in then redirects to the dashboard, by design, which reads
as "Sign In goes straight to my profile". Both symptoms are the one missing
file. Upload `auth/` and both clear.

### If the AI Learning Companion says "Could not reach the server"

**InfinityFree's firewall refuses any URL containing the word "chat".** The
companion page itself loads and lists your material and topics, because
`app/companion.php` is allowed. The answer never arrives, because the browser
posts to an endpoint whose address was blocked before it reached PHP. Nothing
appears in any log, because PHP never ran.

Measured on 28 November 2026 against paths that do not exist:

| Request | Status |
|---|---|
| `app/actions/zzznotreal.php` | 404, allowed through |
| `app/actions/chat_zzznotreal.php` | **403, refused** |
| `includes/zzznotreal.php` | 404, allowed through |
| `includes/chat_zzznotreal.php` | **403, refused** |

A file that does not exist answering 403 rather than 404 proves the refusal is
on the URL and not the file. There is no setting for it on a free plan.

**Already fixed in the code.** The two endpoints are now
`app/actions/companion_send.php` and `app/actions/companion_clear.php`. Upload
`app/` again, including `app/actions/`, and delete the two old `chat_*.php`
files from the server if your FTP client left them behind.

`includes/chat.php` keeps its name and still answers 403 if you request it.
That is harmless: PHP reads it from disk, and nothing ever fetches it over
HTTP.

**The general lesson:** when a feature works on the laptop and not on the host,
request its endpoint directly and read the status code before changing any
code. A blocked URL and a broken script look identical from the browser.
### If a page is 502 Bad Gateway

**That is InfinityFree, not EduFlex.** The 502 comes from their `openresty`
gateway and not from PHP, so it appears on plain static files and on the
landing page as readily as on anything that runs code. It is their throttle:
free hosting limits how many requests a visitor may make in a short window.

Confirmed on 28 November 2026 by probing from a real browser. Forty requests in
quick succession returned 502 from the third onwards, including for
`includes/helpers.php`, which does nothing. Pausing eight seconds between
requests and every one answered 200. Nothing was changed on the server between
the two runs.

Wait a minute and reload before looking for a cause. Switching `config/ai.php`
to a live provider does not produce it: no page calls a provider on load, by
design. **For the defense, open the pages a few minutes beforehand** so the
demo is not the first traffic the host has seen in a while.
### If the landing page works but Sign In and Sign Up are 500

**A directory that answers 200 can still be incomplete.** On 28 November 2026
`eduflex-infinity09` rendered the landing page perfectly while `login.php` and
`register.php` both returned 500. `includes/` was there. One file inside it,
`includes/verification.php`, was not.

`index.php` requires `security.php`, `helpers.php` and `manuscript.php` and
nothing else. Every page with a sign-in form loads `includes/auth.php`, which
pulls in four more: `notifications.php`, `avatar.php`, `subscription.php` and
`verification.php`. A missing `require_once` target is a fatal with an empty
body, so one absent file out of twenty-two took down the half of the system
that needs a password while the half that does not looked finished.

The per-directory table above cannot see this: it asks about one file per
directory, and that file was present. `tools/deploy_check.php` can. It reads
every PHP file on the server, pulls the `require` targets out of each and
names any that are not there. **Run it before concluding an upload is
complete**, and re-upload `includes/` and `partials/` whole rather than
picking out files by hand.

### If the page is blank

A 200 status with an empty body is PHP fatalling with error display off, which
`auth_boot()` turns off on purpose. Nothing reaches the browser, so there is
nothing to read on screen. In order:

1. **Control panel, Error Log.** This is the fast answer and it names the file
   and line. Everything below is guesswork by comparison.
2. **Run the checker.** Copy `tools/deploy_check.php` to the web root and open
   `?run=1`. Its "Files the application needs" section catches an incomplete
   upload, which is the most common cause: FileZilla logs a failed transfer and
   then carries on, so a partial upload looks finished. That section is derived
   from the code rather than hand-written, so it covers every page, not just
   the landing page. It reported "15 boot files present" on 28 November on a
   server where `includes/verification.php` was missing, because the old list
   named only what `index.php` reaches.
3. **Check where the files landed.** They belong directly in `htdocs`, so that
   `htdocs/index.php` exists. Uploading the project folder itself puts
   everything one level too deep and the site root is then empty.
4. **Check `config/` exists on the server** with `database.local.php` in it.
   A missing `config/ai.php` does NOT break the landing page; nothing on the
   public path reads it, and `legal.php` guards `AI_DRIVER` with `defined()`.

A blank page is not a damaged database. The import and the upload are separate
steps and an empty page says nothing about the tables.

9. **Create the team account** through the normal Sign Up form, then grant it:

   ```
   UPDATE user SET is_admin = 1 WHERE email = 'eduflex54@gmail.com';
   ```

   `tools/make_admin.php` is a command line script, and shared hosting gives
   you no shell, so phpMyAdmin is the way here.

---

## 4. Checking it worked

Run `php tools/deploy_check.php` locally before you upload. It checks the PHP
version, the extensions, whether the config files exist, whether storage is
writable, and whether outbound HTTPS and SMTP are reachable. It never prints a
password or a key, only whether one is set.

Shared hosting gives you no shell, so to run it on the server copy it to the
web root and open `https://your-site/deploy_check.php?run=1`. The `?run=1` is
required so a crawler cannot trigger it. **Delete it as soon as you have read
it**: it reports which config files exist and which database it reached, and
that is a map nobody outside the team needs.

`tools/.htaccess` denies the whole directory, so leaving the scripts there
after an FTP upload is safe. Do not weaken that file to reach the checker in
place; copy it out, as above.

By hand, in this order, because each one tells you something different:

1. The landing page loads and is styled. If it is unstyled, the asset paths or
   the upload are wrong.
2. Sign up. If this fails, the database credentials are wrong.
3. The verification email arrives. If not, SMTP is blocked or misconfigured;
   see section 1b of this file and the Spam section in CLAUDE.md.
4. Upload a small `.txt`. If this fails, `storage/uploads` is not writable.
5. Ask the companion a question. With `mock` this always works. With a real
   key, a failure here means outbound HTTPS is blocked.
6. Open the site on a phone. The pages are responsive and tested at 320, 360
   and 390 pixels.

---

## 5. The explainer video

**Solved on 27 November. Upload it with everything else.**

Patrick needs the explainer on the public site, because the adviser wants to
glance at the work without being in the room. It was 15.3 MB against a 10 MB
cap, so it was re-encoded to **8.6 MB**, and it fits.

What was done, in case it ever needs repeating:

```
ffmpeg -y -i in.mp4 -c:v libx264 -preset slow -b:v 290k -pass 1 -an -f mp4 NUL
ffmpeg -y -i in.mp4 -c:v libx264 -preset slow -b:v 290k -pass 2 \
       -profile:v high -level 4.0 -pix_fmt yuv420p -movflags +faststart \
       -c:a aac -b:a 64k -ac 1 out.mp4
```

- **Still 1920x1080 and still 3:18.** Nothing was cropped or cut. Downscaling
  to 720p was rejected: the video is full of UI screenshots with small text,
  and that text is the first thing a rescale destroys.
- **Two-pass, not CRF**, because the target here is a file size, and CRF
  targets a quality level and lands wherever it lands.
- **Audio went from 130 kb/s stereo to 64 kb/s mono.** It is a single
  narrator, so stereo was carrying nothing, and that paid for most of the
  saving on its own.
- **`-movflags +faststart`** puts the index at the front, so the video starts
  playing before it has finished downloading. That matters more on a shared
  host than on localhost.
- Checked by eye, not just by size: frames at 12s, 75s and 150s compared
  against the original. The small UI text and the burned-in captions are still
  legible. `tests/video_browser_test.py` passes all 31 checks, including that
  playback actually starts.

**There is an ffmpeg on this machine** despite the older note saying otherwise,
bundled with a VS Code extension at
`%USERPROFILE%\.vscode\extensions\kilocode.kilo-code-*\bin\ffmpeg.exe`.

**The 15.3 MB master is still in `Claude outputs\Eduflex-Explainer v2.mp4`**,
which is gitignored and local only. Re-encode from that, never from the 8.6 MB
copy, or each pass loses more.

---

## 6. What a public deployment does not change

- The laptop demo. Keep rehearsing it.
- The Android app. It points at whatever address you give it, so it can point
  at the public site instead of `adb reverse`, which removes the cable from the
  demo entirely. Worth testing: set the server address to
  `https://your-site/` in the app's menu. **This is the one genuinely large
  win from deploying**, and it needs no rebuild.
- The rubric run. Still only runnable by Patrick, still the last thing missing
  from Chapter IV, and it should be run against the laptop, not the public
  site.
