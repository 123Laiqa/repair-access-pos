# Repair Access sales website (posweb)

Static site: home, features, pricing, switching, 3 solution pages and a 404 page, with dropdown menus (CSS only), a sitemap and structured data, one stylesheet and one icon. No JavaScript, cookies, forms, tracking or third-party requests.
The CSP in `.htaccess` blocks scripts entirely.

    python3 -I build.py                     # builds ./dist, prints SHA-256 of every file
    python3 -I build.py --signup URL --login URL
    python3 -I build.py --trial             # buttons go to /start-trial (only once the trial is live)
    python3 -I build.py --noindex           # hide from search engines

- **Claims:** only features the POS has today. The source is `pos/resources/views/ra/site/features.blade.php`.
- **Prices:** £20 a month per shop with the first month free, and a shop website at £850 one-off. These come from the approved copy (`config/ra_trial.php`, `ra/site/pricing`).
- **Buttons:** they go to the live POS `/register` and `/login`, because the free-trial sign-up (`/start-trial`) is off on live. If the trial is approved for live, rebuild with `--signup https://phonelabsburnley.co.uk/start-trial`.
- **Search engines:** indexing was approved by the owner on 13 Dec 2026, and the sitemap is at /sitemap.xml.
- **Legal pages:** `/privacy.html` and `/terms.html` are linked from the menu and footer. They are written and uploaded by ChatGPT, not built here.
