# Where should Mercy Flow live? — hosting options

Written 31 December 2026, after the review. Numbers are measured from the live
site, not estimated.

## The bandwidth reality of the 20i free plan

You have **250 MB of transfer per month** on the free plan. Here is what the site
actually weighs, measured on the wire with compression on:

| Resource | Bytes on the wire |
|---|---|
| Home page (HTML, Brotli) | 3,534 |
| Stylesheet (gzip) | 5,711 |
| Logo (PNG) | 33,632 → **7,842 after optimising** |

The logo was 77% of a first visit. It has now been optimised (visually identical,
same filename, no markup change), so:

- **First visit** (page + CSS + logo): **~17 KB** instead of 43 KB
- **Repeat visit** (assets cached): **~3.5 KB**

| Scenario | 250 MB supports |
|---|---|
| First-time visits, before the logo fix | ~6,100 / month |
| **First-time visits, now** | **~15,000 / month** |
| Repeat visits (cached) | ~74,000 / month |
| A realistic mix of the two | ~20,000 page views / month |

That is a normal, modest congregation-size traffic — but it is a *ceiling*. One
testimony shared on Facebook could spend a large slice of a month's allowance in
an afternoon, and when a host hits its limit the site does not degrade — it stops.

For comparison, a **form submission is about 1 KB**. 250 MB would carry a quarter
of a million of them. The form is not the bandwidth problem; the pages are.

---

## Option A — stay on GitHub Pages, put only the form receiver on 20i

The site keeps being served by GitHub Pages (free, no bandwidth limit that
matters, global CDN, HTTPS, and every change stays in git). Only the *form
handler* lives on 20i, at `forms.mercy-flow.com`.

- **Bandwidth used on 20i:** about 1 KB per submission. Nothing else. 250 MB is
  effectively unlimited for this purpose.
- **Data:** submissions and the mailbox are in your own 20i account.
- **Email:** `hello@mercy-flow.com` is used both to send notifications and to
  receive them, so you do not need a second mailbox.
- **Blast radius:** if 20i hiccups, the *website* is unaffected — only the form.
  And the form now falls back to showing the email address rather than dying.

The one thing to confirm in the 20i panel: whether the free plan lets you add a
subdomain (`forms.mercy-flow.com`) as a site. If it does not, this option needs a
paid tier, or it becomes Option D.

Steps are in `docs/forms.md`.

## Option B — move the whole site to 20i

Simplest to *understand* (everything in one place), and PHP works natively.

- Costs you the CDN, and puts a hard ceiling of roughly **15,000 first visits a
  month** on the ministry — with a cliff, not a slowdown, if it is exceeded.
- Every deploy becomes a manual upload unless you set up git-based deployment.
- **Only worth it if you outgrow the free plan on your own terms**, not as the
  first move.

## Option C — the VPS that already runs Kingdom Connect

Full control, PHP and MySQL, no practical bandwidth limit, and you already own it.

- But it is a live system carrying a bigger site. Adding a second public site
  raises the blast radius of any change, and it needs its own TLS/reverse-proxy
  care.
- It also breaks the clean separation that currently protects Kingdom Connect from
  website work.
- Sensible later, if Mercy Flow grows into something that needs a database
  (events, a mailing list, a members' area).

## Option D — Web3Forms (no new host, no new code) ✅ recommended

A form-to-email service: the existing form gains one hidden field with an access
key and posts to `api.web3forms.com`. Nothing is hosted anywhere new, nothing is
maintained, and the page keeps its design and its validation.

- Free plan: 250 submissions a month.
- Retention is configurable — set it to 7 days for prayer requests.
- Messages are relayed through AWS to your inbox; that is the trade-off.

Setup is in `docs/forms.md`.

## Option E — Cloudflare Worker + Resend (no new host at all)

You already use Cloudflare for `mercy-flow.com` DNS, and Resend for Kingdom
Connect email. A Worker could receive the form, store it, and email through
Resend on the free tier (100,000 requests a day) — the site stays on GitHub Pages
and nothing new is paid for.

- **Trade-off:** the handler is JavaScript rather than PHP, and it lives in
  Cloudflare's dashboard rather than in your 20i file manager. Slightly more
  modern, slightly less familiar.

---

## What I recommend — revised

**Keep the site on GitHub Pages, and do not put the form on 20i at all. Use
Web3Forms (Option D below) instead.**

The reason is the free plan itself. 20i's own documentation says *"Before you can
create the subdomain hosting package, you must have a hosting package for the
primary domain"*, and the free tier allows **one website**. It also says *"DNS for
both the main domain and subdomain is controlled from the main domain name's
Manage DNS section"* — but your DNS lives at Cloudflare and points at GitHub
Pages, which is the whole point of the current setup. Making it work means
fighting the plan, not using it, on a site whose job is to be simple and reliable.

Web3Forms needs no hosting, no DNS, no subdomain and no PHP: paste one key into
`contact.html` and the form emails you. Free to 250 submissions a month.

Keep `api/contact.php` in the repository. It is tested and ready for the day you
want the data stored in your own account — on the **VPS**, where you already have
a server running and no bandwidth cliff, rather than on a free tier that caps at
250 MB.

## What I need to finish it

1. Your decision on A / B / C / D.
2. If A: the 20i subdomain created, `api/contact.php` uploaded, and the mailbox
   password put into `SMTP_PASS` (send it through 20i's file manager — never in a
   chat message, and never committed to the repo).
3. Then one line changes in `js/contact-form.js`:
   `endpoint: 'https://forms.mercy-flow.com/api/contact.php'`

Until then the site is safe either way: with no endpoint set, the form opens the
visitor's email app addressed to `hello@mercy-flow.com`, so contact works without
any server at all.
