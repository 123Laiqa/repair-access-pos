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
- **Legal pages:** `/privacy.html` and `/terms.html` are built here (16 Dec 2026) and linked from the menu and footer.
  The wording is a **draft for the owner to approve**. Until then the pages say "Draft" and the build warns. Pass the
  business details and, once approved, `--legal-approved`:

      python3 -I build.py --trial --email ... --phone ... --company "Legal name Ltd" --company-address "..." \
          [--company-number 01234567] [--ico ZA123456] --legal-approved

  Before approving, check: the six-year billing record and 12-month security log periods, the 30-day price-change
  notice, the liability cap, and that the hosting and payment providers named in general terms are right.
