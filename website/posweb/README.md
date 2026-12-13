# Repair Access sales website (posweb)

Static site: 4 pages plus a 404 page, one stylesheet and one icon. No JavaScript, cookies, forms, tracking or third-party requests.
The CSP in `.htaccess` blocks scripts entirely.

    python3 -I build.py                     # builds ./dist, prints SHA-256 of every file
    python3 -I build.py --signup URL --login URL
    python3 -I build.py --index             # only once the owner approves search indexing

- **Claims:** only features the POS has today. The source is `pos/resources/views/ra/site/features.blade.php`.
- **Prices:** £20 a month per shop with the first month free, and a shop website at £850 one-off. These come from the approved copy (`config/ra_trial.php`, `ra/site/pricing`).
- **Buttons:** they go to the live POS `/register` and `/login`, because the free-trial sign-up (`/start-trial`) is off on live. If the trial is approved for live, rebuild with `--signup https://phonelabsburnley.co.uk/start-trial`.
- **Search engines:** the default build has `noindex` and a `robots.txt` that disallows everything. Privacy and terms pages are needed before indexing.
