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
# Privacy policy and Terms (17 Dec 2026) live in the POS at /terms and /privacy, where Super Admin edits the company
# details they name. This site links there, and /privacy.html and /terms.html redirect there for old links.
a = ap.parse_args()
HERE = os.path.dirname(os.path.abspath(__file__))
DIST = os.path.join(HERE, 'dist')
POS = a.pos.rstrip('/')
signup = a.signup or (POS + '/start-trial' if a.trial else POS + '/register')
SIGNUP, LOGIN = html.escape(signup, quote=True), html.escape(a.login or POS + '/login', quote=True)
CTA = 'Start free trial' if a.trial else 'Get started'
TERMS_URL, PRIVACY_URL = html.escape(POS + '/terms', quote=True), html.escape(POS + '/privacy', quote=True)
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
            (PRIVACY_URL, 'Privacy policy', 'How we handle your data'),
            (TERMS_URL, 'Terms', 'Terms of service')])],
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


QUESTIONS = [
    ('What goes on a phone repair ticket?',
     'Record the device, reported fault and notes. Use the ticket to follow the quote, customer approval and collection checks.'),
    ('Can I track two identical phones separately?',
     'Yes. Track each handset by its IMEI and count accessories such as cases and cables by quantity.'),
    ('What if a spare part is at another branch?',
     'Check stock by branch and record a transfer between shops. If you need to buy more, create a purchase order for your supplier.'),
    ('Do I need a website to use Repair Access?',
     'No. You can use the POS without your own domain. A connected shop website for repair bookings and online orders is optional.'),
    ('Can I move my existing stock list?',
     'Yes. Preview the stock import before committing it. Check quantities, branch assignments and device identifiers against your original export.'),
    ('Does recording an IMEI prove a phone belongs to the seller?',
     'No. An IMEI identifies a handset. Keep ownership checks and your decision to buy separate from the inventory record.'),
    ('Can I import past repairs with my stock CSV?',
     'The stock preview covers products, quantities and branches. Confirm how to handle open repairs and historical records separately before switching.'),
    ('What should I check before signing up?',
     'Ask for a written price per shop, VAT treatment, the first payment date, renewal and cancellation terms, and any separate website charges.'),
]


def structured_data(file, title, desc):
    if file == 'index.html':
        data = {'@type': 'SoftwareApplication', 'name': 'Repair Access',
                'applicationCategory': 'BusinessApplication', 'operatingSystem': 'Web browser', 'url': SITE + '/'}
    elif file == 'features.html':
        data = {'@type': 'FAQPage', 'url': SITE + '/features.html#questions',
                'mainEntity': [{'@type': 'Question', 'name': q,
                                'acceptedAnswer': {'@type': 'Answer', 'text': answer}}
                               for q, answer in QUESTIONS]}
    elif file in ('repair-shops.html', 'phone-stores.html', 'switching.html'):
        data = {'@type': 'WebPage', 'name': title, 'description': desc,
                'url': SITE + '/' + file, 'inLanguage': 'en-GB',
                'about': {'@type': 'SoftwareApplication', 'name': 'Repair Access',
                          'applicationCategory': 'BusinessApplication', 'url': SITE + '/'}}
    else:
        return ''
    payload = json.dumps({'@context': 'https://schema.org', **data}).replace('<', r'\u003c')
    return f'<script type="application/ld+json">{payload}</script>'


def page(file, title, desc, body):
    top, mob = nav_html(file)
    canon = SITE + ('/' if file == 'index.html' else '/' + file)
    ld = structured_data(file, title, desc)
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
  <div><h2 class="fh">Company</h2><a href="/about.html">About</a><a href="/demo.html">Book a demo</a><a href="/contact.html">Contact</a><a href="{LOGIN}">Log in</a><a href="{PRIVACY_URL}">Privacy policy</a><a href="{TERMS_URL}">Terms</a></div>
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

SHOP_FAQ = ''.join(
    f'<details><summary>{html.escape(q)}</summary><p>{html.escape(answer)}</p></details>'
    for q, answer in QUESTIONS
)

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
<section class="bg-soft" id="guide"><div class="wrap">
  <h2>Three tasks to try in a POS demo</h2>
  <p class="lead">Use sample stock and a fictional repair. Ask a colleague to take over halfway through each task and check what they can see.</p>
  <div class="grid2 mt-l">
    <article class="card"><h3>Book a cracked screen</h3><p>Open a ticket for a cracked screen. Add the model and fault, quote for the repair and record approval. Ask the next shift to find the ticket and walk through the collection checks.</p><a href="/repair-shops.html">Follow a repair from booking to collection</a></article>
    <article class="card"><h3>Sell a phone and a case</h3><p>Start with two identical handsets and five cases. Sell one handset and a case. Check the remaining IMEI and make sure the stock count shows four cases.</p><a href="/phone-stores.html">Explore phone and accessory sales</a></article>
    <article class="card"><h3>Move a part between branches</h3><p>Start with three screens at one branch and none at another. Transfer one. Check for two at the first shop, one at the second and three in total.</p><a href="/multi-branch.html">See how branch stock works</a></article>
    <aside class="card"><h3>Before you switch</h3><p>Keep your original export. Try a small sample and compare quantities and identifiers before importing the rest. Ask which records need separate handling.</p><a href="/switching.html">Read the stock migration guide</a></aside>
  </div>
</div></section>
<section id="compare"><div class="wrap">
  <h2>Which POS fits your phone shop?</h2>
  <p class="lead">Repair Access publishes this comparison. We checked supplier documentation on <time datetime="2027-01-01">1 January 2027</time>. These examples cover selected tasks. Ask each supplier to show the same task on the UK plan you would buy.</p>
  <div class="grid3 mt-l">
    <article class="card"><h3>Repair Access and RepairDesk</h3>
      <p>Repair Access records a handset’s IMEI and condition during a trade-in. <a href="https://blog.repairdesk.co/2026/09/29/how-to-manage-trade-ins-and-buybacks-alongside-repairs-in-one-system/">RepairDesk’s buyback guide</a> describes capturing the IMEI, condition, cost and resale price. It also documents <a href="https://help.repairdesk.co/portal/en/kb/articles/how-to-make-it-mandatory-to-enter-imei-serial-number-on-pos-tickets-28-1-2025">required identifiers on repair tickets</a>.</p>
      <p>Ask both teams to demonstrate what happens if someone skips an identifier or enters the same handset twice.</p></article>
    <article class="card"><h3>Repair Access and Square</h3>
      <p>Repair Access shows stock by branch and supports transfers. <a href="https://squareup.com/help/gb/en/article/8254-transfer-stock-between-locations-with-square-for-retail">Square’s UK transfer guide</a> describes moving individual items or bulk stock with Square for Retail Plus.</p>
      <p>Move two cases and a single handset. Ask each supplier to show where the handset identifier appears after receipt.</p></article>
    <article class="card"><h3>Repair Access and Epos Now</h3>
      <p>Repair Access provides owner, manager, cashier and technician roles. Epos Now describes custom reporting across locations in its <a href="https://www.eposnow.com/uk/store/software/apps/multi-site-manager/">Multi-Site Manager app</a>.</p>
      <p>Ask both teams to show a branch manager’s view and an owner’s report across shops. Check whether extra subscriptions are needed.</p></article>
  </div>
  <p class="mt-l">An undocumented capability is an open question. We have not tested these products side by side.</p>
</div></section>
<section class="bg-soft" id="costs"><div class="wrap">
  <h2>How much would the POS cost my shop?</h2>
  <p class="lead">Ask for a written quote for your number of shops. Separate the POS subscription from an optional shop website. Check whether VAT is included and when the first payment leaves your account.</p>
  <p class="mt-l">Compare a full year. Add setup, hardware, subscription payments and any website costs, then estimate processing fees using the same sales volume for every quote. Ask how renewal, refunds and cancellation notice affect the total.</p>
  <p><a href="/contact.html">Ask about pricing for your shop</a></p>
</div></section>
<section id="questions"><div class="wrap">
  <h2>Repair Access POS questions</h2>
  <div class="faq">{SHOP_FAQ}</div>
  <p class="mt-l"><a href="/pricing.html">Review pricing</a> or <a href="/contact.html">ask about your shop’s requirements</a>.</p>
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
  <div class="eyebrow">Switching POS</div><h1>How do I move stock to Repair Access?</h1>
  <p class="lead">Export a CSV, preview stock by branch and confirm only after the quantities match your original list.</p>
</div></div></header>
<section><div class="wrap"><div class="switch">
  <div><h2>How it works</h2><p>Export your stock list from your old system as a CSV file. Repair Access shows you what it will do before anything changes.</p></div>
  <ol><li><b>Export</b> your stock list as a CSV file.</li><li><b>Upload</b> it and check the preview: products, quantities and branches.</li><li><b>Fix</b> anything that looks wrong and upload again.</li><li><b>Confirm</b> only when the preview is right.</li></ol>
</div>
<div class="grid3 mt-l">
  <div class="card"><h3>Nothing changes by surprise</h3><p>You see the preview first. Stock only changes when you confirm.</p></div>
  <div class="card"><h3>Branch by branch</h3><p>Quantities go to the branch you choose, so each shop’s stock stays right.</p></div>
  <div class="card"><h3>Keep a copy</h3><p>Export your stock list again at any time.</p></div>
</div>
<div class="mt-l"><h2>What should I check before switching?</h2>
  <p class="lead">Keep an untouched export and note the time. Start with a small sample covering a handset, a part and an accessory. Compare each branch separately. A total of ten cases can hide two assigned to the wrong shop.</p>
  <p class="mt-l">Pause if a SKU is duplicated or a quantity differs. Check which fields carry over for <a href="/phone-stores.html">handsets tracked by IMEI</a>. Plan separately for open repair tickets, deposits and sales history. Keep the old system available until you reconcile the new counts and record any sales made during the move.</p>
</div></div></section>
{cta('Start with a clean setup.', 'Create your account, add your branches, then bring your stock across.')}'''


def solution(eyebrow, h1, lead, points, cards, close, guide=''):
    pts = ''.join(f'<div><b>{t}</b>{d}</div>' for t, d in points)
    cds = ''.join(f'<div class="card"><h2 class="h3">{t}</h2><p>{d}</p></div>' for t, d in cards)
    return f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <div class="eyebrow">{eyebrow}</div><h1>{h1}</h1><p class="lead">{lead}</p>
  <div class="cta-row"><a class="btn btn-p" href="{SIGNUP}">{CTA}</a><a class="btn btn-s" href="/pricing.html">See pricing</a></div>
</div></div></header>
<section><div class="wrap"><div class="needs wide">{pts}</div>
<div class="grid3 mt-l">{cds}</div>{guide}
<p class="center mt-l"><a class="btn btn-s" href="/features.html">All features</a></p></div></section>
{cta(*close)}'''


REPAIR = solution('Mobile repair shops', 'Point of sale for UK mobile phone repair shops',
    'Repair Access links the repair ticket, fault notes, quote and customer approval so the next shift can follow the job through to collection.',
    [('Repair tickets', 'One ticket per device, from booking to collection.'), ('Device details', 'Faults, notes and device details on every ticket.'),
     ('Quotes and approval', 'Quote the repair and record the customer’s approval.'), ('Collection checks', 'Check the device and the customer when they pick up.')],
    [('Parts from stock', 'Sell parts and accessories alongside the repair, from the same stock your counter uses.'),
     ('Paid at the till', 'Take payment for repairs at the counter with receipts and refunds.'),
     ('Online bookings', 'Add a shop website and repair bookings arrive straight in your POS.')],
    ('See a repair from start to finish.', 'Bring a typical repair scenario to your demo.'),
    guide='''<div class="mt-l"><h2>What happens when the quote changes?</h2>
    <p class="lead">Suppose a screen repair reveals a damaged connector. Pause the work, note the extra fault and agree the revised total before fitting the part. Check that the person on the till can find the approval and explain the amount at collection.</p>
    <p><a href="/features.html#guide">Try the counter handover exercise</a> or <a href="/features.html#compare">compare POS workflows</a>.</p></div>''')

STORES = solution('Phone and accessory stores', 'Phone trade-ins and IMEI stock tracking',
    'Phones tracked one by one by IMEI, accessories by quantity, and trade-ins with checks before you buy.',
    [('Every phone by IMEI', 'One record per handset, from trade-in to sale.'), ('Accessories by quantity', 'Stock levels per branch with purchase orders.'),
     ('Trade-ins with checks', 'Condition grading and checks before you pay.'), ('A record of every device', 'Everything bought and sold, kept together.')],
    [('Counter sales', 'Sell products, accessories and repairs at the till.'),
     ('Gift cards and loyalty', 'Gift cards and loyalty points for your regular customers.'),
     ('Staff sales reports', 'See what each member of staff sold.')],
    ('Check the handset trail.', 'Ask to see a trade-in, stock check and sale in one demonstration.'),
    guide='''<div class="mt-l"><h2>Why track a phone by IMEI?</h2>
    <p class="lead">Two phones can share the same model, colour and capacity. Recording the individual handset identifier lets staff distinguish the one bought as a trade-in from the one already on the shelf.</p>
    <p class="mt-l">Check the device against the record, grade its condition and complete your ownership checks before buying. At resale, match the handset again. An IMEI alone cannot establish ownership or guarantee a device is safe to buy.</p>
    <p><a href="/switching.html">Plan a stock import</a> or <a href="/features.html#costs">compare first-year costs</a>.</p></div>''')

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


# ---------------------------------------------------------------- legal pages (17 Dec 2026)
# The wording lives in the POS (resources/views/ra/site/legal), so it is written once and the company details come
# from Super Admin. These two pages only remain for old links; .htaccess sends them straight to the POS pages.
def legal_moved(h1, url):
    return f'''<header class="hero small"><div class="wrap"><div class="hero-copy">
  <h1>{h1}</h1><p class="lead">This page has moved. <a href="{url}">Read our {h1[0].lower() + h1[1:]} here</a>.</p>
</div></div></header>'''


PRIVACY = legal_moved('Privacy policy', PRIVACY_URL)
TERMS = legal_moved('Terms of service', TERMS_URL)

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
Redirect 301 /privacy.html %PRIVACY%
Redirect 301 /terms.html %TERMS%
<FilesMatch "\.(py|md|sh|sha256)$">
Require all denied
</FilesMatch>
'''.replace('%ROBOTS%', ROBOTS.replace(',', ', ')).replace('%PRIVACY%', POS + '/privacy').replace('%TERMS%', POS + '/terms')

css = open(os.path.join(HERE, 'site.css'), encoding='utf-8').read()
CSS_V = hashlib.sha256(css.encode()).hexdigest()[:10]

shutil.rmtree(DIST, ignore_errors=True)
os.makedirs(os.path.join(DIST, 'assets'))
PAGES = ['', 'features.html', 'pricing.html', 'switching.html', 'repair-shops.html', 'phone-stores.html', 'trade-suppliers.html',
         'multi-branch.html', 'websites.html', 'demo.html', 'contact.html', 'about.html']
CRAWL_RULES = 'User-agent: *\n'
if a.noindex:
    CRAWL_RULES += 'Disallow: /\n'
else:
    for path in ('admin', 'login', 'logout', 'register', 'pending', 'welcome', 'forgot-password',
                 'reset-password', 'start-trial', 'close-or-reopen', 'pos', 'account'):
        CRAWL_RULES += f'Disallow: /{path}\n'
    CRAWL_RULES += f'Allow: /\nSitemap: {SITE}/sitemap.xml\n'

SITEMAP = '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + ''.join(
    f'  <url><loc>{SITE}/{p}</loc></url>\n' for p in PAGES if not a.noindex) + '</urlset>\n'
files = {
    'index.html': page('index.html', 'Repair Access · POS for repair shops and phone stores', 'Repairs, phone sales, trade-ins and stock in one POS for UK mobile repair shops and phone stores.', HOME),
    'features.html': page('features.html', 'Phone repair POS features, demo guide and FAQ · Repair Access', 'Repairs, till, stock, trade-ins, staff roles and shop websites in one POS.', FEATURES),
    'pricing.html': page('pricing.html', 'Pricing · Repair Access', '£20 a month per shop, first month free. Optional shop website £850 one-off.', PRICING),
    'switching.html': page('switching.html', 'How to move phone shop stock by CSV · Repair Access', 'Bring your stock across from another POS with a preview before anything changes.', SWITCHING),
    'repair-shops.html': page('repair-shops.html', 'UK mobile phone repair shop POS · Repair Access', 'Repair tickets from booking to collection, quotes, collection checks and parts from stock.', REPAIR),
    'phone-stores.html': page('phone-stores.html', 'Phone trade-ins and IMEI stock tracking · Repair Access', 'Phones tracked by IMEI, accessories by quantity, trade-ins with checks.', STORES),
    'multi-branch.html': page('multi-branch.html', 'POS for multi-branch phone shops · Repair Access', 'Stock per branch, transfers, purchase orders and staff roles under one account.', MULTI),
    'trade-suppliers.html': page('trade-suppliers.html', 'POS for trade parts and accessories suppliers · Repair Access', 'Customer price lists, bulk sales by list and trade stock in one POS.', TRADE),
    'websites.html': page('websites.html', 'Shop websites · Repair Access', 'A shop website for repair bookings, phone sales and trade-ins that runs on your POS.', WEBSITES),
    'demo.html': page('demo.html', 'Book a demo · Repair Access', 'A live walk-through of Repair Access for your shop.', DEMO),
    'contact.html': page('contact.html', 'Contact · Repair Access', 'Questions about Repair Access, pricing, switching or shop websites.', CONTACT),
    'about.html': page('about.html', 'About · Repair Access', 'A POS made for UK mobile repair shops and phone stores.', ABOUT),
    'privacy.html': page('privacy.html', 'Privacy policy · Repair Access', 'How Repair Access handles personal data on this website and in the POS.', PRIVACY),
    'terms.html': page('terms.html', 'Terms of service · Repair Access', 'The terms for using Repair Access.', TERMS),
    'sitemap.xml': SITEMAP,
    'robots.txt': CRAWL_RULES,
    '404.html': page('404.html', 'Page not found · Repair Access', 'Page not found.', NOTFOUND),
    '.htaccess': HTACCESS,
    'assets/site.css': css,
    'assets/icon.svg': ICON,
}
for name, body in files.items():
    with open(os.path.join(DIST, name), 'w', encoding='utf-8') as f:
        f.write(body)
if not (EMAIL or PHONE):
    print('WARNING: no --email or --phone given; Contact and Demo show a placeholder. Pass them before going public.')
for name in sorted(files):
    print(hashlib.sha256(files[name].encode()).hexdigest(), name)
