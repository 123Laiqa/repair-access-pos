Repair Access POS for __RA_HOST__
=================================

What this is
  The POS for this address runs on the Repair Access servers. These files only
  forward each visit there (index.php) and hold the shop's own look (site-assets/).
  No customer records, stock or sales are stored on this hosting.

Install
  1. Create the subdomain __RA_HOST__ in cPanel and run AutoSSL (HTTPS is required).
  2. Upload this whole package into the subdomain's folder and extract it.
     Hidden file: make sure .htaccess is uploaded too.
  3. Visit https://__RA_HOST__/login - you should see the POS sign-in.

Keep private
  ra-config.php holds this address's key. Do not share it or put it anywhere public.
  If it is ever exposed, Repair Access can make a new key and send a new package.

Changing the look
  Edit site-assets/custom.css (colours, fonts, logo). Put images in site-assets/
  and refer to them as /site-assets/your-file.png. Ask Repair Access to press
  "Refresh look" so browsers load the change straight away.
  Bigger changes (page layout, extra content) are made by Repair Access for this
  shop only - you do not need to change any other file here.

Needs
  PHP 7.4 or newer with the curl extension (standard on cPanel).
  For large photo uploads, PHP upload_max_filesize / post_max_size of 20M or more.
