# Cakes by Lady

Built by Daunte Barchan ([Diagos Sites](https://diagos-sites.com)).

PHP + MySQL website for Cakes by Lady (black & gold rebuild): homepage, gallery, classes, shop with Stripe checkout, installable app (PWA), and an admin area at `/admin` including finance. Hosted on InfinityFree.

## Setting up on a host
1. Upload everything to `htdocs`.
2. Copy `includes/config.example.php` to `includes/config.php` and fill in the database details from InfinityFree > MySQL Databases.
3. Copy `includes/stripe_config.example.php` to `includes/stripe_config.php` and paste the Stripe key.
4. Open `check.php` to confirm everything is filled in.

`config.php` and `stripe_config.php` are in `.gitignore`, so the real passwords and keys never go to GitHub. See `README-CAKES-BY-LADY.txt` for what changed in the rebuild.


## Social media

Admin > **Social media** links the site to your social pages:

- **Profile links** for the footer icons.
- **Connect Facebook & Instagram** through Meta's official API (free). New items can post automatically, and **Post now** posts anything else.
- An optional **automation webhook** (Make, Zapier or Pipedream) for TikTok, X, LinkedIn and others.
- **Recent posts** shows what went where.

The step-by-step setup guide is the "linking your accounts" link on that page. The Page token is kept on the host (in the database, table social_settings, created automatically) and never in GitHub. The App Secret is used once and not saved.
