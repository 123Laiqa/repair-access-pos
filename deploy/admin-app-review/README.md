# Full POS app: front end for review

One HTML file with the whole app in it, for the owner and the test shop to click through. Made-up shop, no sign-in, no database, no PHP, and it
sends nothing to any server.

**To put it online:** copy `index.html` and `.htaccess` into the document root of the review address. Nothing else is needed. It must be served over
HTTPS from its own address, not inside the POS or a shop website.

**To check it:** the page opens on "Northside Parts" and "Hello, Sam", Home lists new orders and shops to approve, Prices shows Parts and Accessories, and Eva's screen says she is not live.

**Other kinds of shop:** use *See another shop's app* at the bottom of Home, sign out and pick a sample account, or add `?shop=parts`, `repair`, `phones` or `mix` to the address. `&more=all` switches every extra POS tool on for the parts shop, and `&layout=till`
adds a POS layout.

**To take it down:** delete the two files.

It is built from `mobile/staff/src/full` with `npm run build:review` in `mobile/staff`. Don't edit `index.html` by hand.
