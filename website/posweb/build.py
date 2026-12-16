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
ap.add_argument('--pos', default='https://pos.phonelabsburnley.co.uk', help='POS app address (sign-up and log in)')
ap.add_argument('--login', default=None)
ap.add_argument('--email', default='', help='public contact email shown on Contact and Demo')
ap.add_argument('--phone', default='', help='public contact phone shown on Contact and Demo')
ap.add_argument('--noindex', action='store_true', help='hide from search engines')
ap.add_argument('--site', default='https://phonelabsburnley.co.uk')
# Privacy policy and Terms (16 Dec 2026). The wording is a draft until the owner approves it in chat;
# without --legal-approved both pages carry a visible draft notice and the build prints a warning.
ap.add_argument('--company', default='', help='legal name of the business that runs Repair Access')
ap.add_argument('--company-address', default='', help='registered or trading address for the legal pages')
ap.add_argument('--company-number', default='', help='Companies House number, if a limited company')
ap.add_argument('--ico', default='', help='ICO registration number')
ap.add_argument('--legal-approved', action='store_true', help='the owner has approved the Privacy and Terms wording')
a = ap.parse_args()
HERE = os.path.dirname(os.path.abspath(__file__))
DIST = os.path.join(HERE, 'dist')
POS = a.pos.rstrip('/')
signup = a.signup or (POS + '/start-trial' if a.trial else POS + '/register')
SIGNUP, LOGIN = html.escape(signup, quote=True), html.escape(a.login or POS + '/login', quote=True)
CTA = 'Start free trial' if a.trial else 'Get started'
EMAIL, PHONE = a.email.strip(), a.phone.strip()
ROBOTS = 'noindex,nofollow' if a.noindex else 'index,follow'
SITE = a.site.rstrip('/')

# Main menu (13 Dec v3 mockup). A plain link is (label, href). A mega menu is
# (label, href, columns, footer): each column is (title, kind, items) where kind
# 'rich' shows a description under each link and 'grid' shows short links in two columns.
MENU = [
    ('Solutions', '/repair-shops.html', [
        ('By business', 'rich', [
            ('/repair-shops.html', 'Mobile repair shops', 'Bookings, quotes, parts and collection'),
            ('/phone-stores.html', 'Phone and accessory stores', 'Till, IMEI stock and trade-ins'),
            ('/trade-suppliers.html', 'Trade parts and accessories suppliers', 'Price lists, bulk sales and trade stock'),
            ('/multi-branch.html', 'Multi-branch shops', 'Stock, staff and reports across branches')]),
        ('By job', 'grid', [
            ('/features.html#repairs', 'Repair bookings and workshop', ''),
            ('/features.html#till', 'Till, sales and inventory', ''),
            ('/features.html#tradeins', 'Refurbished phones and buyback', ''),
            ('/websites.html', 'Shop websites and designs', ''),
            ('/switching.html', 'Switching and stock import', ''),
            ('/features.html#staff', 'Staff roles and security', '')])],
        'Every shop type uses the same sign-up and the same log in.'),
    ('Product', '/features.html', [
        ('What it does', 'rich', [
            ('/features.html#repairs', 'Repairs', 'Tickets from booking to collection'),
            ('/features.html#till', 'Sales and till', 'Receipts, refunds, gift cards, loyalty'),
            ('/features.html#stock', 'Stock and IMEI', 'Per branch, transfers, purchase orders')]),
        ('', 'rich', [
            ('/features.html#tradeins', 'Trade-ins', 'Buy devices with checks and grading'),
            ('/features.html#staff', 'Staff and security', 'Roles and two-step sign-in'),
            ('/websites.html', 'Shop websites', 'Online orders straight into your POS')])],
        'See everything in one place.'),
    ('Pricing', '/pricing.html'),
    ('Demo', '/demo.html'),
    ('Resources', '/pricing.html#faq', [
        ('Help', 'rich', [
            ('/pricing.html#faq', 'Questions and answers', 'Domains, branches, staff and data'),
            ('/switching.html', 'Moving from another POS', 'Import with a preview first'),
            ('/contact.html', 'Contact us', 'Questions before you start')]),
        ('Legal', 'rich', [
            ('/privacy.html', 'Privacy policy', 'How we handle your data'),
            ('/terms.html', 'Terms', 'Terms of service')])],
        'Need a hand choosing? Book a demo.'),
    ('About', '/about.html'),
]


def nav_html(file):
    here = '/' + file
    top, mob = [], []
    for entry in MENU:
        label, href = entry[0], entry[1]
        cur = ' aria-current="page"' if href == here else ''
        if len(entry) == 2:
            top.append(f'<a href="{href}"{cur}>{label}</a>')
            mob.append(f'<a href="{href}"{cur}>{label}</a>')
            continue
        cols, foot = entry[2], entry[3]
        body = ''
        for title, kind, items in cols:
            head = f'<h3 class="ddh">{title}</h3>' if title else '<h3 class="ddh" aria-hidden="true">&nbsp;</h3>'
            if kind == 'grid':
                links = ''.join(f'<a href="{h}">{t}</a>' for h, t, _d in items)
                body += f'<div class="col wide">{head}<div class="jobs">{links}</div></div>'
            else:
                links = ''.join(f'<a class="it" href="{h}"><b>{t}</b><span>{d}</span></a>' for h, t, d in items)
                body += f'<div class="col">{head}{links}</div>'
        cta_link = '/demo.html' if 'demo' in foot.lower() else SIGNUP
        cta_text = 'Book a demo' if 'demo' in foot.lower() else CTA
        top.append(f'<div class="ddw"><a class="ddt" href="{href}" aria-haspopup="true">{label}<span class="c" aria-hidden="true">▾</span></a>'
                   f'<div class="dd"><div class="ddin"><div class="cols n{len(cols)}">{body}</div>'
                   f'<div class="ddf"><span>{foot}</span><a class="btn btn-p btn-sm" href="{cta_link}">{cta_text}</a></div></div></div></div>')
        mob.append(f'<p class="mh">{label}</p>' + ''.join(f'<a href="{h}">{t}</a>' for _t, _k, its in cols for h, t, _d in its))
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
  <div><h2 class="fh">Solutions</h2><a href="/repair-shops.html">Mobile repair shops</a><a href="/phone-stores.html">Phone and accessory stores</a><a href="/trade-suppliers.html">Trade suppliers</a><a href="/multi-branch.html">Multi-branch shops</a></div>
  <div><h2 class="fh">Product</h2><a href="/features.html">Features</a><a href="/websites.html">Shop websites</a><a href="/pricing.html">Pricing</a><a href="/switching.html">Switching POS</a></div>
  <div><h2 class="fh">Company</h2><a href="/about.html">About</a><a href="/demo.html">Book a demo</a><a href="/contact.html">Contact</a><a href="{LOGIN}">Log in</a><a href="/privacy.html">Privacy policy</a><a href="/terms.html">Terms</a></div>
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

TRADE = solution('Trade parts and accessories suppliers', 'Sell to the trade from the same POS',
    'Price lists for your trade customers, bulk sales by list and stock that stays right across parts, accessories and devices.',
    [('Customer price lists', 'Give each trade customer the right prices at the counter.'), ('Bulk sale by list', 'Paste or scan a list and sell it in one go.'),
     ('Bulk stock add', 'Add a whole delivery to stock at once.'), ('Parts, accessories and devices', 'Choose what your shop sells and show it in the order that suits you.')],
    [('Stock per branch', 'Know what each branch holds, with transfers and purchase orders.'),
     ('Every device by IMEI', 'Handsets tracked one by one, accessories by quantity.'),
     ('Trade website', 'A trade website with trade log in and online trade prices is coming. Ask us about it.')],
    ('Sell to your trade customers properly.', 'Create your account and set up your price lists.'))

WEBSITES = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Shop websites</div><h1>A shop website that runs on your POS</h1>
  <p class="lead">Start without one. When you are ready, add a website where customers book repairs, buy phones and accessories and value their old device, and every request arrives straight in your POS.</p>
  <div class="cta-row"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a><a class="btn btn-s" href="/pricing.html">See pricing</a></div>
</div></div></header>
<section><div class="wrap"><div class="needs wide">
  <div><b>Repair bookings</b>Customers choose the device, the repair, the branch and a time.</div>
  <div><b>Phones and accessories</b>Products and prices come from your POS stock.</div>
  <div><b>Trade-in valuations</b>Customers value their device and send a trade-in request.</div>
  <div><b>Collection and delivery</b>Click and collect from a branch, or delivery where you offer it.</div>
</div>
<div class="grid3 mt-l">
  <div class="card"><h2 class="h3">Straight into your POS</h2><p>Bookings, orders and trade-in requests arrive in your POS with a reference for the customer.</p></div>
  <div class="card"><h2 class="h3">Your prices, your stock</h2><p>Change a price or sell the last one in the shop, and the website follows.</p></div>
  <div class="card"><h2 class="h3">Your own domain</h2><p>Use your shop’s own web address. We help you point it at your new site.</p></div>
</div>
<p class="center mt-l"><a class="btn btn-s" href="/pricing.html">Shop website: £850 one-off</a></p></div></section>
{cta('Get your shop online.', 'Start with the POS, and add your website when you are ready.')}'''


def contact_block():
    rows = []
    if EMAIL:
        rows.append(f'<div class="card"><h2 class="h3">Email</h2><p><a href="mailto:{html.escape(EMAIL, quote=True)}">{html.escape(EMAIL)}</a></p></div>')
    if PHONE:
        tel = ''.join(ch for ch in PHONE if ch.isdigit() or ch == '+')
        rows.append(f'<div class="card"><h2 class="h3">Phone</h2><p><a href="tel:{tel}">{html.escape(PHONE)}</a></p></div>')
    if not rows:
        rows.append('<div class="card"><h2 class="h3">Contact details</h2><p>Our email and phone number will be listed here.</p></div>')
    rows.append(f'<div class="card"><h2 class="h3">Already a customer?</h2><p><a href="{LOGIN}">Log in to your POS</a> to manage your shop.</p></div>')
    return '<div class="grid3 mt-l">' + ''.join(rows) + '</div>'


DEMO = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Demo</div><h1>See Repair Access with your own shop in mind</h1>
  <p class="lead">Tell us what you sell and how many branches you run, and we will walk you through repairs, the till, stock and trade-ins.</p>
</div></div></header>
<section><div class="wrap">
  <div class="needs wide">
    <div><b>1. Get in touch</b>Email or call us with a time that suits you.</div>
    <div><b>2. Live walk-through</b>About 30 minutes, on screen, with sample data.</div>
    <div><b>3. Your questions</b>Branches, staff, stock import and your website.</div>
    <div><b>4. Try it yourself</b>Start with your own separate shop account.</div>
  </div>
  {contact_block()}
  <p class="center mt-l"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a></p>
</div></section>'''

CONTACT = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">Contact</div><h1>Talk to us</h1>
  <p class="lead">Questions about features, pricing, moving from another POS or getting a shop website.</p>
</div></div></header>
<section><div class="wrap">{contact_block()}
<p class="center mt-l"><a class="btn btn-s" href="/demo.html">Book a demo</a></p></div></section>'''

ABOUT = f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">About</div><h1>Built for one trade</h1>
  <p class="lead">Repair Access is a POS made for UK mobile repair shops and phone stores: repairs, phone sales, trade-ins and stock in one place.</p>
</div></div></header>
<section><div class="wrap">
  <div class="grid3">
    <div class="card"><h2 class="h3">Why we built it</h2><p>General tills count tables and sizes. A phone shop needs device records, repair stages and trade-in checks from the first day, so we built a POS around them.</p></div>
    <div class="card"><h2 class="h3">How we work</h2><p>Each shop gets its own separate account. Stock and money changes are recorded, and owners and managers use two-step sign-in.</p></div>
    <div class="card"><h2 class="h3">Start small, grow</h2><p>Begin in your browser with no domain. Add branches, staff and a shop website when you need them.</p></div>
  </div>
</div></section>
{cta()}'''


# ---------------------------------------------------------------- legal pages (draft 16 Dec 2026)
LEGAL_DATE = '16 December 2026'
COMPANY = html.escape(a.company.strip()) or '[Company legal name]'
ADDRESS = html.escape(a.company_address.strip()) or '[Registered address]'
COMPANY_NO = html.escape(a.company_number.strip())
ICO = html.escape(a.ico.strip())
LEGAL_FILLED = bool(a.company.strip() and a.company_address.strip())
CONTACT_LINE = (f'<a href="mailto:{html.escape(EMAIL, quote=True)}">{html.escape(EMAIL)}</a>' if EMAIL else 'the email address on our <a href="/contact.html">Contact page</a>')
DRAFT_NOTE = '' if a.legal_approved else '<p class="muted"><strong>Draft.</strong> This wording is awaiting approval and may change.</p>'
WHO = (f'{COMPANY}' + (f', a company registered in England and Wales (number {COMPANY_NO})' if COMPANY_NO else '')
       + f', of {ADDRESS}' + (f'. ICO registration number {ICO}' if ICO else ''))


def legal_page(eyebrow, h1, lead, sections):
    body = ''.join(f'<h2 class="h3" id="{sid}">{title}</h2>{text}' for sid, title, text in sections)
    return f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">{eyebrow}</div><h1>{h1}</h1>
  <p class="lead">{lead}</p>{DRAFT_NOTE}
</div></div></header>
<section><div class="wrap"><div class="card legal">{body}<p class="muted">Last updated {LEGAL_DATE}.</p></div></div></section>'''


PRIVACY = legal_page('Privacy policy', 'How we handle your data', 'This policy covers our website, the free trial sign-up and the Repair Access POS.', [
    ('who', 'Who we are', f'<p>Repair Access is run by {WHO}. In this policy “we” means us. Contact us about your data at {CONTACT_LINE}.</p>'),
    ('roles', 'Two kinds of data', '<p><b>Your account.</b> When you sign up or use the POS, we decide how your account details are used, so we are the controller for them.</p>'
        '<p><b>Your shop’s records.</b> The customers, repairs, sales and stock a shop records in the POS belong to the shop. The shop is the controller and we process that data only to run the service for the shop, under our <a href="/terms.html#data">Terms</a>. Questions about those records go to the shop.</p>'),
    ('collect', 'What we collect', '<ul><li>Account details: your name, email, phone, shop name, business type, and company number or postcode if you give them.</li>'
        '<li>Sign-in and security records: sign-in times, IP address, browser, two-step sign-in settings, and a record of changes to stock and money.</li>'
        '<li>Billing details: your plan, payments and invoices. Card payments are handled by our payment provider; we do not store full card numbers.</li>'
        '<li>Messages you send us, such as support requests or a demo booking.</li></ul>'),
    ('website', 'This website and cookies', '<p>This sales website sets no cookies, runs no tracking or advertising code and loads nothing from other companies. The POS uses a sign-in cookie, which is needed to keep you signed in and is removed when you sign out or it expires.</p>'),
    ('use', 'Why we use it', '<ul><li>To provide the POS and your account (our contract with you).</li>'
        '<li>To keep accounts and the service secure and to prevent fraud (our legitimate interests).</li>'
        '<li>To keep business and tax records we are required to keep (legal obligation).</li>'
        '<li>To tell you about changes to the service. We send marketing emails only if you agree, and you can stop them at any time.</li></ul>'),
    ('share', 'Who we share it with', '<p>Our hosting provider stores the service. Our payment provider handles card payments. If your shop switches on a connection such as text messages, email, card terminals, accounting or a marketplace, the data needed for it is sent to that provider when you use it. We do not sell personal data.</p>'),
    ('keep', 'How long we keep it', '<p>We keep account details while your account is open. After it closes we delete or anonymise them, except billing and tax records, which we keep for six years, and security records, which we keep for up to 12 months. A shop can ask for its records to be exported or deleted when it leaves.</p>'),
    ('rights', 'Your rights', '<p>You can ask to see, correct or delete your data, to restrict or object to how we use it, and to receive a copy to take elsewhere. Contact us at the address above; we answer within one month. If you are unhappy with our answer you can complain to the Information Commissioner’s Office at ico.org.uk.</p>'),
    ('changes', 'Changes', '<p>We will post any change here and tell account holders by email when it matters to them.</p>'),
])

TERMS = legal_page('Terms', 'Terms of service', 'These terms apply when a business signs up for and uses Repair Access.', [
    ('who', 'Who we are', f'<p>Repair Access is provided by {WHO}. Contact: {CONTACT_LINE}.</p>'),
    ('service', 'The service', '<p>Repair Access is a point of sale and shop management service for repair shops, phone stores and trade suppliers, used in a web browser. It is for business use; by signing up you confirm you are acting for a business.</p>'),
    ('account', 'Your account', '<p>Keep your sign-in details safe and give each member of staff their own login with the right role. You are responsible for what is done under your account. Owners and managers must use two-step sign-in.</p>'),
    ('price', 'Trial, price and payment', '<p>The POS costs £20 a month per shop, with the first month free. The exact dates and amounts are shown when you sign up and before any payment is taken. Cancel before your first payment and you pay nothing. A shop website is a separate one-off charge of £850. Prices exclude VAT where VAT applies. We give at least 30 days’ notice of any price change.</p>'),
    ('cancel', 'Cancelling', '<p>You can cancel at any time from your account or by contacting us. Notice periods and refunds are as shown when you signed up. When your account closes you can export your records first; we then delete them as described in our <a href="/privacy.html#keep">Privacy policy</a>.</p>'),
    ('data', 'Your shop’s data', '<p>Your shop’s records belong to you. You are the controller of your customers’ personal data and we process it only on your instructions to provide the service. We keep it confidential, protect it with appropriate security, use only providers bound by the same duties, help you answer your customers’ requests, tell you without undue delay about any breach affecting it, and delete or return it when you leave. You are responsible for having a lawful basis for the data you record and for telling your customers how you use it.</p>'),
    ('use', 'Fair use', '<p>Do not use Repair Access to break the law, to send unwanted marketing, to sell stolen devices, or to try to reach other shops’ data or disrupt the service. We may suspend an account that does, and will tell you why.</p>'),
    ('connections', 'Connections to other services', '<p>Card payments, text messages, email, accounting, marketplaces and similar connections are provided by other companies under their own terms. They are off until you switch them on, and their charges are yours.</p>'),
    ('availability', 'Availability and changes', '<p>We work to keep Repair Access available and your data backed up, but we cannot promise it will never be interrupted. We may improve or change features; if we remove something you rely on we will tell you first.</p>'),
    ('liability', 'Liability', '<p>Nothing in these terms limits liability for death or personal injury caused by negligence, for fraud, or for anything else the law does not allow us to limit. Otherwise we are not liable for loss of profit, business or data that you could have avoided, and our total liability in any 12 months is limited to the fees you paid us in that period.</p>'),
    ('law', 'Law', '<p>These terms are governed by the law of England and Wales, and the courts of England and Wales deal with any dispute.</p>'),
])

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
PAGES = ['', 'features.html', 'pricing.html', 'switching.html', 'repair-shops.html', 'phone-stores.html', 'trade-suppliers.html',
         'multi-branch.html', 'websites.html', 'demo.html', 'contact.html', 'about.html', 'privacy.html', 'terms.html']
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
    'trade-suppliers.html': page('trade-suppliers.html', 'POS for trade parts and accessories suppliers · Repair Access', 'Customer price lists, bulk sales by list and trade stock in one POS.', TRADE),
    'websites.html': page('websites.html', 'Shop websites · Repair Access', 'A shop website for repair bookings, phone sales and trade-ins that runs on your POS.', WEBSITES),
    'demo.html': page('demo.html', 'Book a demo · Repair Access', 'A live walk-through of Repair Access for your shop.', DEMO),
    'contact.html': page('contact.html', 'Contact · Repair Access', 'Questions about Repair Access, pricing, switching or shop websites.', CONTACT),
    'about.html': page('about.html', 'About · Repair Access', 'A POS made for UK mobile repair shops and phone stores.', ABOUT),
    'privacy.html': page('privacy.html', 'Privacy policy · Repair Access', 'How Repair Access handles personal data on this website and in the POS.', PRIVACY),
    'terms.html': page('terms.html', 'Terms of service · Repair Access', 'The terms for using Repair Access.', TERMS),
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
if not (EMAIL or PHONE):
    print('WARNING: no --email or --phone given; Contact and Demo show a placeholder. Pass them before going public.')
if not LEGAL_FILLED:
    print('WARNING: no --company / --company-address given; Privacy and Terms show placeholders. Pass them before going public.')
if not a.legal_approved:
    print('WARNING: Privacy and Terms are marked Draft. Build with --legal-approved once the owner approves the wording.')
for name in sorted(files):
    print(hashlib.sha256(files[name].encode()).hexdigest(), name)
