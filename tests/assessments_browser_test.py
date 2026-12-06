"""EduFlex — Identification Practice and Mock Examination, end to end in a browser.

Added 3 December 2026 with the panel's assessment revision. Takes both new
assessments the way a learner would and checks what the panel asked for:

    Identification: 20-30 typed answers, forgiving marking, answers and
                    explanations after Submit, a score and a summary.
    Examination:    50-100 questions, multiple choice A-D and identification
                    together, a shuffled order every attempt with the answer
                    key still right, one Submit Examination button.

    1. Start Apache and MySQL in XAMPP.
    2. python tests\\assessments_browser_test.py      (python3 on Mac/Linux)

SAFE AGAINST A WORKING INSTALL. It registers its own throwaway account
(assessaudit_...), uploads its own file, and deletes the account at the end
through auth_delete_account(). It never touches another account.

SPENDS NO PROVIDER QUOTA, even with a live key in config/ai.php. The fixture
stocks the question bank, so nothing needs generating, and every typed answer
is either an exact or listed match (no AI check) or longer than the checker
accepts (refused without a call). The suite asserts zero provider calls at
the end.

Set EDUFLEX_BASE if your URL differs, EDUFLEX_CHROMIUM to an installed Chrome.
"""

import json
import os
import subprocess
import sys
import tempfile
import time

from playwright.sync_api import sync_playwright

BASE = os.environ.get("EDUFLEX_BASE", "http://localhost/eduflex-ui")
CHROME = os.environ.get("EDUFLEX_CHROMIUM") or None
PHP = os.environ.get("EDUFLEX_PHP", r"C:\xampp\php\php.exe")
HERE = os.path.dirname(os.path.abspath(__file__))
FIXTURE = os.path.join(HERE, "assessments_fixture.php")

EMAIL = "assessaudit_%d@example.com" % int(time.time())
PASSWORD = "AssessAudit2026!"

SAMPLE = (
    "Set Theory Basics. A set is a collection of distinct objects considered as "
    "a whole. The objects are called elements or members of the set.\n\n"
    "Subset Notation. A set A is a subset of B when every element of A is also "
    "an element of B. Every set is a subset of itself.\n\n"
    "Venn Diagrams. A Venn diagram represents sets as overlapping regions, with "
    "the universal set drawn as a rectangle enclosing them.\n\n"
    "Set Cardinality. The cardinality of a finite set is the number of elements "
    "it contains.\n"
) * 6

passed = 0
failed = 0


def check(label, ok, note=""):
    global passed, failed
    if ok:
        passed += 1
        print("  PASS  " + label)
    else:
        failed += 1
        print("  FAIL  " + label + ("  (" + note + ")" if note else ""))


def fixture(*args):
    out = subprocess.run([PHP, FIXTURE, args[0], EMAIL] + list(args[1:]),
                         capture_output=True, text=True)
    if out.returncode != 0:
        print("  fixture %s failed: %s" % (args[0], out.stderr.strip()))
    return out.stdout.strip()


def stop(message):
    print("\n  " + message)
    sys.exit(2)


try:
    import urllib.request
    urllib.request.urlopen(BASE + "/index.php", timeout=10).read(64)
except Exception:
    stop("Cannot reach %s. Start Apache, or set EDUFLEX_BASE." % BASE)

sample_path = os.path.join(tempfile.gettempdir(), "eduflex_assess_sample.txt")
with open(sample_path, "w", encoding="utf-8") as handle:
    handle.write(SAMPLE)

print("EduFlex assessments browser suite\n" + "=" * 34)

with sync_playwright() as p:
    try:
        browser = p.chromium.launch(executable_path=CHROME)
    except Exception as exc:
        stop("Could not start a browser. Set EDUFLEX_CHROMIUM to an installed Chrome.\n  (%s)"
             % str(exc).splitlines()[0][:120])
    context = browser.new_context(viewport={"width": 1366, "height": 900})
    page = context.new_page()
    js_errors = []
    page.on("pageerror", lambda e: js_errors.append(str(e)))
    page.on("console", lambda m: js_errors.append(m.text) if m.type == "error" else None)
    page.on("dialog", lambda d: d.accept())

    SHOTS = os.environ.get("EDUFLEX_SHOTS")

    def shot(name, target=None):
        """Save a full-page screenshot when EDUFLEX_SHOTS names a folder."""
        if SHOTS:
            os.makedirs(SHOTS, exist_ok=True)
            (target or page).screenshot(path=os.path.join(SHOTS, name + ".png"), full_page=True)

    def attempt_id():
        return int(page.url.split("attempt=")[1].split("&")[0])

    def submit_paper(button):
        """Press Submit and wait for the result; on failure say what the page said."""
        with page.expect_navigation(timeout=30000):
            button.click()
        page.wait_for_load_state("load")
        page.wait_for_timeout(400)
        if "submitted=1" not in page.url:
            alert = page.locator(".ef-alert").all_inner_texts()
            print("  submit landed on %s: %s" % (page.url, alert))
            return False
        return True

    try:
        # ------------------------------------------------ account and material
        page.goto(BASE + "/register.php", wait_until="load")
        page.fill("#name", "Assessment Audit")
        page.fill("#email", EMAIL)
        page.fill("#password", PASSWORD)
        page.fill("#confirm_password", PASSWORD)
        page.check("input[name='agree']")
        page.click("button[type='submit']")
        page.wait_for_timeout(1600)
        page.fill("#email", EMAIL)
        page.fill("#password", PASSWORD)
        page.click("button[type='submit']")
        page.wait_for_timeout(1900)
        if "dashboard.php" not in page.url:
            stop("Could not sign in (landed on %s)." % page.url)

        page.goto(BASE + "/app/materials.php", wait_until="load")
        page.set_input_files("input[name='document']", sample_path)
        if page.locator("input[name='title']").count():
            page.fill("input[name='title']", "Assessment Audit Material")
        page.locator("form[action*='upload'] button[type='submit']").first.click()
        page.wait_for_timeout(2500)
        print("  " + fixture("seed"))

        # ------------------------------------------------ the Practice screen
        section = "\nThe Practice screen offers three assessments"
        print(section)
        page.goto(BASE + "/app/practice.php", wait_until="load")
        page.wait_for_timeout(500)
        body = page.inner_text("body")
        check("multiple-choice practice is still offered", "Multiple-Choice Practice" in body)
        check("identification practice is offered, 20-30 questions",
              "Identification Practice" in body and "20" in body and "30 questions" in body)
        check("the mock examination is offered, 50-100 questions",
              "Mock Examination" in body and "100 questions" in body)
        check("the exam form still posts to exam_start (no-script path)",
              page.locator("form[action*='exam_start']").count() == 1)
        shot("1-practice")
        check("the material picker lists the upload",
              page.locator("select[name='resource_id'] option", has_text="Assessment Audit Material").count() >= 2)

        # ------------------------------------------------ identification
        print("\nIdentification Practice")
        page.locator("form[data-assess-form='identification'] button[type='submit']").click()
        page.wait_for_url("**/practice_run.php?attempt=*", timeout=20000)
        page.wait_for_timeout(400)
        ident = attempt_id()
        keys = json.loads(fixture("keys", str(ident)))
        html = page.content()
        fields = page.locator("input.ef-paper-text")
        check("it holds 20 questions, every one typed", fields.count() == 20 and len(keys) == 20,
              "%d fields" % fields.count())
        check("there are no options to choose from", page.locator(".ef-paper-opt").count() == 0)
        check("the answer key is not in the page before Submit",
              not any(k["answer"] in html for k in keys.values()))

        ids = [int(f.get_attribute("name").split("[")[1].rstrip("]")) for f in fields.all()]
        plan = {}
        for n, item in enumerate(ids):
            key = keys[str(item)]
            if n < 12:
                plan[item] = "  " + key["answer"].upper() + ". "      # case, spaces, punctuation
            elif n < 15:
                plan[item] = key["accepted"][0]                        # a listed alternative
            elif n < 18:
                plan[item] = "a deliberately wrong answer that is far too long for the checker"
            else:
                plan[item] = ""                                        # blank
        for item, value in plan.items():
            if value:
                page.fill("#ans-%d" % item, value)
        page.wait_for_timeout(200)
        check("the progress counter follows the answers",
              page.inner_text("[data-answered]").strip() == "18")

        shot("2-identification-paper")
        page.reload(wait_until="load")
        page.wait_for_timeout(400)
        check("answers survive a reload, kept in this browser",
              page.input_value("#ans-%d" % ids[0]) == plan[ids[0]]
              and page.inner_text("[data-answered]").strip() == "18")

        check("Submit reaches the result", submit_paper(page.locator("#ef-paper-form button[type='submit']")))
        result = page.inner_text("body")
        check("the score is 15 of 20 (12 exact + 3 alternatives)",
              "15 of 20 correct" in result and "75%" in result)
        check("every correct answer is shown after Submit",
              all(k["answer"] in result for k in keys.values()))
        check("explanations are shown", result.count("Explanation:") >= 5)
        check("an alternative answer says how it was accepted",
              "matches an alternative way of writing the answer" in result)
        check("blank answers are reported as not answered", result.count("Not answered") == 2)
        check("a performance summary by topic is shown",
              "Your performance" in result and "Set Theory Basics" in result)
        check("the saved draft is cleared once marked",
              page.evaluate("window.localStorage.getItem('eduflex-paper-%d')" % ident) is None)
        shot("3-identification-result")
        page.click("[data-only-wrong]")
        check("'show only the ones to review' hides the right answers",
              page.locator(".ef-paper-review.is-right:visible").count() == 0
              and page.locator(".ef-paper-review.is-wrong:visible").count() == 5)

        # ------------------------------------------------ the mock examination
        print("\nMock Examination")
        page.goto(BASE + "/app/practice.php", wait_until="load")
        page.locator("form[data-assess-form='exam'] button[type='submit']").click()
        page.wait_for_url("**/practice_run.php?attempt=*", timeout=30000)
        page.wait_for_timeout(500)
        exam = attempt_id()
        keys = json.loads(fixture("keys", str(exam)))
        mc = [k for k in keys.values() if k["type"] == "multiple_choice"]
        check("it holds 50 questions", len(keys) == 50 and page.locator("fieldset[data-q]").count() == 50)
        check("35 multiple choice and 15 identification",
              len(mc) == 35 and page.locator("input.ef-paper-text").count() == 15)
        first_mc = page.locator("fieldset[data-q]:has(.ef-paper-opt)").first
        check("multiple choice has four options lettered A to D",
              first_mc.locator(".ef-option-key").all_inner_texts() == ["A", "B", "C", "D"])
        check("there is a Submit Examination button",
              page.locator("button", has_text="Submit Examination").count() >= 1)
        check("the answer key is not in the page before Submit",
              not any(k["answer"] in page.content() for k in keys.values()
                      if k["type"] == "identification"))

        first_order = [int(q.get_attribute("data-q")) for q in page.locator("fieldset[data-q]").all()]
        moved = 0
        letters = set()
        for q in page.locator("fieldset[data-q]").all():
            item = q.get_attribute("data-q")
            key = keys[item]
            if key["type"] == "multiple_choice":
                shown = [t.strip() for t in q.locator(".ef-paper-opt > span:last-child").all_inner_texts()]
                if shown != key["stored"]:
                    moved += 1
                letters.add(shown.index(key["answer"]))
                q.locator(".ef-paper-opt", has_text=key["answer"]).click()
            else:
                q.locator("input.ef-paper-text").fill(key["answer"].lower())
        check("options are shuffled away from their stored order", moved >= 20, "%d moved" % moved)
        check("the right answer lands on several letters", len(letters) >= 3, str(sorted(letters)))
        check("every question shows as answered", page.inner_text("[data-answered]").strip() == "50")

        shot("4-exam-paper")
        check("Submit Examination reaches the result",
              submit_paper(page.locator(".ef-paper-bar button", has_text="Submit Examination")))
        result = page.inner_text("body")
        check("choosing the right TEXT after shuffling scores 100%",
              "50 of 50 correct" in result and "100%" in result)
        check("the result splits multiple choice and identification",
              "35/35" in result and "15/15" in result)
        check("each multiple-choice review marks the correct letter",
              page.locator(".ef-paper-opts li.is-key").count() == 35)

        shot("5-exam-result")
        page.locator("button", has_text="Retake in a new order").click()
        page.wait_for_url("**/practice_run.php?attempt=*", timeout=20000)
        page.wait_for_timeout(400)
        retake = [int(q.get_attribute("data-q")) for q in page.locator("fieldset[data-q]").all()]
        check("a retake is a new attempt with the same questions",
              attempt_id() != exam and sorted(retake) == sorted(first_order))
        check("a retake comes in a different question order", retake != first_order)
        retake_attempt = attempt_id()

        # ------------------------------------------------ practice set history
        print("\nPractice set score history")
        set_id = fixture("practiceset")
        page.goto(BASE + "/app/practice.php", wait_until="load")
        row = page.locator(".ef-set-row", has_text="Score history audit set")
        check("an unattempted set says Not Attempted Yet in the list", "Not Attempted Yet" in row.inner_text())
        check("the list has no button that starts it directly",
              row.locator("form[action*='attempt_start']").count() == 0)
        row.locator("a", has_text="Open").click()
        page.wait_for_load_state("load")
        check("opening the set shows its page, not a question",
              "practice_set.php" in page.url and page.locator(".ef-q").count() == 0)
        check("it says Not Attempted Yet and offers Start Practice",
              "Not Attempted Yet" in page.inner_text("body")
              and page.locator("button[data-start-set]", has_text="Start Practice").count() == 1)
        check("opening it started no attempt", fixture("setattempts", set_id) == "0")
        shot("7-set-not-attempted")

        def take_set(right):
            """Answer the four questions one at a time, the first `right` correctly."""
            page.locator("button[data-start-set]").click()
            page.wait_for_url("**/practice_run.php?attempt=*", timeout=20000)
            att = attempt_id()
            for n in range(4):
                q = page.locator(".ef-q:not([hidden])")
                number = int(q.locator(".ef-q-count").inner_text().split()[1])
                want = ("Correct choice %d" if n < right else "Other choice A%d") % number
                q.locator(".ef-option", has_text=want).click()
                q.locator("[data-next]:not([hidden])").wait_for(timeout=10000)
                q.locator("[data-next]").click()
            page.wait_for_url("**/practice_run.php?attempt=%d" % att, timeout=20000)
            page.wait_for_selector(".ef-score-ring", timeout=20000)
            return att

        take_set(2)
        check("the first result says it is the first attempt", "First attempt on this set" in page.inner_text("body"))
        page.locator("a", has_text="Score history and retake").click()
        page.wait_for_load_state("load")
        text = page.inner_text("body")
        check("the set page shows the latest score, total and date",
              "50%" in text and "2 of 4 correct" in text and "Retake Practice" in text)
        check("and still starts nothing until asked", fixture("setattempts", set_id) == "1")

        take_set(4)
        text = page.inner_text("body")
        compare = page.locator(".ef-set-result-compare").inner_text() if page.locator(".ef-set-result-compare").count() else "(none)"
        check("a retake's result compares with the previous score",
              "Previous attempt: 50%" in compare and "now 100%" in compare and "+50 points" in compare, compare)
        page.goto(BASE + "/app/practice_set.php?activity=" + set_id, wait_until="load")
        text = page.inner_text("body")
        check("both attempts are kept in the history, latest first",
              [c.split()[0] for c in page.locator(".ef-set-summary ~ section table tbody tr td:first-child").all_inner_texts()]
              == ["#2", "#1"])
        check("the improvement is shown", "+50 points" in text and "Better than last time" in text)
        check("the history chart shows each attempt", page.locator(".ef-set-chart-col").count() == 2)
        shot("8-set-history")

        take_set(1)
        page.goto(BASE + "/app/practice.php", wait_until="load")
        row = page.locator(".ef-set-row", has_text="Score history audit set")
        check("the list shows the latest score and a decline",
              "25%" in row.inner_text() and "-75 points" in row.inner_text())
        check("three attempts saved, none overwritten", fixture("setattempts", set_id) == "3")

        # ------------------------------------------------ phones
        print("\nOn a phone")
        mobile = browser.new_context(viewport={"width": 390, "height": 844},
                                     storage_state=context.storage_state())
        m = mobile.new_page()
        for path in ("/app/practice.php", "/app/practice_run.php?attempt=%d" % retake_attempt,
                     "/app/practice_run.php?attempt=%d" % exam,
                     "/app/practice_set.php?activity=%s" % set_id):
            m.goto(BASE + path, wait_until="load")
            m.wait_for_timeout(400)
            shot("6-phone-" + path.split("?")[0].split("/")[-1].replace(".php", "") + ("-result" if str(exam) in path else ""), m)
            over = m.evaluate("document.documentElement.scrollWidth - window.innerWidth")
            check("no sideways scroll at 390px on " + path.split("?")[0].split("/")[-1]
                  + (" (result)" if str(exam) in path else ""), over <= 1, "%dpx" % over)
        mobile.close()

        # ------------------------------------------------ the bill
        print("\nQuota")
        check("the whole run made zero provider calls", fixture("calls") == "0", fixture("calls"))
        check("no JavaScript errors", not js_errors, "; ".join(js_errors[:3]))
    finally:
        print("\n  " + fixture("cleanup"))
        browser.close()

print("\n" + "=" * 34)
print("Passed: %d   Failed: %d" % (passed, failed))
sys.exit(0 if failed == 0 else 1)
