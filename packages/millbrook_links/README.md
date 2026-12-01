# Millbrook Links

Short links, QR codes, and scan tracking for Millbrook Church.

## What it provides

- Public redirects at `/go/{slug}`
- Legacy aliases (for example `/mens-festive-chip`) when stored on a link
- Tools UI at `/tools/links` for Link Managers
- Colour QR downloads with optional centre church logo
- Creator attribution, change history, and scan counts

## Install

```bash
composer install --working-dir=packages/millbrook_links --no-dev
php concrete/bin/concrete c5:package-install millbrook_links
php concrete/bin/concrete c5:clear-cache
```

Or via the seed helper:

```bash
php concrete/bin/concrete c5:exec application/themes/millbrook/scripts/seed.php -- millbrook-links
```

## Google sign-in (one-time)

1. In Google Cloud Console, create an OAuth 2.0 Web client.
2. Add the Concrete callback as an authorised redirect URI  
   (from Dashboard → System → Login & Registration → Authentication types → Google).
3. Paste the App ID and App Secret into that Google auth settings screen.
4. Package install already:
   - enables Google authentication
   - turns on auto-registration
   - assigns new Google users to **Link Managers**
   - allowlists `@millbrooknazarene.church` and `@millbrooknazarene.co.uk`

Team members then open `/tools/links` and choose **Continue with Google**.

## Usage

1. Sign in at `/tools/links`
2. Create a link (title, slug, destination, colours, optional logo)
3. Copy `/go/{slug}` or download the QR PNG for print
4. Change the destination later without reprinting the QR
