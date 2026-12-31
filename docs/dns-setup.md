# DNS — site on GitHub Pages, form on 20i

> **Read this only if you choose the self-hosted PHP route.** The recommended
> setup needs none of it: Web3Forms receives the form with no DNS change at all
> (`docs/forms.md`). This page is here because the question of a subdomain comes
> up, and because it is the right pattern for the VPS later.

Two different servers, one domain. This is normal and safe: in DNS every name is
independent, so `forms.mercy-flow.com` can point at 20i while `mercy-flow.com`
and `www` stay on GitHub Pages.

## The records (Cloudflare, for `mercy-flow.com`)

| Type | Name | Content | Proxy | Purpose |
|---|---|---|---|---|
| A | `@` | `185.199.108.153` | DNS only (grey) | GitHub Pages |
| A | `@` | `185.199.109.153` | DNS only (grey) | GitHub Pages |
| A | `@` | `185.199.110.153` | DNS only (grey) | GitHub Pages |
| A | `@` | `185.199.111.153` | DNS only (grey) | GitHub Pages |
| CNAME | `www` | `kingtech777.github.io` | DNS only (grey) | GitHub Pages |
| CNAME | `forms` | *whatever 20i tells you* | **DNS only (grey)** | the form receiver |

The first five are already in place and working. You are adding **one** record.

### Why "DNS only" (grey cloud) on `forms`

20i issues the TLS certificate for `forms.mercy-flow.com` by proving it controls
that name. If Cloudflare is proxying (orange cloud), 20i cannot complete that
check and the certificate fails. Leave `forms` grey-clouded so 20i answers
directly. The main site's records are already grey-clouded for the same reason.

### Where to find the CNAME target

In the 20i control panel, after you add `forms.mercy-flow.com` as a website, the
panel shows the DNS target to point at — commonly a hostname such as
`forms.mercy-flow.com.cdn.hosting` or an IP address. Use exactly what it shows.
If it gives an IP address rather than a hostname, add an **A** record instead of
a CNAME; the rest of this page is unchanged.

## Order of operations (this order matters)

1. **In 20i:** add `forms.mercy-flow.com` as a website/subdomain on the plan.
2. **In 20i:** upload `api/contact.php` so it sits at
   `forms.mercy-flow.com/api/contact.php`, and edit the settings at the top of the
   file (`SMTP_PASS` especially — do this in the panel, never in the git repo).
3. **In Cloudflare:** add the single `forms` record shown above, grey cloud.
4. Wait a few minutes, then check `https://forms.mercy-flow.com/api/contact.php`
   in a browser. A plain GET should answer **405** with the line *"Please submit
   the form from the Mercy Flow website."* That means PHP is running and the
   handler is reachable — not that anything is wrong.
5. **In `js/contact-form.js`:** set
   ```js
   endpoint: 'https://forms.mercy-flow.com/api/contact.php',
   ```
   and push. The site now posts to 20i.
6. Send one test message from the live contact page. Check both the email to
   `hello@mercy-flow.com` and the new file in `data/submissions-YYYY-MM.jsonl`.

## Why this is safe

- The main site keeps being served by GitHub Pages — nothing about its records
  changes, and its speed, HTTPS and version history are untouched.
- The form is **cross-origin**: the page is on `mercy-flow.com`, the handler on
  `forms.mercy-flow.com`. The handler only answers cross-origin requests from
  `https://mercy-flow.com` (set as `SITE_ORIGIN` in `contact.php`); a request from
  any other site gets no permission and the browser blocks it.
- **HTTPS on both sides.** The page is HTTPS, so the endpoint must be too — 20i
  provides the certificate for the subdomain automatically once DNS points there.
  Let's Encrypt can take a little while after step 3.
- If the handler is ever unreachable, the form does not vanish: the visitor sees
  a message with `hello@mercy-flow.com` and their text stays in the box.
- Nothing about the subdomain affects Google's view of the main site. It is not
  linked from any page and is not in the sitemap.

## If the 20i free plan will not allow the subdomain

Three fallbacks, in order of preference:

1. **Use the temporary URL 20i gives the site** (something like
   `mercy-flow.20i.com`). It works identically — CORS is configured by origin, so
   just set `SITE_ORIGIN` to `https://mercy-flow.com` (unchanged) and put the 20i
   URL in `endpoint`. Cosmetically less tidy; functionally identical.
2. **Cloudflare Worker + Resend** — no new host at all, free to 100,000 requests a
   day, and you already use both services elsewhere.
3. Move the whole site to 20i — the last resort, for the bandwidth reasons in
   `docs/hosting-options.md`.

## Checking it later

```bash
# is the subdomain alive and answering PHP?
curl -sS -o /dev/null -w "%{http_code}\n" https://forms.mercy-flow.com/api/contact.php
# expect 405

# does it permit only your site?
curl -sSI -X OPTIONS -H "Origin: https://mercy-flow.com" \
     https://forms.mercy-flow.com/api/contact.php | grep -i access-control
# expect Access-Control-Allow-Origin: https://mercy-flow.com
```
