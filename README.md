# Mercy Flow — Static site (GitHub Pages)

This repository contains a small, multi-page static site suitable for publishing on GitHub Pages (no server required).

Included pages

- `index.html` — Home
- `about.html` — What We Believe
- `what-we-do.html` — What We Do
- `gospel.html` — The Gospel
- `contact.html` — Contact (native HTML form, no third-party embed)
- `privacy.html` — Privacy notice
- `404.html` — Branded "page not found" page
- `css/styles.css` — Global styles
- `js/contact-form.js` — Form behaviour (progressive enhancement)
- `api/contact.php` — Form receiver, for hosting on 20i (see `docs/forms.md`)

Quick publish (recommended)

1. If you haven't already, create the remote repository on GitHub (this repo is named `mercy-flow`).

2. Push your local `main` branch (already done for this project):

```bash
git push -u origin main
```

3. In GitHub: Settings → Pages, set the source to the `main` branch (root) and Save. GitHub will build the site from the repository root.

Custom domain (example.com)

- Add a `CNAME` file (already present) at the repository root with your domain (one line). Example:

```bash
echo "mercy-flow.com" > CNAME
git add CNAME && git commit -m "Add CNAME" && git push
```

- DNS (Cloudflare / registrar): point your apex domain to GitHub Pages by creating these A records (set to DNS-only / gray cloud in Cloudflare):

   - 185.199.108.153
   - 185.199.109.153
   - 185.199.110.153
   - 185.199.111.153

- For `www`, add a CNAME to `kingdomtech777.github.io` (or `YOUR_GITHUB_USERNAME.github.io`).

- After DNS propagates, GitHub Pages will provision TLS — enable "Enforce HTTPS" in the Pages settings when available.

Caching — read this before changing the CSS or JavaScript

Cloudflare caches `.css` and `.js` for four hours (`max-age=14400`). GitHub Pages
will serve the new HTML immediately, so an un-versioned stylesheet change reaches
visitors as *new markup with old CSS* — the form renders unstyled and the old
script runs. Every page therefore loads these two files with a version token:

```html
<link rel="stylesheet" href="css/styles.css?v=20261231c">
<script src="js/contact-form.js?v=20261231c"></script>
```

**Bump that token whenever `css/styles.css` or `js/contact-form.js` changes**, and
bump it in all seven pages at once. If a visitor reports an odd-looking page right
after a deploy, purge the Cloudflare cache for those two paths.

Related Cloudflare setting: **Scrape Shield → Email Address Obfuscation** rewrites
`hello@mercy-flow.com` in the HTML into a `/cdn-cgi/l/email-protection` link that
needs JavaScript to decode. If you want the address readable by everyone
(including people with JavaScript off), turn that feature off — the address is
published deliberately.

The contact form

The site is static on GitHub Pages, which cannot process a form or send email. The
form is a plain HTML form, and it works three ways:

1. **Nothing configured (current state).** It opens the visitor's email app with
   the message written, addressed to `hello@mercy-flow.com`. This is a working
   contact route with no infrastructure at all.
2. **Web3Forms (recommended).** Paste the access key into the hidden
   `access_key` field in `contact.html` and the form emails you in the
   background. No server, no DNS, no cost. Full steps: `docs/forms.md`.
3. **`api/contact.php`**, if the submissions should live in your own account —
   intended for the VPS rather than the 20i free tier, whose one-website limit and
   DNS assumptions fight the current setup. See `docs/hosting-options.md`.

Do not put a Google Forms embed back: when a form is deleted or moved, the embed
shows Google's "the file you have requested does not exist" page and the site
silently loses its only contact channel.

Robots & sitemap

- `robots.txt` and `sitemap.xml` are included at the repository root and reference the production domain.

Useful commands with `gh` (optional)

- Create the remote and push all in one (requires `gh` and authentication):

```bash
gh auth login
gh repo create mercy-flow --public --source=. --remote=origin --push
```

Notes & troubleshooting

- If the Pages page shows "There isn't a GitHub Pages site here", check that:
   - The Pages source is set to `main` branch (root) in repository Settings → Pages.
   - DNS A records are present and set to DNS-only (Cloudflare="gray cloud").
   - `CNAME` file contains your domain and is pushed.

- Wait ~30–60 minutes for certificate provisioning after DNS changes.

Want me to help further?

- I can verify Pages settings via the `gh` CLI and check TLS status, or run a quick remote check against your domain. Tell me what you'd like me to do next.
