# Contact form — setup and options

The website is published from GitHub Pages, which serves static files only. It
cannot run a form by itself, and it cannot send email. Everything below is about
where the form's answers actually go.

## What is on the site now

`contact.html` is a real HTML form (no iframe, no third-party embed). One form
covers all six entry points — question, prayer request, testimony, free Bible,
events and partnership, Prayer Warriors — and the relevant fields appear for
each. Deep links such as `contact.html?id=prayer` still work.

Three things happen on submit:

1. **With JavaScript** the page posts the answers in the background, shows
   inline errors, and replaces the form with a thank-you message. Nothing is
   lost if the request fails — the message stays in the box.
2. **Without JavaScript** the form posts normally and the receiver answers with
   a plain thank-you page. Still works.
3. **With no endpoint configured** (`CONFIG.endpoint` empty in
   `js/contact-form.js`) the form opens the visitor's email app with the message
   already written, so the site always has a working contact route.

## Option 1 (recommended) — PHP receiver on 20i

You already have hosting and mail on 20i (`mx.stackmail.com` is the mail
exchange for `mercy-flow.com`), so this costs nothing extra and keeps the data
in your own account.

1. In 20i's control panel, add a subdomain: `forms.mercy-flow.com`.
2. Upload `api/contact.php` so it lives at
   `https://forms.mercy-flow.com/api/contact.php`.
3. Create a mailbox (or use an existing one) for the site, e.g.
   `website@mercy-flow.com`, and put its password in `SMTP_PASS` at the top of
   `contact.php`.
4. Edit the four constants at the top of `contact.php`:
   - `NOTIFY_TO` — where enquiries should land (e.g. `hello@mercy-flow.com`)
   - `NOTIFY_FROM` — must be a real mailbox on the domain
   - `SITE_ORIGIN` — `https://mercy-flow.com`
   - `SMTP_USER` / `SMTP_PASS`
5. In `js/contact-form.js` set:
   ```js
   endpoint: 'https://forms.mercy-flow.com/api/contact.php',
   ```
6. Send one test message from the live site and confirm both the email and the
   file in `data/`.

What the receiver does:

- validates every field on the server, never trusting the browser
- quietly discards obvious spam (hidden honeypot field, a minimum fill time,
  and a per-IP limit of 5 messages an hour)
- appends each submission to `data/submissions-YYYY-MM.jsonl` (one JSON object
  per line — easy to open in a spreadsheet or import anywhere)
- emails a notification with `Reply-To` set to the sender, so replying just works
- blocks direct web access to `data/` with a generated `.htaccess`
- only answers cross-origin requests from `SITE_ORIGIN`

The password lives in the PHP file, so keep `contact.php` out of any public
place and do not commit a filled-in copy to GitHub. Upload it through 20i's file
manager instead.

## Option 2 — hosted form service (no PHP)

If you would rather not run PHP, keep the same form and point
`CONFIG.endpoint` at a service such as Formspree or Web3Forms. Both accept a
plain form POST and email you the answers; both need a free account and give you
an endpoint URL. Keep the spam traps in the form — they help there too.

The trade-off is that the submissions live in someone else's account, and free
tiers have monthly caps.

## Option 3 — Google Forms again (not recommended)

It was this that broke. When a Google Form is deleted, moved, or its responses
are turned off, the embed does not show an error you would notice in testing —
it shows Google's own "the file you have requested does not exist" page inside
the iframe, and a ministry site quietly stops receiving prayer requests. If it is
ever used again, check the embed monthly and keep the email address visible on
the contact page as a fallback.

## Testing the receiver locally

```bash
# terminal 1 — a throwaway SMTP sink so nothing real is sent
python3 -m smtpd -n -c DebuggingServer localhost:1025   # or any SMTP test server

# terminal 2 — serve the site with the receiver
MF_SMTP_HOST=127.0.0.1 MF_SMTP_PORT=1025 \
MF_SMTP_USER=test MF_SMTP_PASS=test \
php -S 127.0.0.1:8899 -t .

# then open http://127.0.0.1:8899/contact.html with
# window.MF_FORM_ENDPOINT = 'http://127.0.0.1:8899/api/contact.php'
```

Useful checks: submit empty (inline errors), submit valid (thank-you panel),
turn JavaScript off (thank-you page), stop the server (error message with the
email address, answers still in the form).
