# Repair Access sales website (posweb)

Static site: home, features, pricing, switching, four solution pages (repair shops, phone stores, trade suppliers,
multi-branch), shop websites, demo, contact, about and a 404 page. The navbar follows the 13 Dec v3 mockup
(`reference/`): Solutions, Product and Resources open as wide mega menus (CSS only, hover and keyboard focus),
with a Menu button on phones. No JavaScript, cookies, forms, tracking or third-party requests.

    python3 -I build.py --email you@example.com --phone "01234 567890"          # main domain, POS on pos. subdomain
    python3 -I build.py --trial ...                                             # buttons say "Start free trial" and go to /start-trial
    python3 -I build.py --site URL --pos URL --noindex                          # other host, hidden from search

Defaults: site `https://phonelabsburnley.co.uk`, POS `https://pos.phonelabsburnley.co.uk` (Log in = `/login`,
sign-up = `/register`, or `/start-trial` with `--trial`). Without `--email`/`--phone` the Contact and Demo pages
show a placeholder and the build prints a warning.

- **Claims:** only features the POS has today. The source is `pos/resources/views/ra/site/features.blade.php`.
- **Prices:** £20 a month per shop with the first month free, and a shop website at £850 one-off. These come from the approved copy (`config/ra_trial.php`, `ra/site/pricing`).
- **Buttons:** Log in and sign-up go to the POS subdomain (see Defaults). Use `--trial` only once the free-trial sign-up works there.
- **Search engines:** indexing was approved by the owner on 13 Dec 2026, and the sitemap is at /sitemap.xml.
- **Legal pages:** the Terms of service and Privacy policy live in the POS at `/terms` and `/privacy` (17 Dec 2026), so
  the wording is kept in one place (`pos/resources/views/ra/site/legal`) and the company's legal name, address, company
  and ICO numbers and contact details come from Super Admin → Company & legal details. This site links there, and
  `/privacy.html` and `/terms.html` redirect there (301) for old links.
