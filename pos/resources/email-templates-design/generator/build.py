import os, sys, json, io
from multiprocessing import Pool
from PIL import Image, ImageDraw, ImageFont
import numpy as np
import pypdfium2 as pdfium
import weasyprint
import blade, designs, templates

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.environ.get('EMAIL_DESIGN_OUT', os.path.dirname(HERE))
ASSETS = os.environ.get('EMAIL_DESIGN_ASSETS', os.path.join(HERE, 'assets'))
os.makedirs(ASSETS, exist_ok=True)
FB = '/usr/share/fonts/opentype/inter/Inter-Bold.otf'
FX = '/usr/share/fonts/opentype/inter/Inter-ExtraBold.otf'

# ---------- colour helpers (same maths the POS should use) ----------
def hex2rgb(h):
    h = h.lstrip('#'); return tuple(int(h[i:i+2], 16) for i in (0, 2, 4))
def rgb2hex(c):
    return '#%02X%02X%02X' % tuple(max(0, min(255, round(x))) for x in c)
def lum(c):
    def ch(v):
        v /= 255; return v / 12.92 if v <= 0.03928 else ((v + 0.055) / 1.055) ** 2.4
    r, g, b = c; return 0.2126 * ch(r) + 0.7152 * ch(g) + 0.0722 * ch(b)
def contrast(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True); return (la + 0.05) / (lb + 0.05)
def mix(a, b, t):
    return tuple(a[i] * (1 - t) + b[i] * t for i in range(3))
def brand_vars(hexc):
    c = hex2rgb(hexc)
    on = '#FFFFFF' if contrast(c, (255, 255, 255)) >= contrast(c, (17, 17, 17)) else '#111111'
    ink = c; t = 0
    while contrast(ink, (255, 255, 255)) < 4.5 and t < 1:
        t += 0.05; ink = mix(c, (0, 0, 0), t)
    soft = mix(c, (255, 255, 255), 0.90)
    return dict(brand_color=hexc.upper(), brand_on_color=on, brand_ink=rgb2hex(ink), brand_soft=rgb2hex(soft))

# ---------- sample logos ----------
def make_assets():
    # icon logo (like the sample): orange circle with PL
    im = Image.new('RGBA', (192, 192), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    d.ellipse((0, 0, 191, 191), fill=(245, 166, 35, 255))
    f = ImageFont.truetype(FX, 78); d.text((96, 98), 'PL', font=f, fill=(15, 61, 110, 255), anchor='mm')
    im.save(f'{ASSETS}/logo-icon.png')
    # wide wordmark
    im = Image.new('RGBA', (720, 144), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 12, 120, 132), 24, fill=(220, 38, 38, 255))
    d.text((60, 74), 'FX', font=ImageFont.truetype(FX, 60), fill='white', anchor='mm')
    d.text((140, 72), 'FIXZONE MOBILE', font=ImageFont.truetype(FX, 66), fill=(17, 24, 39, 255), anchor='lm')
    im.save(f'{ASSETS}/logo-wide.png')
    # tall logo
    im = Image.new('RGBA', (160, 320), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    d.polygon([(80, 0), (160, 60), (160, 190), (80, 250), (0, 190), (0, 60)], fill=(22, 163, 74, 255))
    d.text((80, 125), 'TR', font=ImageFont.truetype(FX, 70), fill='white', anchor='mm')
    d.text((80, 292), 'TECH', font=ImageFont.truetype(FB, 40), fill=(22, 101, 52, 255), anchor='mm')
    im.save(f'{ASSETS}/logo-tall.png')
    # promotion image
    w, h = 1040, 520
    im = Image.new('RGB', (w, h), (15, 61, 110)); d = ImageDraw.Draw(im)
    for y in range(h):
        d.line([(0, y), (w, y)], fill=tuple(int(a + (b - a) * y / h) for a, b in zip((15, 61, 110), (30, 120, 200))))
    d.text((70, 190), 'December giveaway', font=ImageFont.truetype(FX, 72), fill='white', anchor='lm')
    d.text((70, 290), 'Win a free screen protector', font=ImageFont.truetype(FB, 44), fill=(245, 166, 35), anchor='lm')
    im.save(f'{ASSETS}/promo.jpg', quality=88)

def fit_logo(path, box=(200, 52)):
    w, h = Image.open(path).size
    s = min(box[0] / w, box[1] / h)
    return round(w * s), round(h * s)

# ---------- sample data ----------
def base_ctx():
    lw, lh = fit_logo(f'{ASSETS}/logo-icon.png')
    U = 'https://example.com/'
    c = dict(
        shop_name='Phone Lab Burnley', shop_tagline='Repairs  •  Sales  •  Trade',
        shop_logo_url=f'file://{ASSETS}/logo-icon.png', logo_width=lw, logo_height=lh, show_shop_name_with_logo=True,
        shop_address='12 Example Street, Burnley BB11 1AA',
        shop_phones=[dict(label='', number='01282 000 000', tel='+441282000000')],
        shop_email='hello@example.co.uk', shop_website='www.example.co.uk', shop_website_url=U,
        footer_note='', unsubscribe_url=U + 'unsubscribe', review_url=U + 'review',
        opening_hours=[dict(days='Mon to Sat', times='9:30 AM to 6 PM'), dict(days='Sunday', times='11 AM to 4 PM')],
        customer_first_name='Sarah', job_number='RA-10482', device_name='iPhone 14 Pro', repair_type='Screen replacement',
        order_number='RA-50211', estimated_ready='Today, 4 PM',
        promotion_image_url=f'file://{ASSETS}/promo.jpg',
        articles=[dict(title='Christmas opening hours', summary='We\'re open every day until Christmas Eve, then back on 27 December.', url=U),
                  dict(title='Gift ideas under £20', summary='Fast chargers, cases and screen protectors, all fitted free in store.', url=U),
                  dict(title='Free phone health check', summary='Pop in for a free battery and screen check before the holidays.', url=U)],
    )
    for k in ['booking_url', 'tracking_url', 'quote_url', 'shop_phone_url', 'directions_url', 'receipt_url', 'order_url',
              'parcel_tracking_url', 'refund_url', 'trade_login_url', 'invoice_url', 'offer_url', 'reschedule_url',
              'promotion_url', 'account_url', 'reset_url', 'statement_url']:
        c[k] = U + k.replace('_url', '')
    c.update(brand_vars('#0F3D6E'))
    return c

RETAIL = [dict(name='Tempered glass screen protector', meta='Qty 2 × £9.99', total='£19.98'),
          dict(name='USB-C fast charger 20W', meta='Qty 1 × £14.99', total='£14.99')]
TRADE = [dict(name='iPhone 13 OLED screen', meta='Qty 5 × £42.00', total='£210.00'),
         dict(name='Samsung A54 battery', meta='Qty 10 × £8.50', total='£85.00')]
TRADE_TOT = [dict(label='Subtotal (ex VAT)', value='£295.00'), dict(label='VAT 20%', value='£59.00'), dict(label='Total', value='£354.00')]
ITEMS = {
    'order_receipt': (RETAIL, [dict(label='Subtotal', value='£34.97'), dict(label='Delivery', value='£3.99'), dict(label='Total paid', value='£38.96')]),
    'order_shipped': (RETAIL, []),
    'click_collect_ready': (RETAIL, [dict(label='Total paid', value='£34.97')]),
    'trade_order_confirmed': (TRADE, TRADE_TOT),
    'trade_invoice': (TRADE, TRADE_TOT),
    'invoice_statement': ([dict(name='Invoice INV-2240', meta='10 Nov 2026', total='£320.00'),
                           dict(name='Payment received', meta='2 Dec 2026', total='-£320.00'),
                           dict(name='Invoice INV-2291', meta='18 Dec 2026', total='£486.00')],
                          [dict(label='Balance due', value='£486.00')]),
}

def ctx_for(t, extra=None):
    c = base_ctx()
    c.update(t['sample'])
    if t['key'] in ITEMS:
        c['items'], c['totals'] = ITEMS[t['key']]
    if extra:
        c.update(extra)
    return c

# ---------- render ----------
PAGE_CSS = weasyprint.CSS(string='@page { size: 680px 5200px; margin: 0 }')
def to_png(html_str, path, scale=1.5):
    pdf = weasyprint.HTML(string=html_str, base_url='/').write_pdf(stylesheets=[PAGE_CSS], presentational_hints=True)
    doc = pdfium.PdfDocument(pdf)
    img = doc[0].render(scale=scale * 96 / 72).to_pil().convert('RGB')
    a = np.asarray(img).astype(int)
    bottom = a[-1, 0]
    diff = np.abs(a - bottom).sum(axis=2).max(axis=1)
    rows = np.where(diff > 12)[0]
    last = int(rows[-1]) if len(rows) else a.shape[0] - 1
    first = int(rows[0]) if len(rows) else 0
    img = img.crop((0, 0, img.width, min(img.height, last + max(first, int(36 * scale)))))
    img.save(path, optimize=True)
    return img.size

def job(args):
    di, ti, extra, path = args
    d = designs.DESIGNS[di]; t = templates.T[ti]
    src = d.build(t)
    html_out = blade.render(src, ctx_for(t, extra))
    return path, to_png(html_out, path)

def write_sources():
    manifest = []
    for d in designs.DESIGNS:
        folder = f'{OUT}/{d.name.lower()}'
        os.makedirs(folder, exist_ok=True)
        for t in templates.T:
            with open(f'{folder}/{t["key"]}.html', 'w') as fh:
                fh.write(d.build(t))
    for t in templates.T:
        import re
        vars_ = set()
        for d in designs.DESIGNS:
            vars_ |= set(re.findall(r'\$([a-z_]+)', d.build(t)))
        vars_ -= {'loop', 'item', 'total', 'hours', 'phone', 'article'}
        manifest.append(dict(key=t['key'], name=t['name'], group=t['group'], tone=t['tone'], marketing=t['marketing'],
                             subject=t['subject'], preheader=t['preheader'], variables=sorted(vars_)))
    with open(f'{OUT}/templates.json', 'w') as fh:
        json.dump(dict(designs=[d.name for d in designs.DESIGNS], templates=manifest), fh, indent=2, ensure_ascii=False)

if __name__ == '__main__':
    make_assets()
    write_sources()
    which = sys.argv[1] if len(sys.argv) > 1 else 'all'
    jobs = []
    for di, d in enumerate(designs.DESIGNS):
        for ti, t in enumerate(templates.T):
            if which == 'all' or which == t['key']:
                jobs.append((di, ti, None, f'{OUT}/{d.name.lower()}/{t["key"]}.png'))
    with Pool(4) as p:
        for path, size in p.imap_unordered(job, jobs):
            print(path, size)
