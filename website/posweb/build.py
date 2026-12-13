"""Builds the Repair Access sales website (static HTML, no JavaScript, no cookies,
no forms, no third-party requests) into ./dist.

    python3 -I build.py [--trial] [--signup URL] [--login URL] [--noindex]

Every claim on these pages must be something the POS does today (see
pos/resources/views/ra/site/features.blade.php for the approved feature list).
Prices come from the approved copy (config/ra_trial.php and ra/site/pricing).
Indexing approved by the owner on 13 Dec 2026 (--noindex hides the site again).
"""
import argparse
import hashlib
import json
import html
import os
import shutil

ap = argparse.ArgumentParser()
ap.add_argument('--trial', action='store_true', help='buttons go to the free-trial sign-up (only once it is live)')
ap.add_argument('--signup', default=None)
ap.add_argument('--login', default='https://phonelabsburnley.co.uk/login')
ap.add_argument('--noindex', action='store_true', help='hide from search engines')
ap.add_argument('--site', default='https://posweb.phonelabsburnley.co.uk')
a = ap.parse_args()
HERE = os.path.dirname(os.path.abspath(__file__))
DIST = os.path.join(HERE, 'dist')
signup = a.signup or ('https://phonelabsburnley.co.uk/start-trial' if a.trial else 'https://phonelabsburnley.co.uk/register')
SIGNUP, LOGIN = html.escape(signup, quote=True), html.escape(a.login, quote=True)
CTA = 'Start free trial' if a.trial else 'Get started'
ROBOTS = 'noindex,nofollow' if a.noindex else 'index,follow'
SITE = a.site.rstrip('/')

# Main menu: (label, link) or (label, [(group title, [(link, title, blurb)])]).
MENU = [
    ('Solutions', [('By business', [
        ('/repair-shops.html', 'Mobile repair shops', 'Bookings, quotes, parts and collection'),
        ('/phone-stores.html', 'Phone and accessory stores', 'Till, IMEI stock and trade-ins'),
        ('/multi-branch.html', 'Multi-branch shops', 'Stock, staff and reports across branches')])]),
    ('Features', [('What it does', [
        ('/features.html#repairs', 'Repairs', 'Tickets from booking to collection'),
        ('/features.html#till', 'Sales and till', 'Receipts, refunds, gift cards, loyalty'),
        ('/features.html#stock', 'Stock and IMEI', 'Per branch, transfers, purchase orders'),
        ('/features.html#tradeins', 'Trade-ins', 'Buy devices with checks and grading'),
        ('/features.html#staff', 'Staff and security', 'Roles and two-step sign-in'),
        ('/features.html#online', 'Shop websites', 'Online orders straight into your POS')])]),
    ('Pricing', '/pricing.html'),
    ('Switching POS', '/switching.html'),
    ('Resources', [('Help', [
        ('/pricing.html#faq', 'Questions and answers', 'Domains, branches, staff and data'),
        ('/switching.html', 'Moving your stock', 'Import with a preview first'),
        ('/privacy.html', 'Privacy policy', 'How we handle your data'),
        ('/terms.html', 'Terms', 'Terms of service')])]),
]


def nav_html(file):
    top, mob = [], []
    for label, target in MENU:
        if isinstance(target, str):
            cur = ' aria-current="page"' if target == '/' + file else ''
            top.append(f'<a href="{target}"{cur}>{label}</a>')
            mob.append(f'<a href="{target}"{cur}>{label}</a>')
            continue
        items = ''.join(f'<h3 class="ddh">{g}</h3>' + ''.join(f'<a class="it" href="{h}"><b>{t}</b><span>{d}</span></a>' for h, t, d in its) for g, its in target)
        top.append(f'<div class="ddw"><a class="ddt" href="{target[0][1][0][0].split("#")[0]}" aria-haspopup="true">{label}<span class="c" aria-hidden="true">▾</span></a><div class="dd">{items}</div></div>')
        mob.append(f'<p class="mh">{label}</p>' + ''.join(f'<a href="{h}">{t}</a>' for _, its in target for h, t, _d in its))
    return ''.join(top), ''.join(mob)


LDJSON = json.dumps({'@context': 'https://schema.org', '@type': 'SoftwareApplication', 'name': 'Repair Access POS',
                     'applicationCategory': 'BusinessApplication', 'operatingSystem': 'Web browser', 'url': SITE + '/',
                     'description': 'POS for mobile repair shops and phone stores: repairs, phone sales, trade-ins and stock in one place.',
                     'offers': {'@type': 'Offer', 'price': '20.00', 'priceCurrency': 'GBP', 'description': 'Per shop per month, first month free'}},
                    separators=(',', ':')).replace('</', '<\\/')


def page(file, title, desc, body):
    top, mob = nav_html(file)
    canon = SITE + ('/' if file == 'index.html' else '/' + file)
    ld = f'\n<script type="application/ld+json">{LDJSON}</script>' if file == 'index.html' else ''
    return f'''<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{html.escape(title)}</title>
<meta name="description" content="{html.escape(desc, quote=True)}">
<meta name="robots" content="{ROBOTS}">
<link rel="canonical" href="{canon}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Repair Access">
<meta property="og:title" content="{html.escape(title, quote=True)}">
<meta property="og:description" content="{html.escape(desc, quote=True)}">
<meta property="og:url" content="{canon}">
<meta name="theme-color" content="#1f5fd6">
<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/site.css?v={CSS_V}">{ld}
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<nav class="top" aria-label="Main"><div class="wrap">
  <a class="logo" href="/"><i aria-hidden="true">RA</i>Repair Access</a>
  <div class="navlinks">{top}</div>
  <div class="navright"><a class="login" href="{LOGIN}">Log in</a><a class="btn btn-p btn-sm" href="{SIGNUP}">{CTA}</a>
    <details class="menu"><summary aria-label="Menu">Menu</summary><div class="menu-panel">{mob}<p class="mh">Account</p><a href="{LOGIN}">Log in</a></div></details>
  </div>
</div></nav>
<main id="main">
{body}
</main>
<footer><div class="wrap cols">
  <div><a class="logo" href="/"><i aria-hidden="true">RA</i>Repair Access</a><p>POS for mobile repair shops and phone stores in the UK.</p></div>
  <div><h2 class="fh">Solutions</h2><a href="/repair-shops.html">Mobile repair shops</a><a href="/phone-stores.html">Phone and accessory stores</a><a href="/multi-branch.html">Multi-branch shops</a></div>
  <div><h2 class="fh">Product</h2><a href="/features.html">Features</a><a href="/pricing.html">Pricing</a><a href="/switching.html">Switching POS</a></div>
  <div><h2 class="fh">Company</h2><a href="{SIGNUP}">{CTA}</a><a href="{LOGIN}">Log in</a><a href="/privacy.html">Privacy policy</a><a href="/terms.html">Terms</a></div>
</div><div class="wrap copy">© 2026 Repair Access</div></footer>
</body>
</html>
'''


def cta(title='Ready when you are.', text='Create your shop account and start with the features you need.'):
    return f'''<section><div class="wrap"><div class="final">
  <h2>{title}</h2><p>{text}</p>
  <div class="cta-row"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a><a class="btn btn-s" href="/pricing.html">See pricing</a></div>
</div></div></section>'''


PRICE_BOX = f'''<div class="pbox">
  <div class="eyebrow">Repair Access POS</div>
  <div class="amt">£20 <small>a month per shop</small></div>
  <p class="muted">First month free.</p>
  <ul><li>Repairs, till, stock, trade-ins and customers</li><li>All your branches and staff</li>
  <li>Use it in your browser on our address, no domain needed</li><li>Cancel before your first payment and pay nothing</li></ul>
  <a class="btn btn-p" href="{SIGNUP}">{CTA}</a>
</div>'''

FAQ = '''<div class="faq">
<details><summary>Do I need my own website or domain?</summary><p>No. Your POS runs on our address from the first day. You can add a shop website later if you want one.</p></details>
<details><summary>Can I run more than one branch?</summary><p>Yes. Several branches sit under one account, with stock levels per branch and transfers between them.</p></details>
<details><summary>Who can see what?</summary><p>Staff have roles: owner, manager, cashier and technician. Owners and managers use two-step sign-in.</p></details>
<details><summary>Can other shops see my data?</summary><p>No. Each shop works in its own separate account, and stock and money changes are recorded.</p></details>
<details><summary>Can I bring my stock from another system?</summary><p>Yes. Import a stock list and check it before anything changes. See <a href="/switching.html">Switching POS</a>.</p></details>
</div>'''

HERO_SHOT = '''<figure class="shot" aria-label="Illustration of a repair ticket in Repair Access, with sample data">
  <div class="frame">
    <div class="chrome" aria-hidden="true"><i></i><i></i><i></i><span class="url">your-shop / repairs / RA-10482</span></div>
    <div class="pos">
      <div class="side"><div class="shopname">Northgate Phone Repairs</div><div class="branch">High Street branch</div>
        <div class="s">Till</div><div class="s on">Repairs <em>7</em></div><div class="s">Stock</div><div class="s">Trade-ins</div><div class="s">Customers</div><div class="s">Online orders <em>2</em></div><div class="s">Reports</div></div>
      <div class="main"><h3 class="h4">iPhone 15 Pro · screen repair</h3><div class="sub">Ticket RA-10482 · booked in 10:42</div>
        <div class="steps"><div class="done">Booked in</div><div class="done">Quote approved</div><div class="now">In repair</div><div>Collected</div></div>
        <div class="tbl"><div class="r"><span>Item</span><span>Stock</span><span>Price</span></div>
          <div class="r"><span>Screen assembly</span><span>3 at this branch</span><span>£180.00</span></div>
          <div class="r"><span>Labour · screen fit</span><span>—</span><span>£40.00</span></div>
          <div class="r"><span>Screen protector</span><span>18 at this branch</span><span>£0.00</span></div></div></div>
      <div class="right"><div class="k">Customer</div><div class="v">Sam T.</div><div class="k">Device</div><div class="v">IMEI ••••3317</div>
        <div class="k">Quote</div><div class="v">Approved 10:55</div><div class="total"><span>Total</span><span>£220.00</span></div></div>
    </div>
  </div>
  <figcaption>Illustration with sample data.</figcaption>
</figure>'''

HOME = f'''<header class="hero"><div class="wrap">
  <div class="hero-copy">
    <div class="for"><b aria-hidden="true"></b>Built for mobile repair shops and phone stores</div>
    <h1>Repairs, phones and stock.<br>One POS.</h1>
    <p class="lead">Book in repairs, sell phones and accessories, buy trade-ins and keep stock right across your branches.</p>
    <div class="cta-row"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a><a class="btn btn-s" href="/features.html">See the features</a></div>
    <div class="reassure"><span>No domain needed to start</span><span>Your own separate shop account</span><span>Works in your browser</span></div>
    <p class="terms">£20 a month per shop. First month free.</p>
  </div>
  {HERO_SHOT}
  <ul class="trust"><li>Each shop in its own separate account</li><li>Stock and money changes recorded</li><li>Two-step sign-in for owners and managers</li><li>Staff roles</li></ul>
</div></header>

<section><div class="wrap"><div class="vs">
  <div>
    <div class="eyebrow">Built for one trade</div>
    <h2>A café till doesn’t know what an IMEI is.</h2>
    <p class="lead">General POS systems count tables and sizes. A phone shop needs device records, repair stages and trade-in checks from the first day.</p>
    <div class="needs">
      <div><b>Every phone by IMEI</b>One record per handset, from trade-in to sale.</div>
      <div><b>Repairs with stages</b>From booking to collection, with notes on every ticket.</div>
      <div><b>Trade-ins with checks</b>Condition grading and checks before you buy.</div>
      <div><b>Stock per branch</b>Transfers, purchase orders and stock lists.</div>
    </div>
  </div>
  <ul class="vsl" aria-label="Who it is for"><li>Cafés and takeaways</li><li>Salons and barbers</li><li>General retail</li><li class="on">Mobile repair shops and phone stores</li></ul>
</div></div></section>

<section class="bg-soft"><div class="wrap">
  <div class="eyebrow">Everything at the counter</div>
  <h2>What you get</h2>
  <div class="grid3 mt-l">
    <div class="card"><h3>Repairs</h3><p>Repair tickets from booking to collection, device details, faults and notes, quotes and customer approval, and collection checks.</p></div>
    <div class="card"><h3>Sales and till</h3><p>Sell products, accessories and repairs at the counter, with receipts, refunds, gift cards, loyalty points and staff sales reports.</p></div>
    <div class="card"><h3>Stock</h3><p>Stock levels per branch, transfers between branches, purchase orders to suppliers, and stock list import and export.</p></div>
    <div class="card"><h3>Trade-ins and buying</h3><p>Buy devices from customers with condition grading and checks, and keep a record of every device bought and sold.</p></div>
    <div class="card"><h3>Shop and staff</h3><p>Several branches under one account, roles for owners, managers, cashiers and technicians, and two-step sign-in.</p></div>
    <div class="card"><h3>Online, when you want it</h3><p>Start without a website. Add a shop website later, and repair bookings and online orders arrive straight in your POS.</p></div>
  </div>
  <p class="center mt-l"><a class="btn btn-s" href="/features.html">All features</a></p>
</div></section>

<section><div class="wrap">
  <div class="eyebrow">Phone stock, done properly</div>
  <h2>Phones one by one.<br>Accessories by the box.</h2>
  <div class="stock2">
    <div class="card"><h3>Handsets tracked by IMEI</h3>
      <div class="unit"><b>iPhone 15 · 128GB · Black</b><span>£489</span><small>IMEI ••••3317 · Grade A</small></div>
      <div class="unit"><b>Galaxy S24 · 256GB</b><span>£410</span><small>IMEI ••••8820 · trade-in today</small></div>
      <div class="unit"><b>iPhone 13 · 128GB</b><span>£215</span><small>IMEI ••••0412 · sold 12 Dec</small></div></div>
    <div class="card"><h3>Accessories and parts by quantity</h3>
      <div class="unit"><b>USB-C 20W charger</b><span>42</span><small>High Street 30 · Market Street 12</small></div>
      <div class="unit"><b>iPhone 15 clear case</b><span>18</span><small>On a purchase order</small></div>
      <div class="unit"><b>iPhone 15 Pro screen</b><span>3</span><small>High Street</small></div></div>
  </div>
  <p class="fine">Sample data.</p>
</div></section>

<section class="bg-soft"><div class="wrap center">
  <div class="eyebrow">Start today</div>
  <h2>No domain needed to start.</h2>
  <p class="lead mx">Create your account and use your own separate POS straight away, in your browser. Add a shop website when you are ready.</p>
</div></section>

<section><div class="wrap"><div class="price">
  {PRICE_BOX}
  <div id="faq"><div class="eyebrow">Questions</div><h2>Good to know</h2>{FAQ}</div>
</div></div></section>
{cta()}'''

FEATURES = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Features</div><h1>Built for repair counters and phone shops</h1>
  <p class="lead">Repair Access brings repairs, sales, stock, trade-ins and staff together, for one shop or several branches.</p>
</div></div></header>
<section><div class="wrap feat">
  <div class="card" id="repairs"><h2 class="h3">Repairs</h2><ul><li>Repair tickets from booking to collection</li><li>Device details, faults and notes on every ticket</li><li>Quotes and customer approval</li><li>Collection checks when the customer picks up</li></ul></div>
  <div class="card" id="till"><h2 class="h3">Sales and till</h2><ul><li>Sell products, accessories and repairs at the counter</li><li>Receipts and refunds</li><li>Gift cards and loyalty points</li><li>Staff sales reports</li></ul></div>
  <div class="card" id="stock"><h2 class="h3">Stock</h2><ul><li>Stock levels per branch</li><li>Phones tracked one by one by IMEI</li><li>Transfers between branches</li><li>Purchase orders to suppliers</li><li>Import and export stock lists</li></ul></div>
  <div class="card" id="tradeins"><h2 class="h3">Trade-ins and buying</h2><ul><li>Buy devices from customers</li><li>Condition grading and checks</li><li>A record of every device bought and sold</li></ul></div>
  <div class="card" id="staff"><h2 class="h3">Shop and staff</h2><ul><li>Several branches under one account</li><li>Roles for owners, managers, cashiers and technicians</li><li>Two-step sign-in for owners and managers</li></ul></div>
  <div class="card" id="online"><h2 class="h3">Online, when you want it</h2><ul><li>Start without a website or domain</li><li>Add a shop website for repair bookings and online orders</li><li>Website orders arrive straight in your POS</li></ul></div>
</div></section>
{cta()}'''

PRICING = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Pricing</div><h1>One simple plan</h1>
  <p class="lead">Try everything free for a month. After that, one monthly price per shop.</p>
</div></div></header>
<section><div class="wrap"><div class="grid2">
  {PRICE_BOX}
  <div class="pbox alt">
    <div class="eyebrow">Shop website (optional)</div>
    <div class="amt">£850 <small>one-off</small></div>
    <p class="muted">A website for your shop, connected to your POS. The price includes hosting and maintenance for the first year.</p>
    <ul><li>Repair bookings and online orders go straight to your POS</li><li>Set up when you are ready, not part of the trial</li></ul>
    <p class="fine">Prices after the first year will be confirmed before you buy.</p>
  </div>
</div>
<div class="mt-l" id="faq"><h2>Questions</h2>{FAQ}</div>
</div></section>
{cta()}'''

SWITCHING = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Switching POS</div><h1>Moving from another system?</h1>
  <p class="lead">Bring your stock across from a spreadsheet export and check every change before it is saved.</p>
</div></div></header>
<section><div class="wrap"><div class="switch">
  <div><h2>How it works</h2><p>Export your stock list from your old system as a CSV file. Repair Access shows you what it will do before anything changes.</p></div>
  <ol><li><b>Export</b> your stock list as a CSV file.</li><li><b>Upload</b> it and check the preview: products, quantities and branches.</li><li><b>Fix</b> anything that looks wrong and upload again.</li><li><b>Confirm</b> only when the preview is right.</li></ol>
</div>
<div class="grid3 mt-l">
  <div class="card"><h3>Nothing changes by surprise</h3><p>You see the preview first. Stock only changes when you confirm.</p></div>
  <div class="card"><h3>Branch by branch</h3><p>Quantities go to the branch you choose, so each shop’s stock stays right.</p></div>
  <div class="card"><h3>Keep a copy</h3><p>Export your stock list again at any time.</p></div>
</div></div></section>
{cta('Start with a clean setup.', 'Create your account, add your branches, then bring your stock across.')}'''


def solution(eyebrow, h1, lead, points, cards, close):
    pts = ''.join(f'<div><b>{t}</b>{d}</div>' for t, d in points)
    cds = ''.join(f'<div class="card"><h2 class="h3">{t}</h2><p>{d}</p></div>' for t, d in cards)
    return f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">{eyebrow}</div><h1>{h1}</h1><p class="lead">{lead}</p>
  <div class="cta-row"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a><a class="btn btn-s" href="/pricing.html">See pricing</a></div>
</div></div></header>
<section><div class="wrap"><div class="needs wide">{pts}</div>
<div class="grid3 mt-l">{cds}</div>
<p class="center mt-l"><a class="btn btn-s" href="/features.html">All features</a></p></div></section>
{cta(*close)}'''


REPAIR = solution('Mobile repair shops', 'Every repair, from booking to collection',
    'Book devices in, quote, repair and hand back, with the details of every job in one place.',
    [('Repair tickets', 'One ticket per device, from booking to collection.'), ('Device details', 'Faults, notes and device details on every ticket.'),
     ('Quotes and approval', 'Quote the repair and record the customer’s approval.'), ('Collection checks', 'Check the device and the customer when they pick up.')],
    [('Parts from stock', 'Sell parts and accessories alongside the repair, from the same stock your counter uses.'),
     ('Paid at the till', 'Take payment for repairs at the counter with receipts and refunds.'),
     ('Online bookings', 'Add a shop website and repair bookings arrive straight in your POS.')],
    ('Bring your repair counter into one system.', 'Create your shop account and start with repairs on day one.'))

STORES = solution('Phone and accessory stores', 'Sell phones and accessories without losing track',
    'Phones tracked one by one by IMEI, accessories by quantity, and trade-ins with checks before you buy.',
    [('Every phone by IMEI', 'One record per handset, from trade-in to sale.'), ('Accessories by quantity', 'Stock levels per branch with purchase orders.'),
     ('Trade-ins with checks', 'Condition grading and checks before you pay.'), ('A record of every device', 'Everything bought and sold, kept together.')],
    [('Counter sales', 'Sell products, accessories and repairs at the till.'),
     ('Gift cards and loyalty', 'Gift cards and loyalty points for your regular customers.'),
     ('Staff sales reports', 'See what each member of staff sold.')],
    ('Stock you can trust.', 'Create your shop account and add your stock.'))

MULTI = solution('Multi-branch shops', 'All your branches under one account',
    'Stock, staff and sales for every branch, with each person seeing only what their role allows.',
    [('Several branches', 'One account for all your shops.'), ('Stock per branch', 'Know what each branch holds.'),
     ('Transfers', 'Move stock between branches and keep both counts right.'), ('Staff roles', 'Owners, managers, cashiers and technicians.')],
    [('Purchase orders', 'Order from suppliers for the branch that needs it.'),
     ('Two-step sign-in', 'Owners and managers sign in with a second step.'),
     ('Recorded changes', 'Stock and money changes are recorded.')],
    ('Run every branch from one place.', 'Create your account, then add your branches and staff.'))

ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="16" fill="#1f5fd6"/><text x="32" y="42" text-anchor="middle" font-family="Arial,sans-serif" font-weight="700" font-size="26" fill="#fff">RA</text></svg>\n'

NOTFOUND = f'''<header class="hero small"><div class="wrap"><div class="hero-copy"><h1>Page not found</h1>
<p class="lead">That page doesn’t exist. <a href="/index.html">Go to the home page</a>.</p></div></div></header>'''

HTACCESS = r'''# Repair Access sales website: static files only.
Options -Indexes
DirectoryIndex index.html
ErrorDocument 404 /404.html
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTPS} !=on
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
</IfModule>
<IfModule mod_headers.c>
Header always set Content-Security-Policy "default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'"
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
Header always set X-Robots-Tag "%ROBOTS%"
</IfModule>
<FilesMatch "\.(py|md|sh|sha256)$">
Require all denied
</FilesMatch>
'''.replace('%ROBOTS%', ROBOTS.replace(',', ', '))

css = open(os.path.join(HERE, 'site.css'), encoding='utf-8').read()
CSS_V = hashlib.sha256(css.encode()).hexdigest()[:10]

shutil.rmtree(DIST, ignore_errors=True)
os.makedirs(os.path.join(DIST, 'assets'))
PAGES = ['', 'features.html', 'pricing.html', 'switching.html', 'repair-shops.html', 'phone-stores.html', 'multi-branch.html']
SITEMAP = '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + ''.join(
    f'  <url><loc>{SITE}/{p}</loc></url>\n' for p in PAGES) + '</urlset>\n'
files = {
    'index.html': page('index.html', 'Repair Access · POS for repair shops and phone stores', 'Repairs, phone sales, trade-ins and stock in one POS for UK mobile repair shops and phone stores.', HOME),
    'features.html': page('features.html', 'Features · Repair Access', 'Repairs, till, stock, trade-ins, staff roles and shop websites in one POS.', FEATURES),
    'pricing.html': page('pricing.html', 'Pricing · Repair Access', '£20 a month per shop, first month free. Optional shop website £850 one-off.', PRICING),
    'switching.html': page('switching.html', 'Switching POS · Repair Access', 'Bring your stock across from another POS with a preview before anything changes.', SWITCHING),
    'repair-shops.html': page('repair-shops.html', 'POS for mobile repair shops · Repair Access', 'Repair tickets from booking to collection, quotes, collection checks and parts from stock.', REPAIR),
    'phone-stores.html': page('phone-stores.html', 'POS for phone and accessory stores · Repair Access', 'Phones tracked by IMEI, accessories by quantity, trade-ins with checks.', STORES),
    'multi-branch.html': page('multi-branch.html', 'POS for multi-branch phone shops · Repair Access', 'Stock per branch, transfers, purchase orders and staff roles under one account.', MULTI),
    'sitemap.xml': SITEMAP,
    '404.html': page('404.html', 'Page not found · Repair Access', 'Page not found.', NOTFOUND),
    'robots.txt': 'User-agent: *\n' + ('Disallow: /\n' if a.noindex else f'Allow: /\nSitemap: {SITE}/sitemap.xml\n'),
    '.htaccess': HTACCESS,
    'assets/site.css': css,
    'assets/icon.svg': ICON,
}
for name, body in files.items():
    with open(os.path.join(DIST, name), 'w', encoding='utf-8') as f:
        f.write(body)
for name in sorted(files):
    print(hashlib.sha256(files[name].encode()).hexdigest(), name)
