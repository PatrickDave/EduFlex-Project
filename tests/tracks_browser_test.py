"""EduFlex -- My Examination, in a real browser.

    python tests\\tracks_browser_test.py

Covers revision sheet item 1 (FEROLINO): choosing a licensing or qualifying
examination, counting down to it, grouping the learner's own topics under its
subject areas, and the readiness score weighted by those areas.

It is self-contained and leaves nothing behind. It registers its own throwaway
account, seeds topics through tests/tracks_fixture.php because detection costs
provider quota, and removes the account afterwards through
auth_delete_account(), which is the learner's own withdrawal mechanism.

SPENDS NO PROVIDER QUOTA. Nothing on these pages calls one: the topic matcher
is word overlap in PHP and the readiness score is arithmetic, which is the
whole point of both.

Needs Apache and MySQL running. Set EDUFLEX_BASE if your URL differs, and
EDUFLEX_CHROMIUM to a Chrome binary, because `playwright install chromium`
times out on this connection:

    $env:EDUFLEX_CHROMIUM = "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe"
"""

import os
import subprocess
import sys
import time

from playwright.sync_api import sync_playwright

BASE = os.environ.get("EDUFLEX_BASE", "http://localhost/eduflex-ui")
CHROME = os.environ.get("EDUFLEX_CHROMIUM") or None
PHP = os.environ.get("EDUFLEX_PHP", r"C:\xampp\php\php.exe")

HERE = os.path.dirname(os.path.abspath(__file__))
FIXTURE = os.path.join(HERE, "tracks_fixture.php")

# The fixture helper refuses any address that does not start with this.
EMAIL = "trackaudit_%d@example.com" % int(time.time())
PASSWORD = "TrackAudit2026!"

results = []
js_errors = []


def check(name, ok, note=""):
    results.append((name, bool(ok), note))
    print("  %s  %s%s" % ("PASS" if ok else "FAIL", name,
                          ("  (%s)" % note) if note else ""))


def fixture(command):
    out = subprocess.run([PHP, FIXTURE, command, EMAIL],
                         capture_output=True, text=True)
    if out.returncode != 0:
        print("  fixture %s failed: %s" % (command, out.stderr.strip()[:200]))
    return out.returncode == 0


print("EduFlex My Examination browser suite")
print("=" * 60)
print("account: %s" % EMAIL)

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=CHROME)
    page = browser.new_page(viewport={"width": 1280, "height": 1000})
    page.on("pageerror", lambda e: js_errors.append(str(e)[:160]))

    def text():
        return page.inner_text("body")

    # ---------------------------------------------------------------- set up
    page.goto(BASE + "/register.php", wait_until="load")
    page.fill("#name", "Track Audit")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.fill("#confirm_password", PASSWORD)
    page.check("input[name='agree']")
    page.click("button[type='submit']")
    page.wait_for_timeout(1600)

    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type='submit']")
    page.wait_for_timeout(2200)
    signed_in = "dashboard.php" in page.url
    check("the throwaway account signs in", signed_in, page.url)
    if not signed_in:
        print("\nCannot continue without a session.")
        browser.close()
        sys.exit(1)

    # ----------------------------------------- the dashboard before a choice
    check("the dashboard asks the learner to choose an examination",
          "not told EduFlex which examination" in text())

    # ------------------------------------------------------------ the picker
    page.goto(BASE + "/app/exam_track.php", wait_until="load")
    page.wait_for_timeout(600)

    check("My Examination is in the learner nav",
          page.locator("a.ef-nav-item[href='exam_track.php']").count() == 1)

    # Every line of the adviser's revision sheet must be represented.
    for heading in ["Licensing examinations", "Board examinations (PRC)",
                    "Civil Service (CSC)", "Insurance Commission",
                    "Professional certifications", "College entrance"]:
        check("the sheet's '%s' is offered" % heading,
              page.locator("h4.ef-track-cat", has_text=heading).count() >= 1)

    check("the page says items are not official examination questions",
          "does not hold official examination questions" in text())

    # -------------------------------------------------- choosing, with a date
    far = time.strftime("%Y-%m-%d", time.localtime(time.time() + 60 * 60 * 24 * 100))
    card = page.locator("form.ef-track-card").filter(has_text="UPCAT").first
    card.locator("input[type='date']").fill(far)
    card.locator("button[type='submit']").click()
    page.wait_for_timeout(1500)

    check("choosing an examination makes it the active one",
          page.locator(".ef-track-active h3", has_text="UPCAT").count() == 1)
    check("the countdown shows a round number of days",
          page.locator(".ef-countdown-num").count() == 1
          and page.locator(".ef-countdown-num").inner_text().strip() == "100",
          page.locator(".ef-countdown-num").inner_text().strip()
          if page.locator(".ef-countdown-num").count() else "no countdown")
    check("its four subject areas are listed",
          page.locator("table.ef-track-areas tbody tr").count() == 4)
    check("the placeholder weights are declared, not hidden",
          "Table of Specifications" in text())

    # ------------------------------------------------------- starter material
    # Checked BEFORE the fixture seeds anything, because the whole point is a
    # learner who owns nothing relevant and would otherwise see "No data" on
    # every subject area.
    starters = page.locator("form[action='actions/starter_add.php']")
    check("a ready-made reviewer is offered for this examination",
          starters.count() >= 1, "%d offered" % starters.count())
    # Every subject area of a named examination has starter material, so UPCAT's
    # four areas take more than one reviewer between them. One reviewer here was
    # the first version, and it left three of the four areas reading "No data".
    check("enough of them to cover all four of its subject areas",
          starters.count() >= 2, "%d offered" % starters.count())
    check("each one says where its text came from and why it may be shipped",
          page.locator(".ef-starter-source").count() >= 1)
    check("and the page says they are notes, not examination questions",
          "revision notes, not examination questions" in text())

    starters.first.locator("button[type='submit']").click()
    page.wait_for_timeout(1800)
    added = page.locator(".ef-alert-ok").first.inner_text()
    check("adding one reports the topics it brought",
          "topics, already sorted into subject areas" in added, added[:80])
    check("the topics arrive already placed under subject areas",
          page.locator("table.ef-map-table tbody tr").count() >= 6)
    check("nothing is left unassigned by a starter",
          page.locator("h4.ef-track-cat", has_text="Unassigned").count() == 1
          and "Every topic is placed" in text())
    check("it cannot be added twice",
          page.locator("button:disabled", has_text="Already in your library").count() >= 1)

    page.goto(BASE + "/app/materials.php", wait_until="load")
    page.wait_for_timeout(700)
    check("the copy is in the learner's own materials library",
          "UPCAT Mathematics Primer" in text())

    page.goto(BASE + "/app/practice.php", wait_until="load")
    page.wait_for_timeout(700)
    check("and its topics are offered for practice straight away",
          "Operations on Real Numbers" in text())

    page.goto(BASE + "/app/exam_track.php", wait_until="load")
    page.wait_for_timeout(600)

    # ----------------------------------------------------- topics and mapping
    check("the fixture seeds four topics", fixture("seed"))

    page.goto(BASE + "/app/exam_track.php", wait_until="load")
    page.locator("form[action='actions/track_remap.php'] button").click()
    page.wait_for_timeout(1500)

    flash = page.locator(".ef-alert-ok").first.inner_text()
    check("three topics are placed and one is left alone",
          "Placed 3 topics" in flash and "1 still unassigned" in flash, flash[:90])
    check("the unmatched topic is shown rather than hidden",
          "Photosynthesis in Plants" in text())
    check("and it is under Unassigned",
          page.locator("h4.ef-track-cat", has_text="Unassigned").count() == 1)

    # The learner corrects one by hand, and it must stick.
    row = page.locator("table.ef-map-table tr").filter(
        has_text="Photosynthesis in Plants").first
    row.locator("select").select_option(label="Science")
    row.locator("button[type='submit']").click()
    page.wait_for_timeout(1500)
    check("a hand-placed topic is marked as the learner's",
          page.locator(".ef-chip", has_text="You placed this").count() == 1)

    page.locator("form[action='actions/track_remap.php'] button").click()
    page.wait_for_timeout(1400)
    check("re-checking does NOT undo the learner's correction",
          page.locator(".ef-chip", has_text="You placed this").count() == 1)

    # --------------------------------------------------------------- readiness
    page.goto(BASE + "/app/exam_track.php", wait_until="load")
    page.wait_for_timeout(600)

    # Science now holds the hand-placed topic at 90 over 10 answers, so:
    #   (25*40 + 25*60 + 25*80 + 25*90) / 100 = 6750 / 100 = 67.50 -> "68"
    #   coverage 100%, because every area now has data.
    score = page.locator(".ef-readiness .ef-countdown-num")
    check("a readiness score is shown", score.count() == 1)
    check("and it is the weighted average, 68",
          score.count() == 1 and score.inner_text().strip() == "68",
          score.inner_text().strip() if score.count() else "none")
    check("coverage says the whole paper is spoken for",
          "covering 100% of the paper" in text())
    check("every subject area is listed with its weight",
          page.locator("section.ef-card table tbody tr").count() >= 4)
    check("one area is marked to study next",
          page.locator(".ef-chip", has_text="Study this next").count() == 1)

    # ------------------------------------------------------- the custom track
    page.fill("#custom_name", "Criminologist Licensure Examination")
    page.fill("#custom_areas",
              "Criminal Jurisprudence\nLaw Enforcement Administration\nCriminalistics")
    page.click("form[action='actions/track_custom.php'] button[type='submit']")
    page.wait_for_timeout(1500)
    check("a learner can describe an examination EduFlex does not know",
          "Criminologist Licensure Examination" in text())
    check("its weights are flagged unconfirmed like every other",
          "placeholders" in text())

    # ------------------------------------------------------- the dashboard now
    page.goto(BASE + "/app/dashboard.php", wait_until="load")
    page.wait_for_timeout(600)
    body = text()
    check("the dashboard names the active examination", "UPCAT" in body)
    check("and carries the countdown", "100 days to go" in body)
    check("and the readiness figure", "readiness" in body.lower())

    # ------------------------------------------------------------- scoping
    page.goto(BASE + "/app/exam_track.php", wait_until="load")
    other = page.locator("form.ef-track-card").filter(has_text="UPCAT")
    check("an examination already chosen cannot be chosen twice",
          page.locator("button:disabled", has_text="Already chosen").count() >= 1)

    # --------------------------------- a track that has no reviewer, on purpose
    # The three generic shapes are not one particular examination, so no starter
    # is seeded for them. Showing nothing at all was the first version, and a
    # learner reads a blank space as a page that failed to load.
    # Choosing adds it to the learner's list; it does NOT steal the active slot
    # from an examination they already chose, so switching is a second step.
    page.locator("form.ef-track-card").filter(
        has_text="Board Examination Review").first.locator(
        "button[type='submit']").click()
    page.wait_for_timeout(1500)
    page.locator("tr").filter(has_text="Board Examination Review").first.locator(
        "form[action='actions/track_active.php'] button").click()
    page.wait_for_timeout(1500)
    check("switching the active examination works",
          page.locator(".ef-track-active h3",
                       has_text="Board Examination Review").count() == 1)
    body = text()
    check("a generic shape offers no ready-made reviewer",
          page.locator("form[action='actions/starter_add.php']").count() == 0)
    check("and says why instead of leaving a blank space",
          "a shape you fill in yourself" in body)
    check("pointing the learner at their own material",
          page.locator("a.ef-btn[href='materials.php']").count() >= 1)

    check("no JavaScript errors anywhere", js_errors == [], str(js_errors[:2]))

    browser.close()

# --------------------------------------------------------------------- tidy up
print("")
check("the throwaway account is removed afterwards", fixture("cleanup"))

print("=" * 60)
ok = len([r for r in results if r[1]])
print("Passed: %d   Failed: %d" % (ok, len(results) - ok))

failures = [r for r in results if not r[1]]
if failures:
    print("\nNot working:")
    for name, _, note in failures:
        print("  %s%s" % (name, ("  -- " + note) if note else ""))

sys.exit(1 if failures else 0)
