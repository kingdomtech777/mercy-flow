# Contact form — what it needs to send

The site is static on GitHub Pages, which cannot run a form or send email. The
form is built so that **nothing is needed at all** to have a working contact
route, and each step below only improves on that.

## How it behaves right now

`contact.html` is a real HTML form (no iframe, no embed). One form covers all six
entry points — question, prayer request, testimony, free Bible, events and
partnership, Prayer Warriors — revealing only the fields each one needs. Deep
links such as `contact.html?id=prayer` still work.

| Configured | What happens when someone presses Send |
|---|---|
| Nothing | Their email app opens with the message written, addressed to `hello@mercy-flow.com` |
| A Web3Forms access key | The message is sent in the background; the page shows a thank-you panel |
| The PHP handler on 20i / VPS | The same, plus the message is stored on your own server |

With JavaScript off, the form posts normally and the receiver answers with a plain
thank-you page. There is no configuration in which the form silently does
nothing — which is exactly what the old Google Forms embed did.

---

## Option 1 — Web3Forms (recommended: five minutes, no server) ✅

A form-to-email service. No dashboard to learn, no hosting, no DNS, no PHP. Free
plan: **250 submissions a month**, which is far more than a ministry this size
will use.

1. Go to <https://web3forms.com> and enter `hello@mercy-flow.com`. They email you
   an **access key**.
2. In `contact.html`, find:
   ```html
   <input type="hidden" name="access_key" value="REPLACE_WITH_ACCESS_KEY">
   ```
3. Replace `REPLACE_WITH_ACCESS_KEY` with your key. Nothing else changes — the
   form switches itself from the email fallback to sending in the background.
4. Send yourself a test message from the live page.

The access key is **not a secret**. It is an alias for your email address, designed
to sit in page source, so committing it is fine.

**Set the retention to 7 days.** Web3Forms keeps submissions for three years by
default; for prayer requests, open the form's settings after sign-up and choose
the shortest period offered.

**Trade-off:** messages pass through a third party (hosted on AWS) on their way to
your inbox, and the free tier caps at 250 a month. That is the honest cost of
needing no server at all.

---

## Option 2 — PHP on 20i, or on the VPS (data stays yours)

Use this when you want submissions stored in your own account rather than relayed
through a service, and you are happy to keep a small PHP file and its password up
to date.

- `api/contact.php` is written and tested: it validates every field on the server,
  drops spam (honeypot, minimum fill time, 5 messages per hour per IP), appends
  each submission to `data/submissions-YYYY-MM.jsonl`, and emails you through your
  existing `hello@mercy-flow.com` mailbox with `Reply-To` set to the sender.
- It answers both AJAX and ordinary no-JavaScript posts, blocks direct web access
  to `data/`, and only permits cross-origin requests from `https://mercy-flow.com`.
- Setup, including DNS for `forms.mercy-flow.com`: `docs/dns-setup.md`.

**Check 20i's free plan first.** 20i's own documentation says *"Before you can
create the subdomain hosting package, you must have a hosting package for the
primary domain"*, that *"DNS for both the main domain and subdomain is controlled
from the main domain name's Manage DNS section"*, and that 20i expects either its
nameservers or an external record pointing at the package. The free plan is **one
website**, and your DNS is at Cloudflare pointing at GitHub Pages — so this route
fights the plan rather than using it. If you go this way, use the **VPS** or a paid
20i tier, and keep the site on GitHub Pages regardless.

The password lives in the PHP file, so upload a filled-in copy through the host's
file manager and never commit one to GitHub.

---

## Option 3 — Google Forms again (not recommended)

This is what broke. When a Google Form is deleted, moved, or has responses turned
off, the embed does not show an error you would notice in testing — it renders
Google's own "the file you have requested does not exist" page inside a blank
frame, and the site quietly stops receiving prayer requests. If it is ever used
again, check the embed monthly and keep a visible email address as a fallback.

---

## Testing locally

```bash
php -S 127.0.0.1:8899 -t .
# then open http://127.0.0.1:8899/contact.html
```

To exercise the background-send path without a real key, point the page at a stub
endpoint returning `{"success": true}` and put a dummy key in the `access_key`
field. The three states to check: no key (email fallback), key present (thank-you
panel), and the receiver refusing (error message, answers still in the form).

For the PHP route, run a throwaway SMTP sink and override the host with
`MF_SMTP_HOST` / `MF_SMTP_PORT` so nothing real is sent.
