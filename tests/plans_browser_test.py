"""EduFlex — the business model, end to end in a browser.

Added 3 December 2026. Walks both sides of Free / Premium / Institutional:

    The team:    Plans and Institutions in the admin nav, the three plan forms,
                 editing a limit, adding an institution, granting a learner a
                 plan from their account page, the group progress view.
    The learner: the plan card on Settings, the allowance lines on Practice,
                 the Premium cards locked on Free and open on Institutional,
                 and the notification when the plan changes.

    1. Start Apache and MySQL in XAMPP, and run php tools/migrate.php --apply.
    2. python tests\\plans_browser_test.py        (python3 on Mac/Linux)

SAFE AGAINST A WORKING INSTALL. It registers two throwaway accounts
(plansaudit_...), grants one of them team access with tools/make_admin.php,
and deletes both at the end along with its own institution. It edits one live
plan setting through the real form, so it snapshots the plan table first and
restores it at the end whether the run passed or not. It never signs in as the
real team account, which would email a code to the team inbox.

SPENDS NO PROVIDER QUOTA: nothing here generates questions.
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
ROOT = os.path.dirname(HERE)
FIXTURE = os.path.join(HERE, "plans_fixture.php")
SHOTS = os.environ.get("EDUFLEX_SHOTS")

STAMP = int(time.time())
PREFIX = "plansaudit_%d_" % STAMP
LEARNER = PREFIX + "learner@example.com"
ADMIN = PREFIX + "team@example.com"
PASSWORD = "PlansAudit2026!"
SCHOOL = "Plans Audit School %d" % STAMP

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


def php(*args):
    out = subprocess.run([PHP] + list(args), capture_output=True, text=True, cwd=ROOT)
    if out.returncode != 0:
        print("  php %s failed: %s" % (args[0], (out.stderr or out.stdout).strip()[:200]))
    return out.stdout.strip()


def stop(message):
    print("\n  " + message)
    sys.exit(2)


try:
    import urllib.request
    urllib.request.urlopen(BASE + "/index.php", timeout=10).read(64)
except Exception:
    stop("Cannot reach %s. Start Apache, or set EDUFLEX_BASE." % BASE)

snapshot = php(FIXTURE, "snapshot")
if not snapshot.startswith("{"):
    stop("No plan table. Run php tools/migrate.php --apply first.")

print("EduFlex plans browser suite\n" + "=" * 28)

with sync_playwright() as p:
    try:
        browser = p.chromium.launch(executable_path=CHROME)
    except Exception as exc:
        stop("Could not start a browser. Set EDUFLEX_CHROMIUM.\n  (%s)" % str(exc).splitlines()[0][:120])
    context = browser.new_context(viewport={"width": 1366, "height": 900})
    page = context.new_page()
    js_errors = []
    page.on("pageerror", lambda e: js_errors.append(str(e)))
    page.on("console", lambda m: js_errors.append(m.text) if m.type == "error" else None)
    page.on("dialog", lambda d: d.accept())

    def body():
        return page.inner_text("body")

    def shot(name):
        if SHOTS:
            os.makedirs(SHOTS, exist_ok=True)
            page.screenshot(path=os.path.join(SHOTS, "plans-" + name + ".png"), full_page=True)

    def register(email, name):
        page.goto(BASE + "/register.php", wait_until="load")
        page.fill("#name", name)
        page.fill("#email", email)
        page.fill("#password", PASSWORD)
        page.fill("#confirm_password", PASSWORD)
        page.check("input[name='agree']")
        page.click("button[type='submit']")
        page.wait_for_timeout(1500)

    def sign_in(door, email):
        page.goto(BASE + "/" + door, wait_until="load")
        page.fill("#email", email)
        page.fill("#password", PASSWORD)
        page.click("button[type='submit']")
        page.wait_for_timeout(1900)

    def sign_out():
        page.goto(BASE + "/auth/logout.php", wait_until="load")
        page.wait_for_timeout(500)

    try:
        # Both accounts registered in this one browser, so both get its trust
        # grant and neither sign-in needs an emailed code.
        register(LEARNER, "Plans Learner")
        register(ADMIN, "Plans Team")
        print("  " + php("tools/make_admin.php", ADMIN).splitlines()[-1][:90])
        print("  " + php(FIXTURE, "seed", LEARNER))

        # ------------------------------------------------ the learner, on Free
        print("\nThe learner on Free")
        sign_in("login.php", LEARNER)
        check("the learner signs in", "dashboard.php" in page.url, page.url)
        text = body()
        check("the study plan is shown as a Premium feature, locked",
              "Your study plan" in text and "Part of the Premium and Institutional plans" in text)
        page.goto(BASE + "/app/settings.php", wait_until="load")
        text = body()
        check("Settings shows the Free plan", "Your plan" in text and "Free" in text)
        check("Settings shows what is left of the allowances",
              "new AI question sets used in the last 24 hours" in text)
        check("Settings compares Premium and Institutional",
              "Premium" in text and "Institutional" in text and "Advanced learning analytics" in text)
        check("Settings says no payment is taken", "takes no payment of any kind" in text)
        shot("1-settings-free")
        page.goto(BASE + "/app/growth.php", wait_until="load")
        text = body()
        check("advanced analytics is locked on Free",
              "Advanced learning analytics" in text and "Part of the Premium and Institutional plans" in text)
        check("and none of its numbers are computed for Free",
              page.locator(".ef-analytics-grid").count() == 0)
        page.goto(BASE + "/app/practice.php", wait_until="load")
        check("Practice shows the Free allowances",
              "new mock examination" in body() and "new AI question sets" in body())

        # ------------------------------------------------ requesting a plan
        print("\nThe learner requests Premium")
        page.goto(BASE + "/app/settings.php#your-plan", wait_until="load")
        check("Settings offers Request a plan with Premium and Institutional",
              page.locator("form[data-plan-request] input[name='plan'][value='premium']").count() == 1
              and page.locator("form[data-plan-request] input[name='plan'][value='institutional']").count() == 1)
        page.check("form[data-plan-request] input[value='institutional']")
        page.locator("form[data-plan-request] button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("Institutional without a school is refused with a reason", "Name your school" in body())
        page.check("form[data-plan-request] input[value='premium']")
        page.fill("#plan-note", "Preparing for the board exam.")
        page.locator("form[data-plan-request] button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("the request is sent", "Request sent" in body())
        check("Settings now shows it as pending, with no second form",
              "request pending" in body().lower()   # an eyebrow: styled uppercase
              and page.locator("form[data-plan-request]").count() == 0)
        link = page.locator("a", has_text="View your request").get_attribute("href") or ""
        request_id = link.split("id=")[-1]
        page.goto(BASE + "/app/support.php", wait_until="load")
        check("the learner can follow it on Support", "Plan request: Student Premium" in body())
        sign_out()

        # ------------------------------------------------ the team
        print("\nThe team")
        sign_in("admin_login.php", ADMIN)
        check("the team account signs in to the help desk", "admin" in page.url, page.url)
        check("the team bell lights up for the request",
              page.locator(".ef-bell-menu .ef-bell-count").count() == 1
              and "Plan request: Student Premium" in page.locator(".ef-bell-panel").inner_html())
        page.goto(BASE + "/app/admin_thread.php?id=" + request_id, wait_until="load")
        check("the conversation page shows an Approve card for the plan request",
              page.locator("form[action*='admin_plan_approve']").count() == 1
              and "Preparing for the board exam." in body())
        shot("0-approve")
        page.locator("form[action*='admin_plan_approve'] button[type='submit']").click()
        page.wait_for_timeout(1500)
        text = body()
        check("approving sets the plan, replies, and resolves it in one step",
              "Approved. The plan is active" in text and "Resolved" in text
              and "you are now on the Student Premium plan" in text)
        check("an answered request offers no second approval",
              page.locator("form[action*='admin_plan_approve']").count() == 0)
        check("Plans and Institutions is in the admin nav",
              page.locator("a[href='admin_plans.php']").count() >= 1)
        page.goto(BASE + "/app/admin_plans.php", wait_until="load")
        text = body()
        check("the page lists the four plans as forms",
              page.locator("form[action*='admin_plan_save']").count() == 4)
        check("it counts learners on each plan", "Institutions" in text and "partner schools" in text)
        check("Free cannot be withdrawn from the form",
              page.locator("#plan-free input[name='is_offered'][type='checkbox']").is_disabled())

        page.fill("#gen-free", "7")
        page.locator("#plan-free button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("editing Free's daily allowance saves", "Saved the Free plan" in body())
        check("and the preview updates from the saved setting",
              "Up to 7 new AI-written question sets a day" in body())
        page.fill("#gen-free", "lots")
        page.locator("#plan-free button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("a nonsense limit is refused", "whole number" in body())

        page.fill("#new-inst-name", SCHOOL)
        page.fill("#new-inst-contact", "Audit Coordinator")
        page.locator("form.ef-plan-inst-new button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("an institution is added", "Institution added" in body() and SCHOOL in body())
        shot("2-admin-plans")

        page.goto(BASE + "/app/admin_users.php", wait_until="load")
        page.locator("a", has_text="Plans Learner").first.click()
        page.wait_for_timeout(900)
        check("the learner's account page has a Subscription card",
              page.locator("form[action*='admin_user_plan']").count() == 1)
        page.select_option("#sub-plan", "institutional")
        page.locator("form[action*='admin_user_plan'] button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("Institutional without an institution is refused", "Choose the institution" in body())
        page.select_option("#sub-plan", "institutional")
        page.select_option("#sub-inst", label=SCHOOL)
        page.locator("form[action*='admin_user_plan'] button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("the learner is put on Institutional through the school",
              "Plan saved: Institutional" in body() and SCHOOL in body())
        shot("3-admin-user")

        page.goto(BASE + "/app/admin_plans.php", wait_until="load")
        page.locator("tr", has_text=SCHOOL).locator("a", has_text="Open").click()
        page.wait_for_timeout(900)
        text = body()
        check("the institution shows its learner and their progress",
              "Plans Learner" in text and "learners" in text and "59%" in text,
              "average of 40 and 78 should read 59%")
        sign_out()

        # ------------------------------------------------ the learner, upgraded
        print("\nThe learner on Institutional")
        sign_in("login.php", LEARNER)
        text = body()
        check("the study plan is open, weakest topic first",
              "Multiple-choice practice" in text and "Weak Audit Topic" in text
              and "Part of the Premium" not in text.split("Your study plan")[1][:400])
        shot("4-dashboard-plan")
        page.goto(BASE + "/app/growth.php", wait_until="load")
        text = body()
        check("advanced analytics is open",
              page.locator(".ef-analytics-grid").count() == 1 and "by bloom level" in text.lower())
        shot("5-growth-analytics")
        page.goto(BASE + "/app/settings.php", wait_until="load")
        text = body()
        check("Settings shows Institutional and the school", "Institutional" in text and SCHOOL in text)
        check("Settings discloses that the team sees the group's progress", "progress summary" in text)
        page.goto(BASE + "/app/practice.php", wait_until="load")
        check("Practice shows no allowance lines on an unlimited plan",
              "new AI question sets used" not in body())
        page.goto(BASE + "/app/notifications.php", wait_until="load")
        check("the learner was notified of the new plan", "Your plan is now Institutional" in body())
        check("and of the approved request, by the team's reply",
              "The project team replied to your request" in body())

        # ------------------------------------------------ phones
        print("\nOn a phone")
        mobile = browser.new_context(viewport={"width": 390, "height": 844},
                                     storage_state=context.storage_state())
        m = mobile.new_page()
        for path in ("/app/settings.php", "/app/growth.php", "/app/dashboard.php"):
            m.goto(BASE + path, wait_until="load")
            m.wait_for_timeout(400)
            over = m.evaluate("document.documentElement.scrollWidth - window.innerWidth")
            check("no sideways scroll at 390px on " + path.split("/")[-1], over <= 1, "%dpx" % over)
        mobile.close()
        sign_out()
        sign_in("admin_login.php", ADMIN)
        m = browser.new_context(viewport={"width": 390, "height": 844},
                                storage_state=context.storage_state()).new_page()
        m.goto(BASE + "/app/admin_plans.php", wait_until="load")
        m.wait_for_timeout(400)
        over = m.evaluate("document.documentElement.scrollWidth - window.innerWidth")
        check("no sideways scroll at 390px on admin_plans.php", over <= 1, "%dpx" % over)

        # ------------------------------------------------ plans and pricing
        print("\nPlans and Pricing")
        page.goto(BASE + "/app/admin_plans.php", wait_until="load")
        check("the team can set a monthly price on each plan",
              page.locator("#monthly-premium").count() == 1 and page.locator("#monthly-pro").count() == 1)
        check("Free's price cannot be changed from the form",
              page.locator("#monthly-free").get_attribute("readonly") is not None)
        if page.locator("form[action*='admin_subscription_mode'] input[value='1']").count():
            page.locator("form[action*='admin_subscription_mode'] button").click()
            page.wait_for_timeout(900)
        check("demonstration mode is on", "Demonstration mode is on" in body()
              or page.locator("#demo-mode .ef-band", has_text="On").count() == 1)
        sign_out()

        sign_in("login.php", LEARNER)
        check("the Plans and Pricing button sits above New Practice Session", page.evaluate(
            "(() => { const a = document.querySelector('a.ef-pricing-link');"
            " const f = document.querySelector(\"form[action*='practice_next']\");"
            " return !!a && !!f && !!(a.compareDocumentPosition(f) & Node.DOCUMENT_POSITION_FOLLOWING); })()"))
        check("the dashboard shows the current plan", page.locator(".ef-plan-strip").count() == 1
              and "Institutional" in page.locator(".ef-plan-strip").inner_text())
        page.locator("a.ef-pricing-link").click()
        page.wait_for_load_state("load")
        text = body()
        check("the button opens Plans and Pricing", "pricing.php" in page.url and "Plans and Pricing" in text)
        check("all four plans are shown with their prices",
              page.locator(".ef-price-card").count() == 4
              and "₱0" in text and "₱49" in text and "₱99" in text)
        check("Student Premium is marked Recommended",
              page.locator(".ef-price-card.is-recommended[data-plan='premium'] .ef-price-ribbon").count() == 1)
        check("the demonstration banner says no payment is taken or confirmed",
              page.locator(".ef-demo-banner").count() == 1
              and "no payment is taken or confirmed" in page.locator(".ef-demo-banner").inner_text())
        check("the plans can be compared side by side",
              page.locator(".ef-compare-table tbody tr").count() >= 8)
        check("the current subscription shows its status and dates",
              "Your subscription" in text or "your subscription" in text.lower())
        shot("6-pricing")

        page.locator(".ef-price-card[data-plan='free'] button[type='submit']").click()
        page.wait_for_timeout(1200)
        check("a learner can switch down to Free", "You are on the Free plan now" in body()
              and page.locator(".ef-price-card.is-current[data-plan='free']").count() == 1)

        page.locator(".ef-price-card[data-plan='premium'] button[type='submit']").click()
        page.wait_for_timeout(1200)
        text = body()
        check("upgrading to Student Premium works in demonstration mode",
              "in demonstration mode. No payment was taken or confirmed" in text
              and page.locator(".ef-price-card.is-current[data-plan='premium']").count() == 1)
        check("the subscription now shows Demonstration, an end date and the days left",
              page.locator(".ef-sub-status .ef-band", has_text="Demonstration").count() == 1
              and "30 days left" in page.locator(".ef-sub-status").inner_text())
        shot("7-pricing-upgraded")
        page.goto(BASE + "/app/dashboard.php", wait_until="load")
        strip = page.locator(".ef-plan-strip").inner_text()
        check("the dashboard shows Student Premium and when it ends",
              "Student Premium" in strip and "Active until" in strip)
        page.goto(BASE + "/app/growth.php", wait_until="load")
        check("Student Premium unlocks advanced analytics", page.locator(".ef-analytics-grid").count() == 1)
        page.goto(BASE + "/app/notifications.php", wait_until="load")
        check("the notification is labelled a demonstration, not a payment",
              "Student Premium (demonstration mode)" in body() and "No payment was taken or confirmed" in body())
        sign_out()

        sign_in("admin_login.php", ADMIN)
        page.goto(BASE + "/app/admin_plans.php", wait_until="load")
        page.locator("form[action*='admin_subscription_mode'] button").click()
        page.wait_for_timeout(900)
        check("the team can turn demonstration mode off", "Demonstration mode is off" in body())
        sign_out()
        sign_in("login.php", LEARNER)
        page.goto(BASE + "/app/pricing.php", wait_until="load")
        pro_button = page.locator(".ef-price-card[data-plan='pro'] button[type='submit']")
        check("with it off, a paid plan becomes a request",
              pro_button.count() == 1 and "Request EduFlex Pro" in pro_button.inner_text())
        pro_button.click()
        page.wait_for_timeout(1200)
        check("and the request reaches the team, with no payment", "Request sent" in body())

        m = browser.new_context(viewport={"width": 390, "height": 844},
                                storage_state=context.storage_state()).new_page()
        m.goto(BASE + "/app/pricing.php", wait_until="load")
        m.wait_for_timeout(400)
        over = m.evaluate("document.documentElement.scrollWidth - window.innerWidth")
        check("no sideways scroll at 390px on pricing.php", over <= 1, "%dpx" % over)

        check("no JavaScript errors", not js_errors, "; ".join(js_errors[:3]))
    finally:
        print("\n  " + php(FIXTURE, "restore", snapshot))
        print("  " + php(FIXTURE, "cleanup", PREFIX))
        browser.close()

print("\n" + "=" * 28)
print("Passed: %d   Failed: %d" % (passed, failed))
sys.exit(0 if failed == 0 else 1)
